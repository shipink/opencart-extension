<?php
namespace Opencart\Catalog\Model\Extension\ShipinkApi;
/**
 * The Shipink routes. Every route but login needs the token login gives;
 * anything that cannot be checked, a database error included, is refused.
 */
class Api extends \Opencart\System\Engine\Model {
	// How long a token from login is good for, in seconds.
	private const TOKEN_LIFE = 7200;

	/**
	 * login: an enabled API user's username and key (System > Users > API),
	 * from an allowed IP, give {"success", "api_token"}. As in OpenCart 3's
	 * api/login, a wrong username or key is [] and a refused IP
	 * {"error": {"ip": ...}}.
	 */
	public function login(array $input): void {
		if (!$this->enabled()) {
			$this->send($this->failure('403', 'the Shipink extension is disabled'));
			return;
		}

		$username = isset($input['username']) && is_string($input['username']) ? $input['username'] : '';
		$key = isset($input['key']) && is_string($input['key']) ? $input['key'] : '';

		try {
			$api = $username !== '' && $key !== '' ? $this->apiByUsername($username) : [];

			if (!$api || $api['key'] === '' || !hash_equals($api['key'], $key)) {
				$this->send([]);
				return;
			}

			if (!$this->ipAllowed((int)$api['api_id'])) {
				$this->send(['error' => ['ip' => sprintf('Warning: Your IP %s is not allowed to access this API!', $this->ip())]]);
				return;
			}

			$expires = time() + self::TOKEN_LIFE;

			$this->send([
				'success'   => 'Success: API session successfully started!',
				'api_token' => $api['api_id'] . '.' . $expires . '.' . $this->signature($api, $expires)
			]);
		} catch (\Throwable $e) {
			$this->log->write('Shipink login: ' . $e->getMessage());
			$this->send($this->failure('500', 'login could not be checked'));
		}
	}

	/**
	 * Runs a route for a caller whose token is good: orders, ordersCount,
	 * update, order or coupon. $input holds the token and the route's values.
	 */
	public function handle(string $route, array $input): void {
		try {
			if (!in_array($route, ['orders', 'ordersCount', 'update', 'order', 'coupon'], true)) {
				$json = $this->failure('404', 'no such route');
			} elseif (!$this->enabled()) {
				$json = $this->failure('403', 'the Shipink extension is disabled');
			} elseif (!$this->authorized(isset($input['token']) ? $input['token'] : '')) {
				$json = $this->failure('401', 'token is not valid');
			} else {
				$json = $this->{$route}($input);
			}
		} catch (\Throwable $e) {
			$this->log->write('Shipink ' . $route . ': ' . $e->getMessage());
			$json = $this->failure('500', 'the request could not be completed');
		}

		$this->send($json);
	}

	// The request's JSON body; anything else is an empty array.
	public function jsonBody(): array {
		$body = json_decode((string)file_get_contents('php://input'), true);

		return is_array($body) ? $body : [];
	}

	// The extension's own switch, Extensions > Extensions > Other > Shipink.
	private function enabled(): bool {
		return (bool)$this->config->get('other_shipink_api_status');
	}

	private function apiByUsername(string $username): array {
		return $this->db->query("SELECT `api_id`, `username`, `key` FROM `" . DB_PREFIX . "api` WHERE `username` = '" . $this->db->escape($username) . "' AND `status` = '1' LIMIT 1")->row;
	}

	// The address the request came from. Forwarded-for headers are not used:
	// anyone can send them.
	private function ip(): string {
		return isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '';
	}

	private function ipAllowed(int $api_id): bool {
		$ip = $this->ip();

		if ($ip === '') {
			return false;
		}

		foreach ($this->db->query("SELECT `ip` FROM `" . DB_PREFIX . "api_ip` WHERE `api_id` = '" . $api_id . "'")->rows as $row) {
			if (trim($row['ip']) === $ip) {
				return true;
			}
		}

		return false;
	}

	// Signed with the API user's key: a new key or username ends every token.
	private function signature(array $api, int $expires): string {
		return hash_hmac('sha256', 'shipink_api|' . $api['api_id'] . '|' . $api['username'] . '|' . $expires, $api['key']);
	}

	// True for an unexpired token of an enabled API user, called from one of
	// its allowed IPs.
	private function authorized($token): bool {
		if (!is_string($token) || !preg_match('/^([1-9][0-9]{0,9})\.([0-9]{10})\.([a-f0-9]{64})$/', $token, $part)) {
			return false;
		}

		$expires = (int)$part[2];

		if ($expires < time() || $expires > time() + self::TOKEN_LIFE) {
			return false;
		}

		$api = $this->db->query("SELECT `api_id`, `username`, `key` FROM `" . DB_PREFIX . "api` WHERE `api_id` = '" . (int)$part[1] . "' AND `status` = '1'")->row;

		return $api && $api['key'] !== '' && hash_equals($this->signature($api, $expires), $part[3]) && $this->ipAllowed((int)$api['api_id']);
	}

	private function failure(string $code, string $description): array {
		return ['error' => ['Code' => $code, 'Description' => $description]];
	}

	// A failure is {"error": {"Code", "Description"}} under its HTTP status.
	private function send(array $json): void {
		$statuses = ['400' => 'Bad Request', '401' => 'Unauthorized', '403' => 'Forbidden', '404' => 'Not Found', '409' => 'Conflict', '500' => 'Internal Server Error'];

		if (isset($json['error']['Code']) && isset($statuses[$json['error']['Code']])) {
			$protocol = isset($this->request->server['SERVER_PROTOCOL']) ? $this->request->server['SERVER_PROTOCOL'] : 'HTTP/1.1';
			$this->response->addHeader($protocol . ' ' . $json['error']['Code'] . ' ' . $statuses[$json['error']['Code']]);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// The WHERE of orders and ordersCount. status is a comma list of order
	// status ids (1,2,15 when there is none); days is how many days back an
	// order may have last changed, or the day it may have changed since.
	private function orderFilter(array $input): string {
		$statuses = [];

		if (isset($input['status']) && is_string($input['status'])) {
			foreach (explode(',', $input['status']) as $status) {
				if (ctype_digit(trim($status))) {
					$statuses[] = (int)trim($status);
				}
			}
		}

		if (!$statuses) {
			$statuses = [1, 2, 15];
		}

		$sql = "`o`.`order_status_id` IN (" . implode(',', array_unique($statuses)) . ")";

		$days = isset($input['days']) && is_string($input['days']) ? trim($input['days']) : '';

		if (ctype_digit($days)) {
			$sql .= " AND `o`.`date_modified` >= DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY)";
		} elseif (preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', $days)) {
			$sql .= " AND `o`.`date_modified` BETWEEN '" . $this->db->escape($days) . "' AND NOW()";
		}

		return $sql;
	}

	// orders: the orders, newest first, each with its lines under line_item.
	private function orders(array $input): array {
		$limit = isset($input['limit']) && is_string($input['limit']) && ctype_digit($input['limit']) ? (int)$input['limit'] : 0;

		$orders = $this->db->query("SELECT `o`.* FROM `" . DB_PREFIX . "order` `o` WHERE " . $this->orderFilter($input) . " ORDER BY `o`.`order_id` DESC" . ($limit > 0 ? " LIMIT " . $limit : ""))->rows;

		$sku = $orders ? $this->skuColumn() : '';

		foreach ($orders as &$order) {
			// OpenCart 4.0.2 keeps the methods as {"name", "code"}; Shipink
			// reads the name, as OpenCart 3 has it, and the code beside it.
			foreach (['payment', 'shipping'] as $method) {
				$value = isset($order[$method . '_method']) ? json_decode((string)$order[$method . '_method'], true) : null;

				if (is_array($value) && isset($value['name'])) {
					$code = isset($value['code']) ? (string)$value['code'] : '';
					$order[$method . '_method'] = (string)$value['name'];
					$order[$method . '_code'] = $method == 'payment' ? explode('.', $code)[0] : $code;
				}
			}

			// weight_kg: the product's weight converted from its own weight class to kg
			// (NULL when the store has no kg class); Shipink keeps weights in kg.
			$lines = $this->db->query("SELECT `op`.*, " . $sku . " AS `sku`, `p`.`weight`, `p`.`weight` * (SELECT `kwc`.`value` FROM `" . DB_PREFIX . "weight_class` `kwc` JOIN `" . DB_PREFIX . "weight_class_description` `kwcd` ON (`kwcd`.`weight_class_id` = `kwc`.`weight_class_id`) WHERE LOWER(`kwcd`.`unit`) = 'kg' LIMIT 1) / NULLIF(`wc`.`value`, 0) AS `weight_kg` FROM `" . DB_PREFIX . "order_product` `op` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p`.`product_id` = `op`.`product_id`) LEFT JOIN `" . DB_PREFIX . "weight_class` `wc` ON (`wc`.`weight_class_id` = `p`.`weight_class_id`) WHERE `op`.`order_id` = '" . (int)$order['order_id'] . "' ORDER BY `op`.`order_product_id`")->rows;

			foreach ($lines as &$line) {
				$options = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_option` WHERE `order_id` = '" . (int)$order['order_id'] . "' AND `order_product_id` = '" . (int)$line['order_product_id'] . "' ORDER BY `order_option_id`")->rows;

				foreach ($options as &$option) {
					$option['product_options_value'] = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_option_value` WHERE `product_option_id` = '" . (int)$option['product_option_id'] . "' AND `product_option_value_id` = '" . (int)$option['product_option_value_id'] . "'")->rows;
				}
				unset($option);

				$line['product_options'] = $options;
			}
			unset($line);

			$order['line_item'] = $lines;
		}
		unset($order);

		return $orders;
	}

	// The product's SKU. 4.0 keeps it in product.sku; 4.1 adds product_code
	// rows (code SKU), which its admin writes, and 4.1.0.4 drops product.sku.
	private function skuColumn(): string {
		$codes = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . "product_code") . "'")->num_rows;
		$column = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "product` LIKE 'sku'")->num_rows;

		$code = "(SELECT `pc`.`value` FROM `" . DB_PREFIX . "product_code` `pc` WHERE `pc`.`product_id` = `op`.`product_id` AND `pc`.`code` = 'SKU' ORDER BY `pc`.`product_code_id` LIMIT 1)";

		if ($codes && $column) {
			return "COALESCE(NULLIF(" . $code . ", ''), `p`.`sku`)";
		}

		return $codes ? $code : ($column ? "`p`.`sku`" : "''");
	}

	// ordersCount: {"totalCount": N} for the same status and days.
	private function ordersCount(array $input): array {
		$count = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "order` `o` WHERE " . $this->orderFilter($input))->row;

		return ['totalCount' => (int)$count['total']];
	}

	// update: adds an order history entry, the status with tracking_details
	// as its comment. notify and override are on only for "true".
	private function update(array $input): array {
		$order_id = isset($input['order_id']) && is_scalar($input['order_id']) ? (int)$input['order_id'] : 0;
		$order_status_id = isset($input['order_status_id']) && is_scalar($input['order_status_id']) ? (int)$input['order_status_id'] : 0;
		$comment = isset($input['tracking_details']) && is_scalar($input['tracking_details']) ? htmlspecialchars(trim((string)$input['tracking_details']), ENT_COMPAT, 'UTF-8') : '';
		$notify = isset($input['notify']) && ($input['notify'] === 'true' || $input['notify'] === true);
		$override = isset($input['override']) && ($input['override'] === 'true' || $input['override'] === true);

		if ($order_id <= 0 || !$this->db->query("SELECT `order_id` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->num_rows) {
			return $this->failure('404', 'order not found');
		}

		// An unknown status, 0 among them, would take the order out of the store's lists.
		if ($order_status_id <= 0 || !$this->db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . $order_status_id . "' LIMIT 1")->num_rows) {
			return $this->failure('400', 'order_status_id is not a status of this store');
		}

		$this->load->model('checkout/order');
		$this->model_checkout_order->addHistory($order_id, $order_status_id, $comment, $notify, $override);

		return ['success' => 'Order has been updated successfully.'];
	}

	// order: one order as a refund coupon is valued from it. The amounts are
	// in the store's own currency (base_currency): a line's total is the whole
	// line without tax, its tax the tax of one unit.
	private function order(array $input): array {
		$order_id = isset($input['order_id']) && is_string($input['order_id']) && ctype_digit($input['order_id']) ? (int)$input['order_id'] : 0;

		$order = $this->db->query("SELECT `order_id`, `email`, `currency_code`, `currency_value` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "' AND `order_status_id` > '0'");

		if (!$order_id || !$order->num_rows) {
			return $this->failure('404', 'order not found');
		}

		$json = $order->row;
		$json['base_currency'] = $this->config->get('config_currency');
		$json['line_item'] = $this->db->query("SELECT `order_product_id`, `quantity`, `total`, `tax` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "' ORDER BY `order_product_id`")->rows;
		$json['totals'] = $this->db->query("SELECT `code`, `value` FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . $order_id . "' ORDER BY `sort_order`, `order_total_id`")->rows;

		return $json;
	}

	// coupon: adds the coupon; $input holds the columns of the coupon table.
	// A code the store already has is answered as it is and nothing is added,
	// so a call repeated after a lost answer does not make a second coupon.
	private function coupon(array $input): array {
		// A coupon comes off a cart only while the coupon total is on.
		if (!$this->config->get('total_coupon_status')) {
			return $this->failure('409', 'coupons are switched off in this store');
		}

		$code = isset($input['code']) && is_string($input['code']) ? $input['code'] : '';

		if (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $code)) {
			return $this->failure('400', 'code is not valid');
		}

		$type = isset($input['type']) ? $input['type'] : '';

		if ($type !== 'F' && $type !== 'P') {
			return $this->failure('400', 'type is not F or P');
		}

		if (!isset($input['discount']) || !is_numeric($input['discount']) || (float)$input['discount'] <= 0) {
			return $this->failure('400', 'discount is not more than zero');
		}

		foreach (['date_start', 'date_end'] as $day) {
			if (!isset($input[$day]) || !is_string($input[$day]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$day])) {
				return $this->failure('400', $day . ' is not a day');
			}
		}

		$existing = $this->db->query("SELECT `coupon_id`, `code`, `discount`, `date_end` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "' ORDER BY `coupon_id` LIMIT 1");

		if ($existing->num_rows) {
			$json = $existing->row;
			$json['created'] = false;

			return $json;
		}

		$name = isset($input['name']) && is_string($input['name']) ? mb_substr($input['name'], 0, 128) : '';
		$total = isset($input['total']) && is_numeric($input['total']) ? (float)$input['total'] : 0;
		$flags = [];

		foreach (['logged', 'shipping', 'uses_total', 'uses_customer', 'status'] as $field) {
			$flags[$field] = isset($input[$field]) && is_numeric($input[$field]) ? (int)$input[$field] : 0;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET `name` = '" . $this->db->escape($name) . "', `code` = '" . $this->db->escape($code) . "', `discount` = '" . (float)$input['discount'] . "', `type` = '" . $type . "', `total` = '" . $total . "', `logged` = '" . $flags['logged'] . "', `shipping` = '" . $flags['shipping'] . "', `date_start` = '" . $this->db->escape($input['date_start']) . "', `date_end` = '" . $this->db->escape($input['date_end']) . "', `uses_total` = '" . $flags['uses_total'] . "', `uses_customer` = '" . $flags['uses_customer'] . "', `status` = '" . $flags['status'] . "', `date_added` = NOW()");

		$json = $this->db->query("SELECT `coupon_id`, `code`, `discount`, `date_end` FROM `" . DB_PREFIX . "coupon` WHERE `coupon_id` = '" . (int)$this->db->getLastId() . "'")->row;
		$json['created'] = true;

		return $json;
	}
}

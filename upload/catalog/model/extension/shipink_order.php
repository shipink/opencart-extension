<?php

class ModelExtensionShipinkOrder extends Model
{
    public function getOrdersByStatus($status, $days, $token, $limit)
    {
        if (preg_match('/[^a-z0-9]/i', $token)) {
            return array();
        }
        $columns_query     = "SHOW COLUMNS FROM `" . DB_PREFIX . "api_session` LIKE 'token'";
        $token_column_name = 'session_id';
        try {
            $columns_db_result = $this->db->query($columns_query);
            $columns_info      = $columns_db_result->row;
            if ($columns_info) {
                $token_column_name = 'token';
            }
        }
        catch (Exception $ex) {
        }
        $auth_query = "SELECT o.* FROM `" . DB_PREFIX . "api_session` AS o " . "WHERE o." . $token_column_name . " = '" . $token . "' " . "AND DATE_ADD(o.date_modified, INTERVAL 120 MINUTE) >= NOW()";
        try {
            $auth_db_result = $this->db->query($auth_query);
            $auth_info      = $auth_db_result->row;
            if ($auth_info) {
                // Verified
            } else {
                return array();
            }
        }
        catch (Exception $ex) {
        }
        
        if(!is_null($limit)){
            $limit =  " LIMIT ".$limit;
        }
        
        $query = "SELECT o.* FROM `" . DB_PREFIX . "order` AS o " . "WHERE o.order_status_id in (" .  $status . ") " . "AND (o.date_modified BETWEEN '" . $days . "' AND NOW()) ORDER BY o.order_id DESC".$limit;
        try {
            $order_query = $this->db->query($query);
        }
        catch (Exception $ex) {
            $error = $ex;
        }
        if (!empty($error)) {
            $json['error'] = $ex;
        }

        if ($order_query->num_rows) {
            foreach ($order_query->rows as $key => $value) {
                $row_id = $key;
                $order_id = $order_query->rows[$key]['order_id'];

                try {
                    // weight_kg: the product's weight converted from its own weight class to kg
                    // (NULL when the store has no kg class); Shipink keeps weights in kg.
                    $products = $this->db->query("SELECT op.*, p.sku, p.weight, p.weight * (SELECT kwc.value FROM " . DB_PREFIX . "weight_class kwc JOIN " . DB_PREFIX . "weight_class_description kwcd ON (kwcd.weight_class_id = kwc.weight_class_id) WHERE LOWER(kwcd.unit) = 'kg' LIMIT 1) / NULLIF(wc.value, 0) AS weight_kg FROM `" . DB_PREFIX . "order_product` as op JOIN " . DB_PREFIX . "product as p USING (product_id) LEFT JOIN " . DB_PREFIX . "weight_class wc ON (wc.weight_class_id = p.weight_class_id) WHERE op.order_id = '$order_id'");

                        $order_query->rows[$key]['line_item'] = $products->rows;

                        $item_counter = 0;
                        foreach ($products->rows as $product) {
                            try {
                                $product_options = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_option WHERE order_id = '" . (int)$order_id . "' AND order_product_id = '" . (int)$product['order_product_id'] . "'");

                                if (!is_null($product_options)) {
                                    $order_query->rows[$row_id]['line_item'][$item_counter]['product_options'] = $product_options->rows;

                                    $product_option_value_counter = 0;
                                    foreach ($product_options->rows as $product_option) {
                                        $product_option_value_id = $product_option['product_option_value_id'];
                                        $product_option_id = $product_option['product_option_id'];

                                        $product_option_values = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_option_value WHERE product_option_id = '" . (int)$product_option_id . "' AND product_option_value_id = '" . (int)$product_option_value_id . "'");

                                        $order_query->rows[$row_id]['line_item'][$item_counter]['product_options'][$product_option_value_counter]['product_options_value'] = $product_option_values->rows;

                                        unset($product_option_value_id);
                                        unset($product_option_id);
                                        unset($product_option_values);
                                        $product_option_value_counter++;
                                    }
                                }
                                unset($product_options);
                                $item_counter++;    
                            } catch (Exception $ex) {

                            }
                        }
                }
                catch (Exception $ex) {

                }

                unset($order_id);
                unset($products);
            }
            return $order_query->rows;
        } else {
            return array();
        }
    }
    
     public function getOrdersCount($status, $days, $token)
    {
        if (preg_match('/[^a-z0-9]/i', $token)) {
            return array();
        }
        $columns_query     = "SHOW COLUMNS FROM `" . DB_PREFIX . "api_session` LIKE 'token'";
        $token_column_name = 'session_id';
        try {
            $columns_db_result = $this->db->query($columns_query);
            $columns_info      = $columns_db_result->row;
            if ($columns_info) {
                $token_column_name = 'token';
            }
        }
        catch (Exception $ex) {
        }
        $auth_query = "SELECT o.* FROM `" . DB_PREFIX . "api_session` AS o " . "WHERE o." . $token_column_name . " = '" . $token . "' " . "AND DATE_ADD(o.date_modified, INTERVAL 120 MINUTE) >= NOW()";
        try {
            $auth_db_result = $this->db->query($auth_query);
            $auth_info      = $auth_db_result->row;
            if ($auth_info) {
                // Verified
            } else {
                return array();
            }
        }
        catch (Exception $ex) {
        }
        
        
        
        $query = "SELECT o.* FROM `" . DB_PREFIX . "order` AS o " . "WHERE o.order_status_id in (" .  $status . ") " . "AND (o.date_modified BETWEEN '" . $days . "' AND NOW()) ORDER BY o.order_id DESC";
        try {
            $order_query = $this->db->query($query);
        }
        catch (Exception $ex) {
            $error = $ex;
        }
        if (!empty($error)) {
            $json['error'] = $ex;
        }
        $data['totalCount'] = 0;
        if ($order_query->num_rows) {
            $data['totalCount'] =  $order_query->num_rows;
            return $data;
        } else {
            return $data;
        }
    }
    
    public function updateOrder($order_id, $tracking_details, $order_status_id, $notify, $override, $token)
    {
        
        if (preg_match('/[^a-z0-9]/i', $token)) {
            return array();
        }
        $columns_query     = "SHOW COLUMNS FROM `" . DB_PREFIX . "api_session` LIKE 'token'";
        $token_column_name = 'session_id';
        try {
            $columns_db_result = $this->db->query($columns_query);
            $columns_info      = $columns_db_result->row;
            if ($columns_info) {
                $token_column_name = 'token';
            }
        }
        catch (Exception $ex) {
        }
        $auth_query = "SELECT o.* FROM `" . DB_PREFIX . "api_session` AS o " . "WHERE o." . $token_column_name . " = '" . $token . "' " . "AND DATE_ADD(o.date_modified, INTERVAL 120 MINUTE) >= NOW()";
        try {
            $auth_db_result = $this->db->query($auth_query);
            $auth_info      = $auth_db_result->row;
            if ($auth_info) {
                // Verified
            } else {
                return array();
            }
        }
        catch (Exception $ex) {
        }
        $this->load->model('checkout/order');
        $order_info = $this->model_checkout_order->getOrder($order_id);
        if ($order_info) {
            $this->model_checkout_order->addOrderHistory($order_id, $order_status_id, $tracking_details, $notify, $override);
            $json['success'] = $this->language->get('Order has been updated successfully.');
            return $json;
        }
        return array();
    }

    // True for the token of a live API session of an enabled API user.
    // Anything else, a database error included, is false.
    private function authorized($token)
    {
        if (!is_string($token) || $token === '' || preg_match('/[^a-z0-9]/i', $token)) {
            return false;
        }
        try {
            $column = 'session_id';
            if ($this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "api_session` LIKE 'token'")->num_rows) {
                $column = 'token';
            }
            $session = $this->db->query("SELECT s.api_session_id FROM `" . DB_PREFIX . "api_session` AS s JOIN `" . DB_PREFIX . "api` AS a ON (a.api_id = s.api_id) WHERE s.`" . $column . "` = '" . $this->db->escape($token) . "' AND a.status = '1' AND DATE_ADD(s.date_modified, INTERVAL 120 MINUTE) >= NOW()");
            return $session->num_rows > 0;
        }
        catch (Exception $ex) {
            return false;
        }
    }

    private function failure($code, $description)
    {
        return array('error' => array('Code' => $code, 'Description' => $description));
    }

    // The order as a refund coupon is valued from it. The amounts are in the
    // store's own currency (base_currency), as OpenCart keeps them: a line's
    // total is the whole line without tax, its tax the tax of one unit.
    public function getCouponOrder($order_id, $token)
    {
        if (!$this->authorized($token)) {
            return $this->failure('401', 'token is not valid');
        }
        $order_id = (int)$order_id;
        $order = $this->db->query("SELECT order_id, email, currency_code, currency_value FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "' AND order_status_id > '0'");
        if (!$order->num_rows) {
            return $this->failure('404', 'order not found');
        }
        $json = $order->row;
        $json['base_currency'] = $this->config->get('config_currency');
        $json['line_item'] = $this->db->query("SELECT order_product_id, quantity, total, tax FROM `" . DB_PREFIX . "order_product` WHERE order_id = '" . $order_id . "' ORDER BY order_product_id")->rows;
        $json['totals'] = $this->db->query("SELECT code, value FROM `" . DB_PREFIX . "order_total` WHERE order_id = '" . $order_id . "' ORDER BY sort_order, order_total_id")->rows;
        return $json;
    }

    // Adds the coupon; $data holds the columns of the coupon table. A code the
    // store already has is answered as it is and nothing is added, so a call
    // repeated after a lost answer does not make a second coupon.
    public function saveCoupon($data, $token)
    {
        if (!$this->authorized($token)) {
            return $this->failure('401', 'token is not valid');
        }
        // A coupon is taken off a cart only while the coupon total is on
        // (total_coupon_status; coupon_status before 3.0).
        $on = $this->config->get('total_coupon_status');
        if ($on === null) {
            $on = $this->config->get('coupon_status');
        }
        if (!$on) {
            return $this->failure('409', 'coupons are switched off in this store');
        }

        $code = isset($data['code']) && is_string($data['code']) ? $data['code'] : '';
        if (!preg_match('/^[A-Za-z0-9-]{3,}$/', $code)) {
            return $this->failure('400', 'code is not valid');
        }
        $column = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "coupon` LIKE 'code'");
        if ($column->num_rows && preg_match('/\((\d+)\)/', $column->row['Type'], $length) && strlen($code) > (int)$length[1]) {
            return $this->failure('400', 'code is longer than this store keeps');
        }
        $type = isset($data['type']) ? $data['type'] : '';
        if ($type !== 'F' && $type !== 'P') {
            return $this->failure('400', 'type is not F or P');
        }
        if (!isset($data['discount']) || !is_numeric($data['discount']) || (float)$data['discount'] <= 0) {
            return $this->failure('400', 'discount is not more than zero');
        }
        foreach (array('date_start', 'date_end') as $day) {
            if (!isset($data[$day]) || !is_string($data[$day]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data[$day])) {
                return $this->failure('400', $day . ' is not a day');
            }
        }

        $existing = $this->db->query("SELECT coupon_id, code, discount, date_end FROM `" . DB_PREFIX . "coupon` WHERE code = '" . $this->db->escape($code) . "' ORDER BY coupon_id LIMIT 1");
        if ($existing->num_rows) {
            $json = $existing->row;
            $json['created'] = false;
            return $json;
        }

        $name  = isset($data['name']) && is_string($data['name']) ? substr($data['name'], 0, 128) : '';
        $total = isset($data['total']) && is_numeric($data['total']) ? (float)$data['total'] : 0;
        $flags = array();
        foreach (array('logged', 'shipping', 'uses_total', 'uses_customer', 'status') as $field) {
            $flags[$field] = isset($data[$field]) ? (int)$data[$field] : 0;
        }
        $this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET name = '" . $this->db->escape($name) . "', code = '" . $this->db->escape($code) . "', discount = '" . (float)$data['discount'] . "', type = '" . $type . "', total = '" . $total . "', logged = '" . $flags['logged'] . "', shipping = '" . $flags['shipping'] . "', date_start = '" . $this->db->escape($data['date_start']) . "', date_end = '" . $this->db->escape($data['date_end']) . "', uses_total = '" . $flags['uses_total'] . "', uses_customer = '" . $flags['uses_customer'] . "', status = '" . $flags['status'] . "', date_added = NOW()");

        $saved = $this->db->query("SELECT coupon_id, code, discount, date_end FROM `" . DB_PREFIX . "coupon` WHERE coupon_id = '" . (int)$this->db->getLastId() . "'");
        $json = $saved->row;
        $json['created'] = true;
        return $json;
    }
}
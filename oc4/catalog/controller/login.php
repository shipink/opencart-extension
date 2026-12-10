<?php
namespace Opencart\Catalog\Controller\Extension\ShipinkApi;
/**
 * Route extension/shipink_api/login (POST username, key; form fields or a
 * JSON body). OpenCart 4 has no api/login route of its own.
 */
class Login extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->model('extension/shipink_api/api');

		if (isset($this->request->post['username']) || isset($this->request->post['key'])) {
			$input = $this->request->post;
		} else {
			// Cleaned as OpenCart cleans form fields, which is how the
			// username was saved.
			$input = [];

			foreach ($this->model_extension_shipink_api_api->jsonBody() as $field => $value) {
				$input[$field] = is_string($value) ? trim(htmlspecialchars($value, ENT_COMPAT, 'UTF-8')) : $value;
			}
		}

		$this->model_extension_shipink_api_api->login($input);
	}
}

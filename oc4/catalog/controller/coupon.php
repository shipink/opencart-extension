<?php
namespace Opencart\Catalog\Controller\Extension\ShipinkApi;
/**
 * Route extension/shipink_api/coupon (POST JSON token and the coupon table's columns)
 */
class Coupon extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->model('extension/shipink_api/api');
		$this->model_extension_shipink_api_api->handle('coupon', $this->model_extension_shipink_api_api->jsonBody());
	}
}

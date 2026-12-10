<?php
namespace Opencart\Catalog\Controller\Extension\ShipinkApi;
/**
 * Route extension/shipink_api/orders (GET token, status, limit, days)
 */
class Orders extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->model('extension/shipink_api/api');
		$this->model_extension_shipink_api_api->handle('orders', $this->request->get);
	}
}

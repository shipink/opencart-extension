<?php
namespace Opencart\Catalog\Controller\Extension\ShipinkApi;
/**
 * Route extension/shipink_api/ordersCount (GET token, status, days)
 */
class OrdersCount extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->model('extension/shipink_api/api');
		$this->model_extension_shipink_api_api->handle('ordersCount', $this->request->get);
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\ShipinkApi;
/**
 * Route extension/shipink_api/update (POST JSON token, order_id, order_status_id, tracking_details, notify, override)
 */
class Update extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->model('extension/shipink_api/api');
		$this->model_extension_shipink_api_api->handle('update', $this->model_extension_shipink_api_api->jsonBody());
	}
}

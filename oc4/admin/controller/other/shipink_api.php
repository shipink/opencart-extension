<?php
namespace Opencart\Admin\Controller\Extension\ShipinkApi\Other;
/**
 * Extensions > Extensions > Other > Shipink: the switch that turns the
 * Shipink routes on and off.
 */
class ShipinkApi extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/shipink_api/other/shipink_api');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=other')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/shipink_api/other/shipink_api', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/shipink_api/other/shipink_api.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=other');

		$data['other_shipink_api_status'] = $this->config->get('other_shipink_api_status');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/shipink_api/other/shipink_api', $data));
	}

	public function save(): void {
		$this->load->language('extension/shipink_api/other/shipink_api');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/shipink_api/other/shipink_api')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('other_shipink_api', ['other_shipink_api_status' => empty($this->request->post['other_shipink_api_status']) ? 0 : 1]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}

<?php
class ControllerExtensionPaymentEdpay extends Controller {
	private $error = [];

	public function index() {
		$this->load->language('extension/payment/edpay');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] ?? '') === 'POST' && $this->validate()) {
			$settings = $this->request->post;
			// An empty password field means “keep the existing secret”.
			foreach (['payment_edpay_private_key', 'payment_edpay_webhook_secret'] as $secret) {
				if (($settings[$secret] ?? '') === '') {
					unset($settings[$secret]);
				}
			}
			$this->model_setting_setting->editSetting('payment_edpay', $settings);
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/payment/edpay', 'user_token=' . $this->session->data['user_token'], true));
			return;
		}

		$data['heading_title'] = $this->language->get('heading_title');
		$data['text_edit'] = $this->language->get('text_edit');
		$data['text_enabled'] = $this->language->get('text_enabled');
		$data['text_disabled'] = $this->language->get('text_disabled');
		$data['text_select'] = $this->language->get('text_select');
		$data['button_save'] = $this->language->get('button_save');
		$data['button_cancel'] = $this->language->get('button_cancel');
		$data['entry_status'] = $this->language->get('entry_status');
		$data['entry_title'] = $this->language->get('entry_title');
		$data['entry_public_key'] = $this->language->get('entry_public_key');
		$data['entry_private_key'] = $this->language->get('entry_private_key');
		$data['entry_api_url'] = $this->language->get('entry_api_url');
		$data['entry_webhook_secret'] = $this->language->get('entry_webhook_secret');
		$data['entry_webhook_tolerance'] = $this->language->get('entry_webhook_tolerance');
		$data['entry_order_status'] = $this->language->get('entry_order_status');
		$data['entry_geo_zone'] = $this->language->get('entry_geo_zone');
		$data['entry_sort_order'] = $this->language->get('entry_sort_order');
		$data['help_private_key'] = $this->language->get('help_private_key');
		$data['help_webhook_secret'] = $this->language->get('help_webhook_secret');
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true)],
			['text' => $data['heading_title'], 'href' => $this->url->link('extension/payment/edpay', 'user_token=' . $this->session->data['user_token'], true)]
		];
		$data['action'] = $this->url->link('extension/payment/edpay', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);
		$data['user_token'] = $this->session->data['user_token'];
		$fields = ['status', 'title', 'public_key', 'private_key', 'api_url', 'webhook_secret', 'webhook_tolerance_seconds', 'order_status_id', 'geo_zone_id', 'sort_order'];
		foreach ($fields as $field) {
			$key = 'payment_edpay_' . $field;
			$data[$key] = $this->request->post[$key] ?? $this->config->get($key);
		}
		if (!$data['payment_edpay_api_url']) $data['payment_edpay_api_url'] = 'https://api-pay.edutecka.com';
		if (!$data['payment_edpay_title']) $data['payment_edpay_title'] = 'EDPay';
		if ($data['payment_edpay_webhook_tolerance_seconds'] === null || $data['payment_edpay_webhook_tolerance_seconds'] === '') $data['payment_edpay_webhook_tolerance_seconds'] = '300';
		$data['payment_edpay_private_key'] = '';
		$data['payment_edpay_webhook_secret'] = '';

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/payment/edpay', $data));
	}

	public function install() {
		$this->load->model('extension/payment/edpay');
		$this->model_extension_payment_edpay->install();
	}

	public function uninstall() {
		$this->load->model('extension/payment/edpay');
		$this->model_extension_payment_edpay->uninstall();
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/payment/edpay')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}
		if (!empty($this->request->post['payment_edpay_status'])) {
			$public = trim($this->request->post['payment_edpay_public_key'] ?? '');
			$private = trim($this->request->post['payment_edpay_private_key'] ?? '') ?: trim((string)$this->config->get('payment_edpay_private_key'));
			$webhook = trim($this->request->post['payment_edpay_webhook_secret'] ?? '') ?: trim((string)$this->config->get('payment_edpay_webhook_secret'));
			if (!preg_match('/^pk_(test|live)_[a-fA-F0-9]{24}$/D', $public, $pm) || !preg_match('/^sk_(test|live)_[a-fA-F0-9]{64}$/D', $private, $sm) || $pm[1] !== $sm[1]) {
				$this->error['warning'] = $this->language->get('error_keys');
			}
			if ($webhook === '') $this->error['warning'] = $this->language->get('error_webhook');
			$url = trim($this->request->post['payment_edpay_api_url'] ?? '');
			if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)) $this->error['warning'] = $this->language->get('error_api_url');
		}
		return !$this->error;
	}
}

<?php
namespace Fcommerce\Admin\Controller\Extension\Skroutz\Feed;

use Fcommerce\System\Library\SettingForm;

/**
 * Class Skroutz
 *
 * Settings, for each store
 */
class Skroutz extends \Fcommerce\System\Engine\Controller {
	private const ROUTE = 'extension/skroutz/feed/skroutz';
	private const CODE = 'feed_skroutz';

	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		$this->load->model('setting/setting');
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');
		$this->load->model('catalog/option');
		$this->load->model('catalog/attribute');
		$this->load->model('localisation/stock_status');

		$saved = $this->model_setting_setting->getSetting(self::CODE, (int)($this->request->get['store_id'] ?? 0));

		$times = ['1' => $this->language->get('text_time_1'), '2' => $this->language->get('text_time_2'), '3' => $this->language->get('text_time_3'), '4' => $this->language->get('text_time_4')];

		$tabs = ['general' => [
			'feed_skroutz_status'  => ['type' => 'switch'],
			'feed_skroutz_item_id' => ['type' => 'select', 'options' => ['product_id' => $this->language->get('text_product_id'), 'model' => $this->language->get('text_model')]],
			'feed_skroutz_time'    => ['type' => 'select', 'options' => $times, 'default' => '2']
		]];

		foreach ($this->model_localisation_stock_status->getStockStatuses() as $stock_status) {
			$tabs['general']['feed_skroutz_time_' . $stock_status['stock_status_id']] = ['type' => 'select', 'options' => ['0' => $this->language->get('text_leave_out')] + $times, 'label' => sprintf($this->language->get('entry_time_empty'), $stock_status['name']), 'help' => $this->language->get('help_time_empty')];
		}

		$options = [];

		foreach ($this->model_catalog_option->getOptions(['sort' => 'od.name']) as $option) {
			if (in_array($option['type'], ['select', 'radio'])) {
				$options[(int)$option['option_id']] = $option['name'];
			}
		}

		$attributes = [0 => $this->language->get('text_none')];

		foreach ($this->model_catalog_attribute->getAttributes() as $attribute) {
			$attributes[(int)$attribute['attribute_id']] = $attribute['attribute_group'] . ' > ' . $attribute['name'];
		}

		$tabs['field'] = [
			'feed_skroutz_size'  => ['type' => 'checkboxes', 'options' => $options],
			'feed_skroutz_color' => ['type' => 'select', 'options' => $attributes],
			'feed_skroutz_brand' => ['type' => 'text', 'default' => 'OEM'],
			'feed_skroutz_specs' => ['type' => 'switch', 'default' => 1]
		];

		$products = [];

		foreach ((array)($saved['feed_skroutz_products'] ?? []) as $product_id) {
			$product_info = $this->model_catalog_product->getProduct((int)$product_id);

			if ($product_info) {
				$products[(int)$product_id] = $product_info['name'];
			}
		}

		$categories = [];

		foreach ($this->model_catalog_category->getCategories(['sort' => 'name']) as $category) {
			$categories[(int)$category['category_id']] = $category['name'];
		}

		$tabs['exclude'] = [
			'feed_skroutz_products'   => ['type' => 'products', 'options' => $products, 'placeholder' => $this->language->get('text_search')],
			'feed_skroutz_categories' => ['type' => 'checkboxes', 'options' => $categories]
		];

		return $tabs;
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('plugin/extension', $token . '&type=feed')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $token . '&store_id=' . $store_id)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['store_id'] = $store_id;
		$data['store_url'] = $this->url->link(self::ROUTE, $token . '&store_id=', true);

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $this->model_setting_setting->getSetting(self::CODE, $store_id), self::CODE . '_');

		$data['save'] = $this->url->link(self::ROUTE . '.save', $token . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('plugin/extension', $token . '&type=feed');

		$store_info = $store_id ? $this->model_setting_store->getStore($store_id) : [];

		$this->load->model('localisation/language');

		$data['feeds'] = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if ($language['status']) {
				$data['feeds'][] = ['name' => $language['name'], 'href' => ($store_info['url'] ?? HTTP_CATALOG) . 'index.php?route=' . self::ROUTE . '&language=' . $language['code']];
			}
		}

		$data['on'] = !empty($this->model_setting_setting->getSetting(self::CODE, $store_id)['feed_skroutz_status']);

		$data['notes'] = [];

		if ($this->model_setting_setting->getValue('config_customer_price', $store_id) ?: (!$store_id && $this->config->get('config_customer_price'))) {
			$data['notes'][] = $this->language->get('text_hidden');
		}

		if (!$this->currency->has('EUR')) {
			$data['notes'][] = $this->language->get('text_euro');
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('setting/setting');

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$json = [];

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post, $this->model_setting_setting->getSetting(self::CODE, $store_id));

		if (!$json) {
			// The next visit makes a new file
			array_map('unlink', glob(DIR_CACHE . 'skroutz.*.xml') ?: []);
		}

		if (!$json) {
			$this->model_setting_setting->editSetting(self::CODE, $values, $store_id);

			$json['success'] = $this->language->get('text_success');
		} elseif (!isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}

<?php
namespace Opencart\Admin\Controller\Extension\OcnYml\Feed;
/**
 * Class Yml
 *
 * YML feed for Yandex Market and Yandex Direct (Extensions > Feeds): what goes into the feed
 * of each store, its address, the reset of the cached file.
 *
 * @package Opencart\Admin\Controller\Extension\OcnYml\Feed
 */
class Yml extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_yml/feed/yml';
	private const HISTORY_KIND = 'yml';
	private const HISTORY_SOURCE = ['type' => 'setting', 'group' => 'feed_yml', 'stores' => true];

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_yml/kit/settings_history');

		if ($this->user->hasPermission('modify', self::ROUTE)) {
			$this->load->model('extension/ocn_yml/kit/setup');
			$this->model_extension_ocn_yml_kit_setup->ensure();
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$store_id = max(0, $this->storeId());

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', $token)
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', $token . '&type=feed')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/ocn_yml/feed/yml', $token . '&store_id=' . $store_id)
		];

		$data['save'] = $this->url->link('extension/ocn_yml/feed/yml.save', $token . '&store_id=' . $store_id);
		$data['refresh'] = $this->url->link('extension/ocn_yml/feed/yml.refresh', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=feed');

		// Stores: one of them without its own settings takes those of the default store.
		$this->load->model('setting/setting');

		$stores = [0 => ['name' => (string)$this->config->get('config_name'), 'url' => HTTP_CATALOG]];

		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[(int)$store['store_id']] = ['name' => $store['name'], 'url' => $store['url']];
		}

		$data['stores'] = [];

		foreach ($stores as $id => $store) {
			$data['stores'][] = [
				'store_id' => $id,
				'name'     => $store['name'] . ($id == 0 ? strip_tags($this->language->get('text_default')) : ''),
				'href'     => $this->url->link('extension/ocn_yml/feed/yml', $token . '&store_id=' . $id)
			];
		}

		$data['store_id'] = $store_id;
		$data['config_name'] = $stores[$store_id]['name'];

		$setting = $this->model_setting_setting->getSetting('feed_yml', $store_id);

		$data['own'] = $store_id == 0 || $setting;

		if (!$setting) {
			$setting = $this->model_setting_setting->getSetting('feed_yml', 0);
		}

		foreach ($this->getDefaults() as $key => $value) {
			$data[$key] = $setting[$key] ?? $value;
		}

		$data['feed_yml_categories'] = array_map('intval', (array)$data['feed_yml_categories']);

		// Address of the feed: /yml.xml needs SEO URLs (the server passes the address to OpenCart).
		$url = rtrim((string)$stores[$store_id]['url'], '/') . '/';

		$data['feed_url'] = $url . 'index.php?route=extension/ocn_yml/feed/yml';
		$data['feed_seo_url'] = $this->model_setting_setting->getValue('config_seo_url', $store_id) || $this->config->get('config_seo_url') ? $url . 'yml.xml' : '';

		$this->load->model('localisation/currency');

		$data['currencies'] = [];

		foreach ($this->model_localisation_currency->getCurrencies() as $currency) {
			if ($currency['status']) {
				$data['currencies'][] = ['code' => $currency['code'], 'title' => $currency['title']];
			}
		}

		// Categories with their path, for the choice.
		$this->load->model('catalog/category');

		$data['categories'] = [];

		foreach ($this->model_catalog_category->getCategories(['sort' => 'name', 'order' => 'ASC']) as $category) {
			$data['categories'][] = [
				'category_id' => (int)$category['category_id'],
				'name'        => $category['name']
			];
		}

		$this->load->model('extension/ocn_yml/kit/version');
		$data['version_panel'] = $this->model_extension_ocn_yml_kit_version->panel(self::ROUTE);
		$data['settings_history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $token);
		$view = DIR_EXTENSION . 'ocn_yml/admin/view/';
		$data['settings_history_revision'] = filemtime($view . 'javascript/kit/settings-history.js');
		$data['editor_revision'] = filemtime($view . 'javascript/yml.js');
		$this->document->addStyle('../extension/ocn_yml/admin/view/stylesheet/kit/settings-history.css?v=' . filemtime($view . 'stylesheet/kit/settings-history.css'));

		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_yml/system/library/kit/notice.php')((string)$this->config->get('config_language_admin'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_yml/feed/yml', $data));
	}

	/**
	 * Save the settings of a store. The cached feeds go, the next request writes them again.
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/ocn_yml/feed/yml');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_yml/feed/yml')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$store_id = $this->storeId();

		if ($store_id < 0) {
			$json['error']['warning'] = $this->language->get('error_store');
		}

		$post = $this->request->post;

		$utm = trim(html_entity_decode((string)($post['feed_yml_utm'] ?? ''), ENT_QUOTES, 'UTF-8'), " ?&");

		if ($utm !== '' && !preg_match('/^[A-Za-z0-9_.~%-]+=[^&\s]*(&[A-Za-z0-9_.~%-]+=[^&\s]*)*$/', $utm)) {
			$json['error']['utm'] = $this->language->get('error_utm');
		}

		$cache = trim((string)($post['feed_yml_cache'] ?? ''));

		if (!preg_match('/^\d{1,5}$/', $cache)) {
			$json['error']['cache'] = $this->language->get('error_cache');
		}

		if (!$json) {
			$stock = (string)($post['feed_yml_stock'] ?? '');

			$setting = [
				'feed_yml_status'      => !empty($post['feed_yml_status']) ? '1' : '0',
				'feed_yml_name'        => mb_substr(trim((string)($post['feed_yml_name'] ?? '')), 0, 255),
				'feed_yml_company'     => mb_substr(trim((string)($post['feed_yml_company'] ?? '')), 0, 255),
				'feed_yml_currency'    => preg_replace('/[^A-Z]/', '', (string)($post['feed_yml_currency'] ?? '')),
				'feed_yml_categories'  => array_values(array_unique(array_filter(array_map('intval', (array)($post['feed_yml_categories'] ?? []))))),
				'feed_yml_stock'       => in_array($stock, ['all', 'available']) ? $stock : 'all',
				'feed_yml_description' => !empty($post['feed_yml_description']) ? '1' : '0',
				'feed_yml_params'      => !empty($post['feed_yml_params']) ? '1' : '0',
				'feed_yml_utm'         => $utm,
				'feed_yml_cache'       => (string)(int)$cache
			];

			$this->load->model('setting/setting');

			$this->load->model('extension/ocn_yml/kit/settings_history');
			$history = $this->model_extension_ocn_yml_kit_settings_history;
			$before = $history->read(self::HISTORY_KIND, $store_id, self::HISTORY_SOURCE);
			$this->model_setting_setting->editSetting('feed_yml', $setting, $store_id);
			$history->record(self::HISTORY_KIND, $store_id, $before, self::HISTORY_SOURCE);

			$this->clearCache();

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The cached feeds go: the next request writes them from the catalog as it is now.
	 *
	 * @return void
	 */
	public function refresh(): void {
		$this->load->language('extension/ocn_yml/feed/yml');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_yml/feed/yml')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->clearCache();

			$json['success'] = $this->language->get('text_refreshed');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function storeId(): int {
		$this->load->model('setting/store');
		$id = filter_var($this->request->get['store_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

		return $id !== false && (!$id || $this->model_setting_store->getStore($id)) ? $id : -1;
	}

	public function release(): void {
		$this->load->model('extension/ocn_yml/kit/version');
		$this->model_extension_ocn_yml_kit_version->endpoint(self::ROUTE);
	}

	public function settingsHistory(): void {
		$this->load->model('extension/ocn_yml/kit/settings_history');
		$this->model_extension_ocn_yml_kit_settings_history->handle(self::HISTORY_KIND, self::HISTORY_SOURCE + [
			'write' => function (array $settings, int $id): void {
				$this->load->model('setting/setting');
				$this->model_setting_setting->editSetting('feed_yml', $settings, $id);
				$this->clearCache();
			}
		]);
	}

	/**
	 * Install: events and the settings by default; the feed is off until it is turned on.
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/feed')) {
			return;
		}

		$this->load->model('extension/ocn_yml/kit/setup');
		$this->model_extension_ocn_yml_kit_setup->install();

		$config = $this->getPackageConfig();

		$this->load->model('setting/event');

		foreach ($config['ocn_yml_events'] as $event) {
			$this->model_setting_event->deleteEventByCode($event['code']);
			$this->model_setting_event->addEvent($event);
		}

		$this->load->model('setting/setting');

		if (!$this->model_setting_setting->getSetting('feed_yml', 0)) {
			$this->model_setting_setting->editSetting('feed_yml', $config['ocn_yml_settings']);
		}
	}

	/**
	 * Uninstall: the events and the cached feeds go, OpenCart deletes the settings.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/feed')) {
			return;
		}

		$this->load->model('extension/ocn_yml/kit/setup');
		$this->model_extension_ocn_yml_kit_setup->uninstall();

		$this->load->model('setting/event');

		foreach ($this->getPackageConfig()['ocn_yml_events'] as $event) {
			$this->model_setting_event->deleteEventByCode($event['code']);
		}

		$this->clearCache();
	}

	/**
	 * Deletes the cached feeds of all stores.
	 *
	 * @return void
	 */
	private function clearCache(): void {
		foreach (glob(DIR_CACHE . 'ocn_yml/yml.*.xml') ?: [] as $file) {
			@unlink($file);
		}
	}

	/**
	 * Settings by default.
	 *
	 * @return array<string, mixed>
	 */
	private function getDefaults(): array {
		return $this->getPackageConfig()['ocn_yml_settings'];
	}

	/**
	 * Events and settings of the package.
	 *
	 * @return array<string, mixed>
	 */
	private function getPackageConfig(): array {
		$_ = [];

		require DIR_EXTENSION . 'ocn_yml/system/config/yml.php';

		return $_;
	}
}

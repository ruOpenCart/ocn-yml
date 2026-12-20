<?php
namespace Opencart\Catalog\Controller\Extension\OcnYml\Feed;
/**
 * Class Yml
 *
 * YML feed of the store for Yandex Market and Yandex Direct: /yml.xml, or
 * index.php?route=extension/ocn_yml/feed/yml. Products of the store in its language, prices in
 * the currency of the settings. The file is kept in the cache for the minutes of the settings
 * and written again by the first request after them.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnYml\Feed
 */
class Yml extends \Opencart\System\Engine\Controller {
	/**
	 * Products read at once.
	 */
	private const PAGE = 500;

	/**
	 * Pictures of an offer at most.
	 */
	private const PICTURES = 10;

	/**
	 * Characters of a description at most.
	 */
	private const DESCRIPTION = 3000;

	/**
	 * Event before the not found page (the home page while SEO URLs are off): /yml.xml is the
	 * feed.
	 *
	 * catalog/controller/error/not_found/before, catalog/controller/common/home/before
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function route(string &$route, array &$args): void {
		if ($this->config->get('feed_yml_status') && ($this->request->get['_route_'] ?? '') === 'yml.xml') {
			$route = 'extension/ocn_yml/feed/yml';
		}
	}

	/**
	 * The feed.
	 *
	 * @return void
	 */
	public function index(): void {
		if (!$this->config->get('feed_yml_status')) {
			$this->load->controller('error/not_found');

			return;
		}

		$currency = $this->getCurrency();

		// Startup replaces the configured group with the current shopper's group.
		// This public feed must always use the store default, including on a cache miss.
		$this->load->model('setting/setting');
		$store = (int)$this->config->get('config_store_id');
		$group = (int)$this->model_setting_setting->getValue('config_customer_group_id', $store);
		if (!$group && $store) {
			$group = (int)$this->model_setting_setting->getValue('config_customer_group_id');
		}

		$file = DIR_CACHE . 'ocn_yml/yml.' . (int)$this->config->get('config_store_id') . '.' . preg_replace('/[^a-z0-9-]/', '', (string)$this->config->get('config_language')) . '.' . $currency . '.group-' . $group . '.xml';

		$minutes = (int)$this->config->get('feed_yml_cache');

		if ($minutes <= 0 || !is_file($file) || filemtime($file) <= time() - $minutes * 60) {
			if (!is_dir(dirname($file))) {
				@mkdir(dirname($file), 0777, true);
			}

			// One request writes the file, the others wait for it.
			$lock = @fopen($file . '.lock', 'c');

			if ($lock) {
				flock($lock, LOCK_EX);
			}

			clearstatcache(true, $file);

			if ($minutes <= 0 || !is_file($file) || filemtime($file) <= time() - $minutes * 60) {
				if (function_exists('set_time_limit')) {
					@set_time_limit(0);
				}

				$current = $this->config->get('config_customer_group_id');
				try {
					$this->config->set('config_customer_group_id', $group);
					$this->write($file . '.tmp', $currency);
				} finally {
					$this->config->set('config_customer_group_id', $current);
				}

				@rename($file . '.tmp', $file);
			}

			if ($lock) {
				flock($lock, LOCK_UN);
				fclose($lock);
			}
		}

		clearstatcache(true, $file);

		$modified = (int)filemtime($file);

		// The file goes out as it is read, not through the response: a feed of a large catalog
		// takes tens of megabytes.
		header('Content-Type: application/xml; charset=utf-8');
		header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');

		$since = strtotime((string)($this->request->server['HTTP_IF_MODIFIED_SINCE'] ?? ''));

		if ($since && $since >= $modified) {
			http_response_code(304);

			return;
		}

		header('Content-Length: ' . filesize($file));

		if (($this->request->server['REQUEST_METHOD'] ?? 'GET') != 'HEAD') {
			readfile($file);
		}
	}

	/**
	 * Writes the feed into a file.
	 *
	 * @param string $file
	 * @param string $currency
	 *
	 * @return void
	 */
	private function write(string $file, string $currency): void {
		$this->load->model('extension/ocn_yml/feed/yml');

		$model = $this->model_extension_ocn_yml_feed_yml;

		$url = rtrim((string)$this->config->get('config_url'), '/') . '/';

		$xml = new \XMLWriter();
		$xml->openUri($file);
		$xml->setIndent(true);
		$xml->setIndentString("\t");
		$xml->startDocument('1.0', 'UTF-8');

		$xml->startElement('yml_catalog');
		// RFC 3339 with the time zone, as Market asks.
		$xml->writeAttribute('date', date('Y-m-d\TH:iP'));

		$xml->startElement('shop');
		$xml->writeElement('name', $this->getText((string)$this->config->get('feed_yml_name') ?: (string)$this->config->get('config_name')));
		$xml->writeElement('company', $this->getText((string)$this->config->get('feed_yml_company') ?: (string)$this->config->get('config_owner')));
		$xml->writeElement('url', $url);
		$xml->writeElement('platform', 'OpenCart');
		$xml->writeElement('version', VERSION);

		if ($this->config->get('config_email')) {
			$xml->writeElement('email', (string)$this->config->get('config_email'));
		}

		$xml->startElement('currencies');
		$xml->startElement('currency');
		$xml->writeAttribute('id', $currency == 'RUB' ? 'RUR' : $currency);
		$xml->writeAttribute('rate', '1');
		$xml->endElement();
		$xml->endElement();

		$categories = $model->getCategories((array)$this->config->get('feed_yml_categories'));

		$xml->startElement('categories');

		foreach ($categories as $category) {
			$xml->startElement('category');
			$xml->writeAttribute('id', (string)$category['category_id']);

			if ($category['parent_id'] && isset($categories[$category['parent_id']])) {
				$xml->writeAttribute('parentId', (string)$category['parent_id']);
			}

			$xml->text($category['name']);
			$xml->endElement();
		}

		$xml->endElement();

		// Products of the chosen categories; with no choice, products with no category too.
		$offer_categories = array_keys(array_filter($categories, fn(array $category): bool => $category['offers']));
		$chosen = (array)$this->config->get('feed_yml_categories') ? $offer_categories : [];

		$kg = $model->getClassId('weight_class', ['kg', 'кг']);
		$cm = $model->getClassId('length_class', ['cm', 'см']);

		$utm = trim((string)$this->config->get('feed_yml_utm'), " ?&");

		$xml->startElement('offers');

		$after = 0;

		do {
			$products = $model->getProducts($chosen, (string)$this->config->get('feed_yml_stock') == 'available', $after, self::PAGE);

			if (!$products) {
				break;
			}

			$product_ids = array_map('intval', array_column($products, 'product_id'));

			$after = (int)end($product_ids);

			// Extensions that read the keywords of a list of products for its links (ocn_seo)
			// listen to getProducts of the product model.
			$route = 'catalog/product.getProducts';
			$args = [];

			$this->event->trigger('model/catalog/product.getProducts/after', [&$route, &$args, &$products]);

			$product_categories = $model->getProductCategories($product_ids, $offer_categories);
			$images = $model->getImages($product_ids);
			$codes = $model->getCodes($product_ids);
			$attributes = $this->config->get('feed_yml_params') ? $model->getAttributes($product_ids) : [];

			foreach ($products as $product) {
				$product_id = (int)$product['product_id'];

				$this->writeOffer($xml, $product, [
					'category_id' => $product_categories[$product_id] ?? 0,
					'images'      => $images[$product_id] ?? [],
					'codes'       => $codes[$product_id] ?? [],
					'attributes'  => $attributes[$product_id] ?? [],
					'currency'    => $currency,
					'utm'         => $utm,
					'kg'          => $kg,
					'cm'          => $cm
				]);
			}

			$xml->flush();
		} while (count($products) == self::PAGE);

		$xml->endElement();

		$xml->endElement();
		$xml->endElement();
		$xml->endDocument();
		$xml->flush();
	}

	/**
	 * One offer.
	 *
	 * @param \XMLWriter           $xml
	 * @param array<string, mixed> $product
	 * @param array<string, mixed> $extra category_id, images, codes, attributes, currency, utm, kg, cm
	 *
	 * @return void
	 */
	private function writeOffer(\XMLWriter $xml, array $product, array $extra): void {
		$product_id = (int)$product['product_id'];

		$base = (float)($product['discount'] ?: $product['price']);
		$special = (float)$product['special'];

		$price = $this->getPrice($special > 0 && $special < $base ? $special : $base, (int)$product['tax_class_id'], $extra['currency']);
		$oldprice = $special > 0 && $special < $base ? $this->getPrice($base, (int)$product['tax_class_id'], $extra['currency']) : 0.0;

		if ($price <= 0) {
			return;
		}

		$link = str_replace('&amp;', '&', $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id));

		if ($extra['utm'] !== '') {
			$link .= (str_contains($link, '?') ? '&' : '?') . $extra['utm'];
		}

		$xml->startElement('offer');
		$xml->writeAttribute('id', (string)$product_id);
		$xml->writeAttribute('available', (int)$product['quantity'] > 0 ? 'true' : 'false');

		$xml->writeElement('name', $this->getText((string)$product['name']));
		$xml->writeElement('url', $link);
		$xml->writeElement('price', $this->getNumber($price));

		if ($oldprice > $price) {
			$xml->writeElement('oldprice', $this->getNumber($oldprice));
		}

		$xml->writeElement('currencyId', $extra['currency'] == 'RUB' ? 'RUR' : $extra['currency']);

		if ($extra['category_id']) {
			$xml->writeElement('categoryId', (string)$extra['category_id']);
		}

		$pictures = 0;

		foreach (array_merge([(string)$product['image']], $extra['images']) as $image) {
			if ($pictures < self::PICTURES && $image !== '' && is_file(DIR_IMAGE . $image)) {
				$xml->writeElement('picture', $this->getImageUrl($image));

				$pictures++;
			}
		}

		if ((string)$product['manufacturer'] !== '') {
			$xml->writeElement('vendor', $this->getText((string)$product['manufacturer']));
		}

		// Part number of the manufacturer, else the model.
		$vendor_code = $this->getText((string)($extra['codes']['MPN'][0] ?? '')) ?: $this->getText((string)$product['model']);

		if ($vendor_code !== '') {
			$xml->writeElement('vendorCode', $vendor_code);
		}

		if ($this->config->get('feed_yml_description')) {
			$description = $this->getDescription((string)$product['description']);

			if ($description !== '') {
				$xml->writeElement('description', $description);
			}
		}

		$weight = (float)$product['weight'];

		if ($weight > 0 && $extra['kg']) {
			$weight = $this->weight->convert($weight, (int)$product['weight_class_id'], $extra['kg']);

			if ($weight > 0) {
				$xml->writeElement('weight', $this->getNumber($weight, 3));
			}
		}

		$dimensions = [(float)$product['length'], (float)$product['width'], (float)$product['height']];

		if ($extra['cm'] && min($dimensions) > 0) {
			$xml->writeElement('dimensions', implode('/', array_map(fn(float $value): string => $this->getNumber($this->length->convert($value, (int)$product['length_class_id'], $extra['cm']), 3), $dimensions)));
		}

		// Barcodes: EAN-13, EAN-8, UPC-A, UPC-E, JAN; ISBN-13 is an EAN-13 too.
		$barcodes = [];

		foreach (['EAN', 'UPC', 'JAN', 'ISBN'] as $key) {
			foreach ($extra['codes'][$key] ?? [] as $code) {
				$code = str_replace([' ', '-'], '', $code);

				if (preg_match('/^(\d{8}|\d{12,13})$/', $code)) {
					$barcodes[$code] = true;
				}
			}
		}

		foreach (array_keys($barcodes) as $code) {
			$xml->writeElement('barcode', (string)$code);
		}

		$xml->writeElement('count', (string)max(0, (int)$product['quantity']));

		foreach ($extra['attributes'] as $attribute) {
			$text = $this->getText($attribute['text']);

			if ($attribute['name'] !== '' && $text !== '') {
				$xml->startElement('param');
				$xml->writeAttribute('name', $this->getText($attribute['name']));
				$xml->text($text);
				$xml->endElement();
			}
		}

		$xml->endElement();
	}

	/**
	 * Price as the store shows it: with the tax if prices are shown with it, in the currency of
	 * the feed.
	 *
	 * @param float  $price
	 * @param int    $tax_class_id
	 * @param string $currency
	 *
	 * @return float
	 */
	private function getPrice(float $price, int $tax_class_id, string $currency): float {
		return round((float)$this->currency->format($this->tax->calculate($price, $tax_class_id, (bool)$this->config->get('config_tax')), $currency, 0, false), (int)$this->currency->getDecimalPlace($currency));
	}

	/**
	 * Currency of the feed: of the settings if the store has it enabled, else of the store.
	 *
	 * @return string
	 */
	private function getCurrency(): string {
		$currency = (string)$this->config->get('feed_yml_currency');

		if ($currency !== '') {
			$this->load->model('localisation/currency');

			if ($this->model_localisation_currency->getCurrencyByCode($currency)) {
				return $currency;
			}
		}

		return (string)$this->config->get('config_currency');
	}

	/**
	 * Link of an image of the store, its path encoded.
	 *
	 * @param string $image
	 *
	 * @return string
	 */
	private function getImageUrl(string $image): string {
		return rtrim((string)$this->config->get('config_url'), '/') . '/image/' . implode('/', array_map('rawurlencode', explode('/', $image)));
	}

	/**
	 * Description as text: no tags, single spaces, at most DESCRIPTION characters, cut at a
	 * word.
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	private function getDescription(string $html): string {
		$html = html_entity_decode($html, ENT_QUOTES, 'UTF-8');
		$html = (string)preg_replace('#<(br|/p|/div|/li|/h[1-6])\b[^>]*>#i', "\n", $html);

		$text = $this->getText(strip_tags($html));

		if (mb_strlen($text) > self::DESCRIPTION) {
			$text = mb_substr($text, 0, self::DESCRIPTION - 1);
			$text = (string)preg_replace('/\s+\S*$/u', '', $text) . '…';
		}

		return $text;
	}

	/**
	 * Text of the store as it is shown: entities decoded, no control characters, single
	 * spaces.
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private function getText(string $text): string {
		$text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
		$text = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

		return trim((string)preg_replace('/\s+/u', ' ', $text));
	}

	/**
	 * Number with a point and no trailing zeros.
	 *
	 * @param float $value
	 * @param int   $decimals
	 *
	 * @return string
	 */
	private function getNumber(float $value, int $decimals = 2): string {
		$number = number_format($value, $decimals, '.', '');

		return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
	}
}

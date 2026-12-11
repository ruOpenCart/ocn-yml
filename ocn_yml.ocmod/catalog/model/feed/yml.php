<?php
namespace Opencart\Catalog\Model\Extension\OcnYml\Feed;
/**
 * Class Yml
 *
 * Data of the YML feed: categories and products of the store in its language, read in pages.
 *
 * @package Opencart\Catalog\Model\Extension\OcnYml\Feed
 */
class Yml extends \Opencart\System\Engine\Model {
	/**
	 * Enabled categories of the store. With a choice: the chosen ones, their subcategories and
	 * their parents (for parentId).
	 *
	 * @param array<int, int> $chosen ids, empty for all
	 *
	 * @return array<int, array{category_id: int, parent_id: int, name: string, offers: bool}> by id, parents first; offers: its products go in
	 */
	public function getCategories(array $chosen): array {
		$query = $this->db->query("SELECT `c`.`category_id`, `c`.`parent_id`, `cd`.`name`, (SELECT MAX(`cp`.`level`) FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = `c`.`category_id`) AS `level` FROM `" . DB_PREFIX . "category` `c` JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cd`.`category_id` = `c`.`category_id` AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `c`.`category_id` AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "') WHERE `c`.`status` = '1' ORDER BY `level`, `c`.`sort_order`, `cd`.`name`");

		$categories = [];

		foreach ($query->rows as $row) {
			$categories[(int)$row['category_id']] = [
				'category_id' => (int)$row['category_id'],
				'parent_id'   => (int)$row['parent_id'],
				'name'        => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
				'offers'      => true
			];
		}

		// A category whose parent is off is off too: the store does not show it.
		foreach ($categories as $category_id => $category) {
			if ($category['parent_id'] && !isset($categories[$category['parent_id']])) {
				unset($categories[$category_id]);
			}
		}

		$chosen = array_flip(array_map('intval', $chosen));

		if (!$chosen) {
			return $categories;
		}

		// Parents come first, so a subcategory sees whether its parent is in.
		foreach ($categories as $category_id => $category) {
			$categories[$category_id]['offers'] = isset($chosen[$category_id]) || ($category['parent_id'] && $categories[$category['parent_id']]['offers']);
		}

		$keep = [];

		foreach ($categories as $category_id => $category) {
			if ($category['offers']) {
				for ($id = $category_id; $id && !isset($keep[$id]); $id = $categories[$id]['parent_id']) {
					$keep[$id] = true;
				}
			}
		}

		return array_intersect_key($categories, $keep);
	}

	/**
	 * A page of products of the store, by id after the last one of the previous page.
	 *
	 * @param array<int, int> $category_ids products in one of these categories, empty for all
	 * @param bool            $available    only products in stock
	 * @param int             $after        last id of the previous page
	 * @param int             $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getProducts(array $category_ids, bool $available, int $after, int $limit): array {
		$customer_group_id = (int)$this->config->get('config_customer_group_id');

		$discount = "(SELECT (CASE WHEN `pd2`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`pd2`.`price` / 100))) WHEN `pd2`.`type` = 'S' THEN (`p`.`price` - `pd2`.`price`) ELSE `pd2`.`price` END) FROM `" . DB_PREFIX . "product_discount` `pd2` WHERE `pd2`.`product_id` = `p`.`product_id` AND `pd2`.`customer_group_id` = '" . $customer_group_id . "' AND `pd2`.`quantity` = '1' AND `pd2`.`special` = '0' AND ((`pd2`.`date_start` = '0000-00-00' OR `pd2`.`date_start` < NOW()) AND (`pd2`.`date_end` = '0000-00-00' OR `pd2`.`date_end` > NOW())) ORDER BY `pd2`.`priority` ASC, `pd2`.`price` ASC LIMIT 1) AS `discount`";
		$special = "(SELECT (CASE WHEN `ps`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`ps`.`price` / 100))) WHEN `ps`.`type` = 'S' THEN (`p`.`price` - `ps`.`price`) ELSE `ps`.`price` END) FROM `" . DB_PREFIX . "product_discount` `ps` WHERE `ps`.`product_id` = `p`.`product_id` AND `ps`.`customer_group_id` = '" . $customer_group_id . "' AND `ps`.`quantity` = '1' AND `ps`.`special` = '1' AND ((`ps`.`date_start` = '0000-00-00' OR `ps`.`date_start` < NOW()) AND (`ps`.`date_end` = '0000-00-00' OR `ps`.`date_end` > NOW())) ORDER BY `ps`.`priority` ASC, `ps`.`price` ASC LIMIT 1) AS `special`";

		$sql = "SELECT `p`.`product_id`, `p`.`master_id`, `p`.`model`, `p`.`quantity`, `p`.`image`, `p`.`manufacturer_id`, `p`.`price`, `p`.`tax_class_id`, `p`.`weight`, `p`.`weight_class_id`, `p`.`length`, `p`.`width`, `p`.`height`, `p`.`length_class_id`, `pd`.`name`, `pd`.`description`, `m`.`name` AS `manufacturer`, " . $discount . ", " . $special . " FROM `" . DB_PREFIX . "product` `p` JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p`.`product_id` AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "') JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` `m` ON (`m`.`manufacturer_id` = `p`.`manufacturer_id`) WHERE `p`.`status` = '1' AND `p`.`date_available` <= NOW() AND `p`.`product_id` > '" . (int)$after . "'";

		if ($available) {
			$sql .= " AND `p`.`quantity` > '0'";
		}

		if ($category_ids) {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_category` `p2c` WHERE `p2c`.`product_id` = `p`.`product_id` AND `p2c`.`category_id` IN (" . implode(',', array_map('intval', $category_ids)) . "))";
		}

		$sql .= " ORDER BY `p`.`product_id` LIMIT " . (int)$limit;

		return $this->db->query($sql)->rows;
	}

	/**
	 * Categories of products: of each, the deepest of the given ones.
	 *
	 * @param array<int, int> $product_ids
	 * @param array<int, int> $category_ids
	 *
	 * @return array<int, int> category id by product id
	 */
	public function getProductCategories(array $product_ids, array $category_ids): array {
		if (!$product_ids || !$category_ids) {
			return [];
		}

		$query = $this->db->query("SELECT `p2c`.`product_id`, `p2c`.`category_id`, (SELECT MAX(`cp`.`level`) FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = `p2c`.`category_id`) AS `level` FROM `" . DB_PREFIX . "product_to_category` `p2c` WHERE `p2c`.`product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ") AND `p2c`.`category_id` IN (" . implode(',', array_map('intval', $category_ids)) . ") ORDER BY `level` DESC, `p2c`.`category_id` ASC");

		$categories = [];

		foreach ($query->rows as $row) {
			if (!isset($categories[(int)$row['product_id']])) {
				$categories[(int)$row['product_id']] = (int)$row['category_id'];
			}
		}

		return $categories;
	}

	/**
	 * Additional images of products in their order.
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<int, string>> paths by product id
	 */
	public function getImages(array $product_ids): array {
		if (!$product_ids) {
			return [];
		}

		$query = $this->db->query("SELECT `product_id`, `image` FROM `" . DB_PREFIX . "product_image` WHERE `product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ") ORDER BY `product_id`, `sort_order`, `product_image_id`");

		$images = [];

		foreach ($query->rows as $row) {
			$images[(int)$row['product_id']][] = (string)$row['image'];
		}

		return $images;
	}

	/**
	 * Codes of products (Catalog > Products > Data): EAN, UPC, JAN, MPN and others.
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<string, array<int, string>>> values by code by product id
	 */
	public function getCodes(array $product_ids): array {
		if (!$product_ids) {
			return [];
		}

		$query = $this->db->query("SELECT `product_id`, `code`, `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ") AND `value` != '' ORDER BY `product_code_id`");

		$codes = [];

		foreach ($query->rows as $row) {
			$codes[(int)$row['product_id']][strtoupper((string)$row['code'])][] = trim(html_entity_decode((string)$row['value'], ENT_QUOTES, 'UTF-8'));
		}

		return $codes;
	}

	/**
	 * Attributes of products in the language of the store: name and text.
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<int, array{name: string, text: string}>> by product id
	 */
	public function getAttributes(array $product_ids): array {
		if (!$product_ids) {
			return [];
		}

		$language_id = (int)$this->config->get('config_language_id');

		$query = $this->db->query("SELECT `pa`.`product_id`, `ad`.`name`, `pa`.`text` FROM `" . DB_PREFIX . "product_attribute` `pa` JOIN `" . DB_PREFIX . "attribute` `a` ON (`a`.`attribute_id` = `pa`.`attribute_id`) JOIN `" . DB_PREFIX . "attribute_description` `ad` ON (`ad`.`attribute_id` = `pa`.`attribute_id` AND `ad`.`language_id` = '" . $language_id . "') LEFT JOIN `" . DB_PREFIX . "attribute_group` `ag` ON (`ag`.`attribute_group_id` = `a`.`attribute_group_id`) WHERE `pa`.`product_id` IN (" . implode(',', array_map('intval', $product_ids)) . ") AND `pa`.`language_id` = '" . $language_id . "' ORDER BY `pa`.`product_id`, `ag`.`sort_order`, `a`.`sort_order`, `ad`.`name`");

		$attributes = [];

		foreach ($query->rows as $row) {
			$attributes[(int)$row['product_id']][] = [
				'name' => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
				'text' => html_entity_decode((string)$row['text'], ENT_QUOTES, 'UTF-8')
			];
		}

		return $attributes;
	}

	/**
	 * Id of the weight or length class of a unit: kg, cm.
	 *
	 * @param string             $table  weight_class or length_class
	 * @param array<int, string> $units
	 *
	 * @return int 0 if the store has none
	 */
	public function getClassId(string $table, array $units): int {
		$table = $table == 'length_class' ? 'length_class' : 'weight_class';

		$query = $this->db->query("SELECT `" . $table . "_id` AS `id` FROM `" . DB_PREFIX . $table . "_description` WHERE LOWER(`unit`) IN ('" . implode("', '", array_map([$this->db, 'escape'], $units)) . "') ORDER BY `language_id` = '" . (int)$this->config->get('config_language_id') . "' DESC LIMIT 1");

		return (int)($query->row['id'] ?? 0);
	}
}

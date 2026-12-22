<?php
namespace Fcommerce\Catalog\Model\Extension\Skroutz\Feed;
/**
 * Class Skroutz
 */
class Skroutz extends \Fcommerce\System\Engine\Model {
	/**
	 * Products of this store that are on sale now, without the ones that are left out
	 *
	 * @param array<int, int> $products
	 * @param array<int, int> $categories   with everything inside them
	 * @param array<int, int> $stock_statuses products without stock only with one of these
	 *
	 * @return array<int, int>
	 */
	public function getProductIds(array $products, array $categories, array $stock_statuses): array {
		$sql = "SELECT `p`.`product_id` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p`.`product_id` AND `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "') WHERE `p`.`status` = '1' AND `p`.`date_available` <= NOW() AND `p`.`image` != ''";

		$sql .= " AND (`p`.`quantity` > '0' OR `p`.`subtract` = '0'" . ($stock_statuses ? " OR `p`.`stock_status_id` IN (" . implode(',', array_map('intval', $stock_statuses)) . ")" : "") . ")";

		if ($products) {
			$sql .= " AND `p`.`product_id` NOT IN (" . implode(',', array_map('intval', $products)) . ")";
		}

		if ($categories) {
			$sql .= " AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `p2c`.`product_id` = `p`.`product_id` AND `cp`.`path_id` IN (" . implode(',', array_map('intval', $categories)) . "))";
		}

		return array_map('intval', array_column($this->db->query($sql . " ORDER BY `p`.`product_id`")->rows, 'product_id'));
	}

	/**
	 * Is it a product whose stock is not counted, and what is its status without stock?
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getStocks(array $product_ids): array {
		return array_column($this->db->query("SELECT `product_id`, `quantity`, `subtract`, `stock_status_id`, `weight`, `weight_class_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(',', $product_ids) . ")")->rows, null, 'product_id');
	}

	/**
	 * Sizes, from the options that the shop uses for them
	 *
	 * @param array<int, int> $product_ids
	 * @param array<int, int> $option_ids
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	public function getSizes(array $product_ids, array $option_ids): array {
		$data = [];

		if ($option_ids) {
			foreach ($this->db->query("SELECT `pov`.`product_id`, `pov`.`product_option_value_id`, `pov`.`quantity`, `pov`.`subtract`, `pov`.`price`, `pov`.`price_prefix`, `ovd`.`name` FROM `" . DB_PREFIX . "product_option_value` `pov` INNER JOIN `" . DB_PREFIX . "option_value` `ov` ON (`ov`.`option_value_id` = `pov`.`option_value_id`) INNER JOIN `" . DB_PREFIX . "option_value_description` `ovd` ON (`ovd`.`option_value_id` = `pov`.`option_value_id` AND `ovd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `pov`.`product_id` IN (" . implode(',', $product_ids) . ") AND `pov`.`option_id` IN (" . implode(',', array_map('intval', $option_ids)) . ") ORDER BY `ov`.`sort_order`, `ov`.`option_value_id`")->rows as $row) {
				$data[(int)$row['product_id']][] = $row;
			}
		}

		return $data;
	}

	/**
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	public function getAttributes(array $product_ids): array {
		$data = [];

		foreach ($this->db->query("SELECT `pa`.`product_id`, `pa`.`attribute_id`, `ad`.`name`, `pa`.`text` FROM `" . DB_PREFIX . "product_attribute` `pa` INNER JOIN `" . DB_PREFIX . "attribute` `a` ON (`a`.`attribute_id` = `pa`.`attribute_id`) INNER JOIN `" . DB_PREFIX . "attribute_description` `ad` ON (`ad`.`attribute_id` = `pa`.`attribute_id` AND `ad`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `pa`.`product_id` IN (" . implode(',', $product_ids) . ") AND `pa`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' AND `pa`.`text` != '' ORDER BY `a`.`sort_order`, `ad`.`name`")->rows as $row) {
			$data[(int)$row['product_id']][] = $row;
		}

		return $data;
	}

	/**
	 * The unit that weights are converted to
	 *
	 * @return int 0 when the shop has no kilos
	 */
	public function getKilo(): int {
		return (int)($this->db->query("SELECT `weight_class_id` FROM `" . DB_PREFIX . "weight_class_description` WHERE LOWER(`unit`) = 'kg' LIMIT 1")->row['weight_class_id'] ?? 0);
	}

	/**
	 * Codes such as EAN and MPN
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<string, string>>
	 */
	public function getCodes(array $product_ids): array {
		$data = [];

		foreach ($this->db->query("SELECT `product_id`, `code`, `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` IN (" . implode(',', $product_ids) . ")")->rows as $row) {
			$data[(int)$row['product_id']][strtolower($row['code'])] = trim(html_entity_decode($row['value'], ENT_QUOTES, 'UTF-8'));
		}

		return $data;
	}

	/**
	 * More pictures
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<int, string>>
	 */
	public function getImages(array $product_ids): array {
		$data = [];

		foreach ($this->db->query("SELECT `product_id`, `image` FROM `" . DB_PREFIX . "product_image` WHERE `product_id` IN (" . implode(',', $product_ids) . ") AND `image` != '' ORDER BY `sort_order`, `product_image_id`")->rows as $row) {
			$data[(int)$row['product_id']][] = $row['image'];
		}

		return $data;
	}

	/**
	 * @return array<int, string>
	 */
	public function getBrands(): array {
		return array_column($this->db->query("SELECT `manufacturer_id`, `name` FROM `" . DB_PREFIX . "manufacturer`")->rows, 'name', 'manufacturer_id');
	}
}

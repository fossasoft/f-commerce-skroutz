<?php
namespace Fcommerce\Catalog\Controller\Extension\Skroutz\Feed;
/**
 * Class Skroutz
 *
 * index.php?route=extension/skroutz/feed/skroutz&language=el-gr
 */
class Skroutz extends \Fcommerce\System\Engine\Controller {
	private const MINUTES = 30;
	private const TIMES = [1 => 'In stock', 2 => 'Available from 1 to 3 days', 3 => 'Available from 4 to 6 days', 4 => 'Available up to 12 days'];
	/**
	 * For products whose stock is not counted, or that are made to order
	 */
	private const PLENTY = 100;

	/**
	 * Index
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function index(): ?\Fcommerce\System\Engine\Action {
		if (!$this->config->get('feed_skroutz_status') || $this->config->get('config_customer_price') || !$this->currency->has('EUR')) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$file = DIR_CACHE . 'skroutz.' . (int)$this->config->get('config_store_id') . '.' . (int)$this->config->get('config_language_id') . '.xml';

		if (!is_file($file) || filemtime($file) < time() - self::MINUTES * 60) {
			// A customer who opens the feed may have other prices or taxes, so theirs is not kept for everyone
			$own = $this->customer->isLogged() || isset($this->session->data['shipping_address']) || isset($this->session->data['payment_address']);

			// One at a time: writing the feed of a big shop takes a while
			$lock = fopen($file . '.lock', 'c');
			$free = $lock && flock($lock, LOCK_EX | LOCK_NB);

			if (is_file($file) && ($own || !$free)) {
				$this->output((string)file_get_contents($file));

				return null;
			}

			if (!$free) {
				$this->response->addHeader('HTTP/1.1 503 Service Unavailable');
				$this->response->addHeader('Retry-After: 120');
				$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
				$this->response->setOutput('The feed is being written. Try again in two minutes.');

				return null;
			}

			set_time_limit(600);

			$xml = $this->build();

			// First under another name, so nobody reads half a file
			$part = $file . '.' . bin2hex(random_bytes(4));

			if ($own || file_put_contents($part, $xml) !== strlen($xml) || !rename($part, $file)) {
				$this->output($xml);

				return null;
			}

			flock($lock, LOCK_UN);
		}

		$this->output((string)file_get_contents($file));

		return null;
	}

	/**
	 * @param string $xml
	 *
	 * @return void
	 */
	private function output(string $xml): void {
		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($xml);
	}

	/**
	 * @return string
	 */
	private function build(): string {
		$this->load->model('extension/skroutz/feed/skroutz');
		$this->load->model('catalog/product');

		if ($this->registry->has('seo_url')) {
			$this->registry->get('seo_url')->preload(['route', 'language', 'product_id']);
		}

		$model = $this->model_extension_skroutz_feed_skroutz;

		// Statuses that a product without stock may still have here
		$times = [];

		foreach (array_column($this->db->query("SELECT DISTINCT `stock_status_id` FROM `" . DB_PREFIX . "stock_status`")->rows, 'stock_status_id') as $stock_status_id) {
			$time = self::TIMES[(int)$this->config->get('feed_skroutz_time_' . $stock_status_id)] ?? '';

			if ($time !== '') {
				$times[(int)$stock_status_id] = $time;
			}
		}

		$product_ids = $model->getProductIds((array)$this->config->get('feed_skroutz_products'), (array)$this->config->get('feed_skroutz_categories'), array_keys($times));

		$brands = $model->getBrands();
		$kilo = $model->getKilo();

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . "<mywebstore>\n  <created_at>" . date('Y-m-d H:i') . "</created_at>\n  <products>\n";

		foreach (array_chunk($product_ids, 500) as $chunk) {
			$codes = $model->getCodes($chunk);
			$images = $model->getImages($chunk);
			$stocks = $model->getStocks($chunk);
			$sizes = $model->getSizes($chunk, (array)$this->config->get('feed_skroutz_size'));
			$attributes = $model->getAttributes($chunk);

			// f-commerce 2.14 reads many products at once
			$products = isset($this->model_catalog_product->getProductsByIds) ? $this->model_catalog_product->getProductsByIds($chunk) : null;

			if (isset($this->model_catalog_product->preloadMainCategories)) {
				$this->model_catalog_product->preloadMainCategories($chunk);
			}

			foreach ($chunk as $product_id) {
				$product_info = $products === null ? $this->model_catalog_product->getProduct($product_id) : ($products[$product_id] ?? []);

				if ($product_info) {
					$xml .= $this->product($product_info, $stocks[$product_id], $times, $codes[$product_id] ?? [], $images[$product_id] ?? [], $sizes[$product_id] ?? [], $attributes[$product_id] ?? [], $brands[(int)$product_info['manufacturer_id']] ?? '', $kilo);
				}
			}
		}

		return $xml . "  </products>\n</mywebstore>\n";
	}

	/**
	 * @param array<string, mixed>             $product_info
	 * @param array<string, mixed>             $stock
	 * @param array<int, string>               $times      delivery time of each status without stock
	 * @param array<string, string>            $codes
	 * @param array<int, string>               $images
	 * @param array<int, array<string, mixed>> $sizes
	 * @param array<int, array<string, mixed>> $attributes
	 * @param string                           $brand
	 * @param int                              $kilo
	 *
	 * @return string empty for a product that cannot be listed
	 */
	private function product(array $product_info, array $stock, array $times, array $codes, array $images, array $sizes, array $attributes, string $brand, int $kilo): string {
		$product_id = (int)$product_info['product_id'];

		$base = (float)($product_info['special'] ?: $product_info['price']);
		$price = $this->price($base, $product_info);
		$image = $this->image((string)$product_info['image']);

		if ($price <= 0 || !$image) {
			return '';
		}

		// Stock and delivery time
		$in_stock = self::TIMES[(int)$this->config->get('feed_skroutz_time')] ?? self::TIMES[2];
		$to_order = $times[(int)$stock['stock_status_id']] ?? '';

		if (!$stock['subtract']) {
			$quantity = self::PLENTY;
			$time = $in_stock;
		} elseif ((int)$stock['quantity'] > 0) {
			$quantity = (int)$stock['quantity'];
			$time = $in_stock;
		} elseif ($to_order !== '') {
			$quantity = self::PLENTY;
			$time = $to_order;
		} else {
			return '';
		}

		$model = $this->text((string)$product_info['model']);
		$id = $this->config->get('feed_skroutz_item_id') == 'model' && $model !== '' ? $model : (string)$product_id;

		$variations = [];

		foreach ($sizes as $size) {
			$left = !$size['subtract'] || !$stock['subtract'] || (int)$stock['quantity'] <= 0 ? $quantity : max(0, min($quantity, (int)$size['quantity']));

			$variations[] = [
				'id'       => $id . '.' . $size['product_option_value_id'],
				'size'     => $this->text((string)$size['name']),
				'quantity' => $left,
				'price'    => $this->price(max(0, $base + (float)$size['price'] * ($size['price_prefix'] == '-' ? -1 : 1)), $product_info)
			];
		}

		if ($variations) {
			// Never more than the product has
			$quantity = min($quantity, array_sum(array_column($variations, 'quantity')));

			// The sizes that are left
			$variations = array_values(array_filter($variations, static fn (array $variation): bool => $variation['quantity'] > 0));

			if (!$variations) {
				return '';
			}
		}

		$gtin = '';

		foreach (['gtin', 'ean', 'upc', 'jan', 'isbn'] as $code) {
			if (!$gtin && $this->isGtin($codes[$code] ?? '')) {
				$gtin = (string)preg_replace('/\D/', '', $codes[$code]);
			}
		}

		// Color and the rest of the attributes
		$color = '';
		$specs = [];

		foreach ($attributes as $attribute) {
			if ((int)$attribute['attribute_id'] == (int)$this->config->get('feed_skroutz_color')) {
				$color = $this->text((string)$attribute['text']);
			} else {
				$specs[$this->text((string)$attribute['name'])] = $this->text((string)$attribute['text']);
			}
		}

		if ($this->config->has('feed_skroutz_specs') && !$this->config->get('feed_skroutz_specs')) {
			$specs = [];
		}

		$rate = 0;

		foreach ($this->tax->getRates(100, (int)$product_info['tax_class_id']) as $tax_rate) {
			$rate += $tax_rate['type'] == 'P' ? (float)$tax_rate['rate'] : 0;
		}

		$weight = $kilo ? (float)$this->weight->convert((float)$stock['weight'], (int)$stock['weight_class_id'], $kilo) : 0.0;

		$name = $this->text((string)$product_info['name']);
		$description = $this->text((string)$product_info['description']) ?: $this->text((string)$product_info['meta_description']) ?: $name;
		$manufacturer = $this->text($brand) ?: $this->text((string)($this->config->get('feed_skroutz_brand') ?: 'OEM'));
		$link = html_entity_decode($this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id, true), ENT_QUOTES, 'UTF-8');
		$images = array_values(array_diff(array_unique(array_filter(array_map($this->image(...), $images))), [$image]));
		$categories = $this->model_catalog_product->getMainCategories($product_id);
		$category = implode(' > ', array_map(fn (array $category): string => $this->text((string)$category['name']), $categories));
		$mpn = ($codes['mpn'] ?? '') ?: $model;

		$money = static fn (float $value): string => number_format($value, 2, '.', '');

		$xml = "    <product>\n";

		$xml .= $this->tag('id', mb_substr($id, 0, 200));
		$xml .= $this->tag('name', $this->cut($name, 300));
		$xml .= $this->tag('link', $link);
		$xml .= $this->tag('image', $image);

		foreach (array_slice($images, 0, 14) as $more) {
			$xml .= $this->tag('additional_imageurl', $more);
		}

		$xml .= $this->tag('category', $this->cut($category, 250));
		$xml .= $this->tag('price_with_vat', $money($price));
		$xml .= $this->tag('vat', $money($rate));
		$xml .= $this->tag('manufacturer', $this->cut($manufacturer, 100));
		$xml .= $this->tag('mpn', $this->cut($mpn, 80));
		$xml .= $this->tag('ean', $gtin);
		$xml .= $this->tag('availability', $time);
		$xml .= $this->tag('size', implode(',', array_column($variations, 'size')));
		$xml .= $this->tag('weight', $weight > 0 ? (string)(int)round($weight * 1000) : '');
		$xml .= $this->tag('color', $this->cut($color, 100));
		$xml .= $this->tag('description', $this->cut($description, 10000));
		$xml .= $this->tag('quantity', (string)min(10000000, $quantity));

		if ($specs) {
			$xml .= "      <specifications>\n";

			foreach ($specs as $key => $value) {
				$xml .= '        <spec name="' . $this->escape((string)$key) . '">' . $this->escape($value) . "</spec>\n";
			}

			$xml .= "      </specifications>\n";
		}

		if ($variations) {
			$xml .= "      <variations>\n";

			foreach ($variations as $variation) {
				$xml .= "        <variation>\n" . $this->tag('variationid', $variation['id'], '          ') . $this->tag('link', $link, '          ') . $this->tag('availability', $time, '          ') . $this->tag('price_with_vat', $money($variation['price']), '          ') . $this->tag('size', mb_substr($variation['size'], 0, 64), '          ') . $this->tag('quantity', (string)$variation['quantity'], '          ') . "        </variation>\n";
			}

			$xml .= "      </variations>\n";
		}

		return $xml . "    </product>\n";
	}

	/**
	 * An element, or nothing when it is empty
	 *
	 * @param string $name
	 * @param string $value
	 * @param string $indent
	 *
	 * @return string
	 */
	private function tag(string $name, string $value, string $indent = '      '): string {
		return $value !== '' ? $indent . '<' . $name . '>' . $this->escape($value) . '</' . $name . ">\n" : '';
	}

	/**
	 * The price in euro, with tax, as guests see it
	 *
	 * @param float                $price
	 * @param array<string, mixed> $product_info
	 *
	 * @return float
	 */
	private function price(float $price, array $product_info): float {
		return round((float)$this->currency->convert((float)$this->tax->calculate($price, (int)$product_info['tax_class_id'], (bool)$this->config->get('config_tax')), (string)$this->config->get('config_currency'), 'EUR'), 2);
	}

	/**
	 * A barcode with the right number of digits and a right last digit.
	 *
	 * @param string $value
	 *
	 * @return bool
	 */
	private function isGtin(string $value): bool {
		$value = (string)preg_replace('/[\s-]/', '', $value);

		if (!preg_match('/^(\d{8}|\d{12,14})$/', $value) || (int)$value == 0) {
			return false;
		}

		$sum = 0;

		foreach (array_reverse(str_split(substr($value, 0, -1))) as $key => $digit) {
			$sum += (int)$digit * ($key % 2 ? 1 : 3);
		}

		return (10 - $sum % 10) % 10 == (int)substr($value, -1);
	}

	/**
	 * @param string $image path in the image folder
	 *
	 * @return string its address, in the original size
	 */
	private function image(string $image): string {
		$image = html_entity_decode($image, ENT_QUOTES, 'UTF-8');

		if ($image === '' || !is_file(DIR_IMAGE . $image)) {
			return '';
		}

		return $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $image)));
	}

	/**
	 * Text without HTML
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	private function text(string $html): string {
		$html = html_entity_decode($html, ENT_QUOTES, 'UTF-8');
		$html = (string)preg_replace(['~<(script|style)\b.*?</\1>~is', '~<(br|/p|/div|/li|/h\d|/tr)\b[^>]*>~i'], ' ', $html);

		return trim((string)preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
	}

	/**
	 * @param string $text
	 * @param int    $length
	 *
	 * @return string
	 */
	private function cut(string $text, int $length): string {
		return mb_strlen($text, 'UTF-8') > $length ? rtrim(mb_substr($text, 0, $length - 1, 'UTF-8')) . '…' : $text;
	}

	/**
	 * @param string $text
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		// Characters that XML does not allow
		$text = (string)preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));

		return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}
}

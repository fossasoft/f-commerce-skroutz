<?php
namespace Fcommerce\Catalog\Controller\Extension\Skroutz\Analytics;
/**
 * Class Skroutz
 *
 * The code of Skroutz Analytics. The shop keeps it back until the visitor accepts cookies.
 */
class Skroutz extends \Fcommerce\System\Engine\Controller {
	/**
	 * The names that Skroutz has for payment methods
	 */
	private const PAYMENTS = [
		'cod'           => 'cash_on_delivery',
		'bank_transfer' => 'bank_transfer',
		'paypal'        => 'paypal',
		'mypos'         => 'card',
		'piraeus_bank'  => 'card'
	];

	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$account = (string)$this->config->get('analytics_skroutz_account');

		if ($account === '') {
			return '';
		}

		$data['config'] = [
			'account' => $account,
			'item'    => $this->config->get('feed_skroutz_item_id') ?: 'product_id',
			'order'   => (object)$this->order()
		];

		return $this->load->view('extension/skroutz/analytics/skroutz', $data);
	}

	/**
	 * What the page after an order has to add to the event
	 *
	 * @return array<string, mixed>
	 */
	private function order(): array {
		foreach ($this->document->getEvents() as $event) {
			if ($event['event'] == 'purchase') {
				$order_info = $this->db->query("SELECT `currency_value`, `payment_method` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$event['order_id'] . "'")->row;

				if (!$order_info) {
					break;
				}

				// Extra costs of a payment method are not part of the sale
				$fee = (float)$this->db->query("SELECT SUM(`value`) AS `fee` FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . (int)$event['order_id'] . "' AND `code` = 'payment_fee'")->row['fee'];

				$payment = (array)json_decode((string)$order_info['payment_method'], true);
				$code = explode('.', (string)($payment['code'] ?? ''))[0];

				return [
					'fee'  => round($fee * (float)$order_info['currency_value'], 2),
					'by'   => self::PAYMENTS[$code] ?? $code,
					'name' => html_entity_decode((string)($payment['name'] ?? ''), ENT_QUOTES, 'UTF-8')
				];
			}
		}

		return [];
	}
}

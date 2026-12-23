<?php
/**
 * Integration tests for OrderListPresenter and OrderDetailPresenter.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Presentation;

use MHM\OrderFinder\Presentation\OrderDetailPresenter;
use MHM\OrderFinder\Presentation\OrderListPresenter;
use MHM\OrderFinder\Search\MatchedOrder;
use WC_Order;
use WP_UnitTestCase;

final class OrderPresentersTest extends WP_UnitTestCase {

	private function create_rich_order(): WC_Order {
		$order = new WC_Order();
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Işık' );
		$order->set_billing_company( 'MHMTEST-İstanbul Işık Ltd' );
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_email( 'ayse.isik@ornek-firma.test' );
		$order->set_billing_address_1( 'Gizli Sokak No 42' );
		$order->set_billing_city( 'Kocaeli' );
		$order->set_billing_postcode( '41000' );
		$order->set_billing_country( 'TR' );
		$order->set_total( '249.90' );
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'Credit Card' );
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider' => 'dhl',
					'tracking_number'   => 'JD01 4600 0107 1234 5678',
					'date_shipped'      => '1765152000',
				),
			)
		);
		$order->update_meta_data( '_secret_payment_token', 'STRIPE-SECRET-SENTINEL-999' );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $fresh );

		return $fresh;
	}

	/**
	 * List rows MUST contain only masked sensitive values and NEVER expose
	 * full phone, email, tracking, street address, or raw meta anywhere in
	 * the serialized JSON payload.
	 *
	 * Turns red if: OrderListPresenter leaks any raw sensitive field or raw
	 * address text in match_summary.
	 */
	public function test_list_presenter_masks_sensitive_fields_and_hides_address_text(): void {
		$order = $this->create_rich_order();
		$match = new MatchedOrder(
			$order->get_id(),
			array( 'phone', 'email', 'tracking', 'company', 'address' ),
			true,
			2,
			$order->get_date_created()->getTimestamp()
		);

		$row  = ( new OrderListPresenter() )->present( $order, $match );
		$json = (string) wp_json_encode( $row );

		self::assertSame( $order->get_id(), $row['id'] );
		self::assertSame( 'Ayşe Işık', $row['customer_name'] );
		self::assertSame( 'MHMTEST-İstanbul Işık Ltd', $row['company'] );
		self::assertSame( '•••• 4567', $row['masked_phone'] );
		self::assertSame( 'a•••@ornek-firma.test', $row['masked_email'] );
		self::assertSame( array( '•••• 5678' ), $row['masked_tracking'] );
		self::assertSame( array( 'phone', 'email', 'tracking', 'company', 'address' ), $row['matched_fields'] );

		// Address match is reported by field name with EMPTY display text.
		$address_summaries = array_values(
			array_filter(
				$row['match_summary'],
				static fn( array $entry ): bool => 'address' === $entry['field']
			)
		);
		self::assertCount( 1, $address_summaries );
		self::assertSame( '', $address_summaries[0]['display'] );

		// Negative leakage controls across the ENTIRE serialized JSON payload.
		self::assertStringNotContainsString( '0532 123 45 67', $json );
		self::assertStringNotContainsString( '05321234567', $json );
		self::assertStringNotContainsString( 'ayse.isik@ornek-firma.test', $json );
		self::assertStringNotContainsString( 'JD01 4600 0107 1234 5678', $json );
		self::assertStringNotContainsString( 'JD014600010712345678', $json );
		self::assertStringNotContainsString( 'Gizli Sokak', $json );
		self::assertStringNotContainsString( 'Kocaeli', $json );
		self::assertStringNotContainsString( 'STRIPE-SECRET-SENTINEL-999', $json );
		self::assertStringNotContainsString( '_mhmorderfinder_', $json );
	}

	/**
	 * Both surfaces show the store's day, not the UTC day, and the store's
	 * price format.
	 *
	 * Turns red if: 01:30 in Istanbul is shown as the previous day.
	 */
	public function test_date_and_total_follow_the_store_settings(): void {
		update_option( 'timezone_string', 'Europe/Istanbul' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_currency_pos', 'left' );

		$order = $this->create_rich_order();
		$order->set_date_created( '2026-12-09T22:30:00+00:00' );
		$order->set_total( '1234.50' );
		$order->save();

		$row    = ( new OrderListPresenter() )->present(
			$order,
			new MatchedOrder( $order->get_id(), array( 'company' ), false, 1, $order->get_date_created()->getTimestamp() )
		);
		$detail = ( new OrderDetailPresenter() )->present( $order );

		self::assertSame( '2026-12-09T22:30:00Z', $row['date_created_gmt'] );
		self::assertSame( '2026-12-10', $row['date_created_display'] );
		self::assertSame( '2026-12-10 01:30', $detail['date_created_display'] );
		self::assertSame( '₺1.234,50', $row['total_display'] );
		self::assertSame( '₺1.234,50', $detail['total_display'] );
	}

	/**
	 * Detail responses return ONLY the explicit UI allowlist and never dump
	 * raw order metadata or plugin shadow keys.
	 *
	 * Turns red if: OrderDetailPresenter dumps $order->get_meta_data() or
	 * omits required allowlist fields.
	 */
	public function test_detail_presenter_returns_strict_allowlist_and_never_dumps_meta(): void {
		$order  = $this->create_rich_order();
		$detail = ( new OrderDetailPresenter() )->present( $order );
		$json   = (string) wp_json_encode( $detail );

		self::assertSame( $order->get_id(), $detail['id'] );
		self::assertSame( '0532 123 45 67', $detail['phone'] );
		self::assertSame( 'ayse.isik@ornek-firma.test', $detail['email'] );
		self::assertSame( 'Gizli Sokak No 42', $detail['billing_address']['address_1'] );
		self::assertSame( 'Kocaeli', $detail['billing_address']['city'] );
		self::assertCount( 1, $detail['tracking'] );
		self::assertSame( 'dhl', $detail['tracking'][0]['provider'] );
		self::assertSame( 'JD01 4600 0107 1234 5678', $detail['tracking'][0]['number'] );
		self::assertSame( '2025-12-08', $detail['tracking'][0]['date_shipped'] );

		// Strict allowlist: arbitrary meta and shadow keys must NOT appear.
		self::assertStringNotContainsString( 'STRIPE-SECRET-SENTINEL-999', $json );
		self::assertStringNotContainsString( '_secret_payment_token', $json );
		self::assertStringNotContainsString( '_mhmorderfinder_', $json );
		self::assertArrayNotHasKey( 'meta_data', $detail );
	}

	/**
	 * The drawer shows the province and the country by name, laid out the way
	 * the store prints addresses, as plain text.
	 *
	 * Turns red if: staff read "TR34" and "DE" instead of İstanbul and Germany,
	 * or an apostrophe arrives as an HTML entity.
	 */
	public function test_detail_addresses_are_formatted_by_the_store(): void {
		update_option( 'woocommerce_default_country', 'US:CA' );

		$order = $this->create_rich_order();
		$order->set_billing_address_1( "O'Brien & Oğlu Apt." );
		$order->set_billing_state( 'TR34' );
		$order->set_shipping_address_1( 'Ludwigstraße 1' );
		$order->set_shipping_city( 'Garmisch-Partenkirchen' );
		$order->set_shipping_state( 'DE-BY' );
		$order->set_shipping_postcode( '82467' );
		$order->set_shipping_country( 'DE' );

		$detail = ( new OrderDetailPresenter() )->present( $order );

		$states    = WC()->countries->get_states( 'TR' );
		$countries = WC()->countries->get_countries();

		self::assertSame(
			"O'Brien & Oğlu Apt., 41000 Kocaeli " . html_entity_decode( $states['TR34'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . ', ' . $countries['TR'],
			$detail['billing_address_display']
		);
		self::assertSame( 'Ludwigstraße 1, 82467 Garmisch-Partenkirchen, ' . $countries['DE'], $detail['shipping_address_display'] );
		self::assertSame( 'TR34', $detail['billing_address']['state'], 'The structured allowlist is part of the contract.' );
	}

	/**
	 * WooCommerce leaves the store's own country out of an address. An order
	 * that holds nothing but that default has no address to show.
	 */
	public function test_only_the_default_store_country_is_not_an_address(): void {
		update_option( 'woocommerce_default_country', 'TR:TR34' );
		$order = new WC_Order();
		$order->set_billing_country( 'TR' );
		$order->set_shipping_country( 'DE' );

		$detail = ( new OrderDetailPresenter() )->present( $order );

		self::assertSame( '', $detail['billing_address_display'] );
		self::assertSame( WC()->countries->get_countries()['DE'], $detail['shipping_address_display'] );
	}

	/**
	 * Turns red if: an order without a shipping address gets an empty row.
	 */
	public function test_missing_address_is_an_empty_string(): void {
		$detail = ( new OrderDetailPresenter() )->present( $this->create_rich_order() );

		self::assertSame( '', $detail['shipping_address_display'] );
	}

	/**
	 * Malformed third-party AST metadata must degrade quietly to an empty list.
	 */
	public function test_detail_presenter_ignores_malformed_tracking_meta(): void {
		$order = new WC_Order();
		$order->update_meta_data( '_wc_shipment_tracking_items', 'not-an-array' );
		$order->save();

		$detail = ( new OrderDetailPresenter() )->present( wc_get_order( $order->get_id() ) );

		self::assertSame( array(), $detail['tracking'] );
	}
}

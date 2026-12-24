<?php
/**
 * Allowlist presenter for the object-authorized order detail drawer.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Presentation;

use MHMOrderFinder\Integration\AstProviders;
use WC_Order;

/**
 * Formats a single WooCommerce order for the detail endpoint.
 *
 * Security invariant (PRD 6.4, 08-capability-visibility-matrix.md #5):
 *   - Returns ONLY the explicit allowlist of fields needed by the detail UI.
 *   - Never dumps `$order->get_data()`, `$order->get_meta_data()`, plugin
 *     shadow keys, or arbitrary third-party meta.
 */
final class OrderDetailPresenter {

	/**
	 * Advanced Shipment Tracking meta key (verified at AST 4.0.2).
	 */
	private const AST_META = '_wc_shipment_tracking_items';

	/**
	 * Present one authorized WooCommerce order for the detail endpoint.
	 *
	 * @return array{
	 *   id: int,
	 *   order_number: string,
	 *   status: string,
	 *   status_label: string,
	 *   date_created_gmt: string,
	 *   date_created_display: string,
	 *   date_modified_gmt: string,
	 *   total: string,
	 *   total_display: string,
	 *   currency: string,
	 *   payment_method_title: string,
	 *   customer_name: string,
	 *   company: string,
	 *   phone: string,
	 *   email: string,
	 *   billing_address: array{address_1: string, address_2: string, city: string, state: string, postcode: string, country: string},
	 *   shipping_address: array{address_1: string, address_2: string, city: string, state: string, postcode: string, country: string},
	 *   billing_address_display: string,
	 *   shipping_address_display: string,
	 *   tracking: list<array{provider: string, number: string, date_shipped: string}>,
	 *   items_count: int,
	 *   edit_url: string
	 * }
	 */
	public function present( WC_Order $order ): array {
		$status        = (string) $order->get_status();
		$date_created  = $order->get_date_created();
		$date_modified = $order->get_date_modified();
		$billing       = array(
			'address_1' => (string) $order->get_billing_address_1(),
			'address_2' => (string) $order->get_billing_address_2(),
			'city'      => (string) $order->get_billing_city(),
			'state'     => (string) $order->get_billing_state(),
			'postcode'  => (string) $order->get_billing_postcode(),
			'country'   => (string) $order->get_billing_country(),
		);
		$shipping      = array(
			'address_1' => (string) $order->get_shipping_address_1(),
			'address_2' => (string) $order->get_shipping_address_2(),
			'city'      => (string) $order->get_shipping_city(),
			'state'     => (string) $order->get_shipping_state(),
			'postcode'  => (string) $order->get_shipping_postcode(),
			'country'   => (string) $order->get_shipping_country(),
		);

		return array(
			'id'                       => $order->get_id(),
			'order_number'             => (string) $order->get_order_number(),
			'status'                   => $status,
			'status_label'             => function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : $status,
			'date_created_gmt'         => null !== $date_created ? gmdate( 'Y-m-d\TH:i:s\Z', $date_created->getTimestamp() ) : '',
			'date_created_display'     => null !== $date_created ? wc_format_datetime( $date_created, wc_date_format() . ' ' . wc_time_format() ) : '',
			'date_modified_gmt'        => null !== $date_modified ? gmdate( 'Y-m-d\TH:i:s\Z', $date_modified->getTimestamp() ) : '',
			'total'                    => (string) $order->get_total(),
			'total_display'            => OrderAmount::total( $order ),
			'currency'                 => (string) $order->get_currency(),
			'payment_method_title'     => (string) $order->get_payment_method_title(),
			'customer_name'            => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'company'                  => trim( (string) $order->get_billing_company() ),
			'phone'                    => trim( (string) $order->get_billing_phone() ),
			'email'                    => trim( (string) $order->get_billing_email() ),
			'billing_address'          => $billing,
			'shipping_address'         => $shipping,
			'billing_address_display'  => self::address_line( $billing ),
			'shipping_address_display' => self::address_line( $shipping ),
			'tracking'                 => self::extract_tracking_details( $order ),
			'items_count'              => (int) $order->get_item_count(),
			'edit_url'                 => esc_url_raw( (string) $order->get_edit_order_url() ),
		);
	}

	/**
	 * Address on one line as the store prints it: province and country by name,
	 * in the order the destination country uses.
	 *
	 * Plain text: WooCommerce escapes the parts for HTML, and React prints
	 * entities literally.
	 *
	 * @param array{address_1: string, address_2: string, city: string, state: string, postcode: string, country: string} $address Allowlisted parts.
	 */
	private static function address_line( array $address ): string {
		return html_entity_decode( (string) WC()->countries->get_formatted_address( $address, ', ' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Defensively extract allowlisted tracking items from AST metadata.
	 *
	 * @return list<array{provider: string, number: string, date_shipped: string}>
	 */
	private static function extract_tracking_details( WC_Order $order ): array {
		$raw = $order->get_meta( self::AST_META );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$items = array();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['tracking_number'] ) || ! is_scalar( $entry['tracking_number'] ) ) {
				continue;
			}

			$number = trim( (string) $entry['tracking_number'] );

			if ( '' === $number ) {
				continue;
			}

			// AST writes both keys on every row and leaves the unused one empty.
			$provider = '';
			if ( isset( $entry['tracking_provider'] ) && is_scalar( $entry['tracking_provider'] ) ) {
				$provider = AstProviders::label( trim( (string) $entry['tracking_provider'] ) );
			}
			if ( '' === $provider && isset( $entry['custom_tracking_provider'] ) && is_scalar( $entry['custom_tracking_provider'] ) ) {
				$provider = trim( (string) $entry['custom_tracking_provider'] );
			}

			$date_shipped = '';
			if ( isset( $entry['date_shipped'] ) && is_scalar( $entry['date_shipped'] ) ) {
				$raw_date = trim( (string) $entry['date_shipped'] );
				if ( '' !== $raw_date && ctype_digit( $raw_date ) ) {
					$date_shipped = gmdate( 'Y-m-d', (int) $raw_date );
				} else {
					$date_shipped = $raw_date;
				}
			}

			$items[] = array(
				'provider'     => $provider,
				'number'       => $number,
				'date_shipped' => $date_shipped,
			);
		}

		return $items;
	}
}

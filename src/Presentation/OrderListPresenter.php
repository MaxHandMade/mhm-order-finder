<?php
/**
 * Allowlist presenter for masked search-result list rows.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Presentation;

use MHM\OrderFinder\Search\FieldRegistry;
use MHM\OrderFinder\Search\MatchedOrder;
use MHM\OrderFinder\Search\ShadowIndex;
use MHM\OrderFinder\Security\AccessPolicy;
use MHM\OrderFinder\Security\MaskingPolicy;
use WC_Order;

/**
 * Formats a matched WooCommerce order into a strictly allowlisted list row.
 *
 * Security invariant (PRD 6.4, Decision 07):
 *   - Full phone numbers, email addresses, tracking numbers, and street/city
 *     addresses MUST NEVER appear anywhere in the returned array.
 *   - `address` matches report the field name with an empty display string
 *     (MATCH_ONLY) so the list view never leaks address text indirectly.
 */
final class OrderListPresenter {

	private AccessPolicy $access;

	public function __construct( ?AccessPolicy $access = null ) {
		$this->access = null !== $access ? $access : new AccessPolicy();
	}

	/**
	 * Present one matched order for the list endpoint.
	 *
	 * @return array{
	 *   id: int,
	 *   order_number: string,
	 *   status: string,
	 *   status_label: string,
	 *   date_created_gmt: string,
	 *   date_created_display: string,
	 *   total: string,
	 *   total_display: string,
	 *   currency: string,
	 *   customer_name: string,
	 *   company: string,
	 *   masked_phone: string,
	 *   masked_email: string,
	 *   masked_tracking: list<string>,
	 *   matched_fields: list<string>,
	 *   match_summary: list<array{field: string, display: string, exact: bool}>,
	 *   edit_url: string
	 * }
	 */
	public function present( WC_Order $order, MatchedOrder $matched_order, ?FieldRegistry $registry = null ): array {
		$status        = (string) $order->get_status();
		$date_created  = $order->get_date_created();
		$customer_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$company       = trim( (string) $order->get_billing_company() );
		$masked_phone  = MaskingPolicy::phone( (string) $order->get_billing_phone() );
		$masked_email  = MaskingPolicy::email( (string) $order->get_billing_email() );

		$masked_tracking = array_values(
			array_filter(
				array_map(
					static fn( string $number ): string => MaskingPolicy::tracking( $number ),
					ShadowIndex::extract_tracking_numbers( $order )
				),
				static fn( string $masked ): bool => '' !== $masked
			)
		);

		$matched_fields = array();
		$match_summary  = array();

		foreach ( $matched_order->matched_fields() as $field_name ) {
			$visibility = $this->access->list_visibility( $field_name, $registry );

			if ( MaskingPolicy::VISIBILITY_DENY === $visibility ) {
				continue;
			}

			$matched_fields[] = $field_name;
			$field_obj        = null !== $registry ? $registry->field( $field_name ) : null;
			$is_exact         = null !== $field_obj
				? ! $field_obj->is_partial()
				: in_array( $field_name, array( 'order_number', 'tracking', 'phone', 'email' ), true );

			$display = $this->summary_display(
				$field_name,
				$visibility,
				$order,
				$customer_name,
				$company,
				$masked_phone,
				$masked_email,
				$masked_tracking
			);

			$match_summary[] = array(
				'field'   => $field_name,
				'display' => $display,
				'exact'   => $is_exact,
			);
		}

		return array(
			'id'                   => $order->get_id(),
			'order_number'         => (string) $order->get_order_number(),
			'status'               => $status,
			'status_label'         => function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : $status,
			'date_created_gmt'     => null !== $date_created ? gmdate( 'Y-m-d\TH:i:s\Z', $date_created->getTimestamp() ) : '',
			'date_created_display' => null !== $date_created ? wc_format_datetime( $date_created ) : '',
			'total'                => (string) $order->get_total(),
			'total_display'        => OrderAmount::total( $order ),
			'currency'             => (string) $order->get_currency(),
			'customer_name'        => $customer_name,
			'company'              => $company,
			'masked_phone'         => $masked_phone,
			'masked_email'         => $masked_email,
			'masked_tracking'      => $masked_tracking,
			'matched_fields'       => $matched_fields,
			'match_summary'        => $match_summary,
			'edit_url'             => esc_url_raw( (string) $order->get_edit_order_url() ),
		);
	}

	/**
	 * Produce the safe list-level display snippet for one matched field.
	 *
	 * @param list<string> $masked_tracking Masked tracking numbers.
	 */
	private function summary_display(
		string $field_name,
		string $visibility,
		WC_Order $order,
		string $customer_name,
		string $company,
		string $masked_phone,
		string $masked_email,
		array $masked_tracking
	): string {
		if ( MaskingPolicy::VISIBILITY_MATCH_ONLY === $visibility || MaskingPolicy::VISIBILITY_DENY === $visibility ) {
			return '';
		}

		switch ( $field_name ) {
			case 'order_number':
				return (string) $order->get_order_number();
			case 'tracking':
				return implode( ', ', $masked_tracking );
			case 'phone':
				return $masked_phone;
			case 'email':
				return $masked_email;
			case 'name':
				return $customer_name;
			case 'company':
				return $company;
			case 'address':
				return '';
			default:
				return '';
		}
	}
}

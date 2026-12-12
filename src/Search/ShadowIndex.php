<?php
/**
 * Normalized shadow copies of the searchable customer fields.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

use WC_Order;

/**
 * Why a shadow copy exists at all.
 *
 * The contract compares NORMALIZED values on both sides. The query side is
 * easy. The stored side is not: WooCommerce keeps what the customer typed, and
 * neither MySQL nor a LIKE can apply the contract's rules to it at query time.
 * Both failures were measured on 2026-09-06:
 *
 *   'Işık' LIKE '%ışık%'  -> 0   (the database does not fold Turkish this way)
 *   billing_phone = '+905321234567' finds no order stored as '0532 123 45 67'
 *
 * The second one is the product's whole reason to exist, so the normalized form
 * is written at save time instead. Decision record:
 * docs/faz-1/02-shadow-normalized-index.md
 *
 * This ADDS data. It never edits what the customer entered.
 */
final class ShadowIndex {

	public const META_PHONE = '_mhmorderfinder_phone';

	public const META_COMPANY = '_mhmorderfinder_company';

	/**
	 * First and last name, joined. Searched as one value because customers are
	 * asked for one name, not two.
	 */
	public const META_NAME = '_mhmorderfinder_name';

	/**
	 * Street address and city, joined.
	 *
	 * City is NOT a field of its own. On its own, "İstanbul" matches thousands
	 * of orders: it would make the candidate ceiling meaningless and turn
	 * "find the right order" into "list by city", which is a filter's job
	 * (Phase 1D). Joined, it narrows an address search instead of replacing it.
	 */
	public const META_ADDRESS = '_mhmorderfinder_address';

	/**
	 * Tracking numbers. One meta ROW per number - an order can ship in parts.
	 */
	public const META_TRACKING = '_mhmorderfinder_tracking';

	/**
	 * Completion and schema version marker, written ONLY after all shadow
	 * fields have been persisted. Bumping INDEX_VERSION triggers Backfill to
	 * re-index older shadow records (e.g. pre-NFC fallback rows).
	 */
	public const META_VERSION = '_mhmorderfinder_shadow_version';

	public const INDEX_VERSION = '2';

	/**
	 * The only third-party schema this plugin reads.
	 *
	 * Advanced Shipment Tracking for WooCommerce, measured at 4.0.2, ~70k
	 * installs. Its shape was read from the plugin's own installer, not its
	 * README. Every other tracking plugin uses a different schema and is NOT
	 * supported: "search by tracking number" is a promise about THIS plugin.
	 */
	private const AST_META = '_wc_shipment_tracking_items';

	/**
	 * Return every shadow meta key owned by this plugin.
	 *
	 * @return list<string>
	 */
	public static function all_meta_keys(): array {
		return array(
			self::META_PHONE,
			self::META_COMPANY,
			self::META_NAME,
			self::META_ADDRESS,
			self::META_TRACKING,
			self::META_VERSION,
		);
	}

	/**
	 * Tracking numbers, normalized, out of the serialized container.
	 *
	 * Every access is guarded. This reads a third-party data structure that
	 * can change without warning, and the day it changes the store must keep
	 * saving orders - the extractor goes quiet, it does not throw.
	 *
	 * @return list<string>
	 */
	public static function extract_tracking_numbers( WC_Order $order ): array {
		$raw = $order->get_meta( self::AST_META );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$numbers = array();

		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['tracking_number'] ) || ! is_scalar( $item['tracking_number'] ) ) {
				continue;
			}

			$number = Normalizer::tracking( (string) $item['tracking_number'] );

			if ( '' !== $number ) {
				$numbers[] = $number;
			}
		}

		return array_values( array_unique( $numbers ) );
	}

	public static function hook(): void {
		add_action( 'woocommerce_after_order_object_save', array( self::class, 'on_save' ), 10, 1 );
	}

	/**
	 * Sync shadow meta when WooCommerce saves an order.
	 *
	 * @param mixed $order The saved object; WooCommerce also saves refunds here.
	 */
	public static function on_save( $order ): void {
		if ( $order instanceof WC_Order ) {
			self::write( $order );
		}
	}

	/**
	 * Write every normalized shadow value for an order.
	 *
	 * Calls save_meta_data(), never save(). This runs INSIDE the save cycle,
	 * and a full save would re-enter it - every order write would recurse.
	 */
	public static function write( WC_Order $order ): void {
		/*
		 * Name and address are JOINED before normalizing, not stored as parts.
		 * A customer is asked for one name and gives one; searching first and
		 * last separately would miss "Ayşe Yılmaz" typed as one string, which
		 * is how support actually types it.
		 */
		$single = array(
			self::META_PHONE   => Normalizer::phone( (string) $order->get_billing_phone() ),
			self::META_COMPANY => Normalizer::company( (string) $order->get_billing_company() ),
			self::META_NAME    => Normalizer::name(
				trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() )
			),
			self::META_ADDRESS => Normalizer::address(
				trim( $order->get_billing_address_1() . ' ' . $order->get_billing_city() )
			),
		);

		$changed = false;

		foreach ( $single as $key => $value ) {
			if ( ! $order->meta_exists( $key ) || (string) $order->get_meta( $key ) !== $value ) {
				$order->update_meta_data( $key, $value );
				$changed = true;
			}
		}

		/*
		 * Tracking is a LIST: one order can ship in several parcels. Existing
		 * rows are cleared and rewritten, so removing a parcel in AST also
		 * removes it from search - a stale tracking number is a wrong answer,
		 * not a missing one.
		 */
		$tracking = self::extract_tracking_numbers( $order );
		$existing = array();

		$tracking_meta = $order->get_meta( self::META_TRACKING, false );
		if ( is_array( $tracking_meta ) ) {
			foreach ( $tracking_meta as $meta ) {
				if ( is_object( $meta ) && isset( $meta->value ) && is_scalar( $meta->value ) ) {
					$existing[] = (string) $meta->value;
				}
			}
		}

		if ( $existing !== $tracking ) {
			$order->delete_meta_data( self::META_TRACKING );

			foreach ( $tracking as $number ) {
				$order->add_meta_data( self::META_TRACKING, $number, false );
			}

			$changed = true;
		}

		if ( $changed ) {
			self::save_meta_silently( $order );
		}

		/*
		 * Stamp the completion/version marker ONLY after every shadow field
		 * row has been persisted and verified on the order. A partial write
		 * interrupted after META_PHONE leaves META_VERSION absent so Backfill
		 * picks the order up again, and bumping INDEX_VERSION re-indexes older
		 * shadow records cleanly.
		 */
		$all_present = true;

		foreach ( array_keys( $single ) as $key ) {
			if ( ! $order->meta_exists( $key ) ) {
				$all_present = false;
				break;
			}
		}

		if ( $all_present && (string) $order->get_meta( self::META_VERSION ) !== self::INDEX_VERSION ) {
			$order->update_meta_data( self::META_VERSION, self::INDEX_VERSION );
			self::save_meta_silently( $order );
		}
	}

	/**
	 * Persist order metadata without letting HPOS's after_meta_change() trigger
	 * a full $order->save() or alter date_modified on pre-existing orders.
	 */
	private static function save_meta_silently( WC_Order $order ): void {
		$suppress = static fn(): bool => false;

		add_filter(
			'woocommerce_orders_table_datastore_should_save_after_meta_change',
			$suppress,
			PHP_INT_MAX
		);

		try {
			$order->save_meta_data();
		} finally {
			remove_filter(
				'woocommerce_orders_table_datastore_should_save_after_meta_change',
				$suppress,
				PHP_INT_MAX
			);
		}
	}
}

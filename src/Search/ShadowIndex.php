<?php
/**
 * Normalized shadow copies of the searchable customer fields.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

use Automattic\WooCommerce\Utilities\OrderUtil;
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
	 * Completion and schema version marker, written ONLY after every shadow
	 * row has been read back from the database. Bumping INDEX_VERSION triggers
	 * Backfill to re-index older shadow records.
	 *
	 * 3 (2026-12-19): decisions K-001..K-003 changed the phone and text forms.
	 */
	public const META_VERSION = '_mhmorderfinder_shadow_version';

	public const INDEX_VERSION = '3';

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
		$raw = $order->get_meta( self::AST_META, true, 'edit' );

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
	 * This runs inside the save, also at checkout, so an error here is logged
	 * and never passed on. The order loses its marker instead of keeping a
	 * marked copy of the previous values; the backfill tries it again.
	 *
	 * @param mixed $order The saved object; WooCommerce also saves refunds and
	 *                     WC_Order subclasses (e.g. subscriptions) here.
	 */
	public static function on_save( $order ): void {
		if ( ! self::is_indexable( $order ) ) {
			return;
		}

		try {
			self::write( $order );
		} catch ( \Throwable $error ) {
			self::delete_version_row( (int) $order->get_id() );
			Backfill::mark_incomplete();

			// Not the message: it may quote what the customer typed.
			wc_get_logger()->error(
				sprintf( 'Order %d could not be indexed: %s in %s:%d', $order->get_id(), get_class( $error ), $error->getFile(), $error->getLine() ),
				array( 'source' => 'mhm-order-finder' )
			);
		}
	}

	/**
	 * Only plain shop orders are searched, so only they are indexed. A WC_Order
	 * subclass such as a subscription is a WC_Order but not an order.
	 *
	 * @param mixed $order Any object WooCommerce hands over.
	 */
	public static function is_indexable( $order ): bool {
		return $order instanceof WC_Order && 'shop_order' === $order->get_type();
	}

	/**
	 * The comparison values for an order, as they should be stored.
	 *
	 * Read in 'edit' context: a plugin that filters a getter for DISPLAY (for
	 * example masking the phone) must not decide what is searchable.
	 *
	 * Name and address are JOINED before normalizing, not stored as parts.
	 * A customer is asked for one name and gives one; searching first and
	 * last separately would miss "Ayşe Yılmaz" typed as one string, which
	 * is how support actually types it.
	 *
	 * @return array<string, string>
	 */
	private static function expected_single( WC_Order $order ): array {
		return array(
			self::META_PHONE   => Normalizer::phone(
				(string) $order->get_billing_phone( 'edit' ),
				PhoneCountry::for_order( $order )
			),
			self::META_COMPANY => Normalizer::company( (string) $order->get_billing_company( 'edit' ) ),
			self::META_NAME    => Normalizer::name(
				trim( $order->get_billing_first_name( 'edit' ) . ' ' . $order->get_billing_last_name( 'edit' ) )
			),
			self::META_ADDRESS => Normalizer::address(
				trim( $order->get_billing_address_1( 'edit' ) . ' ' . $order->get_billing_city( 'edit' ) )
			),
		);
	}

	/**
	 * Write every normalized shadow value for an order.
	 *
	 * Calls save_meta_data(), never save(). This runs INSIDE the save cycle,
	 * and a full save would re-enter it - every order write would recurse.
	 *
	 * The version marker is the backfill's only record of "done". It is
	 * removed in the same write that changes a shadow value, and stamped again
	 * only after every row has been read back from the database: WooCommerce
	 * reports neither a failed meta update nor, through save_meta_data(), a
	 * failed insert (measured by the Phase 1B audit, finding B06).
	 */
	public static function write( WC_Order $order ): void {
		$single   = self::expected_single( $order );
		$tracking = self::extract_tracking_numbers( $order );
		$changed  = false;

		foreach ( $single as $key => $value ) {
			$rows = $order->get_meta( $key, false, 'edit' );

			// Two writers at once leave two rows; update_meta_data() keeps one.
			if ( ! is_array( $rows ) || 1 !== count( $rows ) || (string) $order->get_meta( $key, true, 'edit' ) !== $value ) {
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
		if ( self::current_tracking( $order ) !== $tracking ) {
			$order->delete_meta_data( self::META_TRACKING );

			foreach ( $tracking as $number ) {
				$order->add_meta_data( self::META_TRACKING, $number, false );
			}

			$changed = true;
		}

		$stamped = self::INDEX_VERSION === (string) $order->get_meta( self::META_VERSION, true, 'edit' );

		if ( ! $changed && $stamped ) {
			return;
		}

		// Also when only the marker is missing: a cached copy of a removed row
		// must leave the object first, or update_meta_data() below would reuse
		// its id and update a row that no longer exists.
		$order->delete_meta_data( self::META_VERSION );
		self::save_meta_silently( $order );

		if ( self::persisted_matches( (int) $order->get_id(), $single, $tracking ) ) {
			$order->update_meta_data( self::META_VERSION, self::INDEX_VERSION );
			self::save_meta_silently( $order );
			self::refresh_synced_copy( (int) $order->get_id() );

			return;
		}

		/*
		 * Not verified: the order stays pending and the backfill must look
		 * again. The marker is removed with its own statement - it went out in
		 * the same save_meta_data() as the failed rows, so it may still be
		 * there (Fable round, 2026-12-19).
		 */
		self::delete_version_row( (int) $order->get_id() );
		self::refresh_synced_copy( (int) $order->get_id() );
		Backfill::mark_incomplete();
	}

	/**
	 * Bring the shadow in the HPOS tables up to date while legacy storage is
	 * authoritative and compatibility sync is on.
	 *
	 * WooCommerce copies the order there before this class rewrites the shadow,
	 * so that copy kept the PREVIOUS phone, name, company and address - also
	 * after a customer's data was erased (measured 2026-12-24). In the other
	 * direction WooCommerce copies each meta change itself.
	 *
	 * Old rows go first: if the second statement fails, nothing personal stays
	 * behind. New rows are added only for an order WooCommerce has already
	 * copied; it would add its own set later and every row would be doubled.
	 */
	private static function refresh_synced_copy( int $order_id ): void {
		global $wpdb;

		if (
			$order_id <= 0
			|| 'yes' !== get_option( 'woocommerce_custom_orders_table_data_sync_enabled' )
			|| ! class_exists( OrderUtil::class )
			|| OrderUtil::custom_orders_table_usage_is_enabled()
		) {
			return;
		}

		$ours = $wpdb->esc_like( '_mhmorderfinder_' ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned rows in the table WooCommerce is not reading from; no API writes to it and nothing caches it.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d AND meta_key LIKE %s",
				$order_id,
				$ours
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}wc_orders_meta ( order_id, meta_key, meta_value ) SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = m.post_id WHERE m.post_id = %d AND m.meta_key LIKE %s",
				$order_id,
				$ours
			)
		);
		// phpcs:enable
	}

	private static function delete_version_row( int $order_id ): void {
		global $wpdb;

		if ( $order_id <= 0 ) {
			return;
		}

		if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes one plugin-owned marker row.
			$wpdb->delete(
				$wpdb->prefix . 'wc_orders_meta',
				array(
					'order_id' => $order_id,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One row, keyed on order_id and the indexed meta_key.
					'meta_key' => self::META_VERSION,
				),
				array( '%d', '%s' )
			);

			return;
		}

		delete_post_meta( $order_id, self::META_VERSION );
	}

	/**
	 * Tracking numbers currently held on the order object.
	 *
	 * @return list<string>
	 */
	private static function current_tracking( WC_Order $order ): array {
		$existing = array();
		$meta     = $order->get_meta( self::META_TRACKING, false, 'edit' );

		if ( is_array( $meta ) ) {
			foreach ( $meta as $row ) {
				if ( is_object( $row ) && isset( $row->value ) && is_scalar( $row->value ) ) {
					$existing[] = (string) $row->value;
				}
			}
		}

		return $existing;
	}

	/**
	 * Read the shadow rows back from the authoritative table and compare.
	 *
	 * @param array<string, string> $single   Expected single-value rows.
	 * @param list<string>          $tracking Expected tracking rows.
	 */
	private static function persisted_matches( int $order_id, array $single, array $tracking ): bool {
		global $wpdb;

		if ( $order_id <= 0 ) {
			return false;
		}

		$keys         = array_merge( array_keys( $single ), array( self::META_TRACKING ) );
		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );

		if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-back of just-written shadow rows; a cache would defeat the check.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- %s placeholders built from count($keys).
					"SELECT meta_key, meta_value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d AND meta_key IN ({$placeholders}) ORDER BY id",
					array_merge( array( $order_id ), $keys )
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-back of just-written shadow rows; a cache would defeat the check.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- %s placeholders built from count($keys).
					"SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ({$placeholders}) ORDER BY meta_id",
					array_merge( array( $order_id ), $keys )
				)
			);
		}

		if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
			return false;
		}

		$found_single   = array();
		$found_tracking = array();

		foreach ( $rows as $row ) {
			if ( self::META_TRACKING === $row->meta_key ) {
				$found_tracking[] = (string) $row->meta_value;
			} elseif ( ! array_key_exists( $row->meta_key, $found_single ) ) {
				$found_single[ $row->meta_key ] = (string) $row->meta_value;
			} else {
				return false; // A duplicated single-value row is not a clean index.
			}
		}

		ksort( $found_single );
		ksort( $single );
		sort( $found_tracking );
		sort( $tracking );

		return $found_single === $single && $found_tracking === $tracking;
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

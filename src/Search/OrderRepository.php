<?php
/**
 * Storage-mode-aware order candidate queries (HPOS and legacy).
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

use Automattic\WooCommerce\Utilities\OrderUtil;
use InvalidArgumentException;
use WC_Order;

/**
 * The single place in the search pipeline that knows about WooCommerce storage
 * modes (HPOS vs legacy posts/postmeta).
 *
 * Every query returns lightweight Candidate(order_id, created_ts) pairs ordered
 * by date_created_gmt DESC, id DESC BEFORE applying LIMIT so the candidate
 * ceiling never truncates the newest orders.
 */
final class OrderRepository {

	/**
	 * Mapping from searchable field key to its normalized shadow meta key.
	 *
	 * @var array<string, string>
	 */
	private const SHADOW_META_KEYS = array(
		'tracking' => ShadowIndex::META_TRACKING,
		'phone'    => ShadowIndex::META_PHONE,
		'name'     => ShadowIndex::META_NAME,
		'company'  => ShadowIndex::META_COMPANY,
		'address'  => ShadowIndex::META_ADDRESS,
	);

	public function uses_hpos(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Find candidate orders matching a single normalized field query.
	 *
	 * @param string $field   Allowlisted field name.
	 * @param string $value   Normalized comparison value.
	 * @param bool   $partial True for contains (LIKE), false for exact (=).
	 * @param int    $limit   Maximum number of candidates to return.
	 * @param list<string> $equivalents Other stored forms of the same value; exact shadow-meta fields only.
	 * @return list<Candidate>
	 *
	 * @throws InvalidArgumentException When $field is not in the allowlist.
	 */
	public function find( string $field, string $value, bool $partial, int $limit, array $equivalents = array() ): array {
		if ( 'order_number' !== $field && 'email' !== $field && ! isset( self::SHADOW_META_KEYS[ $field ] ) ) {
			throw new InvalidArgumentException(
				sprintf( 'Unknown searchable field: %s', esc_html( $field ) )
			);
		}

		if ( $limit <= 0 || '' === $value ) {
			return array();
		}

		if ( 'order_number' === $field ) {
			return $this->find_by_order_number( $value );
		}

		if ( 'email' === $field ) {
			return $this->find_by_email( $value, $limit );
		}

		return $this->find_by_shadow_meta( self::SHADOW_META_KEYS[ $field ], array_merge( array( $value ), $equivalents ), $partial, $limit );
	}

	/**
	 * Exact lookup by order ID, excluding refunds and trashed/draft records.
	 *
	 * @return list<Candidate>
	 */
	private function find_by_order_number( string $digits ): array {
		$order_id = (int) $digits;

		if ( $order_id <= 0 ) {
			return array();
		}

		$order = wc_get_order( $order_id );

		// Refunds are not WC_Order; subscriptions are, but are not shop orders.
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return array();
		}

		if ( ! in_array( 'wc-' . $order->get_status( 'edit' ), self::searchable_statuses(), true ) ) {
			return array();
		}

		$date       = $order->get_date_created();
		$created_ts = null !== $date ? $date->getTimestamp() : 0;

		return array( new Candidate( $order->get_id(), $created_ts ) );
	}

	/**
	 * Exact billing_email lookup via wc_get_orders() plus single-query timestamp hydration.
	 *
	 * @return list<Candidate>
	 */
	private function find_by_email( string $email, int $limit ): array {
		$raw_ids = wc_get_orders(
			array(
				'billing_email' => $email,
				'type'          => 'shop_order',
				'status'        => self::searchable_statuses(),
				'orderby'       => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'limit'         => $limit,
				'return'        => 'ids',
			)
		);

		if ( ! is_array( $raw_ids ) || array() === $raw_ids ) {
			return array();
		}

		$ids = array();

		foreach ( $raw_ids as $item ) {
			if ( $item instanceof WC_Order ) {
				$id = $item->get_id();
			} elseif ( is_numeric( $item ) ) {
				$id = (int) $item;
			} else {
				continue;
			}

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		if ( array() === $ids ) {
			return array();
		}

		return $this->hydrate_candidates( $ids );
	}

	/**
	 * The statuses a search may return - ONE list for every candidate path.
	 *
	 * WooCommerce's registered order statuses, less the block checkout's
	 * draft: an abandoned checkout is not an order, and WooCommerce's own
	 * order list hides it (show_in_admin_all_list = false). Orders left in a
	 * status whose plugin was removed are not registered and not searched,
	 * as WooCommerce does not list them either. (Phase 1B audit, B02.)
	 *
	 * @return list<string> Prefixed statuses, e.g. "wc-processing".
	 */
	public static function searchable_statuses(): array {
		$statuses = array_keys( wc_get_order_statuses() );

		return array_values( array_diff( $statuses, array( 'wc-checkout-draft' ) ) );
	}

	/**
	 * Query normalized shadow meta across HPOS or legacy tables using explicit
	 * utf8mb4_bin collation so database accent-insensitive collations never
	 * collapse values the normalizer keeps apart.
	 *
	 * An exact match also compares the raw column first, so HPOS's
	 * (meta_key, meta_value) index can narrow the rows before the binary
	 * comparison - CONVERT() on the column alone defeats any index (B12).
	 *
	 * A partial match needs every word of the term, in any order: staff type
	 * the surname first, or the street after the town.
	 *
	 * @param list<string> $values Values an exact match accepts; a partial match reads the first only.
	 * @return list<Candidate>
	 */
	private function find_by_shadow_meta( string $meta_key, array $values, bool $partial, int $limit ): array {
		global $wpdb;

		$statuses = self::searchable_statuses();

		if ( array() === $statuses ) {
			return array();
		}

		$in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		if ( $this->uses_hpos() ) {
			$sql = "SELECT DISTINCT o.id AS order_id, o.date_created_gmt AS created_gmt FROM {$wpdb->prefix}wc_orders o INNER JOIN {$wpdb->prefix}wc_orders_meta m ON m.order_id = o.id AND m.meta_key = %s WHERE o.type = 'shop_order' AND o.status IN ({$in})";
		} else {
			$sql = "SELECT DISTINCT o.id AS order_id, o.post_date_gmt AS created_gmt FROM {$wpdb->posts} o INNER JOIN {$wpdb->postmeta} m ON m.post_id = o.id AND m.meta_key = %s WHERE o.post_type = 'shop_order' AND o.post_status IN ({$in})";
		}

		if ( $partial ) {
			$args = array();

			foreach ( explode( ' ', $values[0] ) as $word ) {
				$sql    = "{$sql} AND CONVERT(m.meta_value USING utf8mb4) COLLATE utf8mb4_bin LIKE CONVERT(%s USING utf8mb4) COLLATE utf8mb4_bin";
				$args[] = '%' . $wpdb->esc_like( $word ) . '%';
			}
		} else {
			$raw    = implode( ',', array_fill( 0, count( $values ), '%s' ) );
			$binary = implode( ',', array_fill( 0, count( $values ), 'CONVERT(%s USING utf8mb4) COLLATE utf8mb4_bin' ) );
			$sql    = "{$sql} AND m.meta_value IN ({$raw}) AND CONVERT(m.meta_value USING utf8mb4) COLLATE utf8mb4_bin IN ({$binary})";
			$args   = array_merge( $values, $values );
		}

		$sql = "{$sql} ORDER BY created_gmt DESC, o.id DESC LIMIT %d";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Storage-aware shadow meta search; results depend on live order data.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Identifiers from $wpdb; every value is a placeholder.
			$wpdb->prepare( $sql, array_merge( array( $meta_key ), $statuses, $args, array( $limit ) ) )
		);

		return self::rows_to_candidates( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Fetch creation timestamps for a set of order IDs in one query.
	 *
	 * @param list<int> $ids Positive order IDs.
	 * @return list<Candidate>
	 */
	private function hydrate_candidates( array $ids ): array {
		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$statuses     = self::searchable_statuses();
		$status_list  = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		if ( array() === $statuses ) {
			return array();
		}

		if ( $this->uses_hpos() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-query timestamp hydration for email candidates on HPOS.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholder lists built from count() only.
					"SELECT id AS order_id, date_created_gmt AS created_gmt FROM {$wpdb->prefix}wc_orders WHERE id IN ({$placeholders}) AND type = 'shop_order' AND status IN ({$status_list}) ORDER BY date_created_gmt DESC, id DESC",
					array_merge( $ids, $statuses )
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-query timestamp hydration for email candidates on legacy posts table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholder lists built from count() only.
					"SELECT ID AS order_id, post_date_gmt AS created_gmt FROM {$wpdb->posts} WHERE ID IN ({$placeholders}) AND post_type = 'shop_order' AND post_status IN ({$status_list}) ORDER BY post_date_gmt DESC, ID DESC",
					array_merge( $ids, $statuses )
				)
			);
		}

		return self::rows_to_candidates( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Convert database result objects into Candidate value objects.
	 *
	 * @param array<int, object> $rows Query rows with order_id and created_gmt properties.
	 * @return list<Candidate>
	 */
	private static function rows_to_candidates( array $rows ): array {
		$candidates = array();

		foreach ( $rows as $row ) {
			if ( ! isset( $row->order_id ) ) {
				continue;
			}

			$order_id   = (int) $row->order_id;
			$created_ts = self::parse_gmt_timestamp( isset( $row->created_gmt ) ? (string) $row->created_gmt : '' );

			if ( $order_id > 0 ) {
				$candidates[] = new Candidate( $order_id, $created_ts );
			}
		}

		return $candidates;
	}

	/**
	 * Parse a MySQL/MariaDB UTC datetime string into a Unix timestamp without
	 * relying on the database session timezone.
	 */
	private static function parse_gmt_timestamp( string $gmt ): int {
		if ( '' === $gmt || str_starts_with( $gmt, '0000-00-00' ) ) {
			return 0;
		}

		$ts = strtotime( $gmt . ' UTC' );

		return false !== $ts ? $ts : 0;
	}
}

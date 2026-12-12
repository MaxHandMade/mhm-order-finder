<?php
/**
 * Storage-mode-aware order candidate queries (HPOS and legacy).
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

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
	 * @return list<Candidate>
	 *
	 * @throws InvalidArgumentException When $field is not in the allowlist.
	 */
	public function find( string $field, string $value, bool $partial, int $limit ): array {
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

		return $this->find_by_shadow_meta( self::SHADOW_META_KEYS[ $field ], $value, $partial, $limit );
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

		// Exclude WC_Order_Refund (which is not an instance of WC_Order).
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		if ( in_array( $order->get_status(), array( 'trash', 'auto-draft' ), true ) ) {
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
		$statuses = array_keys( wc_get_order_statuses() );

		$raw_ids = wc_get_orders(
			array(
				'billing_email' => $email,
				'type'          => 'shop_order',
				'status'        => $statuses,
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
	 * Query normalized shadow meta across HPOS or legacy tables using explicit
	 * utf8mb4_bin collation so database accent-insensitive collations never
	 * collapse distinct characters (e.g. "Şeker" vs "Seker" or "ı" vs "i").
	 *
	 * @return list<Candidate>
	 */
	private function find_by_shadow_meta( string $meta_key, string $value, bool $partial, int $limit ): array {
		global $wpdb;

		$comparison = $partial ? '%' . $wpdb->esc_like( $value ) . '%' : $value;

		if ( $this->uses_hpos() ) {
			$orders = $wpdb->prefix . 'wc_orders';
			$meta   = $wpdb->prefix . 'wc_orders_meta';

			if ( $partial ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Storage-aware shadow meta search on HPOS tables.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names derived from $wpdb->prefix.
						"SELECT DISTINCT o.id AS order_id, o.date_created_gmt AS created_gmt FROM {$orders} o INNER JOIN {$meta} m ON m.order_id = o.id AND m.meta_key = %s WHERE o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft') AND CONVERT(m.meta_value USING utf8mb4) COLLATE utf8mb4_bin LIKE CONVERT(%s USING utf8mb4) COLLATE utf8mb4_bin ORDER BY o.date_created_gmt DESC, o.id DESC LIMIT %d",
						$meta_key,
						$comparison,
						$limit
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Storage-aware shadow meta search on HPOS tables.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names derived from $wpdb->prefix.
						"SELECT DISTINCT o.id AS order_id, o.date_created_gmt AS created_gmt FROM {$orders} o INNER JOIN {$meta} m ON m.order_id = o.id AND m.meta_key = %s WHERE o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft') AND CONVERT(m.meta_value USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(%s USING utf8mb4) COLLATE utf8mb4_bin ORDER BY o.date_created_gmt DESC, o.id DESC LIMIT %d",
						$meta_key,
						$comparison,
						$limit
					)
				);
			}
		} elseif ( $partial ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Storage-aware shadow meta search on legacy postmeta table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID AS order_id, p.post_date_gmt AS created_gmt FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s WHERE p.post_type = 'shop_order' AND p.post_status NOT IN ('trash', 'auto-draft') AND CONVERT(pm.meta_value USING utf8mb4) COLLATE utf8mb4_bin LIKE CONVERT(%s USING utf8mb4) COLLATE utf8mb4_bin ORDER BY p.post_date_gmt DESC, p.ID DESC LIMIT %d",
					$meta_key,
					$comparison,
					$limit
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Storage-aware shadow meta search on legacy postmeta table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID AS order_id, p.post_date_gmt AS created_gmt FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s WHERE p.post_type = 'shop_order' AND p.post_status NOT IN ('trash', 'auto-draft') AND CONVERT(pm.meta_value USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(%s USING utf8mb4) COLLATE utf8mb4_bin ORDER BY p.post_date_gmt DESC, p.ID DESC LIMIT %d",
					$meta_key,
					$comparison,
					$limit
				)
			);
		}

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

		if ( $this->uses_hpos() ) {
			$orders = $wpdb->prefix . 'wc_orders';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-query timestamp hydration for email candidates on HPOS.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name from $wpdb->prefix and %d placeholders built from count($ids).
					"SELECT id AS order_id, date_created_gmt AS created_gmt FROM {$orders} WHERE id IN ({$placeholders}) AND type = 'shop_order' AND status NOT IN ('trash', 'auto-draft') ORDER BY date_created_gmt DESC, id DESC",
					$ids
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-query timestamp hydration for email candidates on legacy posts table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- %d placeholders built from count($ids).
					"SELECT ID AS order_id, post_date_gmt AS created_gmt FROM {$wpdb->posts} WHERE ID IN ({$placeholders}) AND post_type = 'shop_order' AND post_status NOT IN ('trash', 'auto-draft') ORDER BY post_date_gmt DESC, ID DESC",
					$ids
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

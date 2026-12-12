<?php
/**
 * Batched shadow-index backfill for pre-existing WooCommerce orders.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Search;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WC_Order;

/**
 * Generates shadow meta rows for orders that existed before this plugin was
 * installed.
 *
 * Shadow meta is normally written on order save (ShadowIndex::hook). Without a
 * backfill pass, every pre-existing order on a store would be invisible to
 * phone, company, name, address and tracking search until edited.
 */
final class Backfill {

	public const CRON_HOOK = 'mhmorderfinder_backfill';

	public const CRON_SCHEDULE = 'mhmorderfinder_every_5_minutes';

	public const DEFAULT_BATCH_SIZE = 200;

	public static function hook(): void {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Temporary 5-minute backfill schedule; self-unschedules once pending_count() reaches zero.
		add_filter( 'cron_schedules', array( self::class, 'register_cron_schedule' ) );
		add_action( self::CRON_HOOK, array( self::class, 'handle_cron' ) );
		add_action( 'admin_init', array( self::class, 'maybe_schedule_in_admin' ) );
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
	}

	/**
	 * Register the 5-minute WP-Cron interval used while backfill is pending.
	 *
	 * @param array<string, array{interval: int, display: string}> $schedules Existing schedules.
	 * @return array<string, array{interval: int, display: string}>
	 */
	public static function register_cron_schedule( array $schedules ): array {
		if ( ! isset( $schedules[ self::CRON_SCHEDULE ] ) ) {
			$schedules[ self::CRON_SCHEDULE ] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 5 minutes (MHM Order Finder)', 'mhm-order-finder' ),
			);
		}

		return $schedules;
	}

	/**
	 * Count non-trashed orders that do not yet carry the current shadow index
	 * completion/version marker.
	 */
	public static function pending_count(): int {
		global $wpdb;

		if ( self::uses_hpos() ) {
			$orders = $wpdb->prefix . 'wc_orders';
			$meta   = $wpdb->prefix . 'wc_orders_meta';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live backfill progress count against HPOS orders tables.
			$count = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names derived from $wpdb->prefix.
					"SELECT COUNT(*) FROM {$orders} o LEFT JOIN {$meta} m ON m.order_id = o.id AND m.meta_key = %s AND m.meta_value = %s WHERE o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft') AND m.id IS NULL",
					ShadowIndex::META_VERSION,
					ShadowIndex::INDEX_VERSION
				)
			);

			return (int) $count;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live backfill progress count against legacy postmeta table.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s WHERE p.post_type = 'shop_order' AND p.post_status NOT IN ('trash', 'auto-draft') AND pm.meta_id IS NULL",
				ShadowIndex::META_VERSION,
				ShadowIndex::INDEX_VERSION
			)
		);

		return (int) $count;
	}

	public static function is_complete(): bool {
		return 0 === self::pending_count();
	}

	/**
	 * Shadow-index up to $size pending orders and return how many were written.
	 */
	public static function run_batch( int $size = self::DEFAULT_BATCH_SIZE ): int {
		if ( $size <= 0 ) {
			return 0;
		}

		$ids       = self::pending_order_ids( $size );
		$processed = 0;

		foreach ( $ids as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( $order instanceof WC_Order ) {
				ShadowIndex::write( $order );
				++$processed;
			}
		}

		return $processed;
	}

	/**
	 * Ensure the recurring cron event is scheduled whenever orders remain.
	 */
	public static function schedule(): void {
		if ( self::is_complete() ) {
			self::unschedule();
			return;
		}

		if ( false === wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), self::CRON_SCHEDULE, self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * WP-Cron callback: process one batch and cancel itself once complete.
	 */
	public static function handle_cron(): void {
		self::run_batch( self::DEFAULT_BATCH_SIZE );

		if ( self::is_complete() ) {
			self::unschedule();
		}
	}

	/**
	 * Schedule backfill from wp-admin if not already queued.
	 */
	public static function maybe_schedule_in_admin(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( false !== wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}

		if ( ! self::is_complete() ) {
			wp_schedule_event( time(), self::CRON_SCHEDULE, self::CRON_HOOK );
		}
	}

	/**
	 * Show a progress notice in wp-admin only while pre-existing orders remain.
	 */
	public static function render_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$pending = self::pending_count();

		if ( $pending <= 0 ) {
			return;
		}

		$message = sprintf(
			/* translators: %d: number of pre-existing WooCommerce orders remaining to be indexed. */
			_n(
				'MHM Order Finder is indexing %d pre-existing order in the background so phone, name, company, address, and tracking searches cover your store history.',
				'MHM Order Finder is indexing %d pre-existing orders in the background so phone, name, company, address, and tracking searches cover your store history.',
				$pending,
				'mhm-order-finder'
			),
			$pending
		);

		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	/**
	 * Fetch up to $limit pending order IDs, newest first.
	 *
	 * @return list<int>
	 */
	private static function pending_order_ids( int $limit ): array {
		global $wpdb;

		if ( self::uses_hpos() ) {
			$orders = $wpdb->prefix . 'wc_orders';
			$meta   = $wpdb->prefix . 'wc_orders_meta';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched backfill ID lookup against HPOS orders tables.
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names derived from $wpdb->prefix.
					"SELECT o.id FROM {$orders} o LEFT JOIN {$meta} m ON m.order_id = o.id AND m.meta_key = %s AND m.meta_value = %s WHERE o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft') AND m.id IS NULL ORDER BY o.id DESC LIMIT %d",
					ShadowIndex::META_VERSION,
					ShadowIndex::INDEX_VERSION,
					$limit
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched backfill ID lookup against legacy postmeta table.
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s WHERE p.post_type = 'shop_order' AND p.post_status NOT IN ('trash', 'auto-draft') AND pm.meta_id IS NULL ORDER BY p.ID DESC LIMIT %d",
					ShadowIndex::META_VERSION,
					ShadowIndex::INDEX_VERSION,
					$limit
				)
			);
		}

		return array_values( array_map( 'intval', is_array( $rows ) ? $rows : array() ) );
	}

	private static function uses_hpos(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}
}

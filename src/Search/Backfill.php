<?php
/**
 * Batched shadow-index backfill for pre-existing WooCommerce orders.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Search;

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

	/**
	 * Seconds one cron run may index. One batch per five minutes meant 42 hours
	 * for 100,000 orders (measured 2026-12-24).
	 */
	public const TIME_BUDGET = 20;

	/**
	 * Daily recount. OPTION_DONE is a record of the past: an importer or a
	 * database copy adds orders without any WooCommerce hook.
	 */
	public const CHECK_HOOK = 'mhmorderfinder_index_check';

	/**
	 * Which order storage the index was built for: "hpos" or "legacy", with
	 * REOPENING behind it while the old markers are still being removed.
	 * See follow_storage_switch().
	 */
	public const OPTION_STORAGE = 'mhmorderfinder_index_storage';

	private const REOPENING = ':reopening';

	/**
	 * Markers removed by one statement. All 100,000 in one took 28 seconds, and
	 * every order saved meanwhile waited for it (measured 2026-12-24).
	 */
	public const REOPEN_BATCH = 1000;

	/**
	 * Seconds an admin page may spend on removing markers.
	 */
	private const REOPEN_BUDGET = 2.0;

	/**
	 * Holds INDEX_VERSION once every order carries it. Without it every admin
	 * page counted the whole order table twice, forever (Phase 1B audit, B11).
	 * Cleared by activation, by a failed shadow write and by reset_progress().
	 */
	public const OPTION_DONE = 'mhmorderfinder_backfill_done';

	/**
	 * Lowest order ID handled in the current pass. Each batch continues BELOW
	 * it, so an order that cannot be indexed is passed over instead of being
	 * picked first forever (B09); when nothing is left below, the next pass
	 * starts again from the top and retries it. Failures stay pending and
	 * counted - nothing is hidden (Fable round, 2026-12-19).
	 */
	public const OPTION_CURSOR = 'mhmorderfinder_backfill_cursor';

	/**
	 * GMT time of the last deactivation. Orders edited after it carry a stale
	 * shadow, because nothing listened while the plugin was off (B07).
	 */
	public const OPTION_DEACTIVATED_AT = 'mhmorderfinder_deactivated_at';

	/**
	 * One count per request: admin_init and admin_notices both ask.
	 */
	private static ?int $request_count = null;

	public static function hook(): void {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Temporary 5-minute backfill schedule; self-unschedules once the index is complete.
		add_filter( 'cron_schedules', array( self::class, 'register_cron_schedule' ) );
		add_action( self::CRON_HOOK, array( self::class, 'handle_cron' ) );
		add_action( self::CHECK_HOOK, array( self::class, 'recheck' ) );
		add_action( 'admin_init', array( self::class, 'follow_storage_switch' ), 5 );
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
				// Not translated: other plugins may ask for the schedules before
				// translations may load. Only cron tools show this label.
				'display'  => 'Every 5 minutes (MHM Order Finder)',
			);
		}

		return $schedules;
	}

	/**
	 * Orders still to index, for display. 0 once the index is complete.
	 */
	public static function pending_count(): int {
		if ( self::is_marked_done() ) {
			return 0;
		}

		return max( 0, (int) self::count_pending() );
	}

	/**
	 * Complete only when a count SUCCEEDED and found nothing. A failed query is
	 * not "nothing pending" (B10): wpdb returns null on error.
	 */
	public static function is_complete(): bool {
		if ( self::is_marked_done() ) {
			return true;
		}

		if ( str_ends_with( (string) get_option( self::OPTION_STORAGE, '' ), self::REOPENING ) ) {
			return false;
		}

		if ( 0 !== self::count_pending() ) {
			return false;
		}

		update_option( self::OPTION_DONE, ShadowIndex::INDEX_VERSION, true );

		return true;
	}

	/**
	 * Forget all progress: the next check counts the order table again.
	 */
	public static function reset_progress(): void {
		delete_option( self::OPTION_DONE );
		delete_option( self::OPTION_CURSOR );
		self::$request_count = null;
	}

	/**
	 * A shadow write that could not be verified reopens the backfill.
	 */
	public static function mark_incomplete(): void {
		delete_option( self::OPTION_DONE );
		self::$request_count = null;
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

			if ( ShadowIndex::is_indexable( $order ) ) {
				// The table says this order has no marker. A persistent object
				// cache may still say it has one, and write() would believe it.
				// With HPOS data caching on, the forced read is served from
				// that cache too, so the marker is dropped here as well.
				$order->read_meta_data( true );
				$order->delete_meta_data( ShadowIndex::META_VERSION );
				ShadowIndex::on_save( $order );

				if ( ShadowIndex::INDEX_VERSION === (string) $order->get_meta( ShadowIndex::META_VERSION, true, 'edit' ) ) {
					++$processed;
				}
			}
		}

		if ( array() !== $ids ) {
			update_option( self::OPTION_CURSOR, min( $ids ), false );
		}

		self::$request_count = null;

		return $processed;
	}

	/**
	 * Run batches until the time is spent or nothing more can be written.
	 *
	 * Always at least one batch, so a slow server still advances. A batch is
	 * started only if one as long as the last still fits: the budget is an
	 * upper bound, not the moment the last batch begins.
	 *
	 * @param float $seconds Time budget.
	 * @return int Orders written.
	 */
	public static function run_for( float $seconds ): int {
		$started = microtime( true );
		$total   = 0;

		do {
			$batch_started = microtime( true );
			$written       = self::run_batch( self::DEFAULT_BATCH_SIZE );
			$total        += $written;

			// Thousands of loaded orders would otherwise stay in memory.
			if ( wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}

			$now  = microtime( true );
			$fits = ( $now - $started ) + ( $now - $batch_started ) < $seconds;
		} while ( $written > 0 && $fits );

		return $total;
	}

	/**
	 * Reopen the index when WooCommerce's authoritative order storage changed.
	 *
	 * With compatibility sync on, WooCommerce copies an order to the other
	 * table before this plugin writes its shadow, so the copy carries the
	 * shadow of the save BEFORE - under a valid marker. After the switch the
	 * index looks complete and answers with the previous phone, name or address
	 * (measured 2026-12-24). No timestamp tells which copies are behind, so
	 * every order is checked again; write() rewrites only rows that differ.
	 *
	 * Hooked to admin_init, so it takes no argument: WordPress passes one.
	 */
	public static function follow_storage_switch(): void {
		self::continue_storage_switch( self::REOPEN_BUDGET );
	}

	/**
	 * The work of follow_storage_switch(), within a time budget.
	 *
	 * @param float $seconds Time to spend on removing markers; at least one batch.
	 * @return bool False while markers are left. The next request continues.
	 */
	public static function continue_storage_switch( float $seconds ): bool {
		if ( ! class_exists( OrderUtil::class ) ) {
			return true;
		}

		$current = self::uses_hpos() ? 'hpos' : 'legacy';
		$known   = (string) get_option( self::OPTION_STORAGE, '' );

		if ( $current === $known ) {
			return true;
		}

		if ( '' === $known ) {
			update_option( self::OPTION_STORAGE, $current, true );
			return true;
		}

		if ( $current . self::REOPENING !== $known ) {
			self::reopen_every_order();
		}

		// The record moves only after the markers are gone, so a failed or
		// interrupted reset is continued on the next request.
		if ( ! self::remove_markers( $seconds ) ) {
			return false;
		}

		update_option( self::OPTION_STORAGE, $current, true );
		self::reset_progress();
		self::schedule();

		return true;
	}

	/**
	 * Daily: forget "complete" and count again.
	 */
	public static function recheck(): void {
		self::follow_storage_switch();
		self::mark_incomplete();
		self::schedule();
	}

	/**
	 * Activation: orders edited while the plugin was off are indexed again.
	 */
	public static function on_activation(): void {
		$since = get_option( self::OPTION_DEACTIVATED_AT );

		if ( is_string( $since ) && '' !== $since && function_exists( 'wc_get_order' ) ) {
			self::invalidate_modified_since( $since );
		}

		delete_option( self::OPTION_DEACTIVATED_AT );
		self::follow_storage_switch();
		self::reset_progress();
	}

	/**
	 * Deactivation: stop the cron and remember when listening stopped.
	 */
	public static function on_deactivation(): void {
		self::unschedule();
		wp_clear_scheduled_hook( self::CHECK_HOOK );
		update_option( self::OPTION_DEACTIVATED_AT, gmdate( 'Y-m-d H:i:s' ), false );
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
	 * WP-Cron callback: index for TIME_BUDGET seconds, cancel itself once complete.
	 */
	public static function handle_cron(): void {
		$started = microtime( true );

		if ( ! self::continue_storage_switch( (float) self::TIME_BUDGET ) ) {
			return;
		}

		self::run_for( self::TIME_BUDGET - ( microtime( true ) - $started ) );

		if ( self::is_complete() ) {
			self::unschedule();
		}
	}

	/**
	 * Schedule the daily check, and the backfill while orders remain, from
	 * wp-admin: a network site or a restored database never ran activation.
	 */
	public static function maybe_schedule_in_admin(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( false === wp_next_scheduled( self::CHECK_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CHECK_HOOK );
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
			/* translators: %s: number of existing WooCommerce orders remaining to be indexed. */
			_n(
				'MHM Order Finder is indexing %s existing order in the background so phone, name, company, address, and tracking searches cover your store history.',
				'MHM Order Finder is indexing %s existing orders in the background so phone, name, company, address, and tracking searches cover your store history.',
				$pending,
				'mhm-order-finder'
			),
			number_format_i18n( $pending )
		);

		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	private static function is_marked_done(): bool {
		return ShadowIndex::INDEX_VERSION === (string) get_option( self::OPTION_DONE, '' );
	}

	/**
	 * Query the orders without the current version marker: how many there are,
	 * or the newest IDs among them.
	 *
	 * Both questions are asked here so they always mean the same orders; a
	 * count that disagreed with the list would keep the backfill running.
	 *
	 * @param int|null $limit Most IDs to return; null returns the count instead.
	 * @param int      $below Only IDs below this one; 0 for all.
	 * @return array<int, string> Empty when the query failed.
	 */
	private static function query_pending( ?int $limit, int $below ): array {
		global $wpdb;

		if ( self::uses_hpos() ) {
			$from = "FROM {$wpdb->prefix}wc_orders o LEFT JOIN {$wpdb->prefix}wc_orders_meta m ON m.order_id = o.id AND m.meta_key = %s AND m.meta_value = %s WHERE o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft') AND m.id IS NULL";
		} else {
			$from = "FROM {$wpdb->posts} o LEFT JOIN {$wpdb->postmeta} m ON m.post_id = o.id AND m.meta_key = %s AND m.meta_value = %s WHERE o.post_type = 'shop_order' AND o.post_status NOT IN ('trash', 'auto-draft') AND m.meta_id IS NULL";
		}

		$args = array( ShadowIndex::META_VERSION, ShadowIndex::INDEX_VERSION );

		if ( $below > 0 ) {
			$from   = "{$from} AND o.id < %d";
			$args[] = $below;
		}

		$sql = "SELECT COUNT(*) {$from}";

		if ( null !== $limit ) {
			$sql    = "SELECT o.id {$from} ORDER BY o.id DESC LIMIT %d";
			$args[] = $limit;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live backfill progress and batched ID lookup.
		$rows = $wpdb->get_col(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from $wpdb identifiers and placeholders only.
			$wpdb->prepare( $sql, $args )
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Live count of pending orders; null when the query failed.
	 */
	private static function count_pending(): ?int {
		global $wpdb;

		if ( null !== self::$request_count ) {
			return self::$request_count;
		}

		$rows = self::query_pending( null, 0 );

		if ( ! isset( $rows[0] ) || '' !== $wpdb->last_error ) {
			return null;
		}

		self::$request_count = (int) $rows[0];

		return self::$request_count;
	}

	/**
	 * Fetch up to $limit pending order IDs below the pass cursor, newest first;
	 * start a new pass from the top when nothing is left below it.
	 *
	 * @return list<int>
	 */
	private static function pending_order_ids( int $limit ): array {
		$cursor = (int) get_option( self::OPTION_CURSOR, 0 );
		$ids    = self::select_pending_ids( $limit, $cursor );

		if ( array() === $ids && $cursor > 0 ) {
			delete_option( self::OPTION_CURSOR );
			$ids = self::select_pending_ids( $limit, 0 );
		}

		return $ids;
	}

	/**
	 * @return list<int>
	 */
	private static function select_pending_ids( int $limit, int $below ): array {
		return array_values( array_map( 'intval', self::query_pending( $limit, $below ) ) );
	}

	/**
	 * Remove the version marker from orders that may have changed since $since.
	 *
	 * HPOS: wc_orders.date_updated_gmt moves on every save, so only orders
	 * written at or after $since are reopened.
	 *
	 * Legacy: before WooCommerce 11.4 the posts row is updated only when the
	 * date, status, parent or excerpt changes (update() in
	 * abstract-wc-order-data-store-cpt.php); an edit to billing fields alone
	 * leaves post_modified_gmt where it was (measured 2026-12-19, Fable round of
	 * the Phase 1B audit). 11.4 records every save, but our minimum is 11.1 and
	 * an order may have been edited before the shop updated. No timestamp can
	 * tell, so every shop order is reopened. write() rewrites only rows that
	 * differ, so the pass mostly reads.
	 */
	private static function invalidate_modified_since( string $since ): void {
		global $wpdb;

		if ( self::uses_hpos() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off activation reconciliation.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names derived from $wpdb->prefix.
					"DELETE m FROM {$wpdb->prefix}wc_orders_meta m INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = m.order_id WHERE m.meta_key = %s AND o.type = 'shop_order' AND o.date_updated_gmt >= %s",
					ShadowIndex::META_VERSION,
					$since
				)
			);

			return;
		}

		self::reopen_every_order();
	}

	/**
	 * Have follow_storage_switch() remove every marker, over as many requests as
	 * that takes.
	 */
	private static function reopen_every_order(): void {
		update_option( self::OPTION_STORAGE, ( self::uses_hpos() ? 'hpos' : 'legacy' ) . self::REOPENING, true );
		self::reset_progress();
		self::schedule();
	}

	/**
	 * Remove version markers from the authoritative storage, batch by batch.
	 *
	 * The rows are named by their own id, so a statement locks only rows it
	 * removes and an order saved at the same moment does not wait for it.
	 *
	 * @param float $seconds Time budget; at least one batch.
	 * @return bool True when none are left; false when the time is up or a query failed.
	 */
	private static function remove_markers( float $seconds ): bool {
		global $wpdb;

		$started = microtime( true );
		$table   = self::uses_hpos() ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
		$column  = self::uses_hpos() ? 'id' : 'meta_id';

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned marker rows; what is left must come from the table.
			$ids = $wpdb->get_col(
				$wpdb->prepare( 'SELECT %i FROM %i WHERE meta_key = %s LIMIT %d', $column, $table, ShadowIndex::META_VERSION, self::REOPEN_BATCH )
			);

			if ( '' !== $wpdb->last_error ) {
				return false;
			}

			if ( array() === $ids ) {
				return true;
			}

			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$sql          = self::uses_hpos()
				? "DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE id IN ({$placeholders})"
				: "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ({$placeholders})";

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned marker rows; run_batch() drops a marker the object cache still holds.
			$deleted = $wpdb->query(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from $wpdb identifiers and placeholders only.
				$wpdb->prepare( $sql, $ids )
			);

			if ( false === $deleted ) {
				return false;
			}

			if ( count( $ids ) < self::REOPEN_BATCH ) {
				return true;
			}
		} while ( microtime( true ) - $started < $seconds );

		return false;
	}

	private static function uses_hpos(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}
}

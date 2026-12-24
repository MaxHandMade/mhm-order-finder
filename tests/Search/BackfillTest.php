<?php
/**
 * Integration tests for pre-existing order shadow backfill and cron scheduling.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use MHMOrderFinder\Search\Backfill;
use MHMOrderFinder\Search\CompanyFieldNotice;
use MHMOrderFinder\Search\MatchedOrder;
use MHMOrderFinder\Search\OrderRepository;
use MHMOrderFinder\Search\SearchService;
use MHMOrderFinder\Search\ShadowIndex;
use Automattic\WooCommerce\Utilities\OrderUtil;
use WC_Order;
use WP_UnitTestCase;

final class BackfillTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Backfill::reset_progress();
	}

	public function tear_down(): void {
		wp_clear_scheduled_hook( Backfill::CRON_HOOK );
		wp_clear_scheduled_hook( Backfill::CHECK_HOOK );
		Backfill::reset_progress();
		parent::tear_down();
	}

	/**
	 * Insert orders the way an importer or a database copy does: SQL only, no
	 * WooCommerce hook, no shadow rows.
	 */
	private function insert_orders_by_sql( int $count ): void {
		global $wpdb;

		$hpos  = ( new OrderRepository() )->uses_hpos();
		$table = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
		$first = 1 + max( 70000, (int) $wpdb->get_var( 'SELECT MAX(' . ( $hpos ? 'id' : 'ID' ) . ") FROM {$table}" ) );
		$rows  = array();

		for ( $id = $first; $id < $first + $count; $id++ ) {
			$rows[] = $hpos
				? "({$id}, 'wc-completed', 'TRY', 'shop_order', 0, '2026-01-01 10:00:00', '2026-01-01 10:00:00')"
				: "({$id}, 'wc-completed', 'shop_order', '2026-01-01 10:00:00', '2026-01-01 10:00:00', '2026-01-01 10:00:00', '2026-01-01 10:00:00', '', '', '', '', '', '')";
		}

		$columns = $hpos
			? 'id, status, currency, type, customer_id, date_created_gmt, date_updated_gmt'
			: 'ID, post_status, post_type, post_date, post_date_gmt, post_modified, post_modified_gmt, post_content, post_title, post_excerpt, to_ping, pinged, post_content_filtered';

		self::assertSame( $count, $wpdb->query( "INSERT INTO {$table} ({$columns}) VALUES " . implode( ',', $rows ) ) );
	}

	/**
	 * @return list<int>
	 */
	private static function search_ids( string $term ): array {
		return array_map(
			static fn( MatchedOrder $row ): int => $row->order_id(),
			( new SearchService() )->search( $term )['rows']
		);
	}

	/**
	 * Persist test-fixture meta changes without HPOS's after_meta_change()
	 * triggering a full $order->save() across a 1-second wall-clock tick.
	 */
	private function save_fixture_meta( WC_Order $order ): void {
		$suppress = static fn(): bool => false;
		add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $suppress, PHP_INT_MAX );

		try {
			$order->save_meta_data();
		} finally {
			remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $suppress, PHP_INT_MAX );
		}
	}

	/**
	 * Create an order that simulates a pre-existing store order saved before
	 * this plugin was installed (no shadow meta rows).
	 */
	private function create_unshadowed_order( string $phone, string $company ): WC_Order {
		$order = new WC_Order();
		$order->set_billing_phone( $phone );
		$order->set_billing_company( $company );
		$order->save();

		foreach ( ShadowIndex::all_meta_keys() as $key ) {
			$order->delete_meta_data( $key );
		}
		$this->save_fixture_meta( $order );

		// A store whose orders predate the plugin has no completion record.
		Backfill::reset_progress();

		return $order;
	}

	public function test_orders_saved_before_the_plugin_are_counted_as_pending(): void {
		$this->create_unshadowed_order( '0532 123 45 67', 'MHMTEST-Işık Ltd' );

		self::assertGreaterThan( 0, Backfill::pending_count() );
		self::assertFalse( Backfill::is_complete() );
	}

	public function test_a_batch_shadows_pending_orders_and_reduces_the_count(): void {
		$o1 = $this->create_unshadowed_order( '0532 111 11 11', 'MHMTEST-Bir' );
		$o2 = $this->create_unshadowed_order( '0532 222 22 22', 'MHMTEST-İki' );
		$o3 = $this->create_unshadowed_order( '0532 333 33 33', 'MHMTEST-Üç' );

		$before = Backfill::pending_count();
		self::assertGreaterThanOrEqual( 3, $before );

		$done = Backfill::run_batch( 2 );

		self::assertSame( 2, $done );
		self::assertSame( $before - 2, Backfill::pending_count() );

		// Finish remaining orders.
		while ( ! Backfill::is_complete() ) {
			$batch = Backfill::run_batch( 10 );
			if ( 0 === $batch ) {
				break;
			}
		}

		self::assertTrue( Backfill::is_complete() );
		self::assertSame( '+905321111111', wc_get_order( $o1->get_id() )->get_meta( ShadowIndex::META_PHONE ) );
		self::assertSame( 'mhmtest-iki', wc_get_order( $o2->get_id() )->get_meta( ShadowIndex::META_COMPANY ) );
		self::assertSame( '+905323333333', wc_get_order( $o3->get_id() )->get_meta( ShadowIndex::META_PHONE ) );
	}

	/**
	 * Turns red if: the batch re-processes orders that already have shadows,
	 * which would make the job never finish on a large store.
	 */
	public function test_a_second_run_does_not_reprocess_finished_orders(): void {
		$this->create_unshadowed_order( '0532 444 44 44', '' );

		while ( ! Backfill::is_complete() ) {
			if ( 0 === Backfill::run_batch( 50 ) ) {
				break;
			}
		}

		self::assertSame( 0, Backfill::pending_count() );
		self::assertSame( 0, Backfill::run_batch( 50 ) );
	}

	public function test_trashed_orders_are_not_counted_as_pending(): void {
		$order = $this->create_unshadowed_order( '0532 555 55 55', 'MHMTEST-Trashed' );
		$order->delete( false ); // Move to trash.

		// Strip shadow meta again in case trash transition triggered save hook.
		$trashed = wc_get_order( $order->get_id() );
		if ( $trashed instanceof WC_Order ) {
			foreach ( ShadowIndex::all_meta_keys() as $key ) {
				$trashed->delete_meta_data( $key );
			}
			$this->save_fixture_meta( $trashed );
		}

		// Finish any unrelated pending orders first so we assert cleanly.
		Backfill::run_batch( 50 );

		self::assertSame( 0, Backfill::pending_count() );
		self::assertTrue( Backfill::is_complete() );
	}

	public function test_cron_schedules_when_pending_and_unschedules_when_complete(): void {
		$schedules = apply_filters( 'cron_schedules', array() );
		self::assertArrayHasKey( Backfill::CRON_SCHEDULE, $schedules );
		self::assertSame( 300, $schedules[ Backfill::CRON_SCHEDULE ]['interval'] );

		$this->create_unshadowed_order( '0532 666 66 66', 'MHMTEST-Cron' );
		self::assertGreaterThan( 0, Backfill::pending_count(), 'Unshadowed order must be pending before scheduling.' );

		Backfill::schedule();
		self::assertNotFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );

		Backfill::handle_cron();
		self::assertTrue( Backfill::is_complete() );
		self::assertFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );
	}

	public function test_uninstall_clears_backfill_cron_and_company_notice_dismissal(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		CompanyFieldNotice::dismiss( $user_id );
		self::assertSame( '1', (string) get_user_meta( $user_id, CompanyFieldNotice::DISMISS_META_KEY, true ) );

		wp_schedule_event( time() + 60, Backfill::CRON_SCHEDULE, Backfill::CRON_HOOK );
		self::assertNotFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'mhm-order-finder/mhm-order-finder.php' );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		self::assertFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );
		self::assertSame( '', (string) get_user_meta( $user_id, CompanyFieldNotice::DISMISS_META_KEY, true ) );
	}

	/**
	 * A half-indexed order (where only META_PHONE was written before a crash,
	 * leaving company/name/address and META_VERSION absent) must STILL be
	 * treated as pending and completely re-indexed by Backfill.
	 *
	 * Turns red if: Backfill checks META_PHONE existence instead of the
	 * post-write META_VERSION completion marker.
	 */
	public function test_partially_indexed_order_with_only_phone_meta_is_still_pending_and_reindexed(): void {
		$order = $this->create_unshadowed_order( '0532 777 88 99', 'MHMTEST-Yarım İndeks' );
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Işık' );
		$order->save();

		// Strip every shadow key, then write ONLY META_PHONE to simulate an
		// interrupted write that stopped right after the phone row.
		foreach ( ShadowIndex::all_meta_keys() as $key ) {
			$order->delete_meta_data( $key );
		}
		$order->update_meta_data( ShadowIndex::META_PHONE, '+905327778899' );
		$this->save_fixture_meta( $order );

		self::assertGreaterThan( 0, Backfill::pending_count() );
		self::assertFalse( Backfill::is_complete() );

		while ( ! Backfill::is_complete() ) {
			if ( 0 === Backfill::run_batch( 50 ) ) {
				break;
			}
		}

		self::assertTrue( Backfill::is_complete() );

		wp_cache_flush();
		$reloaded = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $reloaded );
		self::assertSame( '+905327778899', $reloaded->get_meta( ShadowIndex::META_PHONE ) );
		self::assertSame( 'mhmtest-yarim indeks', $reloaded->get_meta( ShadowIndex::META_COMPANY ) );
		self::assertSame( 'ayse isik', $reloaded->get_meta( ShadowIndex::META_NAME ) );
		self::assertSame( ShadowIndex::INDEX_VERSION, (string) $reloaded->get_meta( ShadowIndex::META_VERSION ) );
	}

	/**
	 * Orders carrying an older shadow version marker (e.g. written under v1
	 * before the pure-PHP NFC fallback) must be picked up and re-indexed by
	 * Backfill.
	 */
	public function test_outdated_shadow_version_orders_are_reindexed_by_backfill(): void {
		$order = new WC_Order();
		$order->set_billing_company( "I\u{0307}S\u{0327}IK LTD" ); // Decomposed NFD.
		$order->save();

		// Simulate a stale v1 shadow record written without NFC normalization.
		$order->update_meta_data( ShadowIndex::META_COMPANY, "ı\u{0307}s\u{0327}ık ltd" );
		$order->update_meta_data( ShadowIndex::META_VERSION, '1' );
		$this->save_fixture_meta( $order );

		self::assertGreaterThan( 0, Backfill::pending_count() );

		while ( ! Backfill::is_complete() ) {
			if ( 0 === Backfill::run_batch( 50 ) ) {
				break;
			}
		}

		wp_cache_flush();
		$reloaded = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $reloaded );
		self::assertSame( 'isik ltd', $reloaded->get_meta( ShadowIndex::META_COMPANY ) );
		self::assertSame( ShadowIndex::INDEX_VERSION, (string) $reloaded->get_meta( ShadowIndex::META_VERSION ) );
	}

	/**
	 * Deactivating the plugin must clear any scheduled backfill cron event.
	 *
	 * Turns red if: register_deactivation_hook() is removed from the plugin
	 * bootstrap.
	 */
	public function test_deactivation_hook_unschedules_pending_backfill_cron(): void {
		$deactivation_hook = 'deactivate_' . plugin_basename( MHMORDERFINDER_PLUGIN_FILE );

		self::assertNotFalse(
			has_action( $deactivation_hook, array( Backfill::class, 'on_deactivation' ) ),
			'Backfill::on_deactivation() must be registered on the plugin deactivation hook.'
		);

		wp_schedule_event( time() + 60, Backfill::CRON_SCHEDULE, Backfill::CRON_HOOK );
		self::assertNotFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );

		do_action( $deactivation_hook );

		self::assertFalse(
			wp_next_scheduled( Backfill::CRON_HOOK ),
			'Deactivating the plugin left the backfill cron event scheduled.'
		);
	}

	/**
	 * Moving a store from legacy to HPOS, the way WooCommerce tells it to:
	 * compatibility sync on, then the switch.
	 *
	 * WooCommerce copies an order to the other table BEFORE this plugin writes
	 * its shadow, so the copy carries the shadow of the save before - with a
	 * valid version marker. Measured 2026-12-24: after the switch the old phone
	 * found the order, the new one did not, and the index said "complete".
	 *
	 * Turns red if: a change of the authoritative storage does not reopen the index.
	 */
	public function test_a_switch_to_hpos_reindexes_stale_rows(): void {
		if ( ( new OrderRepository() )->uses_hpos() ) {
			self::markTestSkipped( 'The switch starts from legacy storage.' );
		}

		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'yes' );
		Backfill::follow_storage_switch();
		self::assertSame( 'legacy', get_option( Backfill::OPTION_STORAGE ) );

		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();
		$order->set_billing_phone( '0533 999 88 77' );
		$order->save();
		self::assertTrue( Backfill::is_complete() );

		$hpos = static fn(): string => 'yes';
		add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $hpos );

		try {
			wp_cache_flush(); // The switch is a new request.
			self::assertTrue( ( new OrderRepository() )->uses_hpos() );

			Backfill::follow_storage_switch();

			self::assertSame( 'hpos', get_option( Backfill::OPTION_STORAGE ) );
			self::assertFalse( Backfill::is_complete(), 'The index still claims to be complete.' );
			self::assertNotFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );

			Backfill::run_for( 5.0 );

			self::assertTrue( Backfill::is_complete() );
			self::assertSame( array( $order->get_id() ), self::search_ids( '0533 999 88 77' ) );
			self::assertSame( array(), self::search_ids( '0532 123 45 67' ), 'The replaced phone still finds the order.' );
		} finally {
			remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $hpos );
		}
	}

	/**
	 * One statement over 100,000 markers took 28 seconds, and every order saved
	 * meanwhile waited for it (measured 2026-12-24).
	 *
	 * Turns red if: the markers go out in one piece, or a reset that is only
	 * half done counts as a complete index.
	 */
	public function test_a_large_reset_is_split_over_requests(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		global $wpdb;
		$hpos = ( new OrderRepository() )->uses_hpos();
		list( $table, $column ) = $hpos ? array( $wpdb->prefix . 'wc_orders_meta', 'order_id' ) : array( $wpdb->postmeta, 'post_id' );
		$row  = $wpdb->prepare( '(%d, %s, %s)', $order->get_id(), ShadowIndex::META_VERSION, ShadowIndex::INDEX_VERSION );
		$wpdb->query( "INSERT INTO {$table} ({$column}, meta_key, meta_value) VALUES " . implode( ',', array_fill( 0, Backfill::REOPEN_BATCH, $row ) ) );

		update_option( Backfill::OPTION_STORAGE, $hpos ? 'legacy' : 'hpos' );

		self::assertFalse( Backfill::continue_storage_switch( 0.0 ) );
		self::assertSame( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE meta_key = %s", ShadowIndex::META_VERSION ) ) );
		self::assertFalse( Backfill::is_complete(), 'Half a reset passes for a complete index.' );
		self::assertNotFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );

		Backfill::handle_cron();

		self::assertSame( $hpos ? 'hpos' : 'legacy', get_option( Backfill::OPTION_STORAGE ) );
		self::assertTrue( Backfill::is_complete() );
	}

	/**
	 * Turns red if: the storage record is compared wrongly and every admin page
	 * throws the index away.
	 */
	public function test_an_unchanged_storage_mode_keeps_the_index(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		Backfill::follow_storage_switch();
		self::assertTrue( Backfill::is_complete() );
		Backfill::follow_storage_switch();

		wp_cache_flush();
		self::assertSame( ShadowIndex::INDEX_VERSION, (string) get_option( Backfill::OPTION_DONE ) );
		self::assertSame( ShadowIndex::INDEX_VERSION, (string) wc_get_order( $order->get_id() )->get_meta( ShadowIndex::META_VERSION ) );
	}

	/**
	 * The storage can also change while the plugin is off.
	 *
	 * Turns red if: activation only looks at orders edited since deactivation.
	 */
	public function test_activation_notices_a_storage_switch(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		$now = ( new OrderRepository() )->uses_hpos() ? 'hpos' : 'legacy';
		update_option( Backfill::OPTION_STORAGE, 'hpos' === $now ? 'legacy' : 'hpos' );

		Backfill::on_activation();

		self::assertSame( $now, get_option( Backfill::OPTION_STORAGE ) );
		self::assertGreaterThan( 0, Backfill::pending_count() );
	}

	/**
	 * The markers go out by SQL, but a site with a persistent object cache still
	 * serves the order WITH its marker. No wp_cache_flush() here, on purpose.
	 *
	 * Turns red if: the batch trusts cached order meta - the order then counts
	 * as done forever while the table says pending, and the index never ends.
	 */
	public function test_a_reopened_order_is_indexed_despite_a_warm_object_cache(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();
		wc_get_order( $order->get_id() )->get_meta( ShadowIndex::META_VERSION );

		update_option( Backfill::OPTION_STORAGE, ( new OrderRepository() )->uses_hpos() ? 'legacy' : 'hpos' );
		Backfill::follow_storage_switch();
		self::assertSame( 1, Backfill::pending_count() );

		self::assertSame( 1, Backfill::run_batch( 10 ) );
		self::assertSame( 0, Backfill::pending_count() );
	}

	/**
	 * WooCommerce's optional HPOS data caching keeps order meta in the object
	 * cache with no expiry, and read_meta_data( true ) reads from there, not
	 * from the table (WooCommerce 11.1 and 11.4.1, OrdersTableDataStoreMeta).
	 *
	 * Turns red if: the batch decides from cached meta that the marker exists.
	 * It then reports the order as written on every run and the index never ends.
	 */
	public function test_a_reopened_order_is_indexed_with_hpos_data_caching_on(): void {
		if ( ! ( new OrderRepository() )->uses_hpos() ) {
			self::markTestSkipped( 'HPOS data caching needs HPOS.' );
		}

		$caching = static fn(): string => 'yes';
		add_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $caching );

		try {
			self::assertTrue( OrderUtil::custom_orders_table_datastore_cache_enabled() );

			$order = new WC_Order();
			$order->set_billing_phone( '0532 123 45 67' );
			$order->save();
			wc_get_order( $order->get_id() )->get_meta( ShadowIndex::META_VERSION );

			update_option( Backfill::OPTION_STORAGE, 'legacy' );
			Backfill::follow_storage_switch();
			self::assertSame( 1, Backfill::pending_count() );
			self::assertSame(
				ShadowIndex::INDEX_VERSION,
				(string) wc_get_order( $order->get_id() )->get_meta( ShadowIndex::META_VERSION ),
				'The cache no longer serves the removed marker, so this test proves nothing.'
			);

			self::assertSame( 1, Backfill::run_batch( 10 ) );
			self::assertSame( 0, Backfill::pending_count() );
			self::assertSame( array( $order->get_id() ), self::search_ids( '0532 123 45 67' ) );
		} finally {
			remove_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $caching );
		}
	}

	/**
	 * Turns red if: cron goes back to one batch per five minutes - 42 hours for
	 * 100,000 orders (measured 2026-12-24).
	 *
	 * One order past the first batch, because the run stops when its 20 seconds
	 * are up: a busy CI machine did not get through 450 in that time.
	 */
	public function test_one_cron_run_handles_more_than_one_batch(): void {
		$this->insert_orders_by_sql( Backfill::DEFAULT_BATCH_SIZE + 1 );
		self::assertSame( Backfill::DEFAULT_BATCH_SIZE + 1, Backfill::pending_count() );

		Backfill::handle_cron();

		self::assertSame( 0, Backfill::pending_count() );
		self::assertTrue( Backfill::is_complete() );
	}

	/**
	 * Turns red if: a run with time left stops before the index is complete.
	 */
	public function test_a_run_with_time_left_goes_on_until_nothing_is_pending(): void {
		$this->insert_orders_by_sql( 2 * Backfill::DEFAULT_BATCH_SIZE + 50 );

		self::assertSame( 450, Backfill::run_for( 600.0 ) );
		self::assertSame( 0, Backfill::pending_count() );
	}

	/**
	 * Turns red if: the time budget is ignored, or an exhausted budget stops the
	 * index from advancing at all.
	 */
	public function test_an_exhausted_budget_still_runs_exactly_one_batch(): void {
		$this->insert_orders_by_sql( Backfill::DEFAULT_BATCH_SIZE + 50 );

		self::assertSame( Backfill::DEFAULT_BATCH_SIZE, Backfill::run_for( 0.0 ) );
		self::assertSame( 50, Backfill::pending_count() );
	}

	/**
	 * Turns red if: orders that cannot be loaded keep the run spinning until
	 * the budget is spent.
	 */
	public function test_a_batch_that_writes_nothing_ends_the_run(): void {
		$this->insert_orders_by_sql( 3 );

		$broken = static fn(): string => 'MhmTestNoSuchOrderClass';
		add_filter( 'woocommerce_order_class', $broken );
		$started = microtime( true );

		try {
			self::assertSame( 0, Backfill::run_for( 5.0 ) );
		} finally {
			remove_filter( 'woocommerce_order_class', $broken );
		}

		self::assertLessThan( 4.0, microtime( true ) - $started );
		self::assertSame( 3, Backfill::pending_count(), 'Unreadable orders must stay visible as pending.' );
	}

	/**
	 * "Complete" is a record, and records go stale: an importer or a staging
	 * copy adds orders without any WooCommerce hook.
	 *
	 * Turns red if: nothing ever counts again after the index was completed.
	 */
	public function test_the_daily_check_finds_orders_added_outside_crud(): void {
		self::assertTrue( Backfill::is_complete() );
		$this->insert_orders_by_sql( 2 );
		self::assertTrue( Backfill::is_complete(), 'Precondition: the record hides the new orders.' );

		do_action( Backfill::CHECK_HOOK );

		self::assertFalse( Backfill::is_complete() );
		self::assertNotFalse( wp_next_scheduled( Backfill::CRON_HOOK ) );
	}

	/**
	 * Turns red if: the check is only scheduled by activation, which a network
	 * site or a restored database never runs.
	 */
	public function test_an_admin_visit_schedules_the_daily_check(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::assertFalse( wp_next_scheduled( Backfill::CHECK_HOOK ) );

		Backfill::maybe_schedule_in_admin();

		self::assertSame( 'daily', wp_get_schedule( Backfill::CHECK_HOOK ) );

		Backfill::on_deactivation();
		self::assertFalse( wp_next_scheduled( Backfill::CHECK_HOOK ) );
	}

	/**
	 * Derived, not listed: a new option or cron hook that uninstall.php does not
	 * know about fails here.
	 */
	public function test_uninstall_removes_every_option_and_cron_hook(): void {
		global $wpdb;

		foreach ( ( new \ReflectionClass( Backfill::class ) )->getConstants() as $name => $value ) {
			if ( str_starts_with( $name, 'OPTION_' ) ) {
				update_option( $value, 'x' );
			} elseif ( str_ends_with( $name, '_HOOK' ) ) {
				wp_schedule_event( time() + 60, 'daily', $value );
			}
		}

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'mhm-order-finder/mhm-order-finder.php' );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		self::assertSame( array(), $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mhmorderfinder%'" ) );
		self::assertStringNotContainsString( 'mhmorderfinder', (string) wp_json_encode( _get_cron_array() ) );
	}
}

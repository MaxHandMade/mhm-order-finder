<?php
/**
 * Integration tests for pre-existing order shadow backfill and cron scheduling.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use MHM\OrderFinder\Search\Backfill;
use MHM\OrderFinder\Search\CompanyFieldNotice;
use MHM\OrderFinder\Search\ShadowIndex;
use WC_Order;
use WP_UnitTestCase;

final class BackfillTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Backfill::reset_progress();
	}

	public function tear_down(): void {
		wp_clear_scheduled_hook( Backfill::CRON_HOOK );
		Backfill::reset_progress();
		parent::tear_down();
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
}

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

	public function tear_down(): void {
		wp_clear_scheduled_hook( Backfill::CRON_HOOK );
		parent::tear_down();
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
		$order->save_meta_data();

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
			$trashed->save_meta_data();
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
}

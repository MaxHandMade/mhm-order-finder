<?php
/**
 * Regressions for the Phase 1B search-engine audit (2026-12-19).
 *
 * Each test names the finding it guards. Record:
 * docs/denetim/2026-12-19-faz-1b-arama-motoru.md (dev repository).
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use MHMOrderFinder\Search\Backfill;
use MHMOrderFinder\Search\OrderRepository;
use MHMOrderFinder\Search\SearchService;
use MHMOrderFinder\Search\ShadowIndex;
use ReflectionProperty;
use WC_Order;
use WP_UnitTestCase;

/**
 * A WC_Order subclass that is not a shop order - the shape of a subscription.
 */
final class MhmTestNotAShopOrder extends WC_Order {
	public function get_type() {
		return 'shop_subscription';
	}
}

final class SearchAuditRegressionTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Backfill::reset_progress();
	}

	public function tear_down(): void {
		wp_clear_scheduled_hook( Backfill::CRON_HOOK );
		Backfill::reset_progress();
		parent::tear_down();
	}

	private static function found( string $term, int $order_id ): bool {
		foreach ( ( new SearchService() )->search( $term )['rows'] as $row ) {
			if ( $row->order_id() === $order_id ) {
				return true;
			}
		}

		return false;
	}

	private static function strip_shadow( WC_Order $order ): void {
		foreach ( ShadowIndex::all_meta_keys() as $key ) {
			$order->delete_meta_data( $key );
		}

		$suppress = static fn(): bool => false;
		add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $suppress, PHP_INT_MAX );
		$order->save_meta_data();
		remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $suppress, PHP_INT_MAX );
	}

	/**
	 * B02: an abandoned block checkout is not an order. WooCommerce's own list
	 * hides it; no search path may return it.
	 */
	public function test_a_checkout_draft_is_found_by_no_field(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 610 20 30' );
		$order->set_billing_email( 'mhmtest-draft@example.com' );
		$order->set_billing_first_name( 'Mhmtestdraft' );
		$order->set_status( 'checkout-draft' );
		$order->save();

		self::assertSame( 'checkout-draft', wc_get_order( $order->get_id() )->get_status(), 'Fixture: the draft status is not registered here.' );

		self::assertFalse( self::found( '0532 610 20 30', $order->get_id() ), 'phone' );
		self::assertFalse( self::found( 'mhmtest-draft@example.com', $order->get_id() ), 'email' );
		self::assertFalse( self::found( 'Mhmtestdraft', $order->get_id() ), 'name' );
		self::assertFalse( self::found( (string) $order->get_id(), $order->get_id() ), 'order number' );
	}

	/**
	 * B01: a WC_Order subclass that is not a shop order is neither found by
	 * its number nor indexed.
	 */
	public function test_an_order_subclass_that_is_not_a_shop_order_is_not_searched(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 610 20 31' );
		$order->save();

		$swap = static fn( $class, $type, $id ) => (int) $id === $order->get_id() ? MhmTestNotAShopOrder::class : $class;
		add_filter( 'woocommerce_order_class', $swap, 10, 3 );
		wp_cache_flush();

		$loaded = wc_get_order( $order->get_id() );
		self::assertInstanceOf( MhmTestNotAShopOrder::class, $loaded, 'Fixture: the class filter did not apply.' );
		self::assertFalse( ShadowIndex::is_indexable( $loaded ) );
		self::assertSame( array(), ( new OrderRepository() )->find( 'order_number', (string) $order->get_id(), false, 10 ) );

		remove_filter( 'woocommerce_order_class', $swap, 10 );
	}

	/**
	 * B08: a display filter on a getter must not decide what is searchable.
	 */
	public function test_a_display_filter_does_not_change_what_is_indexed(): void {
		$mask = static fn(): string => '***';
		add_filter( 'woocommerce_order_get_billing_phone', $mask );
		add_filter( 'woocommerce_order_get_billing_company', $mask );

		$order = new WC_Order();
		$order->set_billing_phone( '0532 610 20 32' );
		$order->set_billing_company( 'MHMTEST-Gercek Ltd' );
		$order->save();

		remove_filter( 'woocommerce_order_get_billing_phone', $mask );
		remove_filter( 'woocommerce_order_get_billing_company', $mask );

		$fresh = wc_get_order( $order->get_id() );
		self::assertSame( '+905326102032', $fresh->get_meta( ShadowIndex::META_PHONE ) );
		self::assertSame( 'mhmtest-gercek ltd', $fresh->get_meta( ShadowIndex::META_COMPANY ) );
	}

	/**
	 * B06: a shadow row the database did not keep must not be marked done.
	 */
	public function test_an_unverified_shadow_write_leaves_the_order_pending(): void {
		$break = static function ( string $sql ): string {
			if ( 0 === stripos( ltrim( $sql ), 'INSERT' ) && false !== strpos( $sql, ShadowIndex::META_PHONE ) ) {
				return 'SELECT * FROM mhmtest_no_such_table';
			}

			return $sql;
		};

		update_option( Backfill::OPTION_DONE, ShadowIndex::INDEX_VERSION );

		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		$order = new WC_Order();
		$order->set_billing_phone( '0532 610 20 33' );
		$order->set_billing_company( 'MHMTEST-Yarim Yazim' );
		$order->save();
		remove_filter( 'query', $break );
		$wpdb->suppress_errors( $quiet );

		wp_cache_flush();
		$fresh = wc_get_order( $order->get_id() );

		self::assertNotSame( ShadowIndex::INDEX_VERSION, (string) $fresh->get_meta( ShadowIndex::META_VERSION ), 'A partial index was stamped complete.' );
		self::assertFalse( get_option( Backfill::OPTION_DONE ), 'The completion record survived an unverified write.' );
		self::assertGreaterThan( 0, Backfill::pending_count() );

		Backfill::run_batch( 50 );
		wp_cache_flush();
		self::assertSame( '+905326102033', wc_get_order( $order->get_id() )->get_meta( ShadowIndex::META_PHONE ), 'The backfill did not repair it.' );
	}

	/**
	 * B07: an order edited while the plugin was off is indexed again on
	 * activation - including a billing-only edit, which in legacy storage
	 * does not move post_modified_gmt before WooCommerce 11.4 (Fable round,
	 * 2026-12-19).
	 */
	public function test_an_order_edited_while_deactivated_is_reindexed_on_activation(): void {
		global $wpdb;

		$edited = new WC_Order();
		$edited->set_billing_phone( '0532 610 20 34' );
		$edited->save();

		$untouched = new WC_Order();
		$untouched->set_billing_phone( '0532 610 20 36' );
		$untouched->save();

		// Both orders were last written long ago; the plugin went off later.
		// Distinct times, so "created in the same second" cannot pass for "edited".
		foreach ( array( $edited->get_id(), $untouched->get_id() ) as $id ) {
			if ( ( new OrderRepository() )->uses_hpos() ) {
				$wpdb->update( $wpdb->prefix . 'wc_orders', array( 'date_updated_gmt' => '2020-01-01 00:00:00' ), array( 'id' => $id ) );
			} else {
				$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2020-01-01 00:00:00', 'post_modified' => '2020-01-01 00:00:00' ), array( 'ID' => $id ) );
			}
			clean_post_cache( $id );
		}
		wp_cache_flush();

		self::assertTrue( Backfill::is_complete() );
		Backfill::on_deactivation();
		update_option( Backfill::OPTION_DEACTIVATED_AT, '2021-01-01 00:00:00', false );

		remove_action( 'woocommerce_after_order_object_save', array( ShadowIndex::class, 'on_save' ), 10 );
		$order = wc_get_order( $edited->get_id() );
		$order->set_billing_phone( '0532 610 20 99' ); // A meta-only change: no status, no date.
		$order->save();
		add_action( 'woocommerce_after_order_object_save', array( ShadowIndex::class, 'on_save' ), 10, 1 );

		Backfill::on_activation();
		wp_cache_flush();

		self::assertNotSame( ShadowIndex::INDEX_VERSION, (string) wc_get_order( $edited->get_id() )->get_meta( ShadowIndex::META_VERSION ), 'Activation did not reopen the edited order.' );
		if ( ( new OrderRepository() )->uses_hpos() ) {
			self::assertSame( ShadowIndex::INDEX_VERSION, (string) wc_get_order( $untouched->get_id() )->get_meta( ShadowIndex::META_VERSION ), 'HPOS reopened an order nobody edited.' );
		}

		Backfill::run_batch( 50 );
		wp_cache_flush();
		self::assertSame( '+905326102099', wc_get_order( $edited->get_id() )->get_meta( ShadowIndex::META_PHONE ) );
	}

	/**
	 * B09: an order that cannot be loaded does not hold back older ones.
	 */
	public function test_an_order_that_cannot_be_indexed_does_not_block_older_ones(): void {
		$older = new WC_Order();
		$older->set_billing_phone( '0532 610 20 35' );
		$older->save();
		self::strip_shadow( $older );

		$stuck = new WC_Order();
		$stuck->save();
		self::strip_shadow( $stuck );
		Backfill::reset_progress();

		$swap = static fn( $class, $type, $id ) => (int) $id === $stuck->get_id() ? 'MhmTestNoSuchOrderClass' : $class;
		add_filter( 'woocommerce_order_class', $swap, 10, 3 );
		wp_cache_flush();

		Backfill::run_batch( 1 );
		Backfill::run_batch( 1 );

		self::assertGreaterThanOrEqual( 1, Backfill::pending_count(), 'The stuck order was hidden from the pending count.' );
		self::assertFalse( Backfill::is_complete(), 'A failed order was declared done.' );

		remove_filter( 'woocommerce_order_class', $swap, 10 );
		wp_cache_flush();

		self::assertSame(
			ShadowIndex::INDEX_VERSION,
			(string) wc_get_order( $older->get_id() )->get_meta( ShadowIndex::META_VERSION ),
			'The backfill kept retrying the stuck order.'
		);

		// The fault is gone: the next pass starts from the top and retries it.
		while ( Backfill::run_batch( 50 ) > 0 ) {
			// Drain.
		}
		wp_cache_flush();

		self::assertSame(
			ShadowIndex::INDEX_VERSION,
			(string) wc_get_order( $stuck->get_id() )->get_meta( ShadowIndex::META_VERSION ),
			'A once-failed order was never retried.'
		);
	}

	/**
	 * B10: a count that failed is not "nothing pending".
	 */
	public function test_a_failed_count_is_not_completion(): void {
		$break = static fn( string $sql ): string => false !== strpos( $sql, 'SELECT COUNT(*)' ) && false !== strpos( $sql, ShadowIndex::META_VERSION )
			? 'SELECT * FROM mhmtest_no_such_table'
			: $sql;

		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		$complete = Backfill::is_complete();
		remove_filter( 'query', $break );
		$wpdb->suppress_errors( $quiet );

		self::assertFalse( $complete );
		self::assertFalse( get_option( Backfill::OPTION_DONE ) );
	}

	/**
	 * B11: once complete, an admin page does not count the order table.
	 */
	public function test_a_complete_index_costs_an_admin_page_no_query(): void {
		self::assertTrue( Backfill::is_complete() );

		// The first admin visit records the storage and schedules the daily check, once.
		Backfill::follow_storage_switch();
		Backfill::maybe_schedule_in_admin();

		// A new request starts with an empty per-request count.
		( new ReflectionProperty( Backfill::class, 'request_count' ) )->setValue( null, null );

		global $wpdb;
		$before = $wpdb->num_queries;

		Backfill::follow_storage_switch();
		Backfill::maybe_schedule_in_admin();
		ob_start();
		Backfill::render_notice();
		ob_end_clean();

		self::assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * Turns red if: a large store reads "128400" instead of "128,400".
	 */
	public function test_the_indexing_notice_groups_its_count(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( Backfill::OPTION_DONE );
		( new ReflectionProperty( Backfill::class, 'request_count' ) )->setValue( null, 128400 );

		ob_start();
		Backfill::render_notice();
		$notice = (string) ob_get_clean();
		( new ReflectionProperty( Backfill::class, 'request_count' ) )->setValue( null, null );

		self::assertStringContainsString( ' 128,400 pre-existing orders ', $notice );
	}
}

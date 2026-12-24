<?php
/**
 * Whether the suite runs in the storage mode it was asked to run in.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Automattic\WooCommerce\Utilities\OrderUtil;
use WP_UnitTestCase;

/**
 * 🔴 A storage dimension that silently collapses to one mode is worse than no
 * dimension at all: the matrix claims coverage the suite never had.
 *
 * WooCommerce stores orders two ways and they do not behave alike. Phase 0A
 * measured the gap and it is not small: legacy found nothing in six of eight
 * searches while HPOS matched three. Every behavioural claim this plugin makes
 * is therefore a claim about BOTH modes, and the plugin produces that parity
 * rather than inheriting it.
 *
 * Which makes this file the first thing Phase 1B needs. Before it, the suite
 * ran only on legacy - `custom_orders_table` appeared nowhere in tests/, bin/
 * or CI - so the HPOS branch of every query would have shipped unexercised. An
 * independent audit found that on 2026-09-06, and this test is the guard that
 * keeps it from coming back quietly.
 */
final class StorageModeTest extends WP_UnitTestCase {

	/**
	 * The suite must be in the mode the environment asked for.
	 *
	 * Turns red if: the bootstrap stops switching HPOS on, or WooCommerce
	 * refuses the switch and nothing notices. Without this, a two-mode matrix
	 * can run legacy twice and both legs stay green.
	 */
	public function test_the_suite_runs_in_the_storage_mode_it_was_asked_for(): void {
		$requested = getenv( 'MHMORDERFINDER_HPOS' );

		if ( false === $requested || '' === $requested ) {
			self::markTestSkipped( 'No storage mode requested; legacy is the default.' );
		}

		self::assertTrue(
			class_exists( OrderUtil::class ),
			'OrderUtil is missing; the storage mode cannot be determined at all.'
		);

		self::assertSame(
			'1' === $requested,
			OrderUtil::custom_orders_table_usage_is_enabled(),
			sprintf(
				'Asked for %s but WooCommerce reports %s. The matrix is not testing what it claims.',
				'1' === $requested ? 'HPOS' : 'legacy',
				OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'legacy'
			)
		);
	}

	/**
	 * Compatibility sync must be on or off as the environment asked.
	 *
	 * readme.txt promises the plugin works "in compatibility sync mode"; until
	 * 2026-12-24 no test ran in it.
	 *
	 * Turns red if: the bootstrap ignores MHMORDERFINDER_SYNC, so the sync legs
	 * quietly repeat the legs without it.
	 */
	public function test_sync_mode_is_the_one_requested(): void {
		$requested = getenv( 'MHMORDERFINDER_SYNC' );

		if ( false === $requested || '' === $requested ) {
			self::markTestSkipped( 'No sync mode requested; off is the default.' );
		}

		self::assertSame( '1' === $requested, wc_get_container()->get( DataSynchronizer::class )->data_sync_is_enabled() );
	}

	/**
	 * With sync on, one save must reach BOTH tables. As above: the option is a
	 * setting, the row is a fact.
	 *
	 * Turns red if: the option says "yes" and WooCommerce does not copy.
	 */
	public function test_in_sync_mode_an_order_reaches_both_tables(): void {
		if ( '1' !== getenv( 'MHMORDERFINDER_SYNC' ) ) {
			self::markTestSkipped( 'Sync is off; the second table is not expected to follow.' );
		}

		global $wpdb;

		$order = new \WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		self::assertSame(
			'0532 123 45 67',
			$wpdb->get_var( $wpdb->prepare( "SELECT phone FROM {$wpdb->prefix}wc_order_addresses WHERE order_id = %d AND address_type = 'billing'", $order->get_id() ) )
		);
		self::assertSame(
			'0532 123 45 67',
			$wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_billing_phone'", $order->get_id() ) )
		);
	}

	/**
	 * In HPOS mode the orders table must actually exist and receive writes.
	 *
	 * The option can be "yes" while the tables were never created, and then
	 * WooCommerce quietly falls back - the option says HPOS, the data says
	 * posts. Asserting on the option alone would be a claim about a setting;
	 * this is a claim about where a row landed.
	 *
	 * Turns red if: the bootstrap sets the option without creating the tables.
	 */
	public function test_in_hpos_mode_an_order_is_written_to_the_orders_table(): void {
		if ( '1' !== getenv( 'MHMORDERFINDER_HPOS' ) ) {
			self::markTestSkipped( 'Legacy mode; nothing to assert about the orders table.' );
		}

		global $wpdb;

		$order = new \WC_Order();
		$order->set_billing_email( 'storage-mode@example.test' );
		$order->save();

		$table = $wpdb->prefix . 'wc_orders';

		$found = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
				"SELECT COUNT(*) FROM {$table} WHERE id = %d",
				$order->get_id()
			)
		);

		self::assertSame( 1, (int) $found, 'HPOS is reported as enabled but the order is not in wc_orders.' );
	}
}

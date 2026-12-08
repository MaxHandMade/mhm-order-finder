<?php
/**
 * Integration tests for the normalized shadow meta index.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Search;

use MHM\OrderFinder\Search\ShadowIndex;
use WC_Order;
use WP_UnitTestCase;

/**
 * The shadow index exists so the two sides of a comparison meet in the same
 * form. The measured failure it replaces: a customer's "0532 123 45 67" could
 * not be found by "+905321234567", and "Işık" could not be found by "ışık"
 * because the database LIKE does not fold Turkish the way the contract does.
 */
final class ShadowIndexTest extends WP_UnitTestCase {

	public function test_saving_an_order_writes_the_normalized_shadow_values(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_company( 'MHMTEST-İstanbul Işık Ltd' );
		$order->set_billing_first_name( 'AYŞE' );
		$order->set_billing_last_name( 'IŞIK' );
		$order->set_billing_address_1( 'İstiklal Cad. 10' );
		$order->set_billing_city( 'İSTANBUL' );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );

		self::assertInstanceOf( WC_Order::class, $fresh );
		self::assertSame( '+905321234567', $fresh->get_meta( ShadowIndex::META_PHONE ) );
		self::assertSame( 'mhmtest-istanbul ışık ltd', $fresh->get_meta( ShadowIndex::META_COMPANY ) );
		self::assertSame( 'ayşe ışık', $fresh->get_meta( ShadowIndex::META_NAME ) );
		self::assertSame( 'istiklal cad. 10 istanbul', $fresh->get_meta( ShadowIndex::META_ADDRESS ) );
	}

	/**
	 * Turns red if: the hook only fires on creation. An edited billing phone
	 * would then be searchable by its OLD value forever.
	 */
	public function test_updating_an_order_rewrites_the_shadow_values(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 111 22 33' );
		$order->save();

		$order->set_billing_phone( '0533 444 55 66' );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );

		self::assertInstanceOf( WC_Order::class, $fresh );
		self::assertSame( '+905334445566', $fresh->get_meta( ShadowIndex::META_PHONE ) );
	}

	/**
	 * Emptying a field must empty its shadow, or a deleted phone number stays
	 * findable.
	 */
	public function test_clearing_a_field_clears_its_shadow(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 111 22 33' );
		$order->save();

		$order->set_billing_phone( '' );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );

		self::assertInstanceOf( WC_Order::class, $fresh );
		self::assertSame( '', (string) $fresh->get_meta( ShadowIndex::META_PHONE ) );
		self::assertTrue( $fresh->meta_exists( ShadowIndex::META_PHONE ) );
	}

	/**
	 * The write happens inside a save hook, so it must not trigger another
	 * full save. If it does, every order write recurses.
	 *
	 * Turns red if: write() calls $order->save() instead of save_meta_data().
	 */
	public function test_writing_the_shadow_does_not_recurse(): void {
		$saves    = 0;
		$callback = static function () use ( &$saves ): void {
			++$saves;
		};

		add_action( 'woocommerce_after_order_object_save', $callback, 99 );

		try {
			$order = new WC_Order();
			$order->set_billing_phone( '0532 123 45 67' );
			$order->save();
		} finally {
			remove_action( 'woocommerce_after_order_object_save', $callback, 99 );
		}

		self::assertSame( 1, $saves, 'The shadow write re-entered the save cycle.' );
	}

	/**
	 * Tracking numbers come out of a SERIALIZED container, one meta row each.
	 *
	 * This is what reinstated tracking in the contract: Phase 0A ruled exact
	 * search structurally impossible because the number lives inside a
	 * serialized array. Opening the container at write time makes the search
	 * side a plain meta lookup.
	 */
	public function test_tracking_numbers_are_extracted_and_stored_as_separate_meta_rows(): void {
		$order = new WC_Order();
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider' => 'dhl',
					'tracking_number'   => 'JD01 4600 0107 1234 5678',
				),
				array(
					'tracking_provider' => 'ups',
					'tracking_number'   => '1Z999AA10123456784',
				),
			)
		);
		$order->save();

		$fresh = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $fresh );

		self::assertEqualsCanonicalizing(
			array( 'JD014600010712345678', '1Z999AA10123456784' ),
			ShadowIndex::extract_tracking_numbers( $fresh )
		);

		$stored = array_map(
			static fn( $meta ): string => (string) $meta->value,
			$fresh->get_meta( ShadowIndex::META_TRACKING, false )
		);

		self::assertEqualsCanonicalizing(
			array( 'JD014600010712345678', '1Z999AA10123456784' ),
			$stored
		);

		// Removing a parcel in AST must remove its stale shadow row.
		$fresh->update_meta_data(
			'_wc_shipment_tracking_items',
			array(
				array(
					'tracking_provider' => 'ups',
					'tracking_number'   => '1Z999AA10123456784',
				),
			)
		);
		$fresh->save();

		$updated = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $updated );

		$updated_rows = array_values(
			array_map(
				static fn( $meta ): string => (string) $meta->value,
				$updated->get_meta( ShadowIndex::META_TRACKING, false )
			)
		);

		self::assertSame( array( '1Z999AA10123456784' ), $updated_rows );
	}

	/**
	 * An unexpected third-party schema must not stop the store from saving
	 * orders. AST can change its data shape without warning; that day the
	 * extractor goes quiet, it does not throw.
	 *
	 * Turns red if: the extractor assumes the shape instead of checking it.
	 */
	public function test_an_unexpected_tracking_schema_yields_nothing_and_does_not_throw(): void {
		foreach ( array( 'a string', 42, array( 'no_tracking_number_key' => 'x' ), array( null ) ) as $garbage ) {
			$order = new WC_Order();
			$order->update_meta_data( '_wc_shipment_tracking_items', $garbage );
			$order->save();

			$fresh = wc_get_order( $order->get_id() );
			self::assertInstanceOf( WC_Order::class, $fresh );

			self::assertSame(
				array(),
				ShadowIndex::extract_tracking_numbers( $fresh )
			);
		}
	}

	/**
	 * The customer's own data is untouched: the shadow is an ADDITION.
	 */
	public function test_the_stored_customer_value_is_never_modified(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_company( 'MHMTEST-İstanbul Işık Ltd' );
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Işık' );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $fresh );

		self::assertSame( '0532 123 45 67', $fresh->get_billing_phone() );
		self::assertSame( 'MHMTEST-İstanbul Işık Ltd', $fresh->get_billing_company() );
		self::assertSame( 'Ayşe', $fresh->get_billing_first_name() );
		self::assertSame( 'Işık', $fresh->get_billing_last_name() );
	}

	/**
	 * WooCommerce also passes refunds to woocommerce_after_order_object_save.
	 * Non-order objects must be ignored safely.
	 */
	public function test_on_save_ignores_non_order_objects(): void {
		ShadowIndex::on_save( new \stdClass() );
		ShadowIndex::on_save( null );

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Uninstalling removes ONLY this plugin's shadow meta keys and leaves the
	 * WooCommerce order and customer fields completely intact.
	 */
	public function test_uninstall_removes_shadow_meta_and_preserves_customer_data(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_company( 'MHMTEST-Işık Ltd' );
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Işık' );
		$order->set_billing_address_1( 'İstiklal Cad.' );
		$order->set_billing_city( 'İstanbul' );
		$order->update_meta_data(
			'_wc_shipment_tracking_items',
			array( array( 'tracking_number' => 'JD014600010712345678' ) )
		);
		$order->save();

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'mhm-order-finder/mhm-order-finder.php' );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		// Flush object cache so wc_get_order reads fresh DB state.
		wp_cache_flush();
		$after = wc_get_order( $order->get_id() );

		self::assertInstanceOf( WC_Order::class, $after );
		self::assertSame( '0532 123 45 67', $after->get_billing_phone() );
		self::assertSame( 'MHMTEST-Işık Ltd', $after->get_billing_company() );

		foreach ( ShadowIndex::all_meta_keys() as $key ) {
			self::assertFalse(
				$after->meta_exists( $key ),
				"Uninstall left shadow meta behind: {$key}"
			);
		}
	}
}

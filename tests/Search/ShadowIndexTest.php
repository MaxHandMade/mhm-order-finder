<?php
/**
 * Integration tests for the normalized shadow meta index.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests\Search;

use Automattic\WooCommerce\Utilities\OrderUtil;
use MHMOrderFinder\Search\Backfill;
use MHMOrderFinder\Search\MatchedOrder;
use MHMOrderFinder\Search\SearchService;
use MHMOrderFinder\Search\ShadowIndex;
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
		self::assertSame( 'mhmtest-istanbul isik ltd', $fresh->get_meta( ShadowIndex::META_COMPANY ) );
		self::assertSame( 'ayse isik', $fresh->get_meta( ShadowIndex::META_NAME ) );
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
	 * Writing shadow meta on an OLD, unmodified order (as Backfill does) must
	 * NOT trigger a full $order->save() or overwrite date_modified in HPOS.
	 *
	 * Turns red if: save_meta_silently() stops suppressing
	 * woocommerce_orders_table_datastore_should_save_after_meta_change.
	 */
	public function test_writing_shadow_on_an_old_order_does_not_trigger_full_save_or_change_date_modified(): void {
		$old_date = '2025-01-15 10:00:00';
		$order    = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_company( 'MHMTEST-Old-Order' );
		$order->set_date_created( $old_date );
		$order->save();

		// Force date_modified in the past (and strip shadow meta) so the order
		// mirrors a pre-existing historical order picked up by Backfill.
		global $wpdb;
		$order_id = $order->get_id();

		foreach ( ShadowIndex::all_meta_keys() as $key ) {
			$order->delete_meta_data( $key );
		}

		$suppress = static fn(): bool => false;
		add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $suppress, PHP_INT_MAX );

		try {
			$order->save_meta_data();
		} finally {
			remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', $suppress, PHP_INT_MAX );
		}

		if ( class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test fixture backdating date_updated_gmt.
			$wpdb->update(
				$wpdb->prefix . 'wc_orders',
				array( 'date_updated_gmt' => $old_date ),
				array( 'id' => $order_id ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test fixture backdating post_modified_gmt.
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => $old_date,
					'post_modified_gmt' => $old_date,
				),
				array( 'ID' => $order_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}

		wp_cache_flush();
		$fresh = wc_get_order( $order_id );
		self::assertInstanceOf( WC_Order::class, $fresh );

		$before_modified = $fresh->get_date_modified();
		self::assertNotNull( $before_modified );
		$expected_modified_ts = $before_modified->getTimestamp();

		$save_hook_calls   = 0;
		$update_hook_calls = 0;
		$count_save        = static function () use ( &$save_hook_calls ): void {
			++$save_hook_calls;
		};
		$count_update      = static function () use ( &$update_hook_calls ): void {
			++$update_hook_calls;
		};

		add_action( 'woocommerce_after_order_object_save', $count_save, 99 );
		add_action( 'woocommerce_update_order', $count_update, 99 );

		try {
			ShadowIndex::write( $fresh );
		} finally {
			remove_action( 'woocommerce_after_order_object_save', $count_save, 99 );
			remove_action( 'woocommerce_update_order', $count_update, 99 );
		}

		self::assertSame( 0, $save_hook_calls, 'ShadowIndex::write() triggered a full order save on an old order.' );
		self::assertSame( 0, $update_hook_calls, 'ShadowIndex::write() triggered woocommerce_update_order on an old order.' );

		wp_cache_flush();
		$after = wc_get_order( $order_id );
		self::assertInstanceOf( WC_Order::class, $after );
		self::assertSame( '+905321234567', $after->get_meta( ShadowIndex::META_PHONE ) );
		self::assertSame( ShadowIndex::INDEX_VERSION, (string) $after->get_meta( ShadowIndex::META_VERSION ) );

		$after_modified = $after->get_date_modified();
		self::assertNotNull( $after_modified );
		self::assertSame(
			$expected_modified_ts,
			$after_modified->getTimestamp(),
			'ShadowIndex::write() modified date_modified on a pre-existing order.'
		);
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
	/**
	 * A customer's erasure request, answered with WooCommerce's own eraser. The
	 * plugin registers no eraser of its own, so its copies must go with the save.
	 *
	 * BOTH tables are read: with compatibility sync on, WooCommerce copies the
	 * order to the other table before the shadow is rewritten.
	 *
	 * Turns red if: a normalized copy of the phone, name, company or address
	 * outlives the erasure, in search or in either table.
	 */
	public function test_erasing_an_order_clears_its_shadow(): void {
		global $wpdb;

		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->set_billing_company( 'Papatya Tekstil' );
		$order->set_billing_first_name( 'Ayşe' );
		$order->set_billing_last_name( 'Karadeniz' );
		$order->set_billing_address_1( 'Lavanta Sokak 5' );
		$order->set_billing_city( 'Bursa' );
		$order->save();

		$id = $order->get_id();
		self::assertSame( array( $id ), self::found( '0532 123 45 67' ) );

		\WC_Privacy_Erasers::remove_order_personal_data( wc_get_order( $id ) );

		foreach ( array( '0532 123 45 67', 'Papatya', 'Karadeniz', 'Lavanta' ) as $term ) {
			self::assertSame( array(), self::found( $term ), "Still found after erasure: {$term}" );
		}

		foreach ( array( "{$wpdb->prefix}wc_orders_meta" => 'order_id', $wpdb->postmeta => 'post_id' ) as $table => $column ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column from the list above.
			$values = implode( ' | ', $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$table} WHERE {$column} = %d", $id ) ) );

			foreach ( array( '5321234567', 'papatya', 'karadeniz', 'lavanta' ) as $trace ) {
				self::assertStringNotContainsStringIgnoringCase( $trace, $values, "Left in {$table} after erasure." );
			}
		}
	}

	/**
	 * Turns red if: with compatibility sync on, the second table keeps the
	 * shadow of the save before. WooCommerce's own table check
	 * (wp wc hpos verify_data) would report the order as different, too.
	 */
	public function test_with_sync_on_both_tables_carry_the_same_shadow(): void {
		global $wpdb;

		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'yes' );

		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->update_meta_data( '_wc_shipment_tracking_items', array( array( 'tracking_number' => 'AAA111' ), array( 'tracking_number' => 'BBB222' ) ) );
		$order->save();
		$order->set_billing_phone( '0533 999 88 77' );
		$order->save();

		$hpos   = self::shadow_rows( "{$wpdb->prefix}wc_orders_meta", 'order_id', $order->get_id() );
		$legacy = self::shadow_rows( $wpdb->postmeta, 'post_id', $order->get_id() );

		self::assertContains( ShadowIndex::META_PHONE . '=+905339998877', $legacy );
		self::assertSame( $legacy, $hpos );
	}

	/**
	 * The backfill also reaches orders WooCommerce has not copied yet.
	 *
	 * Turns red if: shadow rows are written for an order the second table does
	 * not have. WooCommerce adds its own copy later and every row is doubled.
	 */
	public function test_with_sync_on_an_order_not_copied_yet_gets_no_rows_there(): void {
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			self::markTestSkipped( 'The plugin copies the shadow itself only while legacy storage is authoritative.' );
		}

		global $wpdb;

		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();
		$order->delete_meta_data( ShadowIndex::META_VERSION );
		$order->save_meta_data();

		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'yes' );
		self::assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE id = %d", $order->get_id() ) ) );
		self::assertSame( 1, Backfill::run_batch( 10 ) );

		self::assertSame( array(), self::shadow_rows( "{$wpdb->prefix}wc_orders_meta", 'order_id', $order->get_id() ) );
	}

	/** @return list<string> */
	private static function shadow_rows( string $table, string $column, int $order_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column named by the tests above.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT( meta_key, '=', meta_value ) FROM {$table} WHERE {$column} = %d AND meta_key LIKE %s", $order_id, $wpdb->esc_like( '_mhmorderfinder_' ) . '%' ) );
		sort( $rows );

		return $rows;
	}

	/** @return list<int> */
	private static function found( string $term ): array {
		return array_map( static fn( MatchedOrder $row ): int => $row->order_id(), ( new SearchService() )->search( $term )['rows'] );
	}

	/**
	 * Two writers that index the same order at once each insert their own row.
	 *
	 * Turns red if: the extra row is left there. The read-back then rejects the
	 * order on every run, and the indexing notice never goes away.
	 */
	public function test_a_doubled_shadow_row_heals(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		global $wpdb;
		$hpos = OrderUtil::custom_orders_table_usage_is_enabled();
		list( $table, $column ) = $hpos ? array( $wpdb->prefix . 'wc_orders_meta', 'order_id' ) : array( $wpdb->postmeta, 'post_id' );

		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} ({$column}, meta_key, meta_value) SELECT {$column}, meta_key, meta_value FROM {$table} WHERE {$column} = %d AND meta_key = %s", $order->get_id(), ShadowIndex::META_PHONE ) );
		$wpdb->delete( $table, array( $column => $order->get_id(), 'meta_key' => ShadowIndex::META_VERSION ) );
		wp_cache_flush();
		Backfill::reset_progress();
		self::assertSame( 1, Backfill::pending_count() );

		self::assertSame( 1, Backfill::run_batch( 10 ) );
		self::assertSame( 0, Backfill::pending_count() );
		self::assertCount( 1, wc_get_order( $order->get_id() )->get_meta( ShadowIndex::META_PHONE, false ) );
	}

	/**
	 * The search copy is written inside the order's own save, also at checkout.
	 *
	 * Turns red if: an error while writing it reaches the save, stops the
	 * indexing run, or leaves the old copy marked as current.
	 */
	public function test_an_error_in_the_index_never_stops_an_order(): void {
		$order = new WC_Order();
		$order->set_billing_phone( '0532 123 45 67' );
		$order->save();

		$break = static function (): string {
			throw new \RuntimeException( 'broken by the test' );
		};
		add_filter( 'woocommerce_countries_base_country', $break );

		try {
			$order->set_billing_phone( '0533 999 88 77' );
			$id = $order->save();
			self::assertSame( 0, Backfill::run_batch( 10 ) );
		} finally {
			remove_filter( 'woocommerce_countries_base_country', $break );
		}

		self::assertSame( $order->get_id(), $id );
		self::assertSame( 1, Backfill::pending_count() );
		self::assertSame( 1, Backfill::run_batch( 10 ) );
		self::assertSame( array( $id ), self::found( '0533 999 88 77' ) );
	}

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

	/**
	 * SHOW TABLES LIKE in uninstall.php must escape underscores via esc_like()
	 * so a colliding table like "wptestsAwc_orders_meta" (which sorts before
	 * "wptests_wc_orders_meta") cannot prevent HPOS shadow meta cleanup.
	 *
	 * Turns red if: $wpdb->esc_like() is removed from uninstall.php.
	 */
	public function test_uninstall_escapes_like_wildcards_when_checking_hpos_table(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'mhm-order-finder/mhm-order-finder.php' );
		}

		// Ensure mhmorderfinder_uninstall() is loaded before swapping $wpdb.
		require_once dirname( __DIR__, 2 ) . '/uninstall.php';

		$original_wpdb = $GLOBALS['wpdb'];
		$stub          = new class( $original_wpdb ) {
			public string $prefix = 'wptests_';
			public string $postmeta;
			public string $usermeta;
			public string $options;

			/**
			 * Recorded HPOS delete calls: list of [table, meta_key].
			 *
			 * @var list<array{0: string, 1: string}>
			 */
			public array $deleted_hpos_keys = array();

			/** @var \wpdb */
			private $real;

			public function __construct( $real ) {
				$this->real     = $real;
				$this->postmeta = $real->postmeta;
				$this->usermeta = $real->usermeta;
				$this->options  = $real->options;
			}

			/**
			 * Forward unrelated $wpdb property reads (e.g. $posts, $sitemeta).
			 *
			 * @param string $name Property name.
			 * @return mixed
			 */
			public function __get( string $name ) {
				return $this->real->$name;
			}

			public function esc_like( string $text ): string {
				return $this->real->esc_like( $text );
			}

			public function prepare( string $query, ...$args ): string {
				return (string) $this->real->prepare( $query, ...$args );
			}

			public function get_var( ?string $query = null ) {
				if ( is_string( $query ) && preg_match( "/SHOW TABLES LIKE '([^']+)'/i", $query, $m ) ) {
					$pattern = stripslashes( $m[1] );
					// Convert SQL LIKE pattern (respecting \_ escapes) to regex.
					$regex   = '/^';
					$len     = strlen( $pattern );
					for ( $i = 0; $i < $len; $i++ ) {
						$ch = $pattern[ $i ];
						if ( '\\' === $ch && $i + 1 < $len ) {
							$regex .= preg_quote( $pattern[ $i + 1 ], '/' );
							++$i;
						} elseif ( '_' === $ch ) {
							$regex .= '.';
						} elseif ( '%' === $ch ) {
							$regex .= '.*';
						} else {
							$regex .= preg_quote( $ch, '/' );
						}
					}
					$regex .= '$/';

					// 'wptestsAwc_orders_meta' sorts BEFORE 'wptests_wc_orders_meta'
					// because ASCII 'A' (65) < '_' (95).
					$tables = array( 'wptestsAwc_orders_meta', 'wptests_wc_orders_meta' );
					foreach ( $tables as $table ) {
						if ( 1 === preg_match( $regex, $table ) ) {
							return $table;
						}
					}

					return null;
				}

				return $this->real->get_var( $query );
			}

			public function get_col( ?string $query = null, int $x = 0 ) {
				return array();
			}

			public function query( string $query ) {
				return 0;
			}

			public function delete( string $table, array $where, $where_format = null ) {
				if ( 'wptests_wc_orders_meta' === $table && isset( $where['meta_key'] ) ) {
					$this->deleted_hpos_keys[] = array( $table, (string) $where['meta_key'] );
				}

				return 1;
			}

			/**
			 * Forward unrelated $wpdb calls (e.g. suppress_errors, get_row) used
			 * by wp_clear_scheduled_hook() and delete_metadata().
			 *
			 * @param string            $name      Method name.
			 * @param array<int, mixed> $arguments Method arguments.
			 * @return mixed
			 */
			public function __call( string $name, array $arguments ) {
				return $this->real->$name( ...$arguments );
			}
		};

		$GLOBALS['wpdb'] = $stub;

		try {
			mhmorderfinder_uninstall();
		} finally {
			$GLOBALS['wpdb'] = $original_wpdb;
		}

		$deleted_keys = array_map( static fn( array $entry ): string => $entry[1], $stub->deleted_hpos_keys );

		self::assertEqualsCanonicalizing(
			ShadowIndex::all_meta_keys(),
			$deleted_keys,
			'Uninstall skipped HPOS shadow cleanup when a colliding table name matched unescaped underscores.'
		);
	}
}

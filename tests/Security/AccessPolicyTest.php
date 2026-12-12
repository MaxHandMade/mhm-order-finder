<?php
/**
 * Integration tests for AccessPolicy (role separation and object-level caps).
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests\Security;

use MHM\OrderFinder\Security\AccessPolicy;
use MHM\OrderFinder\Security\MaskingPolicy;
use WC_Order;
use WP_UnitTestCase;

final class AccessPolicyTest extends WP_UnitTestCase {

	private const NO_ORDERS_ROLE = 'mhm_test_no_orders';

	public function set_up(): void {
		parent::set_up();

		if ( null === get_role( self::NO_ORDERS_ROLE ) ) {
			add_role( self::NO_ORDERS_ROLE, 'No Orders Test Role', array( 'read' => true ) );
		}
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		remove_role( self::NO_ORDERS_ROLE );
		parent::tear_down();
	}

	public function test_unauthenticated_user_cannot_search_or_view_any_order(): void {
		$order = new WC_Order();
		$order->save();

		wp_set_current_user( 0 );
		$policy = new AccessPolicy();

		self::assertFalse( $policy->can_search() );
		self::assertFalse( $policy->can_view_order( $order->get_id() ) );
		self::assertFalse( $policy->can_view_order( 0 ) );
		self::assertFalse( $policy->can_view_order( -5 ) );
	}

	/**
	 * Positive + negative control: administrator and shop_manager are allowed,
	 * while a synthetic read-only role without order capabilities is denied.
	 */
	public function test_role_matrix_separates_order_managers_from_no_orders_role(): void {
		$order = new WC_Order();
		$order->save();

		$admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$manager    = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$no_orders  = self::factory()->user->create( array( 'role' => self::NO_ORDERS_ROLE ) );
		$policy     = new AccessPolicy();

		wp_set_current_user( $admin );
		self::assertTrue( $policy->can_search() );
		self::assertTrue( $policy->can_view_order( $order->get_id() ) );

		wp_set_current_user( $manager );
		self::assertTrue( $policy->can_search() );
		self::assertTrue( $policy->can_view_order( $order->get_id() ) );

		wp_set_current_user( $no_orders );
		self::assertFalse( $policy->can_search(), 'A read-only role without order capabilities must not search.' );
		self::assertFalse( $policy->can_view_order( $order->get_id() ), 'A read-only role must not view orders.' );
	}

	/**
	 * Object-level capability enforcement: a shop_manager holding generic
	 * edit_shop_orders must still be denied on a specific order when
	 * read_shop_order is blocked for that object ID.
	 *
	 * Turns red if: AccessPolicy::can_view_order() checks generic
	 * edit_shop_orders instead of object-level read_shop_order.
	 */
	public function test_object_level_read_shop_order_denial_overrides_generic_capability(): void {
		$allowed_order = new WC_Order();
		$allowed_order->save();

		$blocked_order = new WC_Order();
		$blocked_order->save();
		$blocked_id = $blocked_order->get_id();

		$manager = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		wp_set_current_user( $manager );

		$deny_single_order = static function ( array $caps, string $cap, int $user_id, array $args ) use ( $blocked_id ): array {
			unset( $user_id );

			if ( in_array( $cap, array( 'read_shop_order', 'read_post' ), true ) && isset( $args[0] ) && (int) $args[0] === $blocked_id ) {
				return array( 'do_not_allow' );
			}

			return $caps;
		};

		add_filter( 'map_meta_cap', $deny_single_order, 99, 4 );

		try {
			$policy = new AccessPolicy();
			self::assertTrue( $policy->can_search() );
			self::assertTrue( $policy->can_view_order( $allowed_order->get_id() ) );
			self::assertFalse(
				$policy->can_view_order( $blocked_id ),
				'AccessPolicy ignored object-level read_shop_order denial.'
			);
		} finally {
			remove_filter( 'map_meta_cap', $deny_single_order, 99 );
		}
	}

	/**
	 * The 7-field visibility contract plus fail-closed DENY for deferred or
	 * unknown fields.
	 */
	public function test_field_visibility_matches_decision_07_and_fails_closed(): void {
		$policy = new AccessPolicy();

		self::assertSame( MaskingPolicy::VISIBILITY_ALLOW, $policy->list_visibility( 'order_number' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_MASK, $policy->list_visibility( 'tracking' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_MASK, $policy->list_visibility( 'phone' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_MASK, $policy->list_visibility( 'email' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_ALLOW, $policy->list_visibility( 'name' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_ALLOW, $policy->list_visibility( 'company' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_MATCH_ONLY, $policy->list_visibility( 'address' ) );

		// Deferred and unknown fields fail closed to DENY on both surfaces.
		self::assertSame( MaskingPolicy::VISIBILITY_DENY, $policy->list_visibility( 'tax' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_DENY, $policy->detail_visibility( 'tax' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_DENY, $policy->list_visibility( 'unknown_meta_key' ) );
		self::assertSame( MaskingPolicy::VISIBILITY_DENY, $policy->detail_visibility( 'unknown_meta_key' ) );

		foreach ( array( 'order_number', 'tracking', 'phone', 'email', 'name', 'company', 'address' ) as $field ) {
			self::assertSame( MaskingPolicy::VISIBILITY_ALLOW, $policy->detail_visibility( $field ) );
		}
	}
}

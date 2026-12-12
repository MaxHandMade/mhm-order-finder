<?php
/**
 * Capability and field-level visibility policy for order search and detail views.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Security;

use MHM\OrderFinder\Search\FieldRegistry;

/**
 * Single source of truth for authorization and field visibility.
 *
 * Contract rule (docs/faz-0a/08-capability-visibility-matrix.md &
 * docs/faz-1/07-visibility-and-masking-contract.md):
 *   - Never looser than WooCommerce's own order capabilities.
 *   - Every order access checks the OBJECT-LEVEL `read_shop_order` capability,
 *     never relying solely on the generic `edit_shop_orders` capability.
 *   - Unknown or deferred fields (such as `tax`) fail closed to DENY.
 */
final class AccessPolicy {

	/**
	 * Built-in Lite 1.0 list visibility contract for the 7 allowlisted fields.
	 *
	 * @var array<string, string>
	 */
	private const LITE_LIST_VISIBILITY = array(
		'order_number' => MaskingPolicy::VISIBILITY_ALLOW,
		'tracking'     => MaskingPolicy::VISIBILITY_MASK,
		'phone'        => MaskingPolicy::VISIBILITY_MASK,
		'email'        => MaskingPolicy::VISIBILITY_MASK,
		'name'         => MaskingPolicy::VISIBILITY_ALLOW,
		'company'      => MaskingPolicy::VISIBILITY_ALLOW,
		'address'      => MaskingPolicy::VISIBILITY_MATCH_ONLY,
	);

	/**
	 * Built-in Lite 1.0 detail visibility contract for the 7 allowlisted fields.
	 *
	 * @var array<string, string>
	 */
	private const LITE_DETAIL_VISIBILITY = array(
		'order_number' => MaskingPolicy::VISIBILITY_ALLOW,
		'tracking'     => MaskingPolicy::VISIBILITY_ALLOW,
		'phone'        => MaskingPolicy::VISIBILITY_ALLOW,
		'email'        => MaskingPolicy::VISIBILITY_ALLOW,
		'name'         => MaskingPolicy::VISIBILITY_ALLOW,
		'company'      => MaskingPolicy::VISIBILITY_ALLOW,
		'address'      => MaskingPolicy::VISIBILITY_ALLOW,
	);

	/**
	 * Whether the current user may enter the search endpoint at all.
	 *
	 * Runs before any order query executes so unauthenticated or unprivileged
	 * callers never touch the database.
	 */
	public function can_search(): bool {
		return is_user_logged_in() && current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Whether the current user may view a specific WooCommerce order.
	 *
	 * Checks the object-level `read_shop_order` capability for $order_id so a
	 * role restricted from specific orders via map_meta_cap cannot bypass
	 * WooCommerce's own order permissions.
	 */
	public function can_view_order( int $order_id ): bool {
		if ( $order_id <= 0 || ! is_user_logged_in() ) {
			return false;
		}

		return current_user_can( 'read_shop_order', $order_id );
	}

	/**
	 * Visibility decision for a field on the list surface.
	 *
	 * Fails closed to DENY for unknown or deferred fields.
	 */
	public function list_visibility( string $field_name, ?FieldRegistry $registry = null ): string {
		if ( null !== $registry ) {
			$field = $registry->field( $field_name );

			if ( null !== $field ) {
				return $field->list_visibility();
			}

			return MaskingPolicy::VISIBILITY_DENY;
		}

		return self::LITE_LIST_VISIBILITY[ $field_name ] ?? MaskingPolicy::VISIBILITY_DENY;
	}

	/**
	 * Visibility decision for a field on the detail surface.
	 *
	 * Fails closed to DENY for unknown or deferred fields.
	 */
	public function detail_visibility( string $field_name, ?FieldRegistry $registry = null ): string {
		if ( null !== $registry ) {
			$field = $registry->field( $field_name );

			if ( null !== $field ) {
				return $field->detail_visibility();
			}

			return MaskingPolicy::VISIBILITY_DENY;
		}

		return self::LITE_DETAIL_VISIBILITY[ $field_name ] ?? MaskingPolicy::VISIBILITY_DENY;
	}
}

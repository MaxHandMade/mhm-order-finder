<?php
/**
 * Carrier names from Advanced Shipment Tracking.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Integration;

/**
 * AST stores a carrier on the order by its slug ("yurtici-kargo") and keeps the
 * name staff know in its own table.
 *
 * Read through AST's public accessor, never by querying that table. Every step
 * is guarded: tracking data stays on orders after AST is removed, and a shape
 * change on their side must cost the name, not the order drawer.
 */
final class AstProviders {

	/**
	 * The carrier's name, or the slug itself when AST cannot name it.
	 *
	 * Verified against AST 4.0.2 and 4.1.1.
	 */
	public static function label( string $slug ): string {
		if ( '' === $slug || ! function_exists( 'wc_advanced_shipment_tracking' ) ) {
			return $slug;
		}

		$ast     = wc_advanced_shipment_tracking();
		$actions = is_object( $ast ) && isset( $ast->actions ) ? $ast->actions : null;

		if ( ! is_object( $actions ) || ! is_callable( array( $actions, 'get_providers' ) ) ) {
			return $slug;
		}

		// AST keeps the list on its object, so a second call costs no query.
		$providers = $actions->get_providers();
		$name      = is_array( $providers ) && isset( $providers[ $slug ] ) && is_array( $providers[ $slug ] )
			? ( $providers[ $slug ]['provider_name'] ?? '' )
			: '';
		$name      = is_scalar( $name ) ? trim( (string) $name ) : '';

		return '' !== $name ? $name : $slug;
	}
}

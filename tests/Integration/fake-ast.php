<?php
/**
 * Stand-in for Advanced Shipment Tracking's public accessor function.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

if ( ! function_exists( 'wc_advanced_shipment_tracking' ) ) {
	/** @return mixed */
	function wc_advanced_shipment_tracking() {
		return $GLOBALS['mhmof_fake_ast'] ?? null;
	}
}

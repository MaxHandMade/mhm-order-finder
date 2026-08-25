<?php
/**
 * Uninstall handler.
 *
 * The PRD is explicit: removing the plugin must never delete order or
 * customer data. WooCommerce owns that data; this plugin only reads it.
 * Anything removed here must be the plugin's OWN settings and nothing else.
 *
 * Nothing is stored yet, so nothing is removed yet. The file exists so the
 * contract is stated from the scaffold onward rather than being invented
 * later, when a fast "just clean everything up" answer looks tempting.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

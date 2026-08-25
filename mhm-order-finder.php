<?php
/**
 * Plugin Name:       MHM Order Finder for WooCommerce
 * Plugin URI:        https://github.com/MaxHandMade/mhm-order-finder
 * Description:       Find a WooCommerce order without its order number - by billing phone, e-mail or company name.
 * Version:           0.0.1
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * WC requires at least: 9.0
 * Author:            MaxHandMade
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mhm-order-finder
 * Domain Path:       /languages
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

/*
 * ===========================================================================
 * SCAFFOLD ONLY - NOT PRODUCTION CODE.
 * ===========================================================================
 * This file exists so the quality gates (phpcs, phpstan, phpunit) have
 * something real to run against from day one. Per the house law, test
 * infrastructure is built in the SAME step as the environment, never
 * "when there is time": a gate that arrives after the code arrives late.
 *
 * The PRD forbids locking in production architecture before the Phase 0A
 * exit report is approved, so there are deliberately NO service classes,
 * NO REST routes and NO search logic here yet. Those land in Phase 1.
 *
 * The three version bounds in the header above are PROVISIONAL. The real
 * support matrix is a required output of Phase 0A Task 3 and must be made
 * identical across this header, composer.json, the CI matrix and readme.txt
 * before Phase 1 production coding begins (PRD section 5).
 * ===========================================================================
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MHM_ORDER_FINDER_VERSION', '0.0.1' );
define( 'MHM_ORDER_FINDER_PLUGIN_FILE', __FILE__ );
define( 'MHM_ORDER_FINDER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 *
 * The PRD makes HPOS/legacy behavioural parity a release requirement, so the
 * declaration is wired from the scaffold onward rather than retrofitted.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			MHM_ORDER_FINDER_PLUGIN_FILE,
			true
		);
	}
);

/**
 * Report whether the WooCommerce dependency is satisfied.
 *
 * Kept as a pure function with no side effects so it is directly testable:
 * an admin handler that only ever calls exit() cannot be asserted against.
 *
 * @return bool True when WooCommerce is loaded.
 */
function mhm_order_finder_has_woocommerce(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Boot the plugin once all plugins are loaded.
 *
 * Without WooCommerce the plugin must not fatal - it shows a translatable
 * admin notice and stays inert. The PRD lists this as an acceptance criterion.
 */
function mhm_order_finder_bootstrap(): void {
	if ( ! mhm_order_finder_has_woocommerce() ) {
		add_action( 'admin_notices', 'mhm_order_finder_render_missing_woocommerce_notice' );

		return;
	}

	/*
	 * Phase 1 registers services here. Intentionally empty until the
	 * Phase 0A exit report is approved.
	 */
}
add_action( 'plugins_loaded', 'mhm_order_finder_bootstrap' );

/**
 * Render the admin notice shown when WooCommerce is missing.
 */
function mhm_order_finder_render_missing_woocommerce_notice(): void {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__(
			'MHM Order Finder requires WooCommerce to be installed and active.',
			'mhm-order-finder'
		)
	);
}

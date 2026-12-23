<?php
/**
 * Plugin Name:       MHM Order Finder for WooCommerce
 * Plugin URI:        https://github.com/MaxHandMade/mhm-order-finder
 * Description:       Find a WooCommerce order without its order number - by billing phone, e-mail or company name.
 * Version:           0.0.1
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * WC requires at least: 10.8
 * WC tested up to:   11.4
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
 * The version bounds above are DECIDED, not provisional - Phase 0A Task 3,
 * recorded in docs/faz-0a/02-version-matrix.md of the -dev repository.
 *
 *   WP 6.9   derived: WooCommerce itself refuses to run below it, so there is
 *            nothing for this plugin to do on an older WordPress.
 *   WC 10.8  derived: the oldest release carrying the same WP 6.9 gate as the
 *            current one, and CI runs against it rather than just claiming it.
 *   PHP 8.2  a product decision, not a derivation. WooCommerce and WordPress
 *            both RECOMMEND 8.3, but both REQUIRE only 7.4 - and 8.2 covers
 *            60.7% of WordPress installs against 35.9% for 8.3. Raising a
 *            minimum later is routine; lowering one does not win users back.
 *            Revisit at the Lite 1.0 release: 8.2 security support ends
 *            2026-12-31.
 * ===========================================================================
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MHMORDERFINDER_VERSION', '0.0.1' );
define( 'MHMORDERFINDER_PLUGIN_FILE', __FILE__ );
define( 'MHMORDERFINDER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHMORDERFINDER_UI_CORE_DIR', MHMORDERFINDER_PLUGIN_DIR . 'vendor/mhm/ui-core' );

/*
 * Join the site's shared mhm/ui-core copy.
 *
 * REGISTER, never require the bootstrap. Every plugin that bundles ui-core
 * registers its own copy and the registry boots the HIGHEST version among them,
 * so one copy serves the whole site. Requiring bootstrap.php directly would
 * define MHMUICORE_VERSION on the spot and turn every other copy's bootstrap
 * into a no-op -- the first plugin WordPress loaded would win instead of the
 * newest package. This plugin is expected to share sites with Rentiva and its
 * Pro add-on, which register copies of their own.
 *
 * The literal must equal the version of the package in our own vendor/. Under-
 * reporting hands the site to an older sibling's copy; over-reporting hands it
 * to a copy that does not have what we claimed. bin/check-uicore-version.php
 * locks the two together and runs in CI, because the literal cannot be read
 * from the package: registration happens before any bootstrap loads.
 */
$mhmorderfinder_ui_core_register = MHMORDERFINDER_UI_CORE_DIR . '/register.php';

if ( file_exists( $mhmorderfinder_ui_core_register ) ) {
	require_once $mhmorderfinder_ui_core_register;

	mhmuicore_register(
		'0.29.4',
		MHMORDERFINDER_UI_CORE_DIR . '/bootstrap.php'
	);
}

/**
 * Autoload this plugin's own classes from src/.
 *
 * NOT Composer's autoloader, and that is deliberate. The release archive keeps
 * only vendor/mhm/ui-core - vendor/autoload.php and vendor/composer/ never
 * ship. A class reachable only through Composer would therefore be fatal in
 * the distributed plugin while every gate stayed green, because the gates run
 * against a working tree that still has a full vendor directory. ui-core's own
 * bootstrap.php registers a lazy autoloader for exactly this reason.
 *
 * @param string $class_name Fully qualified class name.
 * @return void
 */
function mhmorderfinder_autoload( string $class_name ): void {
	$prefix = 'MHM\\OrderFinder\\';

	if ( 0 !== strpos( $class_name, $prefix ) ) {
		return;
	}

	$relative = substr( $class_name, strlen( $prefix ) );

	/*
	 * A class name reaches an autoloader as whatever string the caller passed:
	 * class_exists() and `new $name` do not validate it. Without this check,
	 * "MHM\OrderFinder\..\..\..\wp-config" becomes "../../../wp-config.php" and
	 * gets required. Exploiting it needs some other code on the site to look up
	 * an attacker-controlled class name, so it is remote rather than obvious -
	 * which is exactly the kind of thing to close with one line instead of
	 * arguing about reachability.
	 */
	if ( 1 !== preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
		return;
	}

	$path = MHMORDERFINDER_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

	if ( is_readable( $path ) ) {
		require_once $path;
	}
}
spl_autoload_register( 'mhmorderfinder_autoload' );

/*
 * Open the Lite/Pro seam early.
 *
 * Priority 0, and unconditional - it runs even when WooCommerce is absent,
 * because this plugin going inert must not turn an add-on's fill() into a
 * fatal. This is NOT what makes the ordering safe, though: Seam::registry()
 * declares its slots on first use, so whoever asks first gets an open registry.
 * See the long note in src/Seam.php for why a priority number could never have
 * been the answer.
 *
 * Guarded on the loader having actually been registered. Without ui-core there
 * is no SlotRegistry class, and calling this would fatal with "Class not
 * found" - a confusing way to report a missing dependency. The admin notice
 * below says it plainly instead.
 */
if ( function_exists( 'mhmuicore_register' ) ) {
	add_action( 'plugins_loaded', array( \MHM\OrderFinder\Seam::class, 'declare_slots' ), 0 );
} else {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__(
					'MHM Order Finder is missing its bundled mhm/ui-core package and cannot start. Reinstall the plugin.',
					'mhm-order-finder'
				)
			);
		}
	);
}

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
			MHMORDERFINDER_PLUGIN_FILE,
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
function mhmorderfinder_has_woocommerce(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Boot the plugin once all plugins are loaded.
 *
 * Without WooCommerce the plugin must not fatal - it shows a translatable
 * admin notice and stays inert. The PRD lists this as an acceptance criterion.
 */
function mhmorderfinder_bootstrap(): void {
	/*
	 * Without ui-core there is no seam, so there is nothing for a service to
	 * register into. Returning here rather than further in keeps that true as
	 * Phase 1 fills this function: a service registered against a missing
	 * package would not fatal now, it would fatal at the first request that
	 * touched Seam::registry(). The notice is already wired at the bottom of
	 * the plugin file.
	 */
	if ( ! function_exists( 'mhmuicore_register' ) ) {
		return;
	}

	if ( ! mhmorderfinder_has_woocommerce() ) {
		add_action( 'admin_notices', 'mhmorderfinder_render_missing_woocommerce_notice' );

		return;
	}

	\MHM\OrderFinder\Search\ShadowIndex::hook();
	\MHM\OrderFinder\Search\Backfill::hook();
	\MHM\OrderFinder\Search\CompanyFieldNotice::hook();
	\MHM\OrderFinder\Rest\OrderSearchController::hook();
	\MHM\OrderFinder\Admin\AdminPage::hook();
}
add_action( 'plugins_loaded', 'mhmorderfinder_bootstrap' );
register_activation_hook( MHMORDERFINDER_PLUGIN_FILE, array( \MHM\OrderFinder\Search\Backfill::class, 'on_activation' ) );
register_deactivation_hook( MHMORDERFINDER_PLUGIN_FILE, array( \MHM\OrderFinder\Search\Backfill::class, 'on_deactivation' ) );

/**
 * Render the admin notice shown when WooCommerce is missing.
 */
function mhmorderfinder_render_missing_woocommerce_notice(): void {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__(
			'MHM Order Finder requires WooCommerce to be installed and active.',
			'mhm-order-finder'
		)
	);
}

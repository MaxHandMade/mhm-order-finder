<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap.
 *
 * @package MHMOrderFinder
 */

$_tests_dir = getenv('WP_TESTS_DIR');

if (! $_tests_dir) {
	$_tests_dir = rtrim(sys_get_temp_dir(), '/\\') . '/wordpress-tests-lib';
}

$_phpunit_polyfills_path = getenv('WP_TESTS_PHPUNIT_POLYFILLS_PATH');
if (false !== $_phpunit_polyfills_path) {
	define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_phpunit_polyfills_path);
}

/*
 * WP_TESTS_CONFIG_FILE_PATH is a CONSTANT in the WordPress test suite, not an
 * environment variable - exporting it alone does nothing. This bridge is what
 * makes it take effect, and it must run before functions.php is required.
 *
 * Why it matters: the local Docker stack keeps the plugin and WooCommerce under
 * /var/www/html, while install-wp-tests.sh writes a config pointing ABSPATH at
 * /tmp/wordpress. With the wrong ABSPATH, WP_PLUGIN_DIR points where the plugin
 * is not, WooCommerce cannot normalise the plugin path to a known plugin id,
 * and it SILENTLY drops the HPOS compatibility declaration - a false red that
 * reads exactly like a plugin bug. CI does not set this: there the plugin is
 * copied under /tmp/wordpress, so the generated config is already correct.
 */
$_config_path = getenv('WP_TESTS_CONFIG_FILE_PATH');
if (is_string($_config_path) && '' !== $_config_path && ! defined('WP_TESTS_CONFIG_FILE_PATH')) {
	define('WP_TESTS_CONFIG_FILE_PATH', $_config_path);
}

if (! file_exists("{$_tests_dir}/includes/functions.php")) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI bootstrap, runs before WordPress loads.
	echo "Could not find {$_tests_dir}/includes/functions.php - have you run bin/install-wp-tests.sh ?" . PHP_EOL;
	exit(1);
}

require_once "{$_tests_dir}/includes/functions.php";

/**
 * Load this plugin FIRST, then WooCommerce.
 *
 * This order is not arbitrary and the obvious one is wrong.
 *
 * Requiring woocommerce.php constructs WooCommerce immediately, and the
 * constructor fires `before_woocommerce_init` there and then. A suite that
 * loads WooCommerce first therefore fires that hook while this plugin is still
 * unloaded, so the HPOS compatibility declaration never registers - and the
 * suite reports it as a plugin bug rather than a harness bug. Measured
 * 2026-08-25: that is exactly how ScaffoldContractTest first failed.
 *
 * Real WordPress has the same shape: every plugin FILE is included before
 * `plugins_loaded` runs, and WooCommerce initialises after that. Loading the
 * plugin first reproduces production ordering; loading WooCommerce first does
 * not.
 *
 * The plugin's own bootstrap is unaffected - it runs on `plugins_loaded`, by
 * which time WooCommerce is present either way.
 */
function mhmorderfinder_manually_load_plugin(): void
{
	require dirname(__DIR__) . '/mhm-order-finder.php';

	// tests/ -> plugin root -> plugins/ : WooCommerce is a SIBLING of this plugin.
	$woocommerce = dirname(__DIR__, 2) . '/woocommerce/woocommerce.php';

	if (file_exists($woocommerce)) {
		require $woocommerce;
	}
}
tests_add_filter('muplugins_loaded', 'mhmorderfinder_manually_load_plugin');

require "{$_tests_dir}/includes/bootstrap.php";

/*
 * Reload the roles WooCommerce has just created.
 *
 * On an empty database WooCommerce installs itself during `init`, inside this
 * very process. WP_Roles::add_cap() then updates the role ARRAY and the stored
 * option but not the role OBJECTS built earlier, and has_cap() reads the
 * objects - so a shop manager has no `edit_shop_orders` until the next request.
 * Production never notices: the next request loads the roles afresh. A test
 * process has no next request.
 *
 * Measured 2026-12-17: 8 tests failed in all nine CI jobs and passed locally,
 * because the local test database survives between runs and already held the
 * capabilities. On an empty local database the first run failed the same 8
 * tests and the second run passed.
 */
$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test harness only; see above.
wp_roles();

/*
 * Storage mode, chosen by MHMORDERFINDER_HPOS.
 *
 * WooCommerce stores orders two ways and they do not behave alike: Phase 0A
 * measured legacy finding nothing in six of eight searches while HPOS matched
 * three. Every behavioural claim this plugin makes is a claim about BOTH, so
 * the suite has to be able to run as either. Before this block it could not -
 * `custom_orders_table` appeared nowhere in tests/, bin/ or CI - and the HPOS
 * branch of every query would have shipped unexercised.
 *
 * 🔴 AFTER the test bootstrap, and BEFORE any order exists. Phase 0A measured
 * why the order matters (04-storage-parity.md §1): enabling HPOS on an install
 * that already has orders throws on the pending sync. A fresh test database has
 * nothing to sync, so the safe sequence is create tables, set options, then let
 * the suite create its orders.
 *
 * tests/StorageModeTest.php is the guard: it asserts WooCommerce reports the
 * mode that was requested AND that an order really lands in wc_orders. Without
 * it, a two-mode matrix could run legacy twice and stay green in both legs.
 */
/*
 * The store is Turkish. Decision K-001 (2026-12-19) gives a phone number typed
 * without a prefix the store's country, and WooCommerce's default store is US:
 * on a fresh CI database "0532 123 45 67" would become +1 532... and every
 * phone fixture would test the wrong country. Tests about OTHER countries set
 * their own billing country.
 */
update_option('woocommerce_default_country', 'TR:TR34');

/*
 * The HPOS tables exist in BOTH modes, created here and never inside a test.
 * A legacy test that turns compatibility sync on would otherwise make
 * WooCommerce create them mid-test, and CREATE TABLE commits the transaction
 * the suite rolls back: the sync option and three orders leaked into later
 * tests that way (measured 2026-12-24).
 */
$_sync = '\Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer';

if (function_exists('wc_get_container') && class_exists($_sync)) {
	wc_get_container()->get($_sync)->create_database_tables();
}

/*
 * Compatibility sync, chosen by MHMORDERFINDER_SYNC and off by default: most
 * legs measure the two storage modes themselves, and sync makes every write pay
 * for a second table. Two CI legs turn it on, because WooCommerce copies the
 * order BEFORE this plugin writes its shadow and the copy can then be behind.
 */
$_sync_mode = '1' === getenv('MHMORDERFINDER_SYNC') ? 'yes' : 'no';
update_option('woocommerce_custom_orders_table_data_sync_enabled', $_sync_mode);
echo 'Order storage: hpos=' . ('1' === getenv('MHMORDERFINDER_HPOS') ? 'yes' : 'no') . " sync={$_sync_mode}\n";

if ('1' === getenv('MHMORDERFINDER_HPOS')) {
	update_option('woocommerce_custom_orders_table_enabled', 'yes');

	/*
	 * No further nudging is needed, and that is worth writing down because the
	 * obvious guess is wrong: CustomOrdersTableController has no show_feature()
	 * in WooCommerce 11 (measured - the method list has add_feature_definition
	 * and get_orders_data_store, not show_feature). The controller reads the
	 * option through custom_orders_table_usage_is_enabled() on every call, so
	 * setting it is enough and the data store follows.
	 *
	 * StorageModeTest's second assertion is what proves that rather than
	 * assuming it: it writes an order and looks for the row in wc_orders.
	 */
}

<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap.
 *
 * @package MHM\OrderFinder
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
function mhm_order_finder_manually_load_plugin(): void
{
	require dirname(__DIR__) . '/mhm-order-finder.php';

	// tests/ -> plugin root -> plugins/ : WooCommerce is a SIBLING of this plugin.
	$woocommerce = dirname(__DIR__, 2) . '/woocommerce/woocommerce.php';

	if (file_exists($woocommerce)) {
		require $woocommerce;
	}
}
tests_add_filter('muplugins_loaded', 'mhm_order_finder_manually_load_plugin');

require "{$_tests_dir}/includes/bootstrap.php";

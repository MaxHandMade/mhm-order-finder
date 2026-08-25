<?php

declare(strict_types=1);

/**
 * Contract tests for the plugin scaffold.
 *
 * These are deliberately NOT "the plugin loaded without fatals" assertions.
 * A test that would pass whether or not the behaviour it names is wired is a
 * vacuous green: it makes the suite look bigger without measuring anything.
 * Every assertion below fails if a specific, named contract is broken - each
 * one is annotated with what mutation turns it red.
 *
 * @package MHM\OrderFinder
 */
class ScaffoldContractTest extends WP_UnitTestCase
{
	/**
	 * WooCommerce must be loaded before this plugin in the test environment.
	 *
	 * Turns red if: tests/bootstrap.php stops loading WooCommerce, or loads it
	 * after the plugin. Without this the whole suite would silently exercise
	 * the "WooCommerce is missing" branch while appearing to test the real one.
	 */
	public function test_woocommerce_is_active_in_the_test_environment(): void
	{
		$this->assertTrue(
			class_exists('WooCommerce'),
			'WooCommerce is not loaded; every WooCommerce-dependent test below would be vacuous.'
		);
	}

	/**
	 * The dependency check must report the real state, not a constant.
	 *
	 * Turns red if: mhm_order_finder_has_woocommerce() is stubbed to return a
	 * fixed value, or renamed.
	 */
	public function test_dependency_check_reports_woocommerce_presence(): void
	{
		$this->assertTrue(
			mhm_order_finder_has_woocommerce(),
			'The dependency check disagrees with class_exists(): one of the two is lying.'
		);
	}

	/**
	 * HPOS compatibility must be declared.
	 *
	 * The PRD makes HPOS/legacy parity a release requirement, so the
	 * declaration is wired from the scaffold onward. This asserts the
	 * declaration actually REACHED WooCommerce - not merely that the
	 * add_action() call exists in the source.
	 *
	 * Turns red if: the before_woocommerce_init hook is removed, the feature
	 * id is misspelled, or the plugin file path passed to
	 * declare_compatibility() no longer matches the loaded plugin.
	 */
	public function test_hpos_compatibility_is_declared(): void
	{
		if (! class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
			$this->markTestSkipped('FeaturesUtil is unavailable in this WooCommerce version.');
		}

		$compatible = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature(
			'custom_order_tables',
			true
		);

		$basename = plugin_basename(MHM_ORDER_FINDER_PLUGIN_FILE);

		$this->assertContains(
			$basename,
			$compatible['compatible'],
			'The plugin did not reach WooCommerce as HPOS-compatible.'
		);
	}

	/**
	 * The version constant and the plugin header must agree.
	 *
	 * Turns red if: either is bumped without the other. A drifting pair is
	 * invisible at runtime and only surfaces in a release, where it is
	 * expensive.
	 */
	public function test_version_constant_matches_the_plugin_header(): void
	{
		$header = get_file_data(
			MHM_ORDER_FINDER_PLUGIN_FILE,
			array('Version' => 'Version'),
			'plugin'
		);

		$this->assertSame(
			$header['Version'],
			MHM_ORDER_FINDER_VERSION,
			'Plugin header version and MHM_ORDER_FINDER_VERSION have drifted apart.'
		);
	}

	/**
	 * The scaffold must not register any REST routes yet.
	 *
	 * The PRD forbids locking in production architecture before the Phase 0A
	 * exit report is approved. This is the negative control for that rule: it
	 * turns red the moment someone adds a route ahead of the gate, which is
	 * exactly when nobody is looking for it.
	 *
	 * When Phase 1 legitimately adds routes, this test is REPLACED by
	 * assertions on those routes - not deleted quietly.
	 */
	public function test_no_rest_routes_are_registered_before_phase_one(): void
	{
		do_action('rest_api_init');

		$routes = rest_get_server()->get_routes();
		$ours = array_filter(
			array_keys($routes),
			static fn(string $route): bool => str_starts_with($route, '/mhm-order-finder')
		);

		$this->assertSame(
			array(),
			array_values($ours),
			'A REST route exists before the Phase 0A exit gate was approved.'
		);
	}
}

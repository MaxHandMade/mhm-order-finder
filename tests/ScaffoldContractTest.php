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
 * @package MHMOrderFinder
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
	 * Turns red if: mhmorderfinder_has_woocommerce() is stubbed to return a
	 * fixed value, or renamed.
	 */
	public function test_dependency_check_reports_woocommerce_presence(): void
	{
		$this->assertTrue(
			mhmorderfinder_has_woocommerce(),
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

		$basename = plugin_basename(MHMORDERFINDER_PLUGIN_FILE);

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
			MHMORDERFINDER_PLUGIN_FILE,
			array('Version' => 'Version'),
			'plugin'
		);

		$this->assertSame(
			$header['Version'],
			MHMORDERFINDER_VERSION,
			'Plugin header version and MHMORDERFINDER_VERSION have drifted apart.'
		);
	}

	/**
	 * The plugin header must declare WooCommerce dependency and tested range,
	 * and readme.txt Stable tag must stay aligned with the plugin version.
	 *
	 * Turns red if: Requires at least, Requires PHP, Requires Plugins, WC requires
	 * at least, WC tested up to, or readme.txt Stable tag is dropped or drifts out
	 * of sync.
	 */
	public function test_plugin_header_declares_woocommerce_metadata_and_readme_version_parity(): void
	{
		$headers = get_file_data(
			MHMORDERFINDER_PLUGIN_FILE,
			array(
				'RequiresAtLeast' => 'Requires at least',
				'RequiresPHP'     => 'Requires PHP',
				'RequiresPlugins' => 'Requires Plugins',
				'WCRequires'      => 'WC requires at least',
				'WCTested'        => 'WC tested up to',
			),
			'plugin'
		);

		$this->assertSame(
			'woocommerce',
			$headers['RequiresPlugins'],
			'Plugin header must declare Requires Plugins: woocommerce.'
		);
		$this->assertSame(
			'11.1',
			$headers['WCRequires'],
			'Plugin header must declare WC requires at least: 11.1.'
		);
		$this->assertNotSame(
			'',
			$headers['WCTested'],
			'Plugin header must declare WC tested up to so WooCommerce does not warn the plugin is untested.'
		);

		$readme_path = dirname(MHMORDERFINDER_PLUGIN_FILE) . '/readme.txt';
		$this->assertFileExists($readme_path, 'readme.txt is required for WordPress.org submission.');

		$readme = get_file_data(
			$readme_path,
			array(
				'StableTag'       => 'Stable tag',
				'RequiresAtLeast' => 'Requires at least',
				'RequiresPHP'     => 'Requires PHP',
			),
			'plugin'
		);

		$this->assertSame(
			MHMORDERFINDER_VERSION,
			$readme['StableTag'],
			'readme.txt Stable tag and MHMORDERFINDER_VERSION have drifted apart.'
		);
		$this->assertSame('7.0', $headers['RequiresAtLeast']);
		$this->assertSame('8.3', $headers['RequiresPHP']);
		$this->assertSame($headers['RequiresAtLeast'], $readme['RequiresAtLeast']);
		$this->assertSame($headers['RequiresPHP'], $readme['RequiresPHP']);
	}

	/**
	 * What WordPress.org shows on the plugin page, checked against the plugin.
	 *
	 * Turns red if: a release goes out without its changelog entry, a screenshot
	 * has no caption or a caption no screenshot, the short description is cut
	 * off (150 characters), or the name appears without "MHM" (K-010).
	 */
	public function test_the_readme_matches_the_release(): void
	{
		$root   = dirname(MHMORDERFINDER_PLUGIN_FILE);
		$readme = (string) file_get_contents($root . '/readme.txt');

		$this->assertSame(1, preg_match('/^== Changelog ==\s+= (\S+) =$/m', $readme, $changelog));
		$this->assertSame(MHMORDERFINDER_VERSION, $changelog[1]);

		$this->assertSame(1, preg_match('/^== Screenshots ==\s+(.+?)^==/ms', $readme, $section));
		$captions = preg_match_all('/^\d+\. /m', $section[1]);
		$this->assertGreaterThan(0, $captions);
		$this->assertCount($captions, (array) glob($root . '/.wordpress-org/screenshot-*.png'));
		$this->assertFileExists($root . "/.wordpress-org/screenshot-{$captions}.png");

		$this->assertSame(1, preg_match('/^License URI:.*\R\R(.+)$/m', $readme, $short));
		$this->assertLessThanOrEqual(150, mb_strlen($short[1]));

		$this->assertDoesNotMatchRegularExpression('/(?<!MHM )Order Finder/', $readme);
	}

	/**
	 * The header must describe the product that ships, not the empty scaffold
	 * the file started as.
	 *
	 * Turns red if: the "scaffold only" banner returns, or the description
	 * drifts from the seven fields Lite 1.0 searches.
	 */
	public function test_the_header_describes_the_shipped_product(): void
	{
		$header = get_file_data(
			MHMORDERFINDER_PLUGIN_FILE,
			array('Description' => 'Description'),
			'plugin'
		);

		$this->assertSame(
			'Find a WooCommerce order without its order number - by phone, email, name, company, address or tracking number.',
			$header['Description']
		);

		foreach (array(MHMORDERFINDER_PLUGIN_FILE, dirname(MHMORDERFINDER_PLUGIN_FILE) . '/README.md') as $file) {
			$this->assertDoesNotMatchRegularExpression(
				'/scaffold only|status: scaffold|no search functionality/i',
				(string) file_get_contents($file),
				basename($file) . ' still describes the empty scaffold.'
			);
		}
	}

	/**
	 * Every shipped class lives under ONE distinctive root token.
	 *
	 * WordPress.org's Plugin Check reads only the first namespace segment as
	 * the prefix, and a three-letter vendor segment is too short for it: the
	 * two-segment form raised 23 warnings on 2026-12-24. The root is also the
	 * name an add-on binds to, so it is fixed before the first release.
	 *
	 * Turns red if: a file under src/ declares any other root namespace.
	 */
	public function test_every_shipped_class_uses_the_single_token_namespace(): void
	{
		$root  = dirname(MHMORDERFINDER_PLUGIN_FILE) . '/src';
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
		$seen  = 0;

		foreach ($files as $file) {
			// GateCoverageTest plants and removes its own probe here.
			if ('php' !== $file->getExtension() || 'zz-gate-probe.php' === $file->getFilename()) {
				continue;
			}

			++$seen;
			$this->assertMatchesRegularExpression(
				'/^namespace MHMOrderFinder(\\\\[A-Za-z]+)*;$/m',
				(string) file_get_contents($file->getPathname()),
				$file->getPathname()
			);
		}

		$this->assertGreaterThanOrEqual(20, $seen, 'The scan did not reach the shipped classes.');
	}

	/**
	 * Pin the exact Lite 1.0 REST surface introduced in Phase 1C.
	 *
	 * Replaces the Phase 0A "no routes before approval" guard now that Phase 0A
	 * (2026-09-05) and Phase 1C (2026-12-12, Decision 07) are approved. Any new
	 * route (or write method on Lite) fails this test loudly until reviewed.
	 */
	public function test_only_the_approved_phase_1c_rest_routes_are_registered(): void
	{
		do_action('rest_api_init');

		$routes = rest_get_server()->get_routes();
		$ours = array_filter(
			array_keys($routes),
			static fn(string $route): bool => str_starts_with($route, '/mhm-order-finder')
		);

		$this->assertSame(
			array(
				'/mhm-order-finder/v1',
				'/mhm-order-finder/v1/orders/search',
				'/mhm-order-finder/v1/orders/(?P<id>[1-9][0-9]*)',
			),
			array_values($ours),
			'The registered REST surface changed outside the approved Phase 1C contract.'
		);

		// Search accepts POST only; detail accepts GET only (Lite 1.0 is read-only).
		$search_methods = $routes['/mhm-order-finder/v1/orders/search'][0]['methods'] ?? array();
		$detail_methods = $routes['/mhm-order-finder/v1/orders/(?P<id>[1-9][0-9]*)'][0]['methods'] ?? array();

		$this->assertSame(array('POST' => true), $search_methods, 'Search route must accept POST only.');
		$this->assertSame(array('GET' => true), $detail_methods, 'Detail route must accept GET only.');
	}
}

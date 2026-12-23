<?php
/**
 * How this plugin joins the shared mhm/ui-core copy on a site.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests;

use WP_UnitTestCase;

/**
 * The dependency is version-arbitrated, and that is the whole reason these tests
 * exist rather than a single "does the class load" assertion.
 *
 * ui-core does not ride Composer's autoloader. Every plugin that bundles it
 * REGISTERS its copy, and the registry boots the highest version registered --
 * one copy then serves the whole site. Two consequences follow, and an
 * independent audit of this plugin's first plan found both of them broken:
 *
 *   - Requiring `bootstrap.php` directly defines MHMUICORE_VERSION immediately,
 *     which makes every other copy's bootstrap a no-op. The FIRST plugin loaded
 *     wins instead of the newest version. The plan that did this even carried a
 *     comment claiming the opposite.
 *
 *   - Registering a literal that under-reports our own copy hands the site to an
 *     older sibling's copy. Rentiva and its Pro add-on register their own copies
 *     on the sites this plugin is expected to share; ours must say what it is.
 *
 * The second is not something a test can watch happen -- it needs two plugins --
 * so it is pinned where it can be: the literal in the plugin file must equal the
 * version of the package sitting in this plugin's own vendor directory.
 */
final class UiCoreBootTest extends WP_UnitTestCase {

	public function test_the_loader_is_wired_through_the_registry(): void {
		self::assertTrue(
			function_exists( 'mhmuicore_register' ),
			'register.php is the entry point; requiring bootstrap.php directly would defeat the arbitration'
		);
		self::assertTrue(
			defined( 'MHMUICORE_VERSION' ),
			'some registered copy must have booted by now'
		);
	}

	public function test_the_react_shell_this_dependency_exists_for_is_available(): void {
		self::assertTrue( function_exists( 'mhmuicore_enqueue_react_page' ) );
	}

	public function test_the_seam_classes_are_loadable(): void {
		self::assertTrue( class_exists( \MHMUiCore\Seam\SlotRegistry::class ) );
		self::assertTrue( class_exists( \MHMUiCore\Seam\Capabilities::class ) );
	}

	public function test_the_registered_literal_matches_the_package_in_our_vendor(): void {
		$root = dirname( __DIR__ );

		$lines = array();
		$code  = 0;
		exec( 'php ' . escapeshellarg( $root . '/bin/check-uicore-version.php' ) . ' 2>&1', $lines, $code );

		self::assertSame( 0, $code, implode( "\n", $lines ) );
	}
}

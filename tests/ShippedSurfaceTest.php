<?php
/**
 * What the release archive actually contains.
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

namespace MHMOrderFinder\Tests;

use WP_UnitTestCase;
use ZipArchive;

/**
 * Every claim here is measured AGAINST THE ZIP, never against the work tree.
 *
 * That distinction is the whole point of this file. The work tree has a full
 * vendor/ directory, Composer's autoloader, a tests/ folder and every dev
 * config; the archive has almost none of it. A gate that runs in the work tree
 * can therefore be green about a plugin that is fatal the moment it is
 * installed - which is exactly the failure this suite exists to make
 * impossible.
 *
 * The builder runs in-process rather than in a separate python container, so
 * the thing being measured is the thing this test just produced. See
 * bin/build-release.php for why the house's python builder was ported.
 */
final class ShippedSurfaceTest extends WP_UnitTestCase {

	/**
	 * Absolute path of the extracted archive.
	 *
	 * @var string
	 */
	private static $tree = '';

	/**
	 * Paths inside the archive, relative to the plugin directory.
	 *
	 * @var list<string>
	 */
	private static $entries = array();

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		$root = dirname( __DIR__ );
		$out  = sys_get_temp_dir() . '/mhmorderfinder-shipped-' . getmypid();

		if ( is_dir( $out ) ) {
			self::rrmdir( $out );
		}
		mkdir( $out, 0777, true );

		$zip = $out . '/plugin.zip';

		$lines = array();
		$code  = 0;
		exec(
			'php ' . escapeshellarg( $root . '/bin/build-release.php' )
			. ' --output ' . escapeshellarg( $zip ) . ' 2>&1',
			$lines,
			$code
		);

		if ( 0 !== $code ) {
			self::fail( "The release builder failed:\n" . implode( "\n", $lines ) );
		}

		$archive = new ZipArchive();
		if ( true !== $archive->open( $zip ) ) {
			self::fail( 'The builder reported success but produced no readable archive.' );
		}

		for ( $i = 0; $i < $archive->numFiles; $i++ ) {
			$name = (string) $archive->getNameIndex( $i );

			// Everything is nested under the plugin slug directory, the shape
			// WordPress expects from an installable archive.
			if ( str_starts_with( $name, 'mhm-order-finder/' ) ) {
				self::$entries[] = substr( $name, strlen( 'mhm-order-finder/' ) );
			}
		}

		$archive->extractTo( $out . '/tree' );
		$archive->close();

		self::$tree = $out . '/tree/mhm-order-finder';
	}

	public static function tear_down_after_class(): void {
		if ( '' !== self::$tree ) {
			self::rrmdir( dirname( dirname( self::$tree ) ) );
		}
		self::$tree    = '';
		self::$entries = array();

		parent::tear_down_after_class();
	}

	/**
	 * Positive control: the archive is not empty and is nested correctly.
	 *
	 * Without this, every "X is absent" assertion below would pass on an empty
	 * archive - the loudest possible vacuous green.
	 *
	 * Turns red if: the builder writes a flat archive, or stages nothing.
	 */
	public function test_the_archive_is_populated_and_nested_under_the_slug(): void {
		self::assertNotEmpty( self::$entries, 'The archive contains nothing under mhm-order-finder/.' );
		self::assertDirectoryExists( self::$tree );
		self::assertFileExists( self::$tree . '/mhm-order-finder.php' );
		self::assertFileExists( self::$tree . '/readme.txt' );
	}

	/**
	 * ui-core ships WHOLE. Nothing is pruned from vendor/.
	 *
	 * The loader arbitrates versions across every plugin on the site and the
	 * highest registered copy serves all of them. Whenever ours is the newest,
	 * a class we deleted to save bytes would be fatal in a sibling plugin that
	 * still calls it.
	 *
	 * Turns red if: .distignore starts pruning inside vendor/mhm/ui-core, or
	 * the bare "vendor" line comes back and drops the package entirely.
	 */
	public function test_the_ui_core_package_ships_whole(): void {
		$required = array(
			'vendor/mhm/ui-core/register.php',
			'vendor/mhm/ui-core/bootstrap.php',
			'vendor/mhm/ui-core/src/Seam/SlotRegistry.php',
			'vendor/mhm/ui-core/src/Seam/Capabilities.php',
		);

		foreach ( $required as $path ) {
			self::assertContains( $path, self::$entries, $path . ' is missing from the archive.' );
		}

		// The layout engine this plugin never calls ships anyway: a sibling
		// plugin served by our copy may well call it.
		self::assertNotEmpty(
			array_filter(
				self::$entries,
				static fn( string $e ): bool => str_starts_with( $e, 'vendor/mhm/ui-core/src/Layout/' )
			),
			'src/Layout/ was pruned; a sibling plugin served by our copy would fatal.'
		);
	}

	/**
	 * The items with no runtime path are the only things removed.
	 *
	 * PurityScanner, ProLock and components.json matter beyond size: they carry
	 * the vocabulary of a paid tier, and a WordPress.org reviewer greps the free
	 * archive for exactly that shape.
	 *
	 * Turns red if: any negation line is dropped from .distignore.
	 */
	public function test_the_items_with_no_runtime_path_are_absent(): void {
		$forbidden = array(
			'vendor/mhm/ui-core/src/Seam/PurityScanner.php',
			'vendor/mhm/ui-core/src/Kit/IconConceptScanner.php',
			'vendor/mhm/ui-core/src-react/components.json',
			'vendor/mhm/ui-core/src-react/components/ProLock.jsx',
			'vendor/mhm/ui-core/assets/react/pro.css',
			'vendor/mhm/ui-core/README.md',
			'vendor/mhm/ui-core/README-tr.md',
			'vendor/mhm/ui-core/assets/README.md',
			'vendor/mhm/ui-core/package.json',
		);

		foreach ( $forbidden as $path ) {
			self::assertNotContains( $path, self::$entries, $path . ' must not ship.' );
		}

		self::assertSame(
			array(),
			array_values(
				array_filter(
					self::$entries,
					static fn( string $e ): bool => str_starts_with( $e, 'vendor/mhm/ui-core/src/Cli/' )
				)
			),
			'The WP-CLI commands have no runtime path in a shipped plugin.'
		);
	}

	/**
	 * No development scaffolding ships.
	 *
	 * Turns red if: .distignore loses a line. A tests/ directory in a released
	 * archive is a WordPress.org review finding on its own.
	 */
	public function test_no_development_scaffolding_ships(): void {
		$forbidden_prefixes = array( 'tests/', 'bin/', '.github/', 'build/', '.claude/', 'src-react/' );

		foreach ( $forbidden_prefixes as $prefix ) {
			self::assertSame(
				array(),
				array_values(
					array_filter(
						self::$entries,
						static fn( string $e ): bool => str_starts_with( $e, $prefix )
					)
				),
				$prefix . ' must not ship.'
			);
		}

		$forbidden_files = array(
			'composer.json',
			'composer.lock',
			'phpcs.xml',
			'phpunit.xml',
			'phpstan.neon',
			'phpstan-baseline.neon',
			'phpstan-level0.neon',
			'.distignore',
			'.gitignore',
			'CLAUDE.md',
			'AGENTS.md',
			'GEMINI.md',
			'README.md',
			'package.json',
			'package-lock.json',
			'webpack.config.js',
			'jest.config.js',
		);

		foreach ( $forbidden_files as $file ) {
			self::assertNotContains( $file, self::$entries, $file . ' must not ship.' );
		}
	}

	/**
	 * No hidden file ships, at any depth.
	 *
	 * Plugin Check reports a dot file as an ERROR (hidden_files), which blocks
	 * a WordPress.org submission. src/.gitkeep shipped until 2026-12-24.
	 *
	 * Turns red if: any path component in the archive starts with a dot.
	 */
	public function test_no_hidden_file_ships(): void {
		self::assertSame(
			array(),
			array_values( preg_grep( '#(^|/)\\.#', self::$entries ) )
		);
	}

	/**
	 * 🔴 The vendor negation must not hand back what the bare rules dropped.
	 *
	 * ".distignore" excludes bare names like "composer.json", ".git" and
	 * "tests" - and those match on ANY path component, so they cover the
	 * dependency too. But "!/vendor/mhm" comes later in the file, and last
	 * match wins, so it re-includes every one of them inside the package.
	 * Measured 2026-09-06 by an independent audit: vendor/mhm/ui-core's own
	 * composer.json was shipping.
	 *
	 * Harmless today. Not harmless the day the constraint is a branch rather
	 * than a tag: Composer installs from source, vendor/mhm/ui-core/.git
	 * appears, the bare ".git" rule catches it and the negation hands the whole
	 * repository history back to the archive.
	 *
	 * Turns red if: an explicit re-exclusion is dropped from .distignore.
	 */
	public function test_the_vendor_negation_does_not_resurrect_dropped_shapes(): void {
		$forbidden_inside_vendor = array(
			'vendor/mhm/ui-core/composer.json',
			'vendor/mhm/ui-core/package.json',
			'vendor/mhm/ui-core/README.md',
		);

		foreach ( $forbidden_inside_vendor as $path ) {
			self::assertNotContains( $path, self::$entries, $path . ' must not ship.' );
		}
	}

	/**
	 * 🔴 The dependency's shipped set is an ALLOWLIST, proven with fixtures.
	 *
	 * The first version of this test banned .git, tests/, .github and friends by
	 * name. An independent audit showed why that was worthless twice over.
	 *
	 * It was vacuous: a dist-installed package contains none of those shapes, so
	 * five of its assertions could not go red no matter what .distignore said.
	 * Absence proved nothing because absence was free.
	 *
	 * And it was incomplete, which is the deeper point. Measured by installing
	 * ui-core from SOURCE instead of a tag - `composer require mhm/ui-core:dev-x`,
	 * entirely realistic since this house develops the package - the builder
	 * shipped 62 files instead of 47. The fifteen extra ones were .eslintrc.js,
	 * .gitattributes, .gitignore, .stylelintrc.json, CLAUDE.md, docker/,
	 * jest.config.js, package-lock.json, phpunit-integration.xml and five
	 * src-react test files. Not one of them was on any ban list, because a ban
	 * list only ever contains what somebody thought of.
	 *
	 * So the rule is inverted: everything under the package is excluded and six
	 * runtime paths are named back in. This test plants the shapes a source
	 * install would bring and asserts they stay out - measuring presence, not
	 * absence - and checks the runtime paths still ship, so an over-tight
	 * allowlist fails too.
	 *
	 * Turns red if: the allowlist inverts back to a ban list, or a runtime path
	 * is dropped from it.
	 */
	public function test_only_runtime_paths_of_the_dependency_ship(): void {
		$root    = dirname( __DIR__ );
		$package = $root . '/vendor/mhm/ui-core';

		// What a source install brings that a dist install does not.
		$fixtures = array(
			$package . '/CLAUDE.md'                      => "# window card\n",
			$package . '/jest.config.js'                 => "module.exports = {};\n",
			$package . '/.eslintrc.js'                   => "module.exports = {};\n",
			$package . '/package-lock.json'              => "{}\n",
			$package . '/phpunit-integration.xml'        => "<phpunit/>\n",
			$package . '/tests/ZzFixtureTest.php'        => "<?php\n// fixture\n",
			$package . '/docker/test/Dockerfile'         => "FROM php:8.2-cli\n",
			$package . '/src-react/zz-fixture.test.js'   => "test('x', () => {});\n",
		);

		$created_dirs = array();

		foreach ( $fixtures as $path => $contents ) {
			$dir = dirname( $path );

			if ( ! is_dir( $dir ) ) {
				mkdir( $dir, 0777, true );
				$created_dirs[] = $dir;
			}

			file_put_contents( $path, $contents );
		}

		try {
			$lines = array();
			$code  = 0;
			exec(
				'php ' . escapeshellarg( $root . '/bin/build-release.php' ) . ' --list-shipped 2>&1',
				$lines,
				$code
			);
		} finally {
			foreach ( array_keys( $fixtures ) as $path ) {
				if ( file_exists( $path ) ) {
					unlink( $path );
				}
			}
			foreach ( array_reverse( $created_dirs ) as $dir ) {
				if ( is_dir( $dir ) ) {
					rmdir( $dir );
				}
			}
		}

		self::assertSame( 0, $code, "The builder failed with fixtures present:\n" . implode( "\n", $lines ) );

		foreach ( array_keys( $fixtures ) as $path ) {
			$relative = str_replace( $root . '/', '', $path );

			self::assertNotContains(
				$relative,
				$lines,
				$relative . ' ships. The dependency rule is a ban list again.'
			);
		}

		// Positive control: an allowlist tightened too far is also a defect.
		foreach (
			array(
				'vendor/mhm/ui-core/bootstrap.php',
				'vendor/mhm/ui-core/register.php',
				'vendor/mhm/ui-core/src/Seam/SlotRegistry.php',
				'vendor/mhm/ui-core/src-react/components/Widget.jsx',
			) as $required
		) {
			self::assertContains( $required, $lines, $required . ' must still ship.' );
		}
	}

	/**
	 * The shipped file count is a deliberate number, not a side effect.
	 *
	 * Every assertion above names something specific. None of them notices a
	 * file nobody thought about - and that is how the surface actually grows.
	 * Measured 2026-09-06: adding .gitattributes to the repository silently
	 * took the archive from 48 files to 49, and every other test in this class
	 * stayed green, because nothing had listed a file that did not exist yet.
	 *
	 * So the count is pinned. This test is EXPECTED to fail whenever the
	 * surface changes; the point is that changing it requires saying so.
	 * When it fails, read `php bin/build-release.php --list-shipped`, decide
	 * whether the new entry belongs in a release, and then update this number
	 * or .distignore - in that order of thinking.
	 *
	 * Turns red if: any file enters or leaves the archive.
	 */
	public function test_the_shipped_file_count_is_deliberate(): void {
		/*
		 * 48 -> 47 on 2026-09-06: vendor/mhm/ui-core/composer.json stopped
		 * shipping once the vendor negation was stopped from resurrecting the
		 * bare exclusions above it. Said out loud, which is the point.
		 *
		 * 47 -> 48 on 2026-12-08: readme.txt added for WordPress.org
		 * distribution (AGENTS.md and GEMINI.md excluded in .distignore).
		 *
		 * 48 -> 52 on 2026-12-08: Phase 1B Tasks 2-3 added src/Search/
		 * Normalizer.php, Field.php, FieldRegistry.php and Query.php.
		 *
		 * 52 -> 53 on 2026-12-08: Phase 1B Task 4 added src/Search/ShadowIndex.php.
		 *
		 * 53 -> 55 on 2026-12-08: Phase 1B Task 5 added src/Search/Backfill.php
		 * and src/Search/CompanyFieldNotice.php.
		 *
		 * 55 -> 57 on 2026-12-08: Phase 1B Task 6 added src/Search/Candidate.php
		 * and src/Search/OrderRepository.php.
		 *
		 * 57 -> 61 on 2026-12-08: Phase 1B Task 7 added src/Search/SortKey.php,
		 * MatchedOrder.php, ResultSorter.php and Cursor.php.
		 *
		 * 61 -> 62 on 2026-12-08: Phase 1B Task 8 added src/Search/SearchService.php.
		 *
		 * 62 -> 67 on 2026-12-12: Phase 1C added src/Security/MaskingPolicy.php,
		 * src/Security/AccessPolicy.php, src/Presentation/OrderListPresenter.php,
		 * src/Presentation/OrderDetailPresenter.php and
		 * src/Rest/OrderSearchController.php.
		 *
		 * 67 -> 71 on 2026-12-12: Phase 1D added src/Admin/AdminPage.php and the
		 * compiled admin UI bundle assets/admin/order-finder.js,
		 * assets/admin/order-finder.asset.php, assets/admin/order-finder.css.
		 *
		 * 71 -> 72 on 2026-12-19: the Phase 1B audit added
		 * src/Search/PhoneCountry.php (decision K-001: phone numbers take the
		 * order's or the store's country calling code).
		 *
		 * 72 -> 73 on 2026-12-23: the Phase 1D audit added
		 * src/Presentation/OrderAmount.php (order totals in the store's price
		 * format on both surfaces).
		 *
		 * 73 -> 96 on 2026-12-23: mhm/ui-core 0.9.0 -> 0.29.4. Its runtime trees
		 * gained 24 files (src/Kit, new src-react components, hooks and icons,
		 * assets/react/front.css) and lost KpiBox.jsx. Two further arrivals with
		 * no runtime path are carved out in .distignore.
		 *
		 * 96 -> 95 on 2026-12-24: src/.gitkeep removed; src/ has long had files.
		 *
		 * 95 -> 96 on 2026-12-24: src/Integration/AstProviders.php (carrier names
		 * from Advanced Shipment Tracking in the order drawer).
		 *
		 * 96 -> 97 on 2026-12-24: src/Admin/PrivacyPolicy.php (suggested text for
		 * the site's privacy policy).
		 *
		 * 97 -> 102 on 2026-12-24: languages/ - the template and the Turkish
		 * catalog (.po, .mo, .l10n.php, .json).
		 */
		self::assertCount(
			102,
			self::$entries,
			"The shipped surface changed. Run: php bin/build-release.php --list-shipped\n"
			. "Decide whether each new entry belongs in a release before updating this count."
		);
	}

	/**
	 * The plugin's own classes ship, and Composer's autoloader does not.
	 *
	 * This is the obligation Task 3 handed to Task 4. src/ is reachable only
	 * through the plugin's own lazy autoloader, because vendor/autoload.php and
	 * vendor/composer/ are not in the archive. The work tree cannot prove this:
	 * there, Composer's autoloader is still present and would mask the failure.
	 *
	 * Turns red if: an autoload section is added to composer.json and relied
	 * on, or .distignore starts shipping vendor/composer/.
	 */
	public function test_the_plugin_classes_ship_without_composers_autoloader(): void {
		self::assertContains( 'src/Seam.php', self::$entries );

		self::assertNotContains( 'vendor/autoload.php', self::$entries );
		self::assertSame(
			array(),
			array_values(
				array_filter(
					self::$entries,
					static fn( string $e ): bool => str_starts_with( $e, 'vendor/composer/' )
				)
			),
			'Composer runtime shipped; the autoload decision would be silently reversible.'
		);
	}

	/**
	 * The archive's own autoloader resolves the class, in the archive.
	 *
	 * Existence is not behaviour: the two assertions above prove src/Seam.php
	 * is present and Composer's autoloader is not, but neither proves the
	 * plugin can actually LOAD the class once installed. This boots the shipped
	 * plugin file in a separate PHP process, rooted in the extracted archive,
	 * with the handful of WordPress functions it touches stubbed - then fires
	 * plugins_loaded the way WordPress does and asks what resolved.
	 *
	 * 🔴 THE STUB MUST HONOUR HOOK ORDER, and the first version of it did not.
	 * With add_action() as an empty stub the probe failed, and the failure
	 * looked like a product bug: SlotRegistry not found. It was not. ui-core's
	 * register.php puts mhmuicore_boot() on plugins_loaded priority 0 - the
	 * SAME priority this plugin declares its slots at - so what actually orders
	 * them is registration order, and the plugin file requires register.php
	 * before adding its own action. A stub that drops hooks erases exactly the
	 * mechanism under test. Firing them in order measures it instead.
	 *
	 * Turns red if: the lazy autoloader is removed, its prefix drifts from the
	 * namespace, src/ stops shipping, or the declaration is registered BEFORE
	 * register.php is required (which would run it ahead of ui-core's boot and
	 * fatal on the missing SlotRegistry).
	 */
	public function test_the_shipped_tree_can_load_its_own_class(): void {
		$harness = <<<'PHP'
<?php
define( 'ABSPATH', __DIR__ );

$GLOBALS['hooks'] = array();

function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function register_deactivation_hook( $f, $cb ) {}
function register_activation_hook( $f, $cb ) {}
function add_filter( ...$a ) {}
function apply_filters( $h, $v, ...$a ) { return $v; }
function do_action( ...$a ) {}
function esc_html__( $s, $d = null ) { return $s; }
function esc_html( $s ) { return $s; }
function __( $s, $d = null ) { return $s; }

// Records in registration order within a priority, like WordPress.
function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][ $priority ][] = $cb;
}

function fire( $hook ) {
	if ( ! isset( $GLOBALS['hooks'][ $hook ] ) ) {
		return;
	}
	$by_priority = $GLOBALS['hooks'][ $hook ];
	ksort( $by_priority );
	foreach ( $by_priority as $callbacks ) {
		foreach ( $callbacks as $cb ) {
			$cb();
		}
	}
}

require __DIR__ . '/mhm-order-finder.php';

fire( 'plugins_loaded' );

echo class_exists( 'MHMOrderFinder\Seam' ) ? 'LOADED' : 'MISSING';
echo ':' . MHMOrderFinder\Seam::registry()->hook_name( 'register_search_fields' );
echo ':' . ( MHMOrderFinder\Seam::registry()->is_declared( 'register_search_fields' ) ? 'DECLARED' : 'UNDECLARED' );
PHP;

		$probe = self::$tree . '/zz-load-probe.php';
		file_put_contents( $probe, $harness );

		$lines = array();
		$code  = 0;
		exec( 'php ' . escapeshellarg( $probe ) . ' 2>&1', $lines, $code );
		unlink( $probe );

		$output = implode( "\n", $lines );

		self::assertSame( 0, $code, "The shipped tree could not boot:\n" . $output );
		self::assertStringContainsString( 'LOADED', $output );
		self::assertStringContainsString( 'mhmorderfinder_register_search_fields', $output );
		self::assertStringContainsString(
			'DECLARED',
			$output,
			'The archive booted but the seam never opened; ui-core did not boot before it.'
		);
	}

	/**
	 * Remove a directory tree.
	 *
	 * @param string $dir Path.
	 * @return void
	 */
	private static function rrmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		foreach ( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) as $entry ) {
			$path = $dir . '/' . $entry;

			if ( is_dir( $path ) && ! is_link( $path ) ) {
				self::rrmdir( $path );
				continue;
			}

			unlink( $path );
		}

		rmdir( $dir );
	}
}

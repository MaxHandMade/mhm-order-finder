<?php
/**
 * The free core carries no artificial limit, no licence code, no outbound HTTP.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests;

use MHMUiCore\Seam\PurityScanner;
use WP_UnitTestCase;
use ZipArchive;

/**
 * The purity claim is about what SHIPS, so it is measured against the archive.
 *
 * Two scans, not one, and the reason is a property of the scanner rather than a
 * preference. PurityScanner skips any path containing a "vendor" segment - a
 * deliberate choice, because scanning its own package would report the
 * scanner's licence vocabulary as findings. The consequence for a consumer is
 * easy to miss: mhm/ui-core ships INSIDE this plugin's archive, so a single
 * scan of the extracted tree would silently cover this plugin's three PHP files
 * and none of the dependency's forty.
 *
 * Measured 2026-09-06: ui-core has no purity gate of its own - not a composer
 * script, not a CI step. Its PurityScanner is a tool it offers CONSUMERS. So
 * "upstream already checks this" would have been a comfortable assumption and a
 * false one; the dependency's shipped code had never been scanned by anything
 * until this test scanned it.
 */
final class PurityGateTest extends WP_UnitTestCase {

	/**
	 * Extracted archive root.
	 *
	 * @var string
	 */
	private static $tree = '';

	/**
	 * Scanner instance.
	 *
	 * @var PurityScanner|null
	 */
	private static $scanner = null;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		$root = dirname( __DIR__ );
		$out  = sys_get_temp_dir() . '/mhmorderfinder-purity-' . getmypid();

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
			self::fail( 'No readable archive to scan.' );
		}
		$archive->extractTo( $out . '/tree' );
		$archive->close();

		self::$tree    = $out . '/tree/mhm-order-finder';
		self::$scanner = new PurityScanner();
	}

	public static function tear_down_after_class(): void {
		if ( '' !== self::$tree ) {
			self::rrmdir( dirname( dirname( self::$tree ) ) );
		}
		self::$tree    = '';
		self::$scanner = null;

		parent::tear_down_after_class();
	}

	/**
	 * The scanner proves its own blind spot before anything trusts its verdict.
	 *
	 * A scanner that waves the known-bad fixture through would call any tree
	 * clean. The coverage figure matters as much as the failure count: it is
	 * produced by RUNNING the fixtures, so it cannot describe a run that did
	 * not happen.
	 *
	 * Turns red if: a detection rule is broken upstream, or the fixture set is
	 * emptied - the two ways "clean" stops meaning anything.
	 */
	public function test_the_scanner_proves_its_own_blind_spot_first(): void {
		self::assertSame( array(), self::$scanner->self_test(), 'The purity scanner reports itself broken.' );

		$coverage = self::$scanner->self_test_coverage();

		self::assertNotEmpty( $coverage, 'No fixtures ran; a clean verdict would be vacuous.' );

		foreach ( $coverage as $language => $count ) {
			self::assertGreaterThan( 0, $count, "No {$language} fixture executed." );
		}
	}

	/**
	 * This plugin's own shipped code is pure.
	 *
	 * Turns red if: a licence check, an artificial limit or an outbound HTTP
	 * call enters src/ or the plugin file.
	 */
	public function test_the_shipped_plugin_code_is_pure(): void {
		$files = self::$scanner->scannable_files( self::$tree );

		self::assertNotEmpty( $files, 'Nothing was scanned; this assertion would be vacuous.' );

		$findings = self::$scanner->scan( self::$tree );

		self::assertSame(
			array(),
			$findings,
			"The shipped free core is not pure:\n" . self::describe( $findings )
		);
	}

	/**
	 * 🔴 The shipped DEPENDENCY is scanned too, as its own root.
	 *
	 * PurityScanner skips any path with a "vendor" segment, so the scan above
	 * never reaches ui-core even though ui-core ships inside the archive. Naming
	 * the package directory as the scan root is what gets past that: the skip
	 * test runs on paths relative to the root it was given.
	 *
	 * Turns red if: the dependency starts carrying licence code, a tier limit or
	 * an outbound call - and equally if this scan silently starts covering
	 * nothing, which the file count below is here to catch.
	 */
	public function test_the_shipped_dependency_is_scanned_and_pure(): void {
		$dir = self::$tree . '/vendor/mhm/ui-core';

		self::assertDirectoryExists( $dir, 'ui-core does not ship; the archive would be fatal.' );

		$files = self::$scanner->scannable_files( $dir );

		self::assertGreaterThan(
			20,
			count( $files ),
			'The dependency scan covered almost nothing; a clean verdict would be vacuous.'
		);

		$findings = self::$scanner->scan( $dir );

		self::assertSame(
			array(),
			$findings,
			"The shipped dependency is not pure:\n" . self::describe( $findings )
		);
	}

	/**
	 * Every shipped scannable file is covered by one of the two scans.
	 *
	 * The two roots are a workaround for a skip rule, and a workaround can drift
	 * out of alignment with what it works around. This reconciles: no shipped
	 * .php/.js/.jsx may fall between them.
	 *
	 * Turns red if: the archive grows a scannable file outside both roots - a
	 * second bundled dependency, say.
	 */
	public function test_no_shipped_scannable_file_falls_between_the_two_scans(): void {
		$covered = array_merge(
			self::$scanner->scannable_files( self::$tree ),
			self::$scanner->scannable_files( self::$tree . '/vendor/mhm/ui-core' )
		);

		$covered = array_map(
			static fn( string $path ): string => str_replace( '\\', '/', $path ),
			$covered
		);

		$shipped = array();

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::$tree, \FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			$path      = str_replace( '\\', '/', (string) $file->getPathname() );
			$extension = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );

			if ( in_array( $extension, array( 'php', 'js', 'jsx' ), true ) ) {
				$shipped[] = $path;
			}
		}

		self::assertNotEmpty( $shipped, 'No scannable files ship at all; this probe would be vacuous.' );

		$uncovered = array_values( array_diff( $shipped, $covered ) );

		self::assertSame(
			array(),
			$uncovered,
			"Shipped files no purity scan reaches:\n  " . implode( "\n  ", $uncovered )
		);
	}

	/**
	 * "Could not decide" is never reported as "clean".
	 *
	 * The scanner has a third answer for a place it could not read or could not
	 * resolve, and a purity run may only end on "clean". If unmeasurable entries
	 * ever appear here they are read and closed one by one, not averaged away.
	 *
	 * Turns red if: shipped code grows a shape the scanner cannot resolve - a
	 * dynamic call target, say - which is a review question, not a pass.
	 */
	public function test_unmeasurable_is_not_reported_as_clean(): void {
		$findings = array_merge(
			self::$scanner->scan( self::$tree ),
			self::$scanner->scan( self::$tree . '/vendor/mhm/ui-core' )
		);

		$undecided = array_values(
			array_filter(
				$findings,
				static fn( array $f ): bool => PurityScanner::CLASS_UNMEASURABLE === $f['class']
			)
		);

		self::assertSame(
			array(),
			$undecided,
			"The scanner could not decide about shipped code; read each line, do not average them away:\n"
			. self::describe( $undecided )
		);
	}

	/**
	 * Render findings for a failure message.
	 *
	 * @param array<int, array{class:string, file:string, line:int, name:string}> $findings Findings.
	 * @return string
	 */
	private static function describe( array $findings ): string {
		$lines = array();

		foreach ( $findings as $finding ) {
			$lines[] = sprintf(
				'  [%s] %s:%d  %s',
				$finding['class'],
				str_replace( self::$tree . '/', '', $finding['file'] ),
				$finding['line'],
				$finding['name']
			);
		}

		return implode( "\n", $lines );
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

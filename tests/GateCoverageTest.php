<?php
/**
 * Whether the gates actually read every PHP file that ships.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

namespace MHM\OrderFinder\Tests;

use WP_UnitTestCase;

/**
 * A green gate proves nothing until you know what it opened.
 *
 * The house standard records the case this file exists to prevent: in Rentiva,
 * vendor/mhm/ui-core shipped inside the release archive while phpcs.xml carried
 * a wildcard exclusion for the vendor directory, so no gate ever read a line of
 * it. The archive grew a body of code that no standard applied to, and every
 * gate stayed green - not by passing, but by never looking.
 *
 * Measured here 2026-09-06, before the fix: a file with `echo $_GET['x'];`
 * planted under vendor/mhm/ui-core and passed to phpcs BY NAME came back
 * `{"totals":{"errors":0},"files":{}}`. Zero findings and zero files. An
 * exclude-pattern applies to explicitly listed files too.
 *
 * So coverage is measured by reconciliation, never by configuration: the set of
 * shipped .php files against the set phpcs reports having processed. And the
 * reconciliation itself is checked with a planted defect, because a scanner
 * that reads nothing agrees with a scanner that reads everything clean.
 */
final class GateCoverageTest extends WP_UnitTestCase {

	/**
	 * Absolute path to the coverage checker.
	 *
	 * @var string
	 */
	private static $checker = '';

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		self::$checker = dirname( __DIR__ ) . '/bin/check-gate-coverage.php';
	}

	/**
	 * Run the coverage checker.
	 *
	 * @param array<int, string> $args Extra CLI arguments.
	 * @return array{code:int, out:string}
	 */
	private static function run_checker( array $args = array() ): array {
		$command = 'php ' . escapeshellarg( self::$checker );

		foreach ( $args as $arg ) {
			$command .= ' ' . escapeshellarg( $arg );
		}

		$lines = array();
		$code  = 0;
		exec( $command . ' 2>&1', $lines, $code );

		return array(
			'code' => $code,
			'out'  => implode( "\n", $lines ),
		);
	}

	/**
	 * Every shipped PHP file must be on a gate's path.
	 *
	 * Turns red if: a shipped file falls outside phpcs.xml's scope - which is
	 * what happens the moment a dependency starts shipping and nobody widens
	 * the gate, the exact Rentiva case.
	 */
	public function test_every_shipped_php_file_is_read_by_the_gate(): void {
		$result = self::run_checker();

		self::assertSame(
			0,
			$result['code'],
			"Shipped PHP exists that no gate reads:\n" . $result['out']
		);

		self::assertMatchesRegularExpression(
			'/^SCANNED: (\d+)$/m',
			$result['out'],
			'The checker must report how many files it reconciled.'
		);
	}

	/**
	 * The reported count must be the real shipped count, not a subset.
	 *
	 * Turns red if: the checker starts reconciling a narrower list than the
	 * builder ships - the failure mode where a gate is "green" over three files
	 * while thirty-one are released.
	 */
	public function test_the_reconciled_count_matches_what_the_builder_ships(): void {
		$root = dirname( __DIR__ );

		$lines = array();
		$code  = 0;
		exec( 'php ' . escapeshellarg( $root . '/bin/build-release.php' ) . ' --list-shipped 2>&1', $lines, $code );
		self::assertSame( 0, $code, implode( "\n", $lines ) );

		$shipped_php = count(
			array_filter(
				$lines,
				static fn( string $line ): bool => str_ends_with( $line, '.php' )
			)
		);

		self::assertGreaterThan( 0, $shipped_php, 'No PHP ships at all; this probe would be vacuous.' );

		$result = self::run_checker();
		self::assertSame( 1, preg_match( '/^SCANNED: (\d+)$/m', $result['out'], $matches ) );

		self::assertSame(
			$shipped_php,
			(int) $matches[1],
			'The gate reconciled a different number of files than the builder ships.'
		);
	}

	/**
	 * 🔴 The negative control: planted defects must be SEEN, every run.
	 *
	 * Without this the rest is theatre. "SCANNED: 31" is a claim the checker
	 * makes about itself; only a defect the gate actually reports proves phpcs
	 * read a byte. The checker plants two - one under this plugin's src/, one
	 * under the shipped dependency's - because the gate's scope is a list of
	 * paths and each entry can go blind alone. It removes them whatever happens.
	 *
	 * The probe lives in the CHECKER, not here, so it runs in CI on every push
	 * rather than only when someone runs the suite.
	 *
	 * Turns red if: the wildcard vendor exclusion comes back, a scope entry is
	 * dropped from phpcs.xml, or the security sniffs are excluded.
	 */
	public function test_the_gate_proves_it_sees_planted_defects(): void {
		$result = self::run_checker();

		self::assertSame(
			0,
			$result['code'],
			"The gate could not prove it reads the paths it claims:\n" . $result['out']
		);

		self::assertStringContainsString(
			'PROBE: seen 2/2 planted defects',
			$result['out'],
			'The gate did not report a finding for every planted $_GET echo.'
		);

		self::assertStringNotContainsString( 'PROBE: BLIND', $result['out'] );
	}

	/**
	 * The probes must leave nothing behind.
	 *
	 * A probe file left in the tree would ship, and would be an unescaped $_GET
	 * echo in a released plugin - the checker would have created the very
	 * defect it exists to find.
	 *
	 * Turns red if: the cleanup is skipped on any exit path.
	 */
	public function test_the_probes_leave_no_residue(): void {
		self::run_checker();

		$root = dirname( __DIR__ );

		self::assertFileDoesNotExist( $root . '/src/zz-gate-probe.php' );
		self::assertFileDoesNotExist( $root . '/vendor/mhm/ui-core/src/zz-gate-probe.php' );
	}

	/**
	 * 🔴 A stray probe must never be able to reach the archive.
	 *
	 * The checker deletes its probes on every normal exit path, but deletion is
	 * not a guarantee: SIGINT, SIGTERM, a CI timeout or a fatal during the phpcs
	 * run all skip it. What is left behind is a file containing
	 * `echo $_GET['x'];` inside a plugin directory served by a live site -
	 * reflected XSS, created by the tool whose whole purpose is finding that
	 * shape. Cleanup is therefore only the first defence; these are the others.
	 *
	 * Turns red if: the builder stops rejecting probe files by name.
	 */
	public function test_a_stray_probe_can_never_reach_the_archive(): void {
		$root  = dirname( __DIR__ );
		$stray = $root . '/src/zz-gate-probe.php';

		file_put_contents( $stray, "<?php\necho \$_GET['x'];\n" );

		try {
			$lines = array();
			$code  = 0;
			exec(
				'php ' . escapeshellarg( $root . '/bin/build-release.php' ) . ' --list-shipped 2>&1',
				$lines,
				$code
			);
		} finally {
			unlink( $stray );
		}

		self::assertNotSame(
			0,
			$code,
			"The builder happily shipped a leftover probe:\n" . implode( "\n", $lines )
		);

		self::assertStringContainsString(
			'zz-gate-probe.php',
			implode( "\n", $lines ),
			'The builder must name the file it refused.'
		);
	}

	/**
	 * A probe left behind must be inert, not exploitable.
	 *
	 * Even with the builder refusing and git ignoring it, a stray file still
	 * sits in a directory the web server serves. An ABSPATH guard makes a direct
	 * request return nothing while leaving the file exactly as offensive to
	 * phpcs - which is the whole point of planting it.
	 *
	 * Turns red if: the probe template loses its guard.
	 */
	public function test_a_stray_probe_is_inert_when_requested_directly(): void {
		/*
		 * This used to grep the checker's source for "ABSPATH" and for
		 * "register_shutdown_function". Both were claims about text, not
		 * behaviour, and an independent audit measured the second one false:
		 * the shutdown handler does NOT run on SIGINT or SIGTERM (exit 130 and
		 * 143 leave the probes on disk; the container has no pcntl either). The
		 * grep would have stayed green through that forever.
		 *
		 * So this asks the real question instead: run the planted template as a
		 * standalone script, the way a web request would, and see whether it
		 * produces anything. The guard's whole job is that it does not.
		 */
		$checker = dirname( __DIR__ ) . '/bin/check-gate-coverage.php';
		$source  = (string) file_get_contents( $checker );

		self::assertSame(
			1,
			preg_match( '/\$template\s*=\s*(".*?");\n/s', $source, $matches ),
			'Could not find the probe template; this test can no longer measure it.'
		);

		// The template is a double-quoted PHP string literal in the source.
		$template = eval( 'return ' . $matches[1] . ';' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test-only, reading our own literal.

		self::assertStringContainsString(
			"\$_GET['x']",
			$template,
			'The probe must still contain the defect, or the gate proves nothing.'
		);

		$stray = sys_get_temp_dir() . '/zz-stray-probe-' . getmypid() . '.php';
		file_put_contents( $stray, $template );

		$lines = array();
		$code  = 0;

		try {
			// No ABSPATH defined: exactly what a direct HTTP request looks like.
			exec( 'php ' . escapeshellarg( $stray ) . ' 2>&1', $lines, $code );
		} finally {
			unlink( $stray );
		}

		self::assertSame(
			array(),
			$lines,
			'A stray probe produced output when run without ABSPATH; it is not inert.'
		);
		self::assertSame( 0, $code );
	}

	/**
	 * Git must never be able to record a probe.
	 *
	 * Turns red if: the ignore rule is dropped, which is how a probe becomes a
	 * committed, then released, file.
	 */
	public function test_git_ignores_probe_files(): void {
		$ignore = (string) file_get_contents( dirname( __DIR__ ) . '/.gitignore' );

		self::assertStringContainsString( 'zz-gate-probe.php', $ignore );
	}

	/**
	 * An empty scan set must fail loudly, not report success.
	 *
	 * A checker handed nothing to scan and answering "0 problems" is the
	 * original defect wearing a different hat.
	 *
	 * Turns red if: the empty-set guard is removed.
	 */
	public function test_an_empty_scan_set_is_an_error_not_a_pass(): void {
		$result = self::run_checker( array( '--self-test-empty' ) );

		self::assertSame(
			2,
			$result['code'],
			'An empty scan set must exit 2; anything else lets a silent gate pass.'
		);
	}
}

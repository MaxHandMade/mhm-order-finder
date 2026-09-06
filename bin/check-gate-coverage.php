<?php
/**
 * Reconcile the shipped PHP surface against what the gate actually read.
 *
 * Usage:
 *   php bin/check-gate-coverage.php [--self-test-empty]
 *
 * Exit codes: 0 clean · 1 uncovered files · 2 empty scan set · 3 gate is blind.
 *
 * WHY THIS EXISTS
 *
 * phpcs.xml can be wrong in a way that reports success. An exclude-pattern wins
 * over an explicitly named file, so a gate can be handed a path and return
 * `{"totals":{"errors":0},"files":{}}` - zero findings because zero files were
 * opened. Measured in this plugin on 2026-09-06, and recorded in the house
 * standard as the Rentiva case, where vendor/mhm/ui-core shipped inside the
 * release archive and no gate read a line of it.
 *
 * So coverage is never inferred from configuration. It is reconciled: the set
 * of .php files the builder ships against the set phpcs REPORTS having
 * processed. And because a scanner that reads nothing agrees with a scanner
 * that reads everything clean, this script plants a known defect on every run
 * and refuses to report coverage unless the gate saw it.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$root    = dirname( __DIR__ );
$options = getopt( '', array( 'self-test-empty' ) );

/**
 * Fail with a message.
 *
 * @param string $message Text.
 * @param int    $code    Exit code.
 * @return never
 */
function mhmorderfinder_fail( string $message, int $code ) {
	fwrite( STDERR, $message . PHP_EOL );
	exit( $code );
}

/*
 * The empty-set path, exercised on demand.
 *
 * A checker handed nothing and answering "no problems" is the original defect
 * wearing a different hat, so the behaviour is a tested contract rather than a
 * comment. Running the real scan can never produce an empty set once the plugin
 * has a single PHP file, which is exactly why this branch needs its own switch.
 */
if ( array_key_exists( 'self-test-empty', $options ) ) {
	mhmorderfinder_fail( 'SCANNED: 0 - an empty scan set is not coverage.', 2 );
}

// ─── 1. What ships ───────────────────────────────────────────────────────────

$listing = array();
$code    = 0;
exec( 'php ' . escapeshellarg( $root . '/bin/build-release.php' ) . ' --list-shipped 2>&1', $listing, $code );

if ( 0 !== $code ) {
	mhmorderfinder_fail( "The builder failed:\n" . implode( "\n", $listing ), 1 );
}

$shipped = array_values(
	array_filter(
		$listing,
		static fn( string $line ): bool => str_ends_with( $line, '.php' )
	)
);

if ( array() === $shipped ) {
	mhmorderfinder_fail( 'SCANNED: 0 - the builder ships no PHP; nothing to reconcile.', 2 );
}

// ─── 2. Plant a known defect where the blindness was ─────────────────────────

/*
 * Two probes, not one. The gate's scope is a list of paths, and each entry can
 * go blind on its own: this plugin's src/ and the shipped dependency's src/ are
 * separate claims. A single probe in one of them would pass while the other
 * silently covered nothing.
 *
 * The defect is real: an unsanitised, unescaped $_GET echo trips both
 * WordPress.Security sniffs this ruleset never excludes.
 */
$probes = array(
	$root . '/src/zz-gate-probe.php',
	$root . '/vendor/mhm/ui-core/src/zz-gate-probe.php',
);

$planted = array();

/*
 * 🔴 FOUR DEFENCES, BECAUSE DELETION IS NOT A GUARANTEE.
 *
 * The unlink further down runs on every normal exit path. It does not run on
 * SIGINT, SIGTERM, a CI timeout, or a fatal inside the phpcs run - and what
 * would be left behind is `echo $_GET['x'];` sitting in a plugin directory that
 * a live site serves. Reflected XSS, created by the tool whose entire purpose
 * is to find that shape. So:
 *
 *   1. an ABSPATH guard, so a direct HTTP request to a stray probe does nothing
 *      while phpcs still sees the offending line;
 *   2. register_shutdown_function, which also fires on a fatal;
 *   3. .gitignore, so a stray probe can never be committed;
 *   4. the release builder REFUSES any file named like a probe.
 *
 * Reported by an independent audit, 2026-09-06. The cleanup below was the only
 * defence before it.
 */
$template = "<?php\ndeclare(strict_types=1);\n"
	. "// Planted by check-gate-coverage.php; removed before this script exits.\n"
	. "// The guard keeps a stray copy inert over HTTP; phpcs still reads the line below.\n"
	. "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n"
	. "echo \$_GET['x'];\n";

foreach ( $probes as $probe ) {
	if ( ! is_dir( dirname( $probe ) ) ) {
		continue;
	}

	if ( false === file_put_contents( $probe, $template ) ) {
		continue;
	}

	$planted[] = $probe;
}

$mhmorderfinder_sweep = static function () use ( &$planted ): void {
	foreach ( $planted as $probe ) {
		if ( file_exists( $probe ) ) {
			unlink( $probe );
		}
	}
};

/*
 * Fatals and normal exits.
 *
 * 📌 NOT signals. Measured 2026-09-06: a SIGINT during the phpcs run exits 130
 * and a SIGTERM exits 143, and in both cases the probes stay on disk - PHP does
 * not route signals through the shutdown handler, and this container has no
 * pcntl to install one. The best-effort block below covers environments that
 * do have it; where it does not, the remaining defences carry the risk, and
 * they were each measured: a stray probe is inert over HTTP (200, zero bytes),
 * git ignores it, and both the builder and this script refuse to proceed while
 * one exists.
 */
register_shutdown_function( $mhmorderfinder_sweep );

if ( function_exists( 'pcntl_async_signals' ) && function_exists( 'pcntl_signal' ) ) {
	pcntl_async_signals( true );

	foreach ( array( SIGINT, SIGTERM, SIGHUP ) as $mhmorderfinder_signal ) {
		pcntl_signal(
			$mhmorderfinder_signal,
			static function ( int $signal ) use ( $mhmorderfinder_sweep ): void {
				$mhmorderfinder_sweep();
				exit( 128 + $signal );
			}
		);
	}
}

if ( count( $planted ) !== count( $probes ) ) {
	foreach ( $planted as $probe ) {
		unlink( $probe );
	}

	mhmorderfinder_fail(
		'Could not plant every probe; the gate cannot prove it sees the paths it claims.',
		3
	);
}

// ─── 3. Run the gate with ITS OWN configuration ──────────────────────────────

/*
 * No file arguments. Handing phpcs a list would measure a command nobody runs:
 * the gate that matters is `composer phpcs`, whose scope comes from phpcs.xml.
 * Passing paths here would prove the paths are readable, not that the shipped
 * surface is inside the configured scope.
 */
$report = tempnam( sys_get_temp_dir(), 'gatecov' );

exec(
	'php ' . escapeshellarg( $root . '/vendor/bin/phpcs' )
	. ' --standard=' . escapeshellarg( $root . '/phpcs.xml' )
	. ' --report-json=' . escapeshellarg( $report )
	. ' > /dev/null 2>&1'
);

$json = json_decode( (string) file_get_contents( $report ), true );
unlink( $report );

foreach ( $planted as $probe ) {
	unlink( $probe );
}

if ( ! is_array( $json ) || ! isset( $json['files'] ) || ! is_array( $json['files'] ) ) {
	mhmorderfinder_fail( 'phpcs produced no readable JSON report.', 3 );
}

// ─── 4. Prove the gate SAW the planted defects ───────────────────────────────

$seen = 0;

foreach ( $probes as $probe ) {
	foreach ( $json['files'] as $path => $data ) {
		if ( basename( (string) $path ) !== 'zz-gate-probe.php' ) {
			continue;
		}
		if ( str_replace( '\\', '/', (string) $path ) !== str_replace( '\\', '/', $probe ) ) {
			continue;
		}
		if ( isset( $data['errors'] ) && $data['errors'] > 0 ) {
			++$seen;
		}
	}
}

if ( count( $probes ) !== $seen ) {
	mhmorderfinder_fail(
		sprintf(
			'PROBE: BLIND - the gate reported findings for %d of %d planted defects. '
			. 'It is not reading everything it claims; its "clean" verdict means nothing.',
			$seen,
			count( $probes )
		),
		3
	);
}

echo 'PROBE: seen ' . $seen . '/' . count( $probes ) . ' planted defects' . PHP_EOL;

// ─── 5. Reconcile ────────────────────────────────────────────────────────────

$processed = array();

foreach ( array_keys( $json['files'] ) as $path ) {
	$normalised = str_replace( '\\', '/', (string) $path );
	$prefix     = str_replace( '\\', '/', $root ) . '/';

	if ( str_starts_with( $normalised, $prefix ) ) {
		$processed[] = substr( $normalised, strlen( $prefix ) );
	}
}

$uncovered = array_values( array_diff( $shipped, $processed ) );

if ( array() !== $uncovered ) {
	fwrite( STDERR, 'UNCOVERED: ' . count( $uncovered ) . ' shipped PHP file(s) no gate reads:' . PHP_EOL );

	foreach ( $uncovered as $path ) {
		fwrite( STDERR, '  ' . $path . PHP_EOL );
	}

	fwrite( STDERR, 'Widen phpcs.xml, or stop shipping them.' . PHP_EOL );
	exit( 1 );
}

echo 'SCANNED: ' . count( $shipped ) . PHP_EOL;
exit( 0 );

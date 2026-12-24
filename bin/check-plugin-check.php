<?php
/**
 * Run WordPress.org's Plugin Check on the archive we would ship.
 *
 * Usage (needs a throwaway WordPress with Plugin Check active):
 *   php bin/check-plugin-check.php --wp=<WordPress root> [--zip=<archive>] [--wp-bin=<WP-CLI phar>]
 *
 * Exit codes: 0 clean · 1 findings · 2 could not measure. 2 is a failure too.
 *
 * WHAT IT DOES
 *
 *   1. Unpacks the archive as a plugin, so the scope is what ships and is not
 *      listed a second time here. Without --zip it builds the archive first.
 *   2. Copies the ZIP's vendor/ into a second plugin. Plugin Check skips every
 *      directory called "vendor" and has no switch to stop that, yet
 *      vendor/mhm/ui-core runs on the customer's site and a reviewer reads it.
 *   3. Plants the same defect in both and checks both. A run that does not
 *      report the defect did not look, whatever it printed: Plugin Check exits
 *      0 with findings, and a crash can look like an empty result.
 *
 * Errors and warnings both fail. There is no list of accepted warnings because
 * there is no warning left to accept (2026-12-24).
 *
 * @package MHMOrderFinder
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

const MHMORDERFINDER_PCP_SLUG  = 'mhm-order-finder';
const MHMORDERFINDER_PCP_COPY  = 'mhm-order-finder-dependencies';
const MHMORDERFINDER_PCP_PROBE = 'zz-gate-probe.php';

/**
 * Stop: there is no result to judge.
 *
 * @param string $message Text.
 * @return never
 */
function mhmorderfinder_pcp_unmeasured( string $message ) {
	fwrite( STDERR, 'NOT MEASURED: ' . $message . PHP_EOL );
	exit( 2 );
}

/**
 * Delete a directory this script created.
 *
 * @param string $dir Directory.
 */
function mhmorderfinder_pcp_remove( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}

	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $items as $item ) {
		$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
	}

	rmdir( $dir );
}

$options = getopt( '', array( 'wp:', 'wp-bin:', 'zip:' ) );
$wp      = rtrim( (string) ( $options['wp'] ?? '' ), '/' );
$wp_bin  = (string) ( $options['wp-bin'] ?? trim( (string) shell_exec( 'command -v wp' ) ) );
$plugins = $wp . '/wp-content/plugins';

if ( '' === $wp || ! is_file( $wp . '/wp-load.php' ) ) {
	mhmorderfinder_pcp_unmeasured( 'pass --wp=<root of a throwaway WordPress>.' );
}
if ( ! is_file( $wp_bin ) ) {
	mhmorderfinder_pcp_unmeasured( 'WP-CLI not found; pass --wp-bin=<path>.' );
}
if ( ! is_file( $plugins . '/plugin-check/plugin.php' ) ) {
	mhmorderfinder_pcp_unmeasured( "Plugin Check is not installed in {$plugins}." );
}

// ─── 1. Stage ────────────────────────────────────────────────────────────────

$staged = array(
	MHMORDERFINDER_PCP_SLUG => $plugins . '/' . MHMORDERFINDER_PCP_SLUG,
	MHMORDERFINDER_PCP_COPY => $plugins . '/' . MHMORDERFINDER_PCP_COPY,
);

foreach ( $staged as $dir ) {
	// On a development site this is the working copy.
	if ( file_exists( $dir ) ) {
		mhmorderfinder_pcp_unmeasured( "{$dir} already exists and will not be replaced." );
	}
}

$work = sys_get_temp_dir() . '/mhmorderfinder-pcp-' . getmypid();

if ( ! mkdir( $work ) ) {
	mhmorderfinder_pcp_unmeasured( "cannot create {$work}." );
}

register_shutdown_function(
	static function () use ( $staged, $work ): void {
		foreach ( array_merge( $staged, array( $work ) ) as $dir ) {
			mhmorderfinder_pcp_remove( $dir );
		}
	}
);

$archive = (string) ( $options['zip'] ?? '' );

if ( '' === $archive ) {
	$archive = $work . '/plugin.zip';
	$built   = array();
	$code    = 0;
	exec(
		escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/build-release.php' )
		. ' --output ' . escapeshellarg( $archive ) . ' 2>&1',
		$built,
		$code
	);

	if ( 0 !== $code ) {
		mhmorderfinder_pcp_unmeasured( "the builder failed:\n" . implode( "\n", $built ) );
	}
}

$zip = new ZipArchive();

if ( true !== $zip->open( $archive ) || ! $zip->extractTo( $plugins ) ) {
	mhmorderfinder_pcp_unmeasured( "cannot unpack the archive into {$plugins}." );
}

$prefix     = MHMORDERFINDER_PCP_SLUG . '/vendor/';
$dependency = 0;

for ( $i = 0; $i < $zip->numFiles; $i++ ) {
	$name = (string) $zip->getNameIndex( $i );

	if ( ! str_starts_with( $name, $prefix ) ) {
		continue;
	}

	$target = $staged[ MHMORDERFINDER_PCP_COPY ] . '/' . substr( $name, strlen( $prefix ) );

	if ( ! is_dir( dirname( $target ) ) ) {
		mkdir( dirname( $target ), 0777, true );
	}
	if ( ! copy( $plugins . '/' . $name, $target ) ) {
		mhmorderfinder_pcp_unmeasured( "cannot copy {$name}." );
	}

	++$dependency;
}

$files = $zip->numFiles;
$zip->close();

if ( 0 === $dependency ) {
	mhmorderfinder_pcp_unmeasured( 'the archive holds no vendor/ file; the plugin cannot run without it.' );
}

file_put_contents(
	$staged[ MHMORDERFINDER_PCP_COPY ] . '/' . MHMORDERFINDER_PCP_COPY . '.php',
	"<?php\n/**\n * Plugin Name: Shipped dependencies of MHM Order Finder\n */\n"
);

foreach ( $staged as $dir ) {
	file_put_contents(
		$dir . '/' . MHMORDERFINDER_PCP_PROBE,
		"<?php\n// Planted by bin/check-plugin-check.php in a throwaway copy.\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\necho \$_GET['x'];\n"
	);
}

// ─── 2. Run both at once ─────────────────────────────────────────────────────

$runs = array();

foreach ( array_keys( $staged ) as $slug ) {
	$pipes = array();
	// To files: a pipe nobody reads fills up and blocks the run.
	$process = proc_open(
		// At PHP's default 128 MB the run dies half way.
		array( PHP_BINARY, '-d', 'memory_limit=1024M', $wp_bin, 'plugin', 'check', $slug, '--format=strict-json', '--fields=file,line,type,code,message', '--path=' . $wp, '--allow-root' ),
		array(
			1 => array( 'file', "{$work}/{$slug}.out", 'w' ),
			2 => array( 'file', "{$work}/{$slug}.err", 'w' ),
		),
		$pipes
	);

	if ( ! is_resource( $process ) ) {
		mhmorderfinder_pcp_unmeasured( 'could not start WP-CLI.' );
	}

	$runs[ $slug ] = $process;
}

// Both must end before anything can exit: the shutdown handler deletes their files.
array_map( 'proc_close', $runs );

// ─── 3. Judge ────────────────────────────────────────────────────────────────

$findings = array();

foreach ( array_keys( $staged ) as $slug ) {
	$output = (string) file_get_contents( "{$work}/{$slug}.out" );
	$rows   = json_decode( $output, true );

	if ( ! is_array( $rows ) ) {
		mhmorderfinder_pcp_unmeasured(
			"Plugin Check gave no findings list for {$slug}, not even the planted defect:\n"
			. substr( $output . file_get_contents( "{$work}/{$slug}.err" ), 0, 2000 )
		);
	}

	$seen = false;

	foreach ( $rows as $row ) {
		$file = (string) ( $row['file'] ?? '' );

		if ( MHMORDERFINDER_PCP_PROBE === $file ) {
			$seen = $seen || str_contains( (string) ( $row['code'] ?? '' ), 'EscapeOutput' );
			continue;
		}

		if ( MHMORDERFINDER_PCP_COPY === $slug ) {
			// Packages live in directories. At the top there is only the header
			// file made up above and the readme it does not have.
			if ( ! str_contains( $file, '/' ) ) {
				continue;
			}

			$file = 'vendor/' . $file;
		}

		$findings[] = sprintf(
			'%s:%d %s %s - %s',
			$file,
			$row['line'] ?? 0,
			$row['type'] ?? '?',
			$row['code'] ?? '?',
			html_entity_decode( (string) ( $row['message'] ?? '' ), ENT_QUOTES )
		);
	}

	if ( ! $seen ) {
		mhmorderfinder_pcp_unmeasured( "the planted defect in {$slug} was not reported; the run is blind." );
	}
}

$header  = (string) file_get_contents( $plugins . '/plugin-check/plugin.php' );
$version = 1 === preg_match( '/^\s*\*\s*Version:\s*(\S+)/mi', $header, $match ) ? $match[1] : '?';

printf( "Plugin Check %s: %d shipped files, %d of them also checked outside vendor/, planted defects seen 2/2.\n", $version, $files, $dependency );

if ( array() !== $findings ) {
	fwrite( STDERR, 'FINDINGS: ' . count( $findings ) . PHP_EOL . '  ' . implode( PHP_EOL . '  ', $findings ) . PHP_EOL );
	exit( 1 );
}

echo 'CLEAN' . PHP_EOL;
exit( 0 );

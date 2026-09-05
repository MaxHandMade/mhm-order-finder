<?php
/**
 * Build the distributable plugin archive.
 *
 * Usage:
 *   php bin/build-release.php [--output <path>] [--list-shipped]
 *
 * WHY PHP AND NOT THE HOUSE'S PYTHON BUILDER
 *
 * The house pattern is bin/build-release.py, run in a python:3-slim container.
 * That works when a human drives the build, but this plugin's shipped-surface
 * test measures the archive from INSIDE the WordPress container, where there is
 * no python and no docker socket. A test that cannot build the archive can only
 * measure one that happens to be lying around - and would skip, silently, on
 * the day it mattered. Porting the builder to PHP puts the thing being measured
 * and the thing doing the measuring in the same process. PHP is present in both
 * the test container and CI; python is guaranteed in neither.
 *
 * The .distignore semantics below are a faithful port of the python builder's,
 * including the pruning behaviour that makes a bare "vendor" line silently
 * disable every negation under it.
 *
 * The archive is still produced on Linux, inside a container - the actual
 * requirement behind the house rule, which exists because Windows zip tools
 * write backslash separators that WordPress cannot extract.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

const SLUG = 'mhm-order-finder';

$root = dirname( __DIR__ );

$options       = getopt( '', array( 'output:', 'list-shipped' ) );
$list_only     = array_key_exists( 'list-shipped', $options );
$output        = isset( $options['output'] ) ? (string) $options['output'] : '';
$distignore    = $root . '/.distignore';
$plugin_file   = $root . '/' . SLUG . '.php';

if ( ! is_readable( $distignore ) ) {
	fwrite( STDERR, "No .distignore at {$distignore}\n" );
	exit( 1 );
}

/**
 * Read .distignore into ordered [negate, pattern] pairs.
 *
 * @param string $path Absolute path to .distignore.
 * @return list<array{0:bool,1:string}>
 */
function mhmorderfinder_load_distignore( string $path ): array {
	$patterns = array();

	foreach ( (array) file( $path, FILE_IGNORE_NEW_LINES ) as $line ) {
		$line = trim( (string) $line );

		if ( '' === $line || str_starts_with( $line, '#' ) ) {
			continue;
		}

		$negate = str_starts_with( $line, '!' );
		$body   = $negate ? substr( $line, 1 ) : $line;
		$body   = rtrim( $body, '/' );

		if ( '' === $body ) {
			continue;
		}

		$patterns[] = array( $negate, $body );
	}

	return $patterns;
}

/**
 * Whether one pattern matches one relative path.
 *
 * A pattern matches when it equals the path, is a parent directory of it, or
 * globs it. A leading "/" anchors to the plugin root; without one, a bare name
 * matches on ANY path component - which is why ".git" catches nested copies and
 * why "README.md" would also catch a dependency's README.
 *
 * fnmatch's "*" also spans "/", so "/vendor/*" matches every descendant of
 * vendor/ - that is what lets a later "!/vendor/mhm" negation re-include one
 * subtree.
 *
 * @param string $rel Relative POSIX path.
 * @param string $pat Pattern with any "!" already stripped.
 * @return bool
 */
function mhmorderfinder_pattern_matches( string $rel, string $pat ): bool {
	if ( str_starts_with( $pat, '/' ) ) {
		$anchored = ltrim( $pat, '/' );

		if ( $rel === $anchored ) {
			return true;
		}
		if ( str_starts_with( $rel, $anchored . '/' ) ) {
			return true;
		}

		return fnmatch( $anchored, $rel );
	}

	if ( fnmatch( $pat, $rel ) ) {
		return true;
	}
	if ( str_starts_with( $rel, $pat . '/' ) ) {
		return true;
	}

	// Bare name: match on any path component.
	return in_array( $pat, explode( '/', $rel ), true );
}

/**
 * Whether a path is excluded, honouring last-match-wins.
 *
 * @param string                          $rel      Relative POSIX path.
 * @param list<array{0:bool,1:string}>    $patterns Ordered patterns.
 * @return bool
 */
function mhmorderfinder_is_excluded( string $rel, array $patterns ): bool {
	$excluded = false;

	foreach ( $patterns as $pattern ) {
		if ( mhmorderfinder_pattern_matches( $rel, $pattern[1] ) ) {
			$excluded = ! $pattern[0];
		}
	}

	return $excluded;
}

/**
 * Every shipped path, relative to the plugin root.
 *
 * Directories are tested before descending, exactly like the python builder's
 * os.walk pruning - so an excluded directory is never entered and nothing under
 * it is evaluated.
 *
 * @param string                       $dir      Absolute directory.
 * @param string                       $rel_dir  Relative prefix ('' at root).
 * @param list<array{0:bool,1:string}> $patterns Ordered patterns.
 * @return list<string>
 */
function mhmorderfinder_collect( string $dir, string $rel_dir, array $patterns ): array {
	$found = array();

	foreach ( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) as $entry ) {
		$path = $dir . '/' . $entry;
		$rel  = '' === $rel_dir ? (string) $entry : $rel_dir . '/' . $entry;

		if ( mhmorderfinder_is_excluded( $rel, $patterns ) ) {
			continue;
		}

		if ( is_dir( $path ) && ! is_link( $path ) ) {
			$found = array_merge( $found, mhmorderfinder_collect( $path, $rel, $patterns ) );
			continue;
		}

		$found[] = $rel;
	}

	return $found;
}

$patterns = mhmorderfinder_load_distignore( $distignore );
$shipped  = mhmorderfinder_collect( $root, '', $patterns );
sort( $shipped );

if ( array() === $shipped ) {
	fwrite( STDERR, "Staged nothing. Refusing to write an empty archive.\n" );
	exit( 1 );
}

/*
 * The archive must be installable, and a plugin whose loader is missing is
 * not. This is a build-time gate rather than a test assertion because an
 * archive this broken should never reach the filesystem to be measured.
 */
$must_ship = array(
	SLUG . '.php',
	'src/Seam.php',
	'vendor/mhm/ui-core/register.php',
	'vendor/mhm/ui-core/bootstrap.php',
);

foreach ( $must_ship as $required ) {
	if ( ! in_array( $required, $shipped, true ) ) {
		fwrite( STDERR, "REFUSING: {$required} is not in the archive; the plugin would fatal.\n" );
		exit( 1 );
	}
}

if ( $list_only ) {
	foreach ( $shipped as $rel ) {
		echo $rel . PHP_EOL;
	}

	echo 'SHIPPED: ' . count( $shipped ) . PHP_EOL;
	exit( 0 );
}

$version = '0.0.0';
$header  = (string) file_get_contents( $plugin_file );

if ( 1 === preg_match( '/^\s*\*\s*Version:\s*(\S+)/mi', $header, $matches ) ) {
	$version = $matches[1];
}

if ( '' === $output ) {
	$output = $root . '/build/' . SLUG . '-' . $version . '.zip';
}

$dir = dirname( $output );
if ( ! is_dir( $dir ) && ! mkdir( $dir, 0777, true ) && ! is_dir( $dir ) ) {
	fwrite( STDERR, "Could not create {$dir}\n" );
	exit( 1 );
}

if ( file_exists( $output ) ) {
	unlink( $output );
}

$zip = new ZipArchive();

if ( true !== $zip->open( $output, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "Could not open {$output} for writing\n" );
	exit( 1 );
}

/*
 * Everything nests under the slug directory: WordPress installs an archive by
 * unpacking it into wp-content/plugins/, so a flat archive scatters files
 * across every other plugin.
 */
foreach ( $shipped as $rel ) {
	$zip->addFile( $root . '/' . $rel, SLUG . '/' . $rel );
}

$zip->close();

echo 'SHIPPED: ' . count( $shipped ) . PHP_EOL;
echo 'ARCHIVE: ' . $output . PHP_EOL;
exit( 0 );

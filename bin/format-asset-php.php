<?php
/**
 * Normalize the @wordpress/scripts generated .asset.php manifest to WPCS and
 * declare(strict_types=1) so every shipped PHP file passes phpcs + gate-coverage.
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$asset_path = dirname( __DIR__ ) . '/assets/admin/order-finder.asset.php';

if ( ! is_readable( $asset_path ) ) {
	fwrite( STDERR, "Missing generated asset manifest: {$asset_path}\n" );
	exit( 1 );
}

$manifest = include $asset_path;

if ( ! is_array( $manifest ) ) {
	fwrite( STDERR, "Invalid generated asset manifest: {$asset_path}\n" );
	exit( 1 );
}

// No fallback values: an empty dependency list or a constant version would ship
// a screen that does not start, or one that browsers never refetch.
if ( empty( $manifest['dependencies'] ) || ! is_array( $manifest['dependencies'] ) || empty( $manifest['version'] ) || ! is_string( $manifest['version'] ) ) {
	fwrite( STDERR, "Incomplete generated asset manifest: {$asset_path}\n" );
	exit( 1 );
}

$deps    = $manifest['dependencies'];
$version = $manifest['version'];

$dep_lines = array();
foreach ( $deps as $dep ) {
	if ( is_string( $dep ) && '' !== $dep ) {
		$dep_lines[] = "\t\t'" . addslashes( $dep ) . "',";
	}
}

$deps_block = array() === $dep_lines
	? 'array()'
	: "array(\n" . implode( "\n", $dep_lines ) . "\n\t)";

$formatted = "<?php\n"
	. "/**\n"
	. " * Generated asset dependency manifest for the Order Finder React screen.\n"
	. " *\n"
	. " * @package MHM\\OrderFinder\n"
	. " */\n\n"
	. "declare(strict_types=1);\n\n"
	. "return array(\n"
	. "\t'dependencies' => {$deps_block},\n"
	. "\t'version'      => '" . addslashes( $version ) . "',\n"
	. ");\n";

if ( false === file_put_contents( $asset_path, $formatted ) ) {
	fwrite( STDERR, "Could not write {$asset_path}\n" );
	exit( 1 );
}

echo "Formatted {$asset_path}\n";

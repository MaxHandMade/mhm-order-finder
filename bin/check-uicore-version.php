<?php
/**
 * The registered ui-core literal must equal the package in our own vendor/.
 *
 * ui-core is version-arbitrated: every plugin bundling it registers a version
 * string, and the highest one boots for the whole site. The string cannot be
 * read from the package at registration time -- that happens before any
 * bootstrap loads -- so it is written by hand in the plugin file, and a
 * hand-written version literal drifts the first time the dependency is updated.
 *
 * Under-reporting hands the site to an older sibling's copy. Over-reporting
 * hands it to a copy that lacks whatever the higher number promised. Neither
 * failure is visible on a site running this plugin alone, which is exactly why
 * it needs a gate rather than a code review.
 *
 * Exit 0 when they agree, 1 when they drift, 2 when the measurement could not
 * be made at all -- a gate that cannot look must not answer "clean".
 *
 * @package MHM\OrderFinder
 */

declare(strict_types=1);

$mhmorderfinder_root   = dirname( __DIR__ );
$mhmorderfinder_plugin = $mhmorderfinder_root . '/mhm-order-finder.php';
$mhmorderfinder_boot   = $mhmorderfinder_root . '/vendor/mhm/ui-core/bootstrap.php';

foreach ( array( $mhmorderfinder_plugin, $mhmorderfinder_boot ) as $mhmorderfinder_file ) {
	if ( ! is_readable( $mhmorderfinder_file ) ) {
		fwrite( STDERR, "MEASURE-FAILED: cannot read {$mhmorderfinder_file}\n" );
		exit( 2 );
	}
}

$mhmorderfinder_declared = array();
if ( 1 !== preg_match(
	"/define\(\s*'MHMUICORE_VERSION',\s*'([^']+)'\s*\)/",
	(string) file_get_contents( $mhmorderfinder_boot ),
	$mhmorderfinder_declared
) ) {
	fwrite( STDERR, "MEASURE-FAILED: MHMUICORE_VERSION not found in the installed package\n" );
	exit( 2 );
}

$mhmorderfinder_registered = array();
if ( 1 !== preg_match(
	"/mhmuicore_register\(\s*'([^']+)'/",
	(string) file_get_contents( $mhmorderfinder_plugin ),
	$mhmorderfinder_registered
) ) {
	fwrite( STDERR, "MEASURE-FAILED: no mhmuicore_register() call found in the plugin file\n" );
	exit( 2 );
}

if ( $mhmorderfinder_declared[1] !== $mhmorderfinder_registered[1] ) {
	fwrite(
		STDERR,
		sprintf(
			"DRIFT: the plugin registers '%s' but vendor/mhm/ui-core is '%s'.\n",
			$mhmorderfinder_registered[1],
			$mhmorderfinder_declared[1]
		)
	);
	exit( 1 );
}

echo "CHECKED: ui-core literal '{$mhmorderfinder_declared[1]}' matches the installed package.\n";
exit( 0 );

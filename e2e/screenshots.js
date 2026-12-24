/*
 * Take the WordPress.org screenshots from the shop e2e/setup.sh serves.
 *
 *   E2E_PASSWORD=… node e2e/screenshots.js
 *
 * One file per line of "== Screenshots ==" in readme.txt, in that order. The
 * customers are the invented ones from e2e/seed.php.
 */
const path = require( 'path' );
const { chromium } = require( '@playwright/test' );

const base = process.env.E2E_URL || 'http://localhost:8899';
const file = ( n ) => path.join( __dirname, '..', '.wordpress-org', `screenshot-${ n }.png` );

( async () => {
	const browser = await chromium.launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 720 }, deviceScaleFactor: 2 } );

	await page.goto( `${ base }/wp-login.php` );
	await page.locator( '#user_login' ).fill( 'e2e_manager' );
	await page.locator( '#user_pass' ).fill( process.env.E2E_PASSWORD );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin/, { waitUntil: 'commit' } );
	await page.goto( `${ base }/wp-admin/admin.php?page=mhm-order-finder` );

	const search = async ( term, rows ) => {
		await page.getByRole( 'searchbox', { name: 'Search term' } ).fill( term );
		await page.waitForFunction(
			( count ) => count === document.querySelectorAll( '.mhmof-table tbody tr' ).length,
			rows
		);
	};

	await search( 'yılmaz', 3 );
	await page.screenshot( { path: file( 1 ) } );

	await search( '+90 532 123 45 67', 1 );
	await page.getByRole( 'button', { name: /^View details for order #/ } ).click();
	await page.getByRole( 'button', { name: 'Copy phone' } ).waitFor();
	await page.waitForTimeout( 400 );
	await page.screenshot( { path: file( 2 ) } );
	await page.keyboard.press( 'Escape' );

	await search( '2210098765432', 1 );
	await page.screenshot( { path: file( 3 ) } );

	await browser.close();
} )();

const { test } = require( '@playwright/test' );

/*
 * Each user signs in once and the tests share the session. WordPress keeps all
 * sessions of a user in one row: two tests signing in as the same user at the
 * same moment overwrite each other, and one of them is signed out again.
 */
for ( const login of [ 'e2e_manager', 'e2e_editor' ] ) {
	test( `sign in as ${ login }`, async ( { page } ) => {
		await page.goto( '/wp-login.php' );
		await page.locator( '#user_login' ).fill( login );
		await page.locator( '#user_pass' ).fill( process.env.E2E_PASSWORD );
		await page.locator( '#wp-submit' ).click();
		await page.waitForURL( /wp-admin/ );
		await page.context().storageState( { path: `test-results/${ login }.json` } );
	} );
}

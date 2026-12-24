const { test, expect } = require( '@playwright/test' );
const { AxeBuilder } = require( '@axe-core/playwright' );

const SCREEN = '/wp-admin/admin.php?page=mhm-order-finder';

// Seeded by e2e/seed.php. The number is typed in another spelling than the
// customer wrote it, which is how it reaches the shop in practice.
const CUSTOMER = {
	name: 'Ayşe Yılmaz',
	phone: '0532 123 45 67',
	typed: '+90 532 1234567',
	email: 'ayse.yilmaz@example.com',
	street: 'Bağdat Caddesi 12',
	tracking: '104512345678',
};

const SECRETS = [ CUSTOMER.phone, CUSTOMER.email, CUSTOMER.street, CUSTOMER.tracking ];

const signedInAs = ( login ) => ( { storageState: `test-results/${ login }.json` } );
test.use( signedInAs( 'e2e_manager' ) );

const app = ( page ) => page.locator( '#mhmorderfinder-app' );
const searchBox = ( page ) => page.getByRole( 'searchbox', { name: 'Search term' } );

/** Errors the screen itself causes. Read the list at the end of the test. */
function watchForErrors( page ) {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	page.on( 'console', ( message ) => {
		if ( 'error' === message.type() ) {
			errors.push( message.text() );
		}
	} );
	return errors;
}

async function expectNoSecrets( page ) {
	const html = await app( page ).innerHTML();
	for ( const secret of SECRETS ) {
		expect( html ).not.toContain( secret );
	}
}

async function expectAccessible( page ) {
	const { violations, passes } = await new AxeBuilder( { page } )
		.include( '#mhmorderfinder-app' )
		.analyze();
	const serious = violations
		.filter( ( { impact } ) => [ 'serious', 'critical' ].includes( impact ) )
		.map( ( { id, nodes } ) => `${ id }: ${ nodes.map( ( node ) => node.html ).join( ' | ' ) }` );

	// A scan that matched nothing reports no violations either.
	expect( passes.length ).toBeGreaterThan( 5 );
	expect( serious ).toEqual( [] );
}

/** Ask the REST API as the signed-in user, the way the screen does. */
function askRest( page, route, body ) {
	return page.evaluate(
		async ( [ path, data ] ) => {
			const nonce = await ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
			const response = await fetch( `/index.php?rest_route=${ path }`, {
				method: data ? 'POST' : 'GET',
				headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
				body: data ? JSON.stringify( data ) : undefined,
			} );
			return { status: response.status, body: await response.json() };
		},
		[ route, body ]
	);
}

test( 'a manager finds an order by phone and the full number stays in the drawer', async ( { page } ) => {
	const errors = watchForErrors( page );
	await page.goto( SCREEN );

	await searchBox( page ).fill( CUSTOMER.typed );
	const details = page.getByRole( 'button', { name: /^View details for order #/ } );
	await expect( details ).toHaveCount( 1 );
	await expect( page.getByRole( 'cell', { name: CUSTOMER.name } ) ).toBeVisible();
	await expect( app( page ) ).toContainText( '•••• 4567' );
	await expectNoSecrets( page );
	await expectAccessible( page );

	await details.click();
	const drawer = page.getByRole( 'dialog' );
	await expect( drawer ).toContainText( CUSTOMER.phone );
	await expect( drawer ).toContainText( CUSTOMER.email );
	await expect( drawer ).toContainText( CUSTOMER.street );
	await expect( drawer ).toContainText( CUSTOMER.tracking );
	await expectAccessible( page );

	await page.keyboard.press( 'Escape' );
	await expect( drawer ).toHaveCount( 0 );
	await expect( details ).toBeFocused();
	await expectNoSecrets( page );

	// The order opens beside the search: Back could not bring the results back.
	const opened = page.waitForEvent( 'popup' );
	await app( page ).getByRole( 'link', { name: /^Open in WooCommerce/ } ).click();
	await expect( ( await opened ).getByRole( 'heading', { name: /order/i } ).first() ).toBeVisible();
	await expect( details ).toHaveCount( 1 );
	expect( errors ).toEqual( [] );
} );

test( 'a term nothing matches says so', async ( { page } ) => {
	const errors = watchForErrors( page );
	await page.goto( SCREEN );

	await searchBox( page ).fill( 'nobody-by-this-name' );
	await expect( page.locator( '.mhmof-empty' ) ).toContainText( 'No matching orders found.' );
	await expect( page.getByRole( 'table' ) ).toHaveCount( 0 );
	await expectAccessible( page );
	expect( errors ).toEqual( [] );
} );

test( 'the whole flow works from the keyboard', async ( { page } ) => {
	await page.goto( SCREEN );

	const tabUntil = async ( locator, limit ) => {
		for ( let i = 0; i < limit; i++ ) {
			await page.keyboard.press( 'Tab' );
			if ( await locator.evaluate( ( node ) => node === document.activeElement ) ) {
				return;
			}
		}
		throw new Error( `Not reached in ${ limit } Tab presses: ${ locator }` );
	};

	// The way past the admin menu is some 60 Tab presses.
	await expect( searchBox( page ) ).toBeFocused();
	await page.keyboard.type( CUSTOMER.typed );
	await page.keyboard.press( 'Enter' );

	const details = page.getByRole( 'button', { name: /^View details for order #/ } );
	await expect( details ).toHaveCount( 1 );
	await tabUntil( details, 5 );
	await page.keyboard.press( 'Enter' );

	const drawer = page.getByRole( 'dialog' );
	const copyPhone = drawer.getByRole( 'button', { name: 'Copy phone' } );
	await expect( copyPhone ).toBeVisible();
	await tabUntil( copyPhone, 5 );
	await page.keyboard.press( 'Enter' );
	await expect( drawer.getByRole( 'status' ) ).toHaveText( 'Phone number copied to clipboard.' );
	expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toBe( CUSTOMER.phone );

	// Tab goes round inside the drawer and never reaches the page behind it.
	for ( let i = 0; i < 12; i++ ) {
		await page.keyboard.press( 'Tab' );
		expect( await drawer.evaluate( ( node ) => node.contains( document.activeElement ) ) ).toBe( true );
	}

	await page.keyboard.press( 'Escape' );
	await expect( drawer ).toHaveCount( 0 );
	await expect( details ).toBeFocused();
} );

test( 'a user without order access gets neither the screen nor the data', async ( { page, browser } ) => {
	const search = [ '/mhm-order-finder/v1/orders/search', { term: CUSTOMER.typed } ];

	// The same calls as a manager first. Without this, a wrong route or nonce
	// would look like a refusal.
	await page.goto( SCREEN );
	const allowed = await askRest( page, ...search );
	expect( allowed.status ).toBe( 200 );
	expect( allowed.body.rows ).toHaveLength( 1 );
	const detail = `/mhm-order-finder/v1/orders/${ allowed.body.rows[ 0 ].id }`;
	expect( ( await askRest( page, detail ) ).status ).toBe( 200 );

	const context = await browser.newContext( signedInAs( 'e2e_editor' ) );
	const editor = await context.newPage();
	expect( ( await editor.goto( SCREEN ) ).status() ).toBe( 403 );
	await expect( app( editor ) ).toHaveCount( 0 );

	expect( ( await editor.goto( '/wp-admin/profile.php' ) ).status() ).toBe( 200 );
	await expect( editor.locator( '#adminmenu a[href*="mhm-order-finder"]' ) ).toHaveCount( 0 );
	expect( ( await askRest( editor, ...search ) ).status ).toBe( 403 );
	expect( ( await askRest( editor, detail ) ).status ).toBe( 403 );
	await context.close();
} );

test( 'the search term never appears in a URL', async ( { page } ) => {
	await page.goto( SCREEN );

	const requests = [];
	page.on( 'request', ( request ) => requests.push( request ) );

	for ( const term of [ CUSTOMER.typed, CUSTOMER.email, 'Bagdat' ] ) {
		await searchBox( page ).fill( term );
		await page.getByRole( 'button', { name: 'Search', exact: true } ).click();
		await expect( page.getByRole( 'button', { name: /^View details for order #/ } ) ).toHaveCount( 1 );

		const needles = [ term, encodeURIComponent( term ), encodeURIComponent( term ).replace( /%20/g, '+' ) ];
		const sent = requests.filter( ( request ) => ( request.postData() || '' ).includes( term ) );
		expect( sent.length ).toBeGreaterThan( 0 );

		for ( const request of requests ) {
			const headers = await request.allHeaders();
			for ( const needle of needles ) {
				expect( request.url() ).not.toContain( needle );
				expect( headers.referer || '' ).not.toContain( needle );
			}
		}
		expect( page.url() ).not.toContain( encodeURIComponent( term ) );
	}
} );

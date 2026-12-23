import '@testing-library/jest-dom';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import OrderFinderApp from './OrderFinderApp';

/*
 * Regression tests for the worst-case data run (2026-12-23): real values that
 * broke a screen which looked right with short names and small numbers. Layout
 * is checked in the browser; jsdom has none.
 */

const ROW = {
	id: 1,
	order_number: '1',
	status: 'processing',
	status_label: 'Processing',
	date_created_display: 'December 10, 2026',
	total_display: '$84.50',
	customer_name: 'Jane Doe',
	company: 'Acme',
	masked_phone: '•••• 4412',
	masked_email: 'j•••@acme.example',
	masked_tracking: [],
	match_summary: [ { field: 'email', display: 'j•••@acme.example', exact: true } ],
	edit_url: '',
};

const DETAIL = {
	...ROW,
	payment_method_title: '',
	phone: '+49 89 1234567',
	email: 'jane@acme.example',
	billing_address: { address_1: 'Moda Cad. 128', address_2: '', city: 'Kadıköy', state: 'TR34', postcode: '34710', country: 'TR' },
	billing_address_display: 'Moda Cad. 128, 34710 Kadıköy İstanbul, Türkiye',
	shipping_address: null,
	shipping_address_display: '',
	tracking: [ { provider: 'dhl', number: 'JJD000390007100045671' } ],
	items_count: 1284,
};

const search = async ( term, row = {}, config = {} ) => {
	apiFetch.mockResolvedValue( { rows: [ { ...ROW, ...row } ], meta: {} } );
	const view = render( <OrderFinderApp config={ config } /> );
	const input = screen.getByLabelText( 'Search term' );
	fireEvent.change( input, { target: { value: term } } );
	await act( async () => {
		fireEvent.submit( input.closest( 'form' ) );
	} );
	return view;
};

const openDetails = async () => {
	apiFetch.mockResolvedValue( DETAIL );
	await act( async () => {
		fireEvent.click( screen.getByRole( 'button', { name: /View details/ } ) );
	} );
	return within( screen.getByRole( 'dialog' ) );
};

beforeEach( () => {
	apiFetch.mockReset();
	document.documentElement.lang = 'en-US';
} );

describe( 'list', () => {
	test( 'a match names its field and leaves the value to its own column', async () => {
		await search( 'jane@acme.example' );

		expect( screen.getAllByText( /j•••@acme\.example/ ) ).toHaveLength( 1 );
		expect( screen.getByRole( 'listitem' ) ).toHaveTextContent( /^Email\s*· exact$/ );
	} );

	test( 'twelve parcels show two numbers and a count', async () => {
		const numbers = Array.from( { length: 12 }, ( _x, i ) => `•••• ${ 5001 + i }` );
		await search( 'jane', { masked_tracking: numbers } );

		expect( screen.getByText( '•••• 5001' ) ).toBeInTheDocument();
		expect( screen.getByText( '•••• 5002' ) ).toBeInTheDocument();
		expect( screen.queryByText( /5003/ ) ).toBeNull();
		expect( screen.getByText( '+10 more' ) ).toBeInTheDocument();
	} );

	test( 'the parcel that was searched for is never the one left out', async () => {
		const numbers = [ '•••• 5001', '•••• 5002', '•••• 5003', '•••• 5B04' ];
		await search( 'jjd-0003 5b04', { masked_tracking: numbers } );

		expect( screen.getByText( '•••• 5B04' ) ).toBeInTheDocument();
		expect( screen.getByText( '+2 more' ) ).toBeInTheDocument();
	} );

	test( 'two parcels need no count', async () => {
		await search( 'jane', { masked_tracking: [ '•••• 5001', '•••• 5002' ] } );
		expect( screen.queryByText( /more/ ) ).toBeNull();
	} );

	test( 'masked values keep their order on a right-to-left screen', async () => {
		await search( 'jane', { masked_tracking: [ '•••• 5001' ] } );

		[ '•••• 4412', 'j•••@acme.example', '•••• 5001', '#1' ].forEach( ( value ) => {
			expect( screen.getByText( value ) ).toHaveAttribute( 'dir', 'ltr' );
		} );
	} );
} );

describe( 'card layout', () => {
	// The cards set display: block and grid on table elements, which makes some
	// browsers drop their built-in roles.
	test( 'the table keeps its meaning when CSS takes its display away', async () => {
		await search( 'jane' );
		const table = screen.getByRole( 'table' );

		const expected = { thead: 'rowgroup', tbody: 'rowgroup', tr: 'row', th: 'columnheader', td: 'cell' };
		expect( table ).toHaveAttribute( 'role', 'table' );
		Object.entries( expected ).forEach( ( [ tag, role ] ) => {
			const nodes = table.querySelectorAll( tag );
			expect( nodes.length ).toBeGreaterThan( 0 );
			nodes.forEach( ( node ) => expect( node ).toHaveAttribute( 'role', role ) );
		} );
	} );
} );

describe( 'details', () => {
	test( 'the address is the one the store formats, not raw codes', async () => {
		await search( 'jane' );
		const dialog = await openDetails();

		expect( dialog.getByText( DETAIL.billing_address_display ) ).toBeInTheDocument();
		expect( dialog.queryByText( /TR34/ ) ).toBeNull();
		expect( dialog.queryByText( 'Shipping' ) ).toBeNull();
	} );

	test( 'full phone, email and tracking keep their order on a right-to-left screen', async () => {
		await search( 'jane' );
		const dialog = await openDetails();

		[ DETAIL.phone, DETAIL.email, DETAIL.tracking[ 0 ].number ].forEach( ( value ) => {
			expect( dialog.getByText( value ) ).toHaveAttribute( 'dir', 'ltr' );
		} );
	} );
} );

describe( 'numbers', () => {
	test( 'counts are grouped the way the admin language does it', async () => {
		document.documentElement.lang = 'de-DE';
		await search( 'jane', {}, { backfillPending: 128400 } );
		expect( screen.getByText( /128\.400 historical orders/ ) ).toBeInTheDocument();

		const dialog = await openDetails();
		expect( dialog.getByText( '1.284' ) ).toBeInTheDocument();
	} );

	test( 'a WordPress locale the browser rejects does not take the screen down', async () => {
		// WordPress prints pt_PT_ao90 as "pt-PT-ao90", which Intl refuses.
		document.documentElement.lang = 'pt-PT-ao90';
		await search( 'jane', {}, { backfillPending: 500 } );
		expect( screen.getByText( /500 historical orders/ ) ).toBeInTheDocument();
	} );
} );

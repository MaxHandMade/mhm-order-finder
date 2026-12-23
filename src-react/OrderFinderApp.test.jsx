import '@testing-library/jest-dom';
import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import OrderFinderApp from './OrderFinderApp';

const SAMPLE_LIST_ROW = {
	id: 42,
	order_number: '42',
	status: 'processing',
	status_label: 'Processing',
	date_created_gmt: '2026-12-12T10:00:00Z',
	date_created_display: '2026-12-12',
	total: '249.90',
	total_display: '₺249,90',
	currency: 'TRY',
	customer_name: 'Ayşe Işık',
	company: 'MHMTEST-İstanbul Işık Ltd',
	masked_phone: '•••• 4567',
	masked_email: 'a•••@ornek-firma.test',
	masked_tracking: [ '•••• 5678' ],
	matched_fields: [ 'phone', 'address' ],
	match_summary: [
		{ field: 'phone', display: '•••• 4567', exact: true },
		{ field: 'address', display: '', exact: false },
	],
	edit_url: 'http://order-finder-dev.localhost/wp-admin/post.php?post=42&action=edit',
};

const SAMPLE_DETAIL = {
	id: 42,
	order_number: '42',
	status: 'processing',
	status_label: 'Processing',
	date_created_gmt: '2026-12-12T10:00:00Z',
	date_created_display: '2026-12-12',
	date_modified_gmt: '2026-12-12T10:05:00Z',
	total: '249.90',
	total_display: '₺249,90',
	currency: 'TRY',
	payment_method_title: 'Credit Card',
	customer_name: 'Ayşe Işık',
	company: 'MHMTEST-İstanbul Işık Ltd',
	phone: '0532 123 45 67',
	email: 'ayse.isik@ornek-firma.test',
	billing_address: {
		address_1: 'Gizli Sokak No 42',
		address_2: '',
		city: 'Kocaeli',
		state: '',
		postcode: '41000',
		country: 'TR',
	},
	shipping_address: {
		address_1: '',
		address_2: '',
		city: '',
		state: '',
		postcode: '',
		country: '',
	},
	billing_address_display: 'Gizli Sokak No 42, 41000 Kocaeli',
	shipping_address_display: '',
	tracking: [
		{
			provider: 'dhl',
			number: 'JD01 4600 0107 1234 5678',
			date_shipped: '2026-12-12',
		},
	],
	items_count: 2,
	edit_url: 'http://order-finder-dev.localhost/wp-admin/post.php?post=42&action=edit',
};

describe( 'OrderFinderApp (Faz 0A Obligations #6 & #9 + PRD 6.4, 13, 14)', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	test( 'Obligation #6: list DOM renders only masked PII with no copy buttons or hidden inputs', async () => {
		apiFetch.mockResolvedValueOnce( {
			rows: [ SAMPLE_LIST_ROW ],
			next_cursor: null,
			has_more: false,
			ceiling_reached: true,
			meta: { limit: 25, backfill_pending: 0 },
		} );

		const { container } = render( <OrderFinderApp /> );

		const input = screen.getByLabelText( 'Search term' );
		fireEvent.change( input, { target: { value: '0532 123 45 67' } } );
		fireEvent.submit( input.closest( 'form' ) );

		await waitFor( () => {
			expect( screen.getByText( '#42' ) ).toBeInTheDocument();
		} );

		// Search used POST body, never GET query string.
		expect( apiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/mhm-order-finder/v1/orders/search',
				method: 'POST',
				data: expect.objectContaining( { term: '0532 123 45 67' } ),
			} )
		);

		// Masked values visible; ceiling_reached notice shown.
		expect( container.innerHTML ).toContain( '•••• 4567' );
		expect( container.innerHTML ).toContain( 'a•••@ornek-firma.test' );
		expect( container.innerHTML ).toContain( '•••• 5678' );
		expect(
			screen.getByText( /1,000 most recent matching orders/i )
		).toBeInTheDocument();

		// Zero full sensitive values in table HTML, data-* attributes, or hidden inputs.
		const tableHtml = container.querySelector( 'table' ).innerHTML;
		expect( tableHtml ).not.toContain( '0532 123 45 67' );
		expect( tableHtml ).not.toContain( 'ayse.isik@ornek-firma.test' );
		expect( tableHtml ).not.toContain( 'JD01 4600 0107 1234 5678' );
		expect( tableHtml ).not.toContain( 'Gizli Sokak' );
		expect( container.querySelectorAll( 'input[type="hidden"]' ) ).toHaveLength( 0 );
		expect( screen.queryByRole( 'button', { name: /copy/i } ) ).toBeNull();
	} );

	test( 'Obligation #9 & PRD 6.4/14: detail drawer exposes full values + safe copy, then wipes state and restores focus on Escape', async () => {
		const writeText = jest.fn().mockResolvedValue( undefined );
		Object.defineProperty( navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		} );

		apiFetch
			.mockResolvedValueOnce( {
				rows: [ SAMPLE_LIST_ROW ],
				next_cursor: null,
				has_more: false,
				ceiling_reached: false,
				meta: { limit: 25, backfill_pending: 0 },
			} )
			.mockResolvedValueOnce( SAMPLE_DETAIL );

		const { container } = render( <OrderFinderApp /> );

		const input = screen.getByLabelText( 'Search term' );
		fireEvent.change( input, { target: { value: 'Ayşe' } } );
		fireEvent.submit( input.closest( 'form' ) );

		const detailsButton = await screen.findByRole( 'button', {
			name: /View details for order #42/i,
		} );
		fireEvent.click( detailsButton );

		await waitFor( () => {
			expect( screen.getByRole( 'dialog' ) ).toBeInTheDocument();
			expect( screen.getByText( '0532 123 45 67' ) ).toBeInTheDocument();
		} );

		// Copy phone: writes full phone to clipboard, announces WITHOUT repeating the number.
		await act( async () => {
			fireEvent.click( screen.getByRole( 'button', { name: 'Copy phone' } ) );
		} );
		expect( writeText ).toHaveBeenCalledWith( '0532 123 45 67' );

		const liveRegion = screen.getByRole( 'dialog' ).querySelector( '[role="status"]' );
		expect( liveRegion.textContent ).toContain( 'Phone number copied' );
		expect( liveRegion.textContent ).not.toContain( '0532 123 45 67' );

		// Pressing Escape closes drawer, wipes all full PII from DOM, and restores focus.
		fireEvent.keyDown( document, { key: 'Escape' } );

		await waitFor( () => {
			expect( screen.queryByRole( 'dialog' ) ).toBeNull();
		} );

		expect( container.innerHTML ).not.toContain( '0532 123 45 67' );
		expect( container.innerHTML ).not.toContain( 'ayse.isik@ornek-firma.test' );
		expect( container.innerHTML ).not.toContain( 'JD01 4600 0107 1234 5678' );
		expect( container.innerHTML ).not.toContain( 'Gizli Sokak' );
		expect( document.activeElement ).toBe( detailsButton );
	} );

	test( 'PRD 13: a slower stale search request is aborted and never overwrites a newer search', async () => {
		let resolveFirst;
		const firstPromise = new Promise( ( resolve ) => {
			resolveFirst = resolve;
		} );

		const signals = [];
		apiFetch.mockImplementation( ( opts ) => {
			signals.push( opts.signal );
			if ( signals.length === 1 ) {
				return firstPromise;
			}
			return Promise.resolve( {
				rows: [ { ...SAMPLE_LIST_ROW, id: 99, order_number: '99' } ],
				next_cursor: null,
				has_more: false,
				ceiling_reached: false,
				meta: { limit: 25, backfill_pending: 0 },
			} );
		} );

		render( <OrderFinderApp /> );
		const input = screen.getByLabelText( 'Search term' );
		const form = input.closest( 'form' );

		fireEvent.change( input, { target: { value: 'first-query' } } );
		fireEvent.submit( form );

		fireEvent.change( input, { target: { value: 'second-query' } } );
		fireEvent.submit( form );

		await waitFor( () => {
			expect( screen.getByText( '#99' ) ).toBeInTheDocument();
		} );

		expect( signals[ 0 ].aborted ).toBe( true );

		// Now resolve the stale first request and prove it does NOT overwrite #99.
		await act( async () => {
			resolveFirst( {
				rows: [ SAMPLE_LIST_ROW ],
				next_cursor: null,
				has_more: false,
				ceiling_reached: false,
				meta: { limit: 25, backfill_pending: 0 },
			} );
		} );

		expect( screen.getByText( '#99' ) ).toBeInTheDocument();
		expect( screen.queryByText( '#42' ) ).toBeNull();
	} );
} );

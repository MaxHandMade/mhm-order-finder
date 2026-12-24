import '@testing-library/jest-dom';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import OrderFinderApp from './OrderFinderApp';

/*
 * Regression tests for the Phase 1D audit (2026-12-23). Each one reproduces a
 * defect that was measured on the shipped screen. Timers are fake so the
 * 300 ms typing delay is part of what is measured.
 */

const row = ( id, extra = {} ) => ( {
	id,
	order_number: String( id ),
	status: 'processing',
	status_label: 'Processing',
	date_created_gmt: '2026-12-09T22:30:00Z',
	date_created_display: 'December 10, 2026',
	total: '1234.50',
	total_display: '₺1.234,50',
	currency: 'TRY',
	customer_name: `Customer ${ id }`,
	company: '',
	masked_phone: '',
	masked_email: '',
	masked_tracking: [],
	matched_fields: [ 'name' ],
	match_summary: [ { field: 'name', display: `Customer ${ id }`, exact: false } ],
	edit_url: '',
	...extra,
} );

const page = ( rows, extra = {} ) => ( {
	rows,
	next_cursor: null,
	has_more: false,
	ceiling_reached: false,
	meta: { limit: 25, backfill_pending: 0, term_too_short: false },
	...extra,
} );

const detail = ( id ) => ( {
	...row( id ),
	date_created_display: 'December 10, 2026 01:30',
	payment_method_title: '',
	phone: `0532 000 00 ${ id }`,
	email: `customer${ id }@example.test`,
	billing_address: null,
	shipping_address: null,
	tracking: [],
	items_count: 1,
} );

const deferred = () => {
	const out = {};
	out.promise = new Promise( ( resolve, reject ) => {
		out.resolve = resolve;
		out.reject = reject;
	} );
	return out;
};

const input = () => screen.getByLabelText( 'Search term' );
const type = ( value ) => fireEvent.change( input(), { target: { value } } );
const submit = () => fireEvent.submit( input().closest( 'form' ) );
const button = ( name ) => screen.getByRole( 'button', { name } );
const flush = () => act( async () => {} );
const wait = ( ms ) =>
	act( async () => {
		jest.advanceTimersByTime( ms );
	} );
const click = ( name ) =>
	act( async () => {
		fireEvent.click( button( name ) );
	} );
const search = async ( value ) => {
	type( value );
	submit();
	await flush();
};
const sent = () => apiFetch.mock.calls.map( ( [ options ] ) => options.data );

beforeEach( () => {
	jest.useFakeTimers();
	apiFetch.mockReset();
} );

afterEach( () => {
	jest.useRealTimers();
} );

describe( 'pagination', () => {
	const PAGES = {
		first: page( [ row( 1 ) ], { next_cursor: 'C1', has_more: true } ),
		C1: page( [ row( 2 ) ], { next_cursor: 'C2', has_more: true } ),
		C2: page( [ row( 3 ) ], { next_cursor: 'C3', has_more: true } ),
		C3: page( [ row( 4 ) ] ),
	};

	test( 'Previous walks back one page at a time', async () => {
		apiFetch.mockImplementation( async ( { data } ) => PAGES[ data.cursor || 'first' ] );
		render( <OrderFinderApp /> );
		await search( 'customer' );

		await click( 'Next page' );
		await click( 'Next page' );
		await click( 'Next page' );
		expect( screen.getByText( '#4' ) ).toBeInTheDocument();

		await click( 'Previous page' );
		expect( screen.getByText( '#3' ) ).toBeInTheDocument();
		await click( 'Previous page' );
		expect( screen.getByText( '#2' ) ).toBeInTheDocument();
		await click( 'Previous page' );
		expect( screen.getByText( '#1' ) ).toBeInTheDocument();
		expect( button( 'Previous page' ) ).toBeDisabled();

		expect( sent().map( ( { cursor } ) => cursor ) ).toEqual( [
			undefined, 'C1', 'C2', 'C3', 'C2', 'C1', undefined,
		] );
	} );

	test( 'a second click on Next before the answer does not skip a page', async () => {
		apiFetch.mockImplementation( async ( { data } ) => PAGES[ data.cursor || 'first' ] );
		render( <OrderFinderApp /> );
		await search( 'customer' );

		await act( async () => {
			fireEvent.click( button( 'Next page' ) );
			fireEvent.click( button( 'Next page' ) );
		} );
		expect( screen.getByText( '#2' ) ).toBeInTheDocument();
		await click( 'Previous page' );
		expect( screen.getByText( '#1' ) ).toBeInTheDocument();
		expect( button( 'Previous page' ) ).toBeDisabled();
	} );

	test( 'retrying a failed page asks for that page, not for the first one', async () => {
		apiFetch
			.mockResolvedValueOnce( PAGES.first )
			.mockResolvedValueOnce( PAGES.C1 )
			.mockRejectedValueOnce( { message: 'Server error.' } )
			.mockResolvedValueOnce( PAGES.C2 );
		render( <OrderFinderApp /> );
		await search( 'customer' );
		await click( 'Next page' );
		await click( 'Next page' );
		await click( 'Try again' );

		expect( sent()[ 3 ].cursor ).toBe( 'C2' );
		expect( screen.getByText( '#3' ) ).toBeInTheDocument();
	} );

	test( 'a page with no visible order still has a way back', async () => {
		apiFetch
			.mockResolvedValueOnce( PAGES.first )
			.mockResolvedValueOnce( page( [] ) )
			.mockResolvedValueOnce( PAGES.first );
		render( <OrderFinderApp /> );
		await search( 'customer' );
		await click( 'Next page' );

		expect( screen.queryByText( /^No matching orders found/ ) ).toBeNull();
		await click( 'Previous page' );
		expect( screen.getByText( '#1' ) ).toBeInTheDocument();
	} );
} );

describe( 'the rows on screen belong to the term in the box', () => {
	test( 'editing the term withdraws the previous rows and their paging at once', async () => {
		apiFetch.mockResolvedValue(
			page( [ row( 1 ) ], { next_cursor: 'C1', has_more: true } )
		);
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		expect( screen.getByText( '#1' ) ).toBeInTheDocument();

		type( 'mehmet' );

		expect( screen.queryByText( '#1' ) ).toBeNull();
		expect( screen.queryByRole( 'button', { name: 'Next page' } ) ).toBeNull();
	} );

	test( 'a failed search leaves no rows of the previous customer and offers a retry', async () => {
		apiFetch
			.mockResolvedValueOnce( page( [ row( 1 ) ] ) )
			.mockRejectedValueOnce( { code: 'x', message: 'Server error.' } )
			.mockResolvedValueOnce( page( [ row( 2 ) ] ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		await search( 'mehmet' );

		expect( screen.getByText( 'Server error.' ) ).toBeInTheDocument();
		expect( screen.queryByText( '#1' ) ).toBeNull();

		await click( 'Try again' );
		expect( screen.getByText( '#2' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Server error.' ) ).toBeNull();
		expect( sent()[ 2 ].term ).toBe( 'mehmet' );
	} );

	test( 'editing the term withdraws the error of the previous one at once', async () => {
		apiFetch.mockRejectedValue( { message: 'Server error.' } );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		expect( screen.getByText( 'Server error.' ) ).toBeInTheDocument();

		type( 'mehmet' );
		expect( screen.queryByText( 'Server error.' ) ).toBeNull();
	} );

	test( 'clearing the box clears results, messages and the live region', async () => {
		apiFetch.mockResolvedValue( page( [ row( 1 ) ] ) );
		const { container } = render( <OrderFinderApp /> );
		await search( 'ayse' );
		await click( 'Clear' );

		expect( screen.queryByText( '#1' ) ).toBeNull();
		expect( container.querySelector( '[aria-live="polite"]' ).textContent ).toBe( '' );
		expect( input() ).toHaveFocus();

		await wait( 1000 );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'requests', () => {
	test( 'typing then pressing Enter sends one request, not two', async () => {
		apiFetch.mockResolvedValue( page( [ row( 1 ) ] ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		await wait( 1000 );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'typing alone searches after the pause', async () => {
		apiFetch.mockResolvedValue( page( [ row( 1 ) ] ) );
		render( <OrderFinderApp /> );
		type( 'ayse' );
		await wait( 299 );
		expect( apiFetch ).not.toHaveBeenCalled();
		await wait( 1 );
		expect( screen.getByText( '#1' ) ).toBeInTheDocument();
	} );

	/*
	 * api-fetch reports a request cancelled while its body was being read as
	 * "invalid_json", not as an AbortError.
	 */
	test( 'a cancelled search cannot put its error on the newer one', async () => {
		const first = deferred();
		apiFetch
			.mockReturnValueOnce( first.promise )
			.mockResolvedValueOnce( page( [ row( 2 ) ] ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		await search( 'mehmet' );
		await act( async () => {
			first.reject( { code: 'invalid_json', message: 'Not valid JSON.' } );
		} );

		expect( screen.getByText( '#2' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Not valid JSON.' ) ).toBeNull();
	} );

	test( 'a cancelled search cannot put its error on a repeat of the same term', async () => {
		const first = deferred();
		apiFetch
			.mockReturnValueOnce( first.promise )
			.mockResolvedValueOnce( page( [ row( 1 ) ] ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		submit();
		await flush();
		await act( async () => {
			first.reject( { code: 'invalid_json', message: 'Not valid JSON.' } );
		} );

		expect( screen.getByText( '#1' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Not valid JSON.' ) ).toBeNull();
	} );

	test( 'a cancelled detail request cannot put its error on the next order', async () => {
		const first = deferred();
		apiFetch
			.mockResolvedValueOnce( page( [ row( 1 ), row( 2 ) ] ) )
			.mockReturnValueOnce( first.promise )
			.mockResolvedValueOnce( detail( 2 ) );
		render( <OrderFinderApp /> );
		await search( 'customer' );
		await click( 'View details for order #1' );
		await click( 'View details for order #2' );
		await act( async () => {
			first.reject( { code: 'invalid_json', message: 'Not valid JSON.' } );
		} );

		expect( screen.queryByText( 'Not valid JSON.' ) ).toBeNull();
		expect( screen.getByText( '0532 000 00 2' ) ).toBeInTheDocument();
	} );
} );

describe( 'messages', () => {
	/*
	 * wp-admin/js/common.js moves every div.notice without the "inline" class
	 * next to the page heading. Once it moved a node React owns, the next
	 * update threw NotFoundError and blanked the whole screen.
	 */
	test( 'every notice carries the class that keeps core from moving it', async () => {
		apiFetch
			.mockResolvedValueOnce( page( [ row( 1 ) ], {
				ceiling_reached: true,
				meta: { limit: 25, backfill_pending: 7 },
			} ) )
			.mockRejectedValueOnce( { message: 'Detail failed.' } );
		const { container } = render( <OrderFinderApp config={ { backfillPending: 7 } } /> );
		await search( 'ayse' );
		await click( 'View details for order #1' );

		const notices = container.querySelectorAll( '.notice' );
		expect( notices ).toHaveLength( 3 );
		notices.forEach( ( notice ) => expect( notice ).toHaveClass( 'inline' ) );
	} );

	test( 'a term that was never searched is not reported as "no match"', async () => {
		apiFetch.mockResolvedValue( page( [], {
			meta: { limit: 25, backfill_pending: null, term_too_short: true },
		} ) );
		render( <OrderFinderApp config={ { backfillPending: 500 } } /> );
		await search( 'ab' );

		expect( screen.queryByText( /^No matching orders found/ ) ).toBeNull();
		expect( screen.getAllByText( /at least 3 letters or digits/ ).length ).toBeGreaterThan( 0 );
		expect( screen.getByText( /500 existing orders/ ) ).toBeInTheDocument();
	} );

	test( 'the 1,000 ceiling is announced from the first page on', async () => {
		apiFetch.mockResolvedValue( page( [ row( 1 ) ], {
			next_cursor: 'C1', has_more: true, ceiling_reached: true,
		} ) );
		const { container } = render( <OrderFinderApp /> );
		await search( 'customer' );

		expect( container.querySelector( '.notice-warning' ) ).toHaveTextContent( /1,000 most recent/ );
	} );

	test( 'one order is counted in the singular', async () => {
		apiFetch.mockResolvedValue( page( [ row( 1 ) ] ) );
		const { container } = render( <OrderFinderApp config={ { backfillPending: 1 } } /> );
		expect( screen.getByText( /1 existing order\./ ) ).toBeInTheDocument();
		await search( 'ayse' );
		expect( container.querySelector( '[aria-live="polite"]' ) ).toHaveTextContent(
			'Showing 1 matching order.'
		);
	} );
} );

describe( 'values', () => {
	test( 'date and total are the ones formatted by the store', async () => {
		apiFetch
			.mockResolvedValueOnce( page( [ row( 1 ) ] ) )
			.mockResolvedValueOnce( detail( 1 ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );

		expect( screen.getByText( 'December 10, 2026' ) ).toBeInTheDocument();
		expect( screen.queryByText( '2026-12-09' ) ).toBeNull();
		expect( screen.getByText( '₺1.234,50' ) ).toBeInTheDocument();

		await click( 'View details for order #1' );
		const dialog = within( screen.getByRole( 'dialog' ) );
		expect( dialog.getByText( 'December 10, 2026 01:30' ) ).toBeInTheDocument();
		expect( dialog.getByText( '₺1.234,50' ) ).toBeInTheDocument();
	} );

	test( 'an exact match says so in words, not only in colour', async () => {
		apiFetch.mockResolvedValue( page( [
			row( 1, { match_summary: [
				{ field: 'phone', display: '•••• 4567', exact: true },
				{ field: 'name', display: 'Ayşe', exact: false },
			] } ),
		] ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );

		const [ phone, name ] = screen.getAllByRole( 'listitem' );
		expect( phone ).toHaveTextContent( /exact/i );
		expect( name ).not.toHaveTextContent( /exact/i );
	} );

	test( 'the browser is told not to remember customer terms', () => {
		render( <OrderFinderApp /> );
		expect( input() ).toHaveAttribute( 'autocomplete', 'off' );
		expect( input() ).toHaveAttribute( 'spellcheck', 'false' );
	} );
} );

describe( 'detail drawer', () => {
	const open = async ( writeText ) => {
		Object.defineProperty( navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		} );
		apiFetch
			.mockResolvedValueOnce( page( [ row( 1 ) ] ) )
			.mockResolvedValueOnce( detail( 1 ) );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		await click( 'View details for order #1' );
		return within( screen.getByRole( 'dialog' ) );
	};

	test( 'the end of loading is announced, not only its start', async () => {
		const pending = deferred();
		apiFetch
			.mockResolvedValueOnce( page( [ row( 1 ) ] ) )
			.mockReturnValueOnce( pending.promise );
		render( <OrderFinderApp /> );
		await search( 'ayse' );
		await click( 'View details for order #1' );
		const status = within( screen.getByRole( 'dialog' ) ).getByRole( 'status' );
		expect( status ).toHaveTextContent( 'Loading order details…' );

		await act( async () => pending.resolve( detail( 1 ) ) );
		expect( status ).toHaveTextContent( 'Order details loaded.' );
	} );

	test( 'copying is confirmed on screen, inside the dialog', async () => {
		const dialog = await open( jest.fn().mockResolvedValue( undefined ) );
		await click( 'Copy phone' );

		const status = dialog.getByRole( 'status' );
		expect( status ).toHaveTextContent( 'Phone number copied to clipboard.' );
		expect( status ).not.toHaveClass( 'screen-reader-text' );
		expect( status ).not.toHaveTextContent( '0532' );
	} );

	test( 'a refused clipboard is reported on screen too', async () => {
		const dialog = await open( jest.fn().mockRejectedValue( new Error( 'denied' ) ) );
		await click( 'Copy email' );

		expect( dialog.getByRole( 'status' ) ).toHaveTextContent( /could not be copied/i );
	} );

	test( 'Tab stays inside the dialog in both directions', async () => {
		await open( jest.fn() );
		const dialog = screen.getByRole( 'dialog' );
		const buttons = within( dialog ).getAllByRole( 'button' );
		const last = buttons[ buttons.length - 1 ];

		last.focus();
		fireEvent.keyDown( last, { key: 'Tab' } );
		expect( buttons[ 0 ] ).toHaveFocus();

		fireEvent.keyDown( buttons[ 0 ], { key: 'Tab', shiftKey: true } );
		expect( last ).toHaveFocus();
	} );
} );

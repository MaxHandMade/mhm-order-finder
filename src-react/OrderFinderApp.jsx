import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Widget from '../vendor/mhm/ui-core/src-react/components/Widget';
import { fetchOrderDetail, searchOrders } from './api';
import formatCount from './formatCount';
import InlineNotice from './InlineNotice';
import OrderDetailDrawer from './OrderDetailDrawer';
import OrderResultsTable from './OrderResultsTable';

const DEBOUNCE_MS = 300;

/**
 * Cursor list of a search that starts on its first page. The list holds the
 * cursor each visited page was requested with; the last entry is the page on
 * screen, so going back means dropping it and requesting the new last one.
 */
const FIRST_PAGE = [ null ];

/**
 * Why a result page has no rows. The three cases call for different next steps.
 *
 * @param {Object} results
 * @return {string} Translated sentence.
 */
function describeEmptyPage( { cursors, nextCursor, tooShort } ) {
	if ( tooShort ) {
		return __( 'Type at least 3 letters or digits, or an order number.', 'mhm-order-finder' );
	}

	return cursors.length > 1 || nextCursor
		? __( 'No orders you can view on this page.', 'mhm-order-finder' )
		: __(
				'No matching orders found. Type the whole phone number, email address or tracking number, or any part of a name, company or address.',
				'mhm-order-finder'
		  );
}

/**
 * Screen-reader summary of one result page.
 *
 * @param {Object} results
 * @return {string} Translated sentence without customer data.
 */
function describeResults( results ) {
	const { rows, ceilingReached } = results;
	const count =
		0 === rows.length
			? describeEmptyPage( results )
			: sprintf(
					/* translators: %s: number of matching orders shown on this page. */
					_n(
						'Showing %s matching order.',
						'Showing %s matching orders.',
						rows.length,
						'mhm-order-finder'
					),
					formatCount( rows.length )
			  );

	return ceilingReached
		? `${ count } ${ __( 'Only the most recent matches were scanned.', 'mhm-order-finder' ) }`
		: count;
}

/**
 * Main Order Finder admin React application.
 *
 * Implements:
 *   - Debounced POST search; a newer search cancels the older one (PRD 13).
 *   - Keyset cursor pagination (previous/next without offset duplicates).
 *   - Accessible aria-live status announcements (PRD 14).
 *   - Strict detail state clearing on drawer close and order switch (Obligation #9).
 *
 * Results and errors carry the term they answer and are shown only while that
 * term is the one in the box. Otherwise the box can name one customer while
 * the rows, and their Details buttons, belong to another.
 *
 * @param {Object} props
 * @param {Object} [props.config]
 */
export default function OrderFinderApp( { config = {} } ) {
	const pageSize = Number( config.pageSize ) || 25;
	const maxTermLength = Number( config.maxTermLength ) || 200;

	const [ input, setInput ] = useState( '' );
	const [ results, setResults ] = useState( null );
	const [ failure, setFailure ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ backfillPending, setBackfillPending ] = useState(
		Number( config.backfillPending ) || 0
	);
	const [ announcement, setAnnouncement ] = useState( '' );

	// Detail drawer state (cleared to null immediately on close or order switch).
	const [ activeOrderId, setActiveOrderId ] = useState( null );
	const [ activeDetail, setActiveDetail ] = useState( null );
	const [ detailLoading, setDetailLoading ] = useState( false );
	const [ detailError, setDetailError ] = useState( null );

	const debounceRef = useRef( null );
	const searchAbortRef = useRef( null );
	const detailAbortRef = useRef( null );
	const triggerButtonRef = useRef( null );
	const inputRef = useRef( null );

	const term = input.trim();
	const shown = results && results.term === term ? results : null;
	const shownFailure = failure && failure.term === term ? failure : null;
	const waiting = '' !== term && ! shown && ! shownFailure;

	const cancelSearch = useCallback( () => {
		clearTimeout( debounceRef.current );

		if ( searchAbortRef.current ) {
			searchAbortRef.current.abort();
			searchAbortRef.current = null;
		}

		setLoading( false );
	}, [] );

	const runSearch = useCallback(
		async ( searchTerm, cursors ) => {
			cancelSearch();

			if ( '' === searchTerm ) {
				return;
			}

			const controller = new AbortController();
			searchAbortRef.current = controller;

			setLoading( true );
			setFailure( null );
			setAnnouncement( __( 'Searching orders…', 'mhm-order-finder' ) );

			try {
				const response = await searchOrders( {
					term: searchTerm,
					cursor: cursors[ cursors.length - 1 ],
					limit: pageSize,
					signal: controller.signal,
				} );

				if ( controller.signal.aborted ) {
					return;
				}

				const meta = response.meta || {};
				const next = {
					term: searchTerm,
					cursors,
					rows: Array.isArray( response.rows ) ? response.rows : [],
					nextCursor: ( response.has_more && response.next_cursor ) || null,
					ceilingReached: Boolean( response.ceiling_reached ),
					tooShort: Boolean( meta.term_too_short ),
				};

				setResults( next );
				setAnnouncement( describeResults( next ) );

				if ( 'number' === typeof meta.backfill_pending ) {
					setBackfillPending( meta.backfill_pending );
				}
			} catch ( err ) {
				// Ask the signal, not the error: a request cancelled while its body
				// was being read is rejected as "invalid_json", not as AbortError.
				if ( controller.signal.aborted ) {
					return;
				}

				setFailure( {
					term: searchTerm,
					cursors,
					message:
						( err && err.message ) ||
						__( 'Unable to complete the order search.', 'mhm-order-finder' ),
				} );
				setAnnouncement( '' );
			} finally {
				if ( searchAbortRef.current === controller ) {
					setLoading( false );
				}
			}
		},
		[ cancelSearch, pageSize ]
	);

	// Debounced search whenever the term changes. The request for the previous
	// term is cancelled at once, not when the pause is over.
	useEffect( () => {
		cancelSearch();
		setAnnouncement( '' );

		if ( '' === term ) {
			setResults( null );
			setFailure( null );
			return;
		}

		debounceRef.current = setTimeout( () => {
			runSearch( term, FIRST_PAGE );
		}, DEBOUNCE_MS );
	}, [ term, cancelSearch, runSearch ] );

	// Searching is all this screen does, so typing works at once.
	useEffect( () => {
		inputRef.current.focus();
	}, [] );

	// Cancel the pending timer and in-flight requests on unmount.
	useEffect( () => {
		return () => {
			cancelSearch();
			if ( detailAbortRef.current ) {
				detailAbortRef.current.abort();
			}
		};
	}, [ cancelSearch ] );

	const handleSubmit = ( event ) => {
		event.preventDefault();
		runSearch( term, FIRST_PAGE );
	};

	const handleClear = () => {
		setInput( '' );
		// The Clear button is about to disappear; do not leave focus on nothing.
		inputRef.current.focus();
	};

	const handleOpenDetail = useCallback( async ( orderId, triggerEl ) => {
		if ( detailAbortRef.current ) {
			detailAbortRef.current.abort();
		}

		triggerButtonRef.current = triggerEl || null;

		// Immediately clear any previously loaded order's full PII before fetching.
		setActiveOrderId( orderId );
		setActiveDetail( null );
		setDetailError( null );
		setDetailLoading( true );

		const controller = new AbortController();
		detailAbortRef.current = controller;

		try {
			const data = await fetchOrderDetail( orderId, {
				signal: controller.signal,
			} );

			if ( controller.signal.aborted ) {
				return;
			}

			setActiveDetail( data );
		} catch ( err ) {
			if ( controller.signal.aborted ) {
				return;
			}

			setDetailError(
				( err && err.message ) ||
					__( 'Unable to load order details.', 'mhm-order-finder' )
			);
		} finally {
			if ( detailAbortRef.current === controller ) {
				setDetailLoading( false );
			}
		}
	}, [] );

	const handleCloseDetail = useCallback( () => {
		if ( detailAbortRef.current ) {
			detailAbortRef.current.abort();
		}

		// Obligation #9: wipe full sensitive detail state immediately on close.
		setActiveOrderId( null );
		setActiveDetail( null );
		setDetailError( null );
		setDetailLoading( false );

		const trigger = triggerButtonRef.current;
		( trigger && trigger.isConnected ? trigger : inputRef.current ).focus();
	}, [] );

	const cursors = shown ? shown.cursors : FIRST_PAGE;
	const hasPages = Boolean( shown && ( cursors.length > 1 || shown.nextCursor ) );

	return (
		<div className="mhmof-root">
			<div className="screen-reader-text" aria-live="polite" role="status">
				{ announcement }
			</div>

			{ backfillPending > 0 && (
				<InlineNotice tone="info">
					{ sprintf(
						/* translators: %s: number of existing orders remaining in background backfill. */
						_n(
							'Background indexing is still running for %s existing order. Results may be incomplete until indexing finishes.',
							'Background indexing is still running for %s existing orders. Results may be incomplete until indexing finishes.',
							backfillPending,
							'mhm-order-finder'
						),
						formatCount( backfillPending )
					) }
				</InlineNotice>
			) }

			<Widget
				title={ __( 'Search Orders', 'mhm-order-finder' ) }
				icon="search"
			>
				<form className="mhmof-search-form" onSubmit={ handleSubmit }>
					<div className="mhmof-search-field">
						<label htmlFor="mhmof-search-input">
							{ __( 'Search term', 'mhm-order-finder' ) }
						</label>
						<input
							ref={ inputRef }
							id="mhmof-search-input"
							type="search"
							value={ input }
							maxLength={ maxTermLength }
							autoComplete="off"
							spellCheck={ false }
							placeholder={ __(
								'Phone, email, name, company, address, tracking number, or order number…',
								'mhm-order-finder'
							) }
							onChange={ ( event ) => setInput( event.target.value ) }
						/>
					</div>
					<button type="submit" className="button button-primary">
						{ loading
							? __( 'Searching…', 'mhm-order-finder' )
							: __( 'Search', 'mhm-order-finder' ) }
					</button>
					{ input && (
						<button
							type="button"
							className="button button-secondary"
							onClick={ handleClear }
						>
							{ __( 'Clear', 'mhm-order-finder' ) }
						</button>
					) }
				</form>

				<p className="mhmof-search-hint">
					{ __(
						'Sensitive contact values are masked in search results. Open Details on an order to view or copy full contact fields.',
						'mhm-order-finder'
					) }
				</p>

				{ shownFailure && (
					<InlineNotice
						tone="error"
						action={
							<button
								type="button"
								className="button button-secondary"
								onClick={ () =>
									runSearch( shownFailure.term, shownFailure.cursors )
								}
							>
								{ __( 'Try again', 'mhm-order-finder' ) }
							</button>
						}
					>
						{ shownFailure.message }
					</InlineNotice>
				) }

				{ shown && shown.ceilingReached && (
					<InlineNotice tone="warning">
						{ __(
							'Scanned the 1,000 most recent matching orders. Narrow your search term to locate older orders.',
							'mhm-order-finder'
						) }
					</InlineNotice>
				) }

				{ '' === term && (
					<p className="mhmof-empty">
						{ __(
							'Search by phone, email, name, company, address, tracking number, or order number.',
							'mhm-order-finder'
						) }
					</p>
				) }

				{ waiting && (
					<div className="mhmof-skeleton" aria-hidden="true">
						<span />
						<span />
						<span />
						<span />
					</div>
				) }

				{ shown && 0 === shown.rows.length && (
					<p className="mhmof-empty">
						{ describeEmptyPage( shown ) }
					</p>
				) }

				{ shown && shown.rows.length > 0 && (
					<OrderResultsTable
						rows={ shown.rows }
						term={ shown.term }
						busy={ loading }
						onOpenDetail={ handleOpenDetail }
					/>
				) }

				{ hasPages && (
					<nav
						className="mhmof-pagination"
						aria-label={ __( 'Search results pagination', 'mhm-order-finder' ) }
					>
						<button
							type="button"
							className="button button-secondary"
							disabled={ cursors.length < 2 }
							onClick={ () => runSearch( term, cursors.slice( 0, -1 ) ) }
						>
							{ __( 'Previous page', 'mhm-order-finder' ) }
						</button>
						<button
							type="button"
							className="button button-secondary"
							disabled={ ! shown.nextCursor }
							onClick={ () =>
								runSearch( term, [ ...cursors, shown.nextCursor ] )
							}
						>
							{ __( 'Next page', 'mhm-order-finder' ) }
						</button>
					</nav>
				) }
			</Widget>

			{ activeOrderId && (
				<OrderDetailDrawer
					key={ activeOrderId }
					detail={ activeDetail }
					loading={ detailLoading }
					error={ detailError }
					onClose={ handleCloseDetail }
				/>
			) }
		</div>
	);
}

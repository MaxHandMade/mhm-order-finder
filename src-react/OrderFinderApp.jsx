import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Notice from '../vendor/mhm/ui-core/src-react/components/Notice';
import Widget from '../vendor/mhm/ui-core/src-react/components/Widget';
import { fetchOrderDetail, searchOrders } from './api';
import OrderDetailDrawer from './OrderDetailDrawer';
import OrderResultsTable from './OrderResultsTable';

const DEBOUNCE_MS = 300;

/**
 * Main Order Finder admin React application.
 *
 * Implements:
 *   - Debounced POST search with AbortController stale-response cancellation (PRD 13).
 *   - Keyset cursor pagination stack (previous/next without offset duplicates).
 *   - Accessible aria-live status announcements (PRD 14).
 *   - Strict detail state clearing on drawer close and order switch (Obligation #9).
 *
 * @param {Object} props
 * @param {Object} [props.config]
 */
export default function OrderFinderApp( { config = {} } ) {
	const pageSize = Number( config.pageSize ) || 25;
	const maxTermLength = Number( config.maxTermLength ) || 200;

	const [ term, setTerm ] = useState( '' );
	const [ rows, setRows ] = useState( [] );
	const [ hasSearched, setHasSearched ] = useState( false );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ nextCursor, setNextCursor ] = useState( null );
	const [ hasMore, setHasMore ] = useState( false );
	const [ ceilingReached, setCeilingReached ] = useState( false );
	const [ cursorStack, setCursorStack ] = useState( [] );
	const [ backfillPending, setBackfillPending ] = useState(
		Number( config.backfillPending ) || 0
	);
	const [ announcement, setAnnouncement ] = useState( '' );

	// Detail drawer state (cleared to null immediately on close or order switch).
	const [ activeOrderId, setActiveOrderId ] = useState( null );
	const [ activeDetail, setActiveDetail ] = useState( null );
	const [ detailLoading, setDetailLoading ] = useState( false );
	const [ detailError, setDetailError ] = useState( null );

	const searchAbortRef = useRef( null );
	const detailAbortRef = useRef( null );
	const triggerButtonRef = useRef( null );

	const runSearch = useCallback(
		async ( searchTerm, cursor = null, stack = [] ) => {
			if ( searchAbortRef.current ) {
				searchAbortRef.current.abort();
			}

			const trimmed = searchTerm.trim();

			if ( '' === trimmed ) {
				setRows( [] );
				setHasSearched( false );
				setLoading( false );
				setError( null );
				setNextCursor( null );
				setHasMore( false );
				setCeilingReached( false );
				setCursorStack( [] );
				return;
			}

			const controller = new AbortController();
			searchAbortRef.current = controller;

			setLoading( true );
			setError( null );
			setAnnouncement( __( 'Searching orders…', 'mhm-order-finder' ) );

			try {
				const result = await searchOrders( {
					term: trimmed,
					cursor,
					limit: pageSize,
					signal: controller.signal,
				} );

				if ( controller.signal.aborted ) {
					return;
				}

				const found = Array.isArray( result.rows ) ? result.rows : [];
				setRows( found );
				setHasSearched( true );
				setNextCursor( result.next_cursor || null );
				setHasMore( Boolean( result.has_more ) );
				setCeilingReached( Boolean( result.ceiling_reached ) );
				setCursorStack( stack );

				if ( result.meta && 'number' === typeof result.meta.backfill_pending ) {
					setBackfillPending( result.meta.backfill_pending );
				}

				setAnnouncement(
					found.length === 0
						? __( 'No matching orders found.', 'mhm-order-finder' )
						: sprintf(
								/* translators: %d: number of matching orders shown on this page. */
								__( 'Showing %d matching orders.', 'mhm-order-finder' ),
								found.length
						  )
				);
			} catch ( err ) {
				if ( err && 'AbortError' === err.name ) {
					return;
				}

				const message =
					err && err.message
						? err.message
						: __( 'Unable to complete the order search.', 'mhm-order-finder' );
				setError( message );
				setAnnouncement( message );
			} finally {
				if ( searchAbortRef.current === controller ) {
					setLoading( false );
				}
			}
		},
		[ pageSize ]
	);

	// Debounced search whenever the user types.
	useEffect( () => {
		const timer = setTimeout( () => {
			runSearch( term, null, [] );
		}, DEBOUNCE_MS );

		return () => clearTimeout( timer );
	}, [ term, runSearch ] );

	// Cancel in-flight requests on unmount.
	useEffect( () => {
		return () => {
			if ( searchAbortRef.current ) {
				searchAbortRef.current.abort();
			}
			if ( detailAbortRef.current ) {
				detailAbortRef.current.abort();
			}
		};
	}, [] );

	const handleSubmit = ( event ) => {
		event.preventDefault();
		runSearch( term, null, [] );
	};

	const handleNextPage = () => {
		if ( ! hasMore || ! nextCursor ) {
			return;
		}

		const currentCursor =
			cursorStack.length > 0 ? cursorStack[ cursorStack.length - 1 ] : null;
		runSearch( term, nextCursor, [ ...cursorStack, currentCursor ] );
	};

	const handlePreviousPage = () => {
		if ( cursorStack.length === 0 ) {
			return;
		}

		const prevCursor = cursorStack[ cursorStack.length - 1 ];
		const nextStack = cursorStack.slice( 0, -1 );
		runSearch( term, prevCursor, nextStack );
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
			if ( err && 'AbortError' === err.name ) {
				return;
			}

			setDetailError(
				err && err.message
					? err.message
					: __( 'Unable to load order details.', 'mhm-order-finder' )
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

		if ( triggerButtonRef.current && triggerButtonRef.current.focus ) {
			triggerButtonRef.current.focus();
		}
	}, [] );

	return (
		<div className="mhmof-root">
			<header className="mhmof-header">
				<h1>{ __( 'Order Finder', 'mhm-order-finder' ) }</h1>
				<p className="mhmof-header__desc">
					{ __(
						'Find WooCommerce orders by order number, AST tracking code, phone, email, customer name, company, or address.',
						'mhm-order-finder'
					) }
				</p>
			</header>

			<div className="screen-reader-text" aria-live="polite" role="status">
				{ announcement }
			</div>

			{ backfillPending > 0 && (
				<Notice tone="info">
					{ sprintf(
						/* translators: %d: number of historical orders remaining in background backfill. */
						__(
							'Background indexing is still running for %d historical orders. Results may be incomplete until indexing finishes.',
							'mhm-order-finder'
						),
						backfillPending
					) }
				</Notice>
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
							id="mhmof-search-input"
							type="search"
							value={ term }
							maxLength={ maxTermLength }
							placeholder={ __(
								'Phone, email, tracking #, name, company, address, or order #…',
								'mhm-order-finder'
							) }
							onChange={ ( event ) => setTerm( event.target.value ) }
						/>
					</div>
					<button
						type="submit"
						className="button button-primary"
						disabled={ loading }
					>
						{ loading
							? __( 'Searching…', 'mhm-order-finder' )
							: __( 'Search', 'mhm-order-finder' ) }
					</button>
					{ term && (
						<button
							type="button"
							className="button button-secondary"
							onClick={ () => setTerm( '' ) }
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

				{ error && <Notice tone="error">{ error }</Notice> }

				{ ceilingReached && ! hasMore && (
					<Notice tone="warning">
						{ __(
							'Scanned the 1,000 most recent matching orders. Narrow your search term to locate older orders.',
							'mhm-order-finder'
						) }
					</Notice>
				) }

				{ ! loading && hasSearched && rows.length === 0 && ! error && (
					<p className="mhmof-empty">
						{ __( 'No matching orders found.', 'mhm-order-finder' ) }
					</p>
				) }

				{ rows.length > 0 && (
					<>
						<OrderResultsTable
							rows={ rows }
							onOpenDetail={ handleOpenDetail }
						/>
						{ ( cursorStack.length > 0 || hasMore ) && (
							<nav
								className="mhmof-pagination"
								aria-label={ __( 'Search results pagination', 'mhm-order-finder' ) }
							>
								<button
									type="button"
									className="button button-secondary"
									disabled={ loading || cursorStack.length === 0 }
									onClick={ handlePreviousPage }
								>
									{ __( 'Previous page', 'mhm-order-finder' ) }
								</button>
								<button
									type="button"
									className="button button-secondary"
									disabled={ loading || ! hasMore || ! nextCursor }
									onClick={ handleNextPage }
								>
									{ __( 'Next page', 'mhm-order-finder' ) }
								</button>
							</nav>
						) }
					</>
				) }
			</Widget>

			<OrderDetailDrawer
				orderId={ activeOrderId }
				detail={ activeDetail }
				loading={ detailLoading }
				error={ detailError }
				onClose={ handleCloseDetail }
				onAnnounce={ setAnnouncement }
			/>
		</div>
	);
}

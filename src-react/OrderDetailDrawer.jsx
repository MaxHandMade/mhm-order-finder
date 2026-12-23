import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import StatusBadge from '../vendor/mhm/ui-core/src-react/components/StatusBadge';
import InlineNotice from './InlineNotice';
import { statusToTone } from './statusTone';

const FOCUSABLE = 'a[href], button:not([disabled])';

/**
 * Put a full value shown in the drawer on the clipboard.
 *
 * @param {string} value Full value to copy.
 * @return {Promise<boolean>} Whether the browser accepted it.
 */
async function writeClipboard( value ) {
	try {
		await navigator.clipboard.writeText( value );
		return true;
	} catch ( _err ) {
		// Refused by the user or the browser, or the page is not served over HTTPS.
		return false;
	}
}

/**
 * Format an allowlisted structured address object into a readable line.
 *
 * @param {Object|null} addr
 * @return {string} Formatted address or empty string.
 */
function formatAddress( addr ) {
	if ( ! addr ) {
		return '';
	}

	return [
		addr.address_1,
		addr.address_2,
		addr.city,
		addr.state,
		addr.postcode,
		addr.country,
	]
		.filter( Boolean )
		.join( ', ' );
}

/**
 * Accessible slide-over order detail drawer.
 *
 * Security & a11y invariants (PRD 6.4, 14; Faz 0A obligation #9):
 *   - Focus moves into the dialog on open and Tab keeps it there; Escape or
 *     Close restores focus to the triggering row button.
 *   - Closing clears all full sensitive order data from parent state
 *     immediately; unmounted drawer leaves zero full PII in the DOM.
 *   - Quick-copy buttons exist ONLY here on displayed, authorized values. The
 *     confirmation is visible and never repeats the copied value.
 *
 * The parent mounts one drawer per order (`key`), so no state carries over.
 *
 * @param {Object}      props
 * @param {Object|null} props.detail
 * @param {boolean}     props.loading
 * @param {string|null} props.error
 * @param {Function}    props.onClose
 */
export default function OrderDetailDrawer( {
	detail,
	loading,
	error,
	onClose,
} ) {
	const dialogRef = useRef( null );
	const [ status, setStatus ] = useState( null );

	const copy = async ( value, confirmation ) => {
		// Emptied first so that copying the same value again is announced again.
		setStatus( null );
		const ok = await writeClipboard( value );
		setStatus( {
			tone: ok ? 'ok' : 'failed',
			message: ok
				? confirmation
				: __(
						'The value could not be copied. Select it and copy it by hand.',
						'mhm-order-finder'
				  ),
		} );
	};

	useEffect( () => {
		dialogRef.current.focus();
	}, [] );

	// Set after mounting: a live region that enters the page with its text
	// already in it is not announced. The sighted see the order appear, so
	// "loaded" is for screen readers only. Errors announce themselves.
	useEffect( () => {
		if ( loading ) {
			setStatus( {
				tone: 'loading',
				message: __( 'Loading order details…', 'mhm-order-finder' ),
			} );
		} else {
			setStatus(
				error
					? null
					: {
							tone: 'loaded',
							message: __( 'Order details loaded.', 'mhm-order-finder' ),
					  }
			);
		}
	}, [ loading, error ] );

	useEffect( () => {
		const onKeyDown = ( event ) => {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				onClose();
				return;
			}

			if ( 'Tab' !== event.key ) {
				return;
			}

			const dialog = dialogRef.current;
			const stops = dialog.querySelectorAll( FOCUSABLE );
			const first = stops[ 0 ];
			const last = stops[ stops.length - 1 ];
			const current = dialog.ownerDocument.activeElement;
			const outside = ! dialog.contains( current );

			if ( event.shiftKey && ( outside || current === first || current === dialog ) ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && ( outside || current === last ) ) {
				event.preventDefault();
				first.focus();
			}
		};

		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ onClose ] );

	const billingLine = formatAddress( detail ? detail.billing_address : null );
	const shippingLine = formatAddress( detail ? detail.shipping_address : null );

	return (
		<div
			className="mhmof-drawer-backdrop"
			onClick={ ( event ) => {
				if ( event.target === event.currentTarget ) {
					onClose();
				}
			} }
		>
			<div
				ref={ dialogRef }
				className="mhmof-drawer"
				role="dialog"
				aria-modal="true"
				aria-labelledby="mhmof-drawer-title"
				tabIndex={ -1 }
			>
				<header className="mhmof-drawer__header">
					<h2 id="mhmof-drawer-title" className="mhmof-drawer__title">
						{ detail
							? sprintf(
									/* translators: %s: WooCommerce order number. */
									__( 'Order #%s', 'mhm-order-finder' ),
									detail.order_number
							  )
							: __( 'Order Details', 'mhm-order-finder' ) }
					</h2>
					<button
						type="button"
						className="button button-secondary"
						onClick={ onClose }
					>
						{ __( 'Close', 'mhm-order-finder' ) }
					</button>
				</header>

				<div
					className={
						status && 'loaded' === status.tone
							? 'screen-reader-text'
							: `mhmof-drawer__status mhmof-drawer__status--${
									status ? status.tone : 'idle'
							  }`
					}
					role="status"
				>
					{ status && status.message }
				</div>

				<div className="mhmof-drawer__body">
					{ error && <InlineNotice tone="error">{ error }</InlineNotice> }

					{ ! loading && ! error && detail && (
						<>
							<section className="mhmof-drawer__section">
								<h3>{ __( 'Summary', 'mhm-order-finder' ) }</h3>
								<dl className="mhmof-dl">
									<div className="mhmof-dl__row">
										<dt>{ __( 'Status', 'mhm-order-finder' ) }</dt>
										<dd>
											<StatusBadge tone={ statusToTone( detail.status ) }>
												{ detail.status_label || detail.status }
											</StatusBadge>
										</dd>
									</div>
									<div className="mhmof-dl__row">
										<dt>{ __( 'Date', 'mhm-order-finder' ) }</dt>
										<dd>{ detail.date_created_display || '—' }</dd>
									</div>
									<div className="mhmof-dl__row">
										<dt>{ __( 'Total', 'mhm-order-finder' ) }</dt>
										<dd>{ detail.total_display }</dd>
									</div>
									<div className="mhmof-dl__row">
										<dt>{ __( 'Items', 'mhm-order-finder' ) }</dt>
										<dd>{ detail.items_count }</dd>
									</div>
									{ detail.payment_method_title && (
										<div className="mhmof-dl__row">
											<dt>{ __( 'Payment', 'mhm-order-finder' ) }</dt>
											<dd>{ detail.payment_method_title }</dd>
										</div>
									) }
								</dl>
							</section>

							<section className="mhmof-drawer__section">
								<h3>{ __( 'Customer & Contact', 'mhm-order-finder' ) }</h3>
								<dl className="mhmof-dl">
									<div className="mhmof-dl__row">
										<dt>{ __( 'Customer', 'mhm-order-finder' ) }</dt>
										<dd>{ detail.customer_name || '—' }</dd>
									</div>
									{ detail.company && (
										<div className="mhmof-dl__row">
											<dt>{ __( 'Company', 'mhm-order-finder' ) }</dt>
											<dd>{ detail.company }</dd>
										</div>
									) }
									{ detail.phone && (
										<div className="mhmof-dl__row">
											<dt>{ __( 'Phone', 'mhm-order-finder' ) }</dt>
											<dd>
												<span>{ detail.phone }</span>
												<button
													type="button"
													className="button button-small"
													onClick={ () =>
														copy(
															detail.phone,
															__(
																'Phone number copied to clipboard.',
																'mhm-order-finder'
															)
														)
													}
												>
													{ __( 'Copy phone', 'mhm-order-finder' ) }
												</button>
											</dd>
										</div>
									) }
									{ detail.email && (
										<div className="mhmof-dl__row">
											<dt>{ __( 'Email', 'mhm-order-finder' ) }</dt>
											<dd>
												<span>{ detail.email }</span>
												<button
													type="button"
													className="button button-small"
													onClick={ () =>
														copy(
															detail.email,
															__(
																'Email address copied to clipboard.',
																'mhm-order-finder'
															)
														)
													}
												>
													{ __( 'Copy email', 'mhm-order-finder' ) }
												</button>
											</dd>
										</div>
									) }
								</dl>
							</section>

							{ ( billingLine || shippingLine ) && (
								<section className="mhmof-drawer__section">
									<h3>{ __( 'Addresses', 'mhm-order-finder' ) }</h3>
									<dl className="mhmof-dl">
										{ billingLine && (
											<div className="mhmof-dl__row">
												<dt>{ __( 'Billing', 'mhm-order-finder' ) }</dt>
												<dd>{ billingLine }</dd>
											</div>
										) }
										{ shippingLine && (
											<div className="mhmof-dl__row">
												<dt>{ __( 'Shipping', 'mhm-order-finder' ) }</dt>
												<dd>{ shippingLine }</dd>
											</div>
										) }
									</dl>
								</section>
							) }

							{ Array.isArray( detail.tracking ) && detail.tracking.length > 0 && (
								<section className="mhmof-drawer__section">
									<h3>{ __( 'Shipment Tracking', 'mhm-order-finder' ) }</h3>
									<dl className="mhmof-dl">
										{ detail.tracking.map( ( item, index ) => (
											<div
												key={ `${ item.number }-${ index }` }
												className="mhmof-dl__row"
											>
												<dt>{ item.provider || __( 'Carrier', 'mhm-order-finder' ) }</dt>
												<dd>
													<span>{ item.number }</span>
													<button
														type="button"
														className="button button-small"
														onClick={ () =>
															copy(
																item.number,
																__(
																	'Tracking number copied to clipboard.',
																	'mhm-order-finder'
																)
															)
														}
													>
														{ __( 'Copy tracking', 'mhm-order-finder' ) }
													</button>
												</dd>
											</div>
										) ) }
									</dl>
								</section>
							) }
						</>
					) }
				</div>

				<footer className="mhmof-drawer__footer">
					<button
						type="button"
						className="button button-secondary"
						onClick={ onClose }
					>
						{ __( 'Close', 'mhm-order-finder' ) }
					</button>
					{ detail && detail.edit_url && (
						<a
							className="button button-primary"
							href={ detail.edit_url }
						>
							{ __( 'Open in WooCommerce', 'mhm-order-finder' ) }
						</a>
					) }
				</footer>
			</div>
		</div>
	);
}

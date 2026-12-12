import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Notice from '../vendor/mhm/ui-core/src-react/components/Notice';
import StatusBadge from '../vendor/mhm/ui-core/src-react/components/StatusBadge';
import { statusToTone } from './statusTone';

/**
 * Copy a full value shown in the authorized detail drawer and announce success
 * WITHOUT repeating the copied sensitive string in the status message (PRD 6.4).
 *
 * @param {string}   value        Full value to copy.
 * @param {string}   announcement Safe screen-reader/visual message without PII.
 * @param {Function} onAnnounce   Callback to push message into aria-live region.
 */
async function copySafely( value, announcement, onAnnounce ) {
	try {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			await navigator.clipboard.writeText( value );
			onAnnounce( announcement );
			return;
		}
	} catch ( _err ) {
		// Fall through to failure notice below.
	}

	onAnnounce( __( 'Clipboard access was denied by the browser.', 'mhm-order-finder' ) );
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
 *   - Focus moves into the dialog on open; Escape or Close restores focus to
 *     the triggering row button.
 *   - Closing clears all full sensitive order data from parent state
 *     immediately; unmounted drawer leaves zero full PII in the DOM.
 *   - Quick-copy buttons exist ONLY here on displayed, authorized values, and
 *     announcements never repeat the copied value.
 *
 * @param {Object}      props
 * @param {number|null} props.orderId
 * @param {Object|null} props.detail
 * @param {boolean}     props.loading
 * @param {string|null} props.error
 * @param {Function}    props.onClose
 * @param {Function}    props.onAnnounce
 */
export default function OrderDetailDrawer( {
	orderId,
	detail,
	loading,
	error,
	onClose,
	onAnnounce,
} ) {
	const dialogRef = useRef( null );

	useEffect( () => {
		if ( ! orderId ) {
			return undefined;
		}

		if ( dialogRef.current ) {
			dialogRef.current.focus();
		}

		const onKeyDown = ( event ) => {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				onClose();
			}
		};

		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'keydown', onKeyDown );
		};
	}, [ orderId, onClose ] );

	if ( ! orderId ) {
		return null;
	}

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

				<div className="mhmof-drawer__body">
					{ loading && (
						<p>{ __( 'Loading order details…', 'mhm-order-finder' ) }</p>
					) }

					{ error && <Notice tone="error">{ error }</Notice> }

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
										<dt>{ __( 'Total', 'mhm-order-finder' ) }</dt>
										<dd>
											{ detail.total } { detail.currency }
										</dd>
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
														copySafely(
															detail.phone,
															__(
																'Phone number copied to clipboard.',
																'mhm-order-finder'
															),
															onAnnounce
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
														copySafely(
															detail.email,
															__(
																'Email address copied to clipboard.',
																'mhm-order-finder'
															),
															onAnnounce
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
															copySafely(
																item.number,
																__(
																	'Tracking number copied to clipboard.',
																	'mhm-order-finder'
																),
																onAnnounce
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

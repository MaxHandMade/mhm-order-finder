import { __, _n, sprintf } from '@wordpress/i18n';
import StatusBadge from '../vendor/mhm/ui-core/src-react/components/StatusBadge';
import formatCount from './formatCount';
import OrderLink from './OrderLink';
import { fieldLabel, statusToTone } from './statusTone';

const TRACKING_SHOWN = 2;

/**
 * Masked tracking numbers for one row: the first few, then how many are left.
 * A number that ends like the search term comes first, so a search by tracking
 * number shows the ending that was typed.
 *
 * @param {Object}   props
 * @param {string[]} props.numbers Masked numbers, last four characters visible.
 * @param {string}   props.term    Search term the row answers.
 */
function MaskedTracking( { numbers, term } ) {
	const tail = term.replace( /[^a-z0-9]/gi, '' ).slice( -4 ).toUpperCase();
	const searched = ( number ) => 4 === tail.length && number.endsWith( tail );
	const shown = [
		...numbers.filter( searched ),
		...numbers.filter( ( number ) => ! searched( number ) ),
	].slice( 0, TRACKING_SHOWN );
	const left = numbers.length - shown.length;

	return (
		<>
			{ shown.map( ( number, index ) => (
				<div key={ index }>
					<small>{ fieldLabel( 'tracking' ) }</small>{ ' ' }
					<span dir="ltr">{ number }</span>
				</div>
			) ) }
			{ left > 0 && (
				<div>
					<small>
						{ sprintf(
							/* translators: %s: number of further tracking numbers on the order. */
							_n( '+%s more', '+%s more', left, 'mhm-order-finder' ),
							formatCount( left )
						) }
					</small>
				</div>
			) }
		</>
	);
}

/**
 * Masked search-result list table.
 *
 * Security invariant (PRD 6.4, Faz 0A obligation #6):
 *   - Renders ONLY masked sensitive values returned by the list endpoint.
 *   - Never renders hidden inputs, data-* attributes containing PII (data-label
 *     repeats the column heading for the narrow card layout), or copy
 *     buttons on list rows (quick-copy exists ONLY in the authorized detail
 *     drawer).
 *   - For `address` matches, displays ONLY the field badge ("Address") with no
 *     street or city text.
 *
 * A match names its field only: the value stands in its own column of the same
 * row. Values made of digits and masks are marked `dir="ltr"`, because a
 * right-to-left screen would otherwise print "•••• 4412" as "4412 ••••".
 *
 * The roles are spelled out because the card layout changes the display of the
 * table elements, and some browsers then stop exposing them as a table.
 *
 * @param {Object}   props
 * @param {Array}    props.rows
 * @param {string}   props.term         Search term the rows answer.
 * @param {boolean}  props.busy         Another page of the same search is loading.
 * @param {Function} props.onOpenDetail
 */
export default function OrderResultsTable( { rows, term, busy, onOpenDetail } ) {
	return (
		<div className="mhmof-table-wrap" aria-busy={ busy }>
			<table className="mhmof-table" role="table">
				<thead role="rowgroup">
					<tr role="row">
						<th role="columnheader" scope="col">{ __( 'Order', 'mhm-order-finder' ) }</th>
						<th role="columnheader" scope="col">{ __( 'Customer & Company', 'mhm-order-finder' ) }</th>
						<th role="columnheader" scope="col">{ __( 'Masked Contact', 'mhm-order-finder' ) }</th>
						<th role="columnheader" scope="col">{ __( 'Status', 'mhm-order-finder' ) }</th>
						<th role="columnheader" scope="col">{ __( 'Total', 'mhm-order-finder' ) }</th>
						<th role="columnheader" scope="col">{ __( 'Matched By', 'mhm-order-finder' ) }</th>
						<th role="columnheader" scope="col">{ __( 'Actions', 'mhm-order-finder' ) }</th>
					</tr>
				</thead>
				<tbody role="rowgroup">
					{ rows.map( ( row ) => (
						<tr key={ row.id } role="row">
							<td role="cell" data-label={ __( 'Order', 'mhm-order-finder' ) }>
								<strong dir="ltr">#{ row.order_number }</strong>
								{ row.date_created_display && (
									<div>
										<small>{ row.date_created_display }</small>
									</div>
								) }
							</td>
							<td role="cell" data-label={ __( 'Customer & Company', 'mhm-order-finder' ) }>
								<div>{ row.customer_name || '—' }</div>
								{ row.company && (
									<div>
										<small>{ row.company }</small>
									</div>
								) }
							</td>
							<td role="cell" data-label={ __( 'Masked Contact', 'mhm-order-finder' ) }>
								{ row.masked_phone && (
									<div>
										<span dir="ltr">{ row.masked_phone }</span>
									</div>
								) }
								{ row.masked_email && (
									<div>
										<span dir="ltr">{ row.masked_email }</span>
									</div>
								) }
								<MaskedTracking
									numbers={ row.masked_tracking || [] }
									term={ term }
								/>
							</td>
							<td role="cell" data-label={ __( 'Status', 'mhm-order-finder' ) }>
								<StatusBadge tone={ statusToTone( row.status ) }>
									{ row.status_label || row.status }
								</StatusBadge>
							</td>
							<td
								role="cell"
								className="mhmof-table__total"
								data-label={ __( 'Total', 'mhm-order-finder' ) }
							>
								{ row.total_display }
							</td>
							<td role="cell" data-label={ __( 'Matched By', 'mhm-order-finder' ) }>
								<ul className="mhmof-matches">
									{ ( row.match_summary || [] ).map( ( item ) => (
										<li
											key={ item.field }
											className={
												item.exact
													? 'mhmof-match-chip mhmof-match-chip--exact'
													: 'mhmof-match-chip'
											}
										>
											<span>{ fieldLabel( item.field ) }</span>
											{ item.exact && (
												<span>· { __( 'exact', 'mhm-order-finder' ) }</span>
											) }
										</li>
									) ) }
								</ul>
							</td>
							<td role="cell">
								<div className="mhmof-row-actions">
									<button
										type="button"
										className="button button-secondary button-small"
										aria-label={ sprintf(
											/* translators: %s: WooCommerce order number. */
											__( 'View details for order #%s', 'mhm-order-finder' ),
											row.order_number
										) }
										onClick={ ( event ) =>
											onOpenDetail( row.id, event.currentTarget )
										}
									>
										{ __( 'Details', 'mhm-order-finder' ) }
									</button>
									{ row.edit_url && (
										<OrderLink
											className="button button-link button-small"
											href={ row.edit_url }
										/>
									) }
								</div>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

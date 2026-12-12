import { __, sprintf } from '@wordpress/i18n';
import StatusBadge from '../vendor/mhm/ui-core/src-react/components/StatusBadge';
import { fieldLabel, statusToTone } from './statusTone';

/**
 * Masked search-result list table.
 *
 * Security invariant (PRD 6.4, Faz 0A obligation #6):
 *   - Renders ONLY masked sensitive values returned by the list endpoint.
 *   - Never renders hidden inputs, data-* attributes containing PII, or copy
 *     buttons on list rows (quick-copy exists ONLY in the authorized detail
 *     drawer).
 *   - For `address` matches, displays ONLY the field badge ("Address") with no
 *     street or city text.
 *
 * @param {Object}   props
 * @param {Array}    props.rows
 * @param {Function} props.onOpenDetail
 */
export default function OrderResultsTable( { rows, onOpenDetail } ) {
	return (
		<div className="mhmof-table-wrap">
			<table className="mhmof-table">
				<thead>
					<tr>
						<th scope="col">{ __( 'Order', 'mhm-order-finder' ) }</th>
						<th scope="col">{ __( 'Customer & Company', 'mhm-order-finder' ) }</th>
						<th scope="col">{ __( 'Masked Contact', 'mhm-order-finder' ) }</th>
						<th scope="col">{ __( 'Status', 'mhm-order-finder' ) }</th>
						<th scope="col">{ __( 'Total', 'mhm-order-finder' ) }</th>
						<th scope="col">{ __( 'Matched By', 'mhm-order-finder' ) }</th>
						<th scope="col">{ __( 'Actions', 'mhm-order-finder' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row ) => (
						<tr key={ row.id }>
							<td>
								<strong>#{ row.order_number }</strong>
								{ row.date_created_gmt && (
									<div>
										<small>{ row.date_created_gmt.slice( 0, 10 ) }</small>
									</div>
								) }
							</td>
							<td>
								<div>{ row.customer_name || '—' }</div>
								{ row.company && (
									<div>
										<small>{ row.company }</small>
									</div>
								) }
							</td>
							<td>
								{ row.masked_phone && <div>{ row.masked_phone }</div> }
								{ row.masked_email && <div>{ row.masked_email }</div> }
								{ Array.isArray( row.masked_tracking ) &&
									row.masked_tracking.length > 0 && (
										<div>{ row.masked_tracking.join( ', ' ) }</div>
									) }
							</td>
							<td>
								<StatusBadge tone={ statusToTone( row.status ) }>
									{ row.status_label || row.status }
								</StatusBadge>
							</td>
							<td>
								{ row.total } { row.currency }
							</td>
							<td>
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
											{ item.display && (
												<span>: { item.display }</span>
											) }
										</li>
									) ) }
								</ul>
							</td>
							<td>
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
										<a
											className="button button-link button-small"
											href={ row.edit_url }
										>
											{ __( 'Edit in WooCommerce', 'mhm-order-finder' ) }
										</a>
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

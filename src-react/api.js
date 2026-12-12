import apiFetch from '@wordpress/api-fetch';

/**
 * Search WooCommerce orders via POST body ONLY so PII terms never appear in
 * URLs, browser history, or web-server access logs (PRD 6.4, 10).
 *
 * @param {Object}      params
 * @param {string}      params.term
 * @param {string|null} [params.cursor]
 * @param {number}      [params.limit]
 * @param {AbortSignal} [params.signal]
 * @return {Promise<Object>} Search response payload.
 */
export function searchOrders( { term, cursor = null, limit = 25, signal } ) {
	const data = { term, limit };

	if ( cursor ) {
		data.cursor = cursor;
	}

	return apiFetch( {
		path: '/mhm-order-finder/v1/orders/search',
		method: 'POST',
		data,
		signal,
	} );
}

/**
 * Fetch the object-authorized allowlist detail for a single order.
 *
 * @param {number}      orderId
 * @param {Object}      [options]
 * @param {AbortSignal} [options.signal]
 * @return {Promise<Object>} Order detail payload.
 */
export function fetchOrderDetail( orderId, { signal } = {} ) {
	return apiFetch( {
		path: `/mhm-order-finder/v1/orders/${ encodeURIComponent( String( orderId ) ) }`,
		method: 'GET',
		signal,
	} );
}

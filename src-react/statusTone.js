import { __ } from '@wordpress/i18n';

/**
 * Map WooCommerce order status slugs onto ui-core StatusBadge tones.
 *
 * @param {string} status Order status slug without wc- prefix.
 * @return {'success'|'warning'|'danger'|'info'|'neutral'} Badge tone.
 */
export function statusToTone( status ) {
	switch ( status ) {
		case 'completed':
			return 'success';
		case 'processing':
			return 'info';
		case 'on-hold':
		case 'pending':
			return 'warning';
		case 'failed':
		case 'cancelled':
		case 'refunded':
			return 'danger';
		default:
			return 'neutral';
	}
}

/**
 * Human-readable translated labels for allowlisted match field keys.
 *
 * @param {string} fieldKey Search field identifier.
 * @return {string} Translated label.
 */
export function fieldLabel( fieldKey ) {
	switch ( fieldKey ) {
		case 'order_number':
			return __( 'Order number', 'mhm-order-finder' );
		case 'tracking':
			return __( 'Tracking', 'mhm-order-finder' );
		case 'phone':
			return __( 'Phone', 'mhm-order-finder' );
		case 'email':
			return __( 'Email', 'mhm-order-finder' );
		case 'name':
			return __( 'Customer', 'mhm-order-finder' );
		case 'company':
			return __( 'Company', 'mhm-order-finder' );
		case 'address':
			return __( 'Address', 'mhm-order-finder' );
		default:
			return fieldKey;
	}
}

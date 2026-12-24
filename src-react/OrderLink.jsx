import { __ } from '@wordpress/i18n';

/**
 * Link to the order in WooCommerce.
 *
 * It opens a new tab because the search cannot be brought back: the term is
 * kept neither in the URL nor in the browser, so the Back button would return
 * to an empty screen.
 *
 * @param {Object} props
 * @param {string} props.href
 * @param {string} props.className
 */
export default function OrderLink( { href, className } ) {
	return (
		<a className={ className } href={ href } target="_blank" rel="noopener">
			{ __( 'Open in WooCommerce', 'mhm-order-finder' ) }
			<span className="screen-reader-text">
				{ ' ' }
				{ __( '(opens in a new tab)', 'mhm-order-finder' ) }
			</span>
		</a>
	);
}

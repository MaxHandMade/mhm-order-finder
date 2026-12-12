import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ErrorBoundary from '../vendor/mhm/ui-core/src-react/components/ErrorBoundary';
import Notice from '../vendor/mhm/ui-core/src-react/components/Notice';
import OrderFinderApp from './OrderFinderApp';

const mountNode = document.getElementById( 'mhmorderfinder-app' );

if ( mountNode ) {
	const config =
		'undefined' !== typeof window && window.mhmOrderFinderConfig
			? window.mhmOrderFinderConfig
			: {};

	const root = createRoot( mountNode );
	root.render(
		<ErrorBoundary
			fallback={
				<Notice tone="error">
					{ __(
						'Order Finder encountered an unexpected display error. Reload the page to try again.',
						'mhm-order-finder'
					) }
				</Notice>
			}
		>
			<OrderFinderApp config={ config } />
		</ErrorBoundary>
	);
}

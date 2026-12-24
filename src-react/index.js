import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ErrorBoundary from '../vendor/mhm/ui-core/src-react/components/ErrorBoundary';
import InlineNotice from './InlineNotice';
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
				<InlineNotice tone="error">
					{ __(
						'MHM Order Finder encountered an unexpected display error. Reload the page to try again.',
						'mhm-order-finder'
					) }
				</InlineNotice>
			}
		>
			<OrderFinderApp config={ config } />
		</ErrorBoundary>
	);
}

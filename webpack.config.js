const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		'order-finder': path.resolve( __dirname, 'src-react/index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'assets/admin' ),
		filename: '[name].js',
		clean: false,
	},
	optimization: {
		...defaultConfig.optimization,
		// Keep shipped JS human-readable so WordPress.org reviewers and
		// PurityGateTest can inspect every line instead of flagging a minified blob.
		minimize: false,
	},
};

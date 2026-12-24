/*
 * Self-contained on purpose. @wordpress/scripts stopped shipping Jest, its
 * preset and its Babel transform, so everything the tests need is named here
 * and declared in package.json.
 */
module.exports = {
	testEnvironment: 'jsdom',
	roots: [ '<rootDir>/src-react' ],
	testMatch: [ '**/*.test.js', '**/*.test.jsx' ],
	setupFilesAfterEnv: [ '<rootDir>/src-react/test-setup.js' ],
	transform: {
		'\\.jsx?$': [
			'babel-jest',
			{ presets: [ '@wordpress/babel-preset-default' ] },
		],
	},
	transformIgnorePatterns: [
		'/node_modules/',
	],
	moduleNameMapper: {
		'^@wordpress/element$': 'react',
		'^@wordpress/i18n$': '<rootDir>/src-react/__mocks__/wp-i18n.js',
		'^@wordpress/api-fetch$': '<rootDir>/src-react/__mocks__/wp-api-fetch.js',
	},
};

const defaultConfig = require( '@wordpress/scripts/config/jest-unit.config' );

module.exports = {
	...defaultConfig,
	testEnvironment: 'jsdom',
	roots: [ '<rootDir>/src-react' ],
	testMatch: [ '**/*.test.js', '**/*.test.jsx' ],
	transformIgnorePatterns: [
		'/node_modules/',
	],
	moduleNameMapper: {
		'^@wordpress/element$': 'react',
		'^@wordpress/i18n$': '<rootDir>/src-react/__mocks__/wp-i18n.js',
		'^@wordpress/api-fetch$': '<rootDir>/src-react/__mocks__/wp-api-fetch.js',
	},
};

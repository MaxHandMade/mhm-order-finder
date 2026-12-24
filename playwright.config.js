const { defineConfig } = require( '@playwright/test' );

/*
 * Runs against the shop e2e/setup.sh serves. No retries: a test that passes on
 * the second try has found something, and a green run would hide it.
 */
module.exports = defineConfig( {
	testDir: './e2e',
	outputDir: './test-results',
	forbidOnly: Boolean( process.env.CI ),
	retries: 0,
	workers: 2,
	fullyParallel: true,
	timeout: 45000,
	expect: { timeout: 10000 },
	reporter: [ [ 'list' ] ],
	use: {
		baseURL: process.env.E2E_URL || 'http://localhost:8899',
		actionTimeout: 10000,
		locale: 'en-US',
		screenshot: 'only-on-failure',
		permissions: [ 'clipboard-read', 'clipboard-write' ],
	},
	projects: [
		{ name: 'sign-in', testMatch: '*.setup.js' },
		{ name: 'order-finder', testMatch: '*.spec.js', dependencies: [ 'sign-in' ] },
	],
} );

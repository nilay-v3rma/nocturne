import { defineConfig } from '@playwright/test';

export default defineConfig( {
	testDir: 'tests/e2e',
	globalSetup: './tests/e2e/setup.ts',
	workers: 1, // Tests share one WordPress.
	timeout: 60_000,
	reporter: 'list',
	use: {
		baseURL: 'https://nocturne.localhost:8443',
		ignoreHTTPSErrors: true, // Local certificate.
		channel: 'chrome',
		trace: 'retain-on-failure',
	},
} );

const { defineConfig, devices } = require('@playwright/test');

const baseURL = process.env.COKAMA_ST_BASE_URL || 'https://www.cokama.new';

module.exports = defineConfig({
	testDir: './tests/e2e',
	timeout: 90 * 1000,
	expect: { timeout: 15 * 1000 },
	fullyParallel: false,
	workers: 1,
	reporter: [['list']],
	use: {
		baseURL,
		ignoreHTTPSErrors: true,
		viewport: { width: 1440, height: 1000 },
		screenshot: 'only-on-failure',
		trace: 'retain-on-failure',
	},
	projects: [
		{ name: 'setup', testMatch: /auth\.setup\.js/ },
		{
			name: 'chromium',
			use: { ...devices['Desktop Chrome'], storageState: 'tests/e2e/.auth/state.json' },
			dependencies: ['setup'],
		},
	],
});

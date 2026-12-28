const { defineConfig } = require('@playwright/test');

if (!process.env.MW_INSTALL_PATH) {
	throw new Error('MW_INSTALL_PATH must point to the temporary MediaWiki installation');
}

module.exports = defineConfig( {
	testDir: './tests',
	fullyParallel: false,
	workers: 1,
	timeout: 60000,
	expect: {
		timeout: 15000,
	},
	outputDir: process.env.PLAYWRIGHT_RESULTS_DIR || '/tmp/altcha-playwright-results',
	use: {
		baseURL: process.env.MW_BASE_URL || 'http://127.0.0.1:4000',
		headless: true,
		actionTimeout: 15000,
		navigationTimeout: 30000,
	},
	webServer: {
		command: `${process.env.PHP_BIN || 'php'} -S 127.0.0.1:4000 -t "${process.env.MW_INSTALL_PATH}"`,
		url: 'http://127.0.0.1:4000/index.php',
		reuseExistingServer: !process.env.CI,
		timeout: 30000,
		stdout: 'pipe',
		stderr: 'pipe',
	},
} );

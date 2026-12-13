const { test: setup, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const user = process.env.COKAMA_ST_USER || 'cokama_e2e';
const pass = process.env.COKAMA_ST_PASS || 'CokamaE2E!2026';
const statePath = path.join(__dirname, '.auth', 'state.json');

setup('sign in to the local WordPress site', async ({ page }) => {
	fs.mkdirSync(path.dirname(statePath), { recursive: true });

	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(pass);
	await page.locator('#wp-submit').click();

	await page.waitForURL(/wp-admin/);
	await expect(page.locator('#wpadminbar')).toBeVisible();

	await page.context().storageState({ path: statePath });
});

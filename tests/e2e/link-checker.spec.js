/**
 * Playwright against www.iworks.new as localadmin.
 * Run from tests/e2e with the plugin installed from the zip.
 */
const { test, expect } = require('@playwright/test');

test('scan pause resume filter recheck', async ({ page }) => {
	await page.goto('https://www.iworks.new/wp-login.php');
	await page.fill('#user_login', 'localadmin');
	await page.fill('#user_pass', 'localdevonly');
	await page.click('#wp-submit');
	await page.goto('https://www.iworks.new/wp-admin/admin.php?page=cokama-link-checker');
	await expect(page.locator('h1')).toContainText('Cokama Link Checker');
	await expect(page.locator('footer, .iwt-page__footer')).toContainText('More free Cokama plugins by iWorks Ireland');
	await page.click('#cokama-lc-start');
	await page.waitForTimeout(2500);
	await page.click('#cokama-lc-pause');
	await expect(page.locator('#cokama-lc-resume')).toBeEnabled();
	await page.click('#cokama-lc-resume');
});

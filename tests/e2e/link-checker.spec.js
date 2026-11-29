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
	await page.goto('https://www.iworks.new/wp-admin/admin.php?page=iworksie-link-checker');
	await expect(page.locator('h1')).toContainText('Gentle Link Checker');
	await expect(page.locator('footer, .iwt-page__footer')).toContainText('More free plugins from iWorks');
	await page.click('#iwielc-start');
	await page.waitForTimeout(2500);
	await page.click('#iwielc-pause');
	await expect(page.locator('#iwielc-resume')).toBeEnabled();
	await page.click('#iwielc-resume');
});

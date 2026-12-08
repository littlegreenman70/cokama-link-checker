/**
 * Browser proof for Cokama Link Checker 1.0.1 on www.iworks.new.
 */
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require('/opt/homebrew/var/www/iworksie-health-check/tests/e2e/node_modules/playwright');
const { createAuthCookies } = require('/opt/homebrew/var/www/iworksie-health-check/tests/e2e/helpers/wp-auth.js');

const BASE = 'https://www.iworks.new';
const OUT = path.join(
	require('os').homedir(),
	'Downloads',
	'iworks-new-plugins',
	'screens',
	'cokama-link-checker',
	'1.0.1'
);
const HIDE = `
	#wpadminbar { display: none !important; }
	html.wp-toolbar { padding-top: 0 !important; }
	.notice:not(#cokama-lc-error) { display: none !important; }
	.update-nag, .e-notice, .elementor-message { display: none !important; }
`;

async function shot(page, name) {
	await page.addStyleTag({ content: HIDE });
	await page.screenshot({ path: path.join(OUT, name), fullPage: true });
	console.log('shot', name);
}

async function waitScan(page, timeoutMs) {
	const start = Date.now();
	while (Date.now() - start < timeoutMs) {
		const label = await page.locator('#cokama-lc-progress-label').innerText();
		if (/Scan finished/i.test(label)) {
			return;
		}
		await page.waitForTimeout(500);
	}
	throw new Error('scan did not finish: ' + (await page.locator('#cokama-lc-progress-label').innerText()));
}

(async () => {
	fs.mkdirSync(OUT, { recursive: true });
	const cookies = createAuthCookies('localadmin');
	const browser = await chromium.launch({ headless: true });
	const context = await browser.newContext({
		ignoreHTTPSErrors: true,
		viewport: { width: 1280, height: 800 },
		acceptDownloads: true,
	});
	await context.addCookies(cookies);

	const page = await context.newPage();
	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker', { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('#cokama-lc-start');
	await shot(page, '01-scan-tab.png');
	await page.click('#cokama-lc-start');
	await page.waitForTimeout(800);
	await shot(page, '02-scan-running.png');
	await waitScan(page, 60000);
	await shot(page, '03-scan-finished.png');

	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker&tab=results', { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('.wp-list-table');
	await shot(page, '04-results-first-scan.png');

	const postId = fs.readFileSync('/tmp/cokama-lc-fix-id.txt', 'utf8').trim();
	execFileSync(
		'wp',
		[
			'post',
			'update',
			postId,
			'--post_content=<p><a href="https://httpbingo.org/status/404">Home OK</a> <a href="https://httpbingo.org/redirect-to?url=https://httpbingo.org/status/404&amp;status_code=301">=HYPERLINK("https://evil.test")</a></p>',
			'--path=/opt/homebrew/var/www/www.iworks.new',
		],
		{ encoding: 'utf8' }
	);

	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker', { waitUntil: 'domcontentloaded' });
	await page.click('#cokama-lc-start');
	await waitScan(page, 60000);
	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker&tab=results', { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('.wp-list-table');
	await shot(page, '05-results-rescan-broken.png');

	// Two tabs: start another scan from two windows.
	const tabA = page;
	const tabB = await context.newPage();
	await tabA.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker', { waitUntil: 'domcontentloaded' });
	await tabB.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker', { waitUntil: 'domcontentloaded' });
	await Promise.all([
		tabA.click('#cokama-lc-start'),
		tabB.click('#cokama-lc-start'),
	]);
	await tabA.waitForTimeout(600);
	await shot(tabA, '06-two-tabs-a.png');
	await shot(tabB, '07-two-tabs-b.png');
	await waitScan(tabA, 60000);
	await tabB.close();

	await page.goto(BASE + '/wp-admin/admin.php?page=cokama-link-checker&tab=results', { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('.wp-list-table');
	await shot(page, '08-results-after-two-tabs.png');

	// CSV export
	const downloadPromise = page.waitForEvent('download', { timeout: 30000 });
	await page.locator('form[action*="admin-post.php"] input[type="submit"]').click();
	const download = await downloadPromise;
	const csvPath = path.join(OUT, 'export.csv');
	await download.saveAs(csvPath);
	const csv = fs.readFileSync(csvPath, 'utf8');
	fs.writeFileSync(path.join(OUT, 'export-snippet.txt'), csv.slice(0, 2000));
	console.log('csv has quoted hyperlink', csv.indexOf("'=HYPERLINK") !== -1);
	console.log('csv raw hyperlink unquoted', /(^|,)=HYPERLINK/m.test(csv));

	await browser.close();
	console.log('done');
})().catch((err) => {
	console.error(err);
	process.exit(1);
});

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const SITE = '/opt/homebrew/var/www/www.cokama.new';
const SHOTS = path.join(__dirname, '..', '..', 'docs', 'screenshots');
const FIXTURES = path.join(__dirname, '..', 'fixtures');
const LIST = '/wp-admin/admin.php?page=cokama-spreadsheet-tables';

function wp(args) {
	return execFileSync('wp', ['--path=' + SITE].concat(args), { encoding: 'utf8', maxBuffer: 10 * 1024 * 1024 }).trim();
}

function tableIds() {
	const ids = wp(['post', 'list', '--post_type=cokama_table', '--post_status=any', '--format=ids', '--posts_per_page=-1']);
	return ids ? ids.split(/\s+/).filter(Boolean) : [];
}

async function shot(page, name, options) {
	fs.mkdirSync(SHOTS, { recursive: true });
	await page.screenshot(Object.assign({ path: path.join(SHOTS, name), fullPage: true }, options || {}));
}

test.describe.configure({ mode: 'serial' });

test.describe('Cokama Spreadsheet Tables', () => {
	test('empty state screenshot', async ({ page }) => {
		const ids = tableIds();
		try {
			for (const id of ids) {
				wp(['post', 'update', id, '--post_status=trash']);
			}
			await page.goto(LIST);
			await expect(page.getByText('No tables yet')).toBeVisible();
			await shot(page, '02-empty-state.png');
		} finally {
			for (const id of ids) {
				wp(['post', 'update', id, '--post_status=publish']);
			}
		}
	});

	test('the list renders', async ({ page }) => {
		await page.goto(LIST);
		await expect(page.getByRole('heading', { name: 'Tables' })).toBeVisible();
		await expect(page.locator('.wp-list-table')).toBeVisible();
		await shot(page, '01-tables-list.png');
	});

	test('wizard imports a spreadsheet and the front end works', async ({ page }) => {
		const title = 'E2E Sales ' + Date.now();

		await page.goto(LIST + '&action=add');
		await expect(page.locator('.cokama-st-step[data-step="1"]')).toBeVisible();
		await shot(page, '03-wizard-step-1.png');

		await page.locator('#cokama-st-file').setInputFiles(path.join(FIXTURES, 'sortable.csv'));
		await page.locator('.cokama-st-next[data-next="2"]').click();
		await expect(page.locator('.cokama-st-step[data-step="2"]')).toBeVisible();
		await shot(page, '04-wizard-step-2.png');

		await page.locator('#cokama-st-title').fill(title);
		await page.locator('.cokama-st-next[data-next="3"]').click();
		await expect(page.locator('.cokama-st-step[data-step="3"]')).toBeVisible();
		await shot(page, '05-wizard-step-3.png');

		await page.locator('input[name="cokama-st-preset"][value="striped"]').check();
		await page.locator('input[name="cokama-st-phone"][value="cards"]').check();
		await page.locator('#cokama-st-sort').check();
		await page.locator('#cokama-st-search').check();
		await page.locator('#cokama-st-paging').check();
		await page.locator('#cokama-st-rows').fill('5');
		await expect(page.locator('#cokama-st-preview-3 table')).toBeVisible();
		await shot(page, '05b-wizard-step-3-preview.png');

		await page.locator('.cokama-st-next[data-next="4"]').click();
		await expect(page.locator('.cokama-st-step[data-step="4"]')).toBeVisible();
		const shortcode = (await page.locator('#cokama-st-done-shortcode').textContent()).trim();
		expect(shortcode).toMatch(/^\[cokama_table id="\d+"\]$/);
		await shot(page, '06-wizard-step-4.png');

		const id = shortcode.match(/id="(\d+)"/)[1];
		const pageId = wp([
			'post', 'create',
			'--post_type=page',
			'--post_status=publish',
			'--post_title=' + title,
			'--post_content=' + shortcode,
			'--porcelain',
		]);
		const url = wp(['eval', 'echo get_permalink(' + pageId + ');']);

		await page.goto(url);
		const wrapper = page.locator('#cokama-table-' + id);
		await expect(wrapper).toBeVisible();
		await expect(wrapper).toHaveClass(/cokama-st--preset-striped/);
		await expect(wrapper).toHaveClass(/cokama-st--phone-cards/);
		await expect(wrapper.locator('table caption')).not.toBeEmpty();
		await expect(wrapper.locator('.cokama-st__search input')).toBeVisible();
		await expect(wrapper.locator('.cokama-st__pager')).toBeVisible();
		await shot(page, '07-frontend-desktop.png');

		const search = wrapper.locator('.cokama-st__search input');
		await search.fill('zzzz-no-such-value');
		await expect(wrapper.locator('.cokama-st__no-results')).toBeVisible();
		await search.fill('');
		await expect(wrapper.locator('tbody tr:visible').first()).toBeVisible();

		const sortable = wrapper.locator('thead th[data-key] .cokama-st__sort').first();
		await sortable.click();
		await expect(wrapper.locator('thead th[aria-sort="ascending"], thead th[aria-sort="descending"]')).toHaveCount(1);
		await shot(page, '07b-frontend-sorted.png');

		const priceSort = wrapper.locator('thead th[data-key="price"] .cokama-st__sort');
		await priceSort.click();
		await expect(wrapper.locator('thead th[data-key="price"]')).toHaveAttribute('aria-sort', 'ascending');
		await expect(wrapper.locator('tbody tr:not(.cokama-st__row--hidden)').first().locator('td').nth(1)).toContainText('0.80');

		const labelBefore = await wrapper.locator('.cokama-st__page').textContent();
		await wrapper.getByRole('button', { name: /next page/i }).click();
		const labelAfter = await wrapper.locator('.cokama-st__page').textContent();
		expect(labelAfter).not.toBe(labelBefore);

		await page.setViewportSize({ width: 390, height: 844 });
		await page.reload();
		await expect(page.locator('#cokama-table-' + id)).toBeVisible();
		await expect(page.locator('#cokama-table-' + id + ' td').first()).toHaveCSS('display', 'block');
		await shot(page, '08-frontend-phone-cards.png');

		fs.writeFileSync(path.join(__dirname, '.auth', 'table-id.txt'), id);
	});

	test('re-import append adds rows and keeps the style', async ({ page }) => {
		const id = fs.readFileSync(path.join(__dirname, '.auth', 'table-id.txt'), 'utf8').trim();

		await page.goto(LIST + '&action=reimport&table=' + id);
		await expect(page.getByRole('heading', { name: /Re-import/ })).toBeVisible();
		await page.locator('#cokama-st-reimport-file').setInputFiles(path.join(FIXTURES, 'sortable.csv'));
		await page.locator('input[name="mode"][value="append"]').check();
		await page.getByRole('button', { name: 'Re-import', exact: true }).click();
		await page.waitForURL(LIST + '*');

		const row = page.locator('tr', { hasText: '[cokama_table id="' + id + '"]' });
		await expect(row).toContainText(/2[0-9] rows/);
		await expect(row).toContainText('4 columns');
	});

	test('a broken file shows a clear error', async ({ page }) => {
		await page.goto(LIST + '&action=add');
		await page.locator('#cokama-st-file').setInputFiles(path.join(FIXTURES, 'bad.xlsx'));
		await page.locator('.cokama-st-next[data-next="2"]').click();
		await expect(page.locator('#cokama-st-errors')).toBeVisible();
		await expect(page.locator('#cokama-st-errors')).not.toBeEmpty();
		await shot(page, '09-wizard-error.png');
	});

	test('a local URL is refused with a clear message', async ({ page }) => {
		await page.goto(LIST + '&action=add');
		await page.locator('input[name="cokama-st-source"][value="url"]').check();
		await page.locator('#cokama-st-url').fill(
			'https://www.cokama.new/wp-content/plugins/cokama-spreadsheet-tables/tests/fixtures/styled.xlsx'
		);
		await page.locator('.cokama-st-next[data-next="2"]').click();
		await expect(page.locator('#cokama-st-errors')).toBeVisible();
		await expect(page.locator('#cokama-st-errors')).toContainText('Private and local addresses cannot be imported');
		await shot(page, '10-wizard-local-url-refused.png');
	});
});

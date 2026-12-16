const { test, expect } = require('@playwright/test');
const path = require('path');
const { wp, enableGerman, assertNoEnglish, assertLayout } = require('./helpers/german');

let restore = null;
let tableId = 0;
let pageUrl = '';

test.describe.configure({ mode: 'serial' });

test.describe('German translation proof', () => {
	test.beforeAll(() => {
		restore = enableGerman('cokama-spreadsheet-tables');
		const fixture = path.join(__dirname, '..', 'fixtures', 'sortable.csv');
		const out = wp(['eval-file', path.join(__dirname, 'helpers', 'make-tables.php')], {
			env: Object.assign({}, process.env, {
				COKAMA_CAPTURE_TABLES: JSON.stringify([
					{
						title: 'German table ' + Date.now(),
						file: fixture,
						settings: { search: true, sort: true, paging: true, rows_per_page: 5 },
					},
				]),
			}),
		});
		tableId = Number(JSON.parse(out)[0]);
		if (!(tableId > 0)) {
			throw new Error('Could not create a table fixture.');
		}
		const content = '[cokama_table id="' + tableId + '" search="1" sort="1" paging="1"]';
		const existing = wp(['post', 'list', '--post_type=page', '--name=cokama-german-table', '--field=ID', '--format=ids']);
		let pageId;
		if (existing) {
			pageId = Number(existing.split(/\s+/)[0]);
			wp(['post', 'update', String(pageId), '--post_content=' + content, '--post_status=publish']);
		} else {
			pageId = Number(wp([
				'post', 'create',
				'--post_type=page',
				'--post_status=publish',
				'--post_title=German translation proof',
				'--post_name=cokama-german-table',
				'--post_content=' + content,
				'--porcelain',
			]));
		}
		pageUrl = wp(['eval', 'echo get_permalink(' + pageId + ');']);
	});

	test.afterAll(() => {
		if (restore) {
			restore();
		}
	});

	test('admin screen is German and labels do not clip', async ({ page }) => {
		await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables');
		const wrap = page.locator('.cokama-st-list');
		await expect(wrap).toBeVisible();
		await expect(page.getByRole('heading', { name: 'Tabellen', exact: true })).toBeVisible();
		await expect(wrap.getByText('Tabelle hinzufügen', { exact: true }).first()).toBeVisible();
		await assertNoEnglish(page, '.cokama-st-list', [
			'Each table stays in step with the spreadsheet you imported.',
			'No tables yet',
		]);
		const proof = await assertLayout(page, '.cokama-st-list');
		console.log('DE tables admin layout proof ' + JSON.stringify(proof));
	});

	test('front end is German and pagination labels do not clip', async ({ page }) => {
		await page.goto(pageUrl);
		const table = page.locator('#cokama-table-' + tableId);
		await expect(table).toBeVisible();
		const search = table.locator('.cokama-st__search input');
		await expect(search).toHaveAttribute('aria-label', 'Durchsuchen Sie diese Tabelle');
		await expect(table.getByRole('button', { name: 'Vorherige Seite' })).toBeVisible();
		await expect(table.getByRole('button', { name: 'Nächste Seite' })).toBeVisible();
		await assertNoEnglish(page, '#cokama-table-' + tableId, [
			'Search this table',
			'Previous page',
			'Next page',
			'Scroll sideways to see more columns.',
		]);
		const proof = await assertLayout(page, '#cokama-table-' + tableId);
		console.log('DE tables front end layout proof ' + JSON.stringify(proof));
	});
});

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const SITE = '/opt/homebrew/var/www/www.cokama.new';
const SHOTS = path.join(__dirname, '..', '..', 'docs', 'screenshots');

function wp(args) {
	return execFileSync('wp', ['--path=' + SITE].concat(args), { encoding: 'utf8', maxBuffer: 10 * 1024 * 1024 }).trim();
}

async function shot(page, name, fullPage) {
	fs.mkdirSync(SHOTS, { recursive: true });
	await page.screenshot({ path: path.join(SHOTS, name), fullPage: fullPage !== false });
}

function pageOnce(title, content) {
	const existing = wp(['post', 'list', '--post_type=page', '--post_status=publish', '--title=' + title, '--format=ids']);
	const id = existing ? existing.split(/\s+/)[0] : wp([
		'post', 'create',
		'--post_type=page',
		'--post_status=publish',
		'--post_title=' + title,
		'--post_content=' + content,
		'--porcelain',
	]);
	if (existing && content) {
		wp(['post', 'update', id, '--post_content=' + content]);
	}
	return id;
}

test('timetable fixture on desktop and phone', async ({ page }) => {
	const content = '[cokama_table id="6992"]';
	const id = pageOnce('E2E timetable', content);
	const url = wp(['eval', 'echo get_permalink(' + id + ');']);

	await page.goto(url);
	await expect(page.locator('.cokama-st__table')).toBeVisible();
	await shot(page, '11-timetable-desktop.png');

	await page.setViewportSize({ width: 390, height: 844 });
	await page.reload();
	await expect(page.locator('.cokama-st__table')).toBeVisible();
	await shot(page, '12-timetable-phone.png');
});

test('plugin settings and re-import screens', async ({ page }) => {
	await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables-settings');
	await expect(page.getByRole('heading', { name: 'Table settings' })).toBeVisible();
	await shot(page, '15-settings.png');

	await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables&action=reimport&table=6992');
	await expect(page.getByRole('heading', { name: /Re-import/ })).toBeVisible();
	await shot(page, '16-reimport.png');
});

test('Elementor widget renders on the front end', async ({ page }) => {
	const id = pageOnce('E2E Elementor table', '');

	const data = [
		{
			id: 'a1b2c3d4',
			elType: 'section',
			settings: [],
			elements: [
				{
					id: 'e5f6a7b8',
					elType: 'column',
					settings: { _column_size: 100 },
					elements: [
						{
							id: 'c9d0e1f2',
							elType: 'widget',
							widgetType: 'cokama-table',
							settings: { cokama_st_table_id: 6992 },
						},
					],
				},
			],
		},
	];

	const json = JSON.stringify(data);
	const php = [
		'$data = ' + JSON.stringify(json) + ';',
		'update_post_meta(' + id + ', "_elementor_data", wp_slash($data));',
		'update_post_meta(' + id + ', "_elementor_edit_mode", "builder");',
		'update_post_meta(' + id + ', "_elementor_template_type", "wp-page");',
		'update_post_meta(' + id + ', "_elementor_version", ELEMENTOR_VERSION);',
		'delete_post_meta(' + id + ', "_elementor_css");',
	].join(' ');
	wp(['eval', php]);
	wp(['elementor', 'flush-css']);

	const url = wp(['eval', 'echo get_permalink(' + id + ');']);
	await page.goto(url);
	await expect(page.locator('.elementor-widget-cokama-table')).toBeVisible();
	await shot(page, '13-elementor-frontend.png');

	await page.goto('/wp-admin/post.php?post=' + id + '&action=elementor');
	await page.locator('.elementor-panel').first().waitFor({ timeout: 30000 });
	await page.waitForTimeout(3000);
	await shot(page, '14-elementor-editor.png', false);
});

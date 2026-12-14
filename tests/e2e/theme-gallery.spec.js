const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const SITE = '/opt/homebrew/var/www/www.cokama.new';
const ROOT = path.join(__dirname, '..', '..');
const SHOTS = path.join(ROOT, 'docs', 'screenshots');
const THEMES = ['clean', 'minimal', 'striped', 'bold', 'dark', 'soft', 'keep'];

function wp(args) {
	return execFileSync('wp', ['--path=' + SITE, '--allow-root'].concat(args), { encoding: 'utf8' }).trim();
}

function tableId() {
	const id = wp(['post', 'list', '--post_type=cokama_table', '--title=Community hall prices', '--field=ID', '--format=ids', '--posts_per_page=1']);
	if (!id) {
		throw new Error('Community hall prices table is missing');
	}
	return id.split(/\s+/)[0];
}

function ensurePage(theme, id) {
	const slug = 'cokama-theme-gallery-' + theme;
	const shortcode = theme === 'keep' ? '[cokama_table id="' + id + '"]' : '[cokama_table id="' + id + '" theme="' + theme + '"]';
	const existing = wp(['post', 'list', '--post_type=page', '--name=' + slug, '--field=ID', '--format=ids']);
	if (existing) {
		wp(['post', 'update', existing.split(/\s+/)[0], '--post_content=' + shortcode]);
		return existing.split(/\s+/)[0];
	}
	return wp(['post', 'create', '--post_type=page', '--post_title=Theme gallery ' + theme, '--post_name=' + slug, '--post_status=publish', '--post_content=' + shortcode, '--porcelain']);
}

test.use({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, ignoreHTTPSErrors: true });

test('theme gallery from real front-end pages with CSS and JS', async ({ page }) => {
	test.setTimeout(120000);
	fs.mkdirSync(SHOTS, { recursive: true });
	const id = tableId();
	wp(['eval', 'update_post_meta(' + id + ', "_cokama_st_settings", array_merge((array) get_post_meta(' + id + ', "_cokama_st_settings", true), array("accent"=>"#2271b1")));']);
	wp(['eval', 'update_post_meta(' + id + ', "_cokama_stp_options", array("exports"=>array("csv"=>1,"xlsx"=>1,"copy"=>1,"print"=>1),"scope"=>"all","filters"=>array(array("column"=>"room","type"=>"select")),"live"=>0));']);

	for (const theme of THEMES) {
		const pageId = ensurePage(theme, id);
		await page.goto('/?page_id=' + pageId, { waitUntil: 'networkidle' });
		await page.locator('.cokama-st').first().waitFor();
		await page.locator('.cokama-st__tools .cokama-stp-controls').waitFor();
		await page.waitForTimeout(400);

		const info = await page.evaluate(() => {
			const root = document.querySelector('.cokama-st');
			const wrap = root.querySelector('.cokama-stp-controls');
			const tools = root.querySelector('.cokama-st__tools');
			const search = root.querySelector('.cokama-st__search input');
			const select = root.querySelector('.cokama-stp-filter select');
			const button = root.querySelector('.cokama-stp-export');
			const table = root.querySelector('.cokama-st__table');
			const visible = (el) => {
				if (!el) {
					return false;
				}
				const s = window.getComputedStyle(el);
				const r = el.getBoundingClientRect();
				return s.display !== 'none' && s.visibility !== 'hidden' && r.width > 1 && r.height > 1;
			};
			const text = document.body.innerText || '';
			const bad = /E2E|\d{10}/.test(text);
			const rects = [search, select, button, wrap, tools, table].map((el) => {
				if (!el) {
					return null;
				}
				const r = el.getBoundingClientRect();
				return { tag: el.tagName, top: Math.round(r.top), bottom: Math.round(r.bottom), left: Math.round(r.left), width: Math.round(r.width), height: Math.round(r.height) };
			});
			const cs = (el) => window.getComputedStyle(el);
			return {
				bad,
				rootBg: cs(root).backgroundColor,
				visible: [search, select, button, wrap].every(visible),
				search: { bg: cs(search).backgroundColor, border: cs(search).borderTopColor, height: Math.round(search.getBoundingClientRect().height) },
				select: { bg: cs(select).backgroundColor, border: cs(select).borderTopColor, height: Math.round(select.getBoundingClientRect().height) },
				button: { bg: cs(button).backgroundColor, color: cs(button).color, border: cs(button).borderTopColor, height: Math.round(button.getBoundingClientRect().height) },
				controlsAboveTable: wrap.getBoundingClientRect().bottom <= table.getBoundingClientRect().top + 1,
				oneRow: tools.getBoundingClientRect().height <= 90 && search.getBoundingClientRect().top < wrap.getBoundingClientRect().bottom && wrap.getBoundingClientRect().top < search.getBoundingClientRect().bottom,
				rects
			};
		});
		console.log('GALLERY ' + theme + ' ' + JSON.stringify(info));
		expect(info.bad).toBeFalsy();
		expect(info.visible).toBeTruthy();
		expect(info.controlsAboveTable).toBeTruthy();
		expect(info.oneRow).toBeTruthy();
		expect(info.search.height).toBeGreaterThanOrEqual(34);
		expect(info.select.height).toBeGreaterThanOrEqual(34);
		expect(info.button.height).toBeGreaterThanOrEqual(34);
		await page.locator('.cokama-st').first().screenshot({ path: path.join(SHOTS, 'theme-' + theme + '.png') });
		console.log('Saved theme-' + theme + '.png');
	}
});

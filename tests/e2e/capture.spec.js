const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { addCaptureCss: addSharedCaptureCss, assertNoLicenceBar } = require('./helpers/capture-helper');

/**
 * Screenshot capture for the wordpress.org listing.
 *
 * Run with: COKAMA_CAPTURE=1 npx playwright test tests/e2e/capture.spec.js
 *
 * The spec builds clean, realistic content on the local site: three tables with
 * real names, pages that show them, and an Elementor page. Other plugins' admin
 * notices and the cookie banner are suppressed by a capture-only mu-plugin that
 * only acts when `cokama_capture=1` is in the URL.
 */

const SITE = '/opt/homebrew/var/www/www.cokama.new';
const ROOT = path.join(__dirname, '..', '..');
const SHOTS = path.join(ROOT, 'docs', 'screenshots');
const FIXTURES = path.join(__dirname, '..', 'fixtures');
const PAGES = ['Community hall prices', 'Opening hours', 'Class timetable', 'Elementor example'];

function wp(args) {
	return execFileSync('wp', ['--path=' + SITE].concat(args), {
		encoding: 'utf8',
		maxBuffer: 20 * 1024 * 1024,
		env: Object.assign({}, process.env),
	}).trim();
}

function pageId(title) {
	const ids = wp(['post', 'list', '--post_type=page', '--post_status=any', '--title=' + title, '--format=ids', '--posts_per_page=-1']);
	return ids ? ids.split(/\s+/)[0] : '';
}

function makeTable(spec) {
	const env = Object.assign({}, process.env, { COKAMA_CAPTURE_TABLES: JSON.stringify([spec]) });
	const out = execFileSync('wp', ['--path=' + SITE, 'eval-file', path.join(__dirname, 'helpers', 'make-tables.php')], {
		encoding: 'utf8',
		env,
	}).trim();
	return JSON.parse(out)[0];
}

function ensurePage(title, content) {
	const existing = pageId(title);
	if (existing) {
		wp(['post', 'update', existing, '--post_content=' + content, '--post_status=publish']);
		return existing;
	}
	return wp([
		'post', 'create',
		'--post_type=page',
		'--post_status=publish',
		'--post_title=' + title,
		'--post_content=' + content,
		'--porcelain',
	]);
}

async function consent(page) {
	await page.context().addCookies([
		{ name: 'cmplz_banner-status', value: 'dismissed', domain: 'www.cokama.new', path: '/' },
		{ name: 'cmplz_consent_status', value: 'allow', domain: 'www.cokama.new', path: '/' },
		{ name: 'cmplz_functional', value: 'allow', domain: 'www.cokama.new', path: '/' },
		{ name: 'cmplz_statistics', value: 'deny', domain: 'www.cokama.new', path: '/' },
		{ name: 'cmplz_preferences', value: 'deny', domain: 'www.cokama.new', path: '/' },
		{ name: 'cmplz_marketing', value: 'deny', domain: 'www.cokama.new', path: '/' },
	]);
}

const FORBIDDEN = [
	'#cmplz-cookiebanner-container',
	'#cmplz-manage-consent',
	'.cmplz-cookiebanner',
	'.cmplz-manage-consent:not(.cokama-footer-cookie-settings)',
	'.e-notice',
	'#e-admin-top-bar .e-admin-top-bar__notice',
	'.notice:not(.cokama-notice)',
	'.elementor-license-banner',
	'#elementor-notice-bar',
	'.e-notice-bar',
	'.jupiterx-corner-buttons',
];

/**
 * Refuse to capture a page with another plugin's notice or a cookie box on it.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function assertClean(page) {
	await page.addStyleTag({ content: '.jupiterx-corner-buttons,.cmplz-btn.cmplz-manage-consent{display:none!important}' });
	const visible = await page.evaluate((selectors) => {
		const seen = [];
		selectors.forEach((selector) => {
			Array.prototype.forEach.call(document.querySelectorAll(selector), (node) => {
				const style = window.getComputedStyle(node);
				const box = node.getBoundingClientRect();
				if (style.display === 'none' || style.visibility === 'hidden' || box.width === 0 || box.height === 0) {
					return;
				}
				seen.push(selector + ' :: ' + node.className);
			});
		});
		return seen;
	}, FORBIDDEN);

	if (visible.length) {
		throw new Error('A notice or cookie box is visible, refusing to screenshot: ' + visible.join(' | '));
	}

	const foreign = await page.evaluate(() => {
		const isVisible = (node) => {
			const style = window.getComputedStyle(node);
			const box = node.getBoundingClientRect();
			return style.display !== 'none' && style.visibility !== 'hidden' && Number(style.opacity) !== 0 && box.width > 0 && box.height > 0;
		};
		const overlaps = (a, b) => !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);
		const roots = Array.from(document.querySelectorAll('.cokama-st'));
		const overlays = [];
		Array.prototype.forEach.call(document.querySelectorAll('body *'), (node) => {
			const style = window.getComputedStyle(node);
			if (style.position !== 'fixed' && style.position !== 'sticky') {
				return;
			}
			if (node.closest('#wpadminbar, #adminmenuwrap, #adminmenuback, #adminmenu, #wpfooter, header, nav, .site-header, .cokama-st, .cokama-st-wrap, #elementor-panel')) {
				return;
			}
			if (!isVisible(node)) {
				return;
			}
			const box = node.getBoundingClientRect();
			if (box.width * box.height < 2500) {
				return;
			}
			if (roots.length && !roots.some((root) => overlaps(box, root.getBoundingClientRect()))) {
				return;
			}
			overlays.push(node.tagName + '#' + node.id + '.' + node.className);
		});
		const badText = [];
		const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
		let textNode;
		while ((textNode = walker.nextNode())) {
			const text = (textNode.nodeValue || '').trim();
			const parent = textNode.parentElement;
			if (!text || !parent || !isVisible(parent) || parent.closest('.cokama-st, .cokama-st-wrap, #wpadminbar, #adminmenu, #adminmenuwrap, #elementor-panel')) {
				continue;
			}
			if (!/\b(accept|cookie)\b/i.test(text)) {
				continue;
			}
			const box = parent.getBoundingClientRect();
			let fixed = false;
			let cursor = parent;
			while (cursor && cursor !== document.body) {
				const style = window.getComputedStyle(cursor);
				if (style.position === 'fixed' || style.position === 'sticky') {
					fixed = true;
					break;
				}
				cursor = cursor.parentElement;
			}
			const inPluginArea = roots.some((root) => overlaps(box, root.getBoundingClientRect()));
			if (roots.length && !fixed && !inPluginArea) {
				continue;
			}
			badText.push(text.slice(0, 140));
		}
		return { overlays, badText };
	});

	if (foreign.overlays.length) {
		throw new Error('A fixed or sticky element overlaps the plugin: ' + foreign.overlays.join(' | '));
	}
	if (foreign.badText.length) {
		throw new Error('Cookie or accept text outside the plugin: ' + foreign.badText.join(' | '));
	}
}

async function assertNoUnwantedContent(page) {
	const problems = await page.evaluate(() => {
		const visible = (node) => {
			const style = window.getComputedStyle(node);
			const box = node.getBoundingClientRect();
			return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0' && box.width > 0 && box.height > 0;
		};
		const badText = [];
		const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
		let node;
		while ((node = walker.nextNode())) {
			const text = (node.nodeValue || '').trim();
			if (!text || !node.parentElement || !visible(node.parentElement)) {
				continue;
			}
			if (/Activate Your License|Activate your license/i.test(text) || /E2E|\d{10}/.test(text)) {
				badText.push(text.slice(0, 160));
			}
		}
		const pink = [];
		document.querySelectorAll('body *').forEach((element) => {
			if (!visible(element)) {
				return;
			}
			const bg = window.getComputedStyle(element).backgroundColor || '';
			const match = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([0-9.]+))?\)/);
			if (!match) {
				return;
			}
			const r = Number(match[1]);
			const g = Number(match[2]);
			const alpha = match[4] === undefined ? 1 : Number(match[4]);
			const box = element.getBoundingClientRect();
			// A licence bar is a wide horizontal band, not a small red badge.
			if (alpha > 0.05 && r > 180 && g < 80 && box.width >= 200 && box.height >= 20 && box.width * box.height >= 8000) {
				pink.push(element.tagName + '.' + element.className + ' ' + bg);
			}
		});
		return { badText, pink };
	});
	if (problems.badText.length) {
		throw new Error('Unwanted visible text: ' + problems.badText.join(' | '));
	}
	if (problems.pink.length) {
		throw new Error('Pink/magenta background visible: ' + problems.pink.slice(0, 8).join(' | '));
	}
	await addSharedCaptureCss(page);
	await assertNoLicenceBar(page, 'spreadsheet-tables');
}

async function shot(page, name, options) {
	fs.mkdirSync(SHOTS, { recursive: true });
	await assertClean(page);
	await assertNoUnwantedContent(page);
	await page.screenshot(Object.assign({ path: path.join(SHOTS, name) }, options || {}));
}

function captureUrl(url) {
	return url + (url.indexOf('?') === -1 ? '?' : '&') + 'cokama_capture=1';
}

async function cropShot(page, selector, name, pad = 36) {
	await assertClean(page);
	await assertNoUnwantedContent(page);
	const rect = await page.locator(selector).first().evaluate((el) => {
		const box = el.getBoundingClientRect();
		return { x: box.x + window.scrollX, y: box.y + window.scrollY, width: box.width, height: box.height };
	});
	const viewport = page.viewportSize();
	const x = Math.max(0, Math.round(rect.x - pad));
	const y = Math.max(0, Math.round(rect.y - pad));
	const width = Math.min(viewport.width - x, Math.round(rect.width + pad * 2));
	await page.screenshot({
		path: path.join(SHOTS, name),
		fullPage: true,
		clip: { x, y, width, height: Math.round(rect.height + pad * 2) },
	});
}

function readIds() {
	return JSON.parse(fs.readFileSync(path.join(__dirname, '.auth', 'capture-ids.json'), 'utf8'));
}

function writeIds(ids) {
	fs.writeFileSync(path.join(__dirname, '.auth', 'capture-ids.json'), JSON.stringify(ids));
}

test.describe.configure({ mode: 'serial' });

test.describe('wordpress.org screenshots', () => {
	test.skip('1' !== process.env.COKAMA_CAPTURE, 'Set COKAMA_CAPTURE=1 to capture screenshots.');

	test.beforeAll(() => {
		fs.mkdirSync(SHOTS, { recursive: true });
		wp(['eval', 'foreach (get_posts(array("post_type" => "cokama_table", "post_status" => "any", "posts_per_page" => -1)) as $p) { wp_delete_post($p->ID, true); }']);
		for (const title of PAGES.concat(['E2E timetable', 'E2E Elementor table'])) {
			const id = pageId(title);
			if (id) {
				wp(['post', 'delete', id, '--force']);
			}
		}
		wp(['eval', 'foreach (get_posts(array("post_type" => "page", "post_status" => "any", "posts_per_page" => -1)) as $p) { if (preg_match("/E2E|\\d{10}/i", $p->post_title)) { wp_delete_post($p->ID, true); } }']);
		wp(['transient', 'delete', 'cokama_st_usage_map']);
		// Capture the screens the way a long-time user sees them: the one-time
		// "Get Pro" line dismissed.
		wp(['eval', '$u = get_user_by("login", "cokama_e2e"); if ($u) { update_user_meta($u->ID, "cokama_st_pro_dismissed", 1); } update_user_meta(1, "cokama_st_pro_dismissed", 1);']);
	});

	test('empty state', async ({ page }) => {
		await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables&cokama_capture=1');
		await expect(page.getByText('No tables yet')).toBeVisible();
		await shot(page, '03-empty-state.png');
	});

	test('wizard creates the price list', async ({ page }) => {
		await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables&action=add&cokama_capture=1');
		await expect(page.locator('.cokama-st-step[data-step="1"]')).toBeVisible();
		await page.locator('#cokama-st-file').setInputFiles(path.join(FIXTURES, 'styled.xlsx'));
		await page.locator('#cokama-st-header-rows').selectOption('2');
		await shot(page, '04-wizard-step-1.png');
		await page.locator('.cokama-st-next[data-next="2"]').click();
		await expect(page.locator('.cokama-st-step[data-step="2"]')).toBeVisible();
		await page.locator('#cokama-st-title').fill('Community hall prices');
		await shot(page, '05-wizard-step-2.png');

		await page.locator('.cokama-st-next[data-next="3"]').click();
		await expect(page.locator('.cokama-st-step[data-step="3"]')).toBeVisible();
		await page.locator('input[name="cokama-st-preset"][value="keep"]').check();
		await page.locator('input[name="cokama-st-phone"][value="scroll"]').check();
		await expect(page.locator('#cokama-st-preview-3 table')).toBeVisible();
		await shot(page, '06-wizard-step-3.png');

		await page.locator('.cokama-st-next[data-next="4"]').click();
		await expect(page.locator('.cokama-st-step[data-step="4"]')).toBeVisible();
		const shortcode = (await page.locator('#cokama-st-done-shortcode').textContent()).trim();
		expect(shortcode).toMatch(/^\[cokama_table id="\d+"\]$/);
		await shot(page, '07-wizard-step-4.png');

		writeIds({ prices: Number(shortcode.match(/id="(\d+)"/)[1]) });
	});

	test('fill the list and the pages', async ({ page }) => {
		const prices = readIds().prices;

		const hours = makeTable({
			title: 'Opening hours',
			file: path.join(FIXTURES, 'opening-hours.csv'),
			settings: {
				preset: 'striped',
				phone: 'cards',
				rows_per_page: 25,
				sticky_header: true,
				sticky_first: true,
				sort: true,
				search: true,
				paging: true,
				show_updated: true,
			},
		});
		const timetable = makeTable({
			title: 'Class timetable',
			file: path.join(FIXTURES, 'classes-timetable.xlsx'),
			settings: {
				preset: 'bordered',
				phone: 'scroll',
				rows_per_page: 25,
				sticky_header: true,
				sort: true,
				search: true,
				paging: true,
				show_updated: true,
			},
		});

		ensurePage('Community hall prices', '[cokama_table id="' + prices + '"]');
		ensurePage('Opening hours', '[cokama_table id="' + hours + '"]');
		ensurePage('Class timetable', '[cokama_table id="' + timetable + '"]');
		writeIds({ prices, hours, timetable });

		wp(['transient', 'delete', 'cokama_st_usage_map']);
		await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables&cokama_capture=1');
		await expect(page.locator('.wp-list-table')).toBeVisible();
		await expect(page.getByText('Class timetable').first()).toBeVisible();
		await shot(page, '02-tables-list.png');
	});

	test('keep the spreadsheet look on the front end', async ({ page }) => {
		const { prices } = readIds();
		const url = wp(['eval', 'echo get_permalink(' + pageId('Community hall prices') + ');']);
		await consent(page);
		await page.goto(captureUrl(url));
		await expect(page.locator('#cokama-table-' + prices)).toBeVisible();
		await cropShot(page, '#cokama-table-' + prices, '01-keep-look-desktop.png');
	});

	test('striped table on desktop and phone', async ({ page }) => {
		const { hours } = readIds();
		const url = wp(['eval', 'echo get_permalink(' + pageId('Opening hours') + ');']);
		await consent(page);
		await page.goto(captureUrl(url));
		await expect(page.locator('#cokama-table-' + hours)).toBeVisible();
		await cropShot(page, '#cokama-table-' + hours, '08-frontend-striped-desktop.png');

		await page.setViewportSize({ width: 390, height: 844 });
		await page.goto(captureUrl(url));
		await expect(page.locator('#cokama-table-' + hours + ' td').first()).toHaveCSS('display', 'block');
		await cropShot(page, '#cokama-table-' + hours, '09-frontend-phone-cards.png', 16);
	});

	test('class timetable on desktop and phone', async ({ page }) => {
		const { timetable } = readIds();
		const url = wp(['eval', 'echo get_permalink(' + pageId('Class timetable') + ');']);
		await consent(page);
		await page.goto(captureUrl(url));
		await expect(page.locator('#cokama-table-' + timetable)).toBeVisible();
		await cropShot(page, '#cokama-table-' + timetable, '11-class-timetable-desktop.png');

		await page.setViewportSize({ width: 390, height: 844 });
		await page.goto(captureUrl(url));
		await expect(page.locator('#cokama-table-' + timetable)).toBeVisible();
		await cropShot(page, '#cokama-table-' + timetable, '12-class-timetable-phone.png', 16);
	});

	test('Elementor widget', async ({ page }) => {
		const { prices } = readIds();
		const id = ensurePage('Elementor example', '');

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
								settings: { cokama_st_table_id: prices },
							},
						],
					},
				],
			},
		];

		const php = [
			'$data = ' + JSON.stringify(JSON.stringify(data)) + ';',
			'update_post_meta(' + id + ', "_elementor_data", wp_slash($data));',
			'update_post_meta(' + id + ', "_elementor_edit_mode", "builder");',
			'update_post_meta(' + id + ', "_elementor_template_type", "wp-page");',
			'update_post_meta(' + id + ', "_elementor_version", ELEMENTOR_VERSION);',
			'delete_post_meta(' + id + ', "_elementor_css");',
		].join(' ');
		wp(['eval', php]);
		wp(['elementor', 'flush-css']);

		const url = wp(['eval', 'echo get_permalink(' + id + ');']);
		await consent(page);
		await page.goto(captureUrl(url));
		await expect(page.locator('.elementor-widget-cokama-table')).toBeVisible();
		await cropShot(page, '.elementor-widget-cokama-table', '10-elementor-frontend.png');
	});

	test('settings and re-import screens', async ({ page }) => {
		const { prices } = readIds();
		await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables-settings&cokama_capture=1');
		await expect(page.getByRole('heading', { name: 'Table settings' })).toBeVisible();
		await shot(page, '13-settings.png');

		await page.goto('/wp-admin/admin.php?page=cokama-spreadsheet-tables&action=reimport&table=' + prices + '&cokama_capture=1');
		await expect(page.getByRole('heading', { name: /Re-import/ })).toBeVisible();
		await shot(page, '14-reimport.png');
	});

	test('German admin and front end screenshots', async () => {
		execFileSync('node', [path.join(__dirname, 'capture-german.js')], { stdio: 'inherit' });
	});
});

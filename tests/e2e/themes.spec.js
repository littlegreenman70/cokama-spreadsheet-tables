const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');

const SITE = '/opt/homebrew/var/www/www.cokama.new';
const THEMES = ['clean', 'minimal', 'striped', 'bold', 'dark', 'soft'];

const CAPTURE_CSS = [
	'#cmplz-cookiebanner-container,#cmplz-manage-consent,.cmplz-cookiebanner,.cmplz-manage-consent{display:none!important}',
	'.jupiterx-corner-buttons{display:none!important}'
].join('\n');

async function assertNoForeignOverlay(page) {
	const problems = await page.evaluate(() => {
		const visible = (node) => {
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
			if (node.closest('#wpadminbar, #adminmenuwrap, #adminmenuback, #adminmenu, #wpfooter, header, nav, .site-header, .cokama-st, .cokama-st-wrap')) {
				return;
			}
			if (!visible(node)) {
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
			if (!text || !parent || !visible(parent) || parent.closest('.cokama-st, .cokama-st-wrap, #wpadminbar, #adminmenu, #adminmenuwrap')) {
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
			if (!fixed && !inPluginArea) {
				continue;
			}
			badText.push(text.slice(0, 140));
		}
		return { overlays, badText };
	});
	if (problems.overlays.length) {
		throw new Error('A fixed or sticky element overlaps the plugin: ' + problems.overlays.join(' | '));
	}
	if (problems.badText.length) {
		throw new Error('Cookie or accept text overlaps the plugin: ' + problems.badText.join(' | '));
	}
}
const ACCENTS = ['#2271b1', '#ffe066'];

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

function setAccent(id, accent) {
	const php = '$s = get_post_meta(' + id + ', "_cokama_st_settings", true); if (!is_array($s)) { $s = array(); } $s["accent"] = "' + accent + '"; update_post_meta(' + id + ', "_cokama_st_settings", $s);';
	wp(['eval', php]);
}

function ensurePage(theme, id) {
	const slug = 'cokama-theme-check-' + theme;
	const content = '[cokama_table id="' + id + '" theme="' + theme + '"]';
	const existing = wp(['post', 'list', '--post_type=page', '--name=' + slug, '--field=ID', '--format=ids']);
	if (existing) {
		wp(['post', 'update', existing.split(/\s+/)[0], '--post_content=' + content]);
		return existing.split(/\s+/)[0];
	}
	return wp(['post', 'create', '--post_type=page', '--post_title=Theme check ' + theme, '--post_name=' + slug, '--post_status=publish', '--post_content=' + content, '--porcelain']);
}

test('every theme passes AA for all block text and styles its controls', async ({ page }) => {
	test.setTimeout(180000);
	const id = tableId();
	// Make sure the visitor controls are configured for the test table.
	wp(['eval', 'update_post_meta(' + id + ', "_cokama_stp_options", array("exports"=>array("csv"=>1,"xlsx"=>1,"copy"=>1,"print"=>1),"scope"=>"all","filters"=>array(array("column"=>"room","type"=>"select")),"live"=>0));']);
	let lastAccent = '';
	try {
		for (const accent of ACCENTS) {
			for (const theme of THEMES) {
				if (accent !== lastAccent) {
					setAccent(id, accent);
					lastAccent = accent;
				}
				const pageId = ensurePage(theme, id);
				await page.goto('/?page_id=' + pageId, { waitUntil: 'networkidle' });
				await page.locator('.cokama-st').first().waitFor();
				await page.locator('.cokama-st__tools .cokama-stp-controls').waitFor();
				await page.waitForTimeout(300);

				const result = await page.evaluate(() => {
					const root = document.querySelector('.cokama-st');
					const parse = (value) => {
						const m = String(value || '').match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([0-9.]+))?\)/);
						if (!m) {
							return null;
						}
						return [Number(m[1]), Number(m[2]), Number(m[3]), m[4] === undefined ? 1 : Number(m[4])];
					};
					const channel = (v) => {
						const s = v / 255;
						return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
					};
					const lum = (rgb) => 0.2126 * channel(rgb[0]) + 0.7152 * channel(rgb[1]) + 0.0722 * channel(rgb[2]);
					const ratio = (a, b) => {
						const la = lum(a);
						const lb = lum(b);
						return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
					};
					const effectiveBg = (el) => {
						const layers = [];
						let node = el;
						while (node && node.nodeType === 1) {
							const c = parse(window.getComputedStyle(node).backgroundColor);
							if (c && c[3] > 0.001) {
								layers.push(c);
								if (c[3] >= 0.99) {
									break;
								}
							}
							node = node.parentElement;
						}
						let out = [255, 255, 255];
						for (let i = layers.length - 1; i >= 0; i -= 1) {
							const c = layers[i];
							out = [
								Math.round(c[0] * c[3] + out[0] * (1 - c[3])),
								Math.round(c[1] * c[3] + out[1] * (1 - c[3])),
								Math.round(c[2] * c[3] + out[2] * (1 - c[3]))
							];
						}
						return out;
					};
					const visible = (el) => {
						const style = window.getComputedStyle(el);
						const rect = el.getBoundingClientRect();
						if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0 || rect.width < 1 || rect.height < 1) {
							return false;
						}
						if (el.closest('[hidden]') || el.closest('.screen-reader-text')) {
							return false;
						}
						return true;
					};
					const label = (el) => el.tagName.toLowerCase() + (el.className ? '.' + String(el.className).trim().split(/\s+/).join('.') : '');
					const seen = new Set();
					const samples = [];
					const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
					let node;
					while ((node = walker.nextNode())) {
						const text = (node.nodeValue || '').trim();
						const el = node.parentElement;
						if (!text || !el || !visible(el) || seen.has(el)) {
							continue;
						}
						seen.add(el);
						const cs = window.getComputedStyle(el);
						const fg = parse(cs.color);
						const bg = effectiveBg(el);
						if (!fg) {
							continue;
						}
						samples.push({ label: label(el), text: text.slice(0, 50), ratio: Number(ratio(fg, bg).toFixed(2)), color: cs.color, bg });
					}
					root.querySelectorAll('input, select, button').forEach((el) => {
						if (!visible(el)) {
							return;
						}
						const cs = window.getComputedStyle(el);
						const fg = parse(cs.color);
						const bg = effectiveBg(el);
						if (fg) {
							samples.push({ label: label(el) + ' [control]', text: (el.value || el.textContent || el.tagName).slice(0, 50), ratio: Number(ratio(fg, bg).toFixed(2)), color: cs.color, bg });
						}
					});
					const min = samples.reduce((a, b) => (a.ratio <= b.ratio ? a : b), samples[0]);
					const failing = samples.filter((s) => s.ratio < 4.5);
					const rootStyle = window.getComputedStyle(root);
					const tools = root.querySelector('.cokama-st__tools');
					const table = root.querySelector('.cokama-st__table');
					const select = root.querySelector('.cokama-stp-filter select');
					const button = root.querySelector('.cokama-stp-export');
					const search = root.querySelector('.cokama-st__search input');
					const toolsRect = tools.getBoundingClientRect();
					const tableRect = table.getBoundingClientRect();
					const searchRect = search.getBoundingClientRect();
					const controlsRect = root.querySelector('.cokama-stp-controls').getBoundingClientRect();
					const controls = [select, button, search].map((el) => {
						const cs = window.getComputedStyle(el);
						return {
							tag: el.tagName,
							bg: cs.backgroundColor,
							color: cs.color,
							borderStyle: cs.borderTopStyle,
							borderWidth: cs.borderTopWidth,
							borderColor: cs.borderTopColor,
							radius: cs.borderTopLeftRadius,
							padding: cs.padding,
							minHeight: cs.minHeight,
							height: Math.round(el.getBoundingClientRect().height),
							fontFamily: cs.fontFamily
						};
					});
					return {
						samples: samples.length,
						min,
						failing,
						rootBg: rootStyle.backgroundColor,
						rootFont: rootStyle.fontFamily,
						controls,
						oneRowAbove: toolsRect.bottom <= tableRect.top + 1 && controlsRect.bottom <= tableRect.top + 1 && searchRect.top < controlsRect.bottom && controlsRect.top < searchRect.bottom,
						darkTargets: ['.cokama-st__caption', '.cokama-st__updated', '.cokama-stp-filter span'].map((sel) => {
							const el = root.querySelector(sel);
							if (!el) {
								return { sel, visible: false };
							}
							const cs = window.getComputedStyle(el);
							const fg = parse(cs.color);
							const bg = effectiveBg(el);
							return { sel, visible: visible(el), ratio: fg ? Number(ratio(fg, bg).toFixed(2)) : 0, color: cs.color };
						})
					};
				});

				await page.addStyleTag({ content: CAPTURE_CSS });
				await page.waitForTimeout(120);
				await assertNoForeignOverlay(page);
				console.log('THEME ' + theme + ' accent ' + accent + ' samples=' + result.samples + ' min=' + JSON.stringify(result.min) + ' rootBg=' + result.rootBg + ' oneRowAbove=' + result.oneRowAbove + ' controls=' + JSON.stringify(result.controls));
				if (theme === 'dark') {
					console.log('DARK TARGETS ' + accent + ' ' + JSON.stringify(result.darkTargets));
				}
				expect(result.failing, theme + ' ' + accent + ' failing: ' + JSON.stringify(result.failing.slice(0, 5))).toEqual([]);
				expect(result.min.ratio, theme + ' ' + accent + ' minimum contrast').toBeGreaterThanOrEqual(4.5);
				expect(result.controls.every((c) => parseFloat(c.borderWidth) >= 1 && c.borderStyle === 'solid' && c.borderColor !== 'rgba(0, 0, 0, 0)' && c.padding !== '0px')).toBeTruthy();
				expect(result.controls.every((c) => c.height >= 30 && c.fontFamily === result.rootFont)).toBeTruthy();
				expect(result.oneRowAbove).toBeTruthy();
				if (theme === 'dark') {
					expect(result.rootBg).not.toBe('rgba(0, 0, 0, 0)');
					for (const target of result.darkTargets) {
						expect(target.visible).toBeTruthy();
						expect(target.ratio).toBeGreaterThanOrEqual(4.5);
					}
				}
			}
		}
	} finally {
		setAccent(id, '#2271b1');
	}
});

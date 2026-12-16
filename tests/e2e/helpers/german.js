'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const WP = process.env.COKAMA_WP_PATH || '/opt/homebrew/var/www/www.cokama.new';
const SITE = process.env.COKAMA_DE_SITE_URL || 'https://www.cokama.new';
const ROOT = path.resolve(__dirname, '..', '..', '..');

function wp(args, options) {
	return execFileSync('wp', args.concat(['--path=' + WP]), Object.assign({
		encoding: 'utf8',
		maxBuffer: 60 * 1024 * 1024,
	}, options || {})).trim();
}

function evalPhp(code) {
	return wp(['eval', code]);
}

function enableGerman(domain) {
	let previous = '';
	try {
		previous = wp(['option', 'get', 'WPLANG']);
	} catch (error) {
		previous = '';
	}
	const source = path.join(ROOT, 'languages');
	const target = path.join(WP, 'wp-content', 'languages', 'plugins');
	fs.mkdirSync(target, { recursive: true });
	const copied = [];
	if (fs.existsSync(source)) {
		fs.readdirSync(source).forEach((file) => {
			if (!file.startsWith(domain + '-de_DE') || !/\.(mo|json)$/.test(file)) {
				return;
			}
			const destination = path.join(target, file);
			if (!fs.existsSync(destination)) {
				fs.copyFileSync(path.join(source, file), destination);
				copied.push(destination);
			}
		});
	}
	wp(['option', 'update', 'WPLANG', 'de_DE']);
	try {
		wp(['cache', 'flush']);
	} catch (error) {
		// Object cache plugin is optional on the local site.
	}
	return function restore() {
		try {
			wp(['option', 'update', 'WPLANG', previous || '']);
		} catch (error) {
			// Restore is best effort.
		}
		try {
			wp(['cache', 'flush']);
		} catch (error) {
			// Object cache plugin is optional on the local site.
		}
		copied.forEach((file) => {
			try {
				fs.unlinkSync(file);
			} catch (error) {
				// Already removed.
			}
		});
	};
}

async function visibleText(page, scope) {
	return page.evaluate((selector) => {
		const root = selector ? document.querySelector(selector) : document.body;
		return root ? (root.innerText || '') : '';
	}, scope || '');
}

async function assertNoEnglish(page, scope, phrases) {
	const text = (await visibleText(page, scope)).toLowerCase();
	const hits = phrases.filter((phrase) => text.includes(phrase.toLowerCase()));
	if (hits.length) {
		throw new Error('English UI text still visible in ' + scope + ': ' + hits.join(' | '));
	}
	return { checked: phrases.length };
}

async function assertLayout(page, scope) {
	const proof = await page.evaluate((selector) => {
		const root = document.querySelector(selector);
		if (!root) {
			return { missing: selector, checked: 0, clipped: [], offscreen: [] };
		}
		const visible = (node) => {
			const style = window.getComputedStyle(node);
			const box = node.getBoundingClientRect();
			return style.display !== 'none' && style.visibility !== 'hidden' && Number(style.opacity) !== 0 && box.width > 0 && box.height > 0;
		};
		const nodes = root.querySelectorAll('button, a.button, .button, [role="tab"], .cokama-tt__chip, .cokama-st__chip, th');
		const clipped = [];
		const offscreen = [];
		let checked = 0;
		nodes.forEach((node) => {
			if (!visible(node)) {
				return;
			}
			checked += 1;
			const text = (node.innerText || node.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 60);
			if (node.scrollWidth > node.clientWidth + 1 || node.scrollHeight > node.clientHeight + 1) {
				clipped.push(node.tagName + ' "' + text + '" ' + node.scrollWidth + 'x' + node.scrollHeight + ' > ' + node.clientWidth + 'x' + node.clientHeight);
			}
			const box = node.getBoundingClientRect();
			if (box.left < -1 || box.right > window.innerWidth + 1) {
				offscreen.push(node.tagName + ' "' + text + '" ' + Math.round(box.left) + '..' + Math.round(box.right));
			}
		});
		return { checked: checked, clipped: clipped, offscreen: offscreen };
	}, scope);
	if (proof.missing) {
		throw new Error('Layout scope missing: ' + proof.missing);
	}
	if (!proof.checked) {
		throw new Error('No visible controls found in ' + scope);
	}
	if (proof.clipped.length) {
		throw new Error('Clipped text with German labels in ' + scope + ': ' + proof.clipped.join(' | '));
	}
	if (proof.offscreen.length) {
		throw new Error('Overflow off screen with German labels in ' + scope + ': ' + proof.offscreen.join(' | '));
	}
	return proof;
}

async function captureGerman(config) {
	const { chromium } = require('@playwright/test');
	const restore = enableGerman(config.domain);
	const browser = await chromium.launch();
	const cleanCss = '#cmplz-cookiebanner-container,#cmplz-manage-consent,.cmplz-cookiebanner,.cmplz-manage-consent,.notice:not(.cokama-notice),.e-notice,.elementor-license-banner,#elementor-notice-bar,.e-notice-bar,.jupiterx-corner-buttons,#wpadminbar{display:none!important}';
	try {
		fs.mkdirSync(config.outDir, { recursive: true });
		if (config.auth && !fs.existsSync(config.auth)) {
			execFileSync('npx', ['playwright', 'test', 'tests/e2e/auth.setup.js'], { cwd: ROOT, stdio: 'inherit' });
		}
		const adminContext = await browser.newContext({
			baseURL: config.baseURL || SITE,
			viewport: { width: 1440, height: 1000 },
			ignoreHTTPSErrors: true,
			storageState: config.auth,
		});
		const adminPage = await adminContext.newPage();
		await adminPage.goto(config.adminPath, { waitUntil: 'networkidle' });
		if (config.adminWait) {
			await adminPage.locator(config.adminWait).first().waitFor({ timeout: config.timeout || 30000 });
		}
		await adminPage.addStyleTag({ content: cleanCss });
		await adminPage.screenshot({ path: path.join(config.outDir, config.adminFile), fullPage: false });
		console.log('German admin screenshot: ' + config.adminFile);
		await adminContext.close();
		if (config.frontPath) {
			const frontContext = await browser.newContext({
				baseURL: config.baseURL || SITE,
				viewport: { width: 1440, height: 1000 },
				ignoreHTTPSErrors: true,
			});
			const frontPage = await frontContext.newPage();
			await frontPage.goto(config.frontPath, { waitUntil: 'networkidle' });
			if (config.frontWait) {
				await frontPage.locator(config.frontWait).first().waitFor({ timeout: config.timeout || 30000 });
			}
			await frontPage.addStyleTag({ content: cleanCss });
			await frontPage.screenshot({ path: path.join(config.outDir, config.frontFile), fullPage: false });
			console.log('German front-end screenshot: ' + config.frontFile);
			await frontContext.close();
		}
	} finally {
		await browser.close();
		restore();
	}
}

module.exports = {
	WP,
	SITE,
	ROOT,
	wp,
	evalPhp,
	enableGerman,
	visibleText,
	assertNoEnglish,
	assertLayout,
	captureGerman,
};

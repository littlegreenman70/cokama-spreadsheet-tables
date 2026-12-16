#!/usr/bin/env bash
# Build wordpress.org banners, icons and the labelled asset contact sheet.
# Reproducible: renders local SVG/HTML with Playwright. No network access.
set -euo pipefail

cd "$(dirname "$0")/.."

export ASSET_SLUG="cokama-spreadsheet-tables"
export ASSET_SHORT="tables"
export ASSET_NAME="Cokama Spreadsheet Tables"
export ASSET_TAGLINE="Turn a spreadsheet into a good-looking table"
export ASSET_GLYPH='<rect x="14" y="18" width="92" height="84" rx="10" stroke="currentColor" stroke-width="7"/>
<path d="M14 42h92M46 42v60M76 42v60M14 69h92" stroke="currentColor" stroke-width="7" stroke-linejoin="round"/>
<path d="M14 24a6 6 0 0 1 6-6h80a6 6 0 0 1 6 6v18H14V24Z" fill="currentColor"/>'

node <<'NODE'
const fs = require('fs');
const path = require('path');
const { chromium } = require('@playwright/test');

const slug = process.env.ASSET_SLUG;
const short = process.env.ASSET_SHORT;
const name = process.env.ASSET_NAME;
const tagline = process.env.ASSET_TAGLINE;
const glyph = process.env.ASSET_GLYPH;
const outDir = path.join(process.cwd(), '.wordpress-org');
const GREEN = '#2D6A4F';
const WHITE = '#FFFFFF';
const MINT = '#E6F2EC';

fs.mkdirSync(outDir, { recursive: true });

function srgb(hex) {
  const n = parseInt(hex.slice(1), 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((v) => v / 255);
}

function luminance(hex) {
  const [r, g, b] = srgb(hex).map((v) => (v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a, b) {
  const la = luminance(a);
  const lb = luminance(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

function rgbToHex(rgb) {
  const m = rgb.match(/\d+/g);
  if (!m || m.length < 3) return rgb;
  return '#' + m.slice(0, 3).map((v) => Number(v).toString(16).padStart(2, '0')).join('').toUpperCase();
}

function glyphSvg() {
  return `<svg viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">${glyph}</svg>`;
}

function bannerHtml(w, h) {
  const large = w > 772;
  const s = large
    ? { pad: 72, gap: 56, tile: 300, radius: 64, svg: 190, name: 70, tag: 29, tagTop: 18 }
    : { pad: 38, gap: 26, tile: 136, radius: 30, svg: 86, name: 34, tag: 15, tagTop: 8 };
  return `<!doctype html><html><head><meta charset="utf-8"><style>
    * { box-sizing: border-box; }
    html, body { margin: 0; width: ${w}px; height: ${h}px; overflow: hidden; }
    body { background: ${GREEN}; }
    .banner { position: relative; width: ${w}px; height: ${h}px; padding: 0 ${s.pad}px; display: flex; align-items: center; gap: ${s.gap}px; overflow: hidden; background: ${GREEN}; color: ${WHITE}; font-family: "Avenir Next", "Helvetica Neue", Arial, sans-serif; }
    .banner::before { content: ""; position: absolute; right: ${large ? '-150px' : '-80px'}; top: ${large ? '-180px' : '-90px'}; width: ${large ? '560px' : '280px'}; height: ${large ? '560px' : '280px'}; border-radius: 50%; background: rgba(255,255,255,0.07); }
    .banner::after { content: ""; position: absolute; left: ${large ? '-120px' : '-60px'}; bottom: ${large ? '-200px' : '-100px'}; width: ${large ? '420px' : '210px'}; height: ${large ? '420px' : '210px'}; border-radius: 50%; background: rgba(0,0,0,0.08); }
    .tile { position: relative; z-index: 1; flex: 0 0 ${s.tile}px; width: ${s.tile}px; height: ${s.tile}px; border-radius: ${s.radius}px; background: rgba(255,255,255,0.13); box-shadow: inset 0 0 0 2px rgba(255,255,255,0.22); display: flex; align-items: center; justify-content: center; color: ${WHITE}; }
    .tile svg { width: ${s.svg}px; height: ${s.svg}px; display: block; }
    .copy { position: relative; z-index: 1; flex: 1 1 auto; min-width: 0; }
    .name { display: block; width: 100%; margin: 0; color: ${WHITE}; font-size: ${s.name}px; font-weight: 800; line-height: 1.08; letter-spacing: -0.02em; white-space: nowrap; }
    .tagline { display: block; width: 100%; margin: ${s.tagTop}px 0 0; color: ${MINT}; font-size: ${s.tag}px; font-weight: 600; line-height: 1.3; white-space: nowrap; }
  </style></head><body><div class="banner"><div class="tile">${glyphSvg()}</div><div class="copy"><div class="name">${name}</div><div class="tagline">${tagline}</div></div></div></body></html>`;
}

function iconHtml() {
  return `<!doctype html><html><head><meta charset="utf-8"><style>
    * { box-sizing: border-box; }
    html, body { margin: 0; width: 100%; height: 100%; background: transparent; overflow: hidden; }
    .icon { width: 100%; height: 100%; border-radius: 18.75%; background: ${GREEN}; display: flex; align-items: center; justify-content: center; color: ${WHITE}; }
    .icon svg { width: 50%; height: 50%; display: block; }
  </style></head><body><div class="icon">${glyphSvg()}</div></body></html>`;
}

function iconSvgFile() {
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" role="img" aria-label="${name}"><rect width="256" height="256" rx="48" fill="${GREEN}"/><g transform="translate(68 68)" fill="none" color="${WHITE}">${glyph}</g></svg>\n`;
}

function pngSize(file) {
  const b = fs.readFileSync(file);
  return { width: b.readUInt32BE(16), height: b.readUInt32BE(20) };
}

async function fitText(page, selector, minSize) {
  return page.evaluate(([sel, min]) => {
    const el = document.querySelector(sel);
    let size = parseFloat(getComputedStyle(el).fontSize);
    while (el.scrollWidth > el.clientWidth + 1 && size > min) {
      size -= 1;
      el.style.fontSize = size + 'px';
    }
    return {
      size,
      overflow: el.scrollWidth > el.clientWidth + 1,
      height: el.getBoundingClientRect().height,
      color: getComputedStyle(el).color,
    };
  }, [selector, minSize]);
}

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const assert = (ok, msg) => { if (!ok) throw new Error(msg); };

  // Banners.
  for (const [file, w, h] of [['banner-1544x500.png', 1544, 500], ['banner-772x250.png', 772, 250]]) {
    const page = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
    await page.setContent(bannerHtml(w, h), { waitUntil: 'load' });
    const nameFit = await fitText(page, '.name', w > 1000 ? 48 : 24);
    const tagFit = await fitText(page, '.tagline', w > 1000 ? 20 : 12);
    assert(!nameFit.overflow, `${name}: name overflows ${file}`);
    assert(!tagFit.overflow, `${name}: tagline overflows ${file}`);
    if (w === 1544) {
      assert(nameFit.height >= 40, `${name}: name height ${nameFit.height}px is under 40px on ${file}`);
    }
    const nameContrast = contrast(rgbToHex(nameFit.color), GREEN);
    const tagContrast = contrast(rgbToHex(tagFit.color), GREEN);
    assert(nameContrast >= 4.5, `${name}: name contrast ${nameContrast.toFixed(2)} is under 4.5`);
    assert(tagContrast >= 4.5, `${name}: tagline contrast ${tagContrast.toFixed(2)} is under 4.5`);
    const filePath = path.join(outDir, file);
    await page.screenshot({ path: filePath });
    await page.close();
    const size = pngSize(filePath);
    assert(size.width === w && size.height === h, `${file}: got ${size.width}x${size.height}`);
    results.push({ file, size: `${size.width}x${size.height}`, nameHeight: nameFit.height.toFixed(1), nameContrast: nameContrast.toFixed(2), tagContrast: tagContrast.toFixed(2) });
  }

  // Icons.
  for (const sizePx of [128, 256]) {
    const page = await browser.newPage({ viewport: { width: sizePx, height: sizePx }, deviceScaleFactor: 1 });
    await page.setContent(iconHtml(), { waitUntil: 'load' });
    const filePath = path.join(outDir, `icon-${sizePx}x${sizePx}.png`);
    await page.screenshot({ path: filePath, omitBackground: true });
    await page.close();
    const size = pngSize(filePath);
    assert(size.width === sizePx && size.height === sizePx, `icon-${sizePx}: got ${size.width}x${size.height}`);
    results.push({ file: `icon-${sizePx}x${sizePx}.png`, size: `${size.width}x${size.height}` });
  }

  // Vector icon.
  fs.writeFileSync(path.join(outDir, 'icon.svg'), iconSvgFile());
  assert(contrast(WHITE, GREEN) >= 4.5, 'white on green contrast under 4.5');

  // Labelled contact sheet.
  const b64 = (file, mime) => `data:${mime};base64,${fs.readFileSync(path.join(outDir, file)).toString('base64')}`;
  const sheet = `<!doctype html><html><head><meta charset="utf-8"><style>
    * { box-sizing: border-box; }
    body { margin: 0; padding: 34px; background: #F4F7F5; color: #143526; font-family: "Avenir Next", "Helvetica Neue", Arial, sans-serif; }
    h1 { margin: 0 0 6px; font-size: 26px; }
    p { margin: 0 0 26px; color: #476153; font-size: 14px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; align-items: start; }
    figure { margin: 0; padding: 14px; border-radius: 16px; background: #FFFFFF; box-shadow: 0 10px 30px rgba(20, 53, 38, 0.08); }
    figcaption { margin: 0 0 10px; font: 600 13px ui-monospace, SFMono-Regular, Menlo, monospace; color: #143526; }
    figure img { display: block; width: 100%; height: auto; border-radius: 8px; }
    .wide { grid-column: 1 / -1; }
    .icons { grid-column: 1 / -1; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 24px; align-items: start; }
    .checker { padding: 14px; border-radius: 12px; background: repeating-conic-gradient(#E8EEE9 0% 25%, #F8FBF9 0% 50%) 50% / 18px 18px; }
  </style></head><body>
    <h1>${name}: wordpress.org assets</h1>
    <p>Family look rendered from SVG with Playwright. Background ${GREEN}, white type. Contrast ${contrast(WHITE, GREEN).toFixed(2)}:1.</p>
    <div class="grid">
      <figure class="wide"><figcaption>banner-1544x500.png</figcaption><img src="${b64('banner-1544x500.png', 'image/png')}" alt=""></figure>
      <figure><figcaption>banner-772x250.png</figcaption><img src="${b64('banner-772x250.png', 'image/png')}" alt=""></figure>
      <figure><figcaption>icon.svg</figcaption><div class="checker"><img src="${b64('icon.svg', 'image/svg+xml')}" alt="" style="width:128px;max-width:100%"></div></figure>
    </div>
    <div class="icons" style="margin-top:24px">
      <figure><figcaption>icon-256x256.png</figcaption><div class="checker"><img src="${b64('icon-256x256.png', 'image/png')}" alt="" style="width:256px;max-width:100%"></div></figure>
      <figure><figcaption>icon-128x128.png</figcaption><div class="checker"><img src="${b64('icon-128x128.png', 'image/png')}" alt="" style="width:128px;max-width:100%"></div></figure>
    </div>
  </body></html>`;
  const sheetPage = await browser.newPage({ viewport: { width: 1240, height: 900 }, deviceScaleFactor: 1 });
  await sheetPage.setContent(sheet, { waitUntil: 'load' });
  await sheetPage.screenshot({ path: path.join(outDir, 'assets-contact-sheet.png'), fullPage: true });
  await sheetPage.close();
  await browser.close();

  for (const r of results) {
    console.log([slug, r.file, r.size, r.nameHeight ? `name=${r.nameHeight}px` : '', r.nameContrast ? `nameContrast=${r.nameContrast}` : '', r.tagContrast ? `tagContrast=${r.tagContrast}` : ''].filter(Boolean).join(' | '));
  }
  console.log(`${slug} | icon.svg | vector | contrast=${contrast(WHITE, GREEN).toFixed(2)}`);
  console.log(`${slug} | assets-contact-sheet.png | built`);
})().catch((error) => { console.error(error.message); process.exit(1); });
NODE

# Progress

## Done

- Plugin skeleton, headers, constants, bootstrap and activation/deactivation.
- Composer with `cokama/import-core`, `cokama/tools-core` and PhpSpreadsheet, Strauss-prefixed into `Cokama\SpreadsheetTables\Vendor`.
- `cokama_table` CPT and `{$wpdb->prefix}cokama_st_tables` storage with install/upgrade.
- Guarded uploads folder, random names, cleanup, keep-original option.
- Cokama Tools > Tables list: WP_List_Table, size, cached "Used on", shortcode copy, row actions, bulk trash, search, empty state, dismissible Get Pro link.
- Four-step Add table wizard: file/URL, column preview and types, presets and behaviour, Done with shortcode. AJAX preview and save, accessible errors, live desktop/tablet/phone preview, contrast warning.
- Edit settings and Re-import (replace or append), keeping column settings and style.
- Front end: shortcode, block, real table, caption, scopes, merges, escaped cells, scoped CSS per table, phone scroll/cards/hide, sticky header and first column, sort/search/paging with server paging above 5,000 rows.
- Elementor display widget, Cokama category, per-page overrides, Pro style-control hook.
- Settings page, privacy disclosure, conditional uninstall.
- Hooks documented in `docs/hooks.md`.
- Public add-on API in `src/Api.php`, documented in `docs/hooks.md`: `from_array()` limits, `cron_health()` / `cron_beat()`, and `apply_row_filter()`. No Pro wording, no locked UI; they are generic extension points.
- PHPUnit: 10 unit, 19 integration, including the public `Api` round trip (save, read, CSV, rows, delete) and XLSX output read back with PhpSpreadsheet. WPCS, PHP 7.4 compat, PHPStan level 6, suppression audit.
- Playwright: 10 tests on `www.cokama.new` (WordPress 7.2), including Elementor, phone cards, numeric sorting, broken file, URL refusal and re-import append. The same suite passes against the unzipped release zip.
- Screenshots retaken for wordpress.org (prompt 03): twelve images in readme order covering the sheet's own look, real table names, admin screens without other plugins' notices, cropped front-end shots and 390 px phone cards, plus `contact-sheet.png`. `.wordpress-org/` holds `screenshot-1.png` to `screenshot-12.png`.
- Plugin Check: 0 errors, 0 warnings on the unzipped release zip.
- Release zip rebuilt after stripping vendor development files: 2,593,498 bytes, SHA-256 `6b1799ed6f0f9a3956037514bf4d4dff37733c93367aa8203f0230dc7e6f70c6`.
- GitHub CI green: WPCS, PHP 7.4 compat, PHPStan, and PHPUnit on PHP 7.4, 8.0, 8.1, 8.2, 8.3 and 8.4.

## Next

- Cormac looks at `docs/screenshots/contact-sheet.png` and says if anything looks wrong.
- Claude runs `bin/smoke-test.sh 7.4` and `bin/smoke-test.sh 8.4` in the cloud (Docker is not on this Mac).
- Cormac checks the name on wordpress.org, then submits.
- After the import-core PR is merged, change `cokama/import-core` from `dev-feature/import-core-1.2.21` to a tagged release and rebuild.

## Prompt 04 follow-ups

- readme.txt and the free plugin's Pro line no longer promise charts. Charts are not in Pro 1.2.21, so they are not mentioned until they ship.
- Front-end pager hides Previous / Page 1 of 1 / Next when a table fits on one page. The row count stays visible.
- Tables list keeps the shortcode and Copy button on one line. The code shrinks with an ellipsis instead of wrapping.
- Release zip rebuilt and checked: 2,503,984 bytes, SHA-256 `ab857b2f23117a85e59cfcf3361bec44307b9dd066980dc2ad898e148aab052e`.

## 1.2.21 themes (prompt 05)
- Done: Tables now uses the shared six-theme engine (`Cokama\Import\Theme\Theme`) with an accent colour, a per-placement `theme` override in shortcode, block and Elementor, live preview tokens, AA contrast against the theme background, and a borders setting.
- Done: legacy `bordered` and `dark` presets migrate once; tests cover the themes and the migration.
- Done: theme contact sheet in `docs/screenshots/theme-contact-sheet.png`; wizard step 3 screenshot retaken.
- Done: `.wordpress-org/theme-contact-sheet.png` rebuilt with the seven gallery labels; CI apt step no longer depends on the Microsoft index.
- Next: rebuild the zip and run Plugin Check.
## Prompt 07

- Done: Dark and all theme blocks now paint the whole block on the theme surface; contrast checked for every text element with default `#2271b1` and pale `#ffe066` accents in all six themes.
- Done: theme gallery rebuilt from real front-end pages with plugin CSS and JS, controls styled per theme.
- Done: unprefixed HTMLPurifier copy removed, Composer loader prefixed, build check rejects any class outside `Cokama\SpreadsheetTables\Vendor` under `vendor-prefixed/`.
- Done: smoke script fixes, theme-contact-sheet rebuilt, zip rebuilt.
- Done: table asset handles are registered on `init` so Pro can depend on them without a WordPress 6.9 enqueue notice on REST or admin requests.

## Prompt 08

- Done: capture guard rejects any outside fixed/sticky overlay or cookie text; Tables theme shots and contact sheets retaken clean.
- Done: `.wordpress-org/` banners, icons and SVG built by `bin/build-assets.sh` with size, type and contrast assertions; labelled assets contact sheet built.
- Done: readme review, wordpress.org slug/name check, zip rebuilt and verified. PR CI green. Docker smoke remains the cloud step.

## Prompt 12

- Done: bundled core readers updated to the real v1.2.21 source; `--local` smoke mode and shared capture helper added.
- Done: WPCS, PHP 7.4 compat, PHPStan, PHPUnit, Playwright 9 passed (8 skipped by suite conditions), smoke --local PASS, check-suppressions 0.
- Next: Docker smoke on PHP 7.4 and 8.4 is the cloud step.

## Prompt 14

- Done: all PHP/JS strings translatable with literal domain and translator comments; `.pot`, five draft locales (`.po`, `.mo`, `.json`), `bin/check-i18n.sh`, `bin/build-i18n.sh`, `composer i18n`; PHPUnit `TranslationTest`; Playwright `german.spec.js`; German capture script wired as the last capture step.
- Next for nightly review: run full checks, Playwright into German and retake screenshots including German shots.

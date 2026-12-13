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
- PHPUnit: 6 unit, 18 integration. WPCS, PHP 7.4 compat, PHPStan level 6, suppression audit.
- Playwright: 10 tests on `www.cokama.new` (WordPress 7.2), including Elementor, phone cards, numeric sorting, broken file, URL refusal and re-import append. The same suite passes against the unzipped release zip.
- Screenshots in `docs/screenshots/`, plus `contact-sheet.png` for the visual review.
- Plugin Check: 0 errors, 0 warnings on the unzipped release zip.
- Release zip built, unzipped, run, and verified: 2,552,654 bytes, SHA-256 `2f00aca4d11c154f1194916d6121c8cc12fbadfcf62a3f115bd7de2fe1f591eb`.
- GitHub CI green: WPCS, PHP 7.4 compat, PHPStan, and PHPUnit on PHP 7.4, 8.0, 8.1, 8.2, 8.3 and 8.4.

## Next

- Cormac looks at `docs/screenshots/contact-sheet.png` and says if anything looks wrong.
- Claude runs `bin/smoke-test.sh 7.4` and `bin/smoke-test.sh 8.4` in the cloud (Docker is not on this Mac).
- Cormac checks the name on wordpress.org, then submits.
- After the import-core PR is merged, change `cokama/import-core` from `dev-feature/import-core-1.2.21` to a tagged release and rebuild.

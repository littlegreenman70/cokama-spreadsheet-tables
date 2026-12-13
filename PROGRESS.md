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
- Playwright: 8 tests on `www.cokama.new`, including Elementor, phone cards, numeric sorting, broken file, URL refusal and re-import append.
- Screenshots in `docs/screenshots/`.
- Plugin Check: 0 errors, 0 warnings on runtime files.
- Release zip built and verified.

## Next

- Push `feature/spreadsheet-tables-1.2.21` and open the PR.
- Wait for GitHub CI on PHP 7.4 to 8.4 and fix anything red.
- Claude runs `bin/smoke-test.sh 7.4` and `bin/smoke-test.sh 8.4` in the cloud (Docker is not on this Mac).
- Cormac checks the name on wordpress.org, then submits.

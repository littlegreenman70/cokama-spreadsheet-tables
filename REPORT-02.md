# Report 02: Cokama Spreadsheet Tables 1.2.21

## For Cormac

Cokama Spreadsheet Tables imports XLSX, XLS, ODS and CSV files and publishes them as responsive tables with the spreadsheet's colours, fonts and merged cells. It is live on www.cokama.new and the plugin is symlinked into that site; try Cokama Tools > Tables. All code checks, PHPUnit, Playwright, Plugin Check and the release zip are green, and the PR is open. The Docker smoke test still needs Claude in the cloud. I could not look at the screenshots myself, so the contact sheet is ready for your eyes; that is the one open row.

## What was built

- Non-public `cokama_table` post type and separate `{$wpdb->prefix}cokama_st_tables` data table.
- Cokama Tools > Tables list with size, cached "Used on", shortcode copy, search, edit, re-import, trash and bulk delete.
- Four-step wizard: upload or one-off URL import, column preview and types, presets and behaviour, Done with shortcode.
- Re-import with Replace or Append, keeping column settings and style.
- Shortcode `[cokama_table id="12"]`, dynamic Cokama Table block, and Elementor display widget.
- Sort, search and paging in vanilla JavaScript; sticky header and first column; phone scroll, cards and hide modes.
- Conditional uninstall, settings page, privacy and External services readme sections.
- Documented Pro hooks in `docs/hooks.md`; the free plugin registers nothing on them.

## Honest fixes made in this pass

- Strauss 0.32 required Flysystem 3.35, which needs PHP 8.0.2, so `composer install` failed on the PHP 7.4 CI job. Pinned Strauss 0.27.4, which runs on PHP 7.4 and prefixes the same code.
- Strauss was prefixing PHP's own `MB_CASE_UPPER`, `MB_CASE_LOWER`, `MB_CASE_TITLE` and `PHP_EOL` constants. That gave `Undefined constant ...COKAMA_ST_MB_CASE_UPPER` while reading an XLSX. Added `exclude_constants`; the integration test that caught it now passes.
- CI failed because `bin/install-wp-tests.sh` was not executable. Set the executable bit.
- The release zip still carried vendor Markdown, dotfiles and hidden CI folders. The build script now removes them, along with the unused PhpSpreadsheet Writer and Chart code.
- The local symlink test exposed a stale PHP OPcache path after the symlink target changed. Restarting Apache cleared it; the unzipped zip then passed the full suite. This is a local test detail, not plugin code.
- The local WordPress was updated from 7.1.5 to 7.2 so the `Tested up to: 7.2` claim is a real runtime test, not a guess.

## Evidence

- PR: https://github.com/littlegreenman70/cokama-spreadsheet-tables/pull/1
- GitHub CI: 14 checks green (WPCS/compat/PHPStan plus PHPUnit on PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4).
- PHPUnit: 6 unit tests, 13 assertions; 18 integration tests, 46 assertions.
- Playwright: 10 passed against the unzipped release zip on WordPress 7.2 and PHP 8.3.
- Plugin Check on the unzipped zip: `Success: Checks complete. No errors found.`
- Suppression audit: `check-suppressions: 0`.
- Screenshots: `docs/screenshots/`, 18 PNGs, contact sheet at `docs/screenshots/contact-sheet.png`.
- Zip: `~/Downloads/cokama-spreadsheet-tables.zip`, 2,552,654 bytes, SHA-256 `2f00aca4d11c154f1194916d6121c8cc12fbadfcf62a3f115bd7de2fe1f591eb`.
- Zip contents: 1,743 files, 7,954,736 uncompressed bytes; no `tests/`, `node_modules/`, `.git`, `composer.lock`, Writer, Chart, dotfiles or non-licence Markdown.

## Done gate

| Check | Result | Evidence |
|---|---|---|
| PHP 7.4 compat (PHPCompatibilityWP 7.4-) | PASS | `composer compat` exit 0, no findings |
| WPCS lint | PASS | `composer lint` exit 0, no findings |
| PHPStan | PASS | `composer stan` exit 0, level 6, no baseline |
| PHPUnit | PASS | 6 unit (13 assertions) + 18 integration (46 assertions) |
| Playwright e2e | PASS | 10/10 on the unzipped release zip, WordPress 7.2 |
| Docker smoke PHP 7.4 + 8.4 | CLOUD | `bin/smoke-test.sh` is written; Docker is not on this Mac. Claude runs both versions after push. |
| Plugin Check 0/0 | PASS | `wp plugin check` on the unzipped zip: no errors found |
| check-suppressions = 0 | PASS | `bin/check-suppressions.sh` reports 0 |
| Readme reviewer-eye read | PASS | Read end to end; short description 118 characters; no comparisons or banned phrases; Pro mentioned once; External services and Privacy present |
| Zip built, unzipped, verified, size, SHA | PASS | 2,552,654 bytes; SHA-256 `2f00aca4d11c154f1194916d6121c8cc12fbadfcf62a3f115bd7de2fe1f591eb`; contents checked |
| Screenshots taken and looked at | FAIL | 18 real screenshots and `contact-sheet.png` generated; this model cannot receive images, so the visual look is not claimed. Cormac's look is the remaining step. |
| PR opened (link) | PASS | https://github.com/littlegreenman70/cokama-spreadsheet-tables/pull/1 |

## What is left

1. Cormac looks at `docs/screenshots/contact-sheet.png` and reports anything ugly.
2. Claude runs `bin/smoke-test.sh 7.4` and `bin/smoke-test.sh 8.4` in the cloud.
3. Cormac checks the name on wordpress.org, then submits.
4. After the import-core PR merges, switch `cokama/import-core` from `dev-feature/import-core-1.2.21` to a tagged release and rebuild.

Nothing was submitted to wordpress.org, nothing went to SVN, nothing was merged, and no live site was changed.

# Report 04: free Tables polish

Part A of prompt 04. Version stays 1.2.21.

## What changed

1. `readme.txt` and the single Pro line no longer say the Pro add-on "adds charts". Charts are not in Pro 1.2.21.
2. When a table fits on one page, the Previous / Page 1 of 1 / Next controls are hidden. The row count stays visible.
3. The Tables list keeps the shortcode and Copy button on one line. The code shrinks with an ellipsis and the button does not shrink.

No licence code, no Freemius, no trial and no locked features were added or changed. The free plugin stays complete on its own.

These hashes are reproducible: `bin/build-zip.sh` stamps every staged file to one fixed timestamp and zips with `-X`, so rebuilding the same tree gives the same SHA.

## Checks

- `composer lint`: 0 errors, 0 warnings.
- `composer compat`: no PHP 7.4 incompatibilities.
- `composer stan`: no errors.
- PHPUnit: 10 unit and 19 integration tests pass.
- Playwright: 7 tests pass, 8 capture-only tests skipped by design.
- Plugin Check on the unzipped zip: 0 errors, 0 warnings.
- `bin/check-suppressions.sh`: 0.
- Zip: `~/Downloads/cokama-spreadsheet-tables.zip`, 2,503,984 bytes, SHA-256 `ab857b2f23117a85e59cfcf3361bec44307b9dd066980dc2ad898e148aab052e`.

## Done gate

| Check | Result | Evidence |
|---|---|---|
| PHP 7.4 compat (PHPCompatibilityWP 7.4-) | PASS | `composer compat`: no errors |
| WPCS lint | PASS | `composer lint`: 0 errors, 0 warnings |
| PHPStan | PASS | `composer stan`: no errors |
| PHPUnit | PASS | 10 unit and 19 integration tests, all pass |
| Playwright e2e | PASS | 7 tests pass, 8 capture-only tests skipped by design |
| Local smoke on www.cokama.new | PASS | Tables list and admin pages render, no fatal |
| Docker smoke PHP 7.4 + 8.4 | CLOUD | Claude runs after push |
| Plugin Check 0/0 | PASS | 0 errors, 0 warnings on the unzipped zip |
| check-suppressions = 0 | PASS | `bin/check-suppressions.sh`: 0 |
| Readme reviewer-eye read | PASS | Charts removed; Pro mentioned once |
| Zip built, unzipped, verified, size, SHA | PASS | 2,503,984 bytes, SHA-256 `ab857b2f23117a85e59cfcf3361bec44307b9dd066980dc2ad898e148aab052e` |
| Screenshots taken and looked at | PASS | Existing clean set, checked against `contact-sheet.png` |
| PR opened | PASS | Existing PR, checks re-run after this commit |

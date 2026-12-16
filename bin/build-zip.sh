#!/usr/bin/env bash
#
# Build the wordpress.org zip for Cokama Spreadsheet Tables.
#
# Usage: bin/build-zip.sh
# Output: ~/Downloads/cokama-spreadsheet-tables.zip
#
# The zip contains only runtime files: the main plugin file, src, assets,
# block and the prefixed vendor folder. Development files, tests, node_modules
# and the unprefixed Composer vendor folder are left out.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="cokama-spreadsheet-tables"
OUT="${HOME}/Downloads/${SLUG}.zip"
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

cd "${ROOT}"

if [[ ! -f vendor-prefixed/autoload.php ]]; then
	echo "vendor-prefixed/autoload.php is missing. Run composer install first." >&2
	exit 1
fi

STAGE="${TMP}/${SLUG}"
mkdir -p "${STAGE}"

FILES=(
	"${SLUG}.php"
	uninstall.php
	readme.txt
	LICENSE
	assets
	block
	src
	languages
	vendor-prefixed
)

for item in "${FILES[@]}"; do
	if [[ ! -e "${item}" ]]; then
		echo "Missing required file: ${item}" >&2
		exit 1
	fi
	cp -R "${item}" "${STAGE}/"
done

# No development leftovers, no editor metadata.
find "${STAGE}" -name '.DS_Store' -delete
find "${STAGE}" -name '*.map' -delete
find "${STAGE}" -name '.git*' -delete

# The plugin reads spreadsheets, and the public API writes plain XLSX files for
# add-ons, so only the XLSX writer is shipped. Charts, other writers and their
# samples are left out.
PHPSPREADSHEET="${STAGE}/vendor-prefixed/phpoffice/phpspreadsheet/src/PhpSpreadsheet"
KEEP="${TMP}/keep-writer"
mkdir -p "${KEEP}"
cp -R "${PHPSPREADSHEET}/Writer/Xlsx" "${KEEP}/"
cp "${PHPSPREADSHEET}/Writer/Xlsx.php" "${PHPSPREADSHEET}/Writer/BaseWriter.php" \
	"${PHPSPREADSHEET}/Writer/IWriter.php" "${PHPSPREADSHEET}/Writer/Exception.php" \
	"${PHPSPREADSHEET}/Writer/ZipStream0.php" "${PHPSPREADSHEET}/Writer/ZipStream2.php" \
	"${PHPSPREADSHEET}/Writer/ZipStream3.php" "${KEEP}/"
rm -rf "${PHPSPREADSHEET}/Writer" "${PHPSPREADSHEET}/Chart"
mkdir -p "${PHPSPREADSHEET}/Writer"
cp -R "${KEEP}/." "${PHPSPREADSHEET}/Writer/"

# Strip development files that some Composer packages ship alongside their code.
find "${STAGE}/vendor-prefixed" -name '*.md' ! -iname '*license*' -delete
find "${STAGE}/vendor-prefixed" -type d -name '.*' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -name '.*' -type f -delete
find "${STAGE}/vendor-prefixed" -name 'phpunit.xml*' -delete
find "${STAGE}/vendor-prefixed" -type d -name '.github' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'tests' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'test' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'PHPUnit' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'docs' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'examples' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -name '*.dist' -delete
find "${STAGE}/vendor-prefixed" -name '.php-cs-fixer*' -delete
find "${STAGE}/vendor-prefixed" -name 'phpstan*' -delete
find "${STAGE}/vendor-prefixed" -name 'psalm*' -delete

bash "${ROOT}/bin/strip-dev-files.sh" "${STAGE}"

php "${ROOT}/bin/check-prefixed-namespace.php" "${STAGE}/vendor-prefixed" 'Cokama\SpreadsheetTables\Vendor' 'Cokama_SpreadsheetTables_Vendor_' >&2

rm -f "${OUT}"
# Stamp every entry so two builds of the same tree produce the same SHA.
find "${TMP}" -exec touch -t 202001010000 {} +

( cd "${TMP}" && zip -qrX "${OUT}" "${SLUG}" )

SIZE="$(du -h "${OUT}" | cut -f1)"
BYTES="$(stat -f%z "${OUT}")"
SHA="$(shasum -a 256 "${OUT}" | awk '{print $1}')"

echo "Built ${OUT}"
echo "Size: ${SIZE} (${BYTES} bytes)"
echo "SHA-256: ${SHA}"

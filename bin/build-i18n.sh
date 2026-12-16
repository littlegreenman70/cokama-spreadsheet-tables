#!/usr/bin/env bash
#
# Rebuild languages/{domain}.pot, update the five shipped .po files,
# compile .mo files and regenerate JavaScript .json files.
#
# Requires wp-cli, xgettext, msgmerge and msgfmt.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DOMAIN="cokama-spreadsheet-tables"
LANGDIR="${ROOT}/languages"
POT="${LANGDIR}/${DOMAIN}.pot"
LOCALES=(de_DE fr_FR es_ES it_IT nl_NL)
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

mkdir -p "${LANGDIR}"

cd "${ROOT}"

MERGE_ARGS=()
if [[ -d "${ROOT}/vendor-prefixed/cokama/import-core/src" ]]; then
	CORE_TMP="${TMP}/core-extract"
	mkdir -p "${CORE_TMP}/vendor-prefixed/cokama/import-core"
	cp -R "${ROOT}/vendor-prefixed/cokama/import-core/src" "${CORE_TMP}/vendor-prefixed/cokama/import-core/"
	python3 - "${CORE_TMP}" <<'COREPY'
import pathlib, sys
base = pathlib.Path(sys.argv[1])
for path in base.rglob('*.php'):
    text = path.read_text()
    text = text.replace('Strings::get(', '__(').replace('Strings::format(', '__(')
    path.write_text(text)
COREPY
	(cd "${CORE_TMP}" && find vendor-prefixed/cokama/import-core/src -name '*.php' | sort > files.txt && \
		xgettext --language=PHP --from-code=UTF-8 --keyword=__:1 --add-comments=translators \
			--omit-header --force-po -o "${TMP}/cokama-import-core.pot" -f files.txt)
	MERGE_ARGS=(--merge="${TMP}/cokama-import-core.pot")
fi

wp i18n make-pot . "${POT}" \
	--domain="${DOMAIN}" \
	--skip-audit \
	--exclude="tests,docs,bin,node_modules,languages,.github,test-results" \
	--no-color ${MERGE_ARGS[@]+"${MERGE_ARGS[@]}"}

for LOC in "${LOCALES[@]}"; do
	PO="${LANGDIR}/${DOMAIN}-${LOC}.po"
	MO="${LANGDIR}/${DOMAIN}-${LOC}.mo"
	if [[ ! -f "${PO}" ]]; then
		msginit --no-translator --locale="${LOC}" --input="${POT}" --output-file="${PO}" >/dev/null
	fi
	msgmerge --quiet --update --backup=none "${PO}" "${POT}"
	msgfmt --check --statistics -o "${MO}" "${PO}"
	wp i18n make-json "${PO}" "${LANGDIR}" --domain="${DOMAIN}" --no-purge --pretty-print >/dev/null
done

#!/usr/bin/env bash
# PHP code passed to wp eval is intentionally single-quoted.
# shellcheck disable=SC2016
#
# Docker smoke test for Cokama Spreadsheet Tables.
#
# Usage: bin/smoke-test.sh <php-version>   e.g. bin/smoke-test.sh 7.4
#
# Starts WordPress + MySQL, activates this plugin alongside Elementor and
# Cokama Health Check (to prove the shared Cokama Tools menu and two prefixed
# engines cooperate), imports the fixtures, renders a table, checks the debug
# log, then uninstalls with data removal enabled.
#
# Docker is required. Nothing is written outside the containers.

set -euo pipefail

VERSION="${1:?Usage: bin/smoke-test.sh <php-version>}"
ROOT="${COKAMA_ST_SMOKE_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
KEY="${VERSION//./}"
DB="cokama-st-smoke-db-${KEY}"
WEB="cokama-st-smoke-web-${KEY}"
NET="cokama-st-smoke-net-${KEY}"
PORT="${COKAMA_ST_SMOKE_PORT:-8899}"
WP_PATH="/var/www/html"
PLUGIN="cokama-spreadsheet-tables"

cleanup() {
	docker rm -f "${WEB}" >/dev/null 2>&1 || true
	docker rm -f "${DB}" >/dev/null 2>&1 || true
	docker network rm "${NET}" >/dev/null 2>&1 || true
}
trap cleanup EXIT

echo "== PHP ${VERSION}: starting MySQL and WordPress =="
docker network create "${NET}" >/dev/null
docker run -d --name "${DB}" --network "${NET}" \
	-e MYSQL_ROOT_PASSWORD=root \
	-e MYSQL_DATABASE=wordpress \
	mysql:8.0 >/dev/null

MYSQL_WAIT=0
until docker exec "${DB}" mysql -uroot -proot -h127.0.0.1 -e 'SELECT 1' >/dev/null 2>&1; do
	MYSQL_WAIT=$((MYSQL_WAIT + 2))
	if [ "${MYSQL_WAIT}" -ge 120 ]; then
		echo "FAIL: MySQL did not accept queries within 120 seconds" >&2
		exit 1
	fi
	sleep 2
done

docker run -d --name "${WEB}" --network "${NET}" -p "${PORT}:80" \
	-e WORDPRESS_DB_HOST="${DB}" \
	-e WORDPRESS_DB_USER=root \
	-e WORDPRESS_DB_PASSWORD=root \
	-e WORDPRESS_DB_NAME=wordpress \
	-e WORDPRESS_DEBUG=1 \
	${COKAMA_ST_SMOKE_CORE:+-v "${COKAMA_ST_SMOKE_CORE}:/usr/src/wordpress:ro"} \
	"wordpress:php${VERSION}-apache" >/dev/null

for _ in $(seq 1 90); do
	if docker exec "${WEB}" test -f "${WP_PATH}/wp-config.php"; then
		break
	fi
	sleep 2
done

echo "== PHP ${VERSION}: installing WordPress =="
wp_cli() {
	docker run --rm --user root --volumes-from "${WEB}" --network "${NET}" \
		-e WORDPRESS_DB_HOST="${DB}" -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=root -e WORDPRESS_DB_NAME=wordpress \
		--entrypoint wp "wordpress:cli-php${VERSION}" "$@"
}

wp_cli core install --allow-root --url="http://localhost:${PORT}" \
	--title="Cokama ST smoke ${VERSION}" \
	--admin_user=admin --admin_password=admin --admin_email=smoke@example.test \
	--skip-email >/dev/null

wp_cli config set WP_DEBUG true --raw --allow-root >/dev/null
wp_cli config set WP_DEBUG_LOG true --raw --allow-root >/dev/null

echo "== PHP ${VERSION}: copying this plugin =="
docker exec "${WEB}" mkdir -p "${WP_PATH}/wp-content/plugins/${PLUGIN}"
tar -C "${ROOT}" \
	--exclude='.git' \
	--exclude='node_modules' \
	--exclude='vendor' \
	--exclude='test-results' \
	--exclude='tests/wordpress' \
	--exclude='tests/e2e/.auth' \
	-cf - . | docker exec -i "${WEB}" tar -xf - -C "${WP_PATH}/wp-content/plugins/${PLUGIN}"

echo "== PHP ${VERSION}: activating alongside Elementor and Cokama Health Check =="
if [ -n "${COKAMA_ST_SMOKE_EXTRA:-}" ]; then
	docker exec -i "${WEB}" tar -xzf - -C "${WP_PATH}/wp-content/plugins" < "${COKAMA_ST_SMOKE_EXTRA}"
	wp_cli plugin activate --all --allow-root
else
	wp_cli plugin install elementor cokama-health-check --activate --allow-root
fi
wp_cli plugin activate "${PLUGIN}" --allow-root

echo "== PHP ${VERSION}: importing a fixture and rendering it =="
wp_cli eval --allow-root '
	$importer = new \Cokama\SpreadsheetTables\Import\Importer();
	$table = $importer->read_file("'"${WP_PATH}/wp-content/plugins/${PLUGIN}/tests/fixtures/styled.xlsx"'", "styled.xlsx");
	$store = new \Cokama\SpreadsheetTables\Storage\Tables();
	$store->install();
	$id = $store->save(0, "Smoke table", $table, array("search" => true, "sort" => true, "paging" => true));
	update_option("cokama_st_smoke_id", $id);
' >/dev/null

RENDER="$(wp_cli eval --allow-root 'echo do_shortcode("[cokama_table id=\"" . (int) get_option("cokama_st_smoke_id") . "\"]");')"
grep -q 'class="cokama-st__table"' <<<"${RENDER}" || { echo "FAIL: table did not render" >&2; exit 1; }
grep -q '<caption' <<<"${RENDER}" || { echo "FAIL: table has no caption" >&2; exit 1; }

echo "== PHP ${VERSION}: checking debug.log =="
if docker exec "${WEB}" sh -c "test -f ${WP_PATH}/wp-content/debug.log && grep -qi cokama ${WP_PATH}/wp-content/debug.log"; then
	echo "FAIL: debug.log has lines from Cokama plugins" >&2
	docker exec "${WEB}" grep -i cokama "${WP_PATH}/wp-content/debug.log" | tail -40 >&2
	exit 1
fi

echo "== PHP ${VERSION}: uninstalling and checking data removal =="
wp_cli eval --allow-root '
	$settings = get_option("cokama_st_settings", array());
	$settings["remove_on_uninstall"] = true;
	update_option("cokama_st_settings", $settings);
'
wp_cli plugin uninstall "${PLUGIN}" --deactivate --allow-root >/dev/null

LEFT_TABLES="$(wp_cli eval --allow-root 'global $wpdb; echo (int) count( (array) $wpdb->get_col( $wpdb->prepare( "SHOW TABLES LIKE %s", "%cokama_st_tables%" ) ) );')"
if [ "${LEFT_TABLES}" != "0" ]; then
	echo "FAIL: custom table still exists after uninstall" >&2
	exit 1
fi
if wp_cli option get cokama_st_settings --allow-root >/dev/null 2>&1; then
	echo "FAIL: settings option still exists after uninstall" >&2
	exit 1
fi

echo "PASS: PHP ${VERSION} smoke test"

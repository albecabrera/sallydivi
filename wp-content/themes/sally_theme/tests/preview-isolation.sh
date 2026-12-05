#!/bin/sh
set -eu

THEME_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
ROOT=$(CDPATH= cd -- "$THEME_DIR/../../../" && pwd)
PREVIEW="$THEME_DIR/tools/preview.sh"
PORT=${SALLY_PREVIEW_TEST_PORT:-8792}
RUN_TOKEN=$(od -An -N6 -tx1 /dev/urandom | tr -d '[:space:]')_$$
TEST_DATABASE="sally_preview_test_${RUN_TOKEN}"
TEST_DATABASE_USER="sally_p_test_${RUN_TOKEN}"
CONTAINER="sally-theme-preview-test-$$"
COLLISION_CONTAINER="sally-theme-preview-collision-$$"
COLLISION_DB="sally_preview_collision_$$"
LOG=$(mktemp /tmp/sally-theme-preview-test.XXXXXX)
CHILD_LOG_ONE=''
CHILD_LOG_TWO=''
PREVIEW_PID=''
NORMAL_CONTAINER_CREATED=0
COLLISION_CONTAINER_CREATED=0
COLLISION_DB_CREATED=0
FIXTURE=''
OUTSIDE=''
SERVICES_HEADERS=$(mktemp /tmp/sally-theme-services-headers.XXXXXX)
SERVICES_BODY=$(mktemp /tmp/sally-theme-services-body.XXXXXX)

cleanup() {
	set +e
	if [ -n "$PREVIEW_PID" ]; then
		kill -TERM "$PREVIEW_PID" 2>/dev/null || true
		for _ in $(seq 1 20); do
			kill -0 "$PREVIEW_PID" 2>/dev/null || break
			sleep 1
		done
	fi
	if [ "$NORMAL_CONTAINER_CREATED" -eq 1 ]; then
		docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
	fi
	if [ "$COLLISION_CONTAINER_CREATED" -eq 1 ]; then
		docker rm -f "$COLLISION_CONTAINER" >/dev/null 2>&1 || true
	fi
	if [ "$COLLISION_DB_CREATED" -eq 1 ]; then
		printf 'DROP DATABASE IF EXISTS `%s`;\n' "$COLLISION_DB" | docker exec -i xampp-mariadb mariadb -uroot >/dev/null 2>&1 || true
	fi
	[ -z "$FIXTURE" ] || rm -rf "$FIXTURE"
	[ -z "$OUTSIDE" ] || rm -f "$OUTSIDE"
	[ -z "$CHILD_LOG_ONE" ] || rm -f "$CHILD_LOG_ONE"
	[ -z "$CHILD_LOG_TWO" ] || rm -f "$CHILD_LOG_TWO"
	rm -f "$LOG" "$LOG.body" "$SERVICES_HEADERS" "$SERVICES_BODY"
}
trap cleanup EXIT INT TERM

if [ "${SALLY_PREVIEW_TEST_CONCURRENCY:-0}" = '1' ] && [ "${SALLY_PREVIEW_TEST_CONCURRENCY_CHILD:-0}" = '0' ]; then
	CHILD_LOG_ONE=$(mktemp /tmp/sally-theme-preview-concurrency-one.XXXXXX)
	CHILD_LOG_TWO=$(mktemp /tmp/sally-theme-preview-concurrency-two.XXXXXX)
	SALLY_PREVIEW_TEST_CONCURRENCY_CHILD=1 SALLY_PREVIEW_TEST_PORT="$((PORT + 1))" "$0" >"$CHILD_LOG_ONE" 2>&1 & child_one=$!
	SALLY_PREVIEW_TEST_CONCURRENCY_CHILD=1 SALLY_PREVIEW_TEST_PORT="$((PORT + 2))" "$0" >"$CHILD_LOG_TWO" 2>&1 & child_two=$!
	status_one=0
	status_two=0
	wait "$child_one" || status_one=$?
	wait "$child_two" || status_two=$?
	if [ "$status_one" -ne 0 ] || [ "$status_two" -ne 0 ]; then
		printf '%s\n' 'Concurrent preview isolation regression failed.' >&2
		exit 1
	fi
	printf '%s\n' 'Concurrent preview isolation regression passed'
	exit 0
fi

[ -x "$PREVIEW" ]
before_theme=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi option get stylesheet 2>/dev/null)
prefix=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi db prefix 2>/dev/null)
before_posts=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval "global \$wpdb; echo (int) \$wpdb->get_var('SELECT COUNT(*) FROM ${prefix}posts');" 2>/dev/null)
before_config=$(shasum "$ROOT/wp-config.php" | awk '{print $1}')
if docker exec xampp-mariadb mariadb -uroot -Nse "SHOW DATABASES LIKE '$TEST_DATABASE';" | rg -x "$TEST_DATABASE" >/dev/null; then
	printf '%s\n' 'Test database name unexpectedly exists before the run.' >&2
	exit 1
fi
if docker exec xampp-mariadb mariadb -uroot -Nse "SELECT User FROM mysql.user WHERE User = '$TEST_DATABASE_USER';" | rg -x "$TEST_DATABASE_USER" >/dev/null; then
	printf '%s\n' 'Test database user unexpectedly exists before the run.' >&2
	exit 1
fi

# A source symlink is rejected, and its outside target is not touched.
FIXTURE=$(mktemp -d /tmp/sally-theme-symlink-fixture.XXXXXX)
OUTSIDE=$(mktemp /tmp/sally-theme-symlink-target.XXXXXX)
printf '%s\n' 'sentinel' >"$OUTSIDE"
ln -s "$OUTSIDE" "$FIXTURE/external-link"
if SALLY_SOURCE_ROOT="$FIXTURE" "$PREVIEW" check-source >/dev/null 2>&1; then
	exit 1
fi
outside_contents=$(while IFS= read -r line; do printf '%s' "$line"; done <"$OUTSIDE")
[ "$outside_contents" = 'sentinel' ]
rm -rf "$FIXTURE"
FIXTURE=''
rm -f "$OUTSIDE"
OUTSIDE=''

# A database collision fails without dropping the pre-existing database.
printf 'CREATE DATABASE `%s`;\n' "$COLLISION_DB" | docker exec -i xampp-mariadb mariadb -uroot >/dev/null 2>&1
COLLISION_DB_CREATED=1
if SALLY_PREVIEW_DATABASE="$COLLISION_DB" "$PREVIEW" verify >/dev/null 2>&1; then
	exit 1
fi
docker exec xampp-mariadb mariadb -uroot -Nse "SHOW DATABASES LIKE '$COLLISION_DB';" | rg -x "$COLLISION_DB" >/dev/null
printf 'DROP DATABASE `%s`;\n' "$COLLISION_DB" | docker exec -i xampp-mariadb mariadb -uroot >/dev/null 2>&1
COLLISION_DB_CREATED=0

# A container-name collision fails without removing the pre-existing container.
image=$(docker inspect -f '{{.Config.Image}}' xampp-php)
docker run --rm -d --name "$COLLISION_CONTAINER" "$image" sh -c 'sleep 120' >/dev/null
COLLISION_CONTAINER_CREATED=1
if SALLY_PREVIEW_CONTAINER="$COLLISION_CONTAINER" "$PREVIEW" serve >/dev/null 2>&1; then
	exit 1
fi
docker inspect "$COLLISION_CONTAINER" >/dev/null

docker rm -f "$COLLISION_CONTAINER" >/dev/null
COLLISION_CONTAINER_CREATED=0

OUTPUT=$(SALLY_PREVIEW_DATABASE="$TEST_DATABASE" SALLY_PREVIEW_DATABASE_USER="$TEST_DATABASE_USER" $PREVIEW verify)
printf '%s\n' "$OUTPUT" | rg -x 'Preview isolation check passed'

SALLY_PREVIEW_PORT="$PORT" SALLY_PREVIEW_CONTAINER="$CONTAINER" SALLY_PREVIEW_DATABASE="$TEST_DATABASE" SALLY_PREVIEW_DATABASE_USER="$TEST_DATABASE_USER" "$PREVIEW" serve >"$LOG" 2>&1 &
PREVIEW_PID=$!
for _ in $(seq 1 40); do
	if docker inspect "$CONTAINER" >/dev/null 2>&1; then
		NORMAL_CONTAINER_CREATED=1
	fi
	if curl -fsS "http://127.0.0.1:$PORT/" >"$LOG.body" 2>/dev/null; then
		break
	fi
	sleep 1
done
curl -fsS "http://127.0.0.1:$PORT/" >"$LOG.body"
rg -q 'sally_theme/style.css' "$LOG.body"
services_body_status=$(curl -sS -D "$SERVICES_HEADERS" -o "$SERVICES_BODY" -w '%{http_code}' "http://127.0.0.1:$PORT/services")
[ "$services_body_status" = '200' ]
[ -s "$SERVICES_BODY" ]
rg -qi '<html|<!doctype html' "$SERVICES_BODY"
if rg -qi 'PHP (Warning|Notice|Fatal error)|<(b>Warning|b>Notice|b>Fatal error)' "$SERVICES_HEADERS" "$SERVICES_BODY"; then
	printf '%s\n' 'Canonical services page emitted a PHP diagnostic.' >&2
	exit 1
fi
services_status=$(curl -sS -D "$SERVICES_HEADERS" -o "$SERVICES_BODY" -w '%{http_code}' "http://127.0.0.1:$PORT/services/")
[ "$services_status" = '301' ] || [ "$services_status" = '302' ]
rg -qi '^Location: .*\/services' "$SERVICES_HEADERS"
if rg -qi 'PHP (Warning|Notice|Fatal error)|<(b>Warning|b>Notice|b>Fatal error)' "$SERVICES_HEADERS" "$SERVICES_BODY"; then
	printf '%s\n' 'Services slash redirect emitted a PHP diagnostic.' >&2
	exit 1
fi
docker exec "$CONTAINER" wp --allow-root --path=/var/www/html/preview eval 'if (!defined("DISABLE_WP_CRON") || true !== DISABLE_WP_CRON || !defined("WPCACHEHOME") || "/var/www/html/preview/wp-content/plugins/wp-super-cache/" !== WPCACHEHOME) { exit(1); } $config = file_get_contents(ABSPATH . "wp-config.php"); if (1 !== substr_count($config, "DISABLE_WP_CRON")) { exit(1); }' >/dev/null 2>&1
docker exec "$CONTAINER" test -w /var/www/html/preview/wp-content/uploads
docker exec "$CONTAINER" wp --allow-root --path=/var/www/html/preview option update blogdescription 'isolated-preview-check' >/dev/null 2>&1
docker exec "$CONTAINER" wp --allow-root --path=/var/www/html/preview eval '$source = getenv("SALLY_THEME_SOURCE_DATABASE"); $marker = getenv("SALLY_THEME_PREVIEW_MARKER"); $expected = hash_hmac("sha256", DB_NAME . "|" . DB_USER . "|" . home_url(), DB_PASSWORD); if (!is_string($source) || "" === $source || !is_string($marker) || !preg_match("/^[a-f0-9]{64}$/", $marker) || !hash_equals($expected, $marker) || DB_NAME === $source || !class_exists("mysqli")) { exit(1); } $clone = mysqli_init(); mysqli_options($clone, MYSQLI_OPT_CONNECT_TIMEOUT, 2); if (!@mysqli_real_connect($clone, DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, 3306)) { exit(1); } mysqli_close($clone); $source_connection = mysqli_init(); mysqli_options($source_connection, MYSQLI_OPT_CONNECT_TIMEOUT, 2); $connected = @mysqli_real_connect($source_connection, DB_HOST, DB_USER, DB_PASSWORD, $source, 3306); $error = mysqli_connect_errno(); if ($connected || !in_array($error, array(1044, 1045), true)) { exit(1); } mysqli_close($source_connection);' >/dev/null 2>&1
docker exec -e SALLY_THEME_PREVIEW_MARKER=0000000000000000000000000000000000000000000000000000000000000000 "$CONTAINER" wp --allow-root --path=/var/www/html/preview eval '$expected = hash_hmac("sha256", DB_NAME . "|" . DB_USER . "|" . home_url(), DB_PASSWORD); if (hash_equals($expected, (string) getenv("SALLY_THEME_PREVIEW_MARKER"))) { exit(1); }' >/dev/null 2>&1
docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'if (false !== getenv("SALLY_THEME_SOURCE_DATABASE") || false !== getenv("SALLY_THEME_PREVIEW_MARKER")) { exit(1); }' >/dev/null 2>&1
docker exec "$CONTAINER" wp --allow-root --path=/var/www/html/preview eval 'if (!is_wp_error(wp_mail("preview@example.invalid", "blocked", "blocked"))) { exit(1); } if (!is_wp_error(wp_remote_get("https://example.com"))) { exit(1); }' >/dev/null 2>&1
docker exec "$CONTAINER" php -d allow_url_fopen=0 -d disable_functions=exec,system,shell_exec,passthru,proc_open,popen,mail,fsockopen,pfsockopen,stream_socket_client,stream_socket_server,socket_create,socket_connect,curl_init,curl_exec,curl_multi_init,curl_multi_exec,ftp_connect,ftp_ssl_connect -r 'if (ini_get("allow_url_fopen") !== "0") { exit(1); } foreach (array("mail", "fsockopen", "pfsockopen", "stream_socket_client", "socket_create", "curl_init", "curl_exec", "ftp_connect") as $function) { if (function_exists($function)) { exit(1); } }' >/dev/null
kill -TERM "$PREVIEW_PID"
for _ in $(seq 1 20); do
	kill -0 "$PREVIEW_PID" 2>/dev/null || break
	sleep 1
done
wait "$PREVIEW_PID" 2>/dev/null || true
! kill -0 "$PREVIEW_PID" 2>/dev/null
! docker inspect "$CONTAINER" >/dev/null 2>&1
NORMAL_CONTAINER_CREATED=0
PREVIEW_PID=''

after_theme=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi option get stylesheet 2>/dev/null)
after_posts=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval "global \$wpdb; echo (int) \$wpdb->get_var('SELECT COUNT(*) FROM ${prefix}posts');" 2>/dev/null)
after_config=$(shasum "$ROOT/wp-config.php" | awk '{print $1}')
if docker exec xampp-mariadb mariadb -uroot -Nse "SHOW DATABASES LIKE '$TEST_DATABASE';" | rg -x "$TEST_DATABASE" >/dev/null; then
	printf '%s\n' 'Owned test database remained after cleanup.' >&2
	exit 1
fi
if docker exec xampp-mariadb mariadb -uroot -Nse "SELECT User FROM mysql.user WHERE User = '$TEST_DATABASE_USER';" | rg -x "$TEST_DATABASE_USER" >/dev/null; then
	printf '%s\n' 'Owned test database user remained after cleanup.' >&2
	exit 1
fi
[ "$before_theme" = "$after_theme" ]
[ "$before_posts" = "$after_posts" ]
[ "$before_config" = "$after_config" ]
printf '%s\n' 'Preview isolation, collision, network, HTTP, editing, and SIGTERM checks passed'

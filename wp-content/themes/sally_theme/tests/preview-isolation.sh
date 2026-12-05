#!/bin/sh
set -eu

THEME_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
ROOT=$(CDPATH= cd -- "$THEME_DIR/../../../" && pwd)
PREVIEW="$THEME_DIR/tools/preview.sh"
PORT=${SALLY_PREVIEW_TEST_PORT:-8792}
CONTAINER="sally-theme-preview-test-$$"
COLLISION_CONTAINER="sally-theme-preview-collision-$$"
COLLISION_DB="sally_preview_collision_$$"
LOG=$(mktemp /tmp/sally-theme-preview-test.XXXXXX)
PREVIEW_PID=''
NORMAL_CONTAINER_CREATED=0
COLLISION_CONTAINER_CREATED=0
COLLISION_DB_CREATED=0
FIXTURE=''
OUTSIDE=''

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
	rm -f "$LOG" "$LOG.body"
}
trap cleanup EXIT INT TERM

[ -x "$PREVIEW" ]
before_theme=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi option get stylesheet 2>/dev/null)
prefix=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi db prefix 2>/dev/null)
before_posts=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval "global \$wpdb; echo (int) \$wpdb->get_var('SELECT COUNT(*) FROM ${prefix}posts');" 2>/dev/null)
before_config=$(shasum "$ROOT/wp-config.php" | awk '{print $1}')
before_preview_dbs=$(docker exec xampp-mariadb mariadb -uroot -Nse "SHOW DATABASES LIKE 'sally_preview_%';" | wc -l | tr -d ' ')
before_preview_users=$(docker exec xampp-mariadb mariadb -uroot -Nse "SELECT COUNT(*) FROM mysql.user WHERE User LIKE 'sally_p_%';")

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

OUTPUT=$($PREVIEW verify)
printf '%s\n' "$OUTPUT" | rg -x 'Preview isolation check passed'

SALLY_PREVIEW_PORT="$PORT" SALLY_PREVIEW_CONTAINER="$CONTAINER" "$PREVIEW" serve >"$LOG" 2>&1 &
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
docker exec "$CONTAINER" test -w /var/www/html/preview/wp-content/uploads
docker exec "$CONTAINER" wp --allow-root --path=/var/www/html/preview option update blogdescription 'isolated-preview-check' >/dev/null 2>&1
docker exec "$CONTAINER" wp --allow-root --path=/var/www/html/preview eval 'if (!is_wp_error(wp_mail("preview@example.invalid", "blocked", "blocked"))) { exit(1); } if (!is_wp_error(wp_remote_get("https://example.com"))) { exit(1); }' >/dev/null 2>&1
docker exec "$CONTAINER" php -d allow_url_fopen=0 -d disable_functions=exec,system,shell_exec,passthru,proc_open,popen,mail,fsockopen,pfsockopen,stream_socket_client,stream_socket_server,socket_create,socket_connect,curl_init,curl_exec,curl_multi_init,curl_multi_exec,ftp_connect,ftp_ssl_connect -r 'if (ini_get("allow_url_fopen") !== "0") { exit(1); } foreach (array("mail", "fsockopen", "pfsockopen", "stream_socket_client", "socket_create", "curl_init", "curl_exec", "ftp_connect") as $function) { if (function_exists($function)) { exit(1); } }' >/dev/null
kill -TERM "$PREVIEW_PID"
for _ in $(seq 1 20); do
	kill -0 "$PREVIEW_PID" 2>/dev/null || break
	sleep 1
done
! kill -0 "$PREVIEW_PID" 2>/dev/null
! docker inspect "$CONTAINER" >/dev/null 2>&1
NORMAL_CONTAINER_CREATED=0
PREVIEW_PID=''

after_theme=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi option get stylesheet 2>/dev/null)
after_posts=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval "global \$wpdb; echo (int) \$wpdb->get_var('SELECT COUNT(*) FROM ${prefix}posts');" 2>/dev/null)
after_config=$(shasum "$ROOT/wp-config.php" | awk '{print $1}')
after_preview_dbs=$(docker exec xampp-mariadb mariadb -uroot -Nse "SHOW DATABASES LIKE 'sally_preview_%';" | wc -l | tr -d ' ')
after_preview_users=$(docker exec xampp-mariadb mariadb -uroot -Nse "SELECT COUNT(*) FROM mysql.user WHERE User LIKE 'sally_p_%';")
[ "$before_theme" = "$after_theme" ]
[ "$before_posts" = "$after_posts" ]
[ "$before_config" = "$after_config" ]
[ "$before_preview_dbs" = "$after_preview_dbs" ]
[ "$before_preview_users" = "$after_preview_users" ]
printf '%s\n' 'Preview isolation, collision, network, HTTP, editing, and SIGTERM checks passed'

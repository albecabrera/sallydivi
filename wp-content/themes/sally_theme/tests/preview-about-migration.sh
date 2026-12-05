#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=/var/www/html/preview
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
TEST="$WP_PATH/wp-content/themes/sally_theme/tests/preview-about-migration.php"
REQ="$WP_PATH/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
fail() { printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2; exit 1; }
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail
docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --require="$REQ" eval '
$host=wp_parse_url(home_url(),PHP_URL_HOST);$marker=getenv("SALLY_THEME_PREVIEW_MARKER");$source=getenv("SALLY_THEME_SOURCE_DATABASE");if("local"!==(defined("WP_ENVIRONMENT_TYPE")?WP_ENVIRONMENT_TYPE:"")||!in_array($host,array("127.0.0.1","localhost"),true)||"sally_theme"!==get_stylesheet()||!is_string($marker)||!preg_match("/^[a-f0-9]{64}$/",$marker)||!is_string($source)||""===$source||!defined("DB_USER")||"root"===DB_USER||!defined("DB_NAME")||DB_NAME===$source||!class_exists("mysqli"))exit(1);if(!hash_equals(hash_hmac("sha256",DB_NAME."|".DB_USER."|".home_url(),DB_PASSWORD),$marker))exit(1);$c=mysqli_init();mysqli_options($c,MYSQLI_OPT_CONNECT_TIMEOUT,2);if(!@mysqli_real_connect($c,DB_HOST,DB_USER,DB_PASSWORD,DB_NAME,3306))exit(1);mysqli_close($c);$s=mysqli_init();mysqli_options($s,MYSQLI_OPT_CONNECT_TIMEOUT,2);$open=@mysqli_real_connect($s,DB_HOST,DB_USER,DB_PASSWORD,$source,3306);$errno=mysqli_connect_errno();if($open||!in_array($errno,array(1044,1045),true))exit(1);mysqli_close($s);
' >/dev/null 2>&1 || fail
printf '%s\n' 'Target isolation proof passed before synchronization; source database denied.'
for relative in wp-content/themes/sally_theme/tools/about-components.php wp-content/themes/sally_theme/tools/preview-about-migration.php wp-content/themes/sally_theme/tests/preview-about-migration.php wp-content/themes/sally_theme/tools/divi-page-draft.php; do
	docker cp "$ROOT/$relative" "$CONTAINER:$WP_PATH/$relative"
	local_hash=$(shasum -a 256 "$ROOT/$relative" | awk '{print $1}')
	clone_hash=$(docker exec "$CONTAINER" sha256sum "$WP_PATH/$relative" | awk '{print $1}')
	[ "$local_hash" = "$clone_hash" ] || fail
done
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run eval-file "$TEST"
for stage in after_backup after_update upgrade_after_backup upgrade_after_update edit tamper; do docker exec -e SALLY_PREVIEW_ABOUT_STAGE="$stage" "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file "$TEST"; done
output=$(run eval-file "$WP_PATH/wp-content/themes/sally_theme/tools/preview-about-migration.php")
printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true);if(!is_array($j)||!in_array($j["status"],array("migrated","already_migrated"),true))exit(1);if($j["status"]==="migrated"&&($j["preview_only"]!==true||$j["warning_count"]!==981||$j["visual_interaction_parity"]!=="unverified"))exit(1);echo $j["status"]."\n";'
second=$(run eval-file "$WP_PATH/wp-content/themes/sally_theme/tools/preview-about-migration.php")
printf '%s\n' "$second" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true);if(!is_array($j)||$j["status"]!=="already_migrated")exit(1);echo "about-idempotent-json-ok\n";'
printf '%s\n' 'Preview About migration smoke passed: clone-only upgrade, 981 warnings, backup, rollback and idempotency.'

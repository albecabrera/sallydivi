#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=/var/www/html/preview
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
REQ="$WP_PATH/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
PROOF='if("local" !== (defined("WP_ENVIRONMENT_TYPE") ? WP_ENVIRONMENT_TYPE : "") || "sally_theme" !== get_stylesheet() || !in_array(wp_parse_url(home_url(),PHP_URL_HOST),array("127.0.0.1","localhost"),true) || !defined("DB_USER") || "root" === DB_USER || !defined("DB_NAME") || !class_exists("mysqli")){exit(1);} $marker=getenv("SALLY_THEME_PREVIEW_MARKER"); $source=getenv("SALLY_THEME_SOURCE_DATABASE"); if(!is_string($marker) || !preg_match("/^[a-f0-9]{64}$/",$marker) || !is_string($source) || "" === $source || $source === DB_NAME || !hash_equals(hash_hmac("sha256",DB_NAME."|".DB_USER."|".home_url(),DB_PASSWORD),$marker)){exit(1);} $clone=mysqli_init(); mysqli_options($clone,MYSQLI_OPT_CONNECT_TIMEOUT,2); if(!@mysqli_real_connect($clone,DB_HOST,DB_USER,DB_PASSWORD,DB_NAME,3306)){exit(1);} mysqli_close($clone); $conn=mysqli_init(); mysqli_options($conn,MYSQLI_OPT_CONNECT_TIMEOUT,2); $open=@mysqli_real_connect($conn,DB_HOST,DB_USER,DB_PASSWORD,$source,3306); $errno=mysqli_connect_errno(); if($open || !in_array($errno,array(1044,1045),true)){exit(1);} mysqli_close($conn);'
fail() { printf '%s\n' 'CAPTCHA target isolation proof failed; no copy or database write attempted.' >&2; exit 1; }
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail
docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --require="$REQ" eval "$PROOF" >/dev/null 2>&1 || fail
printf '%s\n' 'CAPTCHA target isolation proof passed.'
docker exec "$CONTAINER" mkdir -p "$WP_PATH/wp-content/plugins/sally-arithmetic-captcha/tests"
docker cp "$ROOT/wp-content/plugins/sally-arithmetic-captcha/sally-arithmetic-captcha.php" "$CONTAINER:$WP_PATH/wp-content/plugins/sally-arithmetic-captcha/sally-arithmetic-captcha.php"
docker cp "$ROOT/wp-content/plugins/sally-arithmetic-captcha/tests/captcha-smoke.php" "$CONTAINER:$WP_PATH/wp-content/plugins/sally-arithmetic-captcha/tests/captcha-smoke.php"
docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval-file "$WP_PATH/wp-content/plugins/sally-arithmetic-captcha/tests/captcha-smoke.php"

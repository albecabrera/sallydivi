#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/contact-submission-integration.php
SOURCE_ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
fail_target_proof() { printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2; exit 1; }
[ "$WP_PATH" = /var/www/html/preview ] || fail_target_proof
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail_target_proof
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail_target_proof
# Prove the clone marker and source-DB authorization denial before any docker cp or DB write.
docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --require="$REQ" eval '
$host=wp_parse_url(home_url(),PHP_URL_HOST); $marker=getenv("SALLY_THEME_PREVIEW_MARKER"); $source=getenv("SALLY_THEME_SOURCE_DATABASE");
if("local" !== (defined("WP_ENVIRONMENT_TYPE") ? WP_ENVIRONMENT_TYPE : "") || !in_array($host,array("127.0.0.1","localhost"),true) || "sally_theme" !== get_stylesheet() || !is_string($marker) || !preg_match("/^[a-f0-9]{64}$/",$marker) || !is_string($source) || "" === $source || !defined("DB_USER") || "root" === DB_USER || !defined("DB_NAME") || DB_NAME === $source || !class_exists("mysqli")){exit(1);}
if(!hash_equals(hash_hmac("sha256",DB_NAME."|".DB_USER."|".home_url(),DB_PASSWORD),$marker)){exit(1);}
$c=mysqli_init(); mysqli_options($c,MYSQLI_OPT_CONNECT_TIMEOUT,2); if(!@mysqli_real_connect($c,DB_HOST,DB_USER,DB_PASSWORD,DB_NAME,3306)){exit(1);} mysqli_close($c);
$s=mysqli_init(); mysqli_options($s,MYSQLI_OPT_CONNECT_TIMEOUT,2); $ok=@mysqli_real_connect($s,DB_HOST,DB_USER,DB_PASSWORD,$source,3306); $error=mysqli_connect_errno(); if($ok || !in_array($error,array(1044,1045),true)){exit(1);} mysqli_close($s);
' >/dev/null 2>&1 || fail_target_proof
printf '%s\n' 'Target isolation proof passed before clone synchronization.'
docker cp "$SOURCE_ROOT/wp-content/themes/sally_theme/tools/migrate-simple-contact.php" "$CONTAINER:$WP_PATH/wp-content/themes/sally_theme/tools/migrate-simple-contact.php"
docker cp "$SOURCE_ROOT/wp-content/themes/sally_theme/tests/contact-submission-integration.php" "$CONTAINER:$WP_PATH/wp-content/themes/sally_theme/tests/contact-submission-integration.php"
docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval-file "$TEST"
printf '%s\n' 'Contact submission integration passed.'

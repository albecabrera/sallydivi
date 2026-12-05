#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/migrate-simple-contact.php
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/migrate-simple-contact.php
run() { docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" "$@"; }
set +e
out=$(docker exec -e SALLY_THEME_PREVIEW_MARKER=invalid "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval 'define("SALLY_SIMPLE_CONTACT_TEST",true); require WP_CONTENT_DIR . "/themes/sally_theme/tools/migrate-simple-contact.php"; $r=sally_simple_contact_report(); if(!is_wp_error($r)){exit(2);} WP_CLI::error($r->get_error_code());' 2>&1)
status=$?
set -e
[ "$status" -eq 1 ] || { printf '%s\n' "$out" >&2; exit 1; }
printf '%s\n' "$out" | rg -F -q 'sally_simple_contact_not_isolated'
if printf '%s\n' "$out" | rg -q '@|PRIVATE_|Name|Message|DONE'; then printf '%s\n' 'Unproven output disclosed private source data.' >&2; exit 1; fi
printf '%s\n' 'Simple contact no-proof refusal passed.'
valid=$(docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval 'define("SALLY_SIMPLE_CONTACT_TEST",true); require WP_CONTENT_DIR . "/themes/sally_theme/tools/migrate-simple-contact.php"; $r=sally_simple_contact_preview_guard(); if(is_wp_error($r)){exit(1);} echo "valid-preview-proof";')
[ "$valid" = valid-preview-proof ]
docker cp "$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)/tools/migrate-simple-contact.php" "$CONTAINER:$WP_PATH/wp-content/themes/sally_theme/tools/migrate-simple-contact.php"
docker cp "$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)/migrate-simple-contact.php" "$CONTAINER:$WP_PATH/wp-content/themes/sally_theme/tests/migrate-simple-contact.php"
before_cap=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'echo hash("sha256",get_post(987550602)->post_content)."|".hash("sha256",get_post(987550609)->post_content)."|".count(get_posts(array("post_type"=>"wpforms","post_status"=>"any","fields"=>"ids","numberposts"=>-1)));')
set +e
capability=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$SCRIPT" apply 2>&1)
capability_status=$?
set -e
[ "$capability_status" -eq 1 ] || { printf '%s\n' "$capability" >&2; exit 1; }
printf '%s\n' "$capability" | rg -F -q 'sally_simple_contact_capability_required'
if printf '%s\n' "$capability" | rg -q '@|PRIVATE_|Name|Message|DONE|Neue|Absenden'; then printf '%s\n' 'Capability refusal disclosed private source data.' >&2; exit 1; fi
after_cap=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'echo hash("sha256",get_post(987550602)->post_content)."|".hash("sha256",get_post(987550609)->post_content)."|".count(get_posts(array("post_type"=>"wpforms","post_status"=>"any","fields"=>"ids","numberposts"=>-1)));')
[ "$before_cap" = "$after_cap" ]
set +e
out=$(run eval-file "$TEST" 2>&1)
status=$?
set -e
[ "$status" -eq 0 ] || { printf '%s\n' "$out" >&2; exit 1; }
printf '%s\n' "$out" | rg -F -q 'Simple contact migration tests passed'
printf '%s\n' 'Simple contact migration smoke passed.'

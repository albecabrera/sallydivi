#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-about-migration.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run eval-file "$TEST"
for stage in after_backup after_update edit tamper; do docker exec -e SALLY_PREVIEW_ABOUT_STAGE="$stage" "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file "$TEST"; done
output=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file /var/www/html/preview/wp-content/themes/sally_theme/tools/preview-about-migration.php)
printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||!in_array($j["status"],array("migrated","already_migrated"),true)) exit(1); if($j["status"]==="migrated" && ($j["preview_only"]!==true||$j["warning_count"]!==935||$j["visual_interaction_parity"]!=="unverified")) exit(1); echo $j["status"]."\n";'
second=$(run eval-file /var/www/html/preview/wp-content/themes/sally_theme/tools/preview-about-migration.php)
printf '%s\n' "$second" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||$j["status"]!=="already_migrated") exit(1); echo "about-idempotent-json-ok\n";'
printf '%s\n' 'Preview About migration smoke passed: clone-only reviewed migration, 935 warnings, schema round-trip, rollback, safety rejection and idempotency verified.'

#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/preview-offer-migration.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-offer-migration.php
ROLLBACK_TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-offer-migration-rollback.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run_stage() { docker exec -e SALLY_PREVIEW_ROLLBACK_STAGE="$1" "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file "$ROLLBACK_TEST"; }
run eval-file "$TEST"
for stage in success after_backup after_metadata after_update mixed edit tamper; do run_stage "$stage"; done
before=$(run eval 'foreach(array(987550703,987550700) as $id){$p=get_post($id);echo $id.":".hash("sha256",$p->post_content)."|".strlen((string)get_post_meta($id,"_sally_theme_offer_original",true))."|".get_post_meta($id,"_sally_theme_offer_hash",true)."\n";}')
output=$(run eval-file "$SCRIPT")
status=$(printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||!in_array($j["status"],array("migrated","already_migrated"),true)) exit(1); if($j["status"]==="migrated"){if($j["preview_only"]!==true||$j["visual_interaction_parity"]!=="unverified"||count($j["pages"])!==2)exit(1);foreach($j["pages"] as $p){$expected=("onlinekurs"===$p["slug"]?258:154);if($p["warning_count"]!==$expected||$p["parity"]!=="unverified")exit(1);}} echo $j["status"];')
after=$(run eval 'foreach(array(987550703,987550700) as $id){$p=get_post($id);echo $id.":".hash("sha256",$p->post_content)."|".strlen((string)get_post_meta($id,"_sally_theme_offer_original",true))."|".get_post_meta($id,"_sally_theme_offer_hash",true)."\n";}')
if [ "$status" = migrated ]; then [ "$before" != "$after" ]; else [ "$before" = "$after" ]; fi
second=$(run eval-file "$SCRIPT")
printf '%s\n' "$second" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||$j["status"]!=="already_migrated") exit(1); echo "preview-idempotent-json-ok\n";'
printf '%s\n' 'Preview offer migration smoke passed: clone-only writes, warning counts, schema output and idempotency verified.'

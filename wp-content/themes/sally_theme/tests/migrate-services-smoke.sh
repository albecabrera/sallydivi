#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/migrate-services.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/migrate-services.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run_unproven() { docker exec -e SALLY_THEME_PREVIEW_MARKER=invalid "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
valid=$(run eval 'define("SALLY_SERVICES_TEST",true); require WP_CONTENT_DIR . "/themes/sally_theme/tools/migrate-services.php"; $r=sally_services_assert_preview(); if(is_wp_error($r)){exit(1);} echo "valid-preview-proof";')
[ "$valid" = "valid-preview-proof" ]
run_unproven eval-file "$TEST"
before=$(run eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256",$p->post_content)."|".wp_count_posts("page")->publish."|".get_post_meta(987550596,"_sally_theme_services_original",true);')
set +e
output=$(run_unproven eval-file "$SCRIPT" 987550596 2>&1)
status=$?
set -e
[ "$status" -eq 1 ] || { printf '%s\n' "$output" >&2; exit 1; }
printf '%s\n' "$output" | rg -F -q 'Refusing migration: isolated preview marker and clone-credential proof are required.'
after=$(run_unproven eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256",$p->post_content)."|".wp_count_posts("page")->publish."|".get_post_meta(987550596,"_sally_theme_services_original",true);')
[ "$before" = "$after" ]
printf '%s\n' 'Migration safety smoke passed: public CLI refusal has exit 1 and no content/meta/counter mutation.'

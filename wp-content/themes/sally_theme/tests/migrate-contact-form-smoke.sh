#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/migrate-contact-form.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/migrate-contact-form.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run_unproven() { docker exec -e SALLY_THEME_PREVIEW_MARKER=invalid "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
valid=$(run eval 'define("SALLY_CONTACT_FORM_TEST",true); require WP_CONTENT_DIR . "/themes/sally_theme/tools/migrate-contact-form.php"; $r=sally_contact_assert_preview(); if(is_wp_error($r)){exit(1);} echo "valid-preview-proof";')
[ "$valid" = "valid-preview-proof" ]
before=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".hash("sha256",get_post(987550609)->post_content)."|".(int)(wp_count_posts("wpforms")->publish ?? 0);')
set +e
output=$(run_unproven eval-file "$TEST" 2>&1)
status=$?
set -e
[ "$status" -eq 0 ] || { printf '%s\n' "$output" >&2; exit 1; }
printf '%s\n' "$output" | rg -F -q 'Contact migration contract tests passed'
after=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".hash("sha256",get_post(987550609)->post_content)."|".(int)(wp_count_posts("wpforms")->publish ?? 0);')
[ "$before" = "$after" ]
set +e
actual=$(run eval-file "$SCRIPT" 2>&1)
actual_status=$?
set -e
[ "$actual_status" -eq 1 ]
printf '%s\n' "$actual" | rg -F -q 'sally_contact_structural_gap'
printf '%s\n' "$actual" | rg -F -q 'conditional logic is not representable by WPForms Lite'
if printf '%s\n' "$actual" | rg -q '@|PRIVATE|Synthetic label|Name|Message'; then printf '%s\n' 'Migration output disclosed a recipient, label, or private marker.' >&2; exit 1; fi
set +e
repeat=$(run eval-file "$SCRIPT" 2>&1)
repeat_status=$?
set -e
[ "$repeat_status" -eq 1 ]
[ "$actual" = "$repeat" ]
after_actual=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".hash("sha256",get_post(987550609)->post_content)."|".(int)(wp_count_posts("wpforms")->publish ?? 0);')
[ "$before" = "$after_actual" ]
printf '%s\n' 'Actual published-form refusal passed: deterministic exit 1, no sensitive output, idempotent and no-write.'
set +e
apply=$(run_unproven eval-file "$SCRIPT" apply 2>&1)
apply_status=$?
set -e
[ "$apply_status" -eq 1 ]
printf '%s\n' "$apply" | rg -F -q 'sally_contact_not_isolated'
printf '%s\n' 'Contact migration safety smoke passed: unproven CLI refusal has exit 1 and no source/form mutation.'

#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/divi-page-draft.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/divi-page-draft.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run eval-file "$TEST"
for id in 987550602 987550703 987550700 987550606; do
  output=$(run eval-file "$SCRIPT" "$id")
  printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||!in_array($j["mode"],["draft","partial"],true)||empty($j["content"])||empty($j["page"]["id"])||empty($j["page"]["slug"])||!isset($j["manifest"]["text"])||!isset($j["manifest"]["links"])) exit(1); if($j["page"]["id"]===987550606&&($j["mode"]!=="partial"||empty($j["errors"]))) exit(1); echo $j["page"]["slug"]."-json-ok\n";'
done
reviewed_before=$(run eval 'echo hash("sha256",get_post(987550606)->post_content)."|".wp_count_posts("page")->publish;')
reviewed_output=$(run eval-file "$SCRIPT" 987550606 reviewed)
printf '%s\n' "$reviewed_output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); $codes=array_column($j["warnings"]??[],"code"); if(!is_array($j)||$j["mode"]!=="reviewed"||$j["draft_mode"]!=="reviewed"||!in_array("sally_about_reviewed_empty_code_omitted",$codes,true)||!in_array("sally_about_reviewed_button_no_destination",$codes,true)||!empty($j["errors"])) exit(1); echo "ueber-uns-reviewed-json-ok\n";'
reviewed_after=$(run eval 'echo hash("sha256",get_post(987550606)->post_content)."|".wp_count_posts("page")->publish;')
[ "$reviewed_before" = "$reviewed_after" ]
set +e
error=$(run eval-file "$SCRIPT" 987550596 2>&1)
status=$?
set -e
[ "$status" -eq 1 ] || { printf '%s\n' "$error" >&2; exit 1; }
printf '%s\n' "$error" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||$j["error"]!=="sally_divi_page_draft_wrong_page"||strpos($j["message"],"Home (ID 987550602)")===false||strpos($j["message"],"ueber-uns (ID 987550606)")===false) exit(1); echo "invalid-id-json-error\n";'
set +e
bad_mode=$(run eval-file "$SCRIPT" 987550606 unsupported-mode 2>&1)
bad_mode_status=$?
set -e
[ "$bad_mode_status" -eq 1 ]
printf '%s\n' "$bad_mode" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||$j["error"]!=="sally_divi_page_draft_invalid_mode") exit(1); echo "invalid-mode-json-error\n";'
printf '%s\n' 'Divi page draft safety smoke passed: strict/reviewed JSON, unsupported handling, CLI errors and no-write tests verified.'

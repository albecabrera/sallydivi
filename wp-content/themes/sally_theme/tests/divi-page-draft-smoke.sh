#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/divi-page-draft.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/divi-page-draft.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run eval-file "$TEST"
for id in 987550703 987550700 987550606; do
  output=$(run eval-file "$SCRIPT" "$id")
  printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||!in_array($j["mode"],["draft","partial"],true)||empty($j["content"])||empty($j["page"]["id"])||empty($j["page"]["slug"])||!isset($j["manifest"]["text"])||!isset($j["manifest"]["links"])) exit(1); if($j["page"]["id"]===987550606&&($j["mode"]!=="partial"||empty($j["errors"]))) exit(1); echo $j["page"]["slug"]."-json-ok\n";'
done
set +e
error=$(run eval-file "$SCRIPT" 987550596 2>&1)
status=$?
set -e
[ "$status" -eq 1 ] || { printf '%s\n' "$error" >&2; exit 1; }
printf '%s\n' "$error" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||$j["error"]!=="sally_divi_page_draft_wrong_page") exit(1); echo "invalid-id-json-error\n";'
printf '%s\n' 'Divi page draft safety smoke passed: JSON, unsupported handling and no-write tests verified.'

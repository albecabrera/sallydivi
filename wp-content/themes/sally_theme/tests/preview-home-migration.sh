#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=/var/www/html/preview
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
TEST="$WP_PATH/wp-content/themes/sally_theme/tests/preview-home-migration.php"
REQ="$WP_PATH/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
fail() { printf '%s\n' 'Home preview isolation proof failed.' >&2; exit 1; }
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
for relative in wp-content/themes/sally_theme/tools/home-components.php wp-content/themes/sally_theme/tools/preview-home-migration.php wp-content/themes/sally_theme/tools/divi-page-draft.php wp-content/themes/sally_theme/tests/preview-home-migration.php; do docker cp "$ROOT/$relative" "$CONTAINER:$WP_PATH/$relative"; done
run eval-file "$TEST"
for stage in after_backup after_metadata after_update; do docker exec -e SALLY_PREVIEW_HOME_STAGE="$stage" "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file "$TEST"; done
docker exec -e SALLY_PREVIEW_HOME_STAGE=partial "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file "$TEST"
output=$(run eval-file "$WP_PATH/wp-content/themes/sally_theme/tools/preview-home-migration.php")
printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true);if(!is_array($j)||!in_array($j["status"],array("migrated","already_migrated"),true))exit(1);if("migrated"===$j["status"]&&($j["preview_only"]!==true||$j["visual_interaction_parity"]!=="unverified"))exit(1);echo "home-migrated-json-ok\n";'
content=$(run eval 'echo get_post(987550602)->post_content;')
printf '%s\n' "$content" | rg -F '[wpforms id="' >/dev/null || fail
printf '%s\n' "$content" | rg -F 'private@example' >/dev/null && fail || true
printf '%s\n' 'Preview Home migration smoke passed: clone proof, mapped native WPForms shortcode, arithmetic-plugin gate, rollback and idempotence.'

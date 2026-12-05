#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=/var/www/html/preview
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
REQ="$WP_PATH/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
fail() { printf '%s\n' 'Newsletter target isolation failed; no copy or submission.' >&2; exit 1; }
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail
docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --require="$REQ" eval 'define("SALLY_SERVICES_TEST",true);require_once WP_CONTENT_DIR."/themes/sally_theme/tools/migrate-services.php";if(true!==sally_services_assert_preview())exit(1);' >/dev/null 2>&1 || fail
printf '%s\n' 'Newsletter clone isolation and source DB denial passed.'
docker exec "$CONTAINER" mkdir -p "$WP_PATH/wp-content/plugins/sally-newsletter/tests"
docker cp "$ROOT/wp-content/plugins/sally-newsletter/sally-newsletter.php" "$CONTAINER:$WP_PATH/wp-content/plugins/sally-newsletter/sally-newsletter.php"
docker cp "$ROOT/wp-content/plugins/sally-newsletter/tests/newsletter-smoke.php" "$CONTAINER:$WP_PATH/wp-content/plugins/sally-newsletter/tests/newsletter-smoke.php"
docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval-file "$WP_PATH/wp-content/plugins/sally-newsletter/tests/newsletter-smoke.php"

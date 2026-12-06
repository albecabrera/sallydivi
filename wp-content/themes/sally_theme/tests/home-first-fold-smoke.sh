#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
REQ="$WP_PATH/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
TEST="$WP_PATH/wp-content/themes/sally_theme/tests/home-first-fold.php"
fail() { printf '%s\n' 'Home header isolation proof failed; no preview write attempted.' >&2; exit 1; }
[ "$WP_PATH" = /var/www/html/preview ] || fail
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail
docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval 'define("SALLY_SERVICES_TEST",true);require_once WP_CONTENT_DIR."/themes/sally_theme/tools/migrate-services.php";if(true!==sally_services_assert_preview())exit(1);' >/dev/null 2>&1 || fail
for relative in wp-content/themes/sally_theme/functions.php wp-content/themes/sally_theme/header.php wp-content/themes/sally_theme/index.php wp-content/themes/sally_theme/assets/header.css wp-content/themes/sally_theme/assets/home.css wp-content/themes/sally_theme/tests/home-first-fold.php; do
	docker cp "$ROOT/$relative" "$CONTAINER:$WP_PATH/$relative"
	[ "$(shasum -a 256 "$ROOT/$relative" | awk '{print $1}')" = "$(docker exec "$CONTAINER" sha256sum "$WP_PATH/$relative" | awk '{print $1}')" ] || fail
done
docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval-file "$TEST"

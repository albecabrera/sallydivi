#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
REQ="$WP_PATH/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
TEST="$WP_PATH/wp-content/themes/sally_theme/tests/preview-contact-migration.php"
fail() { printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2; exit 1; }
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
# The proof fixture and its local tool dependencies must be copied before it can execute; it creates no data.
for relative in wp-content/themes/sally_theme/tools/contact-page-draft.php wp-content/themes/sally_theme/tools/preview-contact-migration.php wp-content/themes/sally_theme/tests/contact-page-draft.php wp-content/themes/sally_theme/tests/preview-contact-migration.php; do
	docker cp "$ROOT/$relative" "$CONTAINER:$WP_PATH/$relative"
done
set +e
out=$(docker exec -e SALLY_THEME_PREVIEW_MARKER=invalid "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" eval-file "$TEST" 2>&1)
status=$?
set -e
[ "$status" -eq 0 ] || { printf '%s\n' "$out" >&2; exit 1; }
printf '%s\n' "$out" | rg -F -q 'Invalid clone proof rejected'
printf '%s\n' 'RED fixture passed: invalid proof rejected before writes.'
for relative in wp-content/themes/sally_theme/tools/contact-page-draft.php wp-content/themes/sally_theme/tools/preview-contact-migration.php wp-content/themes/sally_theme/tests/contact-page-draft.php wp-content/themes/sally_theme/tests/preview-contact-migration.php; do
	docker cp "$ROOT/$relative" "$CONTAINER:$WP_PATH/$relative"
	[ "$(shasum -a 256 "$ROOT/$relative" | awk '{print $1}')" = "$(docker exec "$CONTAINER" sha256sum "$WP_PATH/$relative" | awk '{print $1}')" ] || fail
done
run() { docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval-file "$TEST"; }
run
for stage in after_backup after_update; do docker exec -e SALLY_PREVIEW_CONTACT_STAGE="$stage" -e SALLY_PREVIEW_CONTACT_FAIL="$stage" "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" eval-file "$TEST"; done
printf '%s\n' 'GREEN fixture passed: clone-only Contact migration, exact backup/hash, rollback, idempotency and human-edit guard.'

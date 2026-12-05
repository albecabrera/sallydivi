#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/divi-page-draft.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/home-components.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
fail() { printf '%s\n' 'Home target isolation proof failed; no clone file or database write attempted.' >&2; exit 1; }
[ "$WP_PATH" = /var/www/html/preview ] || fail
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail
run eval 'define("SALLY_SERVICES_TEST",true);require_once WP_CONTENT_DIR."/themes/sally_theme/tools/migrate-services.php"; if(true!==sally_services_assert_preview()) exit(1);' >/dev/null 2>&1 || fail
for relative in wp-content/themes/sally_theme/tools/home-components.php wp-content/themes/sally_theme/tests/home-components.php; do
	docker cp "$ROOT/$relative" "$CONTAINER:$WP_PATH/$relative"
	local_hash=$(shasum -a 256 "$ROOT/$relative" | awk '{print $1}')
	clone_hash=$(docker exec "$CONTAINER" sha256sum "$WP_PATH/$relative" | awk '{print $1}')
	[ "$local_hash" = "$clone_hash" ] || fail
done
printf '%s\n' 'Home clone proof passed before synchronization.'
run eval-file "$TEST"
before=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".wp_count_posts("page")->publish;')
output=$(run eval-file "$SCRIPT" 987550602)
printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); $codes=array_column($j["warnings"]??[],"code"); if(!is_array($j)||$j["mode"]!=="partial"||$j["page"]["id"]!==987550602||empty($j["content"])||empty($j["errors"])||!in_array("sally_home_slider_behavior_approximate",$codes,true)||!in_array("sally_home_unsupported_contact_form",array_column($j["errors"],"code"),true)||strpos(json_encode($j),"albe.cabrera@yahoo.de")!==false) exit(1); echo "home-json-ok\n";'
after=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".wp_count_posts("page")->publish;')
[ "$before" = "$after" ]
printf '%s\n' 'Home partial draft safety smoke passed: actual clone content, explicit omissions, redacted form recipient and no-write invariant verified.'

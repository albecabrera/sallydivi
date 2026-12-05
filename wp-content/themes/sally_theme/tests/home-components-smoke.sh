#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/divi-page-draft.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/home-components.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run eval-file "$TEST"
before=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".wp_count_posts("page")->publish;')
output=$(run eval-file "$SCRIPT" 987550602)
printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); $codes=array_column($j["warnings"]??[],"code"); if(!is_array($j)||$j["mode"]!=="partial"||$j["page"]["id"]!==987550602||empty($j["content"])||empty($j["errors"])||!in_array("sally_home_slider_interaction_omitted",$codes,true)||!in_array("sally_home_unsupported_contact_form",array_column($j["errors"],"code"),true)||strpos(json_encode($j),"albe.cabrera@yahoo.de")!==false) exit(1); echo "home-json-ok\n";'
after=$(run eval 'echo hash("sha256",get_post(987550602)->post_content)."|".wp_count_posts("page")->publish;')
[ "$before" = "$after" ]
printf '%s\n' 'Home partial draft safety smoke passed: actual clone content, explicit omissions, redacted form recipient and no-write invariant verified.'

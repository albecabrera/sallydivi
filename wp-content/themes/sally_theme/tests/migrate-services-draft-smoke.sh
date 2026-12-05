#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/migrate-services.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/migrate-services-draft.php
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
run() { docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" --skip-plugins --require="$REQ" "$@"; }
run eval-file "$TEST"
set +e
output=$(run eval-file "$SCRIPT" draft 987550596 2>&1)
status=$?
set -e
[ "$status" -eq 0 ] || { printf '%s\n' "$output" >&2; exit 1; }
printf '%s\n' "$output" | tail -n 1 | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!is_array($j)||$j["mode"]!=="draft"||$j["post_id"]!==987550596||empty($j["content"])||empty($j["warnings"])||!in_array("http://localhost/sallydivi/wechseljahrecoaching",$j["links"],true)||false===strpos(json_encode($j["text"]),"Mehr erfahren")||false===strpos(json_encode($j["text"]),"Meine Angebote")){exit(1);} echo "draft-json-ok\n";'
before=$(run eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256",$p->post_content)."|".wp_count_posts("page")->publish."|".get_post_meta(987550596,"_sally_theme_services_original",true);')
run eval-file "$SCRIPT" draft 987550596 >/dev/null
after=$(run eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256",$p->post_content)."|".wp_count_posts("page")->publish."|".get_post_meta(987550596,"_sally_theme_services_original",true);')
[ "$before" = "$after" ]
printf '%s\n' 'Draft safety smoke passed: JSON report and no-write invariant verified.'

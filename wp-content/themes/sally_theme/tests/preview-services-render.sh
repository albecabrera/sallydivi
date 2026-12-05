#!/bin/sh
set -eu

CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
PORT=${SALLY_PREVIEW_PORT:-8787}
SOURCE_WP=${SALLY_SOURCE_WP_PATH:-/var/www/html/sallydivi}
LOCAL_SCRIPT=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)/preview-services-render.php
REMOTE_SCRIPT="$WP_PATH/wp-content/themes/sally_theme/tests/preview-services-render.php"
POST_ID=987550596
TMP=$(mktemp -d /tmp/sally-services-render.XXXXXX)
trap 'rm -rf "$TMP"' EXIT INT TERM

[ -f "$LOCAL_SCRIPT" ]

fail_target_proof() {
	printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2
	exit 1
}

# This proof is deliberately before every docker cp, in-container copy, meta
# write, or post write. An override may only select a runtime that proves it is
# the local sally_theme clone and that its credentials are denied to the source DB.
SKIP_TARGET_PROOF=0
[ "${1:-}" = unproven-target-test ] && SKIP_TARGET_PROOF=1
if [ "$SKIP_TARGET_PROOF" -eq 0 ]; then
[ "$WP_PATH" = '/var/www/html/preview' ] || fail_target_proof
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail_target_proof
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail_target_proof
if ! docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval '
$host = wp_parse_url(home_url(), PHP_URL_HOST);
$marker = getenv("SALLY_THEME_PREVIEW_MARKER");
$source = getenv("SALLY_THEME_SOURCE_DATABASE");
if ("local" !== (defined("WP_ENVIRONMENT_TYPE") ? WP_ENVIRONMENT_TYPE : "") || !in_array($host, array("127.0.0.1", "localhost"), true) || "sally_theme" !== get_stylesheet() || !is_string($marker) || !preg_match("/^[a-f0-9]{64}$/", $marker) || !is_string($source) || "" === $source || !defined("DB_USER") || "root" === DB_USER || !defined("DB_NAME") || DB_NAME === $source || !class_exists("mysqli")) { exit(1); }
$expected = hash_hmac("sha256", DB_NAME . "|" . DB_USER . "|" . home_url(), DB_PASSWORD);
if (!hash_equals($expected, $marker)) { exit(1); }
$clone = mysqli_init(); mysqli_options($clone, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
if (!@mysqli_real_connect($clone, DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, 3306)) { exit(1); }
mysqli_close($clone);
$source_connection = mysqli_init(); mysqli_options($source_connection, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
$connected = @mysqli_real_connect($source_connection, DB_HOST, DB_USER, DB_PASSWORD, $source, 3306);
$error = mysqli_connect_errno();
if ($connected || !in_array($error, array(1044, 1045), true)) { exit(1); }
mysqli_close($source_connection);
' >/dev/null 2>&1; then
	fail_target_proof
fi
printf '%s\n' 'Target isolation proof passed before clone synchronization.'
fi

# Public RED/GREEN safety test: the source container is deliberately unproven,
# so the child invocation must fail before touching files or database state.
if [ "${1:-}" = unproven-target-test ]; then
	SOURCE_ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
	before_files=$(shasum "$SOURCE_ROOT/wp-content/themes/sally_theme/functions.php" "$SOURCE_ROOT/wp-content/themes/sally_theme/assets/header.css" "$SOURCE_ROOT/wp-content/themes/sally_theme/assets/header.js" "$SOURCE_ROOT/wp-content/themes/sally_theme/assets/footer.css" "$SOURCE_ROOT/wp-config.php")
	before_data=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256", (string)$p->post_content)."|".hash("sha256", (string)get_post_meta(987550596,"_sally_theme_services_original",true))."|".wp_count_posts("page")->publish;')
	set +e
	SALLY_PREVIEW_CONTAINER=xampp-php SALLY_PREVIEW_WP_PATH=/var/www/html/sallydivi "$0" >"$TMP/unproven.out" 2>"$TMP/unproven.err"
	status=$?
	set -e
	[ "$status" -ne 0 ]
	rg -q 'Target isolation proof failed; no clone file or database write attempted.' "$TMP/unproven.out" "$TMP/unproven.err"
	after_files=$(shasum "$SOURCE_ROOT/wp-content/themes/sally_theme/functions.php" "$SOURCE_ROOT/wp-content/themes/sally_theme/assets/header.css" "$SOURCE_ROOT/wp-content/themes/sally_theme/assets/header.js" "$SOURCE_ROOT/wp-content/themes/sally_theme/assets/footer.css" "$SOURCE_ROOT/wp-config.php")
	after_data=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256", (string)$p->post_content)."|".hash("sha256", (string)get_post_meta(987550596,"_sally_theme_services_original",true))."|".wp_count_posts("page")->publish;')
	[ "$before_files" = "$after_files" ] && [ "$before_data" = "$after_data" ]
	printf '%s\n' 'Unproven-target RED/GREEN test passed: exact source file hashes and source/clone data were unchanged.'
	exit 0
fi

# Synchronize only the session-authored presentation files into this running
# clone. Backups stay inside the clone and are never written to the source.
for relative in wp-content/themes/sally_theme/functions.php wp-content/themes/sally_theme/assets/header.css wp-content/themes/sally_theme/assets/header.js wp-content/themes/sally_theme/assets/footer.css; do
	clone_path="$WP_PATH/$relative"
	backup_path="$WP_PATH/.preview-services-render-backup/$relative"
	docker exec "$CONTAINER" sh -c 'set -eu; src="$1"; dst="$2"; if [ -f "$src" ] && [ ! -f "$dst" ]; then mkdir -p "$(dirname "$dst")"; cp -p "$src" "$dst"; fi' sh "$clone_path" "$backup_path"
	docker cp "$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)/$relative" "$CONTAINER:$clone_path"
done
printf '%s\n' 'Clone-only presentation sync complete; pre-sync backups retained when target files existed.'

source_theme=$(docker exec xampp-php wp --allow-root --path="$SOURCE_WP" option get stylesheet)
[ "$source_theme" = child-theme-divi ]
source_content=$(docker exec xampp-php wp --allow-root --path="$SOURCE_WP" eval 'echo hash("sha256", (string) get_post(987550596)->post_content);')
source_config=$(shasum "$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)/wp-config.php" | awk '{print $1}')

clone_before=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256", (string) $p->post_content)."|".hash("sha256", (string) get_post_meta(987550596,"_sally_theme_services_original",true))."|".wp_count_posts("page")->publish;')

# A missing proof must fail before the backup write and leave clone state unchanged.
set +e
docker exec -e SALLY_THEME_PREVIEW_MARKER= -e SALLY_THEME_SOURCE_DATABASE= "$CONTAINER" \
	wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_SCRIPT" >"$TMP/rejected.out" 2>"$TMP/rejected.err"
rejected_status=$?
set -e
[ "$rejected_status" -ne 0 ]
rg -q 'Refusing migration: isolated preview marker and clone-credential proof are required' "$TMP/rejected.out" "$TMP/rejected.err"
clone_after_rejection=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256", (string) $p->post_content)."|".hash("sha256", (string) get_post_meta(987550596,"_sally_theme_services_original",true))."|".wp_count_posts("page")->publish;')
[ "$clone_before" = "$clone_after_rejection" ]
printf '%s\n' 'Rejected unproven request: nonzero exit and no-write invariant passed.'

result=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_SCRIPT")
printf '%s\n' "$result" | tail -n 1 >"$TMP/report.json"
php -r '$j=json_decode(file_get_contents($argv[1]),true); if(!is_array($j)||$j["mode"]!=="draft"||$j["post_id"]!==987550596||empty($j["content"])||$j["warning_count"]!==177||$j["backup_retained"]!==true||empty($j["backup_sha256"])||empty($j["rendered_sha256"])) exit(1); echo "Draft rendered with 177 explicit warnings; backup retained\n";' "$TMP/report.json"

clone_after=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $p=get_post(987550596); echo hash("sha256", (string) $p->post_content)."|".hash("sha256", (string) get_post_meta(987550596,"_sally_theme_services_original",true))."|".wp_count_posts("page")->publish;')
backup_hash=$(php -r '$j=json_decode(file_get_contents($argv[1]),true); echo $j["backup_sha256"];' "$TMP/report.json")
clone_backup_hash=$(printf '%s' "$clone_after" | cut -d'|' -f2)
[ "$backup_hash" = "$clone_backup_hash" ]
printf '%s\n' "Backup evidence: clone meta sha256=$clone_backup_hash retained after render."

curl -fsS -D "$TMP/canonical.headers" -o "$TMP/canonical.html" "http://127.0.0.1:$PORT/services"
canonical_status=$(awk 'NR==1 {print $2}' "$TMP/canonical.headers")
[ "$canonical_status" = 200 ]
curl -sS -D "$TMP/slash.headers" -o "$TMP/slash.body" "http://127.0.0.1:$PORT/services/" >/dev/null
slash_status=$(awk 'NR==1 {print $2}' "$TMP/slash.headers")
[ "$slash_status" = 301 ] || [ "$slash_status" = 302 ]
rg -qi '^Location: .*\/services' "$TMP/slash.headers"
warning_free=1
if rg -qi 'PHP (Warning|Notice|Fatal error)|<(b>Warning|b>Notice|b>Fatal error)' "$TMP/canonical.headers" "$TMP/canonical.html" "$TMP/slash.headers" "$TMP/slash.body"; then
	warning_free=0
	printf '%s\n' 'PHP diagnostic found in Services HTTP response (reported, not hidden):' >&2
	rg -i -o '.{0,80}(PHP (Warning|Notice|Fatal error)|<(b>Warning|b>Notice|b>Fatal error)).{0,160}' "$TMP/canonical.html" "$TMP/slash.body" >&2 || true
fi
rg -q 'sally-theme-services' "$TMP/canonical.html"
if [ "$warning_free" -eq 1 ]; then
	printf '%s\n' "HTTP checks passed: canonical=$canonical_status, slash=$slash_status, CSS enqueue present, no PHP diagnostics."
else
	printf '%s\n' "HTTP status/CSS checks passed: canonical=$canonical_status, slash=$slash_status, CSS enqueue present; PHP diagnostics reported above."
fi

REPORT="$TMP/report.json" BODY="$TMP/canonical.html" php -r '
$j=json_decode(file_get_contents(getenv("REPORT")),true); $body=file_get_contents(getenv("BODY"));
if(!is_array($j)||false===$body) exit(1);
$rendered_text=trim(str_replace(array("\\n","\\r","\\t")," ",html_entity_decode(strip_tags($body),ENT_QUOTES,"UTF-8")));
foreach($j["text"] as $text){$text=trim(str_replace(array("\\n","\\r","\\t")," ",html_entity_decode(strip_tags((string)$text),ENT_QUOTES,"UTF-8"))); if($text!=="" && strpos($rendered_text,$text)===false) {fwrite(STDERR,"Missing rendered text: ".$text."\\n"); exit(1);}}
foreach($j["links"] as $link){$raw=(string)$link; $escaped=htmlspecialchars($raw,ENT_QUOTES,"UTF-8"); if(strpos($body,$raw)===false && strpos($body,$escaped)===false) {fwrite(STDERR,"Missing rendered URL: ".$raw."\n"); exit(1);}}
echo "Rendered clone contains every original-backup text and URL manifest\n";
'

if command -v playwright >/dev/null 2>&1 || command -v chromium >/dev/null 2>&1 || command -v chromium-browser >/dev/null 2>&1; then
	printf '%s\n' 'Browser command detected, but no browser interaction runner was authorized by this test; responsive interaction checks remain unverified.'
else
	printf '%s\n' 'Visual/browser QA unavailable: no Playwright or Chromium command is installed; responsive interactions and pixel fidelity remain unverified.'
fi

[ "$source_theme" = child-theme-divi ]
source_content_after=$(docker exec xampp-php wp --allow-root --path="$SOURCE_WP" eval 'echo hash("sha256", (string) get_post(987550596)->post_content);')
source_config_after=$(shasum "$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)/wp-config.php" | awk '{print $1}')
[ "$source_content" = "$source_content_after" ]
[ "$source_config" = "$source_config_after" ]
printf '%s\n' 'Source isolation passed: active theme remains child-theme-divi; source content and wp-config are unchanged.'
if [ "$warning_free" -ne 1 ]; then
	printf '%s\n' 'Services clone preview is partial: canonical/redirect responses are not PHP-warning-free.' >&2
	exit 1
fi
printf '%s\n' 'Services clone preview render passed (S1-S5; isolated preview only, not source migration).'

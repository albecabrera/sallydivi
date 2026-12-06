#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
REQ=/var/www/html/preview/wp-content/themes/sally_theme/tests/preview-bootstrap.php
TEST=/var/www/html/preview/wp-content/themes/sally_theme/tests/contact-page-draft.php
SCRIPT=/var/www/html/preview/wp-content/themes/sally_theme/tools/contact-page-draft.php
run() { docker exec "$CONTAINER" wp --allow-root --user=1 --path="$WP_PATH" --require="$REQ" "$@"; }
TMP=$(mktemp -d /tmp/sally-contact-draft.XXXXXX)
trap 'rm -rf "$TMP"' EXIT INT TERM
fail_target_proof() {
	printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2
	exit 1
}

# Public RED/GREEN test: deliberately aim at the source target. The child run
# must reject before either docker cp and source files/data must remain exact.
if [ "${1:-}" = unproven-target-test ]; then
	SOURCE_ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
	before_files=$(shasum "$SOURCE_ROOT/wp-content/themes/sally_theme/tools/contact-page-draft.php" "$SOURCE_ROOT/wp-content/themes/sally_theme/tests/contact-page-draft.php" "$SOURCE_ROOT/wp-content/themes/sally_theme/tests/contact-page-draft-smoke.sh")
	before_data=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'echo hash("sha256",(string)get_post(987550609)->post_content)."|".count(get_posts(array("post_type"=>"wpforms","post_status"=>"any","fields"=>"ids","numberposts"=>-1)));')
	set +e
	SALLY_PREVIEW_CONTAINER=xampp-php SALLY_PREVIEW_WP_PATH=/var/www/html/sallydivi "$0" >"$TMP/unproven.out" 2>"$TMP/unproven.err"
	status=$?
	set -e
	[ "$status" -ne 0 ]
	rg -q 'Target isolation proof failed; no clone file or database write attempted.' "$TMP/unproven.out" "$TMP/unproven.err"
	after_files=$(shasum "$SOURCE_ROOT/wp-content/themes/sally_theme/tools/contact-page-draft.php" "$SOURCE_ROOT/wp-content/themes/sally_theme/tests/contact-page-draft.php" "$SOURCE_ROOT/wp-content/themes/sally_theme/tests/contact-page-draft-smoke.sh")
	after_data=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'echo hash("sha256",(string)get_post(987550609)->post_content)."|".count(get_posts(array("post_type"=>"wpforms","post_status"=>"any","fields"=>"ids","numberposts"=>-1)));')
	[ "$before_files" = "$after_files" ] && [ "$before_data" = "$after_data" ]
	printf '%s\n' 'Unproven-target RED/GREEN test passed: exact source file hashes and source form/page data were unchanged.'
	exit 0
fi

# This proof is deliberately before every docker cp. It verifies the expected
# preview mount, local sally_theme site, clone marker/credentials, and source
# DB authorization denial before synchronizing session-owned files.
[ "$WP_PATH" = '/var/www/html/preview' ] || fail_target_proof
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail_target_proof
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail_target_proof
if ! docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval '
$host=wp_parse_url(home_url(),PHP_URL_HOST); $marker=getenv("SALLY_THEME_PREVIEW_MARKER"); $source=getenv("SALLY_THEME_SOURCE_DATABASE");
if("local" !== (defined("WP_ENVIRONMENT_TYPE") ? WP_ENVIRONMENT_TYPE : "") || !in_array($host,array("127.0.0.1","localhost"),true) || "sally_theme" !== get_stylesheet() || !is_string($marker) || !preg_match("/^[a-f0-9]{64}$/",$marker) || !is_string($source) || "" === $source || !defined("DB_USER") || "root" === DB_USER || !defined("DB_NAME") || DB_NAME === $source || !class_exists("mysqli")){exit(1);}
$expected=hash_hmac("sha256",DB_NAME."|".DB_USER."|".home_url(),DB_PASSWORD); if(!hash_equals($expected,$marker)){exit(1);}
$c=mysqli_init(); mysqli_options($c,MYSQLI_OPT_CONNECT_TIMEOUT,2); if(!@mysqli_real_connect($c,DB_HOST,DB_USER,DB_PASSWORD,DB_NAME,3306)){exit(1);} mysqli_close($c);
$s=mysqli_init(); mysqli_options($s,MYSQLI_OPT_CONNECT_TIMEOUT,2); $ok=@mysqli_real_connect($s,DB_HOST,DB_USER,DB_PASSWORD,$source,3306); $error=mysqli_connect_errno(); if($ok || !in_array($error,array(1044,1045),true)){exit(1);} mysqli_close($s);
' >/dev/null 2>&1; then
	fail_target_proof
fi
printf '%s\n' 'Target isolation proof passed before clone synchronization.'

docker cp "$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)/tools/contact-page-draft.php" "$CONTAINER:$WP_PATH/wp-content/themes/sally_theme/tools/contact-page-draft.php"
docker cp "$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)/contact-page-draft.php" "$CONTAINER:$WP_PATH/wp-content/themes/sally_theme/tests/contact-page-draft.php"
before=$(run eval 'echo hash("sha256",get_post(987550609)->post_content)."|".count(get_posts(array("post_type"=>"wpforms","post_status"=>"any","fields"=>"ids","numberposts"=>-1)));')
run eval-file "$TEST"
set +e
run eval-file "$SCRIPT" 987550609 >"$TMP/cli.out" 2>"$TMP/cli.err"
status=$?
set -e
if [ "$status" -eq 0 ]; then
	[ ! -s "$TMP/cli.err" ]
	php -r '$j=json_decode(trim(file_get_contents($argv[1])),true); if(!is_array($j)||$j["mode"]!=="partial"||$j["page"]["id"]!==987550609||$j["form"]["field_count"]!==4||strpos($j["content"],"wpforms id")===false||empty($j["warnings"])) exit(1); if(strpos(json_encode($j),"private@example.test")!==false) exit(1); echo "contact-draft-json-ok\n";' "$TMP/cli.out"
else
	[ "$status" -eq 1 ] && [ ! -s "$TMP/cli.out" ]
	php -r '$raw=trim(file_get_contents($argv[1])); if($raw!=="{\"error\":\"sally_contact_draft_form_invalid\",\"message\":\"Contact Us does not contain a Divi contact form.\",\"data\":null}") exit(1); echo "contact-draft-cli-safe-refusal-ok\n";' "$TMP/cli.err"
fi
after=$(run eval 'echo hash("sha256",get_post(987550609)->post_content)."|".count(get_posts(array("post_type"=>"wpforms","post_status"=>"any","fields"=>"ids","numberposts"=>-1)));')
[ "$before" = "$after" ]
printf '%s\n' 'Contact page draft smoke passed: synthetic partial draft, unsupported-code rejection, state-aware CLI response and no-write invariants.'

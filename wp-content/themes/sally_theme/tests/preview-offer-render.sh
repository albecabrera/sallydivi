#!/bin/sh
set -eu

CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
PORT=${SALLY_PREVIEW_PORT:-8787}
SOURCE_WP=${SALLY_SOURCE_WP_PATH:-/var/www/html/sallydivi}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
LOCAL_SCRIPT="$ROOT/wp-content/themes/sally_theme/tests/preview-offer-render.php"
REMOTE_SCRIPT="$WP_PATH/wp-content/themes/sally_theme/tests/preview-offer-render.php"
REMOTE_MIGRATION="$WP_PATH/wp-content/themes/sally_theme/tools/preview-offer-migration.php"
TMP=$(mktemp -d /tmp/sally-offer-render.XXXXXX)
trap 'rm -rf "$TMP"' EXIT INT TERM

[ -f "$LOCAL_SCRIPT" ]
fail_target_proof() {
	printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2
	exit 1
}
verify_hash_pair() {
	source_hash=$(shasum -a 256 "$1" | awk '{print $1}')
	target_hash=$(shasum -a 256 "$2" | awk '{print $1}')
	[ "$source_hash" = "$target_hash" ] || { printf '%s\n' 'Synchronized file hash mismatch detected.' >&2; return 1; }
}

# Proof is intentionally before every docker cp, clone backup, migration, or other write.
if [ "${1:-}" != unproven-target-test ]; then
	[ "$WP_PATH" = /var/www/html/preview ] || fail_target_proof
	[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail_target_proof
	docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail_target_proof
	if ! docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval '
$host = wp_parse_url(home_url(), PHP_URL_HOST);
$marker = getenv("SALLY_THEME_PREVIEW_MARKER"); $source = getenv("SALLY_THEME_SOURCE_DATABASE");
if ("local" !== (defined("WP_ENVIRONMENT_TYPE") ? WP_ENVIRONMENT_TYPE : "") || !in_array($host, array("127.0.0.1", "localhost"), true) || "sally_theme" !== get_stylesheet() || !is_string($marker) || !preg_match("/^[a-f0-9]{64}$/", $marker) || !is_string($source) || "" === $source || !defined("DB_USER") || "root" === DB_USER || !defined("DB_NAME") || DB_NAME === $source || !class_exists("mysqli")) { exit(1); }
$expected = hash_hmac("sha256", DB_NAME . "|" . DB_USER . "|" . home_url(), DB_PASSWORD); if (!hash_equals($expected, $marker)) { exit(1); }
$c = mysqli_init(); mysqli_options($c, MYSQLI_OPT_CONNECT_TIMEOUT, 2); if (!@mysqli_real_connect($c, DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, 3306)) { exit(1); } mysqli_close($c);
$s = mysqli_init(); mysqli_options($s, MYSQLI_OPT_CONNECT_TIMEOUT, 2); $ok = @mysqli_real_connect($s, DB_HOST, DB_USER, DB_PASSWORD, $source, 3306); $error = mysqli_connect_errno(); if ($ok || !in_array($error, array(1044, 1045), true)) { exit(1); } mysqli_close($s);
' >/dev/null 2>&1; then
		fail_target_proof
	fi
	printf '%s\n' 'Target isolation proof passed before clone synchronization.'
fi

# RED/GREEN no-write rejection: an explicitly unproven source target must fail first.
if [ "${1:-}" = unproven-target-test ]; then
	before_files=$(shasum "$ROOT/wp-content/themes/sally_theme/functions.php" "$ROOT/wp-content/themes/sally_theme/footer.php" "$ROOT/wp-content/themes/sally_theme/inc/customizer.php" "$ROOT/wp-content/themes/sally_theme/assets/header.css" "$ROOT/wp-content/themes/sally_theme/assets/header.js" "$ROOT/wp-content/themes/sally_theme/assets/footer.css" "$ROOT/wp-content/themes/sally_theme/assets/home.css" "$ROOT/wp-content/themes/sally_theme/assets/offer-pages.css" "$ROOT/wp-content/themes/sally_theme/home.php" "$ROOT/wp-content/themes/sally_theme/assets/blog.css" "$ROOT/wp-content/themes/sally_theme/page-contact-us.php" "$ROOT/wp-content/themes/sally_theme/assets/contact.css" "$ROOT/wp-content/themes/sally_theme/assets/contact.js" "$ROOT/wp-content/themes/sally_theme/tests/footer-smoke.php" "$ROOT/wp-content/themes/sally_theme/tests/footer-reference-visual.js" "$ROOT/wp-config.php")
	before_data=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'global $wpdb; $a=array(); foreach(array(987550703,987550700) as $id){$p=get_post($id);$a[]=$id."|".hash("sha256",(string)$p->post_content)."|".hash("sha256",(string)get_post_meta($id,"_sally_theme_offer_original",true));} echo implode(";",$a)."|".wp_count_posts("page")->publish;')
	set +e
	SALLY_PREVIEW_CONTAINER=xampp-php SALLY_PREVIEW_WP_PATH=/var/www/html/sallydivi "$0" >"$TMP/unproven.out" 2>"$TMP/unproven.err"
	status=$?
	set -e
	[ "$status" -ne 0 ]
	rg -q 'Target isolation proof failed; no clone file or database write attempted.' "$TMP/unproven.out" "$TMP/unproven.err"
	after_files=$(shasum "$ROOT/wp-content/themes/sally_theme/functions.php" "$ROOT/wp-content/themes/sally_theme/footer.php" "$ROOT/wp-content/themes/sally_theme/inc/customizer.php" "$ROOT/wp-content/themes/sally_theme/assets/header.css" "$ROOT/wp-content/themes/sally_theme/assets/header.js" "$ROOT/wp-content/themes/sally_theme/assets/footer.css" "$ROOT/wp-content/themes/sally_theme/assets/home.css" "$ROOT/wp-content/themes/sally_theme/assets/offer-pages.css" "$ROOT/wp-content/themes/sally_theme/home.php" "$ROOT/wp-content/themes/sally_theme/assets/blog.css" "$ROOT/wp-content/themes/sally_theme/page-contact-us.php" "$ROOT/wp-content/themes/sally_theme/assets/contact.css" "$ROOT/wp-content/themes/sally_theme/assets/contact.js" "$ROOT/wp-content/themes/sally_theme/tests/footer-smoke.php" "$ROOT/wp-content/themes/sally_theme/tests/footer-reference-visual.js" "$ROOT/wp-config.php")
	after_data=$(docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi eval 'global $wpdb; $a=array(); foreach(array(987550703,987550700) as $id){$p=get_post($id);$a[]=$id."|".hash("sha256",(string)$p->post_content)."|".hash("sha256",(string)get_post_meta($id,"_sally_theme_offer_original",true));} echo implode(";",$a)."|".wp_count_posts("page")->publish;')
	[ "$before_files" = "$after_files" ] && [ "$before_data" = "$after_data" ]
	printf '%s\n' 'Unproven-target RED/GREEN test passed: exact source file hashes and clone data were unchanged.'
	exit 0
fi

printf '%s\n' 'hash-fixture-content' >"$TMP/hash-source"
printf '%s\n' 'hash-fixture-mismatch' >"$TMP/hash-target"
set +e
verify_hash_pair "$TMP/hash-source" "$TMP/hash-target" >"$TMP/hash-red.out" 2>"$TMP/hash-red.err"
hash_red_status=$?
set -e
[ "$hash_red_status" -ne 0 ]
rg -q 'Synchronized file hash mismatch detected.' "$TMP/hash-red.err"
printf '%s\n' 'hash-fixture-content' >"$TMP/hash-target"
verify_hash_pair "$TMP/hash-source" "$TMP/hash-target"
printf '%s\n' 'File hash fixture RED passed: mismatch detected; GREEN passed: corrected file accepted.'

source_theme=$(docker exec xampp-php wp --allow-root --path="$SOURCE_WP" option get stylesheet)
source_pages=$(docker exec xampp-php wp --allow-root --path="$SOURCE_WP" eval 'foreach(array(987550703,987550700) as $id){$p=get_post($id);echo $id."|".hash("sha256",(string)$p->post_content)."\n";}')
source_config=$(shasum "$ROOT/wp-config.php" | awk '{print $1}')
clone_unrelated_before=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $rows=$wpdb->get_results("SELECT ID,post_content,post_status,post_name,post_modified FROM {$wpdb->posts} WHERE post_type=\"page\" AND ID NOT IN (987550703,987550700) ORDER BY ID"); echo hash("sha256",serialize($rows))."|".wp_count_posts("page")->publish;')

# Only session-authored presentation assets are synchronized, with clone backups retained.
for relative in wp-content/themes/sally_theme/functions.php wp-content/themes/sally_theme/footer.php wp-content/themes/sally_theme/inc/customizer.php wp-content/themes/sally_theme/assets/header.css wp-content/themes/sally_theme/assets/header.js wp-content/themes/sally_theme/assets/footer.css wp-content/themes/sally_theme/assets/home.css wp-content/themes/sally_theme/assets/offer-pages.css wp-content/themes/sally_theme/home.php wp-content/themes/sally_theme/assets/blog.css wp-content/themes/sally_theme/page-contact-us.php wp-content/themes/sally_theme/assets/contact.css wp-content/themes/sally_theme/assets/contact.js wp-content/themes/sally_theme/tests/preview-offer-render.php; do
	clone_path="$WP_PATH/$relative"
	backup_path="$WP_PATH/.preview-offer-render-backup/$relative"
	docker exec "$CONTAINER" sh -c 'set -eu; src="$1"; dst="$2"; if [ -f "$src" ] && [ ! -f "$dst" ]; then mkdir -p "$(dirname "$dst")"; cp -p "$src" "$dst"; fi' sh "$clone_path" "$backup_path"
	docker cp "$ROOT/$relative" "$CONTAINER:$clone_path"
	source_hash=$(shasum -a 256 "$ROOT/$relative" | awk '{print $1}')
	clone_hash=$(docker exec "$CONTAINER" sha256sum "$clone_path" | awk '{print $1}')
	[ "$source_hash" = "$clone_hash" ] || { printf '%s\n' 'Synchronized file hash mismatch detected.' >&2; exit 1; }
done
printf '%s\n' 'Clone-only offer presentation sync complete; pre-sync backups retained when target files existed; SHA-256 copies verified.'

migration=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_MIGRATION")
printf '%s\n' "$migration" | tail -n 1 >"$TMP/migration.json"
php -r '$j=json_decode(file_get_contents($argv[1]),true); if(!is_array($j)||!in_array($j["status"],array("migrated","already_migrated"),true)||($j["status"]==="migrated"&&count($j["pages"])!==2))exit(1); echo "Offer clone migration status: ".$j["status"]."\n";' "$TMP/migration.json"

clone_unrelated_after=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $rows=$wpdb->get_results("SELECT ID,post_content,post_status,post_name,post_modified FROM {$wpdb->posts} WHERE post_type=\"page\" AND ID NOT IN (987550703,987550700) ORDER BY ID"); echo hash("sha256",serialize($rows))."|".wp_count_posts("page")->publish;')
[ "$clone_unrelated_before" = "$clone_unrelated_after" ]

report=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_SCRIPT")
printf '%s\n' "$report" | tail -n 1 >"$TMP/report.json"
php -r '$j=json_decode(file_get_contents($argv[1]),true); if(!is_array($j)||$j["status"]!=="render-ready"||count($j["pages"])!==2)exit(1); foreach($j["pages"] as $p){$e=("onlinekurs"===$p["slug"]?258:154);if($p["warning_count"]!==$e||$p["backup_retained"]!==true||$p["parity"]!=="unverified"||!is_array($p["media"])||!is_array($p["media_unsupported"]))exit(1);} echo "Offer report passed: 258/154 omitted attributes reported; backups retained; interaction parity unverified\n";' "$TMP/report.json"

fixture=$(docker exec -e SALLY_PREVIEW_OFFER_MEDIA_FIXTURE=1 "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_SCRIPT")
printf '%s\n' "$fixture"

secret_fixture=$(docker exec -e SALLY_PREVIEW_OFFER_SECRET_FIXTURE=1 "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_SCRIPT")
printf '%s\n' "$secret_fixture"

for slug in onlinekurs wechseljahrecoaching; do
	curl -fsS -D "$TMP/$slug.headers" -o "$TMP/$slug.html" "http://127.0.0.1:$PORT/$slug"
	status=$(awk 'NR==1 {print $2}' "$TMP/$slug.headers")
	[ "$status" = 200 ]
	curl -sS -D "$TMP/$slug-slash.headers" -o "$TMP/$slug-slash.body" "http://127.0.0.1:$PORT/$slug/" >/dev/null
	slash_status=$(awk 'NR==1 {print $2}' "$TMP/$slug-slash.headers")
	[ "$slash_status" = 301 ] || [ "$slash_status" = 302 ]
	rg -qi "^Location: .*\/$slug" "$TMP/$slug-slash.headers"
	rg -qi 'offer-pages\.css' "$TMP/$slug.html"
	rg -qi "<body[^>]*page-$slug" "$TMP/$slug.html"
	if rg -qi 'PHP (Warning|Notice|Fatal error)|<(b>Warning|b>Notice|b>Fatal error)' "$TMP/$slug.headers" "$TMP/$slug.html" "$TMP/$slug-slash.headers" "$TMP/$slug-slash.body"; then
		printf '%s\n' "PHP diagnostic found in $slug HTTP response." >&2
		exit 1
	fi
done
printf '%s\n' 'HTTP checks passed: both canonical pages return 200, slash URLs redirect, scoped CSS is enqueued, body classes match, and responses are warning-free.'

for slug in onlinekurs wechseljahrecoaching; do
	if ! curl -fsS -D - "http://127.0.0.1:$PORT/$slug" | docker exec -i -e SALLY_PREVIEW_OFFER_SECRET_SCAN=1 "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$REMOTE_SCRIPT"; then
		printf '%s\n' 'Public response secret scan failed; response rejected generically.' >&2
		exit 1
	fi
done
printf '%s\n' 'Public response secret scan passed for both offer pages without exposing secret values.'

REPORT="$TMP/report.json" BODY1="$TMP/onlinekurs.html" BODY2="$TMP/wechseljahrecoaching.html" PREVIEW_BASE="http://127.0.0.1:$PORT" php -r '
$j=json_decode(file_get_contents(getenv("REPORT")),true); $unsupported=0; $localize=static function($url){$u=parse_url($url);$path=$u["path"]??"";if("localhost"===($u["host"]??"")&&preg_match("~^/sallydivi(?:/|$)~",$path)){$path=substr($path,strlen("/sallydivi"));if(""===$path){$path="/";}return rtrim(getenv("PREVIEW_BASE"),"/").$path.(isset($u["query"])?"?".$u["query"]:"").(isset($u["fragment"])?"#".$u["fragment"]:"");}return $url;}; foreach($j["pages"] as $p){$body=file_get_contents("onlinekurs"===$p["slug"]?getenv("BODY1"):getenv("BODY2"));$plain=trim(preg_replace("/\\s+/u"," ",html_entity_decode(strip_tags($body),ENT_QUOTES,"UTF-8")));foreach($p["text"] as $t){$t=trim(preg_replace("/\\s+/u"," ",html_entity_decode(strip_tags((string)$t),ENT_QUOTES,"UTF-8")));if($t!==""&&strpos($plain,$t)===false){fwrite(STDERR,"Missing rendered text: $t\n");exit(1);}}foreach($p["links"] as $link){$raw=$localize((string)$link);$escaped=htmlspecialchars($raw,ENT_QUOTES,"UTF-8");if(strpos($body,$raw)===false&&strpos($body,$escaped)===false){fwrite(STDERR,"Missing rendered URL: $raw\n");exit(1);}}preg_match_all("/<img\\b[^>]*>/i",$body,$tags);$images=array();foreach($tags[0] as $tag){if(preg_match("/\\bsrc\\s*=\\s*[\\\"]([^\\\"]+)[\\\"]/i",$tag,$src)&&preg_match("/\\balt\\s*=\\s*[\\\"]([^\\\"]*)[\\\"]/i",$tag,$alt)){$images[]=array("src"=>html_entity_decode($src[1],ENT_QUOTES,"UTF-8"),"alt"=>html_entity_decode($alt[1],ENT_QUOTES,"UTF-8"));}}foreach($p["media"] as $expected){$found=false;foreach($images as $image){if($image["src"]===$localize((string)$expected["url"])){ if($image["alt"]!==$expected["alt"]){fwrite(STDERR,"Missing rendered image alt at {$expected["path"]}\n");exit(1);}$found=true;break;}}if(!$found){fwrite(STDERR,"Missing rendered image URL at {$expected["path"]}: {$expected["url"]}\n");exit(1);}}$unsupported+=count($p["media_unsupported"]);} echo "Rendered clone contains every original-backup text, media URL/alt semantic, and URL manifest; intentional unsupported media reported: $unsupported\n";
'

source_pages_after=$(docker exec xampp-php wp --allow-root --path="$SOURCE_WP" eval 'foreach(array(987550703,987550700) as $id){$p=get_post($id);echo $id."|".hash("sha256",(string)$p->post_content)."\n";}')
source_config_after=$(shasum "$ROOT/wp-config.php" | awk '{print $1}')
[ "$source_theme" = child-theme-divi ] && [ "$source_pages" = "$source_pages_after" ] && [ "$source_config" = "$source_config_after" ]
printf '%s\n' 'Source isolation passed: active theme, source offer-page hashes and wp-config are unchanged.'
printf '%s\n' 'Offer clone preview render passed (S1-S5; isolated preview only, not source migration).'

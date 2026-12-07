#!/bin/sh
set -eu
CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-migration-02}
WP_PATH=${SALLY_PREVIEW_WP_PATH:-/var/www/html/preview}
PORT=${SALLY_PREVIEW_PORT:-8787}
SOURCE_CONTAINER=${SALLY_SOURCE_CONTAINER:-xampp-php}
SOURCE_WP=${SALLY_SOURCE_WP_PATH:-/var/www/html/sallydivi}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)
LOCAL_PHP="$ROOT/wp-content/themes/sally_theme/tests/preview-about-render.php"
TMP=$(mktemp -d /tmp/sally-about-render.XXXXXX)
trap 'rm -rf "$TMP"' EXIT INT TERM
[ -f "$LOCAL_PHP" ]
fail_target_proof() { printf '%s\n' 'Target isolation proof failed; no clone file or database write attempted.' >&2; exit 1; }
verify_hash_pair() { a=$(shasum -a 256 "$1" | awk '{print $1}'); b=$(shasum -a 256 "$2" | awk '{print $1}'); [ "$a" = "$b" ] || { printf '%s\n' 'Synchronized file hash mismatch detected.' >&2; return 1; }; }

# RED/GREEN: an unproven target is rejected before docker cp, clone backup, or migration.
if [ "${1:-}" = unproven-target-test ]; then
	before_files=$(for f in functions.php assets/header.css assets/header.js assets/footer.css assets/about.css; do shasum -a 256 "$ROOT/wp-content/themes/sally_theme/$f"; done; shasum -a 256 "$ROOT/wp-config.php")
	before_data=$(docker exec "$SOURCE_CONTAINER" wp --allow-root --path="$SOURCE_WP" eval 'global $wpdb; $p=get_post(987550606); echo hash("sha256",(string)$p->post_content)."|".hash("sha256",(string)get_post_meta(987550606,"_sally_theme_about_original",true))."|".wp_count_posts("page")->publish;')
	set +e
	SALLY_PREVIEW_CONTAINER="$SOURCE_CONTAINER" SALLY_PREVIEW_WP_PATH="$SOURCE_WP" "$0" >"$TMP/unproven.out" 2>"$TMP/unproven.err"
	status=$?
	set -e
	[ "$status" -ne 0 ]
	rg -q 'Target isolation proof failed; no clone file or database write attempted.' "$TMP/unproven.out" "$TMP/unproven.err"
	after_files=$(for f in functions.php assets/header.css assets/header.js assets/footer.css assets/about.css; do shasum -a 256 "$ROOT/wp-content/themes/sally_theme/$f"; done; shasum -a 256 "$ROOT/wp-config.php")
	after_data=$(docker exec "$SOURCE_CONTAINER" wp --allow-root --path="$SOURCE_WP" eval 'global $wpdb; $p=get_post(987550606); echo hash("sha256",(string)$p->post_content)."|".hash("sha256",(string)get_post_meta(987550606,"_sally_theme_about_original",true))."|".wp_count_posts("page")->publish;')
	[ "$before_files" = "$after_files" ] && [ "$before_data" = "$after_data" ]
	printf '%s\n' 'Unproven-target RED/GREEN passed: exact source file/content/counter invariants unchanged.'
	exit 0
fi

# Proof is deliberately before every clone file copy/write; it also proves source-DB denial.
[ "$WP_PATH" = /var/www/html/preview ] || fail_target_proof
[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" = true ] || fail_target_proof
docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$CONTAINER" 2>/dev/null | rg -F -x "$WP_PATH" >/dev/null || fail_target_proof
if ! docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval '
$host=wp_parse_url(home_url(),PHP_URL_HOST); $marker=getenv("SALLY_THEME_PREVIEW_MARKER"); $source=getenv("SALLY_THEME_SOURCE_DATABASE");
if ("local" !== (defined("WP_ENVIRONMENT_TYPE")?WP_ENVIRONMENT_TYPE:"") || !in_array($host,array("127.0.0.1","localhost"),true) || "sally_theme" !== get_stylesheet() || !is_string($marker) || !preg_match("/^[a-f0-9]{64}$/",$marker) || !is_string($source) || ""===$source || !defined("DB_USER") || "root"===DB_USER || !defined("DB_NAME") || DB_NAME===$source || !class_exists("mysqli")) exit(1);
$expected=hash_hmac("sha256",DB_NAME."|".DB_USER."|".home_url(),DB_PASSWORD); if(!hash_equals($expected,$marker)) exit(1);
$c=mysqli_init(); mysqli_options($c,MYSQLI_OPT_CONNECT_TIMEOUT,2); if(!@mysqli_real_connect($c,DB_HOST,DB_USER,DB_PASSWORD,DB_NAME,3306)) exit(1); mysqli_close($c);
$s=mysqli_init(); mysqli_options($s,MYSQLI_OPT_CONNECT_TIMEOUT,2); $ok=@mysqli_real_connect($s,DB_HOST,DB_USER,DB_PASSWORD,$source,3306); $error=mysqli_connect_errno(); if($ok || !in_array($error,array(1044,1045),true)) exit(1); mysqli_close($s);
' >/dev/null 2>&1; then fail_target_proof; fi
printf '%s\n' 'Target isolation proof passed before synchronization; source database access was denied.'

printf '%s\n' 'about-fixture-content' >"$TMP/hash-source"; printf '%s\n' 'about-fixture-mismatch' >"$TMP/hash-target"
set +e; verify_hash_pair "$TMP/hash-source" "$TMP/hash-target" >"$TMP/hash-red.out" 2>"$TMP/hash-red.err"; red=$?; set -e
[ "$red" -ne 0 ]; rg -q 'Synchronized file hash mismatch detected.' "$TMP/hash-red.err"; printf '%s\n' 'about-fixture-content' >"$TMP/hash-target"; verify_hash_pair "$TMP/hash-source" "$TMP/hash-target"; printf '%s\n' 'File hash RED passed; GREEN passed.'

eval 'source_page=$(docker exec "$SOURCE_CONTAINER" wp --allow-root --path="$SOURCE_WP" eval '\''$p=get_post(987550606); echo hash("sha256",(string)$p->post_content);'\'')'
source_config=$(shasum -a 256 "$ROOT/wp-config.php" | awk '{print $1}')
source_state=$(docker exec "$SOURCE_CONTAINER" wp --allow-root --path="$SOURCE_WP" eval 'global $wpdb; $p=get_post(987550606); echo hash("sha256",(string)$p->post_content)."|".hash("sha256",(string)get_post_meta(987550606,"_sally_theme_about_original",true))."|".wp_count_posts("page")->publish;')
clone_unrelated=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $r=$wpdb->get_results("SELECT ID,post_content,post_status,post_name,post_modified FROM {$wpdb->posts} WHERE post_type=\"page\" AND ID<>987550606 ORDER BY ID"); echo hash("sha256",serialize($r))."|".wp_count_posts("page")->publish;')

for relative in wp-content/themes/sally_theme/functions.php wp-content/themes/sally_theme/assets/header.css wp-content/themes/sally_theme/assets/header.js wp-content/themes/sally_theme/assets/footer.css wp-content/themes/sally_theme/assets/about.css wp-content/themes/sally_theme/tests/preview-about-render.php; do
	clone_path="$WP_PATH/$relative"; backup_path="$WP_PATH/.preview-about-render-backup/$relative"
	docker exec "$CONTAINER" sh -c 'set -eu; src="$1"; dst="$2"; if [ -f "$src" ] && [ ! -f "$dst" ]; then mkdir -p "$(dirname "$dst")"; cp -p "$src" "$dst"; fi' sh "$clone_path" "$backup_path"
	docker cp "$ROOT/$relative" "$CONTAINER:$clone_path"
	source_hash=$(shasum -a 256 "$ROOT/$relative" | awk '{print $1}'); clone_hash=$(docker exec "$CONTAINER" sha256sum "$clone_path" | awk '{print $1}'); [ "$source_hash" = "$clone_hash" ] || { printf '%s\n' 'Synchronized file hash mismatch detected.' >&2; exit 1; }
done
printf '%s\n' 'Session-authored header/footer/About assets and test synchronized; SHA-256 copies verified; backups retained.'

migration=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$WP_PATH/wp-content/themes/sally_theme/tools/preview-about-migration.php")
printf '%s\n' "$migration" | tail -n 1 >"$TMP/migration.json"
php -r '$j=json_decode(file_get_contents($argv[1]),true); if(!is_array($j)||!in_array($j["status"],array("migrated","already_migrated"),true)||($j["status"]==="migrated"&&($j["warning_count"]!==981||$j["visual_interaction_parity"]!=="unverified")))exit(1); echo "About migration status: ".$j["status"]."; 981 warnings; parity unverified\n";' "$TMP/migration.json"
second=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$WP_PATH/wp-content/themes/sally_theme/tools/preview-about-migration.php"); printf '%s\n' "$second" | tail -n 1 | rg -q '"status":"already_migrated"'; printf '%s\n' 'About migration idempotency passed.'

clone_unrelated_after=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval 'global $wpdb; $r=$wpdb->get_results("SELECT ID,post_content,post_status,post_name,post_modified FROM {$wpdb->posts} WHERE post_type=\"page\" AND ID<>987550606 ORDER BY ID"); echo hash("sha256",serialize($r))."|".wp_count_posts("page")->publish;'); [ "$clone_unrelated" = "$clone_unrelated_after" ]
report=$(docker exec "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$WP_PATH/wp-content/themes/sally_theme/tests/preview-about-render.php"); printf '%s\n' "$report" | tail -n 1 >"$TMP/report.json"
php -r '$j=json_decode(file_get_contents($argv[1]),true); if(!is_array($j)||$j["status"]!=="render-ready"||$j["warning_count"]!==981||$j["backup_retained"]!==true||$j["parity"]!=="unverified"||empty($j["unsupported"]["non_link_button"])||empty($j["unsupported"]["empty_code"])||!empty($j["omitted_text"]))exit(1); echo "About report passed: exact backup, 981 warnings, no omitted visible text, and parity disclaimer verified\n";' "$TMP/report.json"
fixture=$(docker exec -e SALLY_PREVIEW_ABOUT_MEDIA_FIXTURE=1 "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$WP_PATH/wp-content/themes/sally_theme/tests/preview-about-render.php"); printf '%s\n' "$fixture"
secret_fixture=$(docker exec -e SALLY_PREVIEW_ABOUT_SECRET_FIXTURE=1 "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$WP_PATH/wp-content/themes/sally_theme/tests/preview-about-render.php"); printf '%s\n' "$secret_fixture"

curl -fsS -D "$TMP/about.headers" -o "$TMP/about.html" "http://127.0.0.1:$PORT/ueber-uns"; status=$(awk 'NR==1 {print $2}' "$TMP/about.headers"); [ "$status" = 200 ]
curl -sS -D "$TMP/about-slash.headers" -o "$TMP/about-slash.body" "http://127.0.0.1:$PORT/ueber-uns/" >/dev/null; slash_status=$(awk 'NR==1 {print $2}' "$TMP/about-slash.headers"); [ "$slash_status" = 301 ] || [ "$slash_status" = 302 ]; rg -qi '^Location: .*\/ueber-uns' "$TMP/about-slash.headers"
rg -qi 'about\.css' "$TMP/about.html"; rg -qi '<body[^>]*page-ueber-uns' "$TMP/about.html"
if rg -qi 'PHP (Warning|Notice|Fatal error)|<(b>Warning|b>Notice|b>Fatal error)' "$TMP/about.headers" "$TMP/about.html" "$TMP/about-slash.headers" "$TMP/about-slash.body"; then printf '%s\n' 'PHP diagnostic found in About HTTP response.' >&2; exit 1; fi
printf '%s\n' 'HTTP About smoke passed: canonical 200, slash redirect, body class, About CSS, and warning-free HTML.'

if ! curl -fsS -D - "http://127.0.0.1:$PORT/ueber-uns" | docker exec -i -e SALLY_PREVIEW_ABOUT_SECRET_SCAN=1 "$CONTAINER" wp --allow-root --path="$WP_PATH" eval-file "$WP_PATH/wp-content/themes/sally_theme/tests/preview-about-render.php"; then printf '%s\n' 'Public response secret scan failed; response rejected generically.' >&2; exit 1; fi
printf '%s\n' 'Public response secret scan passed without exposing recipients or submissions.'
REPORT="$TMP/report.json" BODY="$TMP/about.html" PREVIEW_BASE="http://127.0.0.1:$PORT" php -r '$j=json_decode(file_get_contents(getenv("REPORT")),true);$b=file_get_contents(getenv("BODY"));$plain=trim(preg_replace("/\\s+/u"," ",html_entity_decode(strip_tags($b),ENT_QUOTES,"UTF-8")));if(!empty($j["omitted_text"])){fwrite(STDERR,"Original About text was omitted\n");exit(1);}foreach($j["text"] as $t){$t=trim(preg_replace("/\\s+/u"," ",html_entity_decode(strip_tags((string)$t),ENT_QUOTES,"UTF-8")));if($t!==""&&strpos($plain,$t)===false){fwrite(STDERR,"Missing rendered supported About text\n");exit(1);}}$localize=static function($u){$p=parse_url($u);$path=$p["path"]??"";if(($p["host"]??"")==="localhost"&&preg_match("~^/sallydivi(?:/|$)~",$path)){$path=substr($path,strlen("/sallydivi"))?:"/";return rtrim(getenv("PREVIEW_BASE"),"/").$path.(isset($p["query"])?"?".$p["query"]:"").(isset($p["fragment"])?"#".$p["fragment"]:"");}return $u;};foreach($j["links"] as $u){$u=$localize((string)$u);if(strpos($b,$u)===false&&strpos($b,htmlspecialchars($u,ENT_QUOTES,"UTF-8"))===false){fwrite(STDERR,"Missing rendered About URL\n");exit(1);}}$e=[];preg_match_all("/<img\\b[^>]*>/i",$b,$tags);foreach($tags[0] as $tag){if(preg_match("/\\bsrc\\s*=\\s*[\"\"]([^\"\"]+)[\"\"]/i",$tag,$s)&&preg_match("/\\balt\\s*=\\s*[\"\"]([^\"\"]*)[\"\"]/i",$tag,$a))$e[html_entity_decode($s[1],ENT_QUOTES,"UTF-8")]=html_entity_decode($a[1],ENT_QUOTES,"UTF-8");}foreach($j["media"] as $m){$media_url=$localize((string)$m["url"]);if(!isset($e[$media_url])||$e[$media_url]!==$m["alt"]){fwrite(STDERR,"Missing rendered About media URL/alt\n");exit(1);}}echo "Original-backup supported text/link/media URL+alt manifests rendered; explicitly omitted text: ".count($j["omitted_text"]??array())."; unsupported media: ".count($j["media_unsupported"])."\n";'
source_state_after=$(docker exec "$SOURCE_CONTAINER" wp --allow-root --path="$SOURCE_WP" eval 'global $wpdb; $p=get_post(987550606); echo hash("sha256",(string)$p->post_content)."|".hash("sha256",(string)get_post_meta(987550606,"_sally_theme_about_original",true))."|".wp_count_posts("page")->publish;'); source_config_after=$(shasum -a 256 "$ROOT/wp-config.php" | awk '{print $1}'); [ "$source_state" = "$source_state_after" ] && [ "$source_config" = "$source_config_after" ]
printf '%s\n' 'Source isolation passed: About page/content/meta/counter, active source state and wp-config unchanged.'
printf '%s\n' 'About clone public smoke passed (S1-S5; visual/editor parity unverified).'

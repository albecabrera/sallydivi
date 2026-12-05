#!/bin/sh
# Build and serve an isolated copy of the site without touching the source site.
set -eu
umask 077

SOURCE_ROOT=${SALLY_SOURCE_ROOT:-$(CDPATH= cd -- "$(dirname -- "$0")/../../../../" && pwd)}
PHP_CONTAINER=${SALLY_PHP_CONTAINER:-xampp-php}
DB_CONTAINER=${SALLY_DB_CONTAINER:-xampp-mariadb}
PORT=${SALLY_PREVIEW_PORT:-8787}
PREVIEW_CONTAINER=${SALLY_PREVIEW_CONTAINER:-sally-theme-preview-$$}

log_dir=''
preview_root=''
database=''
database_user=''
database_password=''
preview_marker=''
database_owned=0
database_user_owned=0
server_owned=0

cleanup() {
	set +e
	if [ "$server_owned" -eq 1 ]; then
		docker rm -f "$PREVIEW_CONTAINER" >/dev/null 2>&1
	fi
	if [ "$database_user_owned" -eq 1 ]; then
		printf "DROP USER IF EXISTS '%s'@'%%';\n" "$database_user" | docker exec -i "$DB_CONTAINER" mariadb -uroot >/dev/null 2>&1
	fi
	if [ "$database_owned" -eq 1 ]; then
		printf 'DROP DATABASE IF EXISTS `%s`;\n' "$database" | docker exec -i "$DB_CONTAINER" mariadb -uroot >/dev/null 2>&1
	fi
	if [ -n "$preview_root" ] && [ -d "$preview_root" ]; then
		rm -rf "$preview_root"
	fi
	if [ -n "$log_dir" ] && [ -d "$log_dir" ]; then
		rm -rf "$log_dir"
	fi
}
trap cleanup EXIT INT TERM

fail() {
	printf '%s\n' 'Preview setup failed; private diagnostics were discarded on exit.' >&2
	exit 1
}

valid_identifier() {
	case "$1" in
		''|*[!a-zA-Z0-9_]*) return 1 ;;
		*) return 0 ;;
	esac
}

valid_container_name() {
	case "$1" in
		''|*[!a-zA-Z0-9_.-]*) return 1 ;;
		*) return 0 ;;
	esac
}

assert_no_symlinks() {
	php -r '$root=$argv[1]; $flags=FilesystemIterator::SKIP_DOTS; $it=new RecursiveDirectoryIterator($root, $flags); $filter=new RecursiveCallbackFilterIterator($it, function ($file) { return !in_array($file->getFilename(), array(".codegraph", ".git"), true); }); $walk=new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::SELF_FIRST); foreach ($walk as $file) { if ($file->isLink()) { exit(1); } }' "$1" >/dev/null 2>&1
}

prepare() {
	log_dir=$(mktemp -d /tmp/sally-theme-preview.XXXXXX)
	preview_root="$log_dir/site"
	nonce=$(od -An -N8 -tx1 /dev/urandom | tr -d '[:space:]')
	database="${SALLY_PREVIEW_DATABASE:-sally_preview_${nonce}_$$}"
	database_user="${SALLY_PREVIEW_DATABASE_USER:-sally_p_${nonce}_$$}"
	database_password=$(od -An -N24 -tx1 /dev/urandom | tr -d '[:space:]')
	mkdir -p "$preview_root"

	[ -d "$SOURCE_ROOT/wp-content/themes/sally_theme" ] || fail
	[ "$PORT" -ge 1024 ] 2>/dev/null || fail
	valid_identifier "$database" || fail
	valid_identifier "$database_user" || fail
	valid_container_name "$PREVIEW_CONTAINER" || fail
	assert_no_symlinks "$SOURCE_ROOT" || fail

	# The source is copied; every WordPress write is confined to this private tree.
	rsync -a --exclude='.codegraph/***' --exclude='.git/***' "$SOURCE_ROOT/" "$preview_root/" >"$log_dir/copy.log" 2>&1 || fail
	[ -d "$preview_root/wp-content/uploads" ] || fail

	# CREATE is attempted before ownership is recorded. A collision is therefore never dropped.
	if ! printf 'CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n' "$database" |
		docker exec -i "$DB_CONTAINER" mariadb -uroot >"$log_dir/command.log" 2>&1; then
		fail
	fi
	database_owned=1
	if ! printf "CREATE USER '%s'@'%%' IDENTIFIED BY '%s';\n" "$database_user" "$database_password" |
		docker exec -i "$DB_CONTAINER" mariadb -uroot >"$log_dir/command.log" 2>&1; then
		fail
	fi
	database_user_owned=1
	if ! printf "GRANT ALL PRIVILEGES ON %s.* TO '%s'@'%%';\n" "$database" "$database_user" |
		docker exec -i "$DB_CONTAINER" mariadb -uroot >"$log_dir/command.log" 2>&1; then
		fail
	fi

	source_database=$(docker exec "$PHP_CONTAINER" wp --allow-root --path=/var/www/html/sallydivi config get DB_NAME --type=constant 2>"$log_dir/command.log") || fail
	valid_identifier "$source_database" || fail
	docker exec "$DB_CONTAINER" mariadb-dump -uroot "$source_database" >"$log_dir/site.sql" 2>"$log_dir/command.log" || fail
	# The migration guard binds this proof to the fresh clone credentials and local URL.
	preview_marker=$(php -r '[$database, $user, $url, $password] = array_slice($argv, 1); echo hash_hmac("sha256", $database . "|" . $user . "|" . $url, $password);' -- "$database" "$database_user" "http://127.0.0.1:$PORT" "$database_password") || fail
	[ "${#preview_marker}" -eq 64 ] || fail
	docker exec -i "$DB_CONTAINER" mariadb -uroot "$database" <"$log_dir/site.sql" >"$log_dir/import.log" 2>&1 || fail

	# Rewrite only the copied configuration; the source wp-config.php is never written.
	php /dev/stdin "$preview_root/wp-config.php" "$database" "$database_user" "$database_password" "$PORT" <<'PHP' >"$log_dir/config.log" 2>&1 || fail
<?php
$config_path = $argv[1];
$database = $argv[2];
$database_user = $argv[3];
$database_password = $argv[4];
$port = $argv[5];
$config = file_get_contents($config_path);
if (false === $config) {
    exit(1);
}

function replace_define($config, $name, $value) {
    $pattern = '/define\s*\(\s*[\'\"]' . preg_quote($name, '/') . '[\'\"]\s*,.*?\);/s';
    $replacement = 'define( ' . var_export($name, true) . ', ' . var_export($value, true) . ' );';
    $result = preg_replace($pattern, $replacement, $config, -1, $count);
    if (1 !== $count || null === $result) {
        exit(1);
    }
    return $result;
}

$config = replace_define($config, 'DB_NAME', $database);
$config = replace_define($config, 'DB_USER', $database_user);
$config = replace_define($config, 'DB_PASSWORD', $database_password);
$config = replace_define($config, 'DB_HOST', 'mariadb');
$config = replace_define($config, 'WP_CACHE', false);
$config = replace_define($config, 'WPCACHEHOME', '/var/www/html/preview/wp-content/plugins/wp-super-cache/');
$config = replace_define($config, 'DISABLE_WP_CRON', true);
foreach (array('WP_HOME', 'WP_SITEURL') as $name) {
    $config = preg_replace('/define\s*\(\s*[\'\"]' . preg_quote($name, '/') . '[\'\"]\s*,.*?\);/s', '', $config, -1, $count);
    if (null === $config || $count > 1) {
        exit(1);
    }
}
$marker = 'require_once ABSPATH';
$position = strpos($config, $marker);
if (false === $position) {
    exit(1);
}
$settings = "define( 'WP_HOME', 'http://127.0.0.1:" . (int) $port . "' );\ndefine( 'WP_SITEURL', 'http://127.0.0.1:" . (int) $port . "' );\ndefine( 'WP_ENVIRONMENT_TYPE', 'local' );\ndefine( 'WP_HTTP_BLOCK_EXTERNAL', true );\n";
$config = substr($config, 0, $position) . $settings . substr($config, $position);
if (false === file_put_contents($config_path, $config)) {
    exit(1);
}
PHP
	php -l "$preview_root/wp-config.php" >"$log_dir/config-lint.log" 2>&1 || fail

	mkdir -p "$preview_root/wp-content/mu-plugins"
	printf '%s\n' '<?php' \
		'add_filter( "pre_option_template", function () { return "sally_theme"; } );' \
		'add_filter( "pre_option_stylesheet", function () { return "sally_theme"; } );' \
		'add_filter( "pre_wp_mail", function () { return new WP_Error( "preview_mail_blocked", "Mail is disabled in local preview." ); } );' \
		'add_filter( "pre_http_request", function ( $preempt, $args, $url ) {' \
		'    $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );' \
		'    if ( "localhost" !== $host && "127.0.0.1" !== $host ) {' \
		'        return new WP_Error( "preview_http_blocked", "External HTTP is disabled in local preview." );' \
		'    }' \
		'    return $preempt;' \
		'}, 10, 3 );' \
		>"$preview_root/wp-content/mu-plugins/sally-theme-preview.php"
}

verify() {
	before=$(docker exec "$PHP_CONTAINER" wp --allow-root --path=/var/www/html/sallydivi option get stylesheet 2>/dev/null)
	prefix=$(docker exec "$PHP_CONTAINER" wp --allow-root --path=/var/www/html/sallydivi db prefix 2>/dev/null)
	before_posts=$(docker exec "$PHP_CONTAINER" wp --allow-root --path=/var/www/html/sallydivi eval "global \$wpdb; echo (int) \$wpdb->get_var('SELECT COUNT(*) FROM ${prefix}posts');" 2>/dev/null)
	before_config=$(shasum "$SOURCE_ROOT/wp-config.php" | awk '{print $1}')
	prepare
	rg -F -q "define( 'DB_NAME', '$database' );" "$preview_root/wp-config.php"
	rg -F -q "define( 'WP_HOME', 'http://127.0.0.1:$PORT' );" "$preview_root/wp-config.php"
	rg -q 'sally_theme' "$preview_root/wp-content/mu-plugins/sally-theme-preview.php"
	isolated_tables=$(docker exec "$DB_CONTAINER" mariadb -uroot "$database" -Nse "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$database';")
	[ "$isolated_tables" -gt 0 ]
	if docker exec -e MYSQL_PWD="$database_password" "$DB_CONTAINER" mariadb -u"$database_user" "$source_database" -e 'SELECT 1' >/dev/null 2>&1; then
		fail
	fi
	[ -d "$preview_root/wp-content/uploads" ]
	after=$(docker exec "$PHP_CONTAINER" wp --allow-root --path=/var/www/html/sallydivi option get stylesheet 2>/dev/null)
	after_posts=$(docker exec "$PHP_CONTAINER" wp --allow-root --path=/var/www/html/sallydivi eval "global \$wpdb; echo (int) \$wpdb->get_var('SELECT COUNT(*) FROM ${prefix}posts');" 2>/dev/null)
	after_config=$(shasum "$SOURCE_ROOT/wp-config.php" | awk '{print $1}')
	[ "$before" = "$after" ] && [ "$before_posts" = "$after_posts" ] && [ "$before_config" = "$after_config" ]
	printf '%s\n' 'Preview isolation check passed'
}

serve() {
	prepare
	network=$(docker inspect -f '{{range $name, $_ := .NetworkSettings.Networks}}{{ $name }}{{end}}' "$PHP_CONTAINER")
	image=$(docker inspect -f '{{.Config.Image}}' "$PHP_CONTAINER")
	docker run --rm -d --name "$PREVIEW_CONTAINER" --network "$network" \
		-e "SALLY_THEME_SOURCE_DATABASE=$source_database" \
		-e "SALLY_THEME_PREVIEW_MARKER=$preview_marker" \
		-p "127.0.0.1:$PORT:8080" -v "$preview_root:/var/www/html/preview:rw" \
		-w /var/www/html/preview "$image" php \
			-d allow_url_fopen=0 \
			-d disable_functions=exec,system,shell_exec,passthru,proc_open,popen,mail,fsockopen,pfsockopen,stream_socket_client,stream_socket_server,socket_create,socket_connect,curl_init,curl_exec,curl_multi_init,curl_multi_exec,ftp_connect,ftp_ssl_connect \
			-S 0.0.0.0:8080 -t /var/www/html/preview \
		>"$log_dir/server-id" 2>"$log_dir/server.log" || fail
	server_owned=1
	printf '%s\n' "Preview available at http://127.0.0.1:$PORT (SIGTERM/Ctrl-C to stop)"
	while docker inspect "$PREVIEW_CONTAINER" >/dev/null 2>&1; do sleep 1; done
}

check_source() {
	assert_no_symlinks "$SOURCE_ROOT"
	printf '%s\n' 'Source tree contains no symlinks'
}

case "${1:-}" in
	check-source) check_source ;;
	verify) verify ;;
	serve) serve ;;
	*) printf '%s\n' "Usage: $0 check-source|verify|serve" >&2; exit 2 ;;
esac

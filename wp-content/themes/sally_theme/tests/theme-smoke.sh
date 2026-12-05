#!/bin/sh
set -eu
WP="/var/www/html/sallydivi"
docker exec xampp-php wp --allow-root --path="$WP" theme get sally_theme --field=name | rg -x "sally_theme"
docker exec xampp-php wp --allow-root --path="$WP" --skip-themes --skip-plugins eval 'require WP_CONTENT_DIR . "/themes/sally_theme/functions.php"; do_action("after_setup_theme"); if (! current_theme_supports("post-thumbnails") || ! isset(get_registered_nav_menus()["primary"])) { WP_CLI::error("Theme setup is incomplete"); } WP_CLI::success("Theme setup registered");'

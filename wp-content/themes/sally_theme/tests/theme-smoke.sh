#!/bin/sh
set -eu
WP="/var/www/html/sallydivi"
node -e 'const t=require("./wp-content/themes/sally_theme/theme.json"); if (!t.settings.color.palette.some(c => c.slug === "accent")) process.exit(1); console.log("Editor color palette registered")'
docker exec xampp-php wp --allow-root --path="$WP" theme get sally_theme --field=name | rg -x "sally_theme"
docker exec xampp-php wp --allow-root --path="$WP" --skip-plugins --skip-themes eval-file "$WP/wp-content/themes/sally_theme/tests/migration-smoke.php"
docker exec xampp-php wp --allow-root --path="$WP" --skip-plugins --require="$WP/wp-content/themes/sally_theme/tests/preview-bootstrap.php" eval 'if (get_stylesheet() !== "sally_theme" || ! current_theme_supports("title-tag") || ! current_theme_supports("post-thumbnails") || ! current_theme_supports("custom-background") || ! isset(get_registered_nav_menus()["primary"])) { WP_CLI::error("Theme setup is incomplete"); } WP_CLI::success("Theme setup registered at WordPress startup");'

docker exec xampp-php wp --allow-root --path="$WP" --skip-plugins --require="$WP/wp-content/themes/sally_theme/tests/preview-bootstrap.php" eval-file "$WP/wp-content/themes/sally_theme/tests/customizer-smoke.php"

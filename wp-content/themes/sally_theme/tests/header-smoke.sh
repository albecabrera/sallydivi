#!/bin/sh
set -eu
WP="/var/www/html/sallydivi"
TEST="$WP/wp-content/themes/sally_theme/tests/header-smoke.php"
BOOTSTRAP="$WP/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
docker exec -e SERVER_NAME=localhost xampp-php wp --allow-root --path="$WP" --skip-plugins --require="$BOOTSTRAP" eval-file "$TEST"

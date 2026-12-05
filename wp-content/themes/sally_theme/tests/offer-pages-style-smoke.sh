#!/bin/sh
set -eu
WP="/var/www/html/sallydivi"
TEST="$WP/wp-content/themes/sally_theme/tests/offer-pages-style-smoke.php"
BOOTSTRAP="$WP/wp-content/themes/sally_theme/tests/preview-bootstrap.php"
docker exec xampp-php wp --allow-root --path="$WP" --skip-plugins --require="$BOOTSTRAP" eval-file "$TEST"

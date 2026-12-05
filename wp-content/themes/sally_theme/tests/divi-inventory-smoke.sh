#!/bin/sh
set -eu

WP="/var/www/html/sallydivi"
SCRIPT="$WP/wp-content/themes/sally_theme/tools/divi-inventory.php"
FIXTURE="$WP/wp-content/themes/sally_theme/tests/divi-inventory-fixture.php"

run_cli() {
	docker exec xampp-php wp --allow-root --path="$WP" --skip-plugins --skip-themes --require="$FIXTURE" eval-file "$SCRIPT" "$@"
}

output="$(run_cli)"
php -r '
$data = json_decode($argv[1], true);
if (!is_array($data) || !isset($data["pages"]) || count($data["pages"]) !== 2) { fwrite(STDERR, "Expected two inventory pages.\n"); exit(1); }
$first = $data["pages"][0];
if ($first["post_id"] !== 101 || $first["slug"] !== "public-home" || $first["divi_blocks"] !== ["divi/text" => 1] || $first["conversion"]["accepted"] !== true) { fwrite(STDERR, "Successful page inventory mismatch.\n"); exit(1); }
$second = $data["pages"][1];
if ($second["post_id"] !== 202 || $second["slug"] !== "contact" || $second["divi_blocks"] !== ["divi/contact-form" => 1] || $second["conversion"]["accepted"] !== false || $second["conversion"]["error_code"] !== "unsupported_divi_block" || strpos($second["conversion"]["error"], "divi/contact-form") === false) { fwrite(STDERR, "Unsupported page inventory mismatch.\n"); exit(1); }
if (strpos($argv[1], "Editable private fixture text") !== false) { fwrite(STDERR, "Private text leaked into inventory.\n"); exit(1); }
echo "Successful inventory report verified\n";
' "$output"

specific="$(run_cli 202)"
php -r '$data = json_decode($argv[1], true); if (!is_array($data) || count($data["pages"] ?? array()) !== 1 || ($data["pages"][0]["post_id"] ?? 0) !== 202) { fwrite(STDERR, "Specific page inventory mismatch.\n"); exit(1); } echo "Specific page report verified\n";' "$specific"

if run_cli 999 >"$TMPDIR/divi-inventory-missing.out" 2>"$TMPDIR/divi-inventory-missing.err"; then
	echo "Missing page ID unexpectedly succeeded" >&2
	exit 1
fi
[ ! -s "$TMPDIR/divi-inventory-missing.out" ] || { echo "Missing page error wrote to stdout" >&2; exit 1; }
php -r '$data = json_decode(stream_get_contents(STDIN), true); if (($data["error"] ?? "") !== "page_not_found" || strpos($data["message"] ?? "", "999") === false) { fwrite(STDERR, "Missing page error mismatch.\n"); exit(1); }' <"$TMPDIR/divi-inventory-missing.err"

if run_cli nope >"$TMPDIR/divi-inventory-invalid.out" 2>"$TMPDIR/divi-inventory-invalid.err"; then
	echo "Invalid page ID unexpectedly succeeded" >&2
	exit 1
fi
[ ! -s "$TMPDIR/divi-inventory-invalid.out" ] || { echo "Invalid page error wrote to stdout" >&2; exit 1; }
php -r '$data = json_decode(stream_get_contents(STDIN), true); if (($data["error"] ?? "") !== "invalid_page_id") { fwrite(STDERR, "Invalid page error mismatch.\n"); exit(1); }' <"$TMPDIR/divi-inventory-invalid.err"

echo "Divi inventory smoke test passed"

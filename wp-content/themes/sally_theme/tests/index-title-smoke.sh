#!/bin/sh
set -eu
ROOT=${SALLY_PREVIEW_URL:-http://127.0.0.1:8787}
for pair in 'services|Meine Angebote' 'ueber-uns|Klarheit in den Wechseljahren' '|Klarheit statt Chaos in den Wechseljahren' 'contact-us|Contact Us' 'datenschutz|Datenschutz' 'blog|Blog'; do
	route=${pair%%|*}; expected=${pair#*|}
	body=$(mktemp /tmp/sally-title-smoke.XXXXXX)
	trap 'rm -f "$body"' EXIT INT TERM
	status=$(curl -sS -o "$body" -w '%{http_code}' "$ROOT/$route")
	[ "$status" = 200 ] || exit 1
	php -r '$body=file_get_contents($argv[1]);preg_match_all("/<h1(?:\\s[^>]*)?>(.*?)<\\/h1>/si",$body,$m);if(count($m[1])!==1||strpos(html_entity_decode(strip_tags($m[1][0]),ENT_QUOTES,"UTF-8"),$argv[2])===false)exit(1);' "$body" "$expected" || { printf 'H1 mismatch on %s\n' "$route" >&2; exit 1; }
	rm -f "$body"; trap - EXIT INT TERM
done
printf '%s\n' 'Scoped page titles and native H1s verified on five preview routes.'

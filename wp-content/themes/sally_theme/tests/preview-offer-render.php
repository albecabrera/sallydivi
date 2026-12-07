<?php
/** Read-only report for the two migrated offer pages in the isolated preview. */
if ( ! defined( 'SALLY_PREVIEW_OFFER_MIGRATION_TEST' ) ) { define( 'SALLY_PREVIEW_OFFER_MIGRATION_TEST', true ); }
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/preview-offer-migration.php';

function sally_preview_offer_render_fail( $message ) {
	fwrite( STDERR, $message . PHP_EOL );
	WP_CLI::error( $message );
	exit( 1 );
}

function sally_preview_offer_secret_values() {
	$names = array( 'DB_PASSWORD', 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
	$values = array();
	foreach ( $names as $name ) {
		if ( defined( $name ) && is_string( constant( $name ) ) && '' !== constant( $name ) ) { $values[] = constant( $name ); }
	}
	return array_values( array_unique( $values ) );
}

function sally_preview_offer_secret_leak( $body, $secrets ) {
	foreach ( $secrets as $secret ) {
		if ( '' !== $secret && false !== strpos( $body, $secret ) ) { return true; }
	}
	return false;
}

if ( getenv( 'SALLY_PREVIEW_OFFER_SECRET_FIXTURE' ) ) {
	$canary = 'sally-secret-canary-8d3f0e2b';
	if ( ! sally_preview_offer_secret_leak( 'prefix-' . $canary . '-suffix', array( $canary ) ) ) { sally_preview_offer_render_fail( 'Secret RED fixture did not detect a canary.' ); }
	WP_CLI::line( 'Secret fixture RED passed: deterministic canary leakage was rejected.' );
	if ( sally_preview_offer_secret_leak( 'prefix-safe-response-suffix', array( $canary ) ) ) { sally_preview_offer_render_fail( 'Secret GREEN fixture rejected a response without the canary.' ); }
	WP_CLI::line( 'Secret fixture GREEN passed: response without the canary was accepted.' );
	exit( 0 );
}

if ( getenv( 'SALLY_PREVIEW_OFFER_SECRET_SCAN' ) ) {
	$body = stream_get_contents( STDIN );
	if ( false === $body || sally_preview_offer_secret_leak( $body, sally_preview_offer_secret_values() ) ) { sally_preview_offer_render_fail( 'Sensitive credential or token leakage detected in the public response.' ); }
	WP_CLI::line( 'Public response secret scan passed without exposing secret values.' );
	exit( 0 );
}

function sally_preview_offer_media_manifest( $blocks, &$media, &$unsupported, $path = 'content' ) {
	foreach ( $blocks as $index => $block ) {
		$block_path = $path . '.blocks.' . $index;
		if ( ! is_array( $block ) ) { continue; }
		if ( 'divi/image' === ( $block['blockName'] ?? '' ) ) {
			$value = $block['attrs']['image']['innerContent']['desktop']['value'] ?? null;
			$url = is_array( $value ) ? ( $value['src'] ?? $value['url'] ?? '' ) : '';
			$alt = is_array( $value ) && isset( $value['alt'] ) && is_string( $value['alt'] ) ? $value['alt'] : '';
			if ( ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url ) {
				$unsupported[] = array( 'path' => $block_path, 'reason' => 'image URL is missing or unsafe' );
			} else {
				if ( '' === $alt ) {
					$parts = wp_parse_url( $url );
					$lookup_url = $url;
					if ( is_array( $parts ) && 'localhost' === ( $parts['host'] ?? '' ) && 0 === strpos( $parts['path'] ?? '', '/sallydivi/wp-content/uploads/' ) ) {
						$relative = substr( $parts['path'], strlen( '/sallydivi/wp-content/uploads/' ) );
						$lookup_url = content_url( 'uploads/' . $relative );
					}
					$attachment_id = attachment_url_to_postid( $lookup_url );
					if ( ! $attachment_id ) {
						$full_size_url = preg_replace( '/-\d+x\d+(?=\.[^\/?#]+(?:[?#]|$))/', '', $lookup_url );
						if ( $full_size_url !== $lookup_url ) { $attachment_id = attachment_url_to_postid( $full_size_url ); }
					}
					if ( $attachment_id ) {
						$attachment_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
						if ( is_string( $attachment_alt ) ) { $alt = $attachment_alt; }
					}
				}
				$media[] = array( 'path' => $block_path, 'url' => $url, 'alt' => $alt );
			}
		}
		if ( ! empty( $block['innerBlocks'] ) ) { sally_preview_offer_media_manifest( $block['innerBlocks'], $media, $unsupported, $block_path ); }
	}
}

function sally_preview_offer_check_media( $html, $media ) {
	$tags = array();
	preg_match_all( '/<img\\b[^>]*>/i', $html, $matches );
	foreach ( $matches[0] as $tag ) {
		if ( ! preg_match( "/\\bsrc\\s*=\\s*[\"']([^\"']+)[\"']/i", $tag, $src_match ) || ! preg_match( "/\\balt\\s*=\\s*[\"']([^\"']*)[\"']/i", $tag, $alt_match ) ) { continue; }
		$tags[] = array( 'src' => html_entity_decode( $src_match[1], ENT_QUOTES, 'UTF-8' ), 'alt' => html_entity_decode( $alt_match[1], ENT_QUOTES, 'UTF-8' ) );
	}
	foreach ( $media as $expected ) {
		$found = false;
		foreach ( $tags as $tag ) {
			if ( $tag['src'] === $expected['url'] ) {
				if ( $tag['alt'] !== $expected['alt'] ) { return new WP_Error( 'sally_offer_media_alt_missing', 'Rendered image alt mismatch at ' . $expected['path'] . '.' ); }
				$found = true;
				break;
			}
		}
		if ( ! $found ) { return new WP_Error( 'sally_offer_media_missing', 'Rendered image URL missing at ' . $expected['path'] . ': ' . $expected['url'] ); }
	}
	return true;
}

if ( getenv( 'SALLY_PREVIEW_OFFER_MEDIA_FIXTURE' ) ) {
	$fixture = array( array( 'path' => 'fixture.blocks.0', 'url' => 'https://example.test/image.jpg', 'alt' => 'Course cover' ) );
	$red = sally_preview_offer_check_media( '<img src="https://example.test/image.jpg" alt="Wrong alt">', $fixture );
	if ( ! is_wp_error( $red ) ) { sally_preview_offer_render_fail( 'Media RED fixture did not reject an incorrect alt.' ); }
	WP_CLI::line( 'Media fixture RED passed: missing/incorrect image alt was rejected.' );
	$green = sally_preview_offer_check_media( '<img src="https://example.test/image.jpg" alt="Course cover">', $fixture );
	if ( is_wp_error( $green ) ) { sally_preview_offer_render_fail( 'Media GREEN fixture rejected the corrected image alt.' ); }
	WP_CLI::line( 'Media fixture GREEN passed: corrected image URL and alt were accepted.' );
	exit( 0 );
}

$guard = sally_services_assert_preview();
if ( is_wp_error( $guard ) ) { sally_preview_offer_render_fail( $guard->get_error_message() ); }

$pages = array();
foreach ( SALLY_PREVIEW_OFFER_PAGES as $slug => $post_id ) {
	$post = get_post( $post_id );
	$backup = get_post_meta( $post_id, SALLY_PREVIEW_OFFER_BACKUP_META, true );
	$record = json_decode( (string) get_post_meta( $post_id, SALLY_PREVIEW_OFFER_HASH_META, true ), true );
	if ( ! $post || 'publish' !== $post->post_status || $post->post_name !== $slug || ! is_string( $backup ) || '' === $backup || ! is_array( $record ) ) { sally_preview_offer_render_fail( 'Published offer target or original backup is invalid.' ); }
	if ( ! hash_equals( (string) ( $record['original_hash'] ?? '' ), hash( 'sha256', $backup ) ) || ! hash_equals( (string) ( $record['migrated_hash'] ?? '' ), hash( 'sha256', $post->post_content ) ) ) { sally_preview_offer_render_fail( 'Offer backup or migrated-content hash does not match.' ); }
	$report = sally_preview_offer_report( $post_id, $slug, $backup );
	if ( is_wp_error( $report ) ) { sally_preview_offer_render_fail( $report->get_error_message() ); }
	$expected = 'onlinekurs' === $slug ? 258 : 154;
	if ( count( $report['warnings'] ) !== $expected || 'unverified' !== $report['parity'] ) { sally_preview_offer_render_fail( 'Offer warning count or parity status changed unexpectedly.' ); }
	$media = array(); $unsupported_media = array();
	sally_preview_offer_media_manifest( parse_blocks( $backup ), $media, $unsupported_media );
	$pages[] = array(
		'id'             => (int) $post_id,
		'slug'           => $slug,
		'warning_count'  => count( $report['warnings'] ),
		'warnings'       => $report['warnings'],
		'parity'         => $report['parity'],
		'backup_sha256'  => hash( 'sha256', $backup ),
		'original_hash'  => $record['original_hash'],
		'migrated_hash'  => $record['migrated_hash'],
		'text'           => $report['manifest']['text'],
		'links'          => $report['manifest']['links'],
		'media'          => $media,
		'media_unsupported' => $unsupported_media,
		'backup_retained'=> true,
	);
}

WP_CLI::line( wp_json_encode( array( 'status' => 'render-ready', 'pages' => $pages, 'visual_interaction_parity' => 'unverified' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

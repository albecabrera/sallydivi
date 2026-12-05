<?php
/**
 * Read-only native block drafts for the two simpler published Divi pages.
 *
 * Run: wp --path=/var/www/html/preview eval-file .../divi-page-draft.php 987550703
 * This file intentionally reuses the Services draft converter and manifest only.
 * It never updates posts, metadata, counters, files, or source content.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'SALLY_SERVICES_TEST' ) ) { define( 'SALLY_SERVICES_TEST', true ); }
require_once __DIR__ . '/migrate-services.php';
require_once __DIR__ . '/about-components.php';
require_once __DIR__ . '/home-components.php';

const SALLY_DIVI_PAGE_DRAFT_PAGES = array(
	'onlinekurs'            => 987550703,
	'wechseljahrecoaching' => 987550700,
	'ueber-uns'            => SALLY_ABOUT_PAGE_ID,
	'home'                 => SALLY_HOME_PAGE_ID,
);

function sally_divi_page_draft_fail( $message, $code ) {
	return new WP_Error( $code, $message );
}

function sally_divi_page_draft_report_from_content( $post_id, $slug, $content, $draft_mode = 'strict' ) {
	if ( ! is_string( $content ) ) {
		return sally_divi_page_draft_fail( 'Published page content is not readable.', 'sally_divi_page_draft_malformed' );
	}
	if ( ! in_array( $draft_mode, array( 'strict', 'reviewed' ), true ) ) { return sally_divi_page_draft_fail( 'Draft mode must be strict or reviewed.', 'sally_divi_page_draft_invalid_mode' ); }
	if ( 'reviewed' === $draft_mode && 'ueber-uns' !== $slug ) { return sally_divi_page_draft_fail( 'Reviewed mode is supported only for ueber-uns (ID 987550606).', 'sally_divi_page_draft_reviewed_unsupported' ); }
	$warnings = array(); $errors = array(); $blocks = parse_blocks( $content );
	if ( 'home' === $slug ) {
		$converted = sally_home_convert( $blocks, $warnings, $errors );
	} elseif ( 'ueber-uns' === $slug ) {
		$converted = sally_about_convert( $blocks, $warnings, $errors, 'content', 'reviewed' === $draft_mode );
	} else {
		$converted = sally_services_draft_convert( $blocks, $warnings );
	}
	if ( is_wp_error( $converted ) ) {
		$converted->add_data( array( 'page_id' => (int) $post_id, 'slug' => $slug, 'warnings' => $warnings ) );
		return $converted;
	}
	$text = array(); $links = array();
	if ( 'home' === $slug ) { sally_home_manifest( $blocks, $text, $links ); } elseif ( 'ueber-uns' === $slug ) { sally_about_manifest( $blocks, $text, $links ); } else { sally_services_draft_manifest( $blocks, $text, $links ); }
	$result = array(
		'mode'            => 'home' === $slug ? 'partial' : ( 'reviewed' === $draft_mode ? ( empty( $errors ) ? 'reviewed' : 'partial' ) : ( empty( $errors ) ? 'draft' : 'partial' ) ),
		'page'            => array( 'id' => (int) $post_id, 'slug' => $slug ),
		'content'         => serialize_blocks( $converted ),
		'manifest'        => array( 'text' => array_values( array_unique( $text ) ), 'links' => array_values( array_unique( $links ) ) ),
		'warnings'        => $warnings,
		'visual_fidelity' => 'approximate: unsupported Divi style and interaction attributes are omitted and listed in warnings; no visual or functional parity is claimed.',
	);
	if ( 'home' === $slug || 'ueber-uns' === $slug ) { $result['errors'] = $errors; if ( 'reviewed' === $draft_mode ) { $result['draft_mode'] = 'reviewed'; } }
	return $result;
}

function sally_divi_page_draft( $post_id, $draft_mode = 'strict' ) {
	$post_id = (int) $post_id;
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! isset( SALLY_DIVI_PAGE_DRAFT_PAGES[ $post->post_name ] ) || SALLY_DIVI_PAGE_DRAFT_PAGES[ $post->post_name ] !== $post_id ) {
		return sally_divi_page_draft_fail( 'Only the published onlinekurs (ID 987550703), wechseljahrecoaching (ID 987550700), or ueber-uns (ID 987550606) page is supported.', 'sally_divi_page_draft_wrong_page' );
	}
	return sally_divi_page_draft_report_from_content( $post_id, $post->post_name, (string) $post->post_content, $draft_mode );
}

if ( ! defined( 'SALLY_DIVI_PAGE_DRAFT_TEST' ) ) {
	$args = isset( $args ) && is_array( $args ) ? $args : array();
	$result = sally_divi_page_draft( isset( $args[0] ) ? $args[0] : 0, isset( $args[1] ) ? $args[1] : 'strict' );
	if ( is_wp_error( $result ) ) {
		fwrite( STDERR, wp_json_encode( array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL );
		exit( 1 );
	}
	WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}

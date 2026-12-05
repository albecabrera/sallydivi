<?php
/**
 * Read-only partial native-block draft for published Contact Us (987550609).
 * It requires the isolated preview proof and never writes posts, forms, metadata, or counters.
 */

const SALLY_CONTACT_DRAFT_PAGE_ID = 987550609;

if ( ! defined( 'SALLY_SERVICES_TEST' ) ) { define( 'SALLY_SERVICES_TEST', true ); }
if ( ! defined( 'SALLY_SIMPLE_CONTACT_TEST' ) ) { define( 'SALLY_SIMPLE_CONTACT_TEST', true ); }
require_once __DIR__ . '/migrate-services.php';
require_once __DIR__ . '/migrate-simple-contact.php';
require_once __DIR__ . '/about-components.php';

function sally_contact_draft_error( $message, $code, $data = array() ) { return new WP_Error( $code, $message, $data ); }

function sally_contact_draft_resolve_form( $source_hash, $candidate_ids ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $candidate_ids ) ) );
	if ( 0 === count( $ids ) ) return sally_contact_draft_error( 'No clone-only WPForms form matches the Contact Us source hash.', 'sally_contact_draft_form_missing' );
	if ( 1 !== count( $ids ) ) return sally_contact_draft_error( 'Multiple clone-only WPForms forms match the Contact Us source hash; refusing to guess.', 'sally_contact_draft_form_ambiguous' );
	return $ids[0];
}

function sally_contact_draft_heading( $block ) {
	$warnings = array();
	$heading = sally_about_heading( $block, $warnings, 'content.heading' );
	if ( is_wp_error( $heading ) ) return $heading;
	return $heading;
}

function sally_contact_draft_code_is_svg_only( $block ) {
	$value = $block['attrs']['content']['innerContent']['desktop']['value'] ?? '';
	if ( ! is_string( $value ) || '' === trim( $value ) ) return false;
	$normalized = trim( $value );
	if ( false === stripos( $normalized, '<svg' ) || '' !== trim( wp_strip_all_tags( $normalized ) ) ) return false;
	preg_match_all( '/<\/?([a-z0-9:-]+)/i', $normalized, $tags );
	$allowed = array( 'svg', 'g', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect', 'defs', 'use', 'title', 'desc', 'metadata', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'symbol', 'marker', 'div' );
	foreach ( $tags[1] as $tag ) if ( ! in_array( strtolower( $tag ), $allowed, true ) ) return false;
	return in_array( 'svg', array_map( 'strtolower', $tags[1] ), true );
}

function sally_contact_draft_from_content( $content, $form_id ) {
	if ( ! is_string( $content ) ) return sally_contact_draft_error( 'Published Contact Us content is not readable.', 'sally_contact_draft_malformed' );
	$blocks = parse_blocks( $content );
	$headings = array(); $forms = array(); $codes = array();
	$walk = function ( $items ) use ( &$walk, &$headings, &$forms, &$codes ) {
		foreach ( $items as $block ) {
			$name = $block['blockName'] ?? '';
			if ( 'divi/heading' === $name ) $headings[] = $block;
			elseif ( 'divi/contact-form' === $name ) $forms[] = $block;
			elseif ( 'divi/code' === $name ) $codes[] = $block;
			if ( ! empty( $block['innerBlocks'] ) ) $walk( $block['innerBlocks'] );
		}
	};
	$walk( $blocks );
	if ( 1 !== count( $headings ) ) return sally_contact_draft_error( 'Contact Us must contain exactly one Divi heading.', 'sally_contact_draft_heading_invalid' );
	if ( 1 !== count( $forms ) ) return sally_contact_draft_error( 'Contact Us must contain exactly one Divi contact form.', 'sally_contact_draft_form_invalid' );
	$heading = sally_contact_draft_heading( $headings[0] );
	if ( is_wp_error( $heading ) ) return $heading;
	$plan = sally_simple_contact_plan( $forms[0], SALLY_CONTACT_DRAFT_PAGE_ID );
	if ( is_wp_error( $plan ) ) return sally_contact_draft_error( 'Contact Us form is outside the verified simple subset; refusing to omit or invent form content.', 'sally_contact_draft_unsupported_form', array( 'source_error' => $plan->get_error_code() ) );
	if ( ! is_int( $form_id ) || $form_id < 1 ) return sally_contact_draft_error( 'The matching clone-only WPForms form ID is invalid.', 'sally_contact_draft_form_invalid' );
	$warnings = array();
	foreach ( $codes as $index => $code ) {
		if ( sally_contact_draft_code_is_svg_only( $code ) ) $warnings[] = array( 'code' => 'sally_contact_draft_svg_omitted', 'path' => 'content.code.' . $index, 'message' => 'SVG-only decoration omitted because no existing safe core block was verified.' );
		else return sally_contact_draft_error( 'Unsupported Divi code content cannot be represented safely.', 'sally_contact_draft_unsupported_code', array( 'path' => 'content.code.' . $index ) );
	}
	$shortcode = '[wpforms id="' . $form_id . '" title="false" description="false"]';
	$shortcode_block = array( 'blockName' => 'core/shortcode', 'attrs' => array( 'text' => $shortcode ), 'innerBlocks' => array(), 'innerHTML' => $shortcode, 'innerContent' => array( $shortcode ) );
	return array( 'mode' => 'partial', 'page' => array( 'id' => SALLY_CONTACT_DRAFT_PAGE_ID, 'slug' => 'contact-us' ), 'content' => serialize_blocks( array( $heading, $shortcode_block ) ), 'form' => array( 'id' => $form_id, 'source_hash' => $plan['source_hash'], 'field_count' => count( $plan['fields'] ), 'editable' => true ), 'warnings' => $warnings, 'differences' => array( 'standalone Sally Arithmetic CAPTCHA plugin must be active for arithmetic protection; WPForms Lite time-limit alone is not equivalent to the source captcha', 'source processing-label, browser confirmation, delivery, and exact original CAPTCHA parity are not claimed' ), 'visual_fidelity' => 'partial: native heading and editable WPForms shortcode are preserved; SVG decoration is explicitly omitted.' );
}

function sally_contact_draft( $post_id = SALLY_CONTACT_DRAFT_PAGE_ID ) {
	$guard = sally_simple_contact_preview_guard();
	if ( is_wp_error( $guard ) ) return $guard;
	$post = get_post( (int) $post_id );
	if ( ! $post || SALLY_CONTACT_DRAFT_PAGE_ID !== (int) $post->ID || 'publish' !== $post->post_status || 'contact-us' !== $post->post_name ) return sally_contact_draft_error( 'Only the published Contact Us page (ID 987550609) is supported.', 'sally_contact_draft_wrong_page' );
	$blocks = parse_blocks( (string) $post->post_content ); $form_block = null;
	$walk = function ( $items ) use ( &$walk, &$form_block ) { foreach ( $items as $block ) { if ( 'divi/contact-form' === ( $block['blockName'] ?? '' ) ) $form_block = $block; if ( ! empty( $block['innerBlocks'] ) ) $walk( $block['innerBlocks'] ); } };
	$walk( $blocks );
	if ( ! $form_block ) return sally_contact_draft_error( 'Contact Us does not contain a Divi contact form.', 'sally_contact_draft_form_invalid' );
	$plan = sally_simple_contact_plan( $form_block, SALLY_CONTACT_DRAFT_PAGE_ID );
	if ( is_wp_error( $plan ) ) return sally_contact_draft_error( 'Contact Us form is outside the verified simple subset; refusing to omit or invent form content.', 'sally_contact_draft_unsupported_form', array( 'source_error' => $plan->get_error_code() ) );
	$matches = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'meta_key' => SALLY_SIMPLE_CONTACT_META, 'meta_value' => $plan['source_hash'], 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	$form_id = sally_contact_draft_resolve_form( $plan['source_hash'], $matches );
	if ( is_wp_error( $form_id ) ) return $form_id;
	return sally_contact_draft_from_content( (string) $post->post_content, $form_id );
}

if ( ! defined( 'SALLY_CONTACT_DRAFT_TEST' ) ) {
	$result = sally_contact_draft( isset( $args[0] ) ? $args[0] : SALLY_CONTACT_DRAFT_PAGE_ID );
	if ( is_wp_error( $result ) ) { fwrite( STDERR, wp_json_encode( array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL ); exit( 1 ); }
	WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}

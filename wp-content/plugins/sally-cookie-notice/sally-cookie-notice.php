<?php
/**
 * Plugin Name: Sally Technical Cookie Notice
 * Description: Standalone local notice for technically necessary cookies; no consent-management or script-gating claims.
 * Version: 0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function sally_cookie_notice_privacy_url() {
	$fallback = '/datenschutz/';
	$url      = get_privacy_policy_url();
	$site     = wp_parse_url( home_url( '/' ) );
	$privacy  = is_string( $url ) ? wp_parse_url( $url ) : false;

	if ( ! is_array( $privacy ) || ! is_array( $site ) || isset( $privacy['user'] ) || isset( $privacy['pass'] ) ) {
		return $fallback;
	}
	if ( isset( $privacy['scheme'] ) && ! in_array( strtolower( (string) $privacy['scheme'] ), array( 'http', 'https' ), true ) ) {
		return $fallback;
	}
	if ( empty( $privacy['host'] ) ) {
		return '' !== trim( (string) $url ) ? $url : $fallback;
	}

	$site_port    = isset( $site['port'] ) ? (int) $site['port'] : ( 'https' === strtolower( (string) ( $site['scheme'] ?? '' ) ) ? 443 : 80 );
	$privacy_port = isset( $privacy['port'] ) ? (int) $privacy['port'] : ( 'https' === strtolower( (string) ( $privacy['scheme'] ?? '' ) ) ? 443 : 80 );
	if (
		strtolower( (string) ( $privacy['scheme'] ?? '' ) ) !== strtolower( (string) ( $site['scheme'] ?? '' ) ) ||
		strtolower( (string) $privacy['host'] ) !== strtolower( (string) ( $site['host'] ?? '' ) ) ||
		$privacy_port !== $site_port
	) {
		return $fallback;
	}

	return $url;
}

function sally_cookie_notice_assets() {
	$base_path = plugin_dir_path( __FILE__ );
	$base_url  = plugin_dir_url( __FILE__ );
	$css_path  = $base_path . 'sally-cookie-notice.css';
	$js_path   = $base_path . 'sally-cookie-notice.js';

	wp_enqueue_style( 'sally-cookie-notice', $base_url . 'sally-cookie-notice.css', array(), (string) filemtime( $css_path ) );
	wp_enqueue_script( 'sally-cookie-notice', $base_url . 'sally-cookie-notice.js', array(), (string) filemtime( $js_path ), true );
	wp_localize_script(
		'sally-cookie-notice',
		'SallyCookieNoticeConfig',
		array( 'privacyUrl' => sally_cookie_notice_privacy_url() )
	);
}
add_action( 'wp_enqueue_scripts', 'sally_cookie_notice_assets' );

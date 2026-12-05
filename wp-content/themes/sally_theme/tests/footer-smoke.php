<?php
/**
 * Footer widget-area and fallback smoke test.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

function sally_theme_footer_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

sally_theme_footer_test_assert( isset( $GLOBALS['wp_registered_sidebars']['sally-theme-footer'] ), 'Footer widget area is not registered.' );
sally_theme_footer_test_assert( 'Footer widget area' === $GLOBALS['wp_registered_sidebars']['sally-theme-footer']['name'], 'Footer widget area label is incorrect.' );

add_filter(
	'pre_option_sidebars_widgets',
	function () {
		return array( 'wp_inactive_widgets' => array(), 'sally-theme-footer' => array() );
	}
);
add_filter(
	'pre_option_theme_mods_sally_theme',
	function () {
		return array( 'sally_theme_footer_text' => '' );
	}
);

ob_start();
include get_template_directory() . '/footer.php';
$footer = ob_get_clean();
sally_theme_footer_test_assert( false !== strpos( $footer, 'widget-area' ), 'Footer widget area wrapper is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, esc_html( get_bloginfo( 'name' ) ) ), 'Empty footer text should preserve the site-name fallback.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'wp_footer' ) || did_action( 'wp_footer' ), 'wp_footer hook must remain in the footer.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'site-navigation' ), 'Footer navigation must remain in the footer.' );

$registered = $GLOBALS['wp_registered_sidebars']['sally-theme-footer'];
sally_theme_footer_test_assert( false !== strpos( $registered['before_widget'], 'footer-widget' ), 'Footer widgets need a stable styling class.' );

wp_styles()->queue = array();
wp_styles()->done  = array();
do_action( 'wp_enqueue_scripts' );
sally_theme_footer_test_assert( in_array( 'sally-theme-footer', wp_styles()->queue, true ), 'Footer stylesheet is not enqueued.' );

WP_CLI::success( 'Footer widget area, fallback, navigation and hook passed.' );

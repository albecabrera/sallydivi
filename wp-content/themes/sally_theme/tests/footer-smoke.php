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
$menu_args = array();
add_filter(
	'wp_nav_menu_args',
	function ( $args ) use ( &$menu_args ) {
		if ( 'footer' === ( $args['theme_location'] ?? '' ) ) {
			$menu_args = $args;
		}
		return $args;
	}
);

ob_start();
include get_template_directory() . '/footer.php';
$footer = ob_get_clean();
sally_theme_footer_test_assert( false !== strpos( $footer, 'widget-area' ), 'Footer widget area wrapper is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, esc_html( get_bloginfo( 'name' ) ) ), 'Empty footer text should preserve the site-name fallback.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'wp_footer' ) || did_action( 'wp_footer' ), 'wp_footer hook must remain in the footer.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-navigation' ), 'Footer navigation must remain visible independently of the collapsed header menu.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-branding' ), 'Footer branding wrapper is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-profile' ), 'Divi-style logo/social profile card is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-social' ), 'Footer social links wrapper is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'aria-label="Instagram"' ), 'Instagram icon link needs an accessible label.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'aria-label="Facebook"' ), 'Facebook icon link needs an accessible label.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'instagram.com/sally_bolinger' ), 'Verified Instagram link is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'facebook.com/share' ), 'Verified Facebook link is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-meta' ), 'Footer legal/copyright row is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-legal-navigation' ), 'Footer legal links are missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'Impressum' ) && false !== strpos( $footer, 'Datenschutz' ), 'Published legal pages must appear in the footer.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-copyright' ), 'Footer copyright is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'newsletter-cta' ), 'Newsletter CTA is missing.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'über 100.000 Interessierte sind schon dabei' ), 'Newsletter copy must retain the Divi footer audience line.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'Newsletter-Ziel ist nicht konfiguriert' ), 'Newsletter CTA must explain the missing destination in German.' );
sally_theme_footer_test_assert( false !== strpos( $footer, 'footer-page-list' ), 'Unassigned footer menu should render a source-like primary-menu fallback or published-page fallback.' );
sally_theme_footer_test_assert( isset( $menu_args['fallback_cb'] ) && 'sally_theme_footer_menu_fallback' === $menu_args['fallback_cb'], 'Assigned footer menus must retain a dedicated fallback callback.' );
sally_theme_footer_test_assert( false === strpos( $footer, '<form' ), 'Newsletter placeholder must not submit data.' );

$registered = $GLOBALS['wp_registered_sidebars']['sally-theme-footer'];
sally_theme_footer_test_assert( false !== strpos( $registered['before_widget'], 'footer-widget' ), 'Footer widgets need a stable styling class.' );

wp_styles()->queue = array();
wp_styles()->done  = array();
do_action( 'wp_enqueue_scripts' );
sally_theme_footer_test_assert( in_array( 'sally-theme-footer', wp_styles()->queue, true ), 'Footer stylesheet is not enqueued.' );

WP_CLI::success( 'Footer widget area, fallback, navigation and hook passed.' );

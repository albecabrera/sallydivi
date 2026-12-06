<?php
/**
 * Public header template and asset contract test.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

function sally_theme_header_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

$locations = get_registered_nav_menus();
sally_theme_header_assert( isset( $locations['primary'] ), 'Primary navigation location is not registered.' );

wp_styles()->queue = array();
wp_styles()->done  = array();
do_action( 'wp_enqueue_scripts' );
sally_theme_header_assert( in_array( 'sally-theme-header', wp_styles()->queue, true ), 'Header stylesheet is not enqueued.' );
sally_theme_header_assert( 'sally-theme' === wp_styles()->registered['sally-theme-header']->deps[0], 'Header stylesheet must depend on the theme stylesheet.' );
sally_theme_header_assert( in_array( 'sally-theme-header', wp_scripts()->queue, true ), 'Header script is not enqueued.' );
sally_theme_header_assert( false !== strpos( wp_scripts()->registered['sally-theme-header']->src, '/assets/header.js' ), 'Header script must use the standalone asset.' );

add_filter(
	'pre_option_theme_mods_sally_theme',
	function () {
		return array( 'custom_logo' => 42 );
	}
);
add_filter(
	'get_custom_logo',
	function () {
		return '<a class="custom-logo-link" href="https://example.test/" rel="home"><img class="custom-logo" src="https://example.test/logo.svg" alt="Editable logo"></a>';
	}
);
add_filter(
	'pre_wp_nav_menu',
	function ( $output, $args ) {
		if ( 'primary' !== $args->theme_location ) {
			return $output;
		}

		return '<ul class="site-menu"><li><a href="https://example.test/home">Home</a></li><li class="menu-item-has-children"><a href="https://example.test/services">Services</a><ul class="sub-menu"><li><a href="https://example.test/services/one">Nested link</a></li></ul></li></ul>';
	},
	10,
	2
);

ob_start();
include get_template_directory() . '/header.php';
$header = ob_get_clean();

sally_theme_header_assert( false !== strpos( $header, 'skip-link' ), 'Skip link is missing.' );
sally_theme_header_assert( false !== strpos( $header, 'id="main-content"' ), 'Main landmark target is missing.' );
sally_theme_header_assert( false !== strpos( $header, '<header' ), 'Header landmark is missing.' );
sally_theme_header_assert( false !== strpos( $header, '<nav' ), 'Navigation landmark is missing.' );
sally_theme_header_assert( false !== strpos( get_custom_logo(), 'https://example.test/logo.svg' ), 'Configured custom logo API is not available.' );
sally_theme_header_assert( false !== strpos( $header, 'aria-controls="site-navigation"' ), 'Mobile control does not identify the navigation.' );
sally_theme_header_assert( false !== strpos( $header, 'aria-expanded="false"' ), 'Mobile control is not keyboard-state aware.' );
$enhancement_script = strpos( $header, "<script>document.documentElement.classList.add('js');</script>" );
$stylesheet_link    = strpos( $header, 'assets/header.css' );
sally_theme_header_assert( false !== $enhancement_script && false !== $stylesheet_link && $enhancement_script < $stylesheet_link, 'JavaScript enhancement must be marked before responsive CSS to prevent menu layout shift.' );
sally_theme_header_assert( false !== strpos( $header, 'class="site-navigation"' ), 'Navigation must be present in no-JS markup.' );
sally_theme_header_assert( false !== strpos( $header, 'https://example.test/services/one' ), 'Nested menu links were not preserved.' );
sally_theme_header_assert( false === strpos( $header, 'javascript:' ), 'Header contains an unsafe URL.' );

$css = file_get_contents( get_template_directory() . '/assets/header.css' );
sally_theme_header_assert( false !== strpos( $css, '@media' ), 'Header CSS has no responsive breakpoint.' );
sally_theme_header_assert( false !== strpos( $css, ':focus-visible' ), 'Header CSS has no visible keyboard focus treatment.' );
sally_theme_header_assert( false !== strpos( $css, '.js .site-navigation:not(.is-open)' ), 'Header CSS must hide mobile navigation only after enhancement.' );
sally_theme_header_assert( false === strpos( $css, "\n\t.site-navigation:not(.is-open)" ), 'Header CSS must not hide navigation without JavaScript.' );
sally_theme_header_assert( false !== strpos( $css, '@media (max-width: 900px)' ), 'The navigation must collapse before the measured 768px tablet width.' );
sally_theme_header_assert( false !== strpos( $css, 'min-height: 44px' ), 'Mobile menu target must meet the 44px touch target.' );

$script = file_get_contents( get_template_directory() . '/assets/header.js' );
sally_theme_header_assert( false === strpos( $script, "classList.add('js')" ), 'The JavaScript marker must not be delayed until the footer script runs.' );
sally_theme_header_assert( false !== strpos( $script, "setAttribute('aria-expanded'" ), 'Header script must update expanded state.' );
sally_theme_header_assert( false !== strpos( $script, "classList.add('is-open'" ) && false !== strpos( $script, "classList.remove('is-open'" ), 'Header script must open and close the navigation state.' );
sally_theme_header_assert( false !== strpos( $script, "event.key === 'Escape'" ), 'The open menu must close on Escape.' );
sally_theme_header_assert( false !== strpos( $script, 'toggle.focus()' ), 'Closing the menu with Escape must return focus to the toggle.' );

WP_CLI::success( 'Header template, navigation, progressive enhancement and responsive asset contract passed.' );

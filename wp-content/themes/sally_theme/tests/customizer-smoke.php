<?php
/**
 * Isolated Customizer and rendering smoke test.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

function sally_theme_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
require_once ABSPATH . WPINC . '/class-wp-customize-control.php';
require_once ABSPATH . WPINC . '/customize/class-wp-customize-color-control.php';

sally_theme_test_assert( function_exists( 'sally_theme_customize_register' ), 'Customizer registration is missing.' );
sally_theme_test_assert( function_exists( 'sally_theme_sanitize_accent_color' ), 'Accent sanitizer is missing.' );
sally_theme_test_assert( function_exists( 'sally_theme_sanitize_footer_text' ), 'Footer sanitizer is missing.' );
sally_theme_test_assert( '#b48e95' === sally_theme_sanitize_accent_color( '' ), 'Empty accent should use the safe default.' );
sally_theme_test_assert( '#b48e95' === sally_theme_sanitize_accent_color( 'not-a-color' ), 'Malformed accent should use the safe default.' );
sally_theme_test_assert( '#12abEF' === sally_theme_sanitize_accent_color( '#12abEF' ), 'Valid hex colors should be preserved.' );
sally_theme_test_assert( 'Hello & world' === sally_theme_sanitize_footer_text( ' Hello & world ' ), 'Footer text should be trimmed and sanitized.' );
sally_theme_test_assert( '& world' === sally_theme_sanitize_footer_text( '<script>Hello</script> & world' ), 'Footer text should reject markup.' );

$manager = new WP_Customize_Manager();
do_action( 'customize_register', $manager );
sally_theme_test_assert( null !== $manager->get_setting( 'sally_theme_accent_color' ), 'Accent setting is not registered.' );
sally_theme_test_assert( null !== $manager->get_setting( 'sally_theme_footer_text' ), 'Footer setting is not registered.' );
sally_theme_test_assert( 'edit_theme_options' === $manager->get_setting( 'sally_theme_accent_color' )->capability, 'Accent setting capability is unsafe.' );
sally_theme_test_assert( 'edit_theme_options' === $manager->get_setting( 'sally_theme_footer_text' )->capability, 'Footer setting capability is unsafe.' );

$theme_mods = array(
	'sally_theme_accent_color' => '#123456',
	'sally_theme_footer_text'   => '<b>Footer & text</b>',
);
add_filter(
	'pre_option_theme_mods_sally_theme',
	function () use ( &$theme_mods ) {
		return $theme_mods;
	}
);

sally_theme_test_assert( '#123456' === sally_theme_get_accent_color(), 'Configured accent was not read.' );
ob_start();
include get_template_directory() . '/footer.php';
$footer = ob_get_clean();
sally_theme_test_assert( false !== strpos( $footer, 'Footer &amp; text' ), 'Footer text is not escaped.' );
sally_theme_test_assert( false === strpos( $footer, '<b>Footer' ), 'Footer text allowed markup through.' );
sally_theme_test_assert( false !== strpos( $footer, 'site-footer' ), 'Footer markup is missing.' );

$theme_mods['sally_theme_footer_text'] = '';
ob_start();
include get_template_directory() . '/footer.php';
$default_footer = ob_get_clean();
sally_theme_test_assert( false !== strpos( $default_footer, esc_html( get_bloginfo( 'name' ) ) ), 'Empty footer text should preserve the site-name default.' );

wp_styles()->queue = array();
wp_styles()->done  = array();
do_action( 'wp_enqueue_scripts' );
$frontend_inline = wp_styles()->get_data( 'sally-theme', 'after' );
sally_theme_test_assert( false !== strpos( implode( '', (array) $frontend_inline ), '#123456' ), 'Configured accent was not emitted for the frontend.' );

wp_styles()->queue = array();
wp_styles()->done  = array();
do_action( 'enqueue_block_editor_assets' );
sally_theme_test_assert( ! in_array( 'sally-theme-editor', wp_styles()->queue, true ), 'Editor must not enqueue the global frontend stylesheet.' );
$editor_inline = wp_styles()->get_data( 'sally-theme-editor-accent', 'after' );
sally_theme_test_assert( false !== strpos( implode( '', (array) $editor_inline ), '#123456' ), 'Configured accent was not emitted for the editor.' );
sally_theme_test_assert( false !== strpos( implode( '', (array) $editor_inline ), '.editor-styles-wrapper' ), 'Editor accent override must be scoped to editor content.' );

WP_CLI::success( 'Customizer integration and output escaping passed.' );

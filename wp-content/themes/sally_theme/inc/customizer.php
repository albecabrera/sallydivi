<?php
/**
 * Theme Customizer settings.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SALLY_THEME_DEFAULT_ACCENT = '#b48e95';

/**
 * Sanitize the configurable accent color.
 *
 * @param string $value Candidate hex color.
 * @return string
 */
function sally_theme_sanitize_accent_color( $value ) {
	$color = sanitize_hex_color( $value );

	return $color ? $color : SALLY_THEME_DEFAULT_ACCENT;
}

/**
 * Sanitize the plain-text footer label.
 *
 * @param string $value Candidate footer text.
 * @return string
 */
function sally_theme_sanitize_footer_text( $value ) {
	return sanitize_text_field( $value );
}

/**
 * Read the active accent color.
 *
 * @return string
 */
function sally_theme_get_accent_color() {
	return sally_theme_sanitize_accent_color( get_theme_mod( 'sally_theme_accent_color', SALLY_THEME_DEFAULT_ACCENT ) );
}

/**
 * Register the small set of nontechnical theme options.
 *
 * @param WP_Customize_Manager $wp_customize Customizer manager.
 * @return void
 */
function sally_theme_customize_register( $wp_customize ) {
	$wp_customize->add_section(
		'sally_theme_options',
		array(
			'title'    => __( 'Sally theme', 'sally-theme' ),
			'priority' => 30,
		)
	);

	$wp_customize->add_setting(
		'sally_theme_accent_color',
		array(
			'default'           => SALLY_THEME_DEFAULT_ACCENT,
			'transport'         => 'refresh',
			'capability'        => 'edit_theme_options',
			'sanitize_callback' => 'sally_theme_sanitize_accent_color',
		)
	);
	$wp_customize->add_control(
		new WP_Customize_Color_Control(
			$wp_customize,
			'sally_theme_accent_color',
			array(
				'label'    => __( 'Accent color', 'sally-theme' ),
				'section'  => 'sally_theme_options',
				'settings' => 'sally_theme_accent_color',
			)
		)
	);

	$wp_customize->add_setting(
		'sally_theme_footer_text',
		array(
			'default'           => '',
			'transport'         => 'refresh',
			'capability'        => 'edit_theme_options',
			'sanitize_callback' => 'sally_theme_sanitize_footer_text',
		)
	);
	$wp_customize->add_control(
		'sally_theme_footer_text',
		array(
			'label'       => __( 'Footer text', 'sally-theme' ),
			'description' => __( 'Optional plain text shown in the site footer.', 'sally-theme' ),
			'section'     => 'sally_theme_options',
			'type'        => 'text',
		)
	);
}
add_action( 'customize_register', 'sally_theme_customize_register' );

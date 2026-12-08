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
 * Sanitize an optional public social profile URL.
 *
 * @param string $value Candidate URL.
 * @return string
 */
function sally_theme_sanitize_social_url( $value ) {
	$url = esc_url_raw( $value );

	return ( 0 === strpos( $url, 'https://' ) || 0 === strpos( $url, 'http://' ) ) ? $url : '';
}

/**
 * Sanitize editable CTA copy while keeping the placeholder non-submitting.
 *
 * @param string $value Candidate copy.
 * @return string
 */
function sally_theme_sanitize_cta_text( $value ) {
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

	$fields = array(
		'sally_theme_footer_instagram' => array( 'Instagram URL', 'https://www.instagram.com/sally_bolinger/' ),
		'sally_theme_footer_facebook'  => array( 'Facebook URL', 'https://www.facebook.com/share/1bAvHwHrnE/?mibextid=wwXIfr' ),
		'sally_theme_footer_copyright' => array( 'Copyright text', '© Copyright [year]' ),
		'sally_theme_newsletter_heading' => array( 'Newsletter heading', '"Werde Teil unserer Community und bleib immer auf dem Laufenden.“' ),
		'sally_theme_newsletter_body' => array( 'Newsletter description', 'Gib deine E-Mail-Adresse ein und werde Teil unserer Community – über 100.000 Interessierte sind schon dabei' ),
		'sally_theme_newsletter_button' => array( 'Newsletter button label', 'Newsletter abonnieren' ),
	);
	foreach ( $fields as $id => $field ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $field[1],
				'transport'         => 'refresh',
				'capability'        => 'edit_theme_options',
				'sanitize_callback' => ( false !== strpos( $id, '_url' ) || false !== strpos( $id, 'instagram' ) || false !== strpos( $id, 'facebook' ) ) ? 'sally_theme_sanitize_social_url' : 'sally_theme_sanitize_cta_text',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'label'   => __( $field[0], 'sally-theme' ),
				'section' => 'sally_theme_options',
				'type'    => 'text',
			)
		);
	}
}
add_action( 'customize_register', 'sally_theme_customize_register' );

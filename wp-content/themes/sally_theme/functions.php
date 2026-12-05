<?php
/**
 * Theme setup and WordPress integration.
 *
 * @package Sally_Theme
 */

function sally_theme_setup() {
	load_theme_textdomain( 'sally-theme', get_template_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'custom-logo', array( 'flex-width' => true, 'flex-height' => true ) );
	add_theme_support( 'custom-background', array( 'default-color' => 'ffffff' ) );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'wp-block-styles' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'style.css' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	register_nav_menus(
		array(
			'primary' => __( 'Primary menu', 'sally-theme' ),
			'footer'  => __( 'Footer menu', 'sally-theme' ),
		)
	);
}
add_action( 'after_setup_theme', 'sally_theme_setup' );

require_once get_template_directory() . '/inc/customizer.php';

function sally_theme_assets() {
	$path = get_template_directory() . '/style.css';
	wp_enqueue_style( 'sally-theme', get_stylesheet_uri(), array(), (string) filemtime( $path ) );
	wp_add_inline_style( 'sally-theme', ':root { --sally-accent: ' . esc_attr( sally_theme_get_accent_color() ) . '; }' );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_assets' );

function sally_theme_editor_assets() {
	wp_register_style( 'sally-theme-editor-accent', false, array( 'wp-edit-blocks' ), '1' );
	wp_enqueue_style( 'sally-theme-editor-accent' );
	wp_add_inline_style( 'sally-theme-editor-accent', '.editor-styles-wrapper { --sally-accent: ' . esc_attr( sally_theme_get_accent_color() ) . '; }' );
}
add_action( 'enqueue_block_editor_assets', 'sally_theme_editor_assets' );

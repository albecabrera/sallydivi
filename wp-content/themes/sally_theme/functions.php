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
	register_sidebar(
		array(
			'name'          => __( 'Footer widget area', 'sally-theme' ),
			'id'            => 'sally-theme-footer',
			'description'   => __( 'Add footer text, images, blocks or existing shortcode/form widgets here.', 'sally-theme' ),
			'before_widget' => '<section id="%1$s" class="footer-widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="footer-widget-title">',
			'after_title'   => '</h2>',
		)
	);
}
add_action( 'after_setup_theme', 'sally_theme_setup' );

/** Preserve the previous theme's assigned primary menu in this theme's settings. */
function sally_theme_migrate_primary_menu_location( $old_stylesheet ) {
	$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
	$current_id = absint( $locations['primary'] ?? 0 );
	if ( $current_id && wp_get_nav_menu_object( $current_id ) ) { return false; }
	$old_stylesheet = sanitize_key( $old_stylesheet );
	if ( '' === $old_stylesheet ) { return false; }
	$old_mods = (array) get_option( 'theme_mods_' . $old_stylesheet, array() );
	$menu_id = absint( $old_mods['nav_menu_locations']['primary-menu'] ?? 0 );
	if ( ! $menu_id || ! wp_get_nav_menu_object( $menu_id ) ) { return false; }
	$locations['primary'] = $menu_id;
	set_theme_mod( 'nav_menu_locations', $locations );
	return true;
}
function sally_theme_after_switch_theme( $old_name, $old_theme ) {
	if ( $old_theme instanceof WP_Theme ) { sally_theme_migrate_primary_menu_location( $old_theme->get_stylesheet() ); }
}
add_action( 'after_switch_theme', 'sally_theme_after_switch_theme', 10, 2 );

require_once get_template_directory() . '/inc/customizer.php';

function sally_theme_assets() {
	$path = get_template_directory() . '/style.css';
	wp_enqueue_style( 'sally-theme', get_stylesheet_uri(), array(), (string) filemtime( $path ) );
	wp_add_inline_style( 'sally-theme', ':root { --sally-accent: ' . esc_attr( sally_theme_get_accent_color() ) . '; }' );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_assets' );

function sally_theme_header_assets() {
	$css_path = get_template_directory() . '/assets/header.css';
	$js_path  = get_template_directory() . '/assets/header.js';
	wp_enqueue_style( 'sally-theme-header', get_template_directory_uri() . '/assets/header.css', array( 'sally-theme' ), (string) filemtime( $css_path ) );
	wp_enqueue_script( 'sally-theme-header', get_template_directory_uri() . '/assets/header.js', array(), (string) filemtime( $js_path ), true );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_header_assets' );

function sally_theme_footer_assets() {
	$path = get_template_directory() . '/assets/footer.css';
	wp_enqueue_style( 'sally-theme-footer', get_template_directory_uri() . '/assets/footer.css', array( 'sally-theme' ), (string) filemtime( $path ) );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_footer_assets' );

/** Render published pages only when no footer menu is assigned. */
function sally_theme_footer_menu_fallback() {
	echo '<ul class="footer-page-list">';
	wp_list_pages( array( 'title_li' => '', 'post_status' => 'publish', 'depth' => 1, 'sort_column' => 'menu_order,post_title' ) );
	echo '</ul>';
}

function sally_theme_about_assets() {
	if ( ! is_page( 'ueber-uns' ) ) {
		return;
	}

	$path = get_template_directory() . '/assets/about.css';
	wp_enqueue_style( 'sally-theme-about', get_template_directory_uri() . '/assets/about.css', array( 'sally-theme' ), (string) filemtime( $path ) );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_about_assets' );

function sally_theme_services_assets() {
	if ( ! is_page( 'services' ) ) {
		return;
	}

	$path = get_template_directory() . '/assets/services.css';
	wp_enqueue_style( 'sally-theme-services', get_template_directory_uri() . '/assets/services.css', array( 'sally-theme' ), (string) filemtime( $path ) );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_services_assets' );

function sally_theme_offer_pages_assets() {
	if ( ! is_page( array( 'onlinekurs', 'wechseljahrecoaching' ) ) ) {
		return;
	}

	$path = get_template_directory() . '/assets/offer-pages.css';
	wp_enqueue_style( 'sally-theme-offer-pages', get_template_directory_uri() . '/assets/offer-pages.css', array( 'sally-theme' ), (string) filemtime( $path ) );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_offer_pages_assets' );

function sally_theme_contact_assets() {
	if ( ! is_page( 'contact-us' ) ) { return; }
	$path = get_template_directory() . '/assets/contact.css';
	wp_enqueue_style( 'sally-theme-contact', get_template_directory_uri() . '/assets/contact.css', array( 'sally-theme' ), (string) filemtime( $path ) );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_contact_assets' );

function sally_theme_target_page_body_classes( $classes ) {
	foreach ( array( 'home', 'onlinekurs', 'wechseljahrecoaching', 'ueber-uns', 'contact-us' ) as $slug ) {
		if ( is_page( $slug ) ) {
			$class = sanitize_html_class( 'page-' . $slug );
			if ( ! in_array( $class, $classes, true ) ) {
				$classes[] = $class;
			}
			break;
		}
	}

	return $classes;
}
add_filter( 'body_class', 'sally_theme_target_page_body_classes' );

function sally_theme_home_assets() {
	if ( ! is_page( 'home' ) ) {
		return;
	}

	$path = get_template_directory() . '/assets/home.css';
	wp_enqueue_style( 'sally-theme-home', get_template_directory_uri() . '/assets/home.css', array( 'sally-theme' ), (string) filemtime( $path ) );
	$script = get_template_directory() . '/assets/home-slider.js';
	wp_enqueue_script( 'sally-theme-home-slider', get_template_directory_uri() . '/assets/home-slider.js', array(), (string) filemtime( $script ), true );
}
add_action( 'wp_enqueue_scripts', 'sally_theme_home_assets' );

function sally_theme_editor_assets() {
	wp_register_style( 'sally-theme-editor-accent', false, array( 'wp-edit-blocks' ), '1' );
	wp_enqueue_style( 'sally-theme-editor-accent' );
	wp_add_inline_style( 'sally-theme-editor-accent', '.editor-styles-wrapper { --sally-accent: ' . esc_attr( sally_theme_get_accent_color() ) . '; }' );
}
add_action( 'enqueue_block_editor_assets', 'sally_theme_editor_assets' );

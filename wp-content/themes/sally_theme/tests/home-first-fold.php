<?php
/** Clone-only checks for the legacy primary menu and Home header CTA. */
$before_exists = false !== get_option( 'theme_mods_sally_theme', false );
$before = get_option( 'theme_mods_sally_theme', array() );
$error = '';
try {
	if ( ! function_exists( 'sally_theme_migrate_primary_menu_location' ) ) { throw new RuntimeException( 'Theme-switch menu migration callback is missing.' ); }
	$legacy = (array) get_option( 'theme_mods_child-theme-divi', array() );
	$menu_id = absint( $legacy['nav_menu_locations']['primary-menu'] ?? 0 );
	if ( ! $menu_id || ! wp_get_nav_menu_object( $menu_id ) ) { throw new RuntimeException( 'The existing source primary menu is unavailable in the clone.' ); }
	sally_theme_migrate_primary_menu_location( 'child-theme-divi' );
	$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
	if ( $menu_id !== absint( $locations['primary'] ?? 0 ) || ! has_nav_menu( 'primary' ) ) { throw new RuntimeException( 'The existing menu was not assigned to Sally primary navigation.' ); }
	$menu = wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'echo' => false ) );
	foreach ( array( 'Home', 'Über mich', 'Meine Angebote', 'Blog', 'Kontakt', '/ueber-uns', '/services', '/blog', '/contact-us' ) as $expected ) {
		if ( false === strpos( $menu, $expected ) ) { throw new RuntimeException( 'Source navigation item is missing: ' . $expected ); }
	}
	$_SERVER['SERVER_NAME'] = wp_parse_url( home_url(), PHP_URL_HOST );
	$_SERVER['HTTP_HOST']   = $_SERVER['SERVER_NAME'];
	ob_start(); get_header(); $header = ob_get_clean();
	if ( false === strpos( $header, 'site-header__cta' ) || false === strpos( $header, 'Kontaktiere mich' ) || false === strpos( $header, '/contact-us' ) ) { throw new RuntimeException( 'Header contact CTA is missing or points to the wrong page.' ); }
	$site_icon = get_site_icon_url();
	if ( $site_icon && ( false === strpos( $header, 'site-branding__fallback-logo' ) || false === strpos( $header, esc_url( $site_icon ) ) ) ) { throw new RuntimeException( 'The existing site logo is missing from the header fallback.' ); }
} catch ( Throwable $exception ) {
	$error = $exception->getMessage();
} finally {
	if ( $before_exists ) { update_option( 'theme_mods_sally_theme', $before, false ); } else { delete_option( 'theme_mods_sally_theme' ); }
	wp_cache_delete( 'theme_mods_sally_theme', 'options' );
}
if ( '' !== $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Home first-fold header passed: legacy menu migrated, source links rendered, and contact CTA points to Contact Us.' );

<?php
/**
 * Site header.
 *
 * @package Sally_Theme
 */
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main-content"><?php esc_html_e( 'Skip to content', 'sally-theme' ); ?></a>
<header class="site-header">
	<div class="site-header__inner">
		<div class="site-branding">
			<?php if ( has_custom_logo() ) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php bloginfo( 'name' ); ?></a>
			<?php endif; ?>
		</div>
		<button class="site-menu-toggle" type="button" aria-controls="site-navigation" aria-expanded="false">
			<?php esc_html_e( 'Menu', 'sally-theme' ); ?>
		</button>
		<nav id="site-navigation" class="site-navigation" aria-label="<?php esc_attr_e( 'Primary menu', 'sally-theme' ); ?>">
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'site-menu',
					'fallback_cb'    => false,
				)
			);
			?>
		</nav>
	</div>
</header>
<main id="main-content" class="site-main">

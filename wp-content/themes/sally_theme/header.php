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
<script>document.documentElement.classList.add('js');</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main-content"><?php esc_html_e( 'Skip to content', 'sally-theme' ); ?></a>
<header class="site-header">
	<div class="site-header__inner">
		<?php
		$site_icon        = get_site_icon_url();
		$has_custom_logo = has_custom_logo();
		?>
		<div class="site-branding<?php echo ( ! $has_custom_logo && $site_icon ) ? ' site-branding--icon' : ''; ?>">
			<?php
			if ( $has_custom_logo ) :
				the_custom_logo();
			elseif ( $site_icon ) :
				?>
				<a class="site-branding__fallback-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" aria-label="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
					<?php
					echo wp_get_attachment_image(
						absint( get_option( 'site_icon' ) ),
						array( 72, 72 ),
						false,
						array(
							'alt'      => '',
							'decoding' => 'async',
							'loading'  => 'eager',
							'class'    => 'site-branding__site-icon',
						)
					);
					?>
				</a>
			<?php else : ?>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php bloginfo( 'name' ); ?></a>
			<?php endif; ?>
		</div>
		<button class="site-menu-toggle" type="button" aria-controls="site-navigation" aria-expanded="false">
			<span class="screen-reader-text"><?php esc_html_e( 'Menu', 'sally-theme' ); ?></span>
			<span class="site-menu-toggle__icon" aria-hidden="true"><span></span><span></span><span></span></span>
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
		<?php
		$contact_page = get_page_by_path( 'contact-us' );
		$contact_url  = $contact_page ? get_permalink( $contact_page ) : home_url( '/contact-us/' );
		?>
		<a class="site-header__cta" href="<?php echo esc_url( $contact_url ); ?>"><?php esc_html_e( 'Kontaktiere mich', 'sally-theme' ); ?></a>
	</div>
</header>
<main id="main-content" class="site-main">

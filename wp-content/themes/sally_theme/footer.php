<?php
/**
 * Site footer.
 *
 * @package Sally_Theme
 */

/**
 * Render published pages when no footer menu is assigned.
 *
 * @return void
 */
function sally_theme_footer_menu_fallback() {
	echo '<ul class="footer-page-list">';
	wp_list_pages(
		array(
			'title_li'    => '',
			'post_status' => 'publish',
			'depth'       => 1,
			'sort_column' => 'menu_order,post_title',
		)
	);
	echo '</ul>';
}
?>
</main>
<footer class="site-footer">
	<div class="footer-branding">
		<?php if ( has_custom_logo() ) : ?>
			<div class="footer-logo"><?php the_custom_logo(); ?></div>
		<?php endif; ?>
		<?php
		$footer_text = sally_theme_sanitize_footer_text( get_theme_mod( 'sally_theme_footer_text', '' ) );
		if ( '' === $footer_text ) {
			$footer_text = get_bloginfo( 'name' );
		}
		?>
		<p><?php echo esc_html( $footer_text ); ?></p>
	</div>
	<section class="newsletter-cta" aria-labelledby="newsletter-cta-title">
		<h2 id="newsletter-cta-title"><?php echo esc_html( get_theme_mod( 'sally_theme_newsletter_heading', 'Werde Teil unserer Community und bleib immer auf dem Laufenden.' ) ); ?></h2>
		<p><?php echo esc_html( get_theme_mod( 'sally_theme_newsletter_body', 'Gib deine E-Mail-Adresse ein und werde Teil unserer Community.' ) ); ?></p>
		<p class="newsletter-warning" role="note"><?php esc_html_e( 'Newsletter-Ziel ist nicht konfiguriert; ein Anmeldeformular ist noch nicht verfügbar.', 'sally-theme' ); ?></p>
		<span class="newsletter-button-placeholder" aria-disabled="true"><?php echo esc_html( get_theme_mod( 'sally_theme_newsletter_button', 'Newsletter abonnieren' ) ); ?></span>
	</section>
	<nav class="footer-navigation" aria-label="<?php esc_attr_e( 'Footer menu', 'sally-theme' ); ?>">
		<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'fallback_cb' => 'sally_theme_footer_menu_fallback' ) ); ?>
	</nav>
	<div class="footer-social" aria-label="<?php esc_attr_e( 'Social links', 'sally-theme' ); ?>">
		<?php foreach ( array( 'instagram' => 'Instagram', 'facebook' => 'Facebook' ) as $network => $label ) : $defaults = array(
			'instagram' => 'https://www.instagram.com/sally_bolinger/',
			'facebook'  => 'https://www.facebook.com/share/1bAvHwHrnE/?mibextid=wwXIfr',
		);
		$url = sally_theme_sanitize_social_url( get_theme_mod( 'sally_theme_footer_' . $network, $defaults[ $network ] ) ); if ( '' !== $url ) : ?>
			<a href="<?php echo esc_url( $url ); ?>" rel="me noopener" target="_blank"><?php echo esc_html( $label ); ?></a>
		<?php endif; endforeach; ?>
	</div>
	<div class="footer-widgets widget-area" aria-label="<?php esc_attr_e( 'Footer widgets', 'sally-theme' ); ?>">
		<?php dynamic_sidebar( 'sally-theme-footer' ); ?>
	</div>
	<p class="footer-copyright"><?php echo esc_html( str_replace( '[year]', gmdate( 'Y' ), get_theme_mod( 'sally_theme_footer_copyright', '© Copyright [year]' ) ) ); ?></p>
</footer>
<?php wp_footer(); ?>
</body>
</html>

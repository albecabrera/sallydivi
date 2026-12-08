<?php
/**
 * Site footer.
 *
 * @package Sally_Theme
 */

$footer_text = sally_theme_sanitize_footer_text( get_theme_mod( 'sally_theme_footer_text', '' ) );
if ( '' === $footer_text ) {
	$footer_text = get_bloginfo( 'name' );
}
$legal_pages = array();
foreach ( array( 'impressum' => 'Impressum', 'datenschutz' => 'Datenschutz' ) as $slug => $label ) {
	$page = get_page_by_path( $slug, OBJECT, 'page' );
	if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
		$legal_pages[] = array(
			'label' => $label,
			'url'   => get_permalink( $page ),
		);
	}
}
?>
</main>
<footer class="site-footer">
	<div class="footer-inner">
		<section class="newsletter-cta" aria-labelledby="newsletter-cta-title">
			<h2 id="newsletter-cta-title"><?php echo esc_html( get_theme_mod( 'sally_theme_newsletter_heading', '"Werde Teil unserer Community und bleib immer auf dem Laufenden.“' ) ); ?></h2>
			<p><?php echo esc_html( get_theme_mod( 'sally_theme_newsletter_body', 'Gib deine E-Mail-Adresse ein und werde Teil unserer Community – über 100.000 Interessierte sind schon dabei' ) ); ?></p>
			<?php if ( function_exists( 'sally_newsletter_enabled' ) && sally_newsletter_enabled() ) : ?>
				<?php $notice = isset( $_GET['sally_newsletter'] ) && is_string( $_GET['sally_newsletter'] ) ? $_GET['sally_newsletter'] : ''; ?>
				<?php if ( 'sent' === $notice ) : ?><p role="status">Bitte bestätige deine Anmeldung per E-Mail, falls MailerLite eine Bestätigung verlangt.</p><?php endif; ?>
				<?php if ( 'error' === $notice ) : ?><p role="alert">Die Anmeldung war nicht möglich. Bitte versuche es später erneut.</p><?php endif; ?>
				<?php echo sally_newsletter_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plugin renders escaped form fields. ?>
			<?php else : ?>
				<p class="newsletter-warning" role="note"><?php esc_html_e( 'Newsletter-Ziel ist nicht konfiguriert; ein Anmeldeformular ist noch nicht verfügbar.', 'sally-theme' ); ?></p>
				<span class="newsletter-button-placeholder" aria-disabled="true"><?php echo esc_html( get_theme_mod( 'sally_theme_newsletter_button', 'Newsletter abonnieren' ) ); ?></span>
			<?php endif; ?>
		</section>

		<section class="footer-profile" aria-label="<?php esc_attr_e( 'Sally social profiles', 'sally-theme' ); ?>">
			<div class="footer-branding">
				<div class="footer-logo">
					<?php if ( has_custom_logo() ) : ?>
						<?php the_custom_logo(); ?>
					<?php elseif ( get_site_icon_url() && absint( get_option( 'site_icon' ) ) ) : ?>
						<a class="footer-logo__fallback" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" aria-label="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
							<?php echo wp_get_attachment_image( absint( get_option( 'site_icon' ) ), array( 72, 72 ), false, array( 'alt' => '', 'decoding' => 'async', 'loading' => 'eager' ) ); ?>
						</a>
					<?php endif; ?>
				</div>
				<p class="footer-branding__text"><?php echo esc_html( $footer_text ); ?></p>
			</div>
			<nav class="footer-social" aria-label="<?php esc_attr_e( 'Social links', 'sally-theme' ); ?>">
				<?php
				$social_profiles = array(
					'facebook'  => array( 'label' => 'Facebook', 'url' => 'https://www.facebook.com/share/1bAvHwHrnE/?mibextid=wwXIfr' ),
					'instagram' => array( 'label' => 'Instagram', 'url' => 'https://www.instagram.com/sally_bolinger/' ),
				);
				foreach ( $social_profiles as $network => $profile ) :
					$url = sally_theme_sanitize_social_url( get_theme_mod( 'sally_theme_footer_' . $network, $profile['url'] ) );
					if ( '' === $url ) {
						continue;
					}
					?>
					<a href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( $profile['label'] ); ?>" rel="me noopener" target="_blank">
						<?php if ( 'facebook' === $network ) : ?>
							<svg class="footer-social-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M13.5 21v-8h2.7l.4-3h-3.1V8.1c0-.9.3-1.6 1.6-1.6h1.7V3.8c-.3 0-1.4-.1-2.7-.1-2.7 0-4.5 1.7-4.5 4.7V10H7v3h2.6v8h3.9z" /></svg>
						<?php else : ?>
							<svg class="footer-social-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="18" cy="6" r="1" /></svg>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</section>

		<div class="footer-widgets widget-area" aria-label="<?php esc_attr_e( 'Footer widgets', 'sally-theme' ); ?>"><?php dynamic_sidebar( 'sally-theme-footer' ); ?></div>

		<nav class="footer-navigation" aria-label="<?php esc_attr_e( 'Footer menu', 'sally-theme' ); ?>">
			<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'menu_class' => 'footer-page-list', 'fallback_cb' => 'sally_theme_footer_menu_fallback' ) ); ?>
		</nav>

		<div class="footer-meta">
			<p class="footer-copyright"><?php echo esc_html( str_replace( '[year]', gmdate( 'Y' ), get_theme_mod( 'sally_theme_footer_copyright', '© Copyright [year]' ) ) ); ?></p>
			<?php if ( $legal_pages ) : ?>
				<nav class="footer-legal-navigation" aria-label="<?php esc_attr_e( 'Legal information', 'sally-theme' ); ?>">
					<ul>
						<?php foreach ( $legal_pages as $legal_page ) : ?>
							<li><a href="<?php echo esc_url( $legal_page['url'] ); ?>"><?php echo esc_html( $legal_page['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</nav>
			<?php endif; ?>
		</div>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>

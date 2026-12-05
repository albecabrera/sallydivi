<?php
/**
 * Site footer.
 *
 * @package Sally_Theme
 */
?>
</main>
<footer class="site-footer">
	<nav class="site-navigation" aria-label="<?php esc_attr_e( 'Footer menu', 'sally-theme' ); ?>">
		<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'fallback_cb' => false ) ); ?>
	</nav>
	<div class="footer-widgets widget-area" aria-label="<?php esc_attr_e( 'Footer widgets', 'sally-theme' ); ?>">
		<?php dynamic_sidebar( 'sally-theme-footer' ); ?>
	</div>
	<?php
	$footer_text = sally_theme_sanitize_footer_text( get_theme_mod( 'sally_theme_footer_text', '' ) );
	if ( '' === $footer_text ) {
		$footer_text = get_bloginfo( 'name' );
	}
	?>
	<p><?php echo esc_html( $footer_text ); ?></p>
</footer>
<?php wp_footer(); ?>
</body>
</html>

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
	<p><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
</footer>
<?php wp_footer(); ?>
</body>
</html>

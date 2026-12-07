<?php
/**
 * Contact page.
 *
 * @package Sally_Theme
 */
get_header();

if ( have_posts() ) :
	while ( have_posts() ) :
		the_post();
		$portrait_relative = '2026/03/Sally-1.jpeg';
		$upload_dir        = wp_upload_dir();
		$portrait_url      = trailingslashit( $upload_dir['baseurl'] ) . $portrait_relative;
		$portrait_path     = trailingslashit( $upload_dir['basedir'] ) . $portrait_relative;
		$portrait_id       = attachment_url_to_postid( content_url( 'uploads/' . $portrait_relative ) );
		?>
		<article <?php post_class( 'site-contact-page' ); ?> aria-labelledby="site-contact-title">
			<div class="site-contact-card">
				<div class="site-contact-portrait">
					<?php
					if ( $portrait_id ) {
						echo wp_get_attachment_image(
							$portrait_id,
							'large',
							false,
							array(
								'class'    => 'site-contact-portrait-image',
								'alt'      => '',
								'loading'  => 'eager',
								'decoding' => 'async',
							)
						);
					} elseif ( file_exists( $portrait_path ) ) {
						printf(
							'<img class="site-contact-portrait-image" src="%1$s" alt="" loading="eager" decoding="async">',
							esc_url( $portrait_url )
						);
					}
					?>
				</div>
				<div class="site-contact-panel">
					<h1 class="site-contact-title" id="site-contact-title"><?php esc_html_e( 'Kontakt', 'sally-theme' ); ?></h1>
					<div class="site-contact-content">
						<?php the_content(); ?>
					</div>
				</div>
			</div>
		</article>
		<?php
	endwhile;
endif;

get_footer();

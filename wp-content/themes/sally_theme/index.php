<?php
/**
 * Fallback template.
 *
 * @package Sally_Theme
 */
get_header();

if ( have_posts() ) :
	while ( have_posts() ) :
		the_post();
		?>
		<article <?php post_class(); ?>>
			<header>
				<?php if ( is_singular() ) : ?>
					<h1><?php the_title(); ?></h1>
				<?php else : ?>
					<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
				<?php endif; ?>
			</header>
			<?php if ( is_singular() ) { the_content(); } else { the_excerpt(); } ?>
		</article>
		<?php
	endwhile;
	the_posts_pagination();
else :
	?><p><?php esc_html_e( 'Nothing found.', 'sally-theme' ); ?></p><?php
endif;

get_footer();

<?php
/**
 * Fallback template.
 *
 * @package Sally_Theme
 */
get_header();

if ( is_home() ) :
	$posts_page_id = absint( get_option( 'page_for_posts' ) );
	if ( $posts_page_id ) :
		?>
		<header class="archive-header">
			<h1><?php echo esc_html( get_the_title( $posts_page_id ) ); ?></h1>
		</header>
		<?php
	endif;
endif;

if ( have_posts() ) :
	while ( have_posts() ) :
		the_post();
		?>
		<article <?php post_class(); ?>>
			<?php
			$native_heading = is_page( 'home' ) || is_page( array( 'services', 'ueber-uns', 'onlinekurs', 'wechseljahrecoaching' ) )
				&& ( has_block( 'core/heading', get_the_content() ) || preg_match( '/<h1(?:\s|>)/i', get_the_content() ) );
			if ( ! $native_heading ) :
				?>
				<header>
					<?php if ( is_singular() ) : ?>
						<h1><?php the_title(); ?></h1>
					<?php else : ?>
						<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
					<?php endif; ?>
				</header>
			<?php endif; ?>
			<?php if ( is_singular() ) { the_content(); } else { the_excerpt(); } ?>
		</article>
		<?php
	endwhile;
	the_posts_pagination();
else :
	?><p><?php esc_html_e( 'Nothing found.', 'sally-theme' ); ?></p><?php
endif;

get_footer();

<?php
/**
 * Posts index.
 *
 * @package Sally_Theme
 */
get_header();
?>
<div class="site-blog-layout">
	<div class="site-blog-content">
		<?php if ( have_posts() ) : ?>
			<?php while ( have_posts() ) : ?>
				<?php the_post(); ?>
				<article <?php post_class( 'blog-post' ); ?>>
					<?php if ( has_post_thumbnail() ) : ?>
						<a class="blog-post-thumbnail" href="<?php the_permalink(); ?>">
							<?php the_post_thumbnail( 'large' ); ?>
						</a>
					<?php endif; ?>
					<header class="blog-post-header">
						<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
					</header>
					<div class="blog-post-excerpt"><?php the_excerpt(); ?></div>
				</article>
			<?php endwhile; ?>
			<?php the_posts_pagination(); ?>
		<?php else : ?>
			<div class="blog-empty-state">
				<h1><?php esc_html_e( 'Keine Ergebnisse gefunden', 'sally-theme' ); ?></h1>
				<p><?php esc_html_e( 'Die angeforderte Seite konnte nicht gefunden werden. Versuche, deine Suche zu verfeinern, oder nutze die Navigation oben, um den Beitrag zu finden.', 'sally-theme' ); ?></p>
			</div>
		<?php endif; ?>
	</div>

	<aside id="sidebar" class="site-blog-sidebar" aria-label="<?php esc_attr_e( 'Blog-Seitenleiste', 'sally-theme' ); ?>">
		<?php if ( ! dynamic_sidebar( 'sidebar-1' ) ) : ?>
			<?php get_search_form(); ?>

			<section class="widget blog-widget">
				<h2 class="widget-title"><?php esc_html_e( 'Neueste Beiträge', 'sally-theme' ); ?></h2>
				<?php
				$recent_posts = get_posts(
					array(
						'numberposts' => 5,
						'post_status' => 'publish',
						'post_type'   => 'post',
					)
				);
				if ( $recent_posts ) :
					?>
					<ul>
						<?php foreach ( $recent_posts as $recent_post ) : ?>
							<li><a href="<?php echo esc_url( get_permalink( $recent_post ) ); ?>"><?php echo esc_html( get_the_title( $recent_post ) ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>

			<section class="widget blog-widget">
				<h2 class="widget-title"><?php esc_html_e( 'Neueste Kommentare', 'sally-theme' ); ?></h2>
				<?php
				$recent_comments = get_comments(
					array(
						'number' => 5,
						'status' => 'approve',
				)
				);
				if ( $recent_comments ) :
					?>
					<ul>
						<?php foreach ( $recent_comments as $recent_comment ) : ?>
							<?php $comment_post_id = absint( $recent_comment->comment_post_ID ); ?>
							<li><a href="<?php echo esc_url( get_comment_link( $recent_comment ) ); ?>"><?php echo esc_html( get_comment_author( $recent_comment ) ); ?></a> <?php esc_html_e( 'zu', 'sally-theme' ); ?> <a href="<?php echo esc_url( get_permalink( $comment_post_id ) ); ?>"><?php echo esc_html( get_the_title( $comment_post_id ) ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="blog-empty-comments"><?php esc_html_e( 'Es sind keine Kommentare vorhanden.', 'sally-theme' ); ?></p>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</aside>
</div>
<?php
get_footer();

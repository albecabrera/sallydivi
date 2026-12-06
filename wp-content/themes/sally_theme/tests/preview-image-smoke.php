<?php
/**
 * Preview-only responsive content-image regression test.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WP_CLI' ) ) {
	exit( 1 );
}

function sally_theme_preview_image_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

function sally_theme_preview_image_attributes( $html ) {
	$processor = new WP_HTML_Tag_Processor( $html );
	sally_theme_preview_image_assert( $processor->next_tag( 'IMG' ), 'Expected an image tag in filtered content.' );
	return array(
		'src'    => $processor->get_attribute( 'src' ),
		'srcset' => $processor->get_attribute( 'srcset' ),
		'sizes'  => $processor->get_attribute( 'sizes' ),
		'alt'    => $processor->get_attribute( 'alt' ),
		'class'  => $processor->get_attribute( 'class' ),
		'width'  => $processor->get_attribute( 'width' ),
		'height' => $processor->get_attribute( 'height' ),
	);
}

$home = get_page_by_path( 'home' );
sally_theme_preview_image_assert( $home instanceof WP_Post, 'The isolated Preview Home page is missing.' );
$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $home->ID ) );
$GLOBALS['wp_query']->the_post();
$home_attachment = attachment_url_to_postid( content_url( 'uploads/2026/04/IMG_7069-e1772315590536-300x300-1.jpg' ) );
$home_media_attachment = attachment_url_to_postid( content_url( 'uploads/2026/02/IMG_7069-e1772315590536.jpg' ) );
sally_theme_preview_image_assert( $home_attachment > 0 && $home_media_attachment > 0 && $home_media_attachment !== $home_attachment, 'The fixture must cover a source URL whose existing attachment class references a duplicate media item.' );
$home_html = '<figure><img class="wp-image-' . absint( $home_media_attachment ) . '" src="http://localhost/sallydivi/wp-content/uploads/2026/04/IMG_7069-e1772315590536-300x300-1.jpg" width="358" height="358" alt="" /></figure>';
$home_image = sally_theme_preview_image_attributes( apply_filters( 'the_content', $home_html ) );
sally_theme_preview_image_assert( $home_attachment > 0, 'The local Preview copy of the Home image is missing from the media library.' );
sally_theme_preview_image_assert( $home_image['src'] === wp_get_attachment_url( $home_attachment ), 'The source-host Home image was not rewritten to the local Preview URL.' );
sally_theme_preview_image_assert( false === strpos( $home_image['src'] . $home_image['srcset'], 'localhost/sallydivi' ), 'A source-site URL remains in Home image output.' );
sally_theme_preview_image_assert( false !== strpos( (string) $home_image['class'], 'wp-image-' . $home_media_attachment ), 'The Home image lost its existing media attachment class.' );
sally_theme_preview_image_assert( 'Porträt von Sally Bolinger' === $home_image['alt'], 'The Home image did not inherit its saved editorial alt text.' );
sally_theme_preview_image_assert( ! empty( $home_image['srcset'] ) && '300' === (string) $home_image['width'] && '300' === (string) $home_image['height'], 'The Home image lacks responsive sources or correct intrinsic dimensions.' );

$offer = get_page_by_path( 'wechseljahrecoaching' );
sally_theme_preview_image_assert( $offer instanceof WP_Post, 'The isolated Preview coaching page is missing.' );
$offer_attachment = attachment_url_to_postid( content_url( 'uploads/2026/03/Sally-1.jpeg' ) );
sally_theme_preview_image_assert( $offer_attachment > 0, 'The local Preview coaching image attachment is missing.' );
$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $offer->ID ) );
$GLOBALS['wp_query']->the_post();
$offer_html = '<figure><img class="wp-image-' . absint( $offer_attachment ) . '" src="http://localhost/sallydivi/wp-content/uploads/2026/03/Sally-1-204x300.jpeg" width="204" height="300" alt="" /></figure>';
$offer_image = sally_theme_preview_image_attributes( apply_filters( 'the_content', $offer_html ) );
sally_theme_preview_image_assert( $offer_image['src'] === content_url( 'uploads/2026/03/Sally-1-204x300.jpeg' ), 'A retained source-host image variant was not localized when its file exists in Preview.' );
sally_theme_preview_image_assert( false === strpos( $offer_image['src'] . $offer_image['srcset'], 'localhost/sallydivi' ), 'A source-site coaching image URL remains in rendered attributes.' );
sally_theme_preview_image_assert( ! empty( $offer_image['srcset'] ) && false !== strpos( (string) $offer_image['sizes'], '500px' ), 'The coaching image lacks responsive candidates or measured slot sizes.' );

$about = get_page_by_path( 'ueber-uns' );
sally_theme_preview_image_assert( $about instanceof WP_Post, 'The isolated Preview About page is missing.' );
$about_attachment = attachment_url_to_postid( content_url( 'uploads/2026/03/2-copy.png' ) );
sally_theme_preview_image_assert( $about_attachment > 0, 'The local Preview copy of the About image is missing from the media library.' );
$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $about->ID ) );
$GLOBALS['wp_query']->the_post();
$about_html = '<figure><img class="wp-image-' . absint( $about_attachment ) . '" src="' . esc_url( content_url( 'uploads/2026/03/2-copy.png' ) ) . '" width="940" height="788" alt="" /></figure>';
$about_image = sally_theme_preview_image_attributes( apply_filters( 'the_content', $about_html ) );
sally_theme_preview_image_assert( false !== strpos( (string) $about_image['sizes'], '27vw' ), 'The About card image sizes do not match its measured responsive slot.' );
sally_theme_preview_image_assert( false === strpos( (string) $about_image['sizes'], '940px' ), 'The About card image still advertises its full source width as the rendered slot.' );
sally_theme_preview_image_assert( 'Sally Bolinger begleitet Frauen in den Wechseljahren' === $about_image['alt'], 'The About image did not inherit its saved editorial alt text.' );
sally_theme_preview_image_assert( ! empty( $about_image['srcset'] ), 'The About image lacks responsive source candidates.' );

wp_reset_postdata();
WP_CLI::success( 'Preview content images use local attachments, saved alt text, intrinsic dimensions and responsive source sizes.' );

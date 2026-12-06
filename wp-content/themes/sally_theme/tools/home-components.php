<?php
/**
 * Read-only, partial native-block draft support for the published Home page.
 *
 * Unsupported Divi interactions are reported; this helper never updates posts,
 * metadata, counters, files, or sends mail.
 *
 * @package Sally_Theme
 */

const SALLY_HOME_PAGE_ID = 987550602;

if ( ! function_exists( 'sally_simple_contact_plan' ) ) { require_once __DIR__ . '/migrate-simple-contact.php'; }

function sally_home_error( $message, $code, $path, &$errors ) {
	$errors[] = array( 'path' => $path, 'code' => $code, 'message' => $message );
}

function sally_home_value( $block, $key, $default = null ) {
	return $block['attrs'][ $key ]['innerContent']['desktop']['value'] ?? $default;
}

function sally_home_leaf( $name, $attrs, $html ) {
	return array( 'blockName' => $name, 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
}

function sally_home_html_urls_safe( $html ) {
	if ( ! preg_match_all( '/\b(?:href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $matches, PREG_SET_ORDER ) ) { return true; }
	foreach ( $matches as $match ) {
		$url = '' !== $match[1] ? $match[1] : $match[2];
		$decoded = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
		$normalized = preg_replace( '/[\\x00-\\x20]+/', '', rawurldecode( $decoded ) );
		if ( preg_match( '/^(?:javascript|data|vbscript):/i', $normalized ) || ! sally_home_safe_url( $decoded ) ) { return false; }
	}
	return true;
}

function sally_home_safe_html( $html ) {
	if ( ! is_string( $html ) || preg_match( '/<\s*(script|style|iframe|object|embed)\b/i', (string) $html ) || preg_match( '/\[(?!data-|--|&|calc\()[a-z][a-z0-9_-]*(?:\s+[^\]]*)?\]/i', (string) $html ) || ! sally_home_html_urls_safe( $html ) ) { return false; }
	$allowed = array(
		'a' => array( 'href' => true, 'title' => true, 'target' => true, 'rel' => true, 'class' => true ),
		'article' => array( 'class' => true, 'dir' => true, 'tabindex' => true, 'data-turn-id' => true, 'data-testid' => true, 'data-scroll-anchor' => true, 'data-turn' => true, 'data-message-author-role' => true, 'data-message-id' => true, 'data-message-model-slug' => true, 'data-start' => true, 'data-end' => true, 'data-is-last-node' => true, 'data-is-only-node' => true ),
		'br' => array(), 'div' => array( 'class' => true, 'role' => true, 'aria-label' => true, 'dir' => true, 'tabindex' => true ), 'em' => array(), 'figure' => array( 'class' => true ),
		'img' => array( 'src' => true, 'alt' => true, 'class' => true, 'width' => true, 'height' => true ),
		'h1' => array( 'class' => true, 'style' => true, 'data-start' => true, 'data-end' => true, 'data-section-id' => true ), 'h2' => array( 'class' => true, 'style' => true, 'data-start' => true, 'data-end' => true ), 'h3' => array( 'class' => true, 'style' => true, 'data-start' => true, 'data-end' => true, 'data-section-id' => true ), 'h4' => array( 'class' => true, 'style' => true ), 'h5' => array( 'class' => true, 'style' => true ), 'h6' => array( 'class' => true, 'style' => true ),
		'p' => array( 'class' => true, 'style' => true, 'data-start' => true, 'data-end' => true, 'data-is-last-node' => true, 'data-is-only-node' => true ), 'span' => array( 'class' => true, 'style' => true ), 'strong' => array(),
		'svg' => array( 'xmlns' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true, 'focusable' => true ),
		'rect' => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ), 'polyline' => array( 'points' => true ),
	);
	$clean = wp_kses( $html, $allowed );
	return $clean === '' && '' !== trim( $html ) ? false : $clean;
}

function sally_home_safe_url( $url ) {
	return is_string( $url ) && '' !== $url && esc_url_raw( $url ) === $url;
}

function sally_home_instagram_url_safe( $url ) {
	if ( ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url ) { return false; }
	$parts = wp_parse_url( $url );
	return is_array( $parts ) && 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) && 'www.instagram.com' === strtolower( (string) ( $parts['host'] ?? '' ) ) && ! isset( $parts['port'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['fragment'] ) && (bool) preg_match( '#^/(?:p|reel|tv)/[A-Za-z0-9._-]+/?$#', (string) ( $parts['path'] ?? '' ) );
}

function sally_home_instagram_profile_url_safe( $url ) {
	if ( ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url ) { return false; }
	$parts = wp_parse_url( $url );
	return is_array( $parts ) && 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) && 'www.instagram.com' === strtolower( (string) ( $parts['host'] ?? '' ) ) && ! isset( $parts['port'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['query'] ) && ! isset( $parts['fragment'] ) && (bool) preg_match( '#^/[A-Za-z0-9._]+/?$#', (string) ( $parts['path'] ?? '' ) );
}

function sally_home_instagram_group( $class, $children ) {
	$escaped_class = esc_attr( $class );
	return array( 'blockName' => 'core/group', 'attrs' => array( 'className' => $class ), 'innerBlocks' => $children, 'innerHTML' => '<div class="wp-block-group ' . $escaped_class . '"></div>', 'innerContent' => array_merge( array( '<div class="wp-block-group ' . $escaped_class . '">' ), array_fill( 0, count( $children ), null ), array( '</div>' ) ) );
}

function sally_home_add_group_class( $group, $extra_class ) {
	if ( ! is_array( $group ) || 'core/group' !== ( $group['blockName'] ?? '' ) || ! isset( $group['attrs']['className'] ) ) { return $group; }
	$existing = (string) $group['attrs']['className']; $updated = trim( $existing . ' ' . $extra_class ); $old_html = 'class="wp-block-group ' . esc_attr( $existing ) . '"'; $new_html = 'class="wp-block-group ' . esc_attr( $updated ) . '"';
	$group['attrs']['className'] = $updated; $group['innerHTML'] = str_replace( $old_html, $new_html, $group['innerHTML'] );
	foreach ( $group['innerContent'] as $index => $fragment ) { if ( is_string( $fragment ) ) { $group['innerContent'][ $index ] = str_replace( $old_html, $new_html, $fragment ); } }
	return $group;
}

function sally_home_instagram_follow_block( $url ) {
	if ( ! sally_home_instagram_profile_url_safe( $url ) ) { return null; }
	$link = '<div class="wp-block-button sally-home-instagram-follow"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '">Auf Instagram folgen</a></div>';
	return sally_home_leaf( 'core/button', array( 'url' => $url, 'className' => 'sally-home-instagram-follow' ), $link );
}

function sally_home_instagram_feed_blocks( $configured, $profile_url = null ) {
	if ( ! is_array( $configured ) || 4 !== count( $configured ) ) { return array( 'available' => false, 'cards' => array(), 'blocks' => array( sally_home_leaf( 'core/paragraph', array( 'className' => 'sally-home-instagram-missing' ), '<p class="sally-home-instagram-missing">Instagram-Feed derzeit nicht verfügbar: Lokale Daten fehlen oder sind ungültig.</p>' ) ), 'message' => 'Instagram-Feed derzeit nicht verfügbar: Lokale Daten fehlen oder sind ungültig.' ); }
	$urls = array_values( $configured );
	foreach ( $urls as $url ) { if ( ! is_string( $url ) || ! sally_home_instagram_url_safe( $url ) ) { return sally_home_instagram_feed_blocks( array() ); } }
	if ( count( array_unique( $urls ) ) !== 4 ) { return sally_home_instagram_feed_blocks( array() ); }
	if ( null === $profile_url && function_exists( 'get_theme_mod' ) ) { $profile_url = get_theme_mod( 'sally_theme_footer_instagram', 'https://www.instagram.com/sally_bolinger/' ); }
	$cards = array();
	foreach ( $urls as $url ) {
		$link = '<div class="wp-block-button sally-home-instagram-card-link"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '"><span class="sally-home-instagram-icon" aria-hidden="true">◎</span><span>Beitrag ansehen</span></a></div>';
		$cards[] = sally_home_instagram_group( 'sally-home-instagram-card', array( sally_home_leaf( 'core/button', array( 'url' => $url, 'className' => 'sally-home-instagram-card-link' ), $link ) ) );
	}
	$blocks = array( sally_home_instagram_group( 'sally-home-instagram-grid', $cards ) ); $follow = sally_home_instagram_follow_block( $profile_url ); if ( $follow ) { $blocks[] = $follow; }
	return array( 'available' => true, 'cards' => $cards, 'blocks' => $blocks, 'message' => '' );
}

function sally_home_block_contains_text( $block, $text ) {
	if ( ! is_array( $block ) ) { return false; }
	if ( false !== strpos( wp_strip_all_tags( (string) ( $block['innerHTML'] ?? '' ) ), $text ) ) { return true; }
	foreach ( (array) ( $block['innerBlocks'] ?? array() ) as $child ) { if ( sally_home_block_contains_text( $child, $text ) ) { return true; } }
	return false;
}

function sally_home_insert_instagram_feed( &$blocks, $feed ) {
	foreach ( $blocks as &$block ) {
		$class = (string) ( $block['attrs']['className'] ?? '' );
		if ( 'core/group' === ( $block['blockName'] ?? '' ) && false !== strpos( ' ' . $class . ' ', ' sally-divi-section ' ) && sally_home_block_contains_text( $block, 'Meine letzt' ) ) {
			$block['innerBlocks'][] = sally_home_instagram_group( 'sally-home-instagram-feed', $feed['blocks'] );
			$closing = array_pop( $block['innerContent'] );
			$block['innerContent'][] = null;
			$block['innerContent'][] = $closing;
			return true;
		}
		if ( ! empty( $block['innerBlocks'] ) && sally_home_insert_instagram_feed( $block['innerBlocks'], $feed ) ) { return true; }
	}
	return false;
}

function sally_home_warning( &$warnings, $path, $code, $message = '' ) {
	$item = array( 'path' => $path, 'code' => $code );
	if ( '' !== $message ) { $item['message'] = $message; }
	$warnings[] = $item;
}

function sally_home_image( $value, $path, &$warnings, &$errors ) {
	if ( ! is_array( $value ) ) { sally_home_error( 'Home image data is malformed.', 'sally_home_malformed', $path, $errors ); return null; }
	$url = $value['src'] ?? $value['url'] ?? '';
	if ( '' === $url ) { sally_home_warning( $warnings, $path, 'sally_home_empty_image_omitted' ); return null; }
	if ( ! sally_home_safe_url( $url ) || ( isset( $value['src'], $value['url'] ) && $value['src'] !== $value['url'] ) ) { sally_home_error( 'Home image URL cannot be preserved safely.', 'sally_home_unsafe_url', $path, $errors ); return null; }
	$alt = isset( $value['alt'] ) && is_string( $value['alt'] ) ? $value['alt'] : '';
	$id = isset( $value['id'] ) ? absint( $value['id'] ) : 0;
	$attrs = array( 'sizeSlug' => 'full' ); if ( $id ) { $attrs['id'] = $id; }
	$html = '<figure class="wp-block-image size-full"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/></figure>';
	return sally_home_leaf( 'core/image', $attrs, $html );
}

function sally_home_localize_url( $url ) {
	if ( ! is_string( $url ) ) { return $url; }
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || 'http' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || 'localhost' !== strtolower( (string) ( $parts['host'] ?? '' ) ) || isset( $parts['port'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) { return $url; }
	$source_prefix = '/sallydivi'; $source_path = (string) ( $parts['path'] ?? '/' );
	if ( $source_path !== $source_prefix && 0 !== strpos( $source_path, $source_prefix . '/' ) ) { return $url; }
	$path = substr( $source_path, strlen( $source_prefix ) ); if ( '' === $path ) { $path = '/'; }
	$mapped = home_url( $path ); if ( isset( $parts['query'] ) ) { $mapped .= '?' . $parts['query']; } if ( isset( $parts['fragment'] ) ) { $mapped .= '#' . $parts['fragment']; }
	return $mapped;
}

function sally_home_button( $value, $path, &$warnings, &$errors ) {
	if ( ! is_array( $value ) || ! isset( $value['text'] ) || ! is_string( $value['text'] ) ) { sally_home_error( 'Home button is malformed.', 'sally_home_malformed', $path, $errors ); return null; }
	$url = $value['linkUrl'] ?? $value['url'] ?? ''; $url = sally_home_localize_url( $url );
	if ( '' === $url ) { sally_home_warning( $warnings, $path, 'sally_home_button_no_destination' ); return sally_home_leaf( 'core/paragraph', array( 'className' => 'sally-home-no-destination-cta' ), '<p class="sally-home-no-destination-cta">' . esc_html( sally_services_decode_divi_text( $value['text'] ) ) . '</p>' ); }
	if ( ! sally_home_safe_url( $url ) || ( isset( $value['linkUrl'], $value['url'] ) && $value['linkUrl'] !== $value['url'] ) ) { sally_home_error( 'Home button URL cannot be preserved safely.', 'sally_home_unsafe_button', $path, $errors ); return null; }
	$target = $value['linkTarget'] ?? $value['target'] ?? '';
	if ( ! is_string( $target ) || ! in_array( $target, array( '', 'off', 'on', '_self', '_blank' ), true ) ) { sally_home_error( 'Home button target cannot be preserved safely.', 'sally_home_unsafe_button', $path, $errors ); return null; }
	$target = in_array( $target, array( 'on', '_blank' ), true ) ? '_blank' : '';
	$rel = $value['rel'] ?? ''; if ( ! is_string( $rel ) ) { sally_home_error( 'Home button rel cannot be preserved safely.', 'sally_home_unsafe_button', $path, $errors ); return null; }
	$attrs = array( 'url' => $url ); if ( $target ) { $attrs['linkTarget'] = $target; } if ( '' !== $rel ) { $attrs['rel'] = $rel; }
	$extra = $target ? ' target="_blank"' : ''; if ( '' !== $rel ) { $extra .= ' rel="' . esc_attr( $rel ) . '"'; }
	$text = sally_services_decode_divi_text( $value['text'] );
	$html = '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '"' . $extra . '>' . esc_html( $text ) . '</a></div>';
	return sally_home_leaf( 'core/button', $attrs, $html );
}

function sally_home_slider_group( $children, $class ) {
	$group = sally_services_group( 'divi/section', array(), $children );
	if ( is_wp_error( $group ) ) { return $group; }
	$base = 'sally-divi-section';
	$full = $base . ' ' . $class;
	$group['attrs']['className'] = $full;
	$group['innerHTML'] = str_replace( $base, $full, $group['innerHTML'] );
	$group['innerContent'][0] = str_replace( $base, $full, $group['innerContent'][0] );
	return $group;
}

function sally_home_column_background( $block, $path, &$warnings, &$errors ) {
	$value = $block['attrs']['module']['decoration']['background']['desktop']['value']['image']['url'] ?? '';
	if ( '' === $value ) { return null; }
	return sally_home_image( array( 'src' => $value, 'alt' => '' ), $path . '.attrs.module.decoration.background.desktop.value.image.url', $warnings, $errors );
}

function sally_home_slide( $block, $path, &$warnings, &$errors ) {
	$content = sally_home_value( $block, 'content', '' );
	$children = array();
	if ( is_string( $content ) && '' !== trim( $content ) ) {
		$safe_content = sally_home_safe_html( $content );
		if ( false === $safe_content ) { sally_home_error( 'Home slider content contains unsafe HTML or a shortcode.', 'sally_home_unsafe_html', $path . '.attrs.content.innerContent.desktop.value', $errors ); }
		else { $children[] = sally_home_leaf( 'core/freeform', array(), $safe_content ); }
	}
	$image = sally_home_image( sally_home_value( $block, 'image', array() ), $path . '.attrs.image.innerContent.desktop.value', $warnings, $errors ); if ( $image ) { $children[] = $image; }
	$button = sally_home_button( sally_home_value( $block, 'button', array() ), $path . '.attrs.button.innerContent.desktop.value', $warnings, $errors ); if ( $button ) { $children[] = $button; }
	return sally_home_slider_group( $children, 'sally-home-slide' );
}

function sally_home_blurb( $block, &$warnings, $path, &$errors ) {
	$children = array(); $image = sally_about_value( $block, 'imageIcon' );
	if ( is_array( $image ) && isset( $image['icon'] ) ) { $icon = $image['icon']; if ( ! is_array( $icon ) || '&#x4e;' !== ( $icon['unicode'] ?? '' ) || 'divi' !== ( $icon['type'] ?? '' ) || '400' !== (string) ( $icon['weight'] ?? '' ) ) { sally_home_error( 'Unknown Home blurb icon cannot be preserved safely.', 'sally_home_unsupported_blurb_icon', $path, $errors ); return null; } $children[] = sally_home_leaf( 'core/paragraph', array(), '<p><span class="sally-home-check" aria-hidden="true">✓</span></p>' ); } elseif ( is_array( $image ) && isset( $image['src'] ) ) { $converted = sally_about_image( $image, $path . '.attrs.imageIcon.innerContent.desktop.value' ); if ( is_wp_error( $converted ) ) { sally_home_error( $converted->get_error_message(), $converted->get_error_code(), $path, $errors ); return null; } $children[] = $converted; }
	$title = sally_about_value( $block, 'title' ); $title = is_array( $title ) ? ( $title['text'] ?? null ) : $title; $title = sally_about_text( $title, $path . '.attrs.title.innerContent.desktop.value' ); if ( is_wp_error( $title ) ) { sally_home_error( $title->get_error_message(), $title->get_error_code(), $path, $errors ); return null; } if ( '' !== $title ) { $children[] = sally_about_leaf( 'core/heading', array( 'level' => 3 ), '<h3>' . esc_html( $title ) . '</h3>' ); }
	$content = sally_about_value( $block, 'content' ); if ( is_string( $content ) && '' !== $content ) { $content = sally_about_html( sally_services_decode_divi_text( $content ), $path . '.attrs.content.innerContent.desktop.value' ); if ( is_wp_error( $content ) ) { sally_home_error( $content->get_error_message(), $content->get_error_code(), $path, $errors ); return null; } $children[] = sally_about_leaf( 'core/freeform', array(), $content ); }
	sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.imageIcon.innerContent.desktop.value', $path . '.attrs.title.innerContent.desktop.value', $path . '.attrs.content.innerContent.desktop.value' ) ); return sally_services_group( 'divi/column-inner', array(), $children );
}

function sally_home_icon_arrow( $block, $path, &$warnings, &$errors ) {
	$icon = sally_about_value( $block, 'icon' );
	if ( ! is_array( $icon ) || '&#x35;' !== ( $icon['unicode'] ?? '' ) || 'divi' !== ( $icon['type'] ?? '' ) || '400' !== (string) ( $icon['weight'] ?? '' ) ) { sally_home_error( 'Unknown Home icon cannot be preserved safely.', 'sally_home_unsupported_icon', $path, $errors ); return null; }
	$url = sally_home_localize_url( $icon['url'] ?? '' ); if ( ! sally_home_safe_url( $url ) ) { sally_home_error( 'Home icon URL cannot be preserved safely.', 'sally_home_unsafe_icon_url', $path . '.attrs.icon.innerContent.desktop.value.url', $errors ); return null; }
	$target = $icon['target'] ?? ''; if ( ! is_string( $target ) || ! in_array( $target, array( '', 'off', '_self', 'on', '_blank' ), true ) ) { sally_home_error( 'Home icon target cannot be preserved safely.', 'sally_home_unsafe_icon_target', $path, $errors ); return null; }
	$target = in_array( $target, array( 'on', '_blank' ), true ) ? '_blank' : ''; $attrs = array( 'url' => $url, 'className' => 'sally-home-arrow' ); if ( $target ) { $attrs['linkTarget'] = $target; }
	$extra = $target ? ' target="_blank"' : ''; $html = '<div class="wp-block-button sally-home-arrow"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '" aria-label="Weiter"' . $extra . '>→</a></div>';
	return sally_home_leaf( 'core/button', $attrs, $html );
}

function sally_home_convert( $blocks, &$warnings, &$errors, $path = 'content', $form_map = array() ) {
	if ( ! is_array( $blocks ) ) { sally_home_error( 'Home content is malformed.', 'sally_home_malformed', $path, $errors ); return array(); }
	$out = array();
	foreach ( $blocks as $index => $block ) {
		$p = $path . '.blocks.' . $index; $name = is_array( $block ) ? ( $block['blockName'] ?? '' ) : '';
		if ( ! is_array( $block ) || ! isset( $block['blockName'], $block['attrs'], $block['innerBlocks'] ) ) { sally_home_error( 'Home content is malformed.', 'sally_home_malformed', $p, $errors ); continue; }
		if ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) { $ok = sally_services_draft_inner_content_ok( $block, $warnings, $p ); if ( is_wp_error( $ok ) ) { sally_home_error( $ok->get_error_message(), $ok->get_error_code(), $p, $errors ); continue; } }
		if ( in_array( $name, array( 'divi/placeholder', 'divi/section', 'divi/row', 'divi/column', 'divi/row-inner', 'divi/column-inner' ), true ) ) {
			$children = sally_home_convert( $block['innerBlocks'], $warnings, $errors, $p, $form_map );
			if ( 'divi/column' === $name ) { $background = sally_home_column_background( $block, $p, $warnings, $errors ); if ( $background ) { array_unshift( $children, $background ); } }
			$group = sally_services_group( $name, array(), $children ); if ( ! is_wp_error( $group ) ) { $out[] = $group; }
		} elseif ( 'divi/fullwidth-slider' === $name || 'divi/slider' === $name ) {
			$slides = array(); foreach ( $block['innerBlocks'] as $slide_index => $slide ) { if ( 'divi/slide' === ( $slide['blockName'] ?? '' ) ) { $converted = sally_home_slide( $slide, $p . '.innerBlocks.' . $slide_index, $warnings, $errors ); if ( $converted ) { $slides[] = $converted; } } else { sally_home_error( 'Unsupported slider child cannot be preserved.', 'sally_home_unsupported_slider_child', $p . '.innerBlocks.' . $slide_index, $errors ); } }
			if ( $slides ) { $out[] = sally_home_slider_group( $slides, 'sally-home-slider' ); }
			sally_home_warning( $warnings, $p, 'sally_home_slider_behavior_approximate', 'Editable slides receive accessible manual navigation; original Divi timing and transitions remain unverified.' );
		} elseif ( 'divi/text' === $name ) {
			$value = sally_home_value( $block, 'content' ); if ( ! is_string( $value ) || ! empty( $block['innerBlocks'] ) ) { sally_home_error( 'Home text module is malformed.', 'sally_home_malformed', $p, $errors ); continue; }
			$value = sally_services_decode_divi_text( $value ); $safe_value = sally_home_safe_html( $value ); if ( false === $safe_value ) { sally_home_error( 'Home text contains unsafe HTML or a shortcode.', 'sally_home_unsafe_html', $p, $errors ); continue; }
			sally_services_draft_collect_attrs( $block['attrs'], $p . '.attrs', $warnings, array( $p . '.attrs.content.innerContent.desktop.value' ) ); $out[] = sally_home_leaf( 'core/freeform', array(), $safe_value );
		} elseif ( 'divi/heading' === $name ) { $item = sally_about_heading( $block, $warnings, $p ); if ( is_wp_error( $item ) ) { sally_home_error( $item->get_error_message(), $item->get_error_code(), $p, $errors ); } else { $out[] = $item; }
		} elseif ( 'divi/image' === $name ) { $item = sally_home_image( sally_home_value( $block, 'image', array() ), $p . '.attrs.image.innerContent.desktop.value', $warnings, $errors ); if ( $item ) { $out[] = $item; }
		} elseif ( 'divi/button' === $name ) { $item = sally_home_button( sally_home_value( $block, 'button', array() ), $p . '.attrs.button.innerContent.desktop.value', $warnings, $errors ); if ( $item ) { $out[] = $item; }
		} elseif ( 'divi/blurb' === $name ) { $item = sally_home_blurb( $block, $warnings, $p, $errors ); if ( $item ) { $out[] = $item; }
		} elseif ( 'divi/number-counter' === $name ) { $item = sally_about_number( $block, $warnings, $p ); if ( is_wp_error( $item ) ) { sally_home_error( $item->get_error_message(), $item->get_error_code(), $p, $errors ); } else { $out[] = sally_home_add_group_class( $item, 'sally-home-counter' ); }
		} elseif ( 'divi/icon' === $name ) { $item = sally_home_icon_arrow( $block, $p, $warnings, $errors ); if ( $item ) { $out[] = $item; }
		} elseif ( 'divi/code' === $name ) { $html = sally_home_value( $block, 'content', '' ); $safe_html = sally_home_safe_html( $html ); if ( false === $safe_html ) { sally_home_error( 'Home code module contains unsafe HTML or a shortcode.', 'sally_home_unsafe_html', $p, $errors ); } else { sally_home_warning( $warnings, $p, 'sally_home_code_partial', 'Safe HTML is preserved as editable HTML; scripts, shortcodes and unsafe markup are not.' ); $out[] = sally_home_leaf( 'core/html', array(), $safe_html ); }
		} elseif ( 'divi/contact-form' === $name ) { $plan = sally_simple_contact_plan( $block, SALLY_HOME_PAGE_ID ); if ( is_wp_error( $plan ) ) { $code = 'sally_simple_contact_unsupported_rule' === $plan->get_error_code() ? 'sally_home_unsupported_conditional_attributes' : 'sally_home_unsupported_contact_form'; sally_home_error( 'Home WPForms mapping cannot preserve the source form safely: ' . $plan->get_error_message(), $code, $p, $errors ); } else { $hash = $plan['source_hash']; $form_id = $form_map[ $hash ] ?? 0; if ( ! is_int( $form_id ) || $form_id < 1 ) { sally_home_error( 'No unique clone WPForms form matches the Home source hash.', 'sally_home_form_mapping_missing', $p, $errors ); } else { $source_title = sally_home_value( $block, 'title', '' ); $empty_source_title = is_string( $source_title ) && '' === $source_title; if ( $empty_source_title ) { $out[] = sally_home_leaf( 'core/heading', array( 'level' => 2 ), '<h2>Kontakt</h2>' ); } $title_attribute = $empty_source_title ? 'false' : 'true'; $shortcode = '[wpforms id="' . (int) $form_id . '" title="' . $title_attribute . '" description="false"]'; $out[] = sally_home_leaf( 'core/shortcode', array( 'text' => $shortcode ), $shortcode ); } }
		} elseif ( 'divi/contact-field' === $name ) { sally_home_error( 'Home contact field appeared outside its source form and cannot be preserved safely.', 'sally_home_unsupported_contact_form', $p, $errors );
		} elseif ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) { sally_home_error( 'Unsupported Home Divi module: ' . $name, 'sally_home_unsupported_module', $p, $errors );
		} else { $out[] = $block; }
	}
	return $out;
}

function sally_home_manifest( $blocks, &$text, &$links ) {
	foreach ( $blocks as $block ) { $name = $block['blockName'] ?? ''; $value = function ( $key, $default = null ) use ( $block ) { return sally_home_value( $block, $key, $default ); };
		if ( in_array( $name, array( 'divi/text', 'divi/slide' ), true ) ) { $v = $value( 'content', '' ); if ( is_string( $v ) ) { $text[] = sally_services_decode_divi_text( wp_strip_all_tags( $v ) ); } }
		if ( 'divi/heading' === $name ) { $v = $value( 'title', '' ); if ( is_string( $v ) ) { $text[] = sally_services_decode_divi_text( wp_strip_all_tags( $v ) ); } }
		if ( 'divi/number-counter' === $name ) { foreach ( array( 'title', 'number' ) as $k ) { $v = $value( $k, '' ); if ( is_string( $v ) ) { $text[] = sally_services_decode_divi_text( wp_strip_all_tags( $v ) ); } } }
		if ( in_array( $name, array( 'divi/button', 'divi/blurb' ), true ) ) { $v = $value( 'button', null ); if ( is_array( $v ) && isset( $v['text'] ) ) { $text[] = sally_services_decode_divi_text( (string) $v['text'] ); foreach ( array( 'linkUrl', 'url' ) as $key ) { if ( isset( $v[ $key ] ) && sally_home_safe_url( $v[ $key ] ) ) { $links[] = $v[ $key ]; break; } } } $v = $value( 'title', null ); if ( is_array( $v ) ) { $v = $v['text'] ?? ''; } if ( is_string( $v ) ) { $text[] = sally_services_decode_divi_text( wp_strip_all_tags( $v ) ); } $v = $value( 'content', '' ); if ( is_string( $v ) ) { $text[] = sally_services_decode_divi_text( wp_strip_all_tags( $v ) ); } }
		if ( in_array( $name, array( 'divi/image', 'divi/blurb' ), true ) ) { $v = $value( 'image', null ); if ( ! is_array( $v ) ) { $v = $value( 'imageIcon', null ); } if ( is_array( $v ) ) { $url = $v['src'] ?? $v['url'] ?? ''; if ( sally_home_safe_url( $url ) ) { $links[] = $url; } } }
		if ( 'divi/contact-form' === $name ) { $v = $value( 'button', array() ); if ( is_array( $v ) && isset( $v['text'] ) ) { $text[] = (string) $v['text']; } }
		if ( 'divi/contact-field' === $name ) { $v = $value( 'fieldItem', '' ); if ( is_string( $v ) ) { $text[] = $v; } }
		if ( ! empty( $block['innerBlocks'] ) ) { sally_home_manifest( $block['innerBlocks'], $text, $links ); }
	}
}

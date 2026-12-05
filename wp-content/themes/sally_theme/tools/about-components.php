<?php
/**
 * Read-only native block draft support for the published Über mich page.
 *
 * @package Sally_Theme
 */

const SALLY_ABOUT_PAGE_ID = 987550606;

function sally_about_error( $message, $code, $path = '' ) {
	return new WP_Error( $code, $message, array( 'path' => $path ) );
}

function sally_about_value( $block, $key, $default = null ) {
	return $block['attrs'][ $key ]['innerContent']['desktop']['value'] ?? $default;
}

function sally_about_button_url_safe( $url ) {
	return is_string( $url ) && '' !== $url && esc_url_raw( $url ) === $url;
}

function sally_about_text( $value, $path ) {
	if ( ! is_string( $value ) ) { return sally_about_error( 'About module text is not a string.', 'sally_about_malformed', $path ); }
	return sally_services_decode_divi_text( $value );
}

function sally_about_collect( $value, $path, &$warnings, $preserved ) {
	if ( in_array( $path, $preserved, true ) ) { return; }
	if ( is_array( $value ) ) { foreach ( $value as $key => $child ) { sally_about_collect( $child, $path . '.' . $key, $warnings, $preserved ); } return; }
	sally_services_draft_warning( $warnings, $path );
}

function sally_about_code_empty( $block ) {
	if ( array_keys( $block['attrs'] ) !== array( 'builderVersion' ) || ! is_string( $block['attrs']['builderVersion'] ?? null ) || ! empty( $block['innerBlocks'] ) ) { return false; }
	foreach ( $block['innerContent'] as $fragment ) { if ( null !== $fragment && '' !== trim( (string) $fragment ) ) { return false; } }
	return true;
}

function sally_about_html( $html, $path ) {
	if ( ! is_string( $html ) || wp_kses_post( $html ) !== $html ) { return sally_about_error( 'About module contains unsafe HTML.', 'sally_about_unsafe_html', $path ); }
	return $html;
}

function sally_about_leaf( $name, $attrs, $html, $tag = 'div' ) {
	return array( 'blockName' => $name, 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
}

function sally_about_heading( $block, &$warnings, $path ) {
	$title = sally_about_text( sally_about_value( $block, 'title' ), $path . '.attrs.title.innerContent.desktop.value' );
	if ( is_wp_error( $title ) ) { return $title; }
	$level = $block['attrs']['title']['decoration']['font']['font']['desktop']['value']['headingLevel'] ?? 'h2';
	if ( ! in_array( $level, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) { return sally_about_error( 'About heading level is unsupported.', 'sally_about_unsafe_heading', $path ); }
	sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.title.innerContent.desktop.value', $path . '.attrs.title.decoration.font.font.desktop.value.headingLevel' ) );
	$n = (int) substr( $level, 1 );
	return sally_about_leaf( 'core/heading', array( 'level' => $n ), '<' . $level . '>' . esc_html( $title ) . '</' . $level . '>' );
}

function sally_about_text_block( $block, &$warnings, $path ) {
	$value = sally_about_value( $block, 'content' );
	if ( ! is_string( $value ) || ! empty( $block['innerBlocks'] ) ) { return sally_about_error( 'About text module is malformed.', 'sally_about_malformed', $path ); }
	$value = sally_about_html( sally_services_decode_divi_text( $value ), $path . '.attrs.content.innerContent.desktop.value' );
	if ( is_wp_error( $value ) ) { return $value; }
	sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.content.innerContent.desktop.value' ) );
	return sally_about_leaf( 'core/freeform', array(), $value, 'div' );
}

function sally_about_image( $value, $path ) {
	if ( ! is_array( $value ) ) { return sally_about_error( 'About image data is malformed.', 'sally_about_malformed', $path ); }
	$url = $value['src'] ?? $value['url'] ?? null;
	if ( ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url || ( isset( $value['src'], $value['url'] ) && $value['src'] !== $value['url'] ) ) { return sally_about_error( 'About image URL cannot be preserved safely.', 'sally_about_unsafe_url', $path ); }
	$alt = isset( $value['alt'] ) && is_string( $value['alt'] ) ? $value['alt'] : '';
	$id = isset( $value['id'] ) ? absint( $value['id'] ) : 0;
	$attrs = array( 'sizeSlug' => 'full' ); if ( $id ) { $attrs['id'] = $id; }
	$html = '<figure class="wp-block-image size-full"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/></figure>';
	return sally_about_leaf( 'core/image', $attrs, $html );
}

function sally_about_blurb( $block, &$warnings, $path ) {
	$children = array();
	$image = sally_about_value( $block, 'imageIcon' );
	if ( is_array( $image ) && isset( $image['src'] ) ) { $converted = sally_about_image( $image, $path . '.attrs.imageIcon.innerContent.desktop.value' ); if ( is_wp_error( $converted ) ) { return $converted; } $children[] = $converted; }
	$title = sally_about_value( $block, 'title' ); $title = is_array( $title ) ? ( $title['text'] ?? null ) : $title;
	$title = sally_about_text( $title, $path . '.attrs.title.innerContent.desktop.value' ); if ( is_wp_error( $title ) ) { return $title; }
	if ( '' !== $title ) { $children[] = sally_about_leaf( 'core/heading', array( 'level' => 3 ), '<h3>' . esc_html( $title ) . '</h3>' ); }
	$content = sally_about_value( $block, 'content' );
	if ( is_string( $content ) && '' !== $content ) { $content = sally_about_html( sally_services_decode_divi_text( $content ), $path . '.attrs.content.innerContent.desktop.value' ); if ( is_wp_error( $content ) ) { return $content; } $children[] = sally_about_leaf( 'core/freeform', array(), $content ); }
	$icon = ( is_array( $image ) && isset( $image['icon'] ) ) ? $image : null;
	if ( is_array( $icon ) && isset( $icon['icon']['unicode'] ) ) { $unicode = $icon['icon']['unicode']; if ( ! is_string( $unicode ) || ! preg_match( '/^&#x[0-9a-f]+;$/i', $unicode ) ) { return sally_about_error( 'About blurb icon cannot be preserved safely.', 'sally_about_unsafe_icon', $path ); } array_unshift( $children, sally_about_leaf( 'core/paragraph', array(), '<p>' . $unicode . '</p>' ) ); }
	sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.imageIcon.innerContent.desktop.value', $path . '.attrs.title.innerContent.desktop.value', $path . '.attrs.content.innerContent.desktop.value' ) );
	return sally_services_group( 'divi/column-inner', array(), $children );
}

function sally_about_header( $block, &$warnings, &$errors, $path, $reviewed = false ) {
	$children = array();
	$title = sally_about_text( sally_about_value( $block, 'title' ), $path . '.attrs.title.innerContent.desktop.value' ); if ( is_wp_error( $title ) ) { return $title; }
	if ( '' !== $title ) { $children[] = sally_about_leaf( 'core/heading', array( 'level' => 1 ), '<h1>' . esc_html( $title ) . '</h1>' ); }
	$content = sally_about_value( $block, 'content' );
	if ( is_string( $content ) && '' !== $content ) { $content = sally_about_html( sally_services_decode_divi_text( $content ), $path . '.attrs.content.innerContent.desktop.value' ); if ( is_wp_error( $content ) ) { return $content; } $children[] = sally_about_leaf( 'core/freeform', array(), $content ); }
	$button = sally_about_value( $block, 'buttonOne' );
	if ( is_array( $button ) && ! empty( $button['text'] ) ) { $url = $button['linkUrl'] ?? $button['url'] ?? ''; if ( '' === $url && $reviewed ) { sally_services_draft_warning( $warnings, $path . '.attrs.buttonOne.innerContent.desktop.value', 'sally_about_reviewed_button_no_destination' ); sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.buttonOne.innerContent.desktop.value.text' ) ); $children[] = sally_about_leaf( 'core/paragraph', array(), '<p>' . esc_html( sally_services_decode_divi_text( (string) $button['text'] ) ) . '</p>' ); } elseif ( ! sally_about_button_url_safe( $url ) ) { $errors[] = array( 'path' => $path . '.attrs.buttonOne.innerContent.desktop.value', 'code' => 'sally_about_unsafe_button', 'module' => 'divi/button' ); } else { $converted = sally_services_draft_convert( array( array( 'blockName' => 'divi/button', 'attrs' => array( 'button' => array( 'innerContent' => array( 'desktop' => array( 'value' => $button ) ) ) ), 'innerBlocks' => array(), 'innerContent' => array( null ) ) ), $warnings ); if ( is_wp_error( $converted ) ) { $errors[] = array( 'path' => $path . '.attrs.buttonOne.innerContent.desktop.value', 'code' => 'sally_about_unsafe_button', 'module' => 'divi/button' ); } else { $children[] = $converted[0]; } } }
	if ( $reviewed && ! empty( $block['innerBlocks'] ) ) { $inner = sally_about_convert( $block['innerBlocks'], $warnings, $errors, $path . '.innerBlocks', true ); if ( is_wp_error( $inner ) ) { return $inner; } $children = array_merge( $children, $inner ); }
	sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.title.innerContent.desktop.value', $path . '.attrs.content.innerContent.desktop.value', $path . '.attrs.buttonOne.innerContent.desktop.value' ) );
	return sally_services_group( 'divi/section', array(), $children );
}

function sally_about_manifest( $blocks, &$text, &$links ) {
	foreach ( $blocks as $block ) {
		$name = $block['blockName'] ?? '';
		foreach ( array( 'title', 'content' ) as $key ) { $value = sally_about_value( $block, $key ); if ( is_array( $value ) ) { $value = $value['text'] ?? ''; } if ( is_string( $value ) && '' !== $value ) { $text[] = sally_services_decode_divi_text( wp_strip_all_tags( $value ) ); } }
		if ( 'divi/button' === $name || 'divi/fullwidth-header' === $name ) { $value = sally_about_value( $block, 'divi/button' === $name ? 'button' : 'buttonOne' ); if ( is_array( $value ) ) { if ( isset( $value['text'] ) && is_string( $value['text'] ) ) { $text[] = sally_services_decode_divi_text( $value['text'] ); } foreach ( array( 'linkUrl', 'url' ) as $key ) { if ( isset( $value[ $key ] ) && '' !== $value[ $key ] ) { $links[] = (string) $value[ $key ]; break; } } } }
		if ( 'divi/image' === $name || 'divi/blurb' === $name ) { $value = sally_about_value( $block, 'imageIcon' ); if ( is_array( $value ) ) { foreach ( array( 'src', 'url' ) as $key ) { if ( isset( $value[ $key ] ) ) { $links[] = (string) $value[ $key ]; break; } } } }
		if ( ! empty( $block['innerBlocks'] ) ) { sally_about_manifest( $block['innerBlocks'], $text, $links ); }
	}
}

function sally_about_number( $block, &$warnings, $path ) {
	$title = sally_about_text( sally_about_value( $block, 'title' ), $path . '.attrs.title.innerContent.desktop.value' ); $number = sally_about_text( sally_about_value( $block, 'number' ), $path . '.attrs.number.innerContent.desktop.value' );
	if ( is_wp_error( $title ) ) { return $title; } if ( is_wp_error( $number ) ) { return $number; }
	sally_about_collect( $block['attrs'], $path . '.attrs', $warnings, array( $path . '.attrs.title.innerContent.desktop.value', $path . '.attrs.number.innerContent.desktop.value' ) );
	return sally_services_group( 'divi/column-inner', array(), array( sally_about_leaf( 'core/paragraph', array(), '<p>' . esc_html( $number ) . '</p>' ), sally_about_leaf( 'core/paragraph', array(), '<p>' . esc_html( $title ) . '</p>' ) ) );
}

function sally_about_convert( $blocks, &$warnings, &$errors, $path = 'content', $reviewed = false ) {
	$out = array(); if ( ! is_array( $blocks ) ) { return sally_about_error( 'About content is malformed.', 'sally_about_malformed', $path ); }
	foreach ( $blocks as $index => $block ) {
		$p = $path . '.blocks.' . $index; $name = $block['blockName'] ?? '';
		if ( ! is_array( $block ) || ! isset( $block['blockName'], $block['attrs'], $block['innerBlocks'] ) ) { return sally_about_error( 'About content is malformed.', 'sally_about_malformed', $p ); }
		if ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) { $ok = sally_services_draft_inner_content_ok( $block, $warnings, $p ); if ( is_wp_error( $ok ) ) { return $ok; } }
		if ( in_array( $name, array( 'divi/placeholder', 'divi/section', 'divi/row', 'divi/column', 'divi/row-inner', 'divi/column-inner' ), true ) ) { $children = sally_about_convert( $block['innerBlocks'], $warnings, $errors, $p, $reviewed ); if ( is_wp_error( $children ) ) { return $children; } sally_about_collect( $block['attrs'], $p . '.attrs', $warnings, array() ); $out[] = sally_services_group( $name, array(), $children ); }
		elseif ( 'divi/text' === $name ) { $item = sally_about_text_block( $block, $warnings, $p ); if ( is_wp_error( $item ) ) { return $item; } $out[] = $item; }
		elseif ( 'divi/heading' === $name ) { $item = sally_about_heading( $block, $warnings, $p ); if ( is_wp_error( $item ) ) { return $item; } $out[] = $item; }
		elseif ( 'divi/fullwidth-header' === $name ) { $item = sally_about_header( $block, $warnings, $errors, $p, $reviewed ); if ( is_wp_error( $item ) ) { return $item; } $out[] = $item; }
		elseif ( 'divi/image' === $name ) { $item = sally_services_draft_convert( array( $block ), $warnings, $p ); if ( is_wp_error( $item ) ) { return $item; } $out[] = $item[0]; }
		elseif ( 'divi/button' === $name ) { $value = sally_about_value( $block, 'button' ); $url = is_array( $value ) ? ( $value['linkUrl'] ?? $value['url'] ?? '' ) : ''; if ( '' === $url && $reviewed && is_array( $value ) && isset( $value['text'] ) && is_string( $value['text'] ) ) { sally_services_draft_warning( $warnings, $p . '.attrs.button.innerContent.desktop.value', 'sally_about_reviewed_button_no_destination' ); sally_about_collect( $block['attrs'], $p . '.attrs', $warnings, array( $p . '.attrs.button.innerContent.desktop.value.text' ) ); $out[] = sally_about_leaf( 'core/paragraph', array(), '<p>' . esc_html( sally_services_decode_divi_text( $value['text'] ) ) . '</p>' ); } elseif ( ! sally_about_button_url_safe( $url ) ) { $errors[] = array( 'path' => $p . '.attrs.button.innerContent.desktop.value', 'code' => 'sally_about_unsafe_button', 'module' => $name ); } else { $item = sally_services_draft_convert( array( $block ), $warnings ); if ( is_wp_error( $item ) ) { $errors[] = array( 'path' => $p . '.attrs.button.innerContent.desktop.value', 'code' => 'sally_about_unsafe_button', 'module' => $name ); } else { $out[] = $item[0]; } } }
		elseif ( 'divi/blurb' === $name ) { $item = sally_about_blurb( $block, $warnings, $p ); if ( is_wp_error( $item ) ) { return $item; } $out[] = $item; }
		elseif ( 'divi/number-counter' === $name ) { $item = sally_about_number( $block, $warnings, $p ); if ( is_wp_error( $item ) ) { return $item; } $out[] = $item; }
		elseif ( 'divi/icon' === $name ) { $icon = sally_about_value( $block, 'icon' ); $unicode = is_array( $icon ) ? ( $icon['unicode'] ?? '' ) : ''; if ( ! is_string( $unicode ) || ! preg_match( '/^&#x[0-9a-f]+;$/i', $unicode ) ) { return sally_about_error( 'About icon cannot be preserved safely.', 'sally_about_unsafe_icon', $p ); } sally_about_collect( $block['attrs'], $p . '.attrs', $warnings, array( $p . '.attrs.icon.innerContent.desktop.value.unicode', $p . '.attrs.icon.innerContent.desktop.value.type', $p . '.attrs.icon.innerContent.desktop.value.weight', $p . '.attrs.icon.innerContent.desktop.value.url' ) ); $out[] = sally_about_leaf( 'core/paragraph', array(), '<p>' . $unicode . '</p>' ); }
		elseif ( 'divi/code' === $name ) { if ( $reviewed && sally_about_code_empty( $block ) ) { sally_services_draft_warning( $warnings, $p, 'sally_about_reviewed_empty_code_omitted' ); } else { $errors[] = array( 'path' => $p, 'code' => 'sally_about_unsupported_code', 'module' => $name ); } }
		elseif ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) { $errors[] = array( 'path' => $p, 'code' => 'sally_about_unsupported_module', 'module' => $name ); }
		else { $children = sally_about_convert( $block['innerBlocks'], $warnings, $errors, $p, $reviewed ); if ( is_wp_error( $children ) ) { return $children; } $block['innerBlocks'] = $children; $out[] = $block; }
	}
	return $out;
}

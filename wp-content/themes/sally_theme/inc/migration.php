<?php
/**
 * Read-only Divi migration helpers. These functions never update posts.
 *
 * @package Sally_Theme
 */

/**
 * Convert simple Divi blocks into editable native blocks.
 * Refuse unsupported attributes and modules rather than discarding content.
 *
 * @param string $content Original post content.
 * @return string|WP_Error Converted content, or an error when conversion is unsafe.
 */
function sally_theme_convert_divi_content( $content ) {
	$blocks = parse_blocks( $content );
	$result = sally_theme_convert_divi_blocks( $blocks );
	return is_wp_error( $result ) ? $result : serialize_blocks( $result );
}

/**
 * Extract one unstyled Divi desktop value and reject other settings.
 *
 * @param array  $attrs Module attributes.
 * @param string $root Root attribute containing the module's content.
 * @param array  $allowed_value_keys Allowed keys in the desktop value object.
 * @return array|WP_Error Normalized value, or an error.
 */
function sally_theme_divi_simple_value( $attrs, $root, $allowed_value_keys ) {
	if ( ! is_array( $attrs ) || array_keys( $attrs ) !== array( $root ) || ! isset( $attrs[ $root ] ) || ! is_array( $attrs[ $root ] ) ) {
		return new WP_Error( 'unsupported_divi_block', 'Divi block contains unsupported attributes.' );
	}
	$container = $attrs[ $root ];
	if ( array_keys( $container ) !== array( 'innerContent' ) || ! is_array( $container['innerContent'] ) ) {
		return new WP_Error( 'unsupported_divi_block', 'Divi block content cannot be converted safely.' );
	}
	$inner = $container['innerContent'];
	if ( array_keys( $inner ) !== array( 'desktop' ) || ! is_array( $inner['desktop'] ) || array_keys( $inner['desktop'] ) !== array( 'value' ) ) {
		return new WP_Error( 'unsupported_divi_block', 'Responsive or structured Divi content cannot be converted safely.' );
	}
	$value = $inner['desktop']['value'];
	if ( ! is_array( $value ) || array_diff( array_keys( $value ), $allowed_value_keys ) ) {
		return new WP_Error( 'unsupported_divi_block', 'Divi block contains unsupported content attributes.' );
	}
	return $value;
}

/**
 * @param array $block Parsed block.
 * @return bool
 */
function sally_theme_divi_safe_url( $url ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return new WP_Error( 'malformed_divi_content', 'Divi URL is malformed.' );
	}
	$safe_url = esc_url_raw( $url );
	return $safe_url === $url && '' !== $safe_url ? $safe_url : new WP_Error( 'unsupported_divi_block', 'Divi URL is unsafe or cannot be preserved.' );
}

/**
 * @param array  $value Attribute value object.
 * @param string $first First alias.
 * @param string $second Second alias.
 * @return bool
 */
function sally_theme_divi_aliases_conflict( $value, $first, $second ) {
	return isset( $value[ $first ], $value[ $second ] ) && $value[ $first ] !== $value[ $second ];
}

/**
 * @param array $block Parsed block.
 * @return bool
 */
function sally_theme_divi_block_has_children( $block ) {
	if ( ! empty( $block['innerBlocks'] ) ) {
		return true;
	}
	foreach ( $block['innerContent'] as $fragment ) {
		if ( null !== $fragment && '' !== trim( $fragment ) ) {
			return true;
		}
	}
	return false;
}

/**
 * @param array $blocks Parsed WordPress blocks.
 * @return array|WP_Error Converted blocks, or an error.
 */
function sally_theme_convert_divi_blocks( $blocks ) {
	if ( ! is_array( $blocks ) ) {
		return new WP_Error( 'malformed_divi_content', 'Divi content is malformed.' );
	}
	foreach ( $blocks as &$block ) {
		if ( ! is_array( $block ) || ! array_key_exists( 'blockName', $block ) || ! isset( $block['attrs'], $block['innerBlocks'], $block['innerContent'] ) || ! is_array( $block['attrs'] ) || ! is_array( $block['innerBlocks'] ) || ! is_array( $block['innerContent'] ) ) {
			return new WP_Error( 'malformed_divi_content', 'Divi content is malformed.' );
		}
		$name = $block['blockName'];
		if ( 'divi/placeholder' === $name && empty( $block['attrs'] ) ) {
			foreach ( $block['innerContent'] as $fragment ) {
				if ( null !== $fragment && '' !== trim( $fragment ) ) {
					return new WP_Error( 'unsupported_divi_block', 'Divi placeholder contains unstructured content.' );
				}
			}
			$children = sally_theme_convert_divi_blocks( $block['innerBlocks'] );
			if ( is_wp_error( $children ) ) {
				return $children;
			}
			$block = array(
				'blockName'    => 'core/group',
				'attrs'        => array(),
				'innerBlocks'  => $children,
				'innerHTML'    => '<div class="wp-block-group"></div>',
				'innerContent' => array_merge( array( '<div class="wp-block-group">' ), array_fill( 0, count( $children ), null ), array( '</div>' ) ),
			);
		} elseif ( 'divi/text' === $name ) {
			$value = $block['attrs']['content']['innerContent']['desktop']['value'] ?? null;
			$attrs = $block['attrs'];
			$plain_attrs = array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => $value ) ) ) );
			if ( ! is_string( $value ) || $attrs !== $plain_attrs || sally_theme_divi_block_has_children( $block ) ) {
				return new WP_Error( 'unsupported_divi_block', 'Divi text content cannot be converted safely.' );
			}
			$block = array(
				'blockName'    => 'core/freeform',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => $value,
				'innerContent' => array( $value ),
			);
		} elseif ( 'divi/image' === $name ) {
			if ( sally_theme_divi_block_has_children( $block ) ) {
				return new WP_Error( 'unsupported_divi_block', 'Divi image contains structured children.' );
			}
			$value = sally_theme_divi_simple_value( $block['attrs'], 'image', array( 'src', 'url', 'alt', 'id' ) );
			if ( is_wp_error( $value ) || sally_theme_divi_aliases_conflict( $value, 'src', 'url' ) || ( ! isset( $value['src'] ) && ! isset( $value['url'] ) ) || ( isset( $value['src'] ) && ! is_string( $value['src'] ) ) || ( isset( $value['url'] ) && ! is_string( $value['url'] ) ) || ( isset( $value['alt'] ) && ! is_string( $value['alt'] ) ) || ( isset( $value['id'] ) && ( ( is_int( $value['id'] ) && $value['id'] < 1 ) || ( is_string( $value['id'] ) && ( ! ctype_digit( $value['id'] ) || (int) $value['id'] < 1 ) ) || ( ! is_int( $value['id'] ) && ! is_string( $value['id'] ) ) ) ) ) {
				return is_wp_error( $value ) ? $value : new WP_Error( 'malformed_divi_content', 'Divi image attributes are malformed.' );
			}
			$url = $value['src'] ?? $value['url'];
			$url = sally_theme_divi_safe_url( $url );
			if ( is_wp_error( $url ) ) {
				return $url;
			}
			$alt = $value['alt'] ?? '';
			$id   = isset( $value['id'] ) ? (int) $value['id'] : 0;
			$class = $id ? ' class="wp-image-' . (int) $id . '"' : '';
			$block = array(
				'blockName'    => 'core/image',
				'attrs'        => array_filter( array( 'id' => $id, 'sizeSlug' => 'full', 'linkDestination' => 'none' ), static function ( $item ) { return 0 !== $item && 'none' !== $item; } ),
				'innerBlocks'  => array(),
				'innerHTML'    => '<figure class="wp-block-image size-full"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . $class . '/></figure>',
				'innerContent' => array( '<figure class="wp-block-image size-full"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . $class . '/></figure>' ),
			);
		} elseif ( 'divi/button' === $name ) {
			if ( sally_theme_divi_block_has_children( $block ) ) {
				return new WP_Error( 'unsupported_divi_block', 'Divi button contains structured children.' );
			}
			$value = sally_theme_divi_simple_value( $block['attrs'], 'button', array( 'text', 'url', 'linkUrl', 'target', 'linkTarget', 'rel' ) );
			if ( is_wp_error( $value ) || sally_theme_divi_aliases_conflict( $value, 'url', 'linkUrl' ) || sally_theme_divi_aliases_conflict( $value, 'target', 'linkTarget' ) || ! isset( $value['text'] ) || ( ! isset( $value['url'] ) && ! isset( $value['linkUrl'] ) ) || ! is_string( $value['text'] ) || ( isset( $value['url'] ) && ! is_string( $value['url'] ) ) || ( isset( $value['linkUrl'] ) && ! is_string( $value['linkUrl'] ) ) || ( isset( $value['target'] ) && ! is_string( $value['target'] ) ) || ( isset( $value['linkTarget'] ) && ! is_string( $value['linkTarget'] ) ) || ( isset( $value['rel'] ) && ! is_string( $value['rel'] ) ) ) {
				return is_wp_error( $value ) ? $value : new WP_Error( 'malformed_divi_content', 'Divi button attributes are malformed.' );
			}
			$url    = $value['url'] ?? $value['linkUrl'];
			$url    = sally_theme_divi_safe_url( $url );
			if ( is_wp_error( $url ) ) {
				return $url;
			}
			$target = $value['target'] ?? $value['linkTarget'] ?? '';
			$target = 'on' === $target ? '_blank' : ( 'off' === $target ? '' : $target );
			$rel    = $value['rel'] ?? '';
			$attrs  = array( 'url' => $url );
			if ( '' !== $target ) { $attrs['linkTarget'] = $target; }
			if ( '' !== $rel ) { $attrs['rel'] = $rel; }
			$extra = ( '' !== $target ? ' target="' . esc_attr( $target ) . '"' : '' ) . ( '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' );
			$block = array(
				'blockName'    => 'core/button',
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '"' . $extra . '>' . esc_html( $value['text'] ) . '</a></div>',
				'innerContent' => array( '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '"' . $extra . '>' . esc_html( $value['text'] ) . '</a></div>' ),
			);
		} elseif ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) {
			return new WP_Error( 'unsupported_divi_block', 'Unsupported Divi block: ' . $name );
		} elseif ( ! empty( $block['innerBlocks'] ) ) {
			$children = sally_theme_convert_divi_blocks( $block['innerBlocks'] );
			if ( is_wp_error( $children ) ) {
				return $children;
			}
			$block['innerBlocks'] = $children;
		}
	}
	unset( $block );
	return $blocks;
}

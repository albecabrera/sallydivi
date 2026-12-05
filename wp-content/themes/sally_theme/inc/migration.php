<?php
/**
 * Read-only Divi migration helpers. These functions never update posts.
 *
 * @package Sally_Theme
 */

/**
 * Convert simple Divi text blocks into editable Classic blocks.
 * Refuse other Divi modules rather than silently discarding their content.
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
 * @param array $blocks Parsed WordPress blocks.
 * @return array|WP_Error Converted blocks, or an error.
 */
function sally_theme_convert_divi_blocks( $blocks ) {
	foreach ( $blocks as &$block ) {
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
			if ( ! is_string( $value ) || $attrs !== $plain_attrs || ! empty( $block['innerBlocks'] ) ) {
				return new WP_Error( 'unsupported_divi_block', 'Divi text content cannot be converted safely.' );
			}
			$block = array(
				'blockName'    => 'core/freeform',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => $value,
				'innerContent' => array( $value ),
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

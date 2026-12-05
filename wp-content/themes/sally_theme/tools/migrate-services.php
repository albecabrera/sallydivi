<?php
/**
 * Migrate Services to native blocks only after isolated-preview proof.
 *
 * Required runtime proof (provided by the isolated preview launcher):
 * SALLY_THEME_PREVIEW_MARKER: per-run random marker
 * SALLY_THEME_SOURCE_DATABASE: source DB name; current clone credentials must fail against it
 *
 * Run: wp --path=/var/www/html/preview eval-file wp-content/themes/sally_theme/tools/migrate-services.php 987550596
 *
 * @package Sally_Theme
 */

const SALLY_SERVICES_POST_ID = 987550596;
const SALLY_SERVICES_BACKUP_META = '_sally_theme_services_original';
const SALLY_SERVICES_HASH_META = '_sally_theme_services_source_hash';

function sally_services_fail( $message, $code = 'sally_services_migration_failed' ) {
	return new WP_Error( $code, $message );
}

function sally_services_assert_preview() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$marker = getenv( 'SALLY_THEME_PREVIEW_MARKER' );
	$source_db = getenv( 'SALLY_THEME_SOURCE_DATABASE' );
	if ( 'local' !== ( defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : '' ) || ! in_array( $host, array( '127.0.0.1', 'localhost' ), true ) || 'sally_theme' !== get_stylesheet() || ! is_string( $marker ) || ! preg_match( '/^[a-f0-9]{64}$/', $marker ) || ! is_string( $source_db ) || '' === $source_db || ! defined( 'DB_USER' ) || 'root' === DB_USER || ! defined( 'DB_NAME' ) || DB_NAME === $source_db || ! class_exists( 'mysqli' ) ) {
		return sally_services_fail( 'Refusing migration: isolated preview marker and clone-credential proof are required.', 'sally_services_not_isolated' );
	}
	$expected_marker = hash_hmac( 'sha256', DB_NAME . '|' . DB_USER . '|' . home_url(), DB_PASSWORD );
	if ( ! hash_equals( $expected_marker, $marker ) ) { return sally_services_fail( 'Refusing migration: preview marker is not tied to clone credentials.', 'sally_services_not_isolated' ); }
	$clone = mysqli_init(); mysqli_options( $clone, MYSQLI_OPT_CONNECT_TIMEOUT, 2 );
	if ( ! @mysqli_real_connect( $clone, DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, 3306 ) ) { mysqli_close( $clone ); return sally_services_fail( 'Refusing migration: clone credential verification failed.', 'sally_services_not_isolated' ); }
	mysqli_close( $clone );
	$source = mysqli_init(); mysqli_options( $source, MYSQLI_OPT_CONNECT_TIMEOUT, 2 );
	$connected = @mysqli_real_connect( $source, DB_HOST, DB_USER, DB_PASSWORD, $source_db, 3306 );
	$error = mysqli_connect_errno();
	if ( $connected ) { mysqli_close( $source ); return sally_services_fail( 'Refusing migration: clone credentials can reach the source database.', 'sally_services_source_reachable' ); }
	mysqli_close( $source );
	if ( ! in_array( $error, array( 1044, 1045 ), true ) ) { return sally_services_fail( 'Refusing migration: source DB denial was not verified as authorization-denied.', 'sally_services_not_isolated' ); }
	return true;
}

function sally_services_exact_attrs( $attrs, $allowed ) {
	return is_array( $attrs ) && array_keys( $attrs ) === $allowed;
}

function sally_services_structured_inner_content( $block ) {
	if ( ! isset( $block['innerContent'] ) || ! is_array( $block['innerContent'] ) ) { return sally_services_fail( 'Divi content is malformed.' ); }
	foreach ( $block['innerContent'] as $fragment ) {
		if ( null !== $fragment && '' !== trim( (string) $fragment ) ) { return sally_services_fail( 'Divi block contains unstructured innerContent.' ); }
	}
	return true;
}

function sally_services_style_attrs( $attrs ) {
	$style = array();
	$module = isset( $attrs['module'] ) && is_array( $attrs['module'] ) ? $attrs['module'] : array();
	$background = $module['decoration']['background']['desktop']['value']['color'] ?? '';
	if ( is_string( $background ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $background ) ) { $style['backgroundColor'] = $background; }
	$padding = $module['decoration']['spacing']['desktop']['value']['padding'] ?? array();
	if ( is_array( $padding ) ) {
		foreach ( array( 'top' => 'paddingTop', 'right' => 'paddingRight', 'bottom' => 'paddingBottom', 'left' => 'paddingLeft' ) as $source => $target ) {
			if ( isset( $padding[ $source ] ) && is_string( $padding[ $source ] ) && preg_match( '/^[0-9.]+(px|em|rem|%)$/', $padding[ $source ] ) ) { $style[ $target ] = $padding[ $source ]; }
		}
	}
	return $style;
}

function sally_services_group( $name, $attrs, $children ) {
	if ( ! sally_services_exact_attrs( $attrs, array() ) ) { return sally_services_fail( 'Divi layout attributes are not durably representable in native block schemas.' ); }
	$block_attrs = array( 'className' => 'sally-divi-' . substr( $name, 5 ) );
	$style = sally_services_style_attrs( $attrs );
	if ( isset( $style['backgroundColor'] ) ) { $block_attrs['style']['color']['background'] = $style['backgroundColor']; }
	foreach ( array( 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ) as $key ) {
		if ( isset( $style[ $key ] ) ) { $block_attrs['style']['spacing'][ $key ] = $style[ $key ]; }
	}
	$class = esc_attr( $block_attrs['className'] );
	return array( 'blockName' => 'core/group', 'attrs' => $block_attrs, 'innerBlocks' => $children, 'innerHTML' => '<div class="wp-block-group ' . $class . '"></div>', 'innerContent' => array_merge( array( '<div class="wp-block-group ' . $class . '">' ), array_fill( 0, count( $children ), null ), array( '</div>' ) ) );
}

function sally_services_text( $block ) {
	$value = $block['attrs']['content']['innerContent']['desktop']['value'] ?? null;
	if ( ! is_string( $value ) || ! empty( $block['innerBlocks'] ) ) { return sally_services_fail( 'A Divi text module is malformed.' ); }
	if ( ! sally_services_exact_attrs( $block['attrs'], array( 'content' ) ) ) { return sally_services_fail( 'Divi text attributes are not durably representable in native block schemas.' ); }
	return array( 'blockName' => 'core/freeform', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => $value, 'innerContent' => array( $value ) );
}

function sally_services_image( $block ) {
	$value = $block['attrs']['image']['innerContent']['desktop']['value'] ?? null;
	if ( ! is_array( $value ) || ! empty( $block['innerBlocks'] ) ) { return sally_services_fail( 'A Divi image cannot be preserved safely.' ); }
	$url = $value['src'] ?? $value['url'] ?? null;
	if ( ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url || ( isset( $value['src'], $value['url'] ) && $value['src'] !== $value['url'] ) ) { return sally_services_fail( 'A Divi image URL cannot be preserved safely.' ); }
	$alt = isset( $value['alt'] ) && is_string( $value['alt'] ) ? $value['alt'] : '';
	$id = isset( $value['id'] ) ? absint( $value['id'] ) : 0;
	if ( ! sally_services_exact_attrs( $block['attrs'], array( 'image' ) ) ) { return sally_services_fail( 'Divi image attributes are not durably representable in native block schemas.' ); }
	$attrs = array( 'sizeSlug' => 'full' );
	if ( $id ) { $attrs['id'] = $id; }
	$html = '<figure class="wp-block-image size-full"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/></figure>';
	return array( 'blockName' => 'core/image', 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
}

function sally_services_button( $block ) {
	$value = $block['attrs']['button']['innerContent']['desktop']['value'] ?? null;
	if ( ! is_array( $value ) || ! empty( $block['innerBlocks'] ) || ! isset( $value['text'] ) || ! is_string( $value['text'] ) ) { return sally_services_fail( 'A Divi button cannot be preserved safely.' ); }
	$url = $value['linkUrl'] ?? $value['url'] ?? null;
	if ( ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url || ( isset( $value['linkUrl'], $value['url'] ) && $value['linkUrl'] !== $value['url'] ) ) { return sally_services_fail( 'A Divi button URL cannot be preserved safely.' ); }
	$target = $value['linkTarget'] ?? $value['target'] ?? '';
	if ( ! is_string( $target ) || ( isset( $value['linkTarget'], $value['target'] ) && $value['linkTarget'] !== $value['target'] ) || ! in_array( $target, array( '', 'off', 'on', '_self', '_blank' ), true ) ) { return sally_services_fail( 'A Divi button target cannot be preserved safely.' ); }
	$target = in_array( $target, array( 'on', '_blank' ), true ) ? '_blank' : '';
	$rel = isset( $value['rel'] ) ? $value['rel'] : '';
	if ( ! is_string( $rel ) ) { return sally_services_fail( 'A Divi button rel cannot be preserved safely.' ); }
	if ( ! sally_services_exact_attrs( $block['attrs'], array( 'button' ) ) ) { return sally_services_fail( 'Divi button attributes are not durably representable in native block schemas.' ); }
	$attrs = array( 'url' => $url );
	if ( $target ) { $attrs['linkTarget'] = $target; }
	if ( '' !== $rel ) { $attrs['rel'] = $rel; }
	$extra = $target ? ' target="_blank"' : '';
	if ( '' !== $rel ) { $extra .= ' rel="' . esc_attr( $rel ) . '"'; }
	$html = '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '"' . $extra . '>' . esc_html( $value['text'] ) . '</a></div>';
	return array( 'blockName' => 'core/button', 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
}

function sally_services_convert_blocks( $blocks ) {
	if ( ! is_array( $blocks ) ) { return sally_services_fail( 'Divi content is malformed.' ); }
	$out = array();
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) || ! isset( $block['blockName'], $block['attrs'], $block['innerBlocks'] ) ) { return sally_services_fail( 'Divi content is malformed.' ); }
		$name = $block['blockName'];
		if ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) {
			$structured = sally_services_structured_inner_content( $block );
			if ( is_wp_error( $structured ) ) { return $structured; }
		}
		if ( in_array( $name, array( 'divi/placeholder', 'divi/section', 'divi/row', 'divi/column' ), true ) ) {
			$children = sally_services_convert_blocks( $block['innerBlocks'] );
			if ( is_wp_error( $children ) ) { return $children; }
			$converted = sally_services_group( $name, $block['attrs'], $children );
			if ( is_wp_error( $converted ) ) { return $converted; }
			$out[] = $converted;
		} elseif ( 'divi/text' === $name ) {
			$converted = sally_services_text( $block );
			if ( is_wp_error( $converted ) ) { return $converted; }
			$out[] = $converted;
		} elseif ( 'divi/image' === $name ) {
			$converted = sally_services_image( $block );
			if ( is_wp_error( $converted ) ) { return $converted; }
			$out[] = $converted;
		} elseif ( 'divi/button' === $name ) {
			$converted = sally_services_button( $block );
			if ( is_wp_error( $converted ) ) { return $converted; }
			$out[] = $converted;
		} elseif ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) { return sally_services_fail( 'Unsupported Divi module: ' . $name, 'sally_services_unsupported_module' );
		} else {
			$children = sally_services_convert_blocks( $block['innerBlocks'] );
			if ( is_wp_error( $children ) ) { return $children; }
			$block['innerBlocks'] = $children;
			$out[] = $block;
		}
	}
	return $out;
}

function sally_services_migrate( $post_id ) {
	$guard = sally_services_assert_preview();
	if ( is_wp_error( $guard ) ) { return $guard; }
	if ( SALLY_SERVICES_POST_ID !== (int) $post_id ) { return sally_services_fail( 'Only the published Services page (ID 987550596) is supported.', 'sally_services_wrong_post' ); }
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || 'services' !== $post->post_name ) { return sally_services_fail( 'Services page identity or status does not match.', 'sally_services_wrong_post' ); }
	$original = (string) $post->post_content;
	$hash = hash( 'sha256', $original );
	$backup = get_post_meta( $post_id, SALLY_SERVICES_BACKUP_META, true );
	$old_hash = get_post_meta( $post_id, SALLY_SERVICES_HASH_META, true );
	if ( ( $backup && ! $old_hash ) || ( ! $backup && $old_hash ) ) { return sally_services_fail( 'Migration metadata is incomplete; refusing recovery write.', 'sally_services_incomplete_backup' ); }
	$record = is_string( $old_hash ) ? json_decode( $old_hash, true ) : array();
	$migrated_hash = is_array( $record ) ? ( $record['migrated_hash'] ?? '' ) : '';
	$original_hash = is_array( $record ) ? ( $record['original_hash'] ?? '' ) : $old_hash;
	if ( $backup && $old_hash ) {
		if ( ( $migrated_hash && $migrated_hash === $hash ) || ( ! $migrated_hash && false === strpos( $original, 'wp:divi/' ) ) ) { return array( 'status' => 'already_migrated' ); }
		if ( $original_hash !== $hash ) { return sally_services_fail( 'Services page changed after migration; refusing to overwrite it.', 'sally_services_changed' ); }
	}
	$converted = sally_services_convert_blocks( parse_blocks( $original ) );
	if ( is_wp_error( $converted ) ) { return $converted; }
	$new_content = serialize_blocks( $converted );
	global $wpdb;
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return sally_services_fail( 'Could not begin the Services migration transaction.', 'sally_services_transaction_failed' ); }
	$rollback = static function () use ( $wpdb, $post_id ) { $ok = false !== $wpdb->query( 'ROLLBACK' ); clean_post_cache( $post_id ); return $ok; };
	$abort = static function ( $message, $code ) use ( $rollback ) { return $rollback() ? sally_services_fail( $message, $code ) : sally_services_fail( 'Could not roll back the Services migration.', 'sally_services_rollback_failed' ); };
	if ( false === add_post_meta( $post_id, SALLY_SERVICES_BACKUP_META, $original, true ) || false === add_post_meta( $post_id, SALLY_SERVICES_HASH_META, wp_json_encode( array( 'original_hash' => $hash, 'migrated_hash' => hash( 'sha256', $new_content ) ) ), true ) ) { return $abort( 'Could not create the original-content backup.', 'sally_services_backup_failed' ); }
	$updated = wp_update_post( array( 'ID' => $post_id, 'post_content' => $new_content ), true );
	if ( is_wp_error( $updated ) || false === $updated ) { return $abort( 'Could not update Services content.', 'sally_services_update_failed' ); }
	if ( false === $wpdb->query( 'COMMIT' ) ) { return $abort( 'Could not commit the Services migration.', 'sally_services_commit_failed' ); }
	clean_post_cache( $post_id );
	return array( 'status' => 'migrated', 'blocks' => count( $converted ), 'original_hash' => $hash );
}

function sally_services_decode_divi_text( $value ) {
	return preg_replace_callback( '/u([0-9a-f]{4})/i', static function ( $match ) { return html_entity_decode( '&#x' . $match[1] . ';', ENT_QUOTES, 'UTF-8' ); }, $value );
}

function sally_services_draft_warning( &$warnings, $path, $code = 'omitted_divi_attribute' ) {
	$warnings[] = array( 'path' => $path, 'code' => $code );
}

function sally_services_draft_collect_attrs( $value, $path, &$warnings, $preserved ) {
	if ( in_array( $path, $preserved, true ) ) { return; }
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $child ) { sally_services_draft_collect_attrs( $child, $path . '.' . $key, $warnings, $preserved ); }
		return;
	}
	sally_services_draft_warning( $warnings, $path );
}

function sally_services_draft_inner_content_ok( $block, &$warnings, $path ) {
	if ( ! isset( $block['innerContent'] ) || ! is_array( $block['innerContent'] ) ) { return sally_services_fail( 'Divi content is malformed.', 'sally_services_draft_malformed' ); }
	foreach ( $block['innerContent'] as $index => $fragment ) {
		if ( null !== $fragment && '' !== trim( (string) $fragment ) ) { return sally_services_fail( 'Divi block contains unstructured innerContent at ' . $path . '.innerContent.' . $index . '.', 'sally_services_draft_unstructured' ); }
	}
	return true;
}

function sally_services_draft_manifest( $blocks, &$text, &$links ) {
	foreach ( $blocks as $block ) {
		$name = $block['blockName'] ?? '';
		if ( 'divi/text' === $name ) { $text[] = sally_services_decode_divi_text( (string) ( $block['attrs']['content']['innerContent']['desktop']['value'] ?? '' ) ); }
		if ( 'divi/button' === $name ) { $value = $block['attrs']['button']['innerContent']['desktop']['value'] ?? array(); if ( isset( $value['text'] ) ) { $text[] = sally_services_decode_divi_text( (string) $value['text'] ); } foreach ( array( 'linkUrl', 'url' ) as $key ) { if ( isset( $value[ $key ] ) ) { $links[] = (string) $value[ $key ]; break; } } }
		if ( 'divi/image' === $name ) { $value = $block['attrs']['image']['innerContent']['desktop']['value'] ?? array(); foreach ( array( 'src', 'url' ) as $key ) { if ( isset( $value[ $key ] ) ) { $links[] = (string) $value[ $key ]; break; } } }
		if ( ! empty( $block['innerBlocks'] ) ) { sally_services_draft_manifest( $block['innerBlocks'], $text, $links ); }
	}
}

function sally_services_draft_convert( $blocks, &$warnings, $path = 'content' ) {
	if ( ! is_array( $blocks ) ) { return sally_services_fail( 'Divi content is malformed.', 'sally_services_draft_malformed' ); }
	$out = array();
	foreach ( $blocks as $index => $block ) {
		$block_path = $path . '.blocks.' . $index;
		if ( ! is_array( $block ) || ! isset( $block['blockName'], $block['attrs'], $block['innerBlocks'] ) ) { return sally_services_fail( 'Divi content is malformed.', 'sally_services_draft_malformed' ); }
		$name = $block['blockName'];
		if ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) {
			$ok = sally_services_draft_inner_content_ok( $block, $warnings, $block_path );
			if ( is_wp_error( $ok ) ) { return $ok; }
		}
		if ( in_array( $name, array( 'divi/placeholder', 'divi/section', 'divi/row', 'divi/column' ), true ) ) {
			$children = sally_services_draft_convert( $block['innerBlocks'], $warnings, $block_path );
			if ( is_wp_error( $children ) ) { return $children; }
			sally_services_draft_collect_attrs( $block['attrs'], $block_path . '.attrs', $warnings, array() );
			$group = sally_services_group( $name, array(), $children );
			$out[] = $group;
		} elseif ( 'divi/text' === $name ) {
			$value = $block['attrs']['content']['innerContent']['desktop']['value'] ?? null;
			if ( ! is_string( $value ) || ! empty( $block['innerBlocks'] ) ) { return sally_services_fail( 'A Divi text module is malformed.', 'sally_services_draft_malformed' ); }
			$value = sally_services_decode_divi_text( $value );
			sally_services_draft_collect_attrs( $block['attrs'], $block_path . '.attrs', $warnings, array( $block_path . '.attrs.content.innerContent.desktop.value' ) );
			$out[] = array( 'blockName' => 'core/freeform', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => $value, 'innerContent' => array( $value ) );
		} elseif ( 'divi/image' === $name ) {
			$value = $block['attrs']['image']['innerContent']['desktop']['value'] ?? null;
			$url = is_array( $value ) ? ( $value['src'] ?? $value['url'] ?? null ) : null;
			if ( ! is_array( $value ) || ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url || ( isset( $value['src'], $value['url'] ) && $value['src'] !== $value['url'] ) ) { return sally_services_fail( 'A Divi image URL cannot be preserved safely.', 'sally_services_draft_unsafe_url' ); }
			$preserved = array( $block_path . '.attrs.image.innerContent.desktop.value.src', $block_path . '.attrs.image.innerContent.desktop.value.url', $block_path . '.attrs.image.innerContent.desktop.value.alt', $block_path . '.attrs.image.innerContent.desktop.value.id' );
			sally_services_draft_collect_attrs( $block['attrs'], $block_path . '.attrs', $warnings, $preserved );
			$alt = isset( $value['alt'] ) && is_string( $value['alt'] ) ? $value['alt'] : '';
			$id = isset( $value['id'] ) ? absint( $value['id'] ) : 0;
			$attrs = array( 'sizeSlug' => 'full' ); if ( $id ) { $attrs['id'] = $id; }
			$html = '<figure class="wp-block-image size-full"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/></figure>';
			$out[] = array( 'blockName' => 'core/image', 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
		} elseif ( 'divi/button' === $name ) {
			$value = $block['attrs']['button']['innerContent']['desktop']['value'] ?? null;
			$url = is_array( $value ) ? ( $value['linkUrl'] ?? $value['url'] ?? null ) : null;
			if ( ! is_array( $value ) || ! isset( $value['text'] ) || ! is_string( $value['text'] ) || ! is_string( $url ) || '' === $url || esc_url_raw( $url ) !== $url ) { return sally_services_fail( 'A Divi button cannot be preserved safely.', 'sally_services_draft_unsafe_button' ); }
			$target = $value['linkTarget'] ?? $value['target'] ?? ''; $rel = $value['rel'] ?? '';
			if ( ! is_string( $target ) || ! is_string( $rel ) || ! in_array( $target, array( '', 'off', 'on', '_self', '_blank' ), true ) ) { return sally_services_fail( 'A Divi button target or rel cannot be preserved safely.', 'sally_services_draft_unsafe_button' ); }
			$target = in_array( $target, array( 'on', '_blank' ), true ) ? '_blank' : '';
			$preserved = array( $block_path . '.attrs.button.innerContent.desktop.value.text', $block_path . '.attrs.button.innerContent.desktop.value.linkUrl', $block_path . '.attrs.button.innerContent.desktop.value.url', $block_path . '.attrs.button.innerContent.desktop.value.linkTarget', $block_path . '.attrs.button.innerContent.desktop.value.target', $block_path . '.attrs.button.innerContent.desktop.value.rel' );
			sally_services_draft_collect_attrs( $block['attrs'], $block_path . '.attrs', $warnings, $preserved );
			$attrs = array( 'url' => $url ); if ( $target ) { $attrs['linkTarget'] = $target; } if ( '' !== $rel ) { $attrs['rel'] = $rel; }
			$extra = $target ? ' target="_blank"' : ''; if ( '' !== $rel ) { $extra .= ' rel="' . esc_attr( $rel ) . '"'; }
			$button_text = sally_services_decode_divi_text( $value['text'] );
			$html = '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_attr( $url ) . '"' . $extra . '>' . esc_html( $button_text ) . '</a></div>';
			$out[] = array( 'blockName' => 'core/button', 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
		} elseif ( is_string( $name ) && 0 === strpos( $name, 'divi/' ) ) { return sally_services_fail( 'Unsupported Divi module: ' . $name, 'sally_services_draft_unsupported_module' );
		} else { $out[] = $block; }
	}
	return $out;
}

function sally_services_draft( $post_id ) {
	$post = get_post( $post_id );
	$original = get_post_meta( $post_id, SALLY_SERVICES_BACKUP_META, true );
	if ( ! $post || ! is_string( $original ) || '' === $original ) { return sally_services_fail( 'A same-clone original-content backup is required for draft mode.', 'sally_services_draft_no_backup' ); }
	$warnings = array(); $converted = sally_services_draft_convert( parse_blocks( $original ), $warnings );
	if ( is_wp_error( $converted ) ) { $converted->add_data( array( 'warnings' => $warnings ) ); return $converted; }
	$text = array(); $links = array(); sally_services_draft_manifest( parse_blocks( $original ), $text, $links );
	return array( 'mode' => 'draft', 'post_id' => (int) $post_id, 'content' => serialize_blocks( $converted ), 'warnings' => $warnings, 'text' => array_values( array_unique( $text ) ), 'links' => array_values( array_unique( $links ) ), 'visual_fidelity' => 'approximate: Divi styling and interactions are reported as warnings, not represented as unregistered block attributes.' );
}

if ( ! defined( 'SALLY_SERVICES_TEST' ) ) {
	$args = isset( $args ) && is_array( $args ) ? $args : array();
	if ( isset( $args[0] ) && 'draft' === $args[0] ) {
		$result = sally_services_draft( isset( $args[1] ) ? (int) $args[1] : 0 );
		if ( is_wp_error( $result ) ) { WP_CLI::error( wp_json_encode( array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); exit( 1 ); }
		WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	} else {
		$result = sally_services_migrate( isset( $args[0] ) ? (int) $args[0] : 0 );
		if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message(), $result->get_error_code() ); exit( 1 ); }
		WP_CLI::success( 'already_migrated' === $result['status'] ? 'Services page is already migrated; no changes made.' : 'Services page migrated to native blocks with an original-content backup.' );
	}
}

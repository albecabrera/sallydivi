<?php
/** Run with WP-CLI eval-file; no database writes. */
require_once WP_CONTENT_DIR . '/themes/sally_theme/inc/migration.php';

$text = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Editable text</p>"}}}} /-->';
$result = sally_theme_convert_divi_content( $text );
if ( is_wp_error( $result ) || false === strpos( $result, '<p>Editable text</p>' ) || false === strpos( $result, 'wp:freeform' ) ) {
	WP_CLI::error( 'Text conversion failed.' );
}
$wrapped = '<!-- wp:divi/placeholder -->' . $text . '<!-- /wp:divi/placeholder -->';
$wrapped_result = sally_theme_convert_divi_content( $wrapped );
if ( is_wp_error( $wrapped_result ) || false === strpos( $wrapped_result, '<p>Editable text</p>' ) || false !== strpos( $wrapped_result, 'wp:divi/' ) ) {
	WP_CLI::error( 'A plain Divi placeholder must preserve editable child content.' );
}
$raw = '<!-- wp:divi/placeholder -->Important unstructured content' . $text . '<!-- /wp:divi/placeholder -->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $raw ) ) ) {
	WP_CLI::error( 'Unstructured placeholder content must not be silently discarded.' );
}
$ordinary = "\n<p>Ordinary WordPress content</p>\n";
$ordinary_result = sally_theme_convert_divi_content( $ordinary );
if ( is_wp_error( $ordinary_result ) || $ordinary_result !== $ordinary || false === strpos( $ordinary_result, 'Ordinary WordPress content' ) ) {
	WP_CLI::error( 'Ordinary non-Divi content and whitespace must be preserved.' );
}
$non_self_closing_text = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Text</p>"}}}} -->Unexpected child<!-- /wp:divi/text -->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $non_self_closing_text ) ) ) {
	WP_CLI::error( 'Non-self-closing Divi text with content must be rejected.' );
}
$styled = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Text</p>"}},"decoration":{"bodyFont":{}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $styled ) ) ) {
	WP_CLI::error( 'Styled Divi text must not be silently stripped.' );
}
$unsupported = '<!-- wp:divi/contact-form /-->';
$result = sally_theme_convert_divi_content( $unsupported );
if ( ! is_wp_error( $result ) || 'unsupported_divi_block' !== $result->get_error_code() ) {
	WP_CLI::error( 'Unsupported Divi modules must not be silently discarded.' );
}
$image = '<!-- wp:divi/image {"image":{"innerContent":{"desktop":{"value":{"src":"https://example.com/photo.jpg","alt":"A photo","id":"42"}}}}} /-->';
$image_result = sally_theme_convert_divi_content( $image );
$image_blocks = is_wp_error( $image_result ) ? array() : parse_blocks( $image_result );
if ( is_wp_error( $image_result ) || empty( $image_blocks[0] ) || 'core/image' !== $image_blocks[0]['blockName'] || false === strpos( $image_result, 'wp:image' ) || false === strpos( $image_result, 'https://example.com/photo.jpg' ) || false === strpos( $image_result, 'A photo' ) || false === strpos( $image_result, 'wp-image-42' ) ) {
	WP_CLI::error( 'A simple Divi image must preserve URL, alt text and attachment ID.' );
}
$button = '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Learn more","linkUrl":"https://example.com/about","linkTarget":"on","rel":"nofollow"}}}}} /-->';
$button_result = sally_theme_convert_divi_content( $button );
$button_blocks = is_wp_error( $button_result ) ? array() : parse_blocks( $button_result );
if ( is_wp_error( $button_result ) || empty( $button_blocks[0] ) || 'core/button' !== $button_blocks[0]['blockName'] || false === strpos( $button_result, 'wp:button' ) || false === strpos( $button_result, 'Learn more' ) || false === strpos( $button_result, 'https://example.com/about' ) || false === strpos( $button_result, 'linkTarget":"_blank' ) || false === strpos( $button_result, '"rel":"nofollow' ) ) {
	WP_CLI::error( 'A simple Divi button must preserve label, URL, target and rel.' );
}
$conflicting_image = '<!-- wp:divi/image {"image":{"innerContent":{"desktop":{"value":{"src":"https://example.com/a.jpg","url":"https://example.com/b.jpg"}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $conflicting_image ) ) ) {
	WP_CLI::error( 'Conflicting Divi image URLs must be rejected.' );
}
$unsafe_image = '<!-- wp:divi/image {"image":{"innerContent":{"desktop":{"value":{"src":"javascript:alert(1)"}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $unsafe_image ) ) ) {
	WP_CLI::error( 'Unsafe Divi image URLs must be rejected.' );
}
$zero_image_id = '<!-- wp:divi/image {"image":{"innerContent":{"desktop":{"value":{"src":"https://example.com/photo.jpg","id":0}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $zero_image_id ) ) ) {
	WP_CLI::error( 'Zero Divi attachment IDs must be rejected.' );
}
$conflicting_button = '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Learn","url":"https://example.com/a","linkUrl":"https://example.com/b"}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $conflicting_button ) ) ) {
	WP_CLI::error( 'Conflicting Divi button URLs must be rejected.' );
}
$unsafe_button = '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Learn","url":"javascript:alert(1)"}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $unsafe_button ) ) ) {
	WP_CLI::error( 'Unsafe Divi button URLs must be rejected.' );
}
$conflicting_target = '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Learn","url":"https://example.com","target":"_self","linkTarget":"_blank"}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $conflicting_target ) ) ) {
	WP_CLI::error( 'Conflicting Divi button targets must be rejected.' );
}
$styled_image = '<!-- wp:divi/image {"image":{"innerContent":{"desktop":{"value":{"src":"https://example.com/photo.jpg"}}}},"module":{"decoration":{"border":{}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $styled_image ) ) ) {
	WP_CLI::error( 'Styled Divi images must not be silently stripped.' );
}
$malformed_button = '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Learn","url":42}}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $malformed_button ) ) ) {
	WP_CLI::error( 'Malformed Divi button attributes must be rejected.' );
}
WP_CLI::success( 'Divi conversion preserves text, simple images and buttons, and rejects unsafe modules.' );

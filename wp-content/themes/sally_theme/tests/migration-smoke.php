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
$styled = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Text</p>"}},"decoration":{"bodyFont":{}}}} /-->';
if ( ! is_wp_error( sally_theme_convert_divi_content( $styled ) ) ) {
	WP_CLI::error( 'Styled Divi text must not be silently stripped.' );
}
$unsupported = '<!-- wp:divi/contact-form /-->';
$result = sally_theme_convert_divi_content( $unsupported );
if ( ! is_wp_error( $result ) || 'unsupported_divi_block' !== $result->get_error_code() ) {
	WP_CLI::error( 'Unsupported Divi modules must not be silently discarded.' );
}
WP_CLI::success( 'Divi conversion preserves text and rejects unsupported modules.' );

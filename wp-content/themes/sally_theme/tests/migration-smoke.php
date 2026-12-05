<?php
/** Run with WP-CLI eval-file; no database writes. */
require_once WP_CONTENT_DIR . '/themes/sally_theme/inc/migration.php';

$text = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Editable text</p>"}}}} /-->';
$result = sally_theme_convert_divi_content( $text );
if ( is_wp_error( $result ) || false === strpos( $result, '<p>Editable text</p>' ) || false === strpos( $result, 'wp:freeform' ) ) {
	WP_CLI::error( 'Text conversion failed.' );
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

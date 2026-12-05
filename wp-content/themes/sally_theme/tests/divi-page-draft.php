<?php
/** Read-only Divi page draft CLI tests. */
define( 'SALLY_DIVI_PAGE_DRAFT_TEST', true );
define( 'SALLY_SERVICES_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/divi-page-draft.php';
function sally_divi_draft_test_fail( $message ) { WP_CLI::error( $message ); exit( 1 ); }
$warnings = array();
$converted = sally_services_draft_convert( parse_blocks( '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Editable</p>"}}},"module":{"decoration":{"bodyFont":{"font":"Arial"}}}} /-->' ), $warnings );
if ( is_wp_error( $converted ) || false === strpos( serialize_blocks( $converted ), 'Editable' ) || empty( $warnings ) ) { sally_divi_draft_test_fail( 'Synthetic text conversion did not preserve editable content and warnings.' ); }
$button = sally_services_draft_convert( parse_blocks( '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Go","linkUrl":"https://example.test/go","linkTarget":"on","rel":"nofollow"}}}}} /-->' ), $warnings );
if ( is_wp_error( $button ) || false === strpos( serialize_blocks( $button ), 'target="_blank"' ) || false === strpos( serialize_blocks( $button ), 'rel="nofollow"' ) ) { sally_divi_draft_test_fail( 'Synthetic button conversion did not preserve interaction semantics.' ); }
$unsupported = sally_divi_page_draft_report_from_content( 42, 'fixture', '<!-- wp:divi/contact-form /-->' );
if ( ! is_wp_error( $unsupported ) || 'sally_services_draft_unsupported_module' !== $unsupported->get_error_code() ) { sally_divi_draft_test_fail( 'Unsupported modules were not rejected fail-closed.' ); }
foreach ( array( 987550703, 987550700 ) as $id ) {
	$report = sally_divi_page_draft( $id );
	if ( is_wp_error( $report ) || 'draft' !== $report['mode'] || empty( $report['content'] ) || empty( $report['page']['slug'] ) || ! array_key_exists( 'text', $report['manifest'] ) || ! array_key_exists( 'links', $report['manifest'] ) ) { sally_divi_draft_test_fail( 'Actual published page draft report was not produced for ' . $id . '.' ); }
	$original_text = array(); $original_links = array(); sally_services_draft_manifest( parse_blocks( get_post( $id )->post_content ), $original_text, $original_links );
	if ( array_values( array_unique( $original_text ) ) !== $report['manifest']['text'] || array_values( array_unique( $original_links ) ) !== $report['manifest']['links'] ) { sally_divi_draft_test_fail( 'Manifest differs from the same original page for ' . $id . '.' ); }
}
$before = array(); foreach ( array( 987550703, 987550700 ) as $id ) { $before[ $id ] = get_post( $id )->post_content; }
$bad = sally_divi_page_draft( 987550596 );
if ( ! is_wp_error( $bad ) || 'sally_divi_page_draft_wrong_page' !== $bad->get_error_code() ) { sally_divi_draft_test_fail( 'Invalid page ID was not rejected.' ); }
foreach ( $before as $id => $content ) { if ( get_post( $id )->post_content !== $content ) { sally_divi_draft_test_fail( 'Draft workflow changed source content.' ); } }
WP_CLI::success( 'Divi page draft tests passed: fixtures, actual pages, unsupported module, invalid ID and no-write state.' );

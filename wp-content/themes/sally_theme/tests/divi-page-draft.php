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
$unsupported = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/code /-->' );
if ( ! is_array( $unsupported ) || 'partial' !== $unsupported['mode'] || empty( $unsupported['errors'][0]['code'] ) || 'sally_about_unsupported_code' !== $unsupported['errors'][0]['code'] ) { sally_divi_draft_test_fail( 'Unsupported modules were not rejected fail-closed.' ); }
$unsafe_button = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Unsafe","linkUrl":"javascript:alert(1)"}}}}} /-->' );
if ( ! is_array( $unsafe_button ) || 'partial' !== $unsafe_button['mode'] || empty( $unsafe_button['errors'][0]['code'] ) || 'sally_about_unsafe_button' !== $unsafe_button['errors'][0]['code'] || false !== strpos( $unsafe_button['content'], 'javascript:' ) ) { sally_divi_draft_test_fail( 'Unsafe JavaScript button was not reported as a safe partial without serializing its URL.' ); }
$about_fixture = array(
	'<!-- wp:divi/heading {"title":{"innerContent":{"desktop":{"value":"Heading"}},"decoration":{"font":{"font":{"desktop":{"value":{"headingLevel":"h2"}}}}}}} /-->',
	'<!-- wp:divi/number-counter {"title":{"innerContent":{"desktop":{"value":"Years"}}},"number":{"innerContent":{"desktop":{"value":"10+"}}}} /-->',
);
$reviewed_empty = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/code {"builderVersion":"5.4.1"} /-->', 'reviewed' );
if ( ! is_array( $reviewed_empty ) || 'reviewed' !== $reviewed_empty['mode'] || empty( $reviewed_empty['warnings'][0]['code'] ) || 'sally_about_reviewed_empty_code_omitted' !== $reviewed_empty['warnings'][0]['code'] ) { sally_divi_draft_test_fail( 'Reviewed mode did not explicitly omit verified empty code.' ); }
$reviewed_code = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/code {"builderVersion":"5.4.1","code":{"innerContent":{"desktop":{"value":"<script>alert(1)</script>"}}}} /-->', 'reviewed' );
if ( ! is_array( $reviewed_code ) || 'partial' !== $reviewed_code['mode'] || empty( $reviewed_code['errors'][0]['code'] ) || 'sally_about_unsupported_code' !== $reviewed_code['errors'][0]['code'] ) { sally_divi_draft_test_fail( 'Reviewed mode did not reject nonempty code.' ); }
$reviewed_button = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"No destination"}}}}} /-->', 'reviewed' );
if ( ! is_array( $reviewed_button ) || 'reviewed' !== $reviewed_button['mode'] || false === strpos( $reviewed_button['content'], 'No destination' ) || empty( $reviewed_button['warnings'][0]['code'] ) || 'sally_about_reviewed_button_no_destination' !== $reviewed_button['warnings'][0]['code'] ) { sally_divi_draft_test_fail( 'Reviewed mode did not preserve a text-only button with an explicit warning.' ); }
$reviewed_unsafe = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Unsafe","linkUrl":"javascript:alert(1)"}}}}} /-->', 'reviewed' );
if ( ! is_array( $reviewed_unsafe ) || 'partial' !== $reviewed_unsafe['mode'] || empty( $reviewed_unsafe['errors'][0]['code'] ) || 'sally_about_unsafe_button' !== $reviewed_unsafe['errors'][0]['code'] || false !== strpos( $reviewed_unsafe['content'], 'javascript:' ) ) { sally_divi_draft_test_fail( 'Reviewed mode accepted an unsafe button URL.' ); }
foreach ( $about_fixture as $fixture ) { $converted = sally_about_convert( parse_blocks( $fixture ), $warnings, $errors ); if ( is_wp_error( $converted ) || false === strpos( serialize_blocks( $converted ), 'Heading' ) && false === strpos( serialize_blocks( $converted ), '10+' ) ) { sally_divi_draft_test_fail( 'About native component conversion did not preserve editable data.' ); } }
foreach ( array( 987550703, 987550700, 987550606 ) as $id ) {
	$report = sally_divi_page_draft( $id );
	if ( is_wp_error( $report ) || ! in_array( $report['mode'], array( 'draft', 'partial' ), true ) || empty( $report['content'] ) || empty( $report['page']['slug'] ) || ! array_key_exists( 'text', $report['manifest'] ) || ! array_key_exists( 'links', $report['manifest'] ) ) { sally_divi_draft_test_fail( 'Actual published page draft report was not produced for ' . $id . '.' ); }
	$original_text = array(); $original_links = array(); if ( 987550606 === $id ) { sally_about_manifest( parse_blocks( get_post( $id )->post_content ), $original_text, $original_links ); } else { sally_services_draft_manifest( parse_blocks( get_post( $id )->post_content ), $original_text, $original_links ); }
	if ( array_values( array_unique( $original_text ) ) !== $report['manifest']['text'] || array_values( array_unique( $original_links ) ) !== $report['manifest']['links'] ) { sally_divi_draft_test_fail( 'Manifest differs from the same original page for ' . $id . '.' ); }
	if ( 987550606 === $id && ( 'partial' !== $report['mode'] || empty( $report['errors'] ) ) ) { sally_divi_draft_test_fail( 'About page must report its unsupported code module as partial.' ); }
}
$strict_before = sally_divi_page_draft_report_from_content( 42, 'ueber-uns', '<!-- wp:divi/code {"builderVersion":"5.4.1"} /-->' );
if ( ! is_array( $strict_before ) || 'partial' !== $strict_before['mode'] || empty( $strict_before['errors'] ) ) { sally_divi_draft_test_fail( 'Default strict mode changed.' ); }
$before = array(); foreach ( array( 987550703, 987550700, 987550606 ) as $id ) { $before[ $id ] = get_post( $id )->post_content; }
$reviewed_actual = sally_divi_page_draft( 987550606, 'reviewed' );
$reviewed_text = array(); $reviewed_links = array(); sally_about_manifest( parse_blocks( get_post( 987550606 )->post_content ), $reviewed_text, $reviewed_links );
if ( is_wp_error( $reviewed_actual ) || 'reviewed' !== $reviewed_actual['mode'] || array_values( array_unique( $reviewed_text ) ) !== $reviewed_actual['manifest']['text'] || array_values( array_unique( $reviewed_links ) ) !== $reviewed_actual['manifest']['links'] ) { sally_divi_draft_test_fail( 'Reviewed About manifest differs from the same-clone source.' ); }
$bad = sally_divi_page_draft( 987550596 );
if ( ! is_wp_error( $bad ) || 'sally_divi_page_draft_wrong_page' !== $bad->get_error_code() || 'Only the published onlinekurs (ID 987550703), wechseljahrecoaching (ID 987550700), or ueber-uns (ID 987550606) page is supported.' !== $bad->get_error_message() ) { sally_divi_draft_test_fail( 'Invalid page ID was not rejected with the complete supported-page message.' ); }
foreach ( $before as $id => $content ) { if ( get_post( $id )->post_content !== $content ) { sally_divi_draft_test_fail( 'Draft workflow changed source content.' ); } }
WP_CLI::success( 'Divi page draft tests passed: fixtures, actual pages, unsupported module, invalid ID and no-write state.' );

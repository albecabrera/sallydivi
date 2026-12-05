<?php
/** Public-CLI contract tests for the bounded preview offer migration. */
define( 'SALLY_PREVIEW_OFFER_MIGRATION_TEST', true );
define( 'SALLY_DIVI_PAGE_DRAFT_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/preview-offer-migration.php';
function sally_preview_offer_test_fail( $message ) { WP_CLI::error( $message ); exit( 1 ); }
$before = array();
foreach ( SALLY_PREVIEW_OFFER_PAGES as $slug => $id ) {
	$post = get_post( $id );
	if ( ! $post || $post->post_name !== $slug || 'publish' !== $post->post_status ) { sally_preview_offer_test_fail( 'Published target identity is invalid.' ); }
	$before[ $id ] = array( 'content' => $post->post_content, 'hash' => hash( 'sha256', $post->post_content ), 'backup' => get_post_meta( $id, SALLY_PREVIEW_OFFER_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_OFFER_HASH_META, true ) );
}
$guard = sally_services_assert_preview();
if ( ! is_wp_error( $guard ) && ! getenv( 'SALLY_THEME_PREVIEW_MARKER' ) ) { sally_preview_offer_test_fail( 'Guard unexpectedly passed without explicit proof.' ); }
$unsupported = sally_divi_page_draft_report_from_content( 42, 'onlinekurs', '<!-- wp:divi/contact-form /-->' );
if ( ! is_wp_error( $unsupported ) || 'sally_services_draft_unsupported_module' !== $unsupported->get_error_code() ) { sally_preview_offer_test_fail( 'Unsupported Divi input was not rejected fail-closed.' ); }
foreach ( array( 'onlinekurs', 'wechseljahrecoaching' ) as $slug ) {
	$state = $before[ SALLY_PREVIEW_OFFER_PAGES[ $slug ] ];
	$source = '' !== (string) $state['backup'] ? $state['backup'] : $state['content'];
	$report = sally_preview_offer_report( SALLY_PREVIEW_OFFER_PAGES[ $slug ], $slug, $source );
	if ( is_wp_error( $report ) || empty( $report['content'] ) || 'unverified' !== $report['parity'] ) { sally_preview_offer_test_fail( 'Read-only native report failed for ' . $slug . '.' ); }
	$expected = 'onlinekurs' === $slug ? 258 : 154;
	if ( $expected !== count( $report['warnings'] ) ) { sally_preview_offer_test_fail( $slug . ' warning count changed unexpectedly.' ); }
	$valid = sally_preview_offer_validate_blocks( parse_blocks( $report['content'] ) );
	if ( is_wp_error( $valid ) ) { sally_preview_offer_test_fail( 'Generated blocks are not registered core blocks.' ); }
}
if ( ! getenv( 'SALLY_THEME_PREVIEW_MARKER' ) ) {
	$rejected = sally_preview_offer_migrate();
	if ( ! is_wp_error( $rejected ) || 'sally_services_not_isolated' !== $rejected->get_error_code() ) { sally_preview_offer_test_fail( 'Unproven preview was not rejected.' ); }
	foreach ( $before as $id => $state ) { $post = get_post( $id ); if ( $post->post_content !== $state['content'] || get_post_meta( $id, SALLY_PREVIEW_OFFER_BACKUP_META, true ) !== $state['backup'] || get_post_meta( $id, SALLY_PREVIEW_OFFER_HASH_META, true ) !== $state['record'] ) { sally_preview_offer_test_fail( 'Rejection changed clone data.' ); } }
}
WP_CLI::success( 'Preview offer migration contract tests passed: reports, schema validation and rejection invariants verified.' );

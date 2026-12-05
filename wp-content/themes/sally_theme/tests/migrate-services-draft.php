<?php
/** Read-only draft/report mode tests against the isolated clone backup. */
define( 'SALLY_SERVICES_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/migrate-services.php';
function sally_draft_test_fail( $message ) { WP_CLI::error( $message ); exit( 1 ); }
$before = get_post( SALLY_SERVICES_POST_ID );
$before_meta = get_post_meta( SALLY_SERVICES_POST_ID, SALLY_SERVICES_BACKUP_META, true );
$before_count = wp_count_posts( 'page' )->publish;
$report = sally_services_draft( SALLY_SERVICES_POST_ID );
if ( is_wp_error( $report ) || 'draft' !== $report['mode'] || empty( $report['content'] ) || empty( $report['warnings'] ) ) { sally_draft_test_fail( 'Actual Services draft report was not produced.' ); }
$original_blocks = parse_blocks( $before_meta );
$expected_text = array(); $expected_links = array(); sally_services_draft_manifest( $original_blocks, $expected_text, $expected_links );
if ( array_values( array_unique( $expected_text ) ) !== $report['text'] || array_values( array_unique( $expected_links ) ) !== $report['links'] ) { sally_draft_test_fail( 'Draft text or links differ from the same-clone original backup.' ); }
$fixture = sally_services_draft_convert( parse_blocks( '<!-- wp:divi/button {"button":{"innerContent":{"desktop":{"value":{"text":"Go","linkUrl":"https://example.test/go","linkTarget":"on","rel":"nofollow"}}}}} /-->' ), $warnings );
if ( is_wp_error( $fixture ) || false === strpos( serialize_blocks( $fixture ), 'target="_blank"' ) || false === strpos( serialize_blocks( $fixture ), 'rel="nofollow"' ) ) { sally_draft_test_fail( 'Button target and rel semantics were not preserved.' ); }
$error = sally_services_draft_convert( parse_blocks( '<!-- wp:divi/contact-form /-->' ), $warnings );
if ( ! is_wp_error( $error ) || 'sally_services_draft_unsupported_module' !== $error->get_error_code() ) { sally_draft_test_fail( 'Unsupported draft behavior did not return an error.' ); }
$after = get_post( SALLY_SERVICES_POST_ID );
if ( $after->post_content !== $before->post_content || get_post_meta( SALLY_SERVICES_POST_ID, SALLY_SERVICES_BACKUP_META, true ) !== $before_meta || wp_count_posts( 'page' )->publish !== $before_count ) { sally_draft_test_fail( 'Draft success or error mutated database state.' ); }
WP_CLI::success( 'Read-only draft tests passed: original text/links, warnings, target/rel, errors and no-write state.' );

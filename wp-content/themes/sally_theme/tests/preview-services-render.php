<?php
/**
 * Prepare and render the Services draft in the isolated preview only.
 *
 * The isolation guard is deliberately the first operation that can precede a
 * write. The original content is retained in the clone as post meta; the
 * source database is never opened by this script.
 */
const SALLY_SERVICES_RENDER_POST_ID = 987550596;
const SALLY_SERVICES_RENDER_BACKUP_META = '_sally_theme_services_original';

define( 'SALLY_SERVICES_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/migrate-services.php';

function sally_services_render_fail( $message, $code = 'sally_services_render_failed' ) {
	$payload = wp_json_encode( array( 'error' => $code, 'message' => $message ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	fwrite( STDERR, $payload . PHP_EOL );
	WP_CLI::error( $message );
	exit( 1 );
}

$guard = sally_services_assert_preview();
if ( is_wp_error( $guard ) ) {
	sally_services_render_fail( $guard->get_error_message(), $guard->get_error_code() );
}

$post = get_post( SALLY_SERVICES_RENDER_POST_ID );
if ( ! $post || 'publish' !== $post->post_status || 'services' !== $post->post_name ) {
	sally_services_render_fail( 'Services page identity or status does not match.', 'sally_services_wrong_post' );
}

$before_content = (string) $post->post_content;
$backup = get_post_meta( SALLY_SERVICES_RENDER_POST_ID, SALLY_SERVICES_RENDER_BACKUP_META, true );
$created_backup = false;
if ( ! is_string( $backup ) || '' === $backup ) {
	$backup = $before_content;
	if ( '' === $backup ) {
		sally_services_render_fail( 'Services page has no original content to back up.', 'sally_services_render_no_content' );
	}
	global $wpdb;
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		sally_services_render_fail( 'Could not begin the clone-only backup transaction.', 'sally_services_render_transaction_failed' );
	}
	$added = add_post_meta( SALLY_SERVICES_RENDER_POST_ID, SALLY_SERVICES_RENDER_BACKUP_META, $backup, true );
	if ( false === $added || false === $wpdb->query( 'COMMIT' ) ) {
		$wpdb->query( 'ROLLBACK' );
		sally_services_render_fail( 'Could not retain the clone-only original-content backup.', 'sally_services_render_backup_failed' );
	}
	$created_backup = true;
	$backup = get_post_meta( SALLY_SERVICES_RENDER_POST_ID, SALLY_SERVICES_RENDER_BACKUP_META, true );
	if ( ! is_string( $backup ) || '' === $backup ) {
		sally_services_render_fail( 'The clone-only original-content backup could not be read back.', 'sally_services_render_backup_failed' );
	}
}

$report = sally_services_draft( SALLY_SERVICES_RENDER_POST_ID );
if ( is_wp_error( $report ) ) {
	sally_services_render_fail( $report->get_error_message(), $report->get_error_code() );
}
if ( 'draft' !== ( $report['mode'] ?? '' ) || empty( $report['content'] ) ) {
	sally_services_render_fail( 'The native-block Services draft was not produced.', 'sally_services_render_no_draft' );
}

$updated = wp_update_post( array( 'ID' => SALLY_SERVICES_RENDER_POST_ID, 'post_content' => $report['content'] ), true );
if ( is_wp_error( $updated ) || false === $updated ) {
	sally_services_render_fail( 'Could not render the draft in the clone.', 'sally_services_render_update_failed' );
}
clean_post_cache( SALLY_SERVICES_RENDER_POST_ID );

$after_backup = get_post_meta( SALLY_SERVICES_RENDER_POST_ID, SALLY_SERVICES_RENDER_BACKUP_META, true );
if ( ! is_string( $after_backup ) || '' === $after_backup || hash( 'sha256', $after_backup ) !== hash( 'sha256', $backup ) ) {
	sally_services_render_fail( 'The original-content backup changed while rendering.', 'sally_services_render_backup_changed' );
}

$report['created_backup'] = $created_backup;
$report['backup_sha256'] = hash( 'sha256', $backup );
$report['rendered_sha256'] = hash( 'sha256', (string) get_post( SALLY_SERVICES_RENDER_POST_ID )->post_content );
$report['backup_retained'] = true;
$report['warning_count'] = count( $report['warnings'] );
$report['visual_fidelity'] = 'approximate: Divi styling and interactions are reported as warnings, not represented as unregistered block attributes.';
WP_CLI::line( wp_json_encode( $report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

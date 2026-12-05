<?php
/** Public CLI contract tests for the bounded reviewed About migration. */
if ( ! getenv( 'SALLY_THEME_PREVIEW_MARKER' ) ) {
	define( 'SALLY_SERVICES_TEST', true );
	require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/migrate-services.php';
	if ( ! is_wp_error( sally_services_assert_preview() ) ) { WP_CLI::error( 'Invalid proof unexpectedly passed.' ); }
	WP_CLI::success( 'Invalid clone proof rejected before fixture writes.' );
	exit( 0 );
}
$stage = getenv( 'SALLY_PREVIEW_ABOUT_STAGE' ) ?: 'success';
$slug = 'preview-about-fixture';
$tricky = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Quotes \\"Q\\" and slash C:\\\\path\\\\name</p>"}}}} /-->';
$id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => 'Disposable About', 'post_content' => $tricky ) ), true );
if ( is_wp_error( $id ) ) { WP_CLI::error( 'Could not create disposable fixture.' ); }
define( 'SALLY_PREVIEW_ABOUT_MIGRATION_TEST', true );
define( 'SALLY_PREVIEW_ABOUT_TEST_PAGES', array( $slug => (int) $id ) );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/preview-about-migration.php';
$fail = static function ( $message ) use ( $id ) { wp_delete_post( $id, true ); WP_CLI::error( $message ); };
wp_cache_delete( 'page', 'counts' );
$before_count = wp_count_posts( 'page' )->publish;
$before = array( 'content' => get_post( $id )->post_content, 'backup' => get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) );
if ( 'success' === $stage ) {
	$actual_post = get_post( 987550606 );
	$actual_backup = get_post_meta( 987550606, SALLY_PREVIEW_ABOUT_BACKUP_META, true );
	$actual_source = '' !== (string) $actual_backup ? $actual_backup : $actual_post->post_content;
	$actual = sally_preview_about_report( 987550606, 'ueber-uns', $actual_source );
	if ( is_wp_error( $actual ) || 981 !== count( $actual['warnings'] ) || 'unverified' !== $actual['parity'] || false === strpos( wp_json_encode( $actual['warnings'] ), 'sally_about_reviewed_empty_code_omitted' ) || false === strpos( wp_json_encode( $actual['warnings'] ), 'sally_about_reviewed_button_no_destination' ) ) { $fail( 'Reviewed About report did not preserve all 981 warnings.' ); }
	$result = sally_preview_about_migrate();
	if ( is_wp_error( $result ) || 'migrated' !== $result['status'] ) { $fail( 'Valid disposable-fixture migration failed.' ); }
	$backup = get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true );
	if ( $backup !== $before['content'] || hash( 'sha256', $backup ) !== json_decode( get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ), true )['original_hash'] || false === strpos( get_post( $id )->post_content, 'Quotes' ) ) { $fail( 'Exact quote/backslash backup or migrated content did not round-trip.' ); }
	$again = sally_preview_about_migrate(); if ( is_wp_error( $again ) || 'already_migrated' !== $again['status'] ) { $fail( 'Migration was not idempotent: ' . ( is_wp_error( $again ) ? $again->get_error_code() : wp_json_encode( $again ) ) ); }
	$upgraded_content = get_post( $id )->post_content; $original_backup = $backup;
	$old_content = '<!-- wp:paragraph --><p>Old reviewed draft</p><!-- /wp:paragraph -->';
	wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $old_content ) ), true );
	$old_record = array( 'original_hash' => hash( 'sha256', $original_backup ), 'migrated_hash' => hash( 'sha256', $old_content ) );
	update_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, wp_json_encode( $old_record ) );
	sally_preview_about_clear_caches( array( $id ) );
	$upgrade = sally_preview_about_migrate();
	if ( is_wp_error( $upgrade ) || 'migrated' !== $upgrade['status'] || get_post( $id )->post_content !== $upgraded_content || get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ) !== $original_backup || hash( 'sha256', $upgraded_content ) !== json_decode( get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ), true )['migrated_hash'] ) { $fail( 'Stale intact reviewed version was not upgraded from retained backup.' ); }
	$again = sally_preview_about_migrate(); if ( is_wp_error( $again ) || 'already_migrated' !== $again['status'] ) { $fail( 'Upgraded About version was not idempotent.' ); }
} elseif ( 'edit' === $stage || 'tamper' === $stage ) {
	if ( is_wp_error( sally_preview_about_migrate() ) ) { $fail( 'Fixture migration failed.' ); }
	if ( 'edit' === $stage ) { wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => '<p>Human edit</p>' ) ), true ); $expected = 'sally_preview_about_changed'; } else { update_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, 'tampered backup' ); $expected = 'sally_preview_about_invalid_metadata'; }
	sally_preview_about_clear_caches( array( $id ) );
	$snapshot = array( get_post( $id )->post_content, get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) );
	$result = sally_preview_about_migrate(); if ( ! is_wp_error( $result ) || $expected !== $result->get_error_code() || $snapshot !== array( get_post( $id )->post_content, get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) ) ) { $fail( 'Edited or tampered state was not rejected without writes.' ); }
} elseif ( in_array( $stage, array( 'upgrade_after_backup', 'upgrade_after_update' ), true ) ) {
	if ( is_wp_error( sally_preview_about_migrate() ) ) { $fail( 'Could not seed previous migration for upgrade rollback.' ); }
	$old_content = '<!-- wp:paragraph --><p>Old reviewed draft</p><!-- /wp:paragraph -->';
	wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $old_content ) ), true );
	$backup = get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true );
	update_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, wp_json_encode( array( 'original_hash' => hash( 'sha256', $backup ), 'migrated_hash' => hash( 'sha256', $old_content ) ) ) );
	sally_preview_about_clear_caches( array( $id ) );
	$snapshot = array( get_post( $id )->post_content, get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) );
	putenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL=' . substr( $stage, strlen( 'upgrade_' ) ) );
	$result = sally_preview_about_migrate(); putenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL' );
	wp_cache_delete( 'page', 'counts' );
	if ( ! is_wp_error( $result ) || 'sally_preview_about_injected_failure' !== $result->get_error_code() || $before_count !== wp_count_posts( 'page' )->publish || $snapshot !== array( get_post( $id )->post_content, get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) ) ) { $fail( 'Upgrade rollback failed to restore exact old content, backup, metadata, or counts.' ); }
} else {
	putenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL=' . $stage );
	$result = sally_preview_about_migrate();
	wp_cache_delete( 'page', 'counts' );
	$after_count = wp_count_posts( 'page' )->publish;
	if ( ! is_wp_error( $result ) || 'sally_preview_about_injected_failure' !== $result->get_error_code() || $after_count !== $before_count ) { $fail( 'Injected failure did not preserve counters: ' . $before_count . ' vs ' . $after_count . ' code=' . ( is_wp_error( $result ) ? $result->get_error_code() : 'not-error' ) ); }
	if ( $before !== array( 'content' => get_post( $id )->post_content, 'backup' => get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) ) ) { $fail( 'Rollback did not restore exact content/meta/cache-visible state.' ); }
}
wp_delete_post( $id, true );
WP_CLI::success( 'Disposable About migration contract passed: proof, warnings, schema, rollback, tamper detection and idempotency.' );

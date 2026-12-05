<?php
/**
 * Preview-only reviewed migration of the published Über mich page.
 *
 * This command is bounded to the session-owned isolated preview and never
 * activates a theme or writes to the source site/database.
 *
 * @package Sally_Theme
 */

if ( ! defined( 'SALLY_SERVICES_TEST' ) ) { define( 'SALLY_SERVICES_TEST', true ); }
if ( ! defined( 'SALLY_DIVI_PAGE_DRAFT_TEST' ) ) { define( 'SALLY_DIVI_PAGE_DRAFT_TEST', true ); }
require_once __DIR__ . '/divi-page-draft.php';

const SALLY_PREVIEW_ABOUT_PAGE_ID = 987550606;
const SALLY_PREVIEW_ABOUT_SLUG = 'ueber-uns';
const SALLY_PREVIEW_ABOUT_BACKUP_META = '_sally_theme_about_original';
const SALLY_PREVIEW_ABOUT_HASH_META = '_sally_theme_about_hash';

function sally_preview_about_fail( $message, $code, $data = array() ) { return new WP_Error( $code, $message, $data ); }
function sally_preview_about_page() {
	if ( defined( 'SALLY_PREVIEW_ABOUT_TEST_PAGES' ) ) { return SALLY_PREVIEW_ABOUT_TEST_PAGES; }
	return array( SALLY_PREVIEW_ABOUT_SLUG => SALLY_PREVIEW_ABOUT_PAGE_ID );
}

function sally_preview_about_injected_failure( $stage ) {
	foreach ( array( getenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL' ), getenv( 'SALLY_THEME_MIGRATION_INJECT_FAILURE' ), getenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL_AFTER' ) ) as $value ) {
		if ( ! is_string( $value ) || '' === $value ) { continue; }
		$parts = explode( ':', $value, 2 );
		if ( $parts[0] === $stage && ( ! isset( $parts[1] ) || '' === $parts[1] || SALLY_PREVIEW_ABOUT_SLUG === $parts[1] ) ) { return true; }
	}
	return false;
}

function sally_preview_about_clear_caches( $post_ids ) {
	foreach ( array_unique( array_map( 'absint', $post_ids ) ) as $post_id ) {
		clean_post_cache( $post_id );
		wp_cache_delete( $post_id, 'post' );
		wp_cache_delete( $post_id, 'post_meta' );
	}
	wp_cache_delete( 'page', 'counts' );
}

function sally_preview_about_transaction_safe() {
	global $wpdb;
	foreach ( array( $wpdb->posts, $wpdb->postmeta ) as $table ) {
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		if ( 'InnoDB' !== $engine ) { return sally_preview_about_fail( 'Refusing migration: post storage is not transaction-safe.', 'sally_preview_about_unsafe_storage' ); }
	}
	return true;
}

function sally_preview_about_validate_blocks( $blocks ) {
	if ( ! is_array( $blocks ) ) { return sally_preview_about_fail( 'Generated content could not be parsed as blocks.', 'sally_preview_about_invalid_blocks' ); }
	$registry = WP_Block_Type_Registry::get_instance();
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) || ! isset( $block['blockName'], $block['attrs'], $block['innerBlocks'] ) || ! is_array( $block['attrs'] ) || ! is_array( $block['innerBlocks'] ) ) { return sally_preview_about_fail( 'Generated content contains malformed blocks.', 'sally_preview_about_invalid_blocks' ); }
		if ( ! is_string( $block['blockName'] ) || 0 !== strpos( $block['blockName'], 'core/' ) || ! $registry->is_registered( $block['blockName'] ) ) { return sally_preview_about_fail( 'Generated content contains a non-core or unregistered block.', 'sally_preview_about_invalid_blocks' ); }
		$type = $registry->get_registered( $block['blockName'] );
		if ( array_diff( array_keys( $block['attrs'] ), array_keys( $type->attributes ) ) ) { return sally_preview_about_fail( 'Generated content contains attributes outside the registered block schema.', 'sally_preview_about_invalid_blocks' ); }
		$children = sally_preview_about_validate_blocks( $block['innerBlocks'] );
		if ( is_wp_error( $children ) ) { return $children; }
	}
	$serialized = serialize_blocks( $blocks );
	if ( $serialized !== serialize_blocks( parse_blocks( $serialized ) ) ) { return sally_preview_about_fail( 'Generated blocks did not round-trip through the registered parser.', 'sally_preview_about_invalid_blocks' ); }
	return true;
}

function sally_preview_about_report( $post_id, $slug, $original ) {
	$report = sally_divi_page_draft_report_from_content( $post_id, $slug, $original, 'reviewed' );
	if ( is_wp_error( $report ) ) { return $report; }
	$valid = sally_preview_about_validate_blocks( parse_blocks( $report['content'] ) );
	if ( is_wp_error( $valid ) ) { return $valid; }
	$report['visual_fidelity'] = 'unverified: omitted Divi attributes are reported; visual and interaction parity is not claimed.';
	$report['parity'] = 'unverified';
	return $report;
}

function sally_preview_about_page_state( $slug, $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || $post->post_name !== $slug || (int) $post->ID !== (int) $post_id ) { return sally_preview_about_fail( 'Target page identity or published status does not match.', 'sally_preview_about_ambiguous_target', array( 'slug' => $slug, 'post_id' => (int) $post_id ) ); }
	$original = (string) $post->post_content;
	$current_hash = hash( 'sha256', $original );
	$backup = get_post_meta( $post_id, SALLY_PREVIEW_ABOUT_BACKUP_META, true );
	$record_raw = get_post_meta( $post_id, SALLY_PREVIEW_ABOUT_HASH_META, true );
	if ( ( false !== $backup && '' !== $backup && ! is_string( $backup ) ) || ( false !== $record_raw && '' !== $record_raw && ! is_string( $record_raw ) ) ) { return sally_preview_about_fail( 'Migration metadata is malformed; refusing to write.', 'sally_preview_about_invalid_metadata' ); }
	if ( ( '' !== (string) $backup ) !== ( '' !== (string) $record_raw ) ) { return sally_preview_about_fail( 'Migration metadata is incomplete; refusing to write.', 'sally_preview_about_incomplete_backup' ); }
	$has_backup = '' !== (string) $backup;
	if ( $has_backup ) {
		$record = json_decode( $record_raw, true );
		if ( ! is_array( $record ) || ! is_string( $record['migrated_hash'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $record['migrated_hash'] ) || ! is_string( $record['original_hash'] ?? null ) || ! hash_equals( $record['original_hash'], hash( 'sha256', $backup ) ) ) { return sally_preview_about_fail( 'Migration backup does not match its recorded hash; refusing recovery write.', 'sally_preview_about_invalid_metadata' ); }
		if ( ! hash_equals( $record['migrated_hash'], $current_hash ) && ! hash_equals( $record['original_hash'], $current_hash ) ) { return sally_preview_about_fail( 'Target page changed after migration; refusing to overwrite it.', 'sally_preview_about_changed' ); }
		$original = $backup;
	}
	$report_slug = defined( 'SALLY_PREVIEW_ABOUT_MIGRATION_TEST' ) ? SALLY_PREVIEW_ABOUT_SLUG : $slug;
	$report = sally_preview_about_report( $post_id, $report_slug, $original );
	if ( is_wp_error( $report ) ) { return $report; }
	if ( $has_backup && hash_equals( $record['migrated_hash'], $current_hash ) && hash_equals( hash( 'sha256', $report['content'] ), $current_hash ) ) { return array( 'status' => 'already_migrated', 'page' => array( 'id' => (int) $post_id, 'slug' => $slug ), 'original_hash' => $record['original_hash'] ); }
	return array( 'status' => 'ready', 'page' => array( 'id' => (int) $post_id, 'slug' => $slug ), 'original' => $original, 'original_hash' => hash( 'sha256', $original ), 'content' => $report['content'], 'report' => $report, 'has_backup' => $has_backup, 'expected_current_hash' => $current_hash );
}

function sally_preview_about_migrate() {
	$guard = sally_services_assert_preview();
	if ( is_wp_error( $guard ) ) { return $guard; }
	$targets = array();
	foreach ( sally_preview_about_page() as $slug => $post_id ) {
		$target = sally_preview_about_page_state( $slug, $post_id );
		if ( is_wp_error( $target ) ) { return $target; }
		$targets[ $slug ] = $target;
	}
	$pending = array_filter( $targets, static function ( $target ) { return 'ready' === $target['status']; } );
	if ( empty( $pending ) ) { return array( 'status' => 'already_migrated', 'pages' => array_map( static function ( $target ) { return $target['page']; }, $targets ) ); }
	global $wpdb;
	$safety = sally_preview_about_transaction_safe();
	if ( is_wp_error( $safety ) ) { return $safety; }
	$snapshots = array();
	foreach ( $targets as $target ) { $id = (int) $target['page']['id']; $post = get_post( $id ); $snapshots[ $id ] = array( 'content' => (string) $post->post_content, 'backup' => get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) ); }
	$ids = array_keys( $snapshots );
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return sally_preview_about_fail( 'Could not begin the preview migration transaction.', 'sally_preview_about_transaction_failed' ); }
	$rollback = static function () use ( $wpdb, $snapshots, $ids ) {
		$ok = false !== $wpdb->query( 'ROLLBACK' );
		sally_preview_about_clear_caches( $ids );
		if ( ! $ok ) { return false; }
		foreach ( $snapshots as $id => $snapshot ) { $post = get_post( $id ); if ( ! $post || $post->post_content !== $snapshot['content'] || get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ) !== $snapshot['backup'] || get_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, true ) !== $snapshot['record'] ) { return false; } }
		return true;
	};
	$abort = static function ( $message, $code ) use ( $rollback ) { return $rollback() ? sally_preview_about_fail( $message, $code ) : sally_preview_about_fail( 'Could not verify rollback of the preview migration.', 'sally_preview_about_rollback_failed' ); };
	try {
		foreach ( $pending as $slug => $target ) {
			$id = (int) $target['page']['id'];
			if ( ! hash_equals( $target['expected_current_hash'], hash( 'sha256', (string) get_post( $id )->post_content ) ) ) { return $abort( 'Target page changed before update.', 'sally_preview_about_changed' ); }
			if ( ! $target['has_backup'] && false === add_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, wp_slash( $target['original'] ), true ) ) { return $abort( 'Could not create an exact original-content backup.', 'sally_preview_about_backup_failed' ); }
			if ( hash( 'sha256', (string) get_post_meta( $id, SALLY_PREVIEW_ABOUT_BACKUP_META, true ) ) !== $target['original_hash'] ) { return $abort( 'Original backup changed before update.', 'sally_preview_about_backup_failed' ); }
			if ( sally_preview_about_injected_failure( 'after_backup' ) ) { return $abort( 'Injected preview migration failure after backup.', 'sally_preview_about_injected_failure' ); }
			$record = wp_json_encode( array( 'original_hash' => $target['original_hash'], 'migrated_hash' => hash( 'sha256', $target['content'] ) ) );
			if ( $target['has_backup'] ? false === update_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, $record ) : false === add_post_meta( $id, SALLY_PREVIEW_ABOUT_HASH_META, $record, true ) ) { return $abort( 'Could not record migration metadata.', 'sally_preview_about_backup_failed' ); }
			$updated = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $target['content'] ) ), true );
			if ( is_wp_error( $updated ) || false === $updated ) { return $abort( 'Could not update the preview page.', 'sally_preview_about_update_failed' ); }
			if ( sally_preview_about_injected_failure( 'after_update' ) ) { return $abort( 'Injected preview migration failure after update.', 'sally_preview_about_injected_failure' ); }
			$check = get_post( $id ); if ( ! $check || hash( 'sha256', $check->post_content ) !== hash( 'sha256', $target['content'] ) ) { return $abort( 'Updated preview content could not be verified.', 'sally_preview_about_write_unverified' ); }
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) { return $abort( 'Could not commit the preview migration.', 'sally_preview_about_commit_failed' ); }
	} catch ( Throwable $throwable ) { return $abort( 'Preview migration failed unexpectedly: ' . $throwable->getMessage(), 'sally_preview_about_unexpected_failure' ); }
	sally_preview_about_clear_caches( $ids );
	$target = reset( $pending );
	return array( 'status' => 'migrated', 'preview_only' => true, 'page' => $target['page'], 'warnings' => $target['report']['warnings'], 'warning_count' => count( $target['report']['warnings'] ), 'parity' => 'unverified', 'visual_interaction_parity' => 'unverified' );
}

if ( ! defined( 'SALLY_PREVIEW_ABOUT_MIGRATION_TEST' ) ) {
	$result = sally_preview_about_migrate();
	if ( is_wp_error( $result ) ) { fwrite( STDERR, wp_json_encode( array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL ); exit( 1 ); }
	WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}

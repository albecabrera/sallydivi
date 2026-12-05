<?php
/** Clone-only reviewed Contact Us migration. Never writes the source database. */
if ( ! defined( 'SALLY_SERVICES_TEST' ) ) { define( 'SALLY_SERVICES_TEST', true ); }
if ( ! defined( 'SALLY_SIMPLE_CONTACT_TEST' ) ) { define( 'SALLY_SIMPLE_CONTACT_TEST', true ); }
if ( ! defined( 'SALLY_CONTACT_DRAFT_TEST' ) ) { define( 'SALLY_CONTACT_DRAFT_TEST', true ); }
require_once __DIR__ . '/contact-page-draft.php';

const SALLY_PREVIEW_CONTACT_PAGE_ID = 987550609;
const SALLY_PREVIEW_CONTACT_SLUG = 'contact-us';
const SALLY_PREVIEW_CONTACT_BACKUP_META = '_sally_theme_contact_original';
const SALLY_PREVIEW_CONTACT_HASH_META = '_sally_theme_contact_hash';
const SALLY_PREVIEW_CONTACT_PLUGIN = 'sally-arithmetic-captcha/sally-arithmetic-captcha.php';

function sally_preview_contact_fail( $message, $code, $data = array() ) { return new WP_Error( $code, $message, $data ); }
function sally_preview_contact_plugin_active() {
	$active = (array) get_option( 'active_plugins', array() );
	return in_array( SALLY_PREVIEW_CONTACT_PLUGIN, $active, true );
}
function sally_preview_contact_fault( $stage ) {
	$value = getenv( 'SALLY_PREVIEW_CONTACT_FAIL' );
	return is_string( $value ) && ( $value === $stage || $value === $stage . ':' . SALLY_PREVIEW_CONTACT_SLUG );
}
function sally_preview_contact_clear( $id ) { clean_post_cache( $id ); wp_cache_delete( $id, 'post' ); wp_cache_delete( $id, 'post_meta' ); wp_cache_delete( 'page', 'counts' ); }
function sally_preview_contact_tx_safe() {
	global $wpdb;
	foreach ( array( $wpdb->posts, $wpdb->postmeta ) as $table ) { $engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ); if ( 'InnoDB' !== $engine ) return sally_preview_contact_fail( 'Refusing migration: post storage is not transaction-safe.', 'sally_preview_contact_unsafe_storage' ); }
	return true;
}
function sally_preview_contact_target() {
	$post = get_post( SALLY_PREVIEW_CONTACT_PAGE_ID );
	if ( ! $post || 'publish' !== $post->post_status || SALLY_PREVIEW_CONTACT_SLUG !== $post->post_name ) return sally_preview_contact_fail( 'Target Contact Us page identity or published status does not match.', 'sally_preview_contact_ambiguous_target' );
	$backup = get_post_meta( SALLY_PREVIEW_CONTACT_PAGE_ID, SALLY_PREVIEW_CONTACT_BACKUP_META, true ); $record_raw = get_post_meta( SALLY_PREVIEW_CONTACT_PAGE_ID, SALLY_PREVIEW_CONTACT_HASH_META, true );
	if ( ( false !== $backup && '' !== $backup && ! is_string( $backup ) ) || ( false !== $record_raw && '' !== $record_raw && ! is_string( $record_raw ) ) ) return sally_preview_contact_fail( 'Migration metadata is malformed; refusing to write.', 'sally_preview_contact_invalid_metadata' );
	if ( ( '' !== (string) $backup ) !== ( '' !== (string) $record_raw ) ) return sally_preview_contact_fail( 'Migration metadata is incomplete; refusing to write.', 'sally_preview_contact_incomplete_backup' );
	$has = '' !== (string) $backup; $current = (string) $post->post_content; $original = $current; $record = null;
	if ( $has ) { $record = json_decode( $record_raw, true ); if ( ! is_array( $record ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $record['migrated_hash'] ?? '' ) ) || ! is_string( $record['original_hash'] ?? null ) || ! hash_equals( $record['original_hash'], hash( 'sha256', $backup ) ) ) return sally_preview_contact_fail( 'Migration backup does not match its recorded hash; refusing recovery write.', 'sally_preview_contact_invalid_metadata' ); if ( ! hash_equals( $record['migrated_hash'], hash( 'sha256', $current ) ) && ! hash_equals( $record['original_hash'], hash( 'sha256', $current ) ) ) return sally_preview_contact_fail( 'Target page changed after migration; refusing to overwrite human edits.', 'sally_preview_contact_changed' ); $original = $backup; }
	$plan_blocks = parse_blocks( $original ); $form = null; $walk = function ( $blocks ) use ( &$walk, &$form ) { foreach ( $blocks as $block ) { if ( 'divi/contact-form' === ( $block['blockName'] ?? '' ) ) $form = $block; if ( ! empty( $block['innerBlocks'] ) ) $walk( $block['innerBlocks'] ); } }; $walk( $plan_blocks );
	if ( ! $form ) return sally_preview_contact_fail( 'Contact Us source form is missing.', 'sally_preview_contact_source_gap' );
	$plan = sally_simple_contact_plan( $form, SALLY_PREVIEW_CONTACT_PAGE_ID ); if ( is_wp_error( $plan ) ) return $plan;
	$ids = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'meta_key' => SALLY_SIMPLE_CONTACT_META, 'meta_value' => $plan['source_hash'], 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	$form_id = sally_contact_draft_resolve_form( $plan['source_hash'], $ids ); if ( is_wp_error( $form_id ) ) return $form_id;
	$draft = sally_contact_draft_from_content( $original, (int) $form_id ); if ( is_wp_error( $draft ) ) return $draft;
	$target_hash = hash( 'sha256', $draft['content'] );
	if ( $has && hash_equals( $record['migrated_hash'], hash( 'sha256', $current ) ) && hash_equals( $target_hash, hash( 'sha256', $current ) ) ) return array( 'status' => 'already_migrated', 'page' => array( 'id' => SALLY_PREVIEW_CONTACT_PAGE_ID, 'slug' => SALLY_PREVIEW_CONTACT_SLUG ), 'original_hash' => $record['original_hash'] );
	return array( 'status' => 'ready', 'page' => array( 'id' => SALLY_PREVIEW_CONTACT_PAGE_ID, 'slug' => SALLY_PREVIEW_CONTACT_SLUG ), 'original' => $original, 'original_hash' => hash( 'sha256', $original ), 'content' => $draft['content'], 'draft' => $draft, 'has_backup' => $has, 'expected_current_hash' => hash( 'sha256', $current ) );
}
function sally_preview_contact_migrate() {
	$guard = sally_simple_contact_preview_guard(); if ( is_wp_error( $guard ) ) return $guard;
	if ( ! sally_preview_contact_plugin_active() ) return sally_preview_contact_fail( 'Contact migration requires the sally-arithmetic-captcha plugin to be active in the clone.', 'sally_preview_contact_plugin_required' );
	$target = sally_preview_contact_target(); if ( is_wp_error( $target ) ) return $target; if ( 'already_migrated' === $target['status'] ) return $target;
	$safety = sally_preview_contact_tx_safe(); if ( is_wp_error( $safety ) ) return $safety; global $wpdb; $id = SALLY_PREVIEW_CONTACT_PAGE_ID; $snapshot = array( 'content' => get_post( $id )->post_content, 'backup' => get_post_meta( $id, SALLY_PREVIEW_CONTACT_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_CONTACT_HASH_META, true ) );
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) return sally_preview_contact_fail( 'Could not begin the preview migration transaction.', 'sally_preview_contact_transaction_failed' );
	$rollback = static function () use ( $wpdb, $id, $snapshot ) { $ok = false !== $wpdb->query( 'ROLLBACK' ); sally_preview_contact_clear( $id ); return $ok && get_post( $id )->post_content === $snapshot['content'] && get_post_meta( $id, SALLY_PREVIEW_CONTACT_BACKUP_META, true ) === $snapshot['backup'] && get_post_meta( $id, SALLY_PREVIEW_CONTACT_HASH_META, true ) === $snapshot['record']; };
	$abort = static function ( $message, $code ) use ( $rollback ) { return $rollback() ? sally_preview_contact_fail( $message, $code ) : sally_preview_contact_fail( 'Could not verify rollback of the preview migration.', 'sally_preview_contact_rollback_failed' ); };
	try {
		if ( ! hash_equals( $target['expected_current_hash'], hash( 'sha256', get_post( $id )->post_content ) ) ) return $abort( 'Target page changed before update; refusing to overwrite human edits.', 'sally_preview_contact_changed' );
		if ( ! $target['has_backup'] && false === add_post_meta( $id, SALLY_PREVIEW_CONTACT_BACKUP_META, wp_slash( $target['original'] ), true ) ) return $abort( 'Could not create an exact original-content backup.', 'sally_preview_contact_backup_failed' );
		if ( hash( 'sha256', (string) get_post_meta( $id, SALLY_PREVIEW_CONTACT_BACKUP_META, true ) ) !== $target['original_hash'] ) return $abort( 'Original backup changed before update.', 'sally_preview_contact_backup_failed' );
		if ( sally_preview_contact_fault( 'after_backup' ) ) return $abort( 'Injected preview migration failure after backup.', 'sally_preview_contact_injected_failure' );
		$record = wp_json_encode( array( 'original_hash' => $target['original_hash'], 'migrated_hash' => hash( 'sha256', $target['content'] ) ) ); if ( $target['has_backup'] ? false === update_post_meta( $id, SALLY_PREVIEW_CONTACT_HASH_META, $record ) : false === add_post_meta( $id, SALLY_PREVIEW_CONTACT_HASH_META, $record, true ) ) return $abort( 'Could not record migration metadata.', 'sally_preview_contact_backup_failed' );
		if ( is_wp_error( wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $target['content'] ) ), true ) ) ) return $abort( 'Could not update the preview Contact Us page.', 'sally_preview_contact_update_failed' );
		if ( sally_preview_contact_fault( 'after_update' ) ) return $abort( 'Injected preview migration failure after update.', 'sally_preview_contact_injected_failure' );
		if ( hash( 'sha256', get_post( $id )->post_content ) !== hash( 'sha256', $target['content'] ) ) return $abort( 'Updated preview content could not be verified.', 'sally_preview_contact_write_unverified' );
		if ( false === $wpdb->query( 'COMMIT' ) ) return $abort( 'Could not commit the preview migration.', 'sally_preview_contact_commit_failed' );
	} catch ( Throwable $e ) { return $abort( 'Preview Contact Us migration failed unexpectedly.', 'sally_preview_contact_unexpected_failure' ); }
	sally_preview_contact_clear( $id ); return array( 'status' => 'migrated', 'preview_only' => true, 'page' => $target['page'], 'form' => $target['draft']['form'], 'warnings' => $target['draft']['warnings'], 'differences' => $target['draft']['differences'], 'visual_fidelity' => $target['draft']['visual_fidelity'], 'parity' => 'unverified' );
}
if ( ! defined( 'SALLY_PREVIEW_CONTACT_MIGRATION_TEST' ) ) { $r = sally_preview_contact_migrate(); if ( is_wp_error( $r ) ) { fwrite( STDERR, wp_json_encode( array( 'error' => $r->get_error_code(), 'message' => $r->get_error_message() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL ); exit( 1 ); } WP_CLI::line( wp_json_encode( $r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); }

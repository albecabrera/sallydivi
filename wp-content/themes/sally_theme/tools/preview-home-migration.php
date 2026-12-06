<?php
/** Clone-only, fail-closed native Home migration. */
if ( ! defined( 'SALLY_SERVICES_TEST' ) ) { define( 'SALLY_SERVICES_TEST', true ); }
if ( ! defined( 'SALLY_DIVI_PAGE_DRAFT_TEST' ) ) { define( 'SALLY_DIVI_PAGE_DRAFT_TEST', true ); }
require_once __DIR__ . '/divi-page-draft.php';

const SALLY_PREVIEW_HOME_BACKUP_META = '_sally_theme_home_original';
const SALLY_PREVIEW_HOME_HASH_META = '_sally_theme_home_hash';
const SALLY_PREVIEW_HOME_PLUGIN = 'sally-arithmetic-captcha/sally-arithmetic-captcha.php';

function sally_preview_home_fail( $message, $code, $data = array() ) { return new WP_Error( $code, $message, $data ); }
function sally_preview_home_pages() { return defined( 'SALLY_PREVIEW_HOME_TEST_PAGES' ) ? SALLY_PREVIEW_HOME_TEST_PAGES : array( 'home' => SALLY_HOME_PAGE_ID ); }
function sally_preview_home_failure( $stage ) {
	$value = getenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL' );
	if ( ! is_string( $value ) || '' === $value ) { return false; }
	$parts = explode( ':', $value, 2 ); return $parts[0] === $stage;
}
function sally_preview_home_clear_caches( $ids ) { foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) { clean_post_cache( $id ); wp_cache_delete( $id, 'post' ); wp_cache_delete( $id, 'post_meta' ); } wp_cache_delete( 'page', 'counts' ); }
function sally_preview_home_transaction_safe() {
	global $wpdb;
	foreach ( array( $wpdb->posts, $wpdb->postmeta ) as $table ) { $engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ); if ( 'InnoDB' !== $engine ) { return sally_preview_home_fail( 'Refusing migration: post storage is not transaction-safe.', 'sally_preview_home_unsafe_storage' ); } }
	return true;
}
function sally_preview_home_validate( $blocks ) {
	if ( ! is_array( $blocks ) ) { return sally_preview_home_fail( 'Generated Home content is malformed.', 'sally_preview_home_invalid_blocks' ); }
	$registry = WP_Block_Type_Registry::get_instance();
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) || ! isset( $block['blockName'], $block['attrs'], $block['innerBlocks'] ) || ! is_array( $block['attrs'] ) || ! is_array( $block['innerBlocks'] ) || ! is_string( $block['blockName'] ) || 0 !== strpos( $block['blockName'], 'core/' ) || ! $registry->is_registered( $block['blockName'] ) ) { return sally_preview_home_fail( 'Generated Home content contains a non-core or malformed block.', 'sally_preview_home_invalid_blocks' ); }
		$type = $registry->get_registered( $block['blockName'] ); if ( array_diff( array_keys( $block['attrs'] ), array_keys( $type->attributes ) ) ) { return sally_preview_home_fail( 'Generated Home content contains unregistered attributes.', 'sally_preview_home_invalid_blocks' ); }
		$child = sally_preview_home_validate( $block['innerBlocks'] ); if ( is_wp_error( $child ) ) { return $child; }
	}
	$serialized = serialize_blocks( $blocks ); if ( $serialized !== serialize_blocks( parse_blocks( $serialized ) ) ) { return sally_preview_home_fail( 'Generated Home blocks did not round-trip.', 'sally_preview_home_invalid_blocks' ); }
	return true;
}
function sally_preview_home_plugin_active() { return in_array( SALLY_PREVIEW_HOME_PLUGIN, (array) get_option( 'active_plugins', array() ), true ); }
function sally_preview_home_resolve_form( $source_hash, $candidate_ids ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $candidate_ids ) ) );
	if ( 0 === count( $ids ) ) { return sally_preview_home_fail( 'No clone-only WPForms form matches the Home source hash.', 'sally_home_form_mapping_missing' ); }
	if ( 1 !== count( $ids ) ) { return sally_preview_home_fail( 'Multiple clone-only WPForms forms match the Home source hash; refusing to guess.', 'sally_home_form_mapping_ambiguous' ); }
	return $ids[0];
}
function sally_preview_home_form_map( $content ) {
	$map = array(); $forms = array(); $walk = function ( $blocks ) use ( &$walk, &$forms ) { foreach ( $blocks as $block ) { if ( 'divi/contact-form' === ( $block['blockName'] ?? '' ) ) { $forms[] = $block; } if ( ! empty( $block['innerBlocks'] ) ) { $walk( $block['innerBlocks'] ); } } }; $walk( parse_blocks( $content ) );
	if ( ! empty( $forms ) && ! sally_preview_home_plugin_active() ) { return sally_preview_home_fail( 'Home migration requires the sally-arithmetic-captcha plugin to be active in the clone.', 'sally_home_captcha_plugin_required' ); }
	foreach ( $forms as $form ) { $plan = sally_simple_contact_plan( $form, SALLY_HOME_PAGE_ID ); if ( is_wp_error( $plan ) ) { return sally_preview_home_fail( 'Home form contains unsupported conditional or validation attributes: ' . $plan->get_error_message(), 'sally_home_unsupported_conditional_attributes', array( 'source_error' => $plan->get_error_code() ) ); } $ids = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'meta_key' => SALLY_SIMPLE_CONTACT_META, 'meta_value' => $plan['source_hash'], 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ); $form_id = sally_preview_home_resolve_form( $plan['source_hash'], $ids ); if ( is_wp_error( $form_id ) ) { return $form_id; } $map[ $plan['source_hash'] ] = (int) $form_id; }
	return $map;
}
function sally_preview_home_report( $id, $content ) {
	$form_map = sally_preview_home_form_map( $content );
	if ( is_wp_error( $form_map ) ) {
		return array( 'mode' => 'partial', 'page' => array( 'id' => (int) $id, 'slug' => 'home' ), 'content' => '', 'manifest' => array( 'text' => array(), 'links' => array() ), 'warnings' => array(), 'errors' => array( array( 'path' => 'content', 'code' => $form_map->get_error_code(), 'message' => $form_map->get_error_message() ) ), 'parity' => 'unverified', 'visual_fidelity' => 'partial: Home form requires a verified clone mapping.' );
	}
	$warnings = array(); $errors = array(); $converted = sally_home_convert( parse_blocks( $content ), $warnings, $errors, 'content', $form_map );
	$instagram = sally_home_instagram_feed_blocks( get_option( 'bh_ig_manual_urls', null ) );
	$inserted = sally_home_insert_instagram_feed( $converted, $instagram );
	if ( ! $inserted ) { $converted = array_merge( $converted, $instagram['blocks'] ); }
	if ( ! $instagram['available'] ) { sally_home_warning( $warnings, 'content.instagram_feed', 'sally_home_instagram_feed_unavailable', $instagram['message'] ); }
	$text = array(); $links = array(); sally_home_manifest( parse_blocks( $content ), $text, $links );
	$report = array( 'mode' => 'partial', 'page' => array( 'id' => (int) $id, 'slug' => 'home' ), 'content' => serialize_blocks( $converted ), 'manifest' => array( 'text' => array_values( array_unique( $text ) ), 'links' => array_values( array_unique( $links ) ) ), 'warnings' => $warnings, 'errors' => $errors );
	$valid = sally_preview_home_validate( parse_blocks( $report['content'] ) ); if ( is_wp_error( $valid ) ) { return $valid; }
	$report['parity'] = 'unverified'; $report['visual_fidelity'] = 'unverified: unsupported interaction/style attributes remain omitted; WPForms uses the exact mapped editable form and arithmetic plugin gate.';
	return $report;
}
function sally_preview_home_state( $slug, $id ) {
	$post = get_post( $id ); $fixture = defined( 'SALLY_PREVIEW_HOME_MIGRATION_TEST' ); if ( ! $post || 'publish' !== $post->post_status || 'home' !== $slug || ( ! $fixture && $post->post_name !== $slug ) || (int) $post->ID !== (int) $id ) { return sally_preview_home_fail( 'Home target identity or published status does not match.', 'sally_preview_home_ambiguous_target' ); }
	$current = (string) $post->post_content; $backup = get_post_meta( $id, SALLY_PREVIEW_HOME_BACKUP_META, true ); $raw = get_post_meta( $id, SALLY_PREVIEW_HOME_HASH_META, true );
	if ( ( false !== $backup && '' !== $backup && ! is_string( $backup ) ) || ( false !== $raw && '' !== $raw && ! is_string( $raw ) ) ) { return sally_preview_home_fail( 'Home migration metadata is malformed; refusing to write.', 'sally_preview_home_invalid_metadata' ); }
	if ( ( '' !== (string) $backup ) !== ( '' !== (string) $raw ) ) { return sally_preview_home_fail( 'Home migration metadata is incomplete; refusing to write.', 'sally_preview_home_incomplete_backup' ); }
	$upgrade = false; $current_hash = hash( 'sha256', $current ); $original_hash = $current_hash; $source = $current;
	if ( '' !== (string) $backup ) { $record = json_decode( $raw, true ); if ( ! is_array( $record ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $record['original_hash'] ?? '' ) ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $record['migrated_hash'] ?? '' ) ) || ! hash_equals( $record['original_hash'], hash( 'sha256', $backup ) ) ) { return sally_preview_home_fail( 'Home backup does not match its recorded hash; refusing recovery.', 'sally_preview_home_invalid_metadata' ); } $original_hash = $record['original_hash']; if ( hash_equals( $record['migrated_hash'], $current_hash ) ) { $upgrade = true; $source = $backup; } elseif ( ! hash_equals( $record['original_hash'], $current_hash ) ) { return sally_preview_home_fail( 'Home was edited after migration; refusing to overwrite it.', 'sally_preview_home_changed' ); } else { $source = $backup; } }
	$report = sally_preview_home_report( $id, $source ); if ( is_wp_error( $report ) ) { return $report; }
	if ( ! empty( $report['errors'] ) ) { return array( 'status' => 'partial', 'preview_only' => true, 'page' => array( 'id' => (int) $id, 'slug' => $slug ), 'report' => $report, 'blockers' => $report['errors'], 'writes' => false ); }
	if ( $upgrade && hash_equals( $current_hash, hash( 'sha256', $report['content'] ) ) ) { return array( 'status' => 'already_migrated', 'page' => array( 'id' => (int) $id, 'slug' => $slug ), 'original_hash' => $original_hash ); }
	return array( 'status' => $upgrade ? 'ready_upgrade' : 'ready', 'upgrade' => $upgrade, 'page' => array( 'id' => (int) $id, 'slug' => $slug ), 'original' => $current, 'current_hash' => $current_hash, 'original_hash' => $original_hash, 'content' => $report['content'], 'report' => $report );
}
function sally_preview_home_migrate() {
	$guard = sally_services_assert_preview(); if ( is_wp_error( $guard ) ) { return $guard; }
	$targets = array(); foreach ( sally_preview_home_pages() as $slug => $id ) { $targets[ $slug ] = sally_preview_home_state( $slug, $id ); if ( is_wp_error( $targets[ $slug ] ) ) { return $targets[ $slug ]; } }
	foreach ( $targets as $target ) { if ( 'partial' === $target['status'] ) { return $target; } }
	$pending = array_filter( $targets, static function ( $target ) { return in_array( $target['status'], array( 'ready', 'ready_upgrade' ), true ); } ); if ( empty( $pending ) ) { return array( 'status' => 'already_migrated', 'pages' => array_map( static function ( $target ) { return $target['page']; }, $targets ) ); }
	$safety = sally_preview_home_transaction_safe(); if ( is_wp_error( $safety ) ) { return $safety; } global $wpdb; $snapshots = array(); foreach ( $pending as $target ) { $id = (int) $target['page']['id']; $snapshots[ $id ] = array( 'content' => get_post( $id )->post_content, 'backup' => get_post_meta( $id, SALLY_PREVIEW_HOME_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_HOME_HASH_META, true ) ); } foreach ( $pending as $target ) { do_action( 'sally_preview_home_before_lock', (int) $target['page']['id'], $target ); }
	$ids = array_keys( $snapshots ); if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return sally_preview_home_fail( 'Could not begin the Home migration transaction.', 'sally_preview_home_transaction_failed' ); }
	$rollback = static function () use ( $wpdb, $snapshots, $ids ) { $ok = false !== $wpdb->query( 'ROLLBACK' ); sally_preview_home_clear_caches( $ids ); if ( ! $ok ) { return false; } foreach ( $snapshots as $id => $state ) { if ( get_post( $id )->post_content !== $state['content'] || get_post_meta( $id, SALLY_PREVIEW_HOME_BACKUP_META, true ) !== $state['backup'] || get_post_meta( $id, SALLY_PREVIEW_HOME_HASH_META, true ) !== $state['record'] ) { return false; } } return true; };
	$abort = static function ( $message, $code ) use ( $rollback ) { return $rollback() ? sally_preview_home_fail( $message, $code ) : sally_preview_home_fail( 'Could not verify Home migration rollback.', 'sally_preview_home_rollback_failed' ); };
	try { foreach ( $pending as $target ) { $id = (int) $target['page']['id']; $locked = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) ); if ( ! $locked ) { return $abort( 'Could not lock the preview Home row.', 'sally_preview_home_lock_failed' ); } do_action( 'sally_preview_home_after_lock', $id, $target ); $locked = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) ); if ( ! $locked || hash( 'sha256', (string) $locked->post_content ) !== $target['current_hash'] ) { $wpdb->query( 'ROLLBACK' ); sally_preview_home_clear_caches( $ids ); return sally_preview_home_fail( 'Home was edited during migration; refusing to overwrite it.', 'sally_preview_home_changed' ); } $has_backup = '' !== (string) get_post_meta( $id, SALLY_PREVIEW_HOME_BACKUP_META, true ); if ( ! $has_backup && ( false === add_post_meta( $id, SALLY_PREVIEW_HOME_BACKUP_META, wp_slash( $target['original'] ), true ) || hash( 'sha256', (string) get_post_meta( $id, SALLY_PREVIEW_HOME_BACKUP_META, true ) ) !== hash( 'sha256', $target['original'] ) ) ) { return $abort( 'Could not create an exact Home backup.', 'sally_preview_home_backup_failed' ); } if ( ! $has_backup && sally_preview_home_failure( 'after_backup' ) ) { return $abort( 'Injected Home migration failure after backup.', 'sally_preview_home_injected_failure' ); } $record = wp_json_encode( array( 'original_hash' => $target['original_hash'], 'migrated_hash' => hash( 'sha256', $target['content'] ) ) ); $stored = $has_backup ? update_post_meta( $id, SALLY_PREVIEW_HOME_HASH_META, $record ) : add_post_meta( $id, SALLY_PREVIEW_HOME_HASH_META, $record, true ); if ( false === $stored ) { return $abort( 'Could not record Home migration metadata.', 'sally_preview_home_backup_failed' ); } if ( sally_preview_home_failure( 'after_metadata' ) ) { return $abort( 'Injected Home migration failure after metadata.', 'sally_preview_home_injected_failure' ); } $updated = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $target['content'] ) ), true ); if ( is_wp_error( $updated ) || false === $updated ) { return $abort( 'Could not update the preview Home.', 'sally_preview_home_update_failed' ); } if ( sally_preview_home_failure( 'after_update' ) ) { return $abort( 'Injected Home migration failure after update.', 'sally_preview_home_injected_failure' ); } if ( hash( 'sha256', get_post( $id )->post_content ) !== hash( 'sha256', $target['content'] ) ) { return $abort( 'Updated Home content could not be verified.', 'sally_preview_home_write_unverified' ); } } if ( false === $wpdb->query( 'COMMIT' ) ) { return $abort( 'Could not commit the Home migration.', 'sally_preview_home_commit_failed' ); } } catch ( Throwable $e ) { return $abort( 'Home migration failed unexpectedly: ' . $e->getMessage(), 'sally_preview_home_unexpected_failure' ); }
	sally_preview_home_clear_caches( $ids ); return array( 'status' => 'migrated', 'preview_only' => true, 'upgraded' => (bool) count( array_filter( $pending, static function ( $target ) { return ! empty( $target['upgrade'] ); } ) ), 'pages' => array_map( static function ( $target ) { return array( 'page' => $target['page'], 'warnings' => $target['report']['warnings'], 'warning_count' => count( $target['report']['warnings'] ), 'upgraded' => ! empty( $target['upgrade'] ) ); }, $pending ), 'visual_interaction_parity' => 'unverified' );
}
if ( ! defined( 'SALLY_PREVIEW_HOME_MIGRATION_TEST' ) ) { $result = sally_preview_home_migrate(); if ( is_wp_error( $result ) ) { fwrite( STDERR, wp_json_encode( array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL ); exit( 1 ); } WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); }

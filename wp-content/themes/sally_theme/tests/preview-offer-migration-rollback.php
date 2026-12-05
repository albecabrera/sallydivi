<?php
/** Disposable-clone rollback and safety tests; creates and removes only its own fixture pages. */
$stage = getenv( 'SALLY_PREVIEW_ROLLBACK_STAGE' ) ?: 'success';
$slugs = array( 'preview-fixture-a', 'preview-fixture-b' );
$tricky = '<!-- wp:divi/placeholder --><!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Quotes \\"Q\\" and slash C:\\\\path\\\\name</p>"}}}} /--><!-- /wp:divi/placeholder -->';
$ids = array();
function sally_preview_rollback_fail( $message, $ids ) { foreach ( $ids as $id ) { wp_delete_post( $id, true ); } WP_CLI::error( $message ); exit( 1 ); }
foreach ( $slugs as $index => $slug ) { $id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => 'Disposable ' . $index, 'post_content' => $tricky ) ), true ); if ( is_wp_error( $id ) ) { sally_preview_rollback_fail( 'Could not create fixture.', $ids ); } $ids[ $slug ] = (int) $id; }
define( 'SALLY_PREVIEW_OFFER_MIGRATION_TEST', true );
define( 'SALLY_DIVI_PAGE_DRAFT_TEST', true );
define( 'SALLY_PREVIEW_OFFER_TEST_PAGES', array( 'preview-fixture-a' => $ids['preview-fixture-a'], 'preview-fixture-b' => $ids['preview-fixture-b'] ) );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/preview-offer-migration.php';
$before_count = wp_count_posts( 'page' )->publish;
$before = array();
foreach ( $ids as $slug => $id ) { $post = get_post( $id ); $before[ $id ] = array( 'content' => $post->post_content, 'backup' => get_post_meta( $id, SALLY_PREVIEW_OFFER_BACKUP_META, true ), 'record' => get_post_meta( $id, SALLY_PREVIEW_OFFER_HASH_META, true ) ); get_post( $id ); get_post_meta( $id, SALLY_PREVIEW_OFFER_BACKUP_META, true ); }
if ( 'success' === $stage ) {
	$result = sally_preview_offer_migrate();
	if ( is_wp_error( $result ) || 'migrated' !== $result['status'] ) { sally_preview_rollback_fail( 'Successful fixture migration failed.', array_values( $ids ) ); }
	foreach ( $ids as $id ) { $backup = get_post_meta( $id, SALLY_PREVIEW_OFFER_BACKUP_META, true ); if ( $backup !== $before[ $id ]['content'] || hash( 'sha256', $backup ) !== json_decode( get_post_meta( $id, SALLY_PREVIEW_OFFER_HASH_META, true ), true )['original_hash'] || false === strpos( get_post( $id )->post_content, 'Quotes' ) ) { sally_preview_rollback_fail( 'Tricky content or exact backup did not round-trip.', array_values( $ids ) ); } }
} elseif ( 'mixed' === $stage ) {
	if ( is_wp_error( sally_preview_offer_migrate() ) ) { sally_preview_rollback_fail( 'Fixture setup migration failed.', array_values( $ids ) ); }
	$second = $ids['preview-fixture-b']; delete_post_meta( $second, SALLY_PREVIEW_OFFER_BACKUP_META ); delete_post_meta( $second, SALLY_PREVIEW_OFFER_HASH_META ); wp_update_post( wp_slash( array( 'ID' => $second, 'post_content' => $tricky ) ), true ); sally_preview_offer_clear_caches( array( $second ) );
	$result = sally_preview_offer_migrate(); if ( is_wp_error( $result ) || 1 !== count( $result['pages'] ) || 'preview-fixture-b' !== $result['pages'][0]['slug'] ) { sally_preview_rollback_fail( 'Mixed migrated/ready state was not handled safely.', array_values( $ids ) ); }
} elseif ( 'edit' === $stage || 'tamper' === $stage ) {
	if ( is_wp_error( sally_preview_offer_migrate() ) ) { sally_preview_rollback_fail( 'Fixture setup migration failed.', array_values( $ids ) ); }
	$first = $ids['preview-fixture-a'];
	if ( 'edit' === $stage ) { wp_update_post( wp_slash( array( 'ID' => $first, 'post_content' => '<p>Human edit</p>' ) ), true ); $expected = 'sally_preview_offer_changed'; }
	else { update_post_meta( $first, SALLY_PREVIEW_OFFER_BACKUP_META, 'tampered backup' ); $expected = 'sally_preview_offer_invalid_metadata'; }
	sally_preview_offer_clear_caches( array( $first ) ); $snapshot = array( get_post( $first )->post_content, get_post_meta( $first, SALLY_PREVIEW_OFFER_BACKUP_META, true ), get_post_meta( $first, SALLY_PREVIEW_OFFER_HASH_META, true ) );
	$result = sally_preview_offer_migrate(); if ( ! is_wp_error( $result ) || $expected !== $result->get_error_code() ) { sally_preview_rollback_fail( 'Safety rejection did not fail closed.', array_values( $ids ) ); }
	if ( $snapshot !== array( get_post( $first )->post_content, get_post_meta( $first, SALLY_PREVIEW_OFFER_BACKUP_META, true ), get_post_meta( $first, SALLY_PREVIEW_OFFER_HASH_META, true ) ) ) { sally_preview_rollback_fail( 'Safety rejection changed stored or cache-visible state.', array_values( $ids ) ); }
} else {
	putenv( 'SALLY_THEME_PREVIEW_MIGRATION_FAIL=' . $stage . ':preview-fixture-b' );
	$result = sally_preview_offer_migrate();
	if ( ! is_wp_error( $result ) || 'sally_preview_offer_injected_failure' !== $result->get_error_code() ) { sally_preview_rollback_fail( 'Injected rollback fault did not fail as expected.', array_values( $ids ) ); }
	if ( wp_count_posts( 'page' )->publish !== $before_count ) { sally_preview_rollback_fail( 'Rollback changed published-page counters.', array_values( $ids ) ); }
	foreach ( $ids as $slug => $id ) { $post = get_post( $id ); if ( ! $post || $post->post_content !== $before[ $id ]['content'] || get_post_meta( $id, SALLY_PREVIEW_OFFER_BACKUP_META, true ) !== $before[ $id ]['backup'] || get_post_meta( $id, SALLY_PREVIEW_OFFER_HASH_META, true ) !== $before[ $id ]['record'] ) { sally_preview_rollback_fail( 'Rollback did not restore cache-visible post/meta state.', array_values( $ids ) ); } }
}
foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
WP_CLI::success( 'Disposable rollback fixture passed: ' . $stage . '.' );

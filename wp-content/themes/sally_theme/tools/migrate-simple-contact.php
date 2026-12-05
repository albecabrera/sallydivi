<?php
/**
 * Isolated-preview-only migration for the verified, simple Divi contact-form subset.
 * Usage: wp eval-file .../migrate-simple-contact.php [apply]
 */

const SALLY_SIMPLE_CONTACT_PAGES = array( 987550602 => 'home', 987550609 => 'contact-us' );
const SALLY_SIMPLE_CONTACT_META = '_sally_simple_contact_source_hash';

function sally_simple_contact_error( $message, $code = 'sally_simple_contact_failed', $data = array() ) { return new WP_Error( $code, $message, $data ); }
function sally_simple_contact_value( $value, $default = '' ) {
	if ( is_string( $value ) || is_numeric( $value ) || is_bool( $value ) ) return $value;
	if ( is_array( $value ) && isset( $value['desktop']['value'] ) ) return $value['desktop']['value'];
	if ( is_array( $value ) && isset( $value['innerContent'] ) ) return sally_simple_contact_value( $value['innerContent'], $default );
	return $default;
}
function sally_simple_contact_text_value( $value, $default = '' ) {
	if ( is_string( $value ) || is_numeric( $value ) ) return (string) $value;
	if ( is_array( $value ) && isset( $value['text'] ) ) return sally_simple_contact_text_value( $value['text'], $default );
	if ( is_array( $value ) && isset( $value['desktop']['value'] ) ) return sally_simple_contact_text_value( $value['desktop']['value'], $default );
	return $default;
}
function sally_simple_contact_unknown( $value, $allowed, $path ) {
	if ( ! is_array( $value ) ) return $path . ': expected an object';
	foreach ( array_keys( $value ) as $key ) if ( ! in_array( $key, $allowed, true ) ) return $path . '.' . $key . ': unsupported attribute';
	return '';
}
function sally_simple_contact_validate_value_tree( $value, $path = 'attrs' ) {
	if ( ! is_array( $value ) ) return '';
	foreach ( $value as $key => $child ) {
		if ( in_array( $key, array( 'desktop', 'tablet', 'phone' ), true ) && is_array( $child ) && array_key_exists( 'value', $child ) ) {
			foreach ( array_keys( $child ) as $nested_key ) if ( 'value' !== $nested_key ) return $path . '.' . $key . '.' . $nested_key . ': unsupported attribute';
		}
		$error = sally_simple_contact_validate_value_tree( $child, $path . '.' . $key );
		if ( $error ) return $error;
	}
	return '';
}
function sally_simple_contact_snapshot_state() {
	wp_cache_delete( 'wp_count_posts-wpforms', 'counts' ); wp_cache_delete( 'wpforms_forms_first_created', 'options' );
	$ids = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	$meta = array(); foreach ( $ids as $id ) $meta[ (int) $id ] = get_post_meta( $id );
	return array( 'ids' => array_map( 'intval', $ids ), 'meta' => $meta, 'counts' => (array) wp_count_posts( 'wpforms' ), 'first_created' => get_option( 'wpforms_forms_first_created', null ) );
}
function sally_simple_contact_state_matches( $snapshot ) {
	$current = sally_simple_contact_snapshot_state();
	return $current['ids'] === $snapshot['ids'] && serialize( $current['meta'] ) === serialize( $snapshot['meta'] ) && serialize( $current['counts'] ) === serialize( $snapshot['counts'] ) && $current['first_created'] === $snapshot['first_created'];
}
function sally_simple_contact_rollback( $created, $snapshot ) {
	foreach ( $created as $id ) { if ( ! wp_delete_post( $id, true ) ) return false; clean_post_cache( $id ); }
	wp_cache_delete( 'wp_count_posts-wpforms', 'counts' ); wp_cache_delete( 'wpforms_forms_first_created', 'options' );
	if ( null === $snapshot['first_created'] ) delete_option( 'wpforms_forms_first_created' ); else update_option( 'wpforms_forms_first_created', $snapshot['first_created'], false );
	return sally_simple_contact_state_matches( $snapshot );
}
function sally_simple_contact_preview_guard() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST ); $marker = getenv( 'SALLY_THEME_PREVIEW_MARKER' ); $source_db = getenv( 'SALLY_THEME_SOURCE_DATABASE' );
	if ( 'local' !== ( defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : '' ) || ! in_array( $host, array( '127.0.0.1', 'localhost' ), true ) || 'sally_theme' !== get_stylesheet() || ! is_string( $marker ) || ! preg_match( '/^[a-f0-9]{64}$/', $marker ) || ! is_string( $source_db ) || '' === $source_db || ! defined( 'DB_USER' ) || 'root' === DB_USER || ! defined( 'DB_NAME' ) || DB_NAME === $source_db || ! class_exists( 'mysqli' ) ) return sally_simple_contact_error( 'Refusing migration: isolated preview marker and clone-credential proof are required.', 'sally_simple_contact_not_isolated' );
	$expected = hash_hmac( 'sha256', DB_NAME . '|' . DB_USER . '|' . home_url(), DB_PASSWORD );
	if ( ! hash_equals( $expected, $marker ) ) return sally_simple_contact_error( 'Refusing migration: preview marker is not tied to clone credentials.', 'sally_simple_contact_not_isolated' );
	$c = mysqli_init(); mysqli_options( $c, MYSQLI_OPT_CONNECT_TIMEOUT, 2 ); if ( ! @mysqli_real_connect( $c, DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, 3306 ) ) return sally_simple_contact_error( 'Refusing migration: clone credential verification failed.', 'sally_simple_contact_not_isolated' ); mysqli_close( $c );
	$s = mysqli_init(); mysqli_options( $s, MYSQLI_OPT_CONNECT_TIMEOUT, 2 ); $ok = @mysqli_real_connect( $s, DB_HOST, DB_USER, DB_PASSWORD, $source_db, 3306 ); $errno = mysqli_connect_errno(); if ( $ok ) { mysqli_close( $s ); return sally_simple_contact_error( 'Refusing migration: clone credentials can reach the source database.', 'sally_simple_contact_source_reachable' ); } mysqli_close( $s );
	if ( ! in_array( $errno, array( 1044, 1045 ), true ) ) return sally_simple_contact_error( 'Refusing migration: source DB denial was not verified as authorization-denied.', 'sally_simple_contact_not_isolated' ); return true;
}
function sally_simple_contact_conditional( $attrs ) {
	if ( ! array_key_exists( 'conditionalLogic', $attrs ) ) return '';
	$c = $attrs['conditionalLogic']; $bad = sally_simple_contact_unknown( $c, array( 'advanced', 'innerContent' ), 'conditionalLogic' ); if ( $bad ) return $bad;
	$a = $c['advanced'] ?? array(); $bad = sally_simple_contact_unknown( $a, array( 'enable', 'relation' ), 'conditionalLogic.advanced' ); if ( $bad ) return $bad;
	$enabled = sally_simple_contact_value( $a['enable'] ?? array(), null ); if ( ! in_array( $enabled, array( 'on', 'off' ), true ) ) return 'conditional logic: enable must be on or off';
	if ( isset( $a['relation'] ) && ! in_array( sally_simple_contact_value( $a['relation'] ), array( 'on', 'off' ), true ) ) return 'conditional logic: relation must be on or off';
	$rules = sally_simple_contact_value( $c['innerContent'] ?? array(), array() );
	if ( 'on' === $enabled || ( is_array( $rules ) && count( $rules ) ) ) return 'conditional logic is enabled or contains rules and is not representable by WPForms Lite';
	return '';
}
function sally_simple_contact_field( $field, $index ) {
	if ( 'divi/contact-field' !== ( $field['blockName'] ?? '' ) ) return sally_simple_contact_error( 'Unsupported nested contact-form module.', 'sally_simple_contact_unsupported_rule' );
	$a = $field['attrs'] ?? array(); $bad = sally_simple_contact_unknown( $a, array( 'module', 'field', 'checkbox', 'radio', 'fieldItem', 'conditionalLogic', 'builderVersion' ), 'field.attrs' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); foreach ( array( 'module', 'field', 'checkbox', 'radio' ) as $presentation ) if ( isset( $a[ $presentation ] ) ) { $bad = sally_simple_contact_unknown( $a[ $presentation ], array( 'decoration' ), 'field.attrs.' . $presentation ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); }
	$logic = sally_simple_contact_conditional( $a ); if ( $logic ) return sally_simple_contact_error( 'Field ' . $index . ': ' . $logic, 'sally_simple_contact_unsupported_rule' );
	$item = $a['fieldItem'] ?? array(); $bad = sally_simple_contact_unknown( $item, array( 'innerContent', 'advanced' ), 'fieldItem' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' );
	$x = $item['advanced'] ?? array(); $bad = sally_simple_contact_unknown( $x, array( 'id', 'type', 'required', 'allowedSymbols', 'minLength', 'maxLength', 'fullwidth' ), 'fieldItem.advanced' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' );
	$id = sally_simple_contact_value( $x['id'] ?? array(), null ); $label = sally_simple_contact_value( $item['innerContent'] ?? array(), null ); $type = strtolower( (string) sally_simple_contact_value( $x['type'] ?? array(), '' ) );
	$map = array( 'input' => 'text', 'text' => 'textarea', 'email' => 'email' );
	if ( ! is_string( $id ) || '' === trim( $id ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $id ) || ! is_string( $label ) || '' === trim( $label ) ) return sally_simple_contact_error( 'Field identity, type, or label is malformed.', 'sally_simple_contact_malformed' );
	if ( ! isset( $map[ $type ] ) ) return sally_simple_contact_error( 'Field type is unsupported or unknown.', 'sally_simple_contact_unsupported_rule' );
	$required = sally_simple_contact_value( $x['required'] ?? array(), null ); if ( ! in_array( $required, array( 'on', 'off' ), true ) ) return sally_simple_contact_error( 'Field required validation is missing or malformed.', 'sally_simple_contact_invalid_validation' );
	$min = 0; $max = 0;
	foreach ( array( 'minLength', 'maxLength' ) as $k ) {
		if ( ! isset( $x[ $k ] ) ) continue;
		$raw = sally_simple_contact_value( $x[ $k ], null );
		if ( is_bool( $raw ) || ! ( is_int( $raw ) || is_string( $raw ) ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', (string) $raw ) ) return sally_simple_contact_error( 'Field length validation is malformed.', 'sally_simple_contact_invalid_validation' );
		if ( 'minLength' === $k ) $min = (int) $raw; else $max = (int) $raw;
	}
	if ( $min > 0 ) return sally_simple_contact_error( 'Minimum length validation is not representable by WPForms Lite.', 'sally_simple_contact_unsupported_rule' );
	if ( isset( $x['allowedSymbols'] ) && ! in_array( sally_simple_contact_value( $x['allowedSymbols'] ), array( '', 'all' ), true ) ) return sally_simple_contact_error( 'Field validation is not representable by WPForms Lite.', 'sally_simple_contact_unsupported_rule' );
	return array( 'source_id' => $id, 'label' => $label, 'type' => $map[ $type ], 'required' => 'on' === $required, 'max_length' => $max );
}
function sally_simple_contact_wpforms_field( $field, $id ) {
	$data = array( 'id' => (string) $id, 'type' => $field['type'], 'label' => $field['label'], 'required' => $field['required'] ? '1' : '0', 'size' => 'medium', 'limit_enabled' => $field['max_length'] > 0 ? '1' : '0' );
	if ( $field['max_length'] > 0 ) { $data['limit_count'] = $field['max_length']; $data['limit_mode'] = 'characters'; }
	return $data;
}
function sally_simple_contact_plan( $block, $page_id = 0 ) {
	if ( ! is_array( $block ) || 'divi/contact-form' !== ( $block['blockName'] ?? '' ) ) return sally_simple_contact_error( 'A Divi contact form is required.', 'sally_simple_contact_malformed' );
	$a = $block['attrs'] ?? array(); $tree_error = sally_simple_contact_validate_value_tree( $block, 'form' ); if ( $tree_error ) return sally_simple_contact_error( $tree_error, 'sally_simple_contact_unsupported_rule' ); $bad = sally_simple_contact_unknown( $a, array( 'module', 'title', 'field', 'button', 'email', 'builderVersion', 'dynamicOptionGroups' ), 'attrs' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' );
	$bad = sally_simple_contact_unknown( $a['module'] ?? array(), array( 'advanced', 'decoration' ), 'module' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); $m = $a['module']['advanced'] ?? array(); $bad = sally_simple_contact_unknown( $m, array( 'uniqueId', 'successMessage', 'spamProtection' ), 'module.advanced' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' );
	$success = sally_simple_contact_value( $m['successMessage'] ?? array(), '' ); if ( ! is_string( $success ) || '' === trim( $success ) ) return sally_simple_contact_error( 'Success message is missing or empty.', 'sally_simple_contact_malformed' );
	$title_attrs = $a['title'] ?? array(); $bad = sally_simple_contact_unknown( $title_attrs, array( 'innerContent' ), 'title' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); $form_title = sally_simple_contact_text_value( $title_attrs['innerContent'] ?? array(), '' ); if ( '' === trim( $form_title ) && $page_id ) { $source_post = get_post( $page_id ); $form_title = $source_post ? (string) get_the_title( $page_id ) : ''; } if ( '' === trim( $form_title ) ) return sally_simple_contact_error( 'Form title is missing or empty.', 'sally_simple_contact_malformed' );
	$button_attrs = $a['button'] ?? array(); $bad = sally_simple_contact_unknown( $button_attrs, array( 'decoration', 'innerContent' ), 'button' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); $button_value = $button_attrs['innerContent']['desktop']['value'] ?? array(); if ( is_array( $button_value ) ) { $bad = sally_simple_contact_unknown( $button_value, array( 'text' ), 'button.innerContent.desktop.value' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); } $submit_text = sally_simple_contact_text_value( $button_attrs['innerContent'] ?? array(), '' ); if ( '' === trim( $submit_text ) ) return sally_simple_contact_error( 'Submit label is missing or empty.', 'sally_simple_contact_malformed' );
	$e = $a['email'] ?? array(); $bad = sally_simple_contact_unknown( $e, array( 'advanced', 'innerContent' ), 'email' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' ); $ea = $e['advanced'] ?? array(); $bad = sally_simple_contact_unknown( $ea, array( 'receiver', 'subject', 'message' ), 'email.advanced' ); if ( $bad ) return sally_simple_contact_error( $bad, 'sally_simple_contact_unsupported_rule' );
	$recipient = sally_simple_contact_value( $ea['receiver'] ?? array(), null ); if ( ! is_string( $recipient ) || $recipient !== trim( $recipient ) || ! is_email( $recipient ) || false !== strpos( $recipient, ',' ) ) return sally_simple_contact_error( 'Notification recipient is not one valid literal address.', 'sally_simple_contact_invalid_recipient' );
	$fields = array(); foreach ( (array) ( $block['innerBlocks'] ?? array() ) as $i => $f ) { if ( 'divi/heading' === ( $f['blockName'] ?? '' ) ) continue; $v = sally_simple_contact_field( $f, $i ); if ( is_wp_error( $v ) ) return $v; $fields[] = $v; }
	if ( 4 !== count( $fields ) ) return sally_simple_contact_error( 'Exactly four simple contact fields are required.', 'sally_simple_contact_unsupported_rule' );
	$raw_template = sally_simple_contact_value( $e['innerContent'] ?? array(), null ); if ( ! is_string( $raw_template ) ) return sally_simple_contact_error( 'Email message template is missing.', 'sally_simple_contact_malformed' );
	$ids = array_column( $fields, 'source_id' ); if ( count( $ids ) !== count( array_unique( $ids ) ) ) return sally_simple_contact_error( 'Duplicate field identities are not supported.', 'sally_simple_contact_invalid_validation' );
	$subject = isset( $ea['subject'] ) ? sally_simple_contact_text_value( $ea['subject'], '' ) : trim( strtok( $raw_template, "\n" ) ); if ( '' === trim( $subject ) ) return sally_simple_contact_error( 'Notification subject is missing or empty.', 'sally_simple_contact_malformed' );
	$template = isset( $ea['message'] ) ? sally_simple_contact_value( $ea['message'], null ) : preg_replace( '/^[^\n]*\n?/', '', $raw_template, 1 ); if ( ! is_string( $template ) || '' === trim( $template ) ) return sally_simple_contact_error( 'Email message template is missing.', 'sally_simple_contact_malformed' );
	preg_match_all( '/%%([A-Za-z0-9_-]+)%%/', $template, $matches ); if ( 4 !== count( $matches[1] ) || array_diff( $matches[1], $ids ) || array_diff( $ids, $matches[1] ) ) return sally_simple_contact_error( 'Email message placeholders do not resolve exactly once to all field IDs.', 'sally_simple_contact_invalid_template' );
	$convert = static function ( $text ) use ( $ids ) { return preg_replace_callback( '/%%([A-Za-z0-9_-]+)%%/', static function ( $match ) use ( $ids ) { return '{field_id="' . ( array_search( $match[1], $ids, true ) + 1 ) . '"}'; }, $text ); };
	$converted = $convert( $template ); if ( preg_match( '/%%([A-Za-z0-9_-]+)%%/', $subject ) && ( ! preg_match_all( '/%%([A-Za-z0-9_-]+)%%/', $subject, $subject_matches ) || array_diff( $subject_matches[1], $ids ) ) ) return sally_simple_contact_error( 'Notification subject placeholders do not resolve to field IDs.', 'sally_simple_contact_invalid_template' );
	return array( 'page_id' => (int) $page_id, 'form_title' => $form_title, 'submit_text' => $submit_text, 'processing_text' => null, 'fields' => $fields, 'recipient' => $recipient, 'subject' => $convert( $subject ), 'message' => $converted, 'success' => $success, 'source_hash' => hash( 'sha256', serialize( $block ) ) );
}
function sally_simple_contact_find() { $out = array(); foreach ( SALLY_SIMPLE_CONTACT_PAGES as $id => $slug ) { $p = get_post( $id ); if ( ! $p || 'publish' !== $p->post_status || $slug !== $p->post_name ) return sally_simple_contact_error( 'Published source page identity or status does not match.', 'sally_simple_contact_source_gap' ); $walk = function ( $bs ) use ( &$walk, &$out, $id ) { foreach ( $bs as $b ) { if ( 'divi/contact-form' === ( $b['blockName'] ?? '' ) ) $out[] = array( 'page_id' => $id, 'block' => $b ); if ( ! empty( $b['innerBlocks'] ) ) $walk( $b['innerBlocks'] ); } }; $walk( parse_blocks( $p->post_content ) ); } return $out; }
function sally_simple_contact_report( $apply = false ) {
	$g = sally_simple_contact_preview_guard(); if ( is_wp_error( $g ) ) return $g; $found = sally_simple_contact_find(); if ( is_wp_error( $found ) ) return $found; $plans = array(); foreach ( $found as $entry ) { $p = sally_simple_contact_plan( $entry['block'], $entry['page_id'] ); if ( is_wp_error( $p ) ) return sally_simple_contact_error( 'Migration refused: source form is outside the verified simple subset; no WPForms form was written.', $p->get_error_code(), array( 'page_id' => $entry['page_id'] ) ); $plans[] = array( 'page_id' => $p['page_id'], 'status' => 'safe', 'field_count' => count( $p['fields'] ), 'field_types' => array_column( $p['fields'], 'type' ) ); }
	if ( ! $apply ) return array( 'status' => 'preview_only', 'forms' => $plans, 'differences' => array( 'standalone Sally Arithmetic CAPTCHA plugin must be active for arithmetic protection; WPForms Lite time-limit alone is not equivalent to the source captcha', 'source has no processing-label setting; WPForms default processing behavior is retained' ) );
	if ( ! function_exists( 'wpforms' ) || ! is_object( wpforms()->obj( 'form' ) ) ) return sally_simple_contact_error( 'Apply refused: installed WPForms Lite form API is unavailable.', 'sally_simple_contact_api_unavailable' );
	if ( ! function_exists( 'wpforms_current_user_can' ) || ! wpforms_current_user_can( 'create_forms' ) ) return sally_simple_contact_error( 'Apply refused: the current WP-CLI user cannot create WPForms forms; rerun in the isolated clone with an authorized admin user.', 'sally_simple_contact_capability_required' );
	$created = array(); $snapshot = sally_simple_contact_snapshot_state(); try { foreach ( $found as $entry ) { $p = sally_simple_contact_plan( $entry['block'], $entry['page_id'] ); $title = $p['form_title']; $existing = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'meta_key' => SALLY_SIMPLE_CONTACT_META, 'meta_value' => $p['source_hash'], 'fields' => 'ids', 'numberposts' => 1 ) ); $force_test_create = defined( 'SALLY_SIMPLE_CONTACT_TEST' ) && '1' === getenv( 'SALLY_SIMPLE_CONTACT_TEST_FORCE_CREATE' ); if ( $existing && ! $force_test_create ) continue; $data = array( 'field_id' => 5, 'fields' => array(), 'settings' => array( 'form_title' => $title, 'submit_text' => $p['submit_text'], 'notification_enable' => '1', 'notifications' => array( '1' => array( 'notification_name' => 'Divi notification', 'email' => $p['recipient'], 'subject' => $p['subject'], 'sender_name' => '{admin_name}', 'sender_address' => '{admin_email}', 'message' => $p['message'] ) ), 'confirmations' => array( '1' => array( 'type' => 'message', 'message' => $p['success'], 'message_scroll' => '1' ) ), 'anti_spam' => array( 'time_limit' => array( 'enable' => '1', 'duration' => '2' ) ) ) ); if ( null !== $p['processing_text'] ) $data['settings']['submit_text_processing'] = $p['processing_text']; foreach ( $p['fields'] as $i => $f ) $data['fields'][ (string) ( $i + 1 ) ] = sally_simple_contact_wpforms_field( $f, $i + 1 ); if ( getenv( 'SALLY_SIMPLE_CONTACT_FAIL_AFTER' ) === (string) count( $created ) && count( $created ) > 0 ) throw new RuntimeException( 'Injected second-form failure.' ); $creation_args = array( 'post_content' => wpforms_encode( $data ) ); $snapshot_ids = $snapshot['ids']; $ownership_callback = static function ( $hook_id, $hook_form = array() ) use ( &$created, $snapshot_ids, $title ) { if ( ! is_numeric( $hook_id ) || (int) $hook_id < 1 || in_array( (int) $hook_id, $snapshot_ids, true ) || ! is_array( $hook_form ) || ( $hook_form['post_type'] ?? '' ) !== 'wpforms' || (string) ( $hook_form['post_title'] ?? '' ) !== (string) $title ) return; if ( ! in_array( (int) $hook_id, $created, true ) ) $created[] = (int) $hook_id; }; add_action( 'wpforms_create_form', $ownership_callback, 1, 3 ); try { $id = wpforms()->obj( 'form' )->add( $title, $creation_args, array( 'builder' => true ) ); } finally { remove_action( 'wpforms_create_form', $ownership_callback, 1 ); } if ( ! $id ) throw new Exception( 'WPForms form creation failed.' ); if ( ! in_array( (int) $id, $created, true ) ) $created[] = (int) $id; if ( defined( 'SALLY_SIMPLE_CONTACT_TEST' ) && '1' === getenv( 'SALLY_SIMPLE_CONTACT_FAIL_AFTER_ADD' ) ) throw new RuntimeException( 'Injected post-add failure.' ); $data['id'] = (int) $id; if ( defined( 'SALLY_SIMPLE_CONTACT_TEST' ) && '1' === getenv( 'SALLY_SIMPLE_CONTACT_FAIL_DURING_UPDATE' ) ) throw new RuntimeException( 'Injected update failure.' ); if ( ! wpforms()->obj( 'form' )->update( $id, $data, array( 'cap' => 'create_forms' ) ) ) throw new Exception( 'WPForms form update failed.' ); if ( defined( 'SALLY_SIMPLE_CONTACT_TEST' ) && '1' === getenv( 'SALLY_SIMPLE_CONTACT_FAIL_DURING_META' ) ) throw new RuntimeException( 'Injected metadata failure.' ); if ( false === update_post_meta( $id, SALLY_SIMPLE_CONTACT_META, $p['source_hash'] ) ) throw new Exception( 'WPForms migration metadata update failed.' ); if ( defined( 'SALLY_SIMPLE_CONTACT_TEST' ) && '1' === getenv( 'SALLY_SIMPLE_CONTACT_FAIL_AFTER_META' ) ) throw new RuntimeException( 'Injected post-metadata failure.' ); $saved = wpforms()->obj( 'form' )->get( $id, array( 'content_only' => true ) ); if ( ! $saved || ( is_array( $saved ) ? empty( $saved['fields'] ) : empty( $saved->fields ) ) ) throw new Exception( 'WPForms editable form verification failed.' ); } } catch ( Throwable $e ) { if ( ! sally_simple_contact_rollback( $created, $snapshot ) ) return sally_simple_contact_error( 'Migration failed and atomic cleanup could not be verified; apply is disabled.', 'sally_simple_contact_atomicity_unproven' ); return sally_simple_contact_error( 'Migration failed and created forms were rolled back; source content and existing form metadata were not changed.', 'sally_simple_contact_rolled_back' ); }
	return array( 'status' => 'applied', 'created' => count( $created ), 'differences' => array( 'standalone Sally Arithmetic CAPTCHA plugin must be active for arithmetic protection; WPForms Lite time-limit alone is not equivalent to the source captcha', 'source has no processing-label setting; WPForms default processing behavior is retained' ) );
}
if ( ! defined( 'SALLY_SIMPLE_CONTACT_TEST' ) ) { $r = sally_simple_contact_report( isset( $args ) && in_array( 'apply', (array) $args, true ) ); if ( is_wp_error( $r ) ) { WP_CLI::error( wp_json_encode( array( 'error' => $r->get_error_code(), 'message' => $r->get_error_message(), 'data' => $r->get_error_data() ), JSON_UNESCAPED_SLASHES ) ); exit( 1 ); } WP_CLI::line( wp_json_encode( $r, JSON_UNESCAPED_SLASHES ) ); }

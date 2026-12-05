<?php
/**
 * Isolated-preview-only Divi contact-form migration planner.
 *
 * This command fails closed when WPForms Lite cannot represent the source
 * validation or conditional behavior. It never reads or prints submissions.
 *
 * Usage: wp eval-file .../migrate-contact-form.php [--report|--apply]
 */

const SALLY_CONTACT_FORM_PAGES = array( 987550602 => 'home', 987550609 => 'contact-us' );
const SALLY_CONTACT_FORM_BACKUP_META = '_sally_theme_contact_form_migration_backup';
const SALLY_CONTACT_FORM_HASH_META = '_sally_theme_contact_form_migration_hash';

function sally_contact_fail( $message, $code = 'sally_contact_migration_failed', $data = array() ) {
	return new WP_Error( $code, $message, $data );
}

function sally_contact_assert_preview() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$marker = getenv( 'SALLY_THEME_PREVIEW_MARKER' );
	$source_db = getenv( 'SALLY_THEME_SOURCE_DATABASE' );
	if ( 'local' !== ( defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : '' ) || ! in_array( $host, array( '127.0.0.1', 'localhost' ), true ) || 'sally_theme' !== get_stylesheet() || ! is_string( $marker ) || ! preg_match( '/^[a-f0-9]{64}$/', $marker ) || ! is_string( $source_db ) || '' === $source_db || ! defined( 'DB_USER' ) || 'root' === DB_USER || ! defined( 'DB_NAME' ) || DB_NAME === $source_db || ! class_exists( 'mysqli' ) ) {
		return sally_contact_fail( 'Refusing migration: isolated preview marker and clone-credential proof are required.', 'sally_contact_not_isolated' );
	}
	$expected = hash_hmac( 'sha256', DB_NAME . '|' . DB_USER . '|' . home_url(), DB_PASSWORD );
	if ( ! hash_equals( $expected, $marker ) ) { return sally_contact_fail( 'Refusing migration: preview marker is not tied to clone credentials.', 'sally_contact_not_isolated' ); }
	$clone = mysqli_init(); mysqli_options( $clone, MYSQLI_OPT_CONNECT_TIMEOUT, 2 );
	if ( ! @mysqli_real_connect( $clone, DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, 3306 ) ) { return sally_contact_fail( 'Refusing migration: clone credential verification failed.', 'sally_contact_not_isolated' ); }
	mysqli_close( $clone );
	$source = mysqli_init(); mysqli_options( $source, MYSQLI_OPT_CONNECT_TIMEOUT, 2 );
	$connected = @mysqli_real_connect( $source, DB_HOST, DB_USER, DB_PASSWORD, $source_db, 3306 );
	$error = mysqli_connect_errno();
	if ( $connected ) { mysqli_close( $source ); return sally_contact_fail( 'Refusing migration: clone credentials can reach the source database.', 'sally_contact_source_reachable' ); }
	mysqli_close( $source );
	if ( ! in_array( $error, array( 1044, 1045 ), true ) ) { return sally_contact_fail( 'Refusing migration: source DB denial was not verified as authorization-denied.', 'sally_contact_not_isolated' ); }
	return true;
}

function sally_contact_value( $value, $default = '' ) {
	if ( is_string( $value ) || is_numeric( $value ) || is_bool( $value ) ) { return $value; }
	if ( ! is_array( $value ) ) { return $default; }
	if ( isset( $value['desktop']['value'] ) ) { return $value['desktop']['value']; }
	if ( isset( $value['innerContent'] ) ) { return sally_contact_value( $value['innerContent'], $default ); }
	return $default;
}

function sally_contact_unknown_key( $value, $allowed, $path ) {
	if ( ! is_array( $value ) ) { return $path . ': expected an object'; }
	foreach ( array_keys( $value ) as $key ) { if ( ! in_array( $key, $allowed, true ) ) { return $path . '.' . $key . ': unsupported attribute'; } }
	return '';
}

function sally_contact_field_type( $field ) {
	$attrs = $field['attrs'] ?? array();
	$advanced = $attrs['fieldItem']['advanced'] ?? array();
	if ( ! array_key_exists( 'type', $advanced ) ) { return sally_contact_fail( 'Field type is required; refusing an implicit field type.', 'sally_contact_missing_field_type' ); }
	$type = strtolower( (string) sally_contact_value( $advanced['type'] ) );
	$mapped = array( 'input' => 'text', 'text' => 'textarea', 'email' => 'email' )[ $type ] ?? '';
	if ( '' === $mapped ) { return sally_contact_fail( 'Field type is unsupported or unknown.', 'sally_contact_unsupported_field_type' ); }
	return $mapped;
}

function sally_contact_validate_recipient( $attrs, &$recipient ) {
	$email = $attrs['email'] ?? array();
	$unknown = sally_contact_unknown_key( $email, array( 'advanced', 'innerContent' ), 'attrs.email' );
	if ( '' !== $unknown ) { return $unknown; }
	$advanced = $email['advanced'] ?? array();
	$unknown = sally_contact_unknown_key( $advanced, array( 'receiver' ), 'attrs.email.advanced' );
	if ( '' !== $unknown ) { return $unknown; }
	$recipient = sally_contact_value( $advanced['receiver'] ?? array(), null );
	if ( ! is_string( $recipient ) || '' === trim( $recipient ) ) { return 'notification recipient: missing or non-static recipient semantics'; }
	$parts = array_map( 'trim', explode( ',', $recipient ) );
	if ( count( $parts ) > 5 || count( array_filter( $parts, 'is_email' ) ) !== count( $parts ) ) { return 'notification recipient: recipient semantics are not a preservable email address list'; }
	return '';
}

function sally_contact_validate_conditional( $attrs ) {
	if ( ! array_key_exists( 'conditionalLogic', $attrs ) ) { return ''; }
	$logic = $attrs['conditionalLogic'];
	$unknown = sally_contact_unknown_key( $logic, array( 'advanced', 'innerContent' ), 'attrs.conditionalLogic' );
	if ( '' !== $unknown ) { return $unknown; }
	$advanced = $logic['advanced'] ?? array();
	$unknown = sally_contact_unknown_key( $advanced, array( 'enable', 'relation' ), 'attrs.conditionalLogic.advanced' );
	if ( '' !== $unknown ) { return $unknown; }
	$enabled = sally_contact_value( $advanced['enable'] ?? array(), 'off' );
	if ( ! in_array( $enabled, array( 'on', 'off' ), true ) ) { return 'conditional logic: enable must be on or off'; }
	if ( isset( $advanced['relation'] ) && ! in_array( sally_contact_value( $advanced['relation'] ), array( 'on', 'off' ), true ) ) { return 'conditional logic: relation must be on or off'; }
	if ( 'on' === $enabled ) {
		$rules = sally_contact_value( $logic['innerContent'] ?? array(), null );
		if ( ! is_array( $rules ) ) { return 'conditional logic: enabled rules must be an array'; }
		foreach ( $rules as $rule ) { if ( ! is_array( $rule ) || array_diff( array_keys( $rule ), array( 'field', 'condition', 'value' ) ) || array_diff( array( 'field', 'condition', 'value' ), array_keys( $rule ) ) ) { return 'conditional logic: rule schema is unsupported'; } }
	}
	return 'conditional logic is not representable by WPForms Lite';
}

function sally_contact_validate_field( $field, $index ) {
	$attrs = $field['attrs'] ?? array();
	$unknown = sally_contact_unknown_key( $attrs, array( 'module', 'field', 'checkbox', 'radio', 'fieldItem', 'conditionalLogic', 'builderVersion' ), 'field[' . $index . '].attrs' );
	if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
	foreach ( array( 'module', 'field', 'checkbox', 'radio' ) as $presentation_key ) {
		if ( isset( $attrs[ $presentation_key ] ) ) {
			$unknown = sally_contact_unknown_key( $attrs[ $presentation_key ], array( 'decoration' ), 'field[' . $index . '].attrs.' . $presentation_key );
			if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
		}
	}
	$field_item = $attrs['fieldItem'] ?? array();
	$unknown = sally_contact_unknown_key( $field_item, array( 'innerContent', 'advanced' ), 'field[' . $index . '].attrs.fieldItem' );
	if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
	$advanced = $field_item['advanced'] ?? array();
	$unknown = sally_contact_unknown_key( $advanced, array( 'id', 'type', 'required', 'allowedSymbols', 'minLength', 'maxLength', 'checkboxOptions', 'radioOptions', 'selectOptions', 'fullwidth' ), 'field[' . $index . '].attrs.fieldItem.advanced' );
	if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
	$type = sally_contact_field_type( $field );
	if ( is_wp_error( $type ) ) { return $type; }
	$id = sally_contact_value( $advanced['id'] ?? array(), null );
	if ( ! is_string( $id ) || '' === trim( $id ) ) { return sally_contact_fail( 'Field identity is missing or malformed.', 'sally_contact_malformed' ); }
	if ( ! array_key_exists( 'required', $advanced ) || ! in_array( sally_contact_value( $advanced['required'] ), array( 'on', 'off' ), true ) ) { return sally_contact_fail( 'Field required validation is missing or malformed.', 'sally_contact_invalid_validation' ); }
	if ( isset( $advanced['allowedSymbols'] ) && ! in_array( sally_contact_value( $advanced['allowedSymbols'] ), array( '', 'all', 'letters', 'numbers', 'alphanumeric' ), true ) ) { return sally_contact_fail( 'Field allowed-symbol validation is unsupported.', 'sally_contact_invalid_validation' ); }
	foreach ( array( 'minLength', 'maxLength' ) as $key ) { if ( isset( $advanced[ $key ] ) && ( ! is_numeric( sally_contact_value( $advanced[ $key ] ) ) || (int) sally_contact_value( $advanced[ $key ] ) < 0 ) ) { return sally_contact_fail( 'Field length validation is malformed.', 'sally_contact_invalid_validation' ); } }
	foreach ( array( 'checkboxOptions', 'radioOptions', 'selectOptions' ) as $key ) { if ( isset( $advanced[ $key ] ) ) { return sally_contact_fail( 'Field options are unsupported by the approved field allowlist.', 'sally_contact_invalid_options' ); } }
	$conditional = sally_contact_validate_conditional( $attrs );
	if ( '' !== $conditional ) { return sally_contact_fail( 'Field ' . $index . ': ' . $conditional, 'sally_contact_structural_gap' ); }
	$label = sally_contact_value( $field_item['innerContent'] ?? array(), null );
	if ( ! is_string( $label ) || '' === trim( $label ) ) { return sally_contact_fail( 'Field label is missing or malformed.', 'sally_contact_malformed' ); }
	return array(
		'id' => $id,
		'type' => $type,
		'required' => 'on' === sally_contact_value( $advanced['required'] ),
		'allowed_symbols' => isset( $advanced['allowedSymbols'] ) ? sally_contact_value( $advanced['allowedSymbols'] ) : '',
		'min_length' => isset( $advanced['minLength'] ) ? (int) sally_contact_value( $advanced['minLength'] ) : null,
		'max_length' => isset( $advanced['maxLength'] ) ? (int) sally_contact_value( $advanced['maxLength'] ) : null,
	);
}

function sally_contact_plan( $form_block, $page_id = 0 ) {
	if ( ! is_array( $form_block ) || 'divi/contact-form' !== ( $form_block['blockName'] ?? '' ) ) { return sally_contact_fail( 'A Divi contact form is required.', 'sally_contact_malformed' ); }
	$attrs = $form_block['attrs'] ?? array();
	$unknown = sally_contact_unknown_key( $attrs, array( 'module', 'title', 'field', 'button', 'email', 'builderVersion', 'dynamicOptionGroups' ), 'attrs' );
	if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
	if ( isset( $attrs['module'] ) ) {
		$unknown = sally_contact_unknown_key( $attrs['module'], array( 'advanced', 'decoration' ), 'attrs.module' );
		if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
		$unknown = sally_contact_unknown_key( $attrs['module']['advanced'] ?? array(), array( 'uniqueId', 'successMessage', 'spamProtection' ), 'attrs.module.advanced' );
		if ( '' !== $unknown ) { return sally_contact_fail( $unknown, 'sally_contact_unsupported_attribute' ); }
	}
	$recipient = null; $recipient_gap = sally_contact_validate_recipient( $attrs, $recipient );
	$gaps = array(); if ( '' !== $recipient_gap ) { $gaps[] = $recipient_gap; }
	$fields = array();
	foreach ( (array) ( $form_block['innerBlocks'] ?? array() ) as $index => $field ) {
		if ( 'divi/contact-field' !== ( $field['blockName'] ?? '' ) ) { $gaps[] = 'field ' . $index . ': unsupported nested module'; continue; }
		$validated = sally_contact_validate_field( $field, $index );
		if ( is_wp_error( $validated ) ) { $gaps[] = 'field ' . $index . ': ' . $validated->get_error_message(); continue; }
		$fields[] = $validated;
	}
	if ( $gaps ) { return sally_contact_fail( 'Cannot migrate form safely; structural gaps: ' . implode( '; ', $gaps ) . '.', 'sally_contact_structural_gap', array( 'gaps' => $gaps, 'page_id' => (int) $page_id ) ); }
	if ( ! $fields ) { return sally_contact_fail( 'Cannot migrate an empty contact form.', 'sally_contact_structural_gap' ); }
	return array( 'page_id' => (int) $page_id, 'field_count' => count( $fields ), 'fields' => $fields, 'recipient_semantics' => 'validated email address list; value never printed' );
}

function sally_contact_find_forms() {
	$out = array();
	foreach ( SALLY_CONTACT_FORM_PAGES as $page_id => $slug ) {
		$post = get_post( $page_id );
		if ( ! $post || 'publish' !== $post->post_status || $slug !== $post->post_name ) { return sally_contact_fail( 'Published form source page identity or status does not match.', 'sally_contact_source_gap' ); }
		$walk = function ( $blocks ) use ( &$walk, &$out, $page_id ) {
			foreach ( $blocks as $block ) {
				if ( 'divi/contact-form' === ( $block['blockName'] ?? '' ) ) { $out[] = array( 'page_id' => $page_id, 'block' => $block ); }
				if ( ! empty( $block['innerBlocks'] ) ) { $walk( $block['innerBlocks'] ); }
			}
		};
		$walk( parse_blocks( $post->post_content ) );
	}
	return $out;
}

function sally_contact_report( $apply = false ) {
	$guard = sally_contact_assert_preview();
	if ( is_wp_error( $guard ) ) { return $guard; }
	$found = sally_contact_find_forms();
	if ( is_wp_error( $found ) ) { return $found; }
	$plans = array();
	foreach ( $found as $entry ) {
		$plan = sally_contact_plan( $entry['block'], $entry['page_id'] );
		if ( is_wp_error( $plan ) ) { $plans[] = array( 'page_id' => $entry['page_id'], 'status' => 'rejected', 'code' => $plan->get_error_code(), 'gaps' => $plan->get_error_data()['gaps'] ?? array() ); continue; }
		$plans[] = array( 'page_id' => $entry['page_id'], 'status' => 'safe', 'field_count' => $plan['field_count'], 'fields' => array_map( static function ( $field ) { return array( 'type' => $field['type'], 'required' => $field['required'] ); }, $plan['fields'] ) );
	}
	$rejected = array_filter( $plans, static function ( $plan ) { return 'rejected' === $plan['status']; } );
	if ( $rejected ) { return sally_contact_fail( 'Migration refused: one or more published Divi forms have structural gaps; no WPForms forms were created.', 'sally_contact_structural_gap', array( 'forms' => $plans ) ); }
	if ( ! $apply ) { return array( 'status' => 'preview_only', 'forms' => $plans ); }
	return sally_contact_fail( 'Migration apply is intentionally disabled until the isolated preview proves WPForms field and notification parity.', 'sally_contact_apply_disabled' );
}

if ( ! defined( 'SALLY_CONTACT_FORM_TEST' ) ) {
	$args = isset( $args ) && is_array( $args ) ? $args : array();
	$result = sally_contact_report( in_array( 'apply', $args, true ) );
	if ( is_wp_error( $result ) ) { WP_CLI::error( wp_json_encode( array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); exit( 1 ); }
	WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}

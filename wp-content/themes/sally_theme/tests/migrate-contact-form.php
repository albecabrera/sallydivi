<?php
/** Public-CLI contract tests for the contact-form migration boundary. */
define( 'SALLY_CONTACT_FORM_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/migrate-contact-form.php';

function sally_contact_test_fail( $message ) { WP_CLI::error( $message ); exit( 1 ); }

$guard = sally_contact_assert_preview();
if ( ! is_wp_error( $guard ) || 'sally_contact_not_isolated' !== $guard->get_error_code() ) { sally_contact_test_fail( 'Migration must refuse a preview without independently supplied isolation proof.' ); }

$before = array();
foreach ( SALLY_CONTACT_FORM_PAGES as $id => $slug ) { $before[ $id ] = array( get_post( $id )->post_content, get_post_meta( $id, SALLY_CONTACT_FORM_BACKUP_META, true ), (int) ( wp_count_posts( 'wpforms' )->publish ?? 0 ) ); }
$rejected = sally_contact_report();
if ( ! is_wp_error( $rejected ) || 'sally_contact_not_isolated' !== $rejected->get_error_code() ) { sally_contact_test_fail( 'Unproven preview input was not rejected.' ); }
foreach ( SALLY_CONTACT_FORM_PAGES as $id => $slug ) { $after = get_post( $id ); if ( $after->post_content !== $before[ $id ][0] || get_post_meta( $id, SALLY_CONTACT_FORM_BACKUP_META, true ) !== $before[ $id ][1] || (int) ( wp_count_posts( 'wpforms' )->publish ?? 0 ) !== $before[ $id ][2] ) { sally_contact_test_fail( 'Rejected input changed source content, backup metadata, or form counters.' ); } }

function sally_contact_test_form( $type = 'input', $required = 'on' ) {
	$field = array(
		'blockName' => 'divi/contact-field',
		'attrs' => array(
			'fieldItem' => array(
				'innerContent' => array( 'desktop' => array( 'value' => 'Synthetic label' ) ),
				'advanced' => array(
					'id' => array( 'desktop' => array( 'value' => 'synthetic-field' ) ),
					'type' => array( 'desktop' => array( 'value' => $type ) ),
					'required' => array( 'desktop' => array( 'value' => $required ) ),
				),
			),
		),
	);
	return array(
		'blockName' => 'divi/contact-form',
		'attrs' => array( 'email' => array( 'advanced' => array( 'receiver' => array( 'desktop' => array( 'value' => 'one@example.com,two@example.com' ) ) ) ) ),
		'innerBlocks' => array( $field ),
	);
}

foreach ( array( 'input' => 'text', 'text' => 'textarea', 'email' => 'email' ) as $source_type => $expected_type ) {
	$plan = sally_contact_plan( sally_contact_test_form( $source_type ), 42 );
	if ( is_wp_error( $plan ) || $expected_type !== $plan['fields'][0]['type'] || 1 !== $plan['field_count'] ) { sally_contact_test_fail( 'Allowed field type boundary failed for ' . $source_type . '.' ); }
}
$boundary = sally_contact_test_form( 'input', 'off' );
$boundary['innerBlocks'][0]['attrs']['fieldItem']['advanced']['allowedSymbols'] = array( 'desktop' => array( 'value' => 'alphanumeric' ) );
$boundary['innerBlocks'][0]['attrs']['fieldItem']['advanced']['minLength'] = array( 'desktop' => array( 'value' => '0' ) );
$boundary['innerBlocks'][0]['attrs']['fieldItem']['advanced']['maxLength'] = array( 'desktop' => array( 'value' => '255' ) );
$plan = sally_contact_plan( $boundary, 42 );
if ( is_wp_error( $plan ) || false !== $plan['fields'][0]['required'] || 'alphanumeric' !== $plan['fields'][0]['allowed_symbols'] || 0 !== $plan['fields'][0]['min_length'] || 255 !== $plan['fields'][0]['max_length'] ) { sally_contact_test_fail( 'Required and validation boundary was not preserved.' ); }

$bad_fields = array(
	array( 'fieldItem' => array( 'advanced' => array( 'required' => array( 'desktop' => array( 'value' => 'on' ) ) ) ) ),
	array( 'fieldItem' => array( 'advanced' => array( 'type' => array( 'desktop' => array( 'value' => 'unknown' ) ), 'required' => array( 'desktop' => array( 'value' => 'on' ) ) ) ) ),
);
foreach ( $bad_fields as $bad_field ) {
	$bad = sally_contact_test_form(); $bad['innerBlocks'][0]['attrs'] = $bad_field;
	if ( ! is_wp_error( sally_contact_plan( $bad, 42 ) ) ) { sally_contact_test_fail( 'Missing or unknown field type was accepted.' ); }
}
$unknown = sally_contact_test_form();
$unknown['innerBlocks'][0]['attrs']['fieldItem']['advanced']['unknownValidation'] = array( 'desktop' => array( 'value' => 'secret' ) );
$unknown['private_label'] = 'PRIVATE_LABEL_SHOULD_NOT_APPEAR';
$unknown_result = sally_contact_plan( $unknown, 42 );
if ( ! is_wp_error( $unknown_result ) || false !== strpos( $unknown_result->get_error_message(), 'PRIVATE_LABEL_SHOULD_NOT_APPEAR' ) || false === strpos( $unknown_result->get_error_message(), 'unsupported attribute' ) ) { sally_contact_test_fail( 'Unknown attributes or private labels were not handled safely.' ); }
$options = sally_contact_test_form();
$options['innerBlocks'][0]['attrs']['fieldItem']['advanced']['selectOptions'] = array( 'desktop' => array( 'value' => 'malformed' ) );
if ( ! is_wp_error( sally_contact_plan( $options, 42 ) ) ) { sally_contact_test_fail( 'Malformed options were accepted.' ); }

$conditional = sally_contact_test_form();
$conditional['innerBlocks'][0]['attrs']['conditionalLogic'] = array( 'advanced' => array( 'enable' => array( 'desktop' => array( 'value' => 'on' ) ), 'relation' => array( 'desktop' => array( 'value' => 'off' ) ), 'unknown' => true ), 'innerContent' => array( 'desktop' => array( 'value' => array( array( 'field' => 'x', 'condition' => 'is', 'value' => 'y' ) ) ) ) );
$gap = sally_contact_plan( $conditional, 42 );
if ( ! is_wp_error( $gap ) || false === strpos( $gap->get_error_message(), 'unsupported attribute' ) || false !== strpos( $gap->get_error_message(), 'x' ) ) { sally_contact_test_fail( 'Conditional structure was not rejected without disclosing rule data.' ); }
$conditional['innerBlocks'][0]['attrs']['conditionalLogic']['advanced'] = array( 'enable' => array( 'desktop' => array( 'value' => 'on' ) ) );
$gap = sally_contact_plan( $conditional, 42 );
if ( ! is_wp_error( $gap ) || false === strpos( $gap->get_error_message(), 'conditional logic' ) ) { sally_contact_test_fail( 'Valid conditional behavior was not rejected as unsupported.' ); }

$recipient = sally_contact_test_form();
$recipient['attrs']['email']['advanced']['receiver']['desktop']['value'] = 'PRIVATE_RECIPIENT_VALUE';
$recipient_result = sally_contact_plan( $recipient, 42 );
if ( ! is_wp_error( $recipient_result ) || false !== strpos( $recipient_result->get_error_message(), 'PRIVATE_RECIPIENT_VALUE' ) || false === strpos( $recipient_result->get_error_message(), 'recipient' ) ) { sally_contact_test_fail( 'Recipient semantics were not rejected without disclosure.' ); }

$nested = sally_contact_test_form();
$nested['innerBlocks'][] = array( 'blockName' => 'divi/text', 'attrs' => array() );
if ( ! is_wp_error( sally_contact_plan( $nested, 42 ) ) ) { sally_contact_test_fail( 'Nested unsupported modules were accepted.' ); }

$disabled = sally_contact_report( true );
if ( ! is_wp_error( $disabled ) || 'sally_contact_not_isolated' !== $disabled->get_error_code() ) { sally_contact_test_fail( 'Apply mode must not bypass isolation proof.' ); }
WP_CLI::success( 'Contact migration contract tests passed: proof rejection is no-write, safe synthetic fields plan, and conditional logic fails closed.' );

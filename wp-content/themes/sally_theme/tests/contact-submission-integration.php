<?php
/**
 * Bounded, clone-only frontend/process proof for the two simple migrated forms.
 * Output is deliberately aggregate and never includes private form data.
 */
define( 'SALLY_SIMPLE_CONTACT_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/migrate-simple-contact.php';

function sally_contact_integration_fail() { $trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 ); $line = isset( $trace[1]['line'] ) ? (int) $trace[1]['line'] : 0; throw new RuntimeException( 'assertion-line-' . $line ); }
function sally_contact_integration_assert( $condition ) { if ( ! $condition ) sally_contact_integration_fail(); }
function sally_contact_integration_forms_state() {
	wp_cache_delete( 'posts-wpforms', 'counts' ); wp_cache_delete( 'wp_count_posts-wpforms', 'counts' ); wp_cache_delete( 'wpforms_forms_first_created', 'options' );
	$ids = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	$posts = array(); $meta = array();
	foreach ( $ids as $id ) { $p = get_post( $id ); $posts[ (int) $id ] = $p ? hash( 'sha256', (string) $p->post_content ) : ''; $meta[ (int) $id ] = get_post_meta( $id ); }
	return array( 'ids' => array_map( 'intval', $ids ), 'posts' => $posts, 'meta' => $meta, 'counts' => (array) wp_count_posts( 'wpforms' ), 'first' => get_option( 'wpforms_forms_first_created', null ) );
}
function sally_contact_integration_state_same( $before ) { return serialize( $before ) === serialize( sally_contact_integration_forms_state() ); }
function sally_contact_integration_render( $id ) {
	ob_start(); wpforms_display( $id, false, false ); $html = ob_get_clean();
	sally_contact_integration_assert( false !== strpos( $html, 'wpforms-form' ) && substr_count( $html, 'wpforms-field' ) >= 4 && false !== strpos( $html, 'wpforms-submit' ) );
}
function sally_contact_integration_post( $id, $values, $nonce, $start, $end, $extra = array() ) {
	$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = array( 'wpforms' => array_merge( array( 'id' => (int) $id, 'fields' => $values, 'nonce' => $nonce ), $extra ), 'start_timestamp' => $start, 'end_timestamp' => $end );
	$process = wpforms()->obj( 'process' ); $process->process( wp_unslash( $_POST['wpforms'] ) ); return $process;
}

$created = array(); $owned = array(); $before = null;
try {
sally_contact_integration_assert( true === sally_simple_contact_preview_guard() );
// The real guard is proven by the shell before synchronization; this test must never write before apply.
$before = sally_contact_integration_forms_state();
$source_hashes = array( 987550602 => hash( 'sha256', (string) get_post( 987550602 )->post_content ), 987550609 => hash( 'sha256', (string) get_post( 987550609 )->post_content ) );
$inject_failure = true; $created_events = 0;
add_action( 'wpforms_create_form', function ( $id ) use ( &$owned, &$before, &$inject_failure, &$created_events ) {
	$id = (int) $id;
	if ( ! in_array( $id, $before['ids'], true ) ) $owned[] = $id;
	$created_events++;
	if ( $inject_failure && 1 === $created_events ) throw new RuntimeException( 'injected pre-assignment failure' );
}, 2, 3 );
putenv( 'SALLY_SIMPLE_CONTACT_TEST_FORCE_CREATE=1' );
$injected = sally_simple_contact_report( true );
sally_contact_integration_assert( is_wp_error( $injected ) && 'sally_simple_contact_rolled_back' === $injected->get_error_code() && 1 === count( $owned ) );
foreach ( $owned as $id ) { wp_delete_post( $id, true ); clean_post_cache( $id ); }
if ( null === $before['first'] ) delete_option( 'wpforms_forms_first_created' ); else update_option( 'wpforms_forms_first_created', $before['first'], false );
sally_contact_integration_assert( sally_contact_integration_state_same( $before ) );
sally_contact_integration_assert( $source_hashes[987550602] === hash( 'sha256', (string) get_post( 987550602 )->post_content ) && $source_hashes[987550609] === hash( 'sha256', (string) get_post( 987550609 )->post_content ) );
$owned = array(); $inject_failure = false; $created_events = 0;
$result = sally_simple_contact_report( true );
sally_contact_integration_assert( is_array( $result ) && 'applied' === $result['status'] && 2 === (int) $result['created'] );
$created = array_values( array_unique( $owned ) );
sally_contact_integration_assert( 2 === count( $created ) );

wp_set_current_user( 1 );
$mail = array(); $sent_mail = array(); $confirmation_hash = '';
add_filter( 'wpforms_frontend_confirmation_message', function ( $message ) use ( &$confirmation_hash ) {
	$confirmation_hash = hash( 'sha256', (string) $message );
	return $message;
}, 1 );
add_filter( 'wpforms_entry_email_atts', function ( $email ) use ( &$mail ) {
	$mail[] = array( hash( 'sha256', implode( ',', (array) $email['address'] ) ), hash( 'sha256', (string) $email['subject'] ), hash( 'sha256', (string) $email['message'] ) );
	return $email;
}, 1 );
$notification_message_hash = '';
add_filter( 'wpforms_emails_notifications_message', function ( $message ) use ( &$notification_message_hash ) {
	$notification_message_hash = hash( 'sha256', (string) $message );
	return $message;
}, 1 );
add_filter( 'pre_wp_mail', function ( $short_circuit, $atts ) use ( &$sent_mail ) {
	$sent_mail[] = array( hash( 'sha256', is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'] ), hash( 'sha256', (string) $atts['subject'] ), hash( 'sha256', (string) $atts['message'] ) );
	return true;
}, 1, 2 );

foreach ( $created as $id ) {
	$data = wpforms_decode( get_post( $id )->post_content );
	sally_contact_integration_assert( ! empty( $data['settings']['anti_spam']['time_limit']['enable'] ) && 2 === (int) $data['settings']['anti_spam']['time_limit']['duration'] );
	sally_contact_integration_render( $id );
	$state_before_reject = sally_contact_integration_forms_state(); $mail_before = count( $mail );
	$invalid = sally_contact_integration_post( $id, array(), wp_create_nonce( 'wpforms::form_' . $id ), time(), time() );
	sally_contact_integration_assert( ! empty( $invalid->errors[ $id ] ) && count( $mail ) === $mail_before && sally_contact_integration_state_same( $state_before_reject ) );
	$state_before_nonce = sally_contact_integration_forms_state(); $mail_before = count( $mail );
	$bad_nonce = sally_contact_integration_post( $id, array( 1 => 'Synthetic Name', 2 => 'synthetic@example.test', 3 => 'Synthetic Phone', 4 => 'Synthetic Message' ), 'invalid', time() - 3, time() );
	sally_contact_integration_assert( ! empty( $bad_nonce->errors ) && count( $mail ) === $mail_before );
	$success_values = array( 1 => 'Synthetic Name', 2 => 'synthetic@example.test', 3 => 'Synthetic Phone', 4 => 'Synthetic Message' );
	$elapsed_now = time();
	$challenge = sally_captcha_create( $id );
	$success = sally_contact_integration_post( $id, $success_values, wp_create_nonce( 'wpforms::form_' . $id ), $elapsed_now - 3, $elapsed_now, array( 'sally_captcha_token' => $challenge['token'], 'sally_captcha_answer' => (string) array_sum( array_map( 'intval', explode( ' + ', $challenge['question'] ) ) ) ) );
	sally_contact_integration_assert( empty( $success->errors[ $id ] ) );
	sally_contact_integration_assert( 1 === count( $mail ) - $mail_before );
	$confirmation = $success->get_confirmation_message( $success->form_data, $success->fields, $success->entry_id );
	$configured = $data['settings']['notifications']['1'];
	$configured_confirmation = $data['settings']['confirmations']['1']['message'];
	$expected_confirmation = wpautop( wpforms_process_smart_tags( $configured_confirmation, $success->form_data, $success->fields, $success->entry_id, 'confirmation' ) );
	sally_contact_integration_assert( '' !== trim( strip_tags( $confirmation ) ) && $confirmation_hash === hash( 'sha256', $expected_confirmation ) && $confirmation === $expected_confirmation );
	$notification = end( $mail );
	$resolved_recipient = wpforms_process_smart_tags( (string) $configured['email'], $success->form_data, $success->fields, $success->entry_id, 'notification-send-to-email' );
	$expected_recipient = implode( ',', array_filter( array_map( 'sanitize_email', explode( ',', $resolved_recipient ) ) ) );
	sally_contact_integration_assert( hash( 'sha256', $expected_recipient ) === $notification[0] );
	sally_contact_integration_assert( 1 === count( $sent_mail ) );
	$expected_message = wpforms_process_smart_tags( (string) $configured['message'], $success->form_data, $success->fields, $success->entry_id, 'notification' );
	$expected_subject = wpforms_decode_string( trim( str_replace( array( "\r\n", "\r", "\n" ), ' ', wpforms_process_smart_tags( (string) $configured['subject'], $success->form_data, $success->fields, $success->entry_id, 'notification' ) ) ) );
	if ( $notification_message_hash !== hash( 'sha256', $expected_message ) ) throw new RuntimeException( 'notification-message-equivalence-failed' );
	if ( $sent_mail[0][0] !== hash( 'sha256', $expected_recipient ) || $sent_mail[0][1] !== hash( 'sha256', $expected_subject ) ) throw new RuntimeException( 'notification-recipient-subject-equivalence-failed' );
	$sent_mail = array(); $notification_message_hash = '';
	$mail = array();
}

sally_contact_integration_assert( $source_hashes[987550602] === hash( 'sha256', (string) get_post( 987550602 )->post_content ) && $source_hashes[987550609] === hash( 'sha256', (string) get_post( 987550609 )->post_content ) );
foreach ( $created as $id ) { wp_delete_post( $id, true ); clean_post_cache( $id ); }
if ( null === $before['first'] ) delete_option( 'wpforms_forms_first_created' ); else update_option( 'wpforms_forms_first_created', $before['first'], false );
$final = sally_contact_integration_forms_state();
sally_contact_integration_assert( $final['ids'] === $before['ids'] );
foreach ( $before['ids'] as $original_id ) {
	sally_contact_integration_assert( ( $final['posts'][ $original_id ] ?? '' ) === $before['posts'][ $original_id ] && ( $final['meta'][ $original_id ] ?? array() ) === $before['meta'][ $original_id ] );
}
WP_CLI::success( 'Contact integration passed: isolated clone, ownership-cleanup fault proof, frontend rendering, required-field and nonce rejection, time-limit rejection, elapsed success, exact confirmation/notification mapping, and source preservation. Source arithmetic CAPTCHA is not equivalent to WPForms Lite time-limit protection.' );
} catch ( Throwable $e ) {
	fwrite( STDERR, "Contact integration failed (" . preg_replace( '/[^a-z0-9-]/', '', $e->getMessage() ) . "); clone fixtures were cleaned.\n" );
	$failed = true;
} finally {
	$cleanup_ids = array_values( array_unique( array_merge( $owned, $created ) ) );
	if ( $before && $cleanup_ids ) {
		foreach ( $cleanup_ids as $id ) { wp_delete_post( $id, true ); clean_post_cache( $id ); }
		if ( null === $before['first'] ) delete_option( 'wpforms_forms_first_created' ); else update_option( 'wpforms_forms_first_created', $before['first'], false );
	}
}
if ( ! empty( $failed ) ) exit( 1 );

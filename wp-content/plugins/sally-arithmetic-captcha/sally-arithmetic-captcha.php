<?php
/**
 * Plugin Name: Sally Arithmetic CAPTCHA
 * Description: Local, single-use arithmetic challenges for migrated Sally contact forms.
 * Version: 0.1.0
 * Requires Plugins: wpforms-lite
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

const SALLY_CAPTCHA_META = '_sally_simple_contact_source_hash';
const SALLY_CAPTCHA_PREFIX = '_sally_captcha_';
const SALLY_CAPTCHA_LIFETIME = 600;
// Exact migrated source-block hashes. Dynamic WPForms IDs are not portable across clones.
const SALLY_CAPTCHA_SOURCE_HASHES = array(
	'4f452102996a32ca6e5e6fee4f279cc2d2d52b422ee95a448babcbf1f88c4f01',
	'dfadb82746e005387f7429788f08790136961c751b695e4b9e05c703d069fe9b',
);

/** Only forms matching one of the two reviewed source blocks. */
function sally_captcha_target( $form_id ) {
	$form_id = filter_var( $form_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	if ( ! $form_id || 'wpforms' !== get_post_type( $form_id ) ) { return false; }
	$hash = get_post_meta( $form_id, SALLY_CAPTCHA_META, true );
	return is_string( $hash ) && in_array( $hash, SALLY_CAPTCHA_SOURCE_HASHES, true );
}

function sally_captcha_digest( $form_id, $token, $answer ) {
	return hash_hmac( 'sha256', $form_id . ':' . $token . ':' . $answer, wp_salt( 'auth' ) );
}

/** Store only an answer digest. Token names are unpredictable; options are non-autoloaded. */
function sally_captcha_create( $form_id ) {
	for ( $attempt = 0; $attempt < 3; $attempt++ ) {
		$token = bin2hex( random_bytes( 24 ) );
		$left = random_int( 1, 9 );
		$right = random_int( 1, 9 );
		$value = ( time() + SALLY_CAPTCHA_LIFETIME ) . ':' . sally_captcha_digest( $form_id, $token, $left + $right );
		if ( add_option( SALLY_CAPTCHA_PREFIX . $token, $value, '', false ) ) {
			return array( 'token' => $token, 'question' => $left . ' + ' . $right );
		}
	}
	return false;
}

/** Direct SQL compare-and-delete claims one token exactly once, even across PHP workers/object caches. */
function sally_captcha_verify( $form_id, $token, $answer ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{48}$/D', $token ) || ! is_string( $answer ) || ! preg_match( '/^(0|[1-9][0-9]{0,2})$/D', $answer ) ) { return false; }
	global $wpdb;
	$name = SALLY_CAPTCHA_PREFIX . $token;
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	if ( ! is_string( $value ) || ! preg_match( '/^([0-9]{10,}):([a-f0-9]{64})$/D', $value, $parts ) ) { return false; }
	// Consume even an incorrect response. Never allow a replay or an expired challenge.
	$claimed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $value ) );
	wp_cache_delete( $name, 'options' );
	if ( 1 !== $claimed || (int) $parts[1] < time() ) { return false; }
	return hash_equals( $parts[2], sally_captcha_digest( $form_id, $token, $answer ) );
}

function sally_captcha_render( $form_data ) {
	$form_id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
	if ( ! sally_captcha_target( $form_id ) ) { return; }
	try { $challenge = sally_captcha_create( $form_id ); } catch ( Throwable $exception ) { $challenge = false; }
	if ( ! $challenge ) {
		echo '<p role="alert">' . esc_html__( 'Die Sicherheitsfrage ist derzeit nicht verfügbar. Bitte versuche es später erneut.', 'sally-arithmetic-captcha' ) . '</p>';
		return;
	}
	$label_id = 'sally-captcha-answer-' . $form_id;
	echo '<div class="wpforms-field sally-captcha-field">';
	echo '<label class="wpforms-field-label" for="' . esc_attr( $label_id ) . '">' . esc_html( sprintf( /* translators: %s: arithmetic question */ __( 'Sicherheitsfrage: Wie viel ist %s?', 'sally-arithmetic-captcha' ), $challenge['question'] ) ) . ' <span aria-hidden="true">*</span></label>';
	echo '<input type="number" required inputmode="numeric" min="0" id="' . esc_attr( $label_id ) . '" name="wpforms[sally_captcha_answer]" autocomplete="off" />';
	echo '<input type="hidden" name="wpforms[sally_captcha_token]" value="' . esc_attr( $challenge['token'] ) . '" />';
	echo '</div>';
}

function sally_captcha_process( $entry, $form_data ) {
	$form_id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
	if ( ! sally_captcha_target( $form_id ) ) { return; }
	$token = $entry['sally_captcha_token'] ?? null;
	$answer = $entry['sally_captcha_answer'] ?? null;
	if ( ! sally_captcha_verify( $form_id, $token, $answer ) ) {
		$process = wpforms()->obj( 'process' );
		$process->errors[ $form_id ]['header'] = esc_html__( 'Bitte löse die Sicherheitsfrage erneut.', 'sally-arithmetic-captcha' );
	}
}

/** Prune expired, unsubmitted challenges without retaining visitor identity. */
function sally_captcha_prune() {
	global $wpdb;
	$like = $wpdb->esc_like( SALLY_CAPTCHA_PREFIX ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d", $like, time() ) );
}
function sally_captcha_activate() {
	if ( ! wp_next_scheduled( 'sally_captcha_prune' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'sally_captcha_prune' ); }
}
function sally_captcha_deactivate() { wp_clear_scheduled_hook( 'sally_captcha_prune' ); }
register_activation_hook( __FILE__, 'sally_captcha_activate' );
register_deactivation_hook( __FILE__, 'sally_captcha_deactivate' );
add_action( 'sally_captcha_prune', 'sally_captcha_prune' );
add_action( 'wpforms_frontend_output', 'sally_captcha_render', 20, 1 );
add_action( 'wpforms_process_before', 'sally_captcha_process', 1, 2 );

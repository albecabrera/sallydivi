<?php
/**
 * Plugin Name: Sally Newsletter
 * Description: Independent MailerLite Classic signup for the existing Sally group.
 * Version: 0.1.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const SALLY_NEWSLETTER_GROUP = '135120884783383610';
const SALLY_NEWSLETTER_KEY = 'sally_newsletter_classic_api_key';
function sally_newsletter_enabled() {
	$key = get_option( SALLY_NEWSLETTER_KEY, '' );
	return is_string( $key ) && '' !== trim( $key );
}
function sally_newsletter_settings() {
	register_setting( 'sally_newsletter', SALLY_NEWSLETTER_KEY, array( 'type' => 'string', 'sanitize_callback' => static function ( $value ) {
		return current_user_can( 'manage_options' ) && is_string( $value ) ? trim( sanitize_text_field( $value ) ) : get_option( SALLY_NEWSLETTER_KEY, '' );
	}, 'show_in_rest' => false ) );
}
add_action( 'admin_init', 'sally_newsletter_settings' );
add_action( 'admin_menu', static function () { add_options_page( 'Sally Newsletter', 'Sally Newsletter', 'manage_options', 'sally-newsletter', 'sally_newsletter_admin_page' ); } );
function sally_newsletter_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	echo '<div class="wrap"><h1>Sally Newsletter</h1><p>MailerLite Classic API-Schlüssel für die bestehende Liste. Schlüssel niemals in den Chat oder Quellcode kopieren.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'sally_newsletter' );
	echo '<label for="sally-newsletter-key">MailerLite Classic API-Schlüssel</label> <input id="sally-newsletter-key" type="password" name="' . esc_attr( SALLY_NEWSLETTER_KEY ) . '" value="" autocomplete="new-password" />';
	echo '<p>Eine leere Eingabe deaktiviert die Anmeldung. Die vorhandene Liste wird nicht verändert, bevor jemand das Formular absendet.</p>';
	submit_button( 'Speichern' ); echo '</form></div>';
}
function sally_newsletter_form() {
	if ( ! sally_newsletter_enabled() ) { return ''; }
	ob_start();
	?>
	<form class="sally-newsletter-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<label for="sally-newsletter-email">E-Mail-Adresse</label>
		<input id="sally-newsletter-email" name="sally_newsletter_email" type="email" autocomplete="email" required maxlength="254" />
		<input type="text" name="sally_newsletter_website" tabindex="-1" autocomplete="off" aria-hidden="true" class="sally-newsletter-hp" />
		<input type="hidden" name="action" value="sally_newsletter_signup" />
		<?php wp_nonce_field( 'sally_newsletter_signup', 'sally_newsletter_nonce' ); ?>
		<button type="submit">Newsletter abonnieren</button>
	</form>
	<?php
	return ob_get_clean();
}
add_shortcode( 'sally_newsletter_form', 'sally_newsletter_form' );
function sally_newsletter_subscribe( $email ) {
	$key = get_option( SALLY_NEWSLETTER_KEY, '' );
	if ( ! is_string( $key ) || '' === trim( $key ) || ! is_email( $email ) || strlen( $email ) > 254 ) { return false; }
	$url = 'https://api.mailerlite.com/api/v2/groups/' . SALLY_NEWSLETTER_GROUP . '/subscribers';
	$result = wp_remote_post( $url, array( 'timeout' => 8, 'redirection' => 0, 'headers' => array( 'X-MailerLite-ApiKey' => $key, 'Content-Type' => 'application/json', 'Accept' => 'application/json' ), 'body' => wp_json_encode( array( 'email' => $email, 'resubscribe' => false ) ) ) );
	return ! is_wp_error( $result ) && in_array( wp_remote_retrieve_response_code( $result ), array( 200, 201 ), true );
}
function sally_newsletter_claim( $email ) {
	global $wpdb;
	$name = 'sally_newsletter_lock_' . hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) );
	$old = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	if ( null !== $old && ctype_digit( (string) $old ) && (int) $old < time() ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $old ) );
		wp_cache_delete( $name, 'options' );
	}
	// INSERT IGNORE is a single database claim; add_option() may upsert on a concurrent duplicate.
	$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", $name, (string) ( time() + MINUTE_IN_SECONDS ), 'no' ) );
	if ( 1 === $inserted ) { wp_cache_delete( $name, 'options' ); wp_cache_delete( 'notoptions', 'options' ); }
	return 1 === $inserted;
}
function sally_newsletter_prune() {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $wpdb->esc_like( 'sally_newsletter_lock_' ) . '%', time() ) );
}
function sally_newsletter_activate() {
	if ( ! wp_next_scheduled( 'sally_newsletter_prune' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'sally_newsletter_prune' ); }
}
register_activation_hook( __FILE__, 'sally_newsletter_activate' );
register_deactivation_hook( __FILE__, static function () { wp_clear_scheduled_hook( 'sally_newsletter_prune' ); } );
add_action( 'sally_newsletter_prune', 'sally_newsletter_prune' );
function sally_newsletter_handle() {
	$referer = wp_get_referer();
	$target = $referer && wp_validate_redirect( $referer, false ) ? $referer : home_url( '/' );
	$target = remove_query_arg( 'sally_newsletter', $target );
	$nonce = $_POST['sally_newsletter_nonce'] ?? null;
	$email = $_POST['sally_newsletter_email'] ?? null;
	$website = $_POST['sally_newsletter_website'] ?? null;
	$valid = is_string( $nonce ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'sally_newsletter_signup' ) && is_string( $email ) && is_string( $website ) && '' === $website;
	$raw_email = $valid ? trim( wp_unslash( $email ) ) : '';
	$email = sanitize_email( $raw_email );
	$valid = $valid && $email === $raw_email && is_email( $email ) && strlen( $email ) <= 254;
	$ok = $valid && sally_newsletter_claim( $email ) && sally_newsletter_subscribe( $email );
	wp_safe_redirect( add_query_arg( 'sally_newsletter', $ok ? 'sent' : 'error', $target ), 303 );
	exit;
}
add_action( 'admin_post_nopriv_sally_newsletter_signup', 'sally_newsletter_handle' );
add_action( 'admin_post_sally_newsletter_signup', 'sally_newsletter_handle' );

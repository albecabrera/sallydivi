<?php
/** Isolated preview only: intercepted provider requests, no real subscriber transfer. */
require_once WP_CONTENT_DIR . '/plugins/sally-newsletter/sally-newsletter.php';
function sally_newsletter_assert( $ok, $case ) { if ( ! $ok ) { throw new RuntimeException( 'Newsletter smoke: ' . $case ); } }
$before = get_option( SALLY_NEWSLETTER_KEY, null ); $requests = array();
$mock = static function ( $preempt, $args, $url ) use ( &$requests ) {
	$requests[] = array( 'url' => $url, 'method' => $args['method'] ?? '', 'headers' => $args['headers'] ?? array(), 'body' => json_decode( $args['body'] ?? '', true ) );
	return array( 'headers' => array(), 'body' => '{}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
};
add_filter( 'pre_http_request', $mock, PHP_INT_MAX, 3 );
try {
	update_option( SALLY_NEWSLETTER_KEY, 'synthetic-test-key', false );
	sally_newsletter_assert( sally_newsletter_enabled(), 'configured state' );
	$form = sally_newsletter_form();
	sally_newsletter_assert( false !== strpos( $form, 'admin-post.php' ) && false !== strpos( $form, 'sally_newsletter_nonce' ) && false !== strpos( $form, 'type="email"' ) && false === strpos( $form, 'synthetic-test-key' ), 'safe admin-editable form' );
	sally_newsletter_assert( ! sally_newsletter_subscribe( 'bad-email' ) && 0 === count( $requests ), 'invalid email must not send' );
	$sent = sally_newsletter_subscribe( 'synthetic@example.test' );
	sally_newsletter_assert( $sent && 1 === count( $requests ), 'intercepted valid signup; request-count=' . count( $requests ) . '; result=' . ( $sent ? 'yes' : 'no' ) );
	$r = $requests[0];
	sally_newsletter_assert( 'POST' === $r['method'] && 'https://api.mailerlite.com/api/v2/groups/' . SALLY_NEWSLETTER_GROUP . '/subscribers' === $r['url'] && ( $r['headers']['X-MailerLite-ApiKey'] ?? '' ) === 'synthetic-test-key' && ( $r['body']['email'] ?? '' ) === 'synthetic@example.test' && false === ( $r['body']['resubscribe'] ?? null ), 'provider mapping without network' );
	$lock = 'sally_newsletter_lock_' . hash_hmac( 'sha256', 'synthetic@example.test', wp_salt( 'auth' ) );
	delete_option( $lock );
	sally_newsletter_assert( sally_newsletter_claim( 'synthetic@example.test' ), 'first atomic claim' );
	sally_newsletter_assert( ! sally_newsletter_claim( 'synthetic@example.test' ), 'second atomic claim refused' );
	global $wpdb;
	$wpdb->update( $wpdb->options, array( 'option_value' => (string) ( time() + 10 ) ), array( 'option_name' => $lock ) ); wp_cache_delete( $lock, 'options' );
	add_filter( 'pre_option_' . $lock, '__return_false' );
	$concurrent = sally_newsletter_claim( 'synthetic@example.test' );
	remove_filter( 'pre_option_' . $lock, '__return_false' );
	sally_newsletter_assert( ! $concurrent && (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) ) <= time() + 11, 'duplicate claim cannot refresh a live lock' );
	$wpdb->update( $wpdb->options, array( 'option_value' => (string) ( time() - 1 ) ), array( 'option_name' => $lock ) ); wp_cache_delete( $lock, 'options' );
	sally_newsletter_assert( sally_newsletter_claim( 'synthetic@example.test' ), 'expired claim refreshed' );
	delete_option( $lock );
	update_option( SALLY_NEWSLETTER_KEY, '', false );
	sally_newsletter_assert( ! sally_newsletter_enabled() && '' === sally_newsletter_form() && ! sally_newsletter_subscribe( 'synthetic@example.test' ) && 1 === count( $requests ), 'disabled state sends nothing' );
	WP_CLI::success( 'Newsletter form and intercepted MailerLite Classic mapping passed; no subscriber sent.' );
} finally {
	remove_filter( 'pre_http_request', $mock, PHP_INT_MAX );
	if ( isset( $lock ) ) { delete_option( $lock ); }
	if ( null === $before ) { delete_option( SALLY_NEWSLETTER_KEY ); } else { update_option( SALLY_NEWSLETTER_KEY, $before, false ); }
}

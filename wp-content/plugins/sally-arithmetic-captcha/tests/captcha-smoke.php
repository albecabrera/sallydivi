<?php
/** Clone-only public hook, replay, expiry, and non-target regression test. */
require_once WP_CONTENT_DIR . '/plugins/sally-arithmetic-captcha/sally-arithmetic-captcha.php';
function sally_captcha_test( $ok, $case ) { if ( ! $ok ) { throw new RuntimeException( 'CAPTCHA failed: ' . $case ); } }
$ids = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'meta_key' => SALLY_CAPTCHA_META, 'fields' => 'ids', 'numberposts' => -1 ) );
sally_captcha_test( 2 === count( $ids ), 'two migrated forms required' );
$actual_hashes = array_map( static function ( $form_id ) { return get_post_meta( $form_id, SALLY_CAPTCHA_META, true ); }, $ids );
$expected_hashes = SALLY_CAPTCHA_SOURCE_HASHES; sort( $actual_hashes ); sort( $expected_hashes );
sally_captcha_test( $expected_hashes === $actual_hashes, 'exact reviewed source hash set' );
$id = (int) $ids[0];
$owned = array(); $forged = 0;
$before_forms = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
$before_hashes = array(); foreach ( $before_forms as $existing_id ) { $before_hashes[ $existing_id ] = hash( 'sha256', (string) get_post( $existing_id )->post_content . serialize( get_post_meta( $existing_id ) ) ); }
try {
	foreach ( $ids as $form_id ) { sally_captcha_test( sally_captcha_target( $form_id ), 'target' ); }
	$forged = wp_insert_post( array( 'post_type' => 'wpforms', 'post_status' => 'publish', 'post_title' => 'Unmigrated CAPTCHA scope probe' ) );
	sally_captcha_test( is_int( $forged ) && $forged > 0, 'forged form fixture' );
	update_post_meta( $forged, SALLY_CAPTCHA_META, str_repeat( 'a', 64 ) );
	sally_captcha_test( ! sally_captcha_target( $forged ), 'forged marker refused' );
	ob_start(); sally_captcha_render( array( 'id' => $forged ) ); $forged_markup = ob_get_clean();
	sally_captcha_test( '' === $forged_markup, 'forged form not altered' );
	sally_captcha_test( ! sally_captcha_target( 987550602 ), 'unrelated page' );
	ob_start(); sally_captcha_render( array( 'id' => 987550602 ) ); $unrelated = ob_get_clean();
	sally_captcha_test( '' === $unrelated, 'unrelated render' );
	ob_start(); sally_captcha_render( array( 'id' => $id ) ); $html = ob_get_clean();
	sally_captcha_test( preg_match( '/Sicherheitsfrage: Wie viel ist ([1-9]) \+ ([1-9])\?/', $html, $equation ) === 1, 'visible question' );
	sally_captcha_test( preg_match( '/name="wpforms\[sally_captcha_token\]" value="([a-f0-9]{48})"/', $html, $token_match ) === 1 && false !== strpos( $html, 'wpforms[sally_captcha_answer]' ), 'rendered input' );
	$token = $token_match[1]; $owned[] = SALLY_CAPTCHA_PREFIX . $token;
	$answer = (string) ( (int) $equation[1] + (int) $equation[2] );
	sally_captcha_test( ! sally_captcha_verify( $id, $token, (string) ( (int) $answer + 1 ) ), 'wrong rejected' );
	sally_captcha_test( ! sally_captcha_verify( $id, $token, $answer ), 'wrong consumes token' );
	$challenge = sally_captcha_create( $id ); sally_captcha_test( is_array( $challenge ), 'created challenge' ); $owned[] = SALLY_CAPTCHA_PREFIX . $challenge['token'];
	$operands = explode( ' + ', $challenge['question'] ); $correct = (string) ( (int) $operands[0] + (int) $operands[1] );
	sally_captcha_test( sally_captcha_verify( $id, $challenge['token'], $correct ), 'correct accepted' );
	sally_captcha_test( ! sally_captcha_verify( $id, $challenge['token'], $correct ), 'replay rejected' );
	$bound = sally_captcha_create( $id ); sally_captcha_test( is_array( $bound ), 'binding fixture' ); $owned[] = SALLY_CAPTCHA_PREFIX . $bound['token'];
	$parts = explode( ' + ', $bound['question'] ); $bound_answer = (string) ( (int) $parts[0] + (int) $parts[1] );
	sally_captcha_test( ! sally_captcha_verify( (int) $ids[1], $bound['token'], $bound_answer ), 'form binding' );
	sally_captcha_test( ! sally_captcha_verify( $id, $bound['token'], $bound_answer ), 'cross-form attempt consumes token' );
	sally_captcha_test( ! sally_captcha_verify( $id, '', $correct ) && ! sally_captcha_verify( $id, array(), $correct ) && ! sally_captcha_verify( $id, $challenge['token'], array() ), 'malformed rejected' );
	$expired = sally_captcha_create( $id ); sally_captcha_test( is_array( $expired ), 'expiry fixture' );
	$expired_name = SALLY_CAPTCHA_PREFIX . $expired['token']; $owned[] = $expired_name;
	global $wpdb;
	$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $expired_name ) );
	$wpdb->update( $wpdb->options, array( 'option_value' => ( time() - 1 ) . substr( $current, strpos( $current, ':' ) ) ), array( 'option_name' => $expired_name ) );
	$parts = explode( ' + ', $expired['question'] );
	sally_captcha_test( ! sally_captcha_verify( $id, $expired['token'], (string) ( (int) $parts[0] + (int) $parts[1] ) ), 'expired rejected' );
	$process = wpforms()->obj( 'process' ); $process->errors = array();
	sally_captcha_process( array(), array( 'id' => $id ) );
	sally_captcha_test( ! empty( $process->errors[ $id ]['header'] ), 'process missing challenge rejected' );
	$process->errors = array(); sally_captcha_process( array(), array( 'id' => 987550602 ) );
	sally_captcha_test( empty( $process->errors[987550602] ), 'non-target unchanged' );
	$sent = 0;
	$block_mail = static function ( $short_circuit ) use ( &$sent ) { $sent++; return true; };
	add_filter( 'pre_wp_mail', $block_mail, 1, 1 );
	try {
		$fields = array( 1 => 'Synthetic Name', 2 => 'synthetic@example.test', 3 => 'Synthetic Phone', 4 => 'Synthetic Message' );
		$post = static function ( $challenge_token, $result ) use ( $id, $fields ) {
			$now = time();
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST = array( 'wpforms' => array( 'id' => $id, 'fields' => $fields, 'nonce' => wp_create_nonce( 'wpforms::form_' . $id ), 'sally_captcha_token' => $challenge_token, 'sally_captcha_answer' => $result ), 'start_timestamp' => $now - 3, 'end_timestamp' => $now );
			$processor = wpforms()->obj( 'process' ); $processor->process( wp_unslash( $_POST['wpforms'] ) );
			return $processor;
		};
		$submission = sally_captcha_create( $id ); sally_captcha_test( is_array( $submission ), 'submission fixture' );
		$owned[] = SALLY_CAPTCHA_PREFIX . $submission['token'];
		$sum = explode( ' + ', $submission['question'] ); $correct = (string) ( (int) $sum[0] + (int) $sum[1] );
		$rejected = $post( $submission['token'], (string) ( (int) $correct + 1 ) );
		sally_captcha_test( ! empty( $rejected->errors[ $id ] ) && 0 === $sent, 'wrong answer blocks real processing and mail' );
		$replayed = $post( $submission['token'], $correct );
		sally_captcha_test( ! empty( $replayed->errors[ $id ] ) && 0 === $sent, 'wrong challenge replay blocks processing' );
		$valid = sally_captcha_create( $id ); sally_captcha_test( is_array( $valid ), 'valid submission fixture' );
		$owned[] = SALLY_CAPTCHA_PREFIX . $valid['token']; $sum = explode( ' + ', $valid['question'] );
		$accepted = $post( $valid['token'], (string) ( (int) $sum[0] + (int) $sum[1] ) );
		sally_captcha_test( empty( $accepted->errors[ $id ] ) && 1 === $sent, 'valid submission and intercepted mail' );
		$replayed = $post( $valid['token'], (string) ( (int) $sum[0] + (int) $sum[1] ) );
		sally_captcha_test( ! empty( $replayed->errors[ $id ] ) && 1 === $sent, 'accepted challenge replay blocks mail' );
	} finally { remove_filter( 'pre_wp_mail', $block_mail, 1 ); }
	WP_CLI::success( 'Arithmetic CAPTCHA render, wrong/correct, single-use, form binding, expiry, non-target and public submission checks passed; mail intercepted.' );
} finally {
	foreach ( $owned as $name ) { delete_option( $name ); }
	if ( $forged ) { wp_delete_post( $forged, true ); clean_post_cache( $forged ); }
	$after_forms = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	sally_captcha_test( array_map( 'intval', $before_forms ) === array_map( 'intval', $after_forms ), 'clone form IDs restored' );
	foreach ( $before_hashes as $existing_id => $hash ) { sally_captcha_test( $hash === hash( 'sha256', (string) get_post( $existing_id )->post_content . serialize( get_post_meta( $existing_id ) ) ), 'pre-existing form unchanged' ); }
}

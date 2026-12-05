<?php
/** Read-only structural checks for the standalone technical-cookie notice. */
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
$cookie_notice_test_url = '';
function add_action() {}
function wp_parse_url( $url ) { return parse_url( $url ); }
function home_url( $path = '/' ) { return 'https://site.test' . $path; }
function get_privacy_policy_url() { global $cookie_notice_test_url; return $cookie_notice_test_url; }
function cookie_notice_fail( $message ) { fwrite( STDERR, $message . PHP_EOL ); exit( 1 ); }
$root = dirname( __DIR__, 3 );
$plugin = $root . '/plugins/sally-cookie-notice/';
$php = file_get_contents( $plugin . 'sally-cookie-notice.php' );
$js = file_get_contents( $plugin . 'sally-cookie-notice.js' );
$css = file_get_contents( $plugin . 'sally-cookie-notice.css' );
foreach ( array( $php, $js, $css ) as $source ) { if ( false === $source ) { cookie_notice_fail( 'Cookie notice asset is missing.' ); } }
foreach ( array( 'bh-cookie-consent', 'accepted', 'declined', 'bh-cookie-banner', 'Verstanden', 'Nur notwendige', 'Datenschutzerklärung' ) as $expected ) {
	if ( false === strpos( $js, $expected ) ) { cookie_notice_fail( 'Missing observed cookie-notice behavior: ' . $expected ); }
}
foreach ( array( 'position: fixed', 'bottom: 0', '@media (max-width: 600px)' ) as $expected ) {
	if ( false === strpos( $css, $expected ) ) { cookie_notice_fail( 'Missing cookie-notice style: ' . $expected ); }
}
foreach ( array( 'wp_enqueue_style', 'wp_enqueue_script', 'get_privacy_policy_url' ) as $expected ) {
	if ( false === strpos( $php, $expected ) ) { cookie_notice_fail( 'Missing standalone plugin integration: ' . $expected ); }
}
if ( false !== strpos( $js, 'fetch(' ) || false !== strpos( $js, 'XMLHttpRequest' ) || false !== strpos( $js, 'document.cookie' ) ) { cookie_notice_fail( 'Cookie notice contains external transfer or browser-cookie code.' ); }
if ( false !== strpos( $php, 'wp_insert_post' ) || false !== strpos( $php, '$wpdb' ) ) { cookie_notice_fail( 'Cookie notice writes or queries the database.' ); }
require_once $plugin . 'sally-cookie-notice.php';
$cookie_notice_test_url = 'https://external.test/datenschutz/';
if ( '/datenschutz/' !== sally_cookie_notice_privacy_url() ) { cookie_notice_fail( 'External privacy URL was not rejected.' ); }
$cookie_notice_test_url = 'https://site.test/datenschutz/';
if ( $cookie_notice_test_url !== sally_cookie_notice_privacy_url() ) { cookie_notice_fail( 'Same-origin privacy URL was not preserved.' ); }
$cookie_notice_test_url = 'javascript:alert(1)';
if ( '/datenschutz/' !== sally_cookie_notice_privacy_url() ) { cookie_notice_fail( 'Non-HTTP privacy URL was not rejected.' ); }
$cookie_notice_test_url = '/datenschutz/';
if ( $cookie_notice_test_url !== sally_cookie_notice_privacy_url() ) { cookie_notice_fail( 'Local privacy URL was not preserved.' ); }
echo "Cookie notice structure, same-origin privacy URL guard, local assets, observed states, and no-transfer/no-write constraints passed.\n";

<?php
/** Structural smoke checks for the bounded offer-page presentation layer. */
$root = dirname( __DIR__ );
$css = file_get_contents( $root . '/assets/offer-pages.css' );
$functions = file_get_contents( $root . '/functions.php' );
$fail = static function ( $message ) { fwrite( STDERR, $message . PHP_EOL ); exit( 1 ); };
$required_css = array(
    'body.page-onlinekurs',
    'body.page-wechseljahrecoaching',
    '.sally-divi-placeholder',
    '.sally-divi-section',
    '.sally-divi-row',
    '.sally-divi-column',
    'max-width:',
    'min(',
    '@media (max-width: 767px)',
    'flex-direction: column',
);
foreach ( $required_css as $needle ) {
    if ( false === strpos( $css, $needle ) ) {
        $fail( 'Offer-page CSS is missing: ' . $needle );
    }
}
if ( false !== strpos( $css, 'et_pb_' ) || false !== strpos( $css, 'content:' ) ) {
    $fail( 'Offer-page CSS must use native classes without hardcoded content or Divi selectors.' );
}
if ( false === strpos( $functions, "is_page( array( 'onlinekurs', 'wechseljahrecoaching' ) )" ) ) {
    $fail( 'Both named offer pages must be the enqueue condition.' );
}
if ( false === strpos( $functions, "wp_enqueue_style( 'sally-theme-offer-pages'" ) ) {
    $fail( 'Offer-page stylesheet is not enqueued.' );
}
if ( false === strpos( $functions, "return;" ) ) {
    $fail( 'Offer-page enqueue must leave non-target pages unchanged.' );
}
if ( false === strpos( $functions, "array( 'sally-theme' )" ) ) {
    $fail( 'Offer-page stylesheet must depend on the base theme stylesheet.' );
}
echo "Offer-page style smoke passed\n";

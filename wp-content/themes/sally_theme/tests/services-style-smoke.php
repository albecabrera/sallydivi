<?php
/** Structural smoke checks for the native Services presentation layer. */
$root = dirname( __DIR__ );
$css = file_get_contents( $root . '/assets/services.css' );
$functions = file_get_contents( $root . '/functions.php' );
$fail = static function ( $message ) { fwrite( STDERR, $message . PHP_EOL ); exit( 1 ); };
$required_css = array(
    '.sally-divi-section',
    '.sally-divi-row',
    '.sally-divi-column',
    'max-width: 1200px',
    'background: #f7f4f4',
    'border-radius: 12px',
    '@media (max-width: 767px)',
);
foreach ( $required_css as $needle ) {
    if ( false === strpos( $css, $needle ) ) {
        $fail( 'Services CSS is missing: ' . $needle );
    }
}
if ( false === strpos( $functions, "is_page( 'services' )" ) || false === strpos( $functions, "wp_enqueue_style( 'sally-theme-services'" ) ) {
    $fail( 'Services stylesheet is not conditionally enqueued.' );
}
if ( false !== strpos( $functions, "wp_update_post" ) || false !== strpos( $css, 'et_pb_' ) ) {
    $fail( 'Services presentation layer must not migrate content or depend on Divi selectors.' );
}
echo "Services style smoke passed\n";

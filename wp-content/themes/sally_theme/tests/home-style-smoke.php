<?php
/** Structural smoke checks for the bounded Home presentation layer. */
$root = dirname( __DIR__ );
$css = file_get_contents( $root . '/assets/home.css' );
$functions = file_get_contents( $root . '/functions.php' );
$fail = static function ( $message ) { fwrite( STDERR, $message . PHP_EOL ); exit( 1 ); };
$required_css = array(
    'body.page-home .sally-divi-placeholder',
    'body.page-home .sally-divi-section',
    'body.page-home .sally-divi-row',
    'body.page-home .sally-divi-column',
    'body.page-home .sally-divi-column img',
    'body.page-home .sally-divi-column .wp-block-button__link',
    'max-width: var(--sally-home-content-width)',
    'min(',
    '@media (max-width: 767px)',
    'flex-direction: column',
);
foreach ( $required_css as $needle ) {
    if ( false === strpos( $css, $needle ) ) {
        $fail( 'Home CSS is missing: ' . $needle );
    }
}
if ( false !== strpos( $css, 'et_pb_' ) || false !== strpos( $css, 'Klarheit' ) || false !== strpos( $css, 'http' ) ) {
    $fail( 'Home CSS must not hardcode Divi selectors or personal content/URLs.' );
}
if ( false === strpos( $functions, "is_page( 'home' )" ) || false === strpos( $functions, "wp_enqueue_style( 'sally-theme-home'" ) ) {
    $fail( 'Home stylesheet is not conditionally enqueued.' );
}
if ( false === strpos( $functions, "get_template_directory() . '/assets/home.css'" ) ) {
    $fail( 'Home stylesheet path is missing.' );
}
if ( false === strpos( $functions, "array( 'sally-theme' )" ) ) {
    $fail( 'Home stylesheet must depend on the base theme stylesheet.' );
}
if ( false === strpos( $functions, 'return;' ) ) {
    $fail( 'Home enqueue must leave non-Home pages unchanged.' );
}

if ( function_exists( 'get_body_class' ) && class_exists( 'WP_Query' ) ) {
    $query = new WP_Query( array( 'pagename' => 'home', 'post_type' => 'page', 'post_status' => 'publish' ) );
    if ( ! $query->have_posts() ) {
        $fail( 'Published Home page was not found.' );
    }
    $GLOBALS['wp_query'] = $query;
    $GLOBALS['wp_the_query'] = $query;
    $classes = get_body_class();
    if ( ! in_array( 'page-home', $classes, true ) || false === strpos( $css, 'body.page-home ' ) ) {
        $fail( 'Home body class does not match the scoped Home selectors.' );
    }
    wp_reset_postdata();
}
echo "Home style smoke passed\n";

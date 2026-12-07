<?php
/** Structural and enqueue smoke checks for the bounded About presentation layer. */
$root = dirname( __DIR__ );
$css = file_get_contents( $root . '/assets/about.css' );
$functions = file_get_contents( $root . '/functions.php' );
$fail = static function ( $message ) { fwrite( STDERR, $message . PHP_EOL ); exit( 1 ); };
$required_css = array(
    'body.page-ueber-uns .sally-divi-placeholder',
    'body.page-ueber-uns .sally-divi-section',
    'body.page-ueber-uns .sally-divi-row',
    'body.page-ueber-uns .sally-divi-column',
    'body.page-ueber-uns .sally-divi-column img',
    'body.page-ueber-uns .sally-divi-column h1',
    'body.page-ueber-uns .sally-divi-column .wp-block-button__link',
    'max-width: var(--sally-about-content-width)',
    '@media (max-width: 767px)',
    'flex-direction: column',
);
foreach ( $required_css as $needle ) {
    if ( false === strpos( $css, $needle ) ) {
        $fail( 'About CSS is missing: ' . $needle );
    }
}
if ( false !== strpos( $css, 'et_pb_' ) || false !== strpos( $css, 'http' ) || false !== strpos( $css, 'Klarheit' ) ) {
    $fail( 'About CSS must not hardcode Divi selectors, personal content or URLs.' );
}
foreach ( array(
    "is_page( 'ueber-uns' )",
    "wp_enqueue_style( 'sally-theme-about'",
    "get_template_directory() . '/assets/about.css'",
    "array( 'sally-theme' )",
) as $needle ) {
    if ( false === strpos( $functions, $needle ) ) {
        $fail( 'About integration is missing: ' . $needle );
    }
}
if ( false === strpos( $functions, "array( 'home', 'onlinekurs', 'wechseljahrecoaching', 'ueber-uns', 'contact-us' )" ) ) {
    $fail( 'About body class is not registered with the existing target-page classes.' );
}
if ( function_exists( 'is_page' ) && class_exists( 'WP_Query' ) ) {
    foreach ( array( 'ueber-uns' => true, 'services' => false ) as $slug => $expected ) {
        $query = new WP_Query( array( 'pagename' => $slug, 'post_type' => 'page', 'post_status' => 'publish' ) );
        if ( ! $query->have_posts() ) {
            $fail( 'Published page was not found: ' . $slug );
        }
        $GLOBALS['wp_query'] = $query;
        $GLOBALS['wp_the_query'] = $query;
        wp_dequeue_style( 'sally-theme-about' );
        wp_deregister_style( 'sally-theme-about' );
        do_action( 'wp_enqueue_scripts' );
        if ( $expected !== wp_style_is( 'sally-theme-about', 'enqueued' ) ) {
            $fail( 'About stylesheet enqueue target mismatch: ' . $slug );
        }
    }
    wp_reset_postdata();
}
echo "About style smoke passed\n";

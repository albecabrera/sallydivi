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
if ( false !== strpos( $css, 'et_pb_' ) || 1 === preg_match( '/(?:^|[;{])\s*content\s*:/m', $css ) ) {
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

if ( function_exists( 'get_body_class' ) && class_exists( 'WP_Query' ) ) {
    foreach ( array( 'onlinekurs', 'wechseljahrecoaching' ) as $slug ) {
        $query = new WP_Query( array( 'pagename' => $slug, 'post_type' => 'page', 'post_status' => 'publish' ) );
        if ( ! $query->have_posts() ) {
            $fail( 'Published offer page was not found: ' . $slug );
        }
        $GLOBALS['wp_query'] = $query;
        $GLOBALS['wp_the_query'] = $query;
        $classes = get_body_class();
        if ( ! in_array( 'page-' . $slug, $classes, true ) || false === strpos( $css, 'body.page-' . $slug . ' ' ) ) {
            $fail( 'Offer body class does not match scoped selectors: ' . $slug );
        }
    }

    $query = new WP_Query( array( 'pagename' => 'services', 'post_type' => 'page', 'post_status' => 'publish' ) );
    if ( ! $query->have_posts() ) {
        $fail( 'Unrelated Services page was not found.' );
    }
    $GLOBALS['wp_query'] = $query;
    $GLOBALS['wp_the_query'] = $query;
    $classes = get_body_class();
    foreach ( array( 'page-onlinekurs', 'page-wechseljahrecoaching' ) as $class ) {
        if ( in_array( $class, $classes, true ) ) {
            $fail( 'Offer body class leaked onto unrelated page: ' . $class );
        }
    }
    wp_reset_postdata();
}
echo "Offer-page style smoke passed\n";

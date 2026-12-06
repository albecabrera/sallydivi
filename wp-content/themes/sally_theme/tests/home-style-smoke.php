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
    '--sally-home-width: 1080px',
    'min-height: 540px',
    'border-radius: 50%',
    'font-size: clamp(30px, 3vw, 40px)',
    'display: grid;',
    'grid-template-columns: minmax(0, 1fr) minmax(0, 1fr)',
    '.sally-home-slide > .sally-home-slide-copy',
    'grid-column: 1',
    'grid-column: 2',
    '.sally-home-slide-copy > p',
    'min-height: 803px',
    'aspect-ratio: 1 / 1',
    'width: 90%',
    'padding: 24px 0',
    'padding: 30px 0',
    'margin-top: -35px',
    'height: auto',
    ':has(> figure img) .contact-mail-icon',
    'body.page-home .site-footer .footer-widgets { display: block; }',
    'font-size: 40px',
    '> .sally-divi-row-inner:first-child h3',
    '.sally-home-arrow .wp-block-button__link',
    '.sally-home-check',
    'grid-template-columns: 20px minmax(0, 1fr)',
    'border-radius: 50%',
    'focus-visible',
    'max-width: var(--sally-home-width)',
    '@media (max-width: 767px)',
    'flex-direction: column',
    'nth-child(4)',
    'nth-child(6)',
    '.sally-home-slider-controls',
    '.sally-home-slide[hidden]',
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
if ( false === strpos( $functions, "wp_enqueue_script( 'sally-theme-home-slider'" ) || false === strpos( $functions, "get_template_directory() . '/assets/home-slider.js'" ) ) {
    $fail( 'Home slider script is not conditionally enqueued with the Home stylesheet.' );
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
    sally_theme_home_assets();
    if ( ! wp_script_is( 'sally-theme-home-slider', 'enqueued' ) ) { $fail( 'Home slider script was not enqueued on Home.' ); }
    wp_dequeue_script( 'sally-theme-home-slider' );
    $unrelated = new WP_Query( array( 'pagename' => 'services', 'post_type' => 'page', 'post_status' => 'publish' ) );
    $GLOBALS['wp_query'] = $unrelated; $GLOBALS['wp_the_query'] = $unrelated;
    sally_theme_home_assets();
    if ( wp_script_is( 'sally-theme-home-slider', 'enqueued' ) ) { $fail( 'Home slider script leaked onto Services.' ); }
    wp_reset_postdata();
}
echo "Home style smoke passed\n";

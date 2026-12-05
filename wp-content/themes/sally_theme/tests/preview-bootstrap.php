<?php
/**
 * Select this theme for a WP-CLI process without changing database options.
 */
foreach ( array( 'template', 'stylesheet' ) as $option ) {
	$GLOBALS['wp_filter'][ 'pre_option_' . $option ][10][] = array(
		'function'      => function () { return 'sally_theme'; },
		'accepted_args' => 0,
	);
}

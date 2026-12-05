<?php
/** Synthetic read-only pages for the public inventory CLI smoke test. */

WP_CLI::add_hook(
	'after_wp_load',
	function () {
		$fixture_posts = array(
			101 => new WP_Post((object) array('ID' => 101, 'post_author' => 1, 'post_date' => '2025-01-01 00:00:00', 'post_date_gmt' => '2025-01-01 00:00:00', 'post_content' => '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Editable private fixture text</p>"}}}} /-->', 'post_title' => 'Private fixture title', 'post_excerpt' => '', 'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed', 'post_password' => '', 'post_name' => 'public-home', 'to_ping' => '', 'pinged' => '', 'post_modified' => '2025-01-01 00:00:00', 'post_modified_gmt' => '2025-01-01 00:00:00', 'post_content_filtered' => '', 'post_parent' => 0, 'guid' => 'https://example.test/?page_id=101', 'menu_order' => 0, 'post_type' => 'page', 'post_mime_type' => '', 'comment_count' => 0)),
			202 => new WP_Post((object) array('ID' => 202, 'post_author' => 1, 'post_date' => '2025-01-02 00:00:00', 'post_date_gmt' => '2025-01-02 00:00:00', 'post_content' => '<!-- wp:divi/contact-form /-->', 'post_title' => 'Private contact title', 'post_excerpt' => '', 'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed', 'post_password' => '', 'post_name' => 'contact', 'to_ping' => '', 'pinged' => '', 'post_modified' => '2025-01-02 00:00:00', 'post_modified_gmt' => '2025-01-02 00:00:00', 'post_content_filtered' => '', 'post_parent' => 0, 'guid' => 'https://example.test/?page_id=202', 'menu_order' => 0, 'post_type' => 'page', 'post_mime_type' => '', 'comment_count' => 0)),
		);
		$GLOBALS['sally_inventory_fixture_before'] = serialize($fixture_posts);

		add_filter('sally_theme_divi_inventory_pages', function ($pages, $page_id) use ($fixture_posts) {
			if (null !== $page_id) {
				return isset($fixture_posts[$page_id]) ? array($fixture_posts[$page_id]) : array();
			}
			return array_values($fixture_posts);
		}, 10, 2);

		register_shutdown_function(function () use ($fixture_posts) {
			if (serialize($fixture_posts) !== $GLOBALS['sally_inventory_fixture_before']) {
				fwrite(STDERR, "Fixture post data changed.\n");
				exit(1);
			}
			});
	}
);

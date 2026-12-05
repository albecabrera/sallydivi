<?php
/**
 * Read-only inventory of published pages containing Divi blocks.
 *
 * Run with: wp eval-file wp-content/themes/sally_theme/tools/divi-inventory.php [page-id]
 *
 * @package Sally_Theme
 */

require_once dirname(__DIR__) . '/inc/migration.php';

/**
 * Emit a machine-readable error and stop without changing WordPress data.
 *
 * @param string $code Error code.
 * @param string $message Human-readable error.
 * @return never
 */
function sally_theme_divi_inventory_error($code, $message) {
	fwrite(STDERR, wp_json_encode(array('error' => $code, 'message' => $message)) . "\n");
	exit(1);
}

/**
 * Count Divi block names recursively without retaining block content.
 *
 * @param array $blocks Parsed blocks.
 * @param array $counts Counts by block name.
 * @return void
 */
function sally_theme_divi_inventory_count_blocks($blocks, &$counts) {
	foreach ($blocks as $block) {
		if (!is_array($block)) {
			continue;
		}
		$name = $block['blockName'] ?? null;
		if (is_string($name) && 0 === strpos($name, 'divi/')) {
			$counts[$name] = ($counts[$name] ?? 0) + 1;
		}
		if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
			sally_theme_divi_inventory_count_blocks($block['innerBlocks'], $counts);
		}
	}
}

$args = isset($args) && is_array($args) ? $args : array();
if (count($args) > 1) {
	sally_theme_divi_inventory_error('invalid_page_id', 'Provide at most one published page ID.');
}

$page_id = null;
if (!empty($args)) {
	$value = (string) $args[0];
	if ('' === $value || !ctype_digit($value) || (int) $value < 1) {
		sally_theme_divi_inventory_error('invalid_page_id', 'Page ID must be a positive integer.');
	}
	$page_id = (int) $value;
}

$query = array(
	'post_type'      => 'page',
	'post_status'    => 'publish',
	'posts_per_page' => -1,
	'orderby'        => 'ID',
	'order'          => 'ASC',
	'suppress_filters' => false,
);
if (null !== $page_id) {
	$query['post__in'] = array($page_id);
}

$pages = apply_filters('sally_theme_divi_inventory_pages', get_posts($query), $page_id);
if (null !== $page_id && empty($pages)) {
	sally_theme_divi_inventory_error('page_not_found', 'Published page not found: ' . $page_id . '.');
}

$report = array(
	'schema_version' => 1,
	'read_only'      => true,
	'pages'          => array(),
);
foreach ($pages as $page) {
	$counts = array();
	$content = (string) $page->post_content;
	sally_theme_divi_inventory_count_blocks(parse_blocks($content), $counts);
	$conversion = sally_theme_convert_divi_content($content);
	$conversion_report = array('accepted' => !is_wp_error($conversion));
	if (is_wp_error($conversion)) {
		$conversion_report['error_code'] = $conversion->get_error_code();
		$conversion_report['error'] = $conversion->get_error_message();
	}
	$report['pages'][] = array(
		'post_id'      => (int) $page->ID,
		'slug'         => (string) $page->post_name,
		'divi_blocks'  => $counts,
		'conversion'   => $conversion_report,
	);
}

fwrite(STDOUT, wp_json_encode($report, JSON_UNESCAPED_SLASHES) . "\n");

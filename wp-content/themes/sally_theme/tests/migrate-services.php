<?php
/** Public-CLI migration contract tests; run with eval-file in the isolated preview. */
define( 'SALLY_SERVICES_TEST', true );
require_once WP_CONTENT_DIR . '/themes/sally_theme/tools/migrate-services.php';

function sally_migration_test_fail( $message ) { WP_CLI::error( $message ); exit( 1 ); }

$guard = sally_services_assert_preview();
if ( ! is_wp_error( $guard ) || 'sally_services_not_isolated' !== $guard->get_error_code() ) { sally_migration_test_fail( 'Migration must refuse a preview without an independently supplied isolation proof.' ); }
$before = get_post( SALLY_SERVICES_POST_ID );
$before_content = $before->post_content;
$before_count = wp_count_posts( 'page' )->publish;
$rejected = sally_services_migrate( 987550595 );
if ( ! is_wp_error( $rejected ) || 'sally_services_not_isolated' !== $rejected->get_error_code() ) { sally_migration_test_fail( 'Unproven preview input was not rejected.' ); }
$after = get_post( SALLY_SERVICES_POST_ID );
if ( $after->post_content !== $before_content || wp_count_posts( 'page' )->publish !== $before_count ) { sally_migration_test_fail( 'Rejected input changed stored content or counters.' ); }
$unsupported = sally_services_convert_blocks( parse_blocks( '<!-- wp:divi/contact-form /-->' ) );
if ( ! is_wp_error( $unsupported ) || 'sally_services_unsupported_module' !== $unsupported->get_error_code() ) { sally_migration_test_fail( 'Unsupported Divi modules were not rejected.' ); }
$unknown = sally_services_convert_blocks( parse_blocks( '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Editable</p>"}}},"unknown":{"keep":true}} /-->' ) );
if ( ! is_wp_error( $unknown ) || 'Divi text attributes are not durably representable in native block schemas.' !== $unknown->get_error_message() ) { sally_migration_test_fail( 'Unknown Divi data must fail closed when core schemas cannot preserve it.' ); }
$original = get_post_meta( SALLY_SERVICES_POST_ID, SALLY_SERVICES_BACKUP_META, true );
$actual = sally_services_convert_blocks( parse_blocks( $original ) );
if ( ! is_wp_error( $actual ) ) { sally_migration_test_fail( 'The decorated Services snapshot must not be presented as lossless.' ); }
$unstructured = sally_services_convert_blocks( parse_blocks( '<!-- wp:divi/placeholder -->Visible stray text<!-- /wp:divi/placeholder -->' ) );
if ( ! is_wp_error( $unstructured ) ) { sally_migration_test_fail( 'Unstructured Divi innerContent must be rejected.' ); }
$plain = sally_services_convert_blocks( parse_blocks( '<!-- wp:divi/placeholder --><!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"<p>Editable</p>"}}}} /--><!-- /wp:divi/placeholder -->' ) );
$serialized = is_wp_error( $plain ) ? '' : serialize_blocks( $plain );
if ( is_wp_error( $plain ) || false === strpos( $serialized, 'wp:group' ) || false === strpos( $serialized, 'wp:freeform' ) || false === strpos( $serialized, '<p>Editable</p>' ) || false !== strpos( $serialized, 'sallyDivi' ) ) { sally_migration_test_fail( 'Native hierarchy or text conversion is invalid.' ); }
$roundtrip = serialize_blocks( parse_blocks( $serialized ) );
$registry = WP_Block_Type_Registry::get_instance();
foreach ( parse_blocks( $roundtrip ) as $roundtrip_block ) {
	$type = $registry->is_registered( $roundtrip_block['blockName'] ) ? $registry->get_registered( $roundtrip_block['blockName'] ) : null;
	if ( ! $type || array_diff( array_keys( $roundtrip_block['attrs'] ), array_keys( $type->attributes ) ) ) { sally_migration_test_fail( 'Native attributes are not registered in the core block schema.' ); }
}
if ( $roundtrip !== $serialized ) { sally_migration_test_fail( 'Native block serialization did not round-trip.' ); }
WP_CLI::success( 'Migration contract tests passed: rejection is no-write, unsupported modules reject, and hierarchy/text convert.' );

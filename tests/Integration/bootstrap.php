<?php
/**
 * Integration test bootstrap: loads the plugin into the WordPress test suite.
 *
 * @package WpHealthEndpoint
 */

$wp_health_endpoint_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( false === $wp_health_endpoint_tests_dir || '' === $wp_health_endpoint_tests_dir ) {
	fwrite( STDERR, "Set WP_TESTS_DIR to wordpress-develop/tests/phpunit (see bin/run-integration-tests.sh).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

require_once $wp_health_endpoint_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/wp-health-endpoint.php';
	}
);

require $wp_health_endpoint_tests_dir . '/includes/bootstrap.php';

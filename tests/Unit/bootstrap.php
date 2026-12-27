<?php
/**
 * Unit test bootstrap: no WordPress, functions are mocked with Brain Monkey.
 *
 * @package WpHealthEndpoint
 */

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}

// The plugin version constant lives in the main plugin file, which needs WordPress.
if ( ! defined( 'WpHealthEndpoint\VERSION' ) ) {
	define( 'WpHealthEndpoint\VERSION', '0.0.0-test' );
}

require_once __DIR__ . '/Stubs.php';

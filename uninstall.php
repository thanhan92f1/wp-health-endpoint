<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package WpHealthEndpoint
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wp_health_endpoint_token' );
delete_transient( 'wp_health_endpoint_result' );

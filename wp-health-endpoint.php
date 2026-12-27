<?php
/**
 * Plugin Name:       Health Check Endpoints
 * Plugin URI:        https://github.com/thanhan92f1/wp-health-endpoint
 * Description:       Liveness and readiness REST endpoints (200/503) for load balancers, Kubernetes probes and uptime monitors.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      8.2
 * Author:            Nguyen Thanh An
 * Author URI:        https://github.com/thanhan92f1
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-health-endpoint
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '0.1.0';

require_once __DIR__ . '/src/autoload.php';

Plugin::boot();

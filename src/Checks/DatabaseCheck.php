<?php
/**
 * Database connectivity check.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Checks;

use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;

/**
 * Runs `SELECT 1` through $wpdb.
 *
 * WordPress cannot boot at all without a database connection, so this mostly
 * catches a connection that went away after boot (server restart, failover,
 * "MySQL server has gone away"); $wpdb reconnects transparently when it can.
 */
final class DatabaseCheck implements Check {

	/**
	 * Database handle.
	 *
	 * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $db Database handle.
	 */
	public function __construct( \wpdb $db ) {
		$this->db = $db;
	}

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult {
		$previous = $this->db->suppress_errors( true );
		$started  = microtime( true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A live round trip is the point of this check.
		$value   = $this->db->get_var( 'SELECT 1' );
		$latency = ( microtime( true ) - $started ) * 1000;
		$this->db->suppress_errors( $previous );

		if ( '1' !== (string) $value ) {
			$error = '' !== $this->db->last_error ? $this->db->last_error : 'no result';

			return CheckResult::fail( 'Database query failed: ' . $error );
		}

		return CheckResult::pass( '', array( 'latency_ms' => round( $latency, 2 ) ) );
	}
}

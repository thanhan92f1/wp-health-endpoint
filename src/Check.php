<?php
/**
 * Check interface.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

/**
 * A single health check. Implementations must be fast and must not change data
 * other than their own short-lived probe keys.
 */
interface Check {

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult;
}

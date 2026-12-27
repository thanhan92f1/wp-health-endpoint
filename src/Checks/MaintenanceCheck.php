<?php
/**
 * Maintenance mode check.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Checks;

use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;

/**
 * Fails while WordPress is in maintenance mode (core, plugin or theme updates).
 *
 * Note that over HTTP WordPress itself answers every request with a 503
 * maintenance page while a fresh `.maintenance` file exists, before any plugin
 * loads. This check makes the state explicit for in-process callers
 * (rest_do_request(), WP-CLI) and in detailed output.
 */
final class MaintenanceCheck implements Check {

	/**
	 * Whether maintenance mode is active.
	 *
	 * @var bool
	 */
	private bool $active;

	/**
	 * Constructor.
	 *
	 * @param bool $active Whether maintenance mode is active.
	 */
	public function __construct( bool $active ) {
		$this->active = $active;
	}

	/**
	 * Builds the check from the current WordPress state.
	 */
	public static function from_wordpress(): self {
		return new self( function_exists( 'wp_is_maintenance_mode' ) && wp_is_maintenance_mode() );
	}

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult {
		return $this->active
			? CheckResult::fail( 'WordPress is in maintenance mode.' )
			: CheckResult::pass();
	}
}

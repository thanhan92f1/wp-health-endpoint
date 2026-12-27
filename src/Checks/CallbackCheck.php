<?php
/**
 * Adapter for custom checks registered as callables.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Checks;

use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;

/**
 * Wraps a callable added through the `wp_health_endpoint_checks` filter.
 */
final class CallbackCheck implements Check {

	/**
	 * The callable.
	 *
	 * @var callable(): mixed
	 */
	private $callback;

	/**
	 * Constructor.
	 *
	 * @param callable(): mixed $callback Returns a CheckResult, bool, status string or array.
	 */
	public function __construct( callable $callback ) {
		$this->callback = $callback;
	}

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult {
		return CheckResult::from_mixed( ( $this->callback )() );
	}
}

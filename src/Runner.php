<?php
/**
 * Runs a set of checks.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

use Throwable;
use WpHealthEndpoint\Checks\CallbackCheck;

/**
 * Runs checks, isolates failures and combines the results.
 *
 * @phpstan-type CheckArray array{status: string, message: string, duration_ms: float, data?: array<string, scalar|null>}
 * @phpstan-type Result array{status: string, checks: array<string, CheckArray>, generated_at: int, duration_ms: float}
 */
final class Runner {

	/**
	 * Checks keyed by name.
	 *
	 * @var array<string, Check>
	 */
	private array $checks = array();

	/**
	 * Constructor.
	 *
	 * @param array<mixed> $checks Name => Check instance or callable. Other values
	 *                             are reported as failing checks.
	 */
	public function __construct( array $checks ) {
		foreach ( $checks as $name => $check ) {
			$name = (string) $name;
			if ( $check instanceof Check ) {
				$this->checks[ $name ] = $check;
			} elseif ( is_callable( $check ) ) {
				$this->checks[ $name ] = new CallbackCheck( $check );
			} else {
				$this->checks[ $name ] = new CallbackCheck(
					static fn (): CheckResult => CheckResult::fail( 'Not a valid check (expected a Check or a callable).' )
				);
			}
		}
	}

	/**
	 * Names of the checks that will run.
	 *
	 * @return list<string>
	 */
	public function names(): array {
		return array_keys( $this->checks );
	}

	/**
	 * Runs every check. An exception thrown by a check fails that check only.
	 *
	 * @param int $now Unix time to record as generation time.
	 * @return Result
	 */
	public function run( int $now ): array {
		$started  = microtime( true );
		$results  = array();
		$statuses = array();

		foreach ( $this->checks as $name => $check ) {
			$check_started = microtime( true );
			try {
				$result = $check->run();
			} catch ( Throwable $e ) {
				$result = CheckResult::fail( sprintf( 'Check threw %s: %s', get_class( $e ), $e->getMessage() ) );
			}

			$results[ $name ] = $result->to_array( ( microtime( true ) - $check_started ) * 1000 );
			$statuses[]       = $result->status;
		}

		return array(
			'status'       => Status::worst( $statuses ),
			'checks'       => $results,
			'generated_at' => $now,
			'duration_ms'  => round( ( microtime( true ) - $started ) * 1000, 2 ),
		);
	}
}

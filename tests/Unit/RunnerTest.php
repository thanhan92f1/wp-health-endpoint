<?php
/**
 * Tests for Runner.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use RuntimeException;
use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;
use WpHealthEndpoint\Runner;

/**
 * @covers \WpHealthEndpoint\Runner
 * @covers \WpHealthEndpoint\Checks\CallbackCheck
 */
final class RunnerTest extends TestCase {

	/**
	 * A Check returning a fixed result.
	 *
	 * @param CheckResult $result Result.
	 */
	private static function fixed( CheckResult $result ): Check {
		return new class( $result ) implements Check {
			/**
			 * Result to return.
			 *
			 * @var CheckResult
			 */
			private CheckResult $result;

			/**
			 * Constructor.
			 *
			 * @param CheckResult $result Result.
			 */
			public function __construct( CheckResult $result ) {
				$this->result = $result;
			}

			/**
			 * Runs the check.
			 */
			public function run(): CheckResult {
				return $this->result;
			}
		};
	}

	public function test_all_passing(): void {
		$result = ( new Runner(
			array(
				'a' => self::fixed( CheckResult::pass() ),
				'b' => self::fixed( CheckResult::skip( 'n/a' ) ),
			)
		) )->run( 1700000000 );

		$this->assertSame( 'pass', $result['status'] );
		$this->assertSame( array( 'a', 'b' ), array_keys( $result['checks'] ) );
		$this->assertSame( 'skip', $result['checks']['b']['status'] );
		$this->assertSame( 1700000000, $result['generated_at'] );
		$this->assertIsFloat( $result['duration_ms'] );
	}

	public function test_worst_status_wins(): void {
		$runner = new Runner(
			array(
				'ok'   => self::fixed( CheckResult::pass() ),
				'slow' => self::fixed( CheckResult::warn( 'slow' ) ),
				'down' => self::fixed( CheckResult::fail( 'down' ) ),
			)
		);

		$this->assertSame( 'fail', $runner->run( 0 )['status'] );
	}

	public function test_callables_are_wrapped(): void {
		$runner = new Runner(
			array(
				'bool'   => static fn () => true,
				'string' => static fn () => 'warn',
				'array'  => static fn () => array(
					'status'  => 'pass',
					'message' => 'queue ok',
					'data'    => array( 'length' => 3 ),
				),
			)
		);

		$result = $runner->run( 0 );

		$this->assertSame( 'warn', $result['status'] );
		$this->assertSame( 'queue ok', $result['checks']['array']['message'] );
		$this->assertSame( array( 'length' => 3 ), $result['checks']['array']['data'] ?? null );
	}

	public function test_exception_fails_only_that_check(): void {
		$runner = new Runner(
			array(
				'boom' => static function () {
					throw new RuntimeException( 'kaput' );
				},
				'fine' => static fn () => true,
			)
		);

		$result = $runner->run( 0 );

		$this->assertSame( 'fail', $result['status'] );
		$this->assertSame( 'Check threw RuntimeException: kaput', $result['checks']['boom']['message'] );
		$this->assertSame( 'pass', $result['checks']['fine']['status'] );
	}

	public function test_invalid_entries_become_failing_checks(): void {
		$runner = new Runner( array( 'nope' => 'not callable at all' ) );

		$result = $runner->run( 0 );

		$this->assertSame( 'fail', $result['status'] );
		$this->assertStringContainsString( 'Not a valid check', $result['checks']['nope']['message'] );
	}

	public function test_numeric_keys_become_names(): void {
		$runner = new Runner( array( static fn () => true ) );

		$this->assertSame( array( '0' ), array_map( 'strval', $runner->names() ) );
	}

	public function test_empty_runner_passes(): void {
		$result = ( new Runner( array() ) )->run( 0 );

		$this->assertSame( 'pass', $result['status'] );
		$this->assertSame( array(), $result['checks'] );
	}
}

<?php
/**
 * Tests for CheckResult.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use InvalidArgumentException;
use stdClass;
use WpHealthEndpoint\CheckResult;

/**
 * @covers \WpHealthEndpoint\CheckResult
 */
final class CheckResultTest extends TestCase {

	public function test_named_constructors(): void {
		$this->assertSame( 'pass', CheckResult::pass()->status );
		$this->assertSame( 'warn', CheckResult::warn( 'w' )->status );
		$this->assertSame( 'fail', CheckResult::fail( 'f' )->status );
		$this->assertSame( 'skip', CheckResult::skip( 's' )->status );
		$this->assertSame( 'f', CheckResult::fail( 'f' )->message );
		$this->assertSame( array( 'a' => 1 ), CheckResult::pass( '', array( 'a' => 1 ) )->data );
	}

	public function test_rejects_unknown_status(): void {
		$this->expectException( InvalidArgumentException::class );
		new CheckResult( 'ok' );
	}

	public function test_to_array_rounds_duration_and_omits_empty_data(): void {
		$this->assertSame(
			array(
				'status'      => 'pass',
				'message'     => '',
				'duration_ms' => 1.23,
			),
			CheckResult::pass()->to_array( 1.23456 )
		);

		$this->assertSame(
			array(
				'status'      => 'warn',
				'message'     => 'slow',
				'duration_ms' => 0.0,
				'data'        => array( 'latency_ms' => 900 ),
			),
			CheckResult::warn( 'slow', array( 'latency_ms' => 900 ) )->to_array( 0 )
		);
	}

	public function test_from_mixed_accepts_results_bools_and_strings(): void {
		$result = CheckResult::warn( 'x' );

		$this->assertSame( $result, CheckResult::from_mixed( $result ) );
		$this->assertSame( 'pass', CheckResult::from_mixed( true )->status );
		$this->assertSame( 'fail', CheckResult::from_mixed( false )->status );
		$this->assertSame( 'warn', CheckResult::from_mixed( 'warn' )->status );
		$this->assertSame( 'skip', CheckResult::from_mixed( 'skip' )->status );
	}

	public function test_from_mixed_accepts_arrays_and_drops_non_scalar_data(): void {
		$result = CheckResult::from_mixed(
			array(
				'status'  => 'fail',
				'message' => 'queue too long',
				'data'    => array(
					'length' => 5000,
					'nested' => array( 1 ),
					'object' => new stdClass(),
					'none'   => null,
				),
			)
		);

		$this->assertSame( 'fail', $result->status );
		$this->assertSame( 'queue too long', $result->message );
		$this->assertSame(
			array(
				'length' => 5000,
				'none'   => null,
			),
			$result->data
		);
	}

	/**
	 * Data for test_from_mixed_fails_on_garbage.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function garbage_provider(): array {
		return array(
			'null'            => array( null ),
			'int'             => array( 1 ),
			'unknown string'  => array( 'ok' ),
			'array no status' => array( array( 'message' => 'x' ) ),
			'array bad'       => array( array( 'status' => 'great' ) ),
			'object'          => array( new stdClass() ),
		);
	}

	/**
	 * @dataProvider garbage_provider
	 *
	 * @param mixed $value Callback return value.
	 */
	public function test_from_mixed_fails_on_garbage( $value ): void {
		$result = CheckResult::from_mixed( $value );

		$this->assertSame( 'fail', $result->status );
		$this->assertSame( 'Check returned an unsupported value.', $result->message );
	}
}

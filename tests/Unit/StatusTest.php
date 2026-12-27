<?php
/**
 * Tests for Status.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use WpHealthEndpoint\Status;

/**
 * @covers \WpHealthEndpoint\Status
 */
final class StatusTest extends TestCase {

	/**
	 * Data for test_worst.
	 *
	 * @return array<string, array{0: list<string>, 1: string}>
	 */
	public function worst_provider(): array {
		return array(
			'nothing'         => array( array(), 'pass' ),
			'only skips'      => array( array( 'skip', 'skip' ), 'pass' ),
			'all pass'        => array( array( 'pass', 'pass' ), 'pass' ),
			'warn wins'       => array( array( 'pass', 'warn', 'skip' ), 'warn' ),
			'fail wins'       => array( array( 'warn', 'fail', 'pass' ), 'fail' ),
			'unknown ignored' => array( array( 'pass', 'broken' ), 'pass' ),
		);
	}

	/**
	 * @dataProvider worst_provider
	 *
	 * @param list<string> $statuses Input.
	 * @param string       $expected Expected result.
	 */
	public function test_worst( array $statuses, string $expected ): void {
		$this->assertSame( $expected, Status::worst( $statuses ) );
	}

	public function test_is_valid(): void {
		foreach ( array( 'pass', 'warn', 'fail', 'skip' ) as $status ) {
			$this->assertTrue( Status::is_valid( $status ), $status );
		}
		$this->assertFalse( Status::is_valid( 'ok' ) );
		$this->assertFalse( Status::is_valid( 'PASS' ) );
	}

	public function test_http_code(): void {
		$this->assertSame( 200, Status::http_code( 'pass' ) );
		$this->assertSame( 200, Status::http_code( 'warn' ) );
		$this->assertSame( 503, Status::http_code( 'fail' ) );
	}
}

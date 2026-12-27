<?php
/**
 * Tests for CronCheck.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use WpHealthEndpoint\Checks\CronCheck;

/**
 * @covers \WpHealthEndpoint\Checks\CronCheck
 */
final class CronCheckTest extends TestCase {

	private const NOW = 1700000000;

	/**
	 * Builds a cron array entry with $count events.
	 *
	 * @param int $count Number of events.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private static function events( int $count ): array {
		$events = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$events[ md5( (string) $i ) ] = array(
				'schedule' => false,
				'args'     => array( $i ),
			);
		}

		return array( 'some_hook' => $events );
	}

	public function test_empty_cron_passes(): void {
		$result = ( new CronCheck( array( 'version' => 2 ), self::NOW, 900, 0 ) )->run();

		$this->assertSame( 'pass', $result->status );
		$this->assertSame( 0, $result->data['due_events'] );
		$this->assertSame( 0, $result->data['max_lag_seconds'] );
	}

	public function test_future_and_slightly_late_events_pass(): void {
		$cron = array(
			self::NOW - 30   => self::events( 2 ),
			self::NOW + 3600 => self::events( 1 ),
			'version'        => 2,
		);

		$result = ( new CronCheck( $cron, self::NOW, 900, 0 ) )->run();

		$this->assertSame( 'pass', $result->status );
		$this->assertSame( 2, $result->data['due_events'] );
		$this->assertSame( 0, $result->data['late_events'] );
		$this->assertSame( 30, $result->data['max_lag_seconds'] );
	}

	public function test_warns_when_events_are_late(): void {
		$cron = array(
			self::NOW - 1000 => self::events( 3 ),
			self::NOW - 60   => self::events( 1 ),
		);

		$result = ( new CronCheck( $cron, self::NOW, 900, 0 ) )->run();

		$this->assertSame( 'warn', $result->status );
		$this->assertSame( 4, $result->data['due_events'] );
		$this->assertSame( 3, $result->data['late_events'] );
		$this->assertSame( 1000, $result->data['max_lag_seconds'] );
		$this->assertSame( '3 scheduled event(s) late, the oldest by 1000 seconds.', $result->message );
	}

	public function test_fails_when_fail_threshold_is_reached(): void {
		$cron = array( self::NOW - 7200 => self::events( 1 ) );

		$this->assertSame( 'fail', ( new CronCheck( $cron, self::NOW, 900, 3600 ) )->run()->status );
		$this->assertSame( 'warn', ( new CronCheck( $cron, self::NOW, 900, 0 ) )->run()->status );
	}

	public function test_fail_threshold_alone_counts_late_events(): void {
		$cron = array( self::NOW - 7200 => self::events( 2 ) );

		$result = ( new CronCheck( $cron, self::NOW, 0, 3600 ) )->run();

		$this->assertSame( 'fail', $result->status );
		$this->assertSame( 2, $result->data['late_events'] );
	}

	public function test_zero_thresholds_never_complain(): void {
		$cron = array( self::NOW - 999999 => self::events( 1 ) );

		$this->assertSame( 'pass', ( new CronCheck( $cron, self::NOW, 0, 0 ) )->run()->status );
	}

	public function test_boundary_is_inclusive(): void {
		$cron = array( self::NOW - 900 => self::events( 1 ) );

		$this->assertSame( 'warn', ( new CronCheck( $cron, self::NOW, 900, 0 ) )->run()->status );
	}

	public function test_malformed_entries_are_ignored(): void {
		$cron = array(
			'version'        => 2,
			'junk'           => array( 'x' ),
			self::NOW - 5000 => 'not an array',
			self::NOW - 10   => array( 'hook' => 'not an array either' ),
		);

		$result = ( new CronCheck( $cron, self::NOW, 900, 0 ) )->run();

		$this->assertSame( 'pass', $result->status );
		$this->assertSame( 0, $result->data['due_events'] );
	}

	public function test_negative_thresholds_are_treated_as_disabled(): void {
		$cron = array( self::NOW - 5000 => self::events( 1 ) );

		$this->assertSame( 'pass', ( new CronCheck( $cron, self::NOW, -1, -1 ) )->run()->status );
	}
}

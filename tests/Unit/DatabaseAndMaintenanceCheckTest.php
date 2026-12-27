<?php
/**
 * Tests for DatabaseCheck and MaintenanceCheck.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use Brain\Monkey\Functions;
use WpHealthEndpoint\Checks\DatabaseCheck;
use WpHealthEndpoint\Checks\MaintenanceCheck;

/**
 * @covers \WpHealthEndpoint\Checks\DatabaseCheck
 * @covers \WpHealthEndpoint\Checks\MaintenanceCheck
 */
final class DatabaseAndMaintenanceCheckTest extends TestCase {

	/**
	 * A database double answering $result to every query.
	 *
	 * @param string|null $result Value returned by get_var().
	 * @param string      $error  Value of last_error.
	 */
	private static function db( ?string $result, string $error = '' ): \wpdb {
		$db             = new class() extends \wpdb {
			/**
			 * Canned result.
			 *
			 * @var string|null
			 */
			public $canned = null;

			/**
			 * No connection needed.
			 */
			public function __construct() {
				// No connection needed.
			}

			/**
			 * Returns the canned result.
			 *
			 * @param string|null $query Query.
			 * @param int         $x     Column.
			 * @param int         $y     Row.
			 * @return string|null
			 */
			public function get_var( $query = null, $x = 0, $y = 0 ) {
				return $this->canned;
			}
		};
		$db->canned     = $result;
		$db->last_error = $error;

		return $db;
	}

	public function test_database_passes_on_select_one(): void {
		$result = ( new DatabaseCheck( self::db( '1' ) ) )->run();

		$this->assertSame( 'pass', $result->status );
		$this->assertArrayHasKey( 'latency_ms', $result->data );
	}

	public function test_database_fails_with_the_error_message(): void {
		$result = ( new DatabaseCheck( self::db( null, 'MySQL server has gone away' ) ) )->run();

		$this->assertSame( 'fail', $result->status );
		$this->assertSame( 'Database query failed: MySQL server has gone away', $result->message );
	}

	public function test_database_fails_without_error_message(): void {
		$result = ( new DatabaseCheck( self::db( null ) ) )->run();

		$this->assertSame( 'Database query failed: no result', $result->message );
	}

	public function test_maintenance(): void {
		$this->assertSame( 'pass', ( new MaintenanceCheck( false ) )->run()->status );
		$this->assertSame( 'fail', ( new MaintenanceCheck( true ) )->run()->status );
	}

	public function test_maintenance_from_wordpress(): void {
		Functions\when( 'wp_is_maintenance_mode' )->justReturn( true );
		$this->assertSame( 'fail', MaintenanceCheck::from_wordpress()->run()->status );

		Functions\when( 'wp_is_maintenance_mode' )->justReturn( false );
		$this->assertSame( 'pass', MaintenanceCheck::from_wordpress()->run()->status );
	}
}

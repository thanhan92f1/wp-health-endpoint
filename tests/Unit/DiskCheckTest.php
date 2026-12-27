<?php
/**
 * Tests for DiskCheck.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use Brain\Monkey\Functions;
use WpHealthEndpoint\Checks\DiskCheck;

/**
 * @covers \WpHealthEndpoint\Checks\DiskCheck
 */
final class DiskCheckTest extends TestCase {

	private const GIB = 1073741824;

	/**
	 * Existing directory for the checks.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir();
		Functions\when( 'wp_is_writable' )->justReturn( true );
	}

	/**
	 * Check with a fixed amount of free space.
	 *
	 * @param float|false $free Free bytes to report.
	 */
	private function check( $free, int $warn = self::GIB, int $fail = 100 ): DiskCheck {
		return new DiskCheck( $this->dir, $warn, $fail, static fn () => $free );
	}

	public function test_passes_with_enough_space(): void {
		$result = $this->check( 5.0 * self::GIB )->run();

		$this->assertSame( 'pass', $result->status );
		$this->assertSame( 5 * self::GIB, $result->data['free_bytes'] );
	}

	public function test_warns_below_warn_threshold(): void {
		$result = $this->check( 0.5 * self::GIB )->run();

		$this->assertSame( 'warn', $result->status );
		$this->assertStringContainsString( 'bytes free', $result->message );
	}

	public function test_fails_below_fail_threshold(): void {
		$this->assertSame( 'fail', $this->check( 99.0 )->run()->status );
		$this->assertSame( 'warn', $this->check( 100.0 )->run()->status );
	}

	public function test_zero_thresholds_disable_the_limits(): void {
		$this->assertSame( 'pass', $this->check( 0.0, 0, 0 )->run()->status );
	}

	public function test_warns_when_free_space_is_unknown(): void {
		$result = $this->check( false )->run();

		$this->assertSame( 'warn', $result->status );
		$this->assertSame( 'Free disk space could not be determined.', $result->message );
	}

	public function test_warns_when_directory_is_missing(): void {
		$check = new DiskCheck( $this->dir . '/does-not-exist-' . uniqid(), 1, 1, static fn () => 1.0 );

		$this->assertSame( 'warn', $check->run()->status );
		$this->assertSame( 'warn', ( new DiskCheck( '', 1, 1 ) )->run()->status );
	}

	public function test_warns_when_directory_is_not_writable(): void {
		Functions\when( 'wp_is_writable' )->justReturn( false );

		$result = $this->check( 5.0 * self::GIB )->run();

		$this->assertSame( 'warn', $result->status );
		$this->assertSame( 'The uploads directory is not writable.', $result->message );
	}

	public function test_low_space_failure_wins_over_not_writable(): void {
		Functions\when( 'wp_is_writable' )->justReturn( false );

		$this->assertSame( 'fail', $this->check( 1.0 )->run()->status );
	}

	public function test_default_probe_reads_real_free_space(): void {
		$free = DiskCheck::disk_free_space( $this->dir );

		$this->assertTrue( false === $free || $free > 0 );
	}

	public function test_from_wordpress_uses_the_uploads_basedir(): void {
		Functions\expect( 'wp_upload_dir' )
			->once()
			->with( null, false )
			->andReturn( array( 'basedir' => $this->dir ) );

		$this->assertContains( DiskCheck::from_wordpress( 1, 1 )->run()->status, array( 'pass', 'warn' ) );
	}
}

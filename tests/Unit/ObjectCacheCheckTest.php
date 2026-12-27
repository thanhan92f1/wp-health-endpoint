<?php
/**
 * Tests for ObjectCacheCheck.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use Brain\Monkey\Functions;
use WpHealthEndpoint\Checks\ObjectCacheCheck;

/**
 * @covers \WpHealthEndpoint\Checks\ObjectCacheCheck
 */
final class ObjectCacheCheckTest extends TestCase {

	/**
	 * Fake persistent cache.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = array();

	/**
	 * Set up a working fake cache.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = array();
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		Functions\when( 'wp_cache_set' )->alias(
			function ( $key, $value, $group ) {
				$this->store[ $group . ':' . $key ] = $value;
				return true;
			}
		);
		Functions\when( 'wp_cache_get' )->alias(
			function ( $key, $group ) {
				return $this->store[ $group . ':' . $key ] ?? false;
			}
		);
		Functions\when( 'wp_cache_delete' )->alias(
			function ( $key, $group ) {
				unset( $this->store[ $group . ':' . $key ] );
				return true;
			}
		);
	}

	public function test_skips_without_persistent_cache(): void {
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );

		$result = ( new ObjectCacheCheck() )->run();

		$this->assertSame( 'skip', $result->status );
	}

	public function test_passes_when_value_round_trips(): void {
		$result = ( new ObjectCacheCheck() )->run();

		$this->assertSame( 'pass', $result->status );
		$this->assertArrayHasKey( 'latency_ms', $result->data );
		$this->assertSame( array(), $this->store, 'probe key is deleted' );
	}

	public function test_fails_when_write_fails(): void {
		Functions\when( 'wp_cache_set' )->justReturn( false );

		$result = ( new ObjectCacheCheck() )->run();

		$this->assertSame( 'fail', $result->status );
		$this->assertSame( 'Could not write to the object cache.', $result->message );
	}

	public function test_fails_when_value_does_not_come_back(): void {
		Functions\when( 'wp_cache_set' )->justReturn( true );

		$this->assertSame( 'fail', ( new ObjectCacheCheck() )->run()->status );
	}

	public function test_fails_when_a_different_value_comes_back(): void {
		Functions\when( 'wp_cache_get' )->justReturn( 'stale' );

		$this->assertSame( 'fail', ( new ObjectCacheCheck() )->run()->status );
	}
}

<?php
/**
 * Tests for ResultCache.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use Brain\Monkey\Functions;
use WpHealthEndpoint\ResultCache;

/**
 * @covers \WpHealthEndpoint\ResultCache
 */
final class ResultCacheTest extends TestCase {

	private const NOW = 1700000000;

	/**
	 * A stored result generated at $generated_at.
	 *
	 * @param int $generated_at Unix time.
	 * @return array{status: string, checks: array<string, array{status: string, message: string, duration_ms: float}>, generated_at: int, duration_ms: float}
	 */
	private static function result( int $generated_at ): array {
		return array(
			'status'       => 'pass',
			'checks'       => array(
				'database' => array(
					'status'      => 'pass',
					'message'     => '',
					'duration_ms' => 0.5,
				),
			),
			'generated_at' => $generated_at,
			'duration_ms'  => 0.7,
		);
	}

	public function test_set_and_get(): void {
		$stored = null;
		Functions\expect( 'set_transient' )
			->once()
			->andReturnUsing(
				static function ( $key, $value, $ttl ) use ( &$stored ) {
					$stored = array( $key, $value, $ttl );
					return true;
				}
			);

		$cache  = new ResultCache( 5 );
		$result = self::result( self::NOW );
		$cache->set( $result );

		$this->assertSame( array( ResultCache::KEY, $result, 5 ), $stored );

		Functions\when( 'get_transient' )->justReturn( $result );
		$this->assertSame( $result, $cache->get( self::NOW + 4 ) );
	}

	public function test_expired_result_is_ignored_even_if_the_transient_survived(): void {
		Functions\when( 'get_transient' )->justReturn( self::result( self::NOW ) );

		$this->assertNull( ( new ResultCache( 5 ) )->get( self::NOW + 5 ) );
	}

	public function test_zero_ttl_disables_the_cache(): void {
		Functions\expect( 'get_transient' )->never();
		Functions\expect( 'set_transient' )->never();

		$cache = new ResultCache( 0 );
		$cache->set( self::result( self::NOW ) );

		$this->assertNull( $cache->get( self::NOW ) );
	}

	public function test_malformed_values_are_ignored(): void {
		$cache = new ResultCache( 5 );

		Functions\when( 'get_transient' )->justReturn( false );
		$this->assertNull( $cache->get( self::NOW ) );

		Functions\when( 'get_transient' )->justReturn( array( 'status' => 'pass' ) );
		$this->assertNull( $cache->get( self::NOW ) );

		$bad                 = self::result( self::NOW );
		$bad['generated_at'] = 'yesterday';
		Functions\when( 'get_transient' )->justReturn( $bad );
		$this->assertNull( $cache->get( self::NOW ) );
	}

	public function test_clear(): void {
		Functions\expect( 'delete_transient' )->once()->with( ResultCache::KEY );

		ResultCache::clear();
	}
}

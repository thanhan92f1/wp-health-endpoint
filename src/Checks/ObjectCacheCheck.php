<?php
/**
 * Persistent object cache check.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Checks;

use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;

/**
 * Writes a random value to the persistent object cache (Redis, Memcached, ...)
 * and reads it back. Skipped when no object-cache drop-in is installed.
 */
final class ObjectCacheCheck implements Check {

	public const GROUP = 'wp-health-endpoint';

	public const KEY = 'probe';

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult {
		if ( ! wp_using_ext_object_cache() ) {
			return CheckResult::skip( 'No persistent object cache is configured.' );
		}

		$token   = bin2hex( random_bytes( 8 ) );
		$started = microtime( true );

		if ( ! wp_cache_set( self::KEY, $token, self::GROUP, 30 ) ) {
			return CheckResult::fail( 'Could not write to the object cache.' );
		}

		// Force a round trip to the backend instead of the in-request copy.
		$value   = wp_cache_get( self::KEY, self::GROUP, true );
		$latency = ( microtime( true ) - $started ) * 1000;
		wp_cache_delete( self::KEY, self::GROUP );

		if ( $token !== $value ) {
			return CheckResult::fail( 'The object cache did not return the value that was just written.' );
		}

		return CheckResult::pass( '', array( 'latency_ms' => round( $latency, 2 ) ) );
	}
}

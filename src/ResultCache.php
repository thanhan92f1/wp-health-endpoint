<?php
/**
 * Short-lived cache for readiness results.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

/**
 * Keeps the last readiness result for a few seconds, so a fleet of probes and
 * monitors hitting the endpoint does not multiply database and cache load.
 *
 * Stored as a transient, which lives in the persistent object cache when there
 * is one and in the options table otherwise.
 *
 * @phpstan-import-type Result from Runner
 */
final class ResultCache {

	public const KEY = 'wp_health_endpoint_result';

	/**
	 * Lifetime in seconds; 0 disables the cache.
	 *
	 * @var int
	 */
	private int $ttl;

	/**
	 * Constructor.
	 *
	 * @param int $ttl Lifetime in seconds; 0 disables the cache.
	 */
	public function __construct( int $ttl ) {
		$this->ttl = max( 0, $ttl );
	}

	/**
	 * Cached result, or null when missing, expired or disabled.
	 *
	 * @param int $now Current Unix time.
	 * @return Result|null
	 */
	public function get( int $now ): ?array {
		if ( 0 === $this->ttl ) {
			return null;
		}

		$cached = get_transient( self::KEY );
		if ( ! is_array( $cached ) || ! isset( $cached['status'], $cached['checks'], $cached['generated_at'] ) ) {
			return null;
		}
		// Transients may outlive their TTL in some object caches; enforce it here.
		if ( ! is_int( $cached['generated_at'] ) || $now - $cached['generated_at'] >= $this->ttl ) {
			return null;
		}

		/** @var Result $cached */
		return $cached;
	}

	/**
	 * Stores a result.
	 *
	 * @param Result $result Result to store.
	 */
	public function set( array $result ): void {
		if ( 0 === $this->ttl ) {
			return;
		}

		set_transient( self::KEY, $result, $this->ttl );
	}

	/**
	 * Drops the cached result.
	 */
	public static function clear(): void {
		delete_transient( self::KEY );
	}
}

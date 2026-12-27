<?php
/**
 * Check status values.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

/**
 * Status values, following the "Health Check Response Format for HTTP APIs"
 * draft (pass / warn / fail), plus "skip" for checks that do not apply.
 */
final class Status {

	public const PASS = 'pass';
	public const WARN = 'warn';
	public const FAIL = 'fail';
	public const SKIP = 'skip';

	private const SEVERITY = array(
		self::SKIP => 0,
		self::PASS => 1,
		self::WARN => 2,
		self::FAIL => 3,
	);

	/**
	 * Whether a string is a known status.
	 *
	 * @param string $status Status to test.
	 */
	public static function is_valid( string $status ): bool {
		return isset( self::SEVERITY[ $status ] );
	}

	/**
	 * The most severe of the given statuses. Skipped checks do not count; with
	 * nothing left the overall status is "pass".
	 *
	 * @param array<string> $statuses Statuses to combine.
	 */
	public static function worst( array $statuses ): string {
		$worst = self::PASS;
		foreach ( $statuses as $status ) {
			if ( isset( self::SEVERITY[ $status ] ) && self::SEVERITY[ $status ] > self::SEVERITY[ $worst ] ) {
				$worst = $status;
			}
		}

		return $worst;
	}

	/**
	 * HTTP status code for an overall status: only "fail" means "do not send
	 * traffic here".
	 *
	 * @param string $status Overall status.
	 * @return 200|503
	 */
	public static function http_code( string $status ): int {
		return self::FAIL === $status ? 503 : 200;
	}
}

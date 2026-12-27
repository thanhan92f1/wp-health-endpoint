<?php
/**
 * Plugin configuration.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

/**
 * Settings, read from constants (wp-config.php), then the token option, then
 * the `wp_health_endpoint_config` filter.
 */
final class Config {

	public const OPTION_TOKEN = 'wp_health_endpoint_token';

	private const GIB = 1073741824;
	private const MIB = 1048576;

	/**
	 * Default values.
	 */
	public const DEFAULTS = array(
		'token'           => '',
		'cache_ttl'       => 5,
		'cron_warn_after' => 900,
		'cron_fail_after' => 0,
		'disk_warn_below' => self::GIB,
		'disk_fail_below' => 100 * self::MIB,
	);

	/**
	 * Constant name for each setting.
	 */
	public const CONSTANTS = array(
		'token'           => 'WP_HEALTH_ENDPOINT_TOKEN',
		'cache_ttl'       => 'WP_HEALTH_ENDPOINT_CACHE_TTL',
		'cron_warn_after' => 'WP_HEALTH_ENDPOINT_CRON_WARN',
		'cron_fail_after' => 'WP_HEALTH_ENDPOINT_CRON_FAIL',
		'disk_warn_below' => 'WP_HEALTH_ENDPOINT_DISK_WARN',
		'disk_fail_below' => 'WP_HEALTH_ENDPOINT_DISK_FAIL',
	);

	/**
	 * Shared secret for detailed output; empty disables token access.
	 *
	 * @var string
	 */
	public readonly string $token;

	/**
	 * Seconds to cache the readiness result; 0 disables caching.
	 *
	 * @var int
	 */
	public readonly int $cache_ttl;

	/**
	 * WP-Cron lag (seconds) that produces a warning; 0 disables.
	 *
	 * @var int
	 */
	public readonly int $cron_warn_after;

	/**
	 * WP-Cron lag (seconds) that fails readiness; 0 never fails.
	 *
	 * @var int
	 */
	public readonly int $cron_fail_after;

	/**
	 * Free bytes below which the disk check warns; 0 disables.
	 *
	 * @var int
	 */
	public readonly int $disk_warn_below;

	/**
	 * Free bytes below which the disk check fails; 0 disables.
	 *
	 * @var int
	 */
	public readonly int $disk_fail_below;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $values Settings; unknown keys are ignored and
	 *                                     invalid values fall back to defaults.
	 */
	public function __construct( array $values = array() ) {
		$this->token           = self::string_value( $values['token'] ?? null );
		$this->cache_ttl       = self::int_value( $values['cache_ttl'] ?? null, self::DEFAULTS['cache_ttl'] );
		$this->cron_warn_after = self::int_value( $values['cron_warn_after'] ?? null, self::DEFAULTS['cron_warn_after'] );
		$this->cron_fail_after = self::int_value( $values['cron_fail_after'] ?? null, self::DEFAULTS['cron_fail_after'] );
		$this->disk_warn_below = self::int_value( $values['disk_warn_below'] ?? null, self::DEFAULTS['disk_warn_below'] );
		$this->disk_fail_below = self::int_value( $values['disk_fail_below'] ?? null, self::DEFAULTS['disk_fail_below'] );
	}

	/**
	 * Reads the configuration of the running site.
	 */
	public static function from_environment(): self {
		$values = self::DEFAULTS;
		foreach ( self::CONSTANTS as $key => $constant ) {
			if ( defined( $constant ) ) {
				$values[ $key ] = constant( $constant );
			}
		}

		if ( '' === self::string_value( $values['token'] ) ) {
			$values['token'] = get_option( self::OPTION_TOKEN, '' );
		}

		/**
		 * Filters the plugin configuration.
		 *
		 * @param array<string, mixed> $values Keys: token, cache_ttl, cron_warn_after,
		 *                                     cron_fail_after, disk_warn_below, disk_fail_below.
		 */
		$filtered = apply_filters( 'wp_health_endpoint_config', $values );

		return new self( is_array( $filtered ) ? $filtered : $values );
	}

	/**
	 * Trimmed string, or '' for anything that is not a string.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function string_value( mixed $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Non-negative integer, or the default for anything else.
	 *
	 * @param mixed $value   Raw value.
	 * @param int   $fallback Fallback.
	 */
	private static function int_value( mixed $value, int $fallback ): int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : $fallback;
		}
		if ( is_string( $value ) && 1 === preg_match( '/^\d+$/', trim( $value ) ) ) {
			return (int) trim( $value );
		}

		return $fallback;
	}
}

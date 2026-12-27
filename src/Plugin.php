<?php
/**
 * REST routes.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WpHealthEndpoint\Checks\CronCheck;
use WpHealthEndpoint\Checks\DatabaseCheck;
use WpHealthEndpoint\Checks\DiskCheck;
use WpHealthEndpoint\Checks\MaintenanceCheck;
use WpHealthEndpoint\Checks\ObjectCacheCheck;

/**
 * Registers and serves the health routes.
 *
 * GET /wp-json/health/v1/live  - 200 whenever PHP and WordPress respond.
 * GET /wp-json/health/v1/ready - 200 (pass/warn) or 503 (fail) after running checks.
 *
 * Anonymous callers only get {"status": "..."}; callers with the shared token
 * (or a logged-in administrator) get every check with messages and timings.
 *
 * @phpstan-import-type Result from Runner
 */
final class Plugin {

	public const REST_NAMESPACE = 'health/v1';

	/**
	 * Hooks the plugin into WordPress.
	 */
	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Registers the REST routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/live',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'live' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/ready',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'ready' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'fresh' => array(
						'description' => 'Skip the result cache (authorized callers only).',
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);
	}

	/**
	 * Liveness: if this code runs, PHP and WordPress are up.
	 */
	public static function live(): WP_REST_Response {
		return self::response( array( 'status' => Status::PASS ), 200 );
	}

	/**
	 * Readiness: runs (or reuses) the checks and answers 200 or 503.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function ready( WP_REST_Request $request ): WP_REST_Response {
		// The route schema declares "fresh" as boolean, so WordPress has already sanitized it.
		$config     = Config::from_environment();
		$authorized = self::is_authorized( $request, $config );
		$fresh      = $authorized && true === $request->get_param( 'fresh' );
		$now        = time();
		$cache      = new ResultCache( $config->cache_ttl );

		$result = $fresh ? null : $cache->get( $now );
		$cached = null !== $result;
		if ( null === $result ) {
			$result = ( new Runner( self::checks( $config ) ) )->run( $now );
			$cache->set( $result );
		}

		$code     = Status::http_code( $result['status'] );
		$response = self::response( self::body( $result, $authorized, $cached ), $code );
		if ( 503 === $code ) {
			$response->header( 'Retry-After', (string) max( 1, $config->cache_ttl ) );
		}

		return $response;
	}

	/**
	 * Default checks plus whatever the `wp_health_endpoint_checks` filter adds.
	 *
	 * @param Config $config Configuration.
	 * @return array<mixed> Name => Check or callable.
	 */
	public static function checks( Config $config ): array {
		$checks = array(
			'database'     => new DatabaseCheck( self::wpdb() ),
			'object_cache' => new ObjectCacheCheck(),
			'cron'         => CronCheck::from_wordpress( $config->cron_warn_after, $config->cron_fail_after ),
			'disk'         => DiskCheck::from_wordpress( $config->disk_warn_below, $config->disk_fail_below ),
			'maintenance'  => MaintenanceCheck::from_wordpress(),
		);

		/**
		 * Filters the readiness checks.
		 *
		 * Add a check by adding a callable (returning a CheckResult, a bool, a
		 * status string or an array with "status", "message", "data") or a
		 * \WpHealthEndpoint\Check instance under a new key. Remove a default
		 * check by unsetting its key.
		 *
		 * @param array<string, mixed> $checks Name => check.
		 * @param Config               $config Plugin configuration.
		 */
		$filtered = apply_filters( 'wp_health_endpoint_checks', $checks, $config );

		return is_array( $filtered ) ? $filtered : $checks;
	}

	/**
	 * Whether the request may see detailed output.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param Config          $config  Configuration.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function is_authorized( WP_REST_Request $request, Config $config ): bool {
		$token = Auth::token_from_headers(
			$request->get_header( 'x_health_token' ),
			$request->get_header( 'authorization' )
		);
		if ( Auth::is_valid_token( $token, $config->token ) ) {
			return true;
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Response body for a result.
	 *
	 * @param Result $result     Check results.
	 * @param bool   $authorized Whether to include details.
	 * @param bool   $cached     Whether the result came from the cache.
	 * @return array<string, mixed>
	 */
	public static function body( array $result, bool $authorized, bool $cached ): array {
		if ( ! $authorized ) {
			return array( 'status' => $result['status'] );
		}

		return array(
			'status'       => $result['status'],
			'checks'       => $result['checks'],
			'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z', $result['generated_at'] ),
			'duration_ms'  => $result['duration_ms'],
			'cached'       => $cached,
			'version'      => VERSION,
		);
	}

	/**
	 * JSON response that no cache or crawler should keep.
	 *
	 * @param array<string, mixed> $body Body.
	 * @param int<100, 599>        $code HTTP status.
	 */
	private static function response( array $body, int $code ): WP_REST_Response {
		$response = new WP_REST_Response( $body, $code );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'X-Robots-Tag', 'noindex' );

		return $response;
	}

	/**
	 * The global database handle.
	 */
	private static function wpdb(): \wpdb {
		global $wpdb;

		return $wpdb;
	}
}

<?php
/**
 * Tests for the REST layer.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use WP_REST_Request;
use WpHealthEndpoint\CheckResult;
use WpHealthEndpoint\Plugin;

/**
 * @covers \WpHealthEndpoint\Plugin
 */
final class PluginTest extends TestCase {

	/**
	 * Transient storage used by the fake get/set_transient.
	 *
	 * @var array<string, mixed>
	 */
	private array $transients = array();

	/**
	 * Set up a WordPress-like environment.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->transients = array();

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test double for $wpdb.
		$GLOBALS['wpdb'] = ( new \ReflectionClass( \wpdb::class ) )->newInstanceWithoutConstructor();

		Functions\when( 'get_option' )->justReturn( '' );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'rest_sanitize_boolean' )->alias(
			static fn ( $value ) => in_array( $value, array( true, 1, '1', 'true' ), true )
		);
		Functions\when( '_get_cron_array' )->justReturn( array() );
		Functions\when( 'wp_upload_dir' )->justReturn( array( 'basedir' => sys_get_temp_dir() ) );
		Functions\when( 'wp_is_maintenance_mode' )->justReturn( false );
		Functions\when( 'get_transient' )->alias( fn ( $key ) => $this->transients[ $key ] ?? false );
		Functions\when( 'set_transient' )->alias(
			function ( $key, $value ) {
				$this->transients[ $key ] = $value;
				return true;
			}
		);
	}

	/**
	 * Tear down.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Replaces the readiness checks with the given ones.
	 *
	 * @param array<string, mixed> $checks Checks.
	 */
	private function use_checks( array $checks ): void {
		Filters\expectApplied( 'wp_health_endpoint_checks' )->andReturn( $checks );
	}

	/**
	 * Configures the plugin through the config filter.
	 *
	 * @param array<string, mixed> $overrides Values to override.
	 */
	private function configure( array $overrides ): void {
		Filters\expectApplied( 'wp_health_endpoint_config' )->andReturnUsing(
			static fn ( array $values ) => array_merge( $values, $overrides )
		);
	}

	/**
	 * A GET request, optionally with headers and parameters.
	 *
	 * @param array<string, string> $headers Headers.
	 * @param array<string, mixed>  $params  Parameters.
	 */
	private static function request( array $headers = array(), array $params = array() ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/health/v1/ready' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}

		return $request;
	}

	public function test_boot_hooks_rest_api_init(): void {
		Plugin::boot();

		$this->assertNotFalse( has_action( 'rest_api_init', array( Plugin::class, 'register_routes' ) ) );
	}

	public function test_register_routes(): void {
		$routes = array();
		Functions\when( 'register_rest_route' )->alias(
			static function ( $route_namespace, $route, $args ) use ( &$routes ) {
				$routes[ $route_namespace . $route ] = $args;
				return true;
			}
		);

		Plugin::register_routes();

		$this->assertSame( array( 'health/v1/live', 'health/v1/ready' ), array_keys( $routes ) );
		$this->assertSame( '__return_true', $routes['health/v1/ready']['permission_callback'] );
		$this->assertSame( 'GET', $routes['health/v1/live']['methods'] );
	}

	public function test_live_is_always_ok_and_not_cacheable(): void {
		$response = Plugin::live();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'status' => 'pass' ), $response->get_data() );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	public function test_default_checks_are_registered(): void {
		$names = array_keys( Plugin::checks( new \WpHealthEndpoint\Config() ) );

		$this->assertSame( array( 'database', 'object_cache', 'cron', 'disk', 'maintenance' ), $names );
	}

	public function test_anonymous_ready_shows_only_the_status(): void {
		$this->use_checks( array( 'ok' => static fn () => true ) );

		$response = Plugin::ready( self::request() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'status' => 'pass' ), $response->get_data() );
	}

	public function test_failing_check_returns_503_with_retry_after(): void {
		$this->use_checks(
			array(
				'ok'   => static fn () => true,
				'down' => static fn () => CheckResult::fail( 'queue backend unreachable' ),
			)
		);

		$response = Plugin::ready( self::request() );

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( array( 'status' => 'fail' ), $response->get_data() );
		$this->assertSame( '5', $response->get_headers()['Retry-After'] );
	}

	public function test_warning_still_returns_200(): void {
		$this->use_checks( array( 'slow' => static fn () => 'warn' ) );

		$response = Plugin::ready( self::request() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'status' => 'warn' ), $response->get_data() );
	}

	public function test_valid_token_shows_details(): void {
		$this->configure( array( 'token' => 's3cret' ) );
		$this->use_checks( array( 'down' => static fn () => CheckResult::fail( 'queue backend unreachable' ) ) );

		$response = Plugin::ready( self::request( array( 'X-Health-Token' => 's3cret' ) ) );
		$data     = $response->get_data();

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'fail', $data['status'] );
		$this->assertSame( 'queue backend unreachable', $data['checks']['down']['message'] );
		$this->assertFalse( $data['cached'] );
		$this->assertSame( '0.0.0-test', $data['version'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $data['generated_at'] );
	}

	public function test_bearer_token_shows_details(): void {
		$this->configure( array( 'token' => 's3cret' ) );
		$this->use_checks( array( 'ok' => static fn () => true ) );

		$data = Plugin::ready( self::request( array( 'Authorization' => 'Bearer s3cret' ) ) )->get_data();

		$this->assertArrayHasKey( 'checks', $data );
	}

	public function test_wrong_token_gets_the_minimal_body(): void {
		$this->configure( array( 'token' => 's3cret' ) );
		$this->use_checks( array( 'ok' => static fn () => true ) );

		$data = Plugin::ready( self::request( array( 'X-Health-Token' => 'guess' ) ) )->get_data();

		$this->assertSame( array( 'status' => 'pass' ), $data );
	}

	public function test_administrator_sees_details_without_token(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		$this->use_checks( array( 'ok' => static fn () => true ) );

		$this->assertArrayHasKey( 'checks', Plugin::ready( self::request() )->get_data() );
	}

	public function test_result_is_cached_between_requests(): void {
		$this->configure( array( 'token' => 's3cret' ) );
		$calls = 0;
		$this->use_checks(
			array(
				'counted' => static function () use ( &$calls ) {
					++$calls;
					return true;
				},
			)
		);
		$auth = array( 'X-Health-Token' => 's3cret' );

		$first  = Plugin::ready( self::request( $auth ) )->get_data();
		$second = Plugin::ready( self::request( $auth ) )->get_data();

		$this->assertSame( 1, $calls );
		$this->assertFalse( $first['cached'] );
		$this->assertTrue( $second['cached'] );
	}

	public function test_fresh_bypasses_the_cache_for_authorized_callers_only(): void {
		$this->configure( array( 'token' => 's3cret' ) );
		$calls = 0;
		$this->use_checks(
			array(
				'counted' => static function () use ( &$calls ) {
					++$calls;
					return true;
				},
			)
		);

		Plugin::ready( self::request() );
		Plugin::ready( self::request( array(), array( 'fresh' => '1' ) ) );
		$this->assertSame( 1, $calls, 'anonymous fresh=1 is served from the cache' );

		$data = Plugin::ready( self::request( array( 'X-Health-Token' => 's3cret' ), array( 'fresh' => true ) ) )->get_data();
		$this->assertSame( 2, $calls );
		$this->assertFalse( $data['cached'] );
	}

	public function test_cache_can_be_disabled(): void {
		$this->configure( array( 'cache_ttl' => 0 ) );
		$calls = 0;
		$this->use_checks(
			array(
				'counted' => static function () use ( &$calls ) {
					++$calls;
					return true;
				},
			)
		);

		Plugin::ready( self::request() );
		Plugin::ready( self::request() );

		$this->assertSame( 2, $calls );
		$this->assertSame( array(), $this->transients );
	}

	public function test_retry_after_is_at_least_one_second(): void {
		$this->configure( array( 'cache_ttl' => 0 ) );
		$this->use_checks( array( 'down' => static fn () => false ) );

		$this->assertSame( '1', Plugin::ready( self::request() )->get_headers()['Retry-After'] );
	}

	public function test_body(): void {
		$result = array(
			'status'       => 'warn',
			'checks'       => array(),
			'generated_at' => 0,
			'duration_ms'  => 1.5,
		);

		$this->assertSame( array( 'status' => 'warn' ), Plugin::body( $result, false, true ) );
		$this->assertSame(
			array(
				'status'       => 'warn',
				'checks'       => array(),
				'generated_at' => '1970-01-01T00:00:00Z',
				'duration_ms'  => 1.5,
				'cached'       => true,
				'version'      => '0.0.0-test',
			),
			Plugin::body( $result, true, true )
		);
	}
}

<?php
/**
 * Integration tests: the REST routes inside a real WordPress.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Integration;

use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;
use WpHealthEndpoint\CheckResult;
use WpHealthEndpoint\ResultCache;

/**
 * Dispatches real REST requests through rest_get_server().
 */
final class RoutesTest extends WP_UnitTestCase {

	private const TOKEN = 'integration-test-token';

	private const TEST_HOOK = 'wp_health_endpoint_test_hook';

	/**
	 * Start every test with an empty result cache and no extra filters.
	 */
	public function set_up(): void {
		parent::set_up();
		ResultCache::clear();
		remove_all_filters( 'wp_health_endpoint_checks' );
		remove_all_filters( 'wp_health_endpoint_config' );
		wp_set_current_user( 0 );
	}

	/**
	 * Clean up cron events and the maintenance file.
	 */
	public function tear_down(): void {
		wp_clear_scheduled_hook( self::TEST_HOOK );
		if ( file_exists( ABSPATH . '.maintenance' ) ) {
			unlink( ABSPATH . '.maintenance' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		parent::tear_down();
	}

	/**
	 * Dispatches a GET request.
	 *
	 * @param string                $route   Route.
	 * @param array<string, string> $headers Headers.
	 * @param array<string, string> $query   Query parameters.
	 */
	private function get( string $route, array $headers = array(), array $query = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', $route );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_query_params( $query );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Dispatches /ready with the test token.
	 *
	 * @param array<string, string> $query Query parameters.
	 */
	private function ready_with_token( array $query = array() ): WP_REST_Response {
		return $this->get( '/health/v1/ready', array( 'X-Health-Token' => self::TOKEN ), $query );
	}

	/**
	 * Configures the shared token through the config filter.
	 *
	 * @param array<string, mixed> $extra Other settings.
	 */
	private function configure( array $extra = array() ): void {
		add_filter(
			'wp_health_endpoint_config',
			static fn ( array $values ) => array_merge( $values, array( 'token' => self::TOKEN ), $extra )
		);
	}

	/**
	 * Adds a custom check.
	 *
	 * @param string   $name  Check name.
	 * @param callable $check Check.
	 */
	private function add_check( string $name, callable $check ): void {
		add_filter(
			'wp_health_endpoint_checks',
			static function ( array $checks ) use ( $name, $check ) {
				$checks[ $name ] = $check;
				return $checks;
			}
		);
	}

	public function test_routes_are_registered(): void {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/health/v1/live', $routes );
		$this->assertArrayHasKey( '/health/v1/ready', $routes );
	}

	public function test_live(): void {
		$response = $this->get( '/health/v1/live' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'status' => 'pass' ), $response->get_data() );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	public function test_anonymous_ready_only_reveals_the_status(): void {
		$response = $this->get( '/health/v1/ready' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'status' ), array_keys( $response->get_data() ) );
	}

	public function test_default_checks_on_a_healthy_site(): void {
		$this->configure();

		$response = $this->ready_with_token();
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'database', 'object_cache', 'cron', 'disk', 'maintenance' ), array_keys( $data['checks'] ) );
		$this->assertSame( 'pass', $data['checks']['database']['status'] );
		$this->assertArrayHasKey( 'latency_ms', $data['checks']['database']['data'] );
		$this->assertSame( wp_using_ext_object_cache() ? 'pass' : 'skip', $data['checks']['object_cache']['status'] );
		$this->assertSame( 'pass', $data['checks']['cron']['status'] );
		$this->assertContains( $data['checks']['disk']['status'], array( 'pass', 'warn' ) );
		$this->assertSame( 'pass', $data['checks']['maintenance']['status'] );
		$this->assertFalse( $data['cached'] );
	}

	public function test_token_from_the_option_is_accepted(): void {
		update_option( 'wp_health_endpoint_token', 'option-token' );

		$data = $this->get( '/health/v1/ready', array( 'Authorization' => 'Bearer option-token' ) )->get_data();

		$this->assertArrayHasKey( 'checks', $data );
	}

	public function test_wrong_token_gets_the_minimal_body(): void {
		$this->configure();

		$data = $this->get( '/health/v1/ready', array( 'X-Health-Token' => 'nope' ) )->get_data();

		$this->assertSame( array( 'status' ), array_keys( $data ) );
	}

	public function test_administrators_see_details(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertArrayHasKey( 'checks', $this->get( '/health/v1/ready' )->get_data() );
	}

	public function test_subscribers_do_not_see_details(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( array( 'status' ), array_keys( $this->get( '/health/v1/ready' )->get_data() ) );
	}

	public function test_failing_custom_check_returns_503(): void {
		$this->configure();
		$this->add_check( 'queue', static fn () => CheckResult::fail( 'queue backend unreachable' ) );

		$response = $this->ready_with_token();
		$data     = $response->get_data();

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'fail', $data['status'] );
		$this->assertSame( 'queue backend unreachable', $data['checks']['queue']['message'] );
		$this->assertArrayHasKey( 'Retry-After', $response->get_headers() );
	}

	public function test_overdue_cron_event_warns_but_stays_ready(): void {
		$this->configure();
		wp_schedule_single_event( time() - HOUR_IN_SECONDS, self::TEST_HOOK );

		$response = $this->ready_with_token();
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'warn', $data['status'] );
		$this->assertSame( 'warn', $data['checks']['cron']['status'] );
		$this->assertGreaterThanOrEqual( 1, $data['checks']['cron']['data']['late_events'] );
	}

	public function test_overdue_cron_event_fails_with_a_fail_threshold(): void {
		$this->configure( array( 'cron_fail_after' => 1800 ) );
		wp_schedule_single_event( time() - HOUR_IN_SECONDS, self::TEST_HOOK );

		$this->assertSame( 503, $this->ready_with_token()->get_status() );
	}

	public function test_maintenance_mode_fails_readiness(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( ABSPATH . '.maintenance', '<?php $upgrading = ' . time() . ';' );

		$this->assertSame( 503, $this->get( '/health/v1/ready' )->get_status() );
	}

	public function test_stale_maintenance_file_is_ignored(): void {
		// WordPress ignores a .maintenance file older than ten minutes (an aborted update).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( ABSPATH . '.maintenance', '<?php $upgrading = ' . ( time() - HOUR_IN_SECONDS ) . ';' );

		$this->assertSame( 200, $this->get( '/health/v1/ready' )->get_status() );
	}

	public function test_results_are_cached_and_fresh_needs_the_token(): void {
		$this->configure();
		$calls = 0;
		$this->add_check(
			'counted',
			static function () use ( &$calls ) {
				++$calls;
				return true;
			}
		);

		$this->get( '/health/v1/ready' );
		$this->get( '/health/v1/ready', array(), array( 'fresh' => '1' ) );
		$this->assertSame( 1, $calls, 'anonymous requests share the cached result' );

		$cached = $this->ready_with_token()->get_data();
		$this->assertTrue( $cached['cached'] );
		$this->assertSame( 1, $calls );

		$fresh = $this->ready_with_token( array( 'fresh' => '1' ) )->get_data();
		$this->assertFalse( $fresh['cached'] );
		$this->assertSame( 2, $calls );
	}

	public function test_cache_can_be_disabled(): void {
		$this->configure( array( 'cache_ttl' => 0 ) );
		$calls = 0;
		$this->add_check(
			'counted',
			static function () use ( &$calls ) {
				++$calls;
				return true;
			}
		);

		$this->get( '/health/v1/ready' );
		$this->get( '/health/v1/ready' );

		$this->assertSame( 2, $calls );
		$this->assertFalse( get_transient( ResultCache::KEY ) );
	}

	public function test_a_default_check_can_be_removed(): void {
		$this->configure();
		add_filter(
			'wp_health_endpoint_checks',
			static function ( array $checks ) {
				unset( $checks['disk'] );
				return $checks;
			}
		);

		$data = $this->ready_with_token()->get_data();

		$this->assertArrayNotHasKey( 'disk', $data['checks'] );
	}
}

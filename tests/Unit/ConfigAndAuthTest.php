<?php
/**
 * Tests for Config and Auth.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use WpHealthEndpoint\Auth;
use WpHealthEndpoint\Config;

/**
 * @covers \WpHealthEndpoint\Config
 * @covers \WpHealthEndpoint\Auth
 */
final class ConfigAndAuthTest extends TestCase {

	public function test_defaults(): void {
		$config = new Config();

		$this->assertSame( '', $config->token );
		$this->assertSame( 5, $config->cache_ttl );
		$this->assertSame( 900, $config->cron_warn_after );
		$this->assertSame( 0, $config->cron_fail_after );
		$this->assertSame( 1073741824, $config->disk_warn_below );
		$this->assertSame( 104857600, $config->disk_fail_below );
	}

	public function test_values_are_validated(): void {
		$config = new Config(
			array(
				'token'           => '  s3cret  ',
				'cache_ttl'       => '0',
				'cron_warn_after' => -5,
				'cron_fail_after' => 'soon',
				'disk_warn_below' => ' 2048 ',
				'disk_fail_below' => 1.5,
				'unknown'         => 'ignored',
			)
		);

		$this->assertSame( 's3cret', $config->token );
		$this->assertSame( 0, $config->cache_ttl );
		$this->assertSame( 900, $config->cron_warn_after );
		$this->assertSame( 0, $config->cron_fail_after );
		$this->assertSame( 2048, $config->disk_warn_below );
		$this->assertSame( 104857600, $config->disk_fail_below );
	}

	public function test_non_string_token_is_ignored(): void {
		$this->assertSame( '', ( new Config( array( 'token' => array( 'x' ) ) ) )->token );
	}

	public function test_from_environment_reads_the_token_option_and_filter(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( Config::OPTION_TOKEN, '' )
			->andReturn( 'from-option' );
		Filters\expectApplied( 'wp_health_endpoint_config' )
			->once()
			->andReturnUsing(
				static function ( array $values ) {
					$values['cache_ttl'] = 30;
					return $values;
				}
			);

		$config = Config::from_environment();

		$this->assertSame( 'from-option', $config->token );
		$this->assertSame( 30, $config->cache_ttl );
	}

	public function test_from_environment_survives_a_broken_filter(): void {
		Functions\when( 'get_option' )->justReturn( '' );
		Filters\expectApplied( 'wp_health_endpoint_config' )->andReturn( 'garbage' );

		$this->assertSame( 5, Config::from_environment()->cache_ttl );
	}

	/**
	 * Data for test_token_from_headers.
	 *
	 * @return array<string, array{0: string|null, 1: string|null, 2: string}>
	 */
	public function header_provider(): array {
		return array(
			'none'               => array( null, null, '' ),
			'custom header'      => array( 'abc', null, 'abc' ),
			'custom wins'        => array( 'abc', 'Bearer xyz', 'abc' ),
			'custom trimmed'     => array( '  abc ', null, 'abc' ),
			'bearer'             => array( null, 'Bearer xyz', 'xyz' ),
			'bearer lower case'  => array( '', 'bearer xyz', 'xyz' ),
			'basic is ignored'   => array( null, 'Basic dXNlcjpwYXNz', '' ),
			'bearer with spaces' => array( null, 'Bearer a b', '' ),
			'empty bearer'       => array( null, 'Bearer ', '' ),
		);
	}

	/**
	 * @dataProvider header_provider
	 *
	 * @param string|null $custom        X-Health-Token value.
	 * @param string|null $authorization Authorization value.
	 * @param string      $expected      Extracted token.
	 */
	public function test_token_from_headers( ?string $custom, ?string $authorization, string $expected ): void {
		$this->assertSame( $expected, Auth::token_from_headers( $custom, $authorization ) );
	}

	public function test_is_valid_token(): void {
		$this->assertTrue( Auth::is_valid_token( 'secret', 'secret' ) );
		$this->assertFalse( Auth::is_valid_token( 'Secret', 'secret' ) );
		$this->assertFalse( Auth::is_valid_token( 'secret-but-longer', 'secret' ) );
		$this->assertFalse( Auth::is_valid_token( '', '' ), 'no token configured never authorizes' );
		$this->assertFalse( Auth::is_valid_token( 'anything', '' ) );
		$this->assertFalse( Auth::is_valid_token( '', 'secret' ) );
	}
}

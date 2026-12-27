<?php
/**
 * Free disk space check for the uploads directory.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Checks;

use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;

/**
 * Checks that the uploads directory exists, is writable and has free space.
 */
final class DiskCheck implements Check {

	/**
	 * Directory to inspect.
	 *
	 * @var string
	 */
	private string $path;

	/**
	 * Warn below this many free bytes; 0 disables.
	 *
	 * @var int
	 */
	private int $warn_below;

	/**
	 * Fail below this many free bytes; 0 disables.
	 *
	 * @var int
	 */
	private int $fail_below;

	/**
	 * Returns free bytes for a path, or false when unknown.
	 *
	 * @var callable(string): (float|false)
	 */
	private $free_space;

	/**
	 * Constructor.
	 *
	 * @param string                              $path       Directory to inspect.
	 * @param int                                 $warn_below Warn below this many free bytes; 0 disables.
	 * @param int                                 $fail_below Fail below this many free bytes; 0 disables.
	 * @param (callable(string): (float|false))|null $free_space Free space probe, defaults to disk_free_space().
	 */
	public function __construct( string $path, int $warn_below, int $fail_below, ?callable $free_space = null ) {
		$this->path       = $path;
		$this->warn_below = max( 0, $warn_below );
		$this->fail_below = max( 0, $fail_below );
		$this->free_space = $free_space ?? array( self::class, 'disk_free_space' );
	}

	/**
	 * Builds the check for the uploads base directory of the current site.
	 *
	 * @param int $warn_below Warn below this many free bytes.
	 * @param int $fail_below Fail below this many free bytes.
	 */
	public static function from_wordpress( int $warn_below, int $fail_below ): self {
		$uploads = wp_upload_dir( null, false );

		return new self( (string) $uploads['basedir'], $warn_below, $fail_below );
	}

	/**
	 * Wrapper around disk_free_space(), which hosts sometimes disable.
	 *
	 * @param string $path Directory.
	 * @return float|false
	 */
	public static function disk_free_space( string $path ): float|false {
		if ( ! function_exists( 'disk_free_space' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Warnings (open_basedir etc.) become a "warn" result below.
		return @disk_free_space( $path );
	}

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult {
		if ( '' === $this->path || ! is_dir( $this->path ) ) {
			return CheckResult::warn( 'The uploads directory does not exist.' );
		}

		$free = ( $this->free_space )( $this->path );
		if ( false === $free ) {
			return CheckResult::warn( 'Free disk space could not be determined.' );
		}

		$free = (int) $free;
		$data = array( 'free_bytes' => $free );

		if ( $this->fail_below > 0 && $free < $this->fail_below ) {
			return CheckResult::fail( sprintf( 'Only %d bytes free for uploads.', $free ), $data );
		}
		if ( ! wp_is_writable( $this->path ) ) {
			return CheckResult::warn( 'The uploads directory is not writable.', $data );
		}
		if ( $this->warn_below > 0 && $free < $this->warn_below ) {
			return CheckResult::warn( sprintf( 'Only %d bytes free for uploads.', $free ), $data );
		}

		return CheckResult::pass( '', $data );
	}
}

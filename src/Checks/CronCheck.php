<?php
/**
 * WP-Cron lag check.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint\Checks;

use WpHealthEndpoint\Check;
use WpHealthEndpoint\CheckResult;

/**
 * Looks for scheduled events that should have run long ago.
 *
 * WP-Cron only runs when something triggers it (a page view or a real cron job
 * calling wp-cron.php), so overdue events are a sign that scheduled posts,
 * e-mails and cleanups are not happening.
 */
final class CronCheck implements Check {

	/**
	 * The cron array as returned by _get_cron_array().
	 *
	 * @var array<mixed>
	 */
	private array $cron;

	/**
	 * Current Unix time.
	 *
	 * @var int
	 */
	private int $now;

	/**
	 * Warn when an event is this many seconds late.
	 *
	 * @var int
	 */
	private int $warn_after;

	/**
	 * Fail when an event is this many seconds late; 0 never fails.
	 *
	 * @var int
	 */
	private int $fail_after;

	/**
	 * Constructor.
	 *
	 * @param array<mixed> $cron       Cron array (timestamp => hook => signature => event).
	 * @param int          $now        Current Unix time.
	 * @param int          $warn_after Seconds of lag that produce a warning; 0 disables warnings.
	 * @param int          $fail_after Seconds of lag that fail the check; 0 never fails.
	 */
	public function __construct( array $cron, int $now, int $warn_after, int $fail_after ) {
		$this->cron       = $cron;
		$this->now        = $now;
		$this->warn_after = max( 0, $warn_after );
		$this->fail_after = max( 0, $fail_after );
	}

	/**
	 * Builds the check from the live WordPress cron array.
	 *
	 * @param int $warn_after Seconds of lag that produce a warning.
	 * @param int $fail_after Seconds of lag that fail the check.
	 */
	public static function from_wordpress( int $warn_after, int $fail_after ): self {
		$cron = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();

		return new self( is_array( $cron ) ? $cron : array(), time(), $warn_after, $fail_after );
	}

	/**
	 * Runs the check.
	 */
	public function run(): CheckResult {
		$due     = 0;
		$late    = 0;
		$max_lag = 0;
		$limit   = $this->smallest_threshold();

		foreach ( $this->cron as $timestamp => $hooks ) {
			// Skip the "version" entry and anything malformed.
			if ( ! is_int( $timestamp ) || ! is_array( $hooks ) || $timestamp > $this->now ) {
				continue;
			}

			$events  = $this->count_events( $hooks );
			$lag     = $this->now - $timestamp;
			$max_lag = max( $max_lag, $lag );

			$due += $events;
			if ( $limit > 0 && $lag >= $limit ) {
				$late += $events;
			}
		}

		$data = array(
			'due_events'       => $due,
			'late_events'      => $late,
			'max_lag_seconds'  => $max_lag,
			'wp_cron_disabled' => defined( 'DISABLE_WP_CRON' ) && (bool) constant( 'DISABLE_WP_CRON' ),
		);

		if ( $this->fail_after > 0 && $max_lag >= $this->fail_after ) {
			return CheckResult::fail( sprintf( '%d scheduled event(s) late, the oldest by %d seconds.', $late, $max_lag ), $data );
		}
		if ( $this->warn_after > 0 && $max_lag >= $this->warn_after ) {
			return CheckResult::warn( sprintf( '%d scheduled event(s) late, the oldest by %d seconds.', $late, $max_lag ), $data );
		}

		return CheckResult::pass( '', $data );
	}

	/**
	 * Lag from which an event counts as late: the lowest enabled threshold.
	 */
	private function smallest_threshold(): int {
		$thresholds = array_filter( array( $this->warn_after, $this->fail_after ) );

		return array() === $thresholds ? 0 : min( $thresholds );
	}

	/**
	 * Number of events scheduled at one timestamp.
	 *
	 * @param array<mixed> $hooks Hook name => signature => event.
	 */
	private function count_events( array $hooks ): int {
		$count = 0;
		foreach ( $hooks as $events ) {
			$count += is_array( $events ) ? count( $events ) : 0;
		}

		return $count;
	}
}

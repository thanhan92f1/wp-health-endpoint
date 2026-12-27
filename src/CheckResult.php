<?php
/**
 * Result of a single check.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

use InvalidArgumentException;

/**
 * Immutable result of one health check.
 */
final class CheckResult {

	/**
	 * One of the Status constants.
	 *
	 * @var string
	 */
	public readonly string $status;

	/**
	 * Human readable explanation, shown only to authorized callers.
	 *
	 * @var string
	 */
	public readonly string $message;

	/**
	 * Extra observations (sizes, counts, latencies), shown only to authorized callers.
	 *
	 * @var array<string, scalar|null>
	 */
	public readonly array $data;

	/**
	 * Constructor.
	 *
	 * @param string                     $status  One of the Status constants.
	 * @param string                     $message Explanation.
	 * @param array<string, scalar|null> $data    Observations.
	 *
	 * @throws InvalidArgumentException When the status is unknown.
	 */
	public function __construct( string $status, string $message = '', array $data = array() ) {
		if ( ! Status::is_valid( $status ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not HTML output; caught and reported as JSON.
			throw new InvalidArgumentException( sprintf( 'Unknown check status "%s".', $status ) );
		}

		$this->status  = $status;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Passing result.
	 *
	 * @param string                     $message Explanation.
	 * @param array<string, scalar|null> $data    Observations.
	 */
	public static function pass( string $message = '', array $data = array() ): self {
		return new self( Status::PASS, $message, $data );
	}

	/**
	 * Warning result: degraded, but still able to serve traffic.
	 *
	 * @param string                     $message Explanation.
	 * @param array<string, scalar|null> $data    Observations.
	 */
	public static function warn( string $message, array $data = array() ): self {
		return new self( Status::WARN, $message, $data );
	}

	/**
	 * Failing result: the site should not receive traffic.
	 *
	 * @param string                     $message Explanation.
	 * @param array<string, scalar|null> $data    Observations.
	 */
	public static function fail( string $message, array $data = array() ): self {
		return new self( Status::FAIL, $message, $data );
	}

	/**
	 * Check does not apply (for example no persistent object cache configured).
	 *
	 * @param string $message Explanation.
	 */
	public static function skip( string $message ): self {
		return new self( Status::SKIP, $message );
	}

	/**
	 * Normalises whatever a custom check callback returned.
	 *
	 * Accepted: a CheckResult, a boolean (true = pass, false = fail), a status
	 * string, or an array with "status" and optional "message" and "data" keys.
	 *
	 * @param mixed $value Callback return value.
	 */
	public static function from_mixed( mixed $value ): self {
		if ( $value instanceof self ) {
			return $value;
		}
		if ( true === $value ) {
			return self::pass();
		}
		if ( false === $value ) {
			return self::fail( 'Check returned false.' );
		}
		if ( is_string( $value ) && Status::is_valid( $value ) ) {
			return new self( $value );
		}
		if ( is_array( $value ) && isset( $value['status'] ) && is_string( $value['status'] ) && Status::is_valid( $value['status'] ) ) {
			$message = isset( $value['message'] ) && is_string( $value['message'] ) ? $value['message'] : '';
			$data    = array();
			if ( isset( $value['data'] ) && is_array( $value['data'] ) ) {
				foreach ( $value['data'] as $key => $item ) {
					if ( is_scalar( $item ) || null === $item ) {
						$data[ (string) $key ] = $item;
					}
				}
			}

			return new self( $value['status'], $message, $data );
		}

		return self::fail( 'Check returned an unsupported value.' );
	}

	/**
	 * Array form used in responses and in the result cache.
	 *
	 * @param float $duration_ms How long the check took.
	 * @return array{status: string, message: string, duration_ms: float, data?: array<string, scalar|null>}
	 */
	public function to_array( float $duration_ms ): array {
		$result = array(
			'status'      => $this->status,
			'message'     => $this->message,
			'duration_ms' => round( $duration_ms, 2 ),
		);
		if ( array() !== $this->data ) {
			$result['data'] = $this->data;
		}

		return $result;
	}
}

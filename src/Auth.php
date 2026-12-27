<?php
/**
 * Token handling.
 *
 * @package WpHealthEndpoint
 */

namespace WpHealthEndpoint;

/**
 * Decides whether a request may see detailed output.
 */
final class Auth {

	/**
	 * Header carrying the token.
	 */
	public const HEADER = 'X-Health-Token';

	/**
	 * Extracts the token from the X-Health-Token header, or from an
	 * "Authorization: Bearer <token>" header.
	 *
	 * @param string|null $token_header  Value of X-Health-Token.
	 * @param string|null $authorization Value of Authorization.
	 */
	public static function token_from_headers( ?string $token_header, ?string $authorization ): string {
		$token = trim( (string) $token_header );
		if ( '' !== $token ) {
			return $token;
		}

		if ( null !== $authorization && 1 === preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $authorization, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Constant-time comparison. Never authorizes when no token is configured.
	 *
	 * @param string $provided Token sent by the client.
	 * @param string $expected Configured token.
	 */
	public static function is_valid_token( string $provided, string $expected ): bool {
		if ( '' === $expected || '' === $provided ) {
			return false;
		}

		return hash_equals( $expected, $provided );
	}
}

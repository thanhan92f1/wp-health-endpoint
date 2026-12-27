<?php
/**
 * Tiny stand-ins for the WordPress classes the plugin touches, so unit tests
 * run without WordPress. Integration tests use the real classes.
 *
 * @package WpHealthEndpoint
 */

// phpcs:ignoreFile -- Test doubles mirror WordPress class names.

class wpdb {
	/** @var string */
	public $last_error = '';

	public function suppress_errors( $suppress = true ) {
		return false;
	}

	public function get_var( $query = null, $x = 0, $y = 0 ) {
		return null;
	}
}

class WP_REST_Server {
	const READABLE = 'GET';
}

class WP_REST_Request {
	/** @var array<string, string> */
	private $headers = array();
	/** @var array<string, mixed> */
	private $params = array();

	public function __construct( $method = 'GET', $route = '' ) {
	}

	public function set_header( $key, $value ) {
		$this->headers[ strtolower( str_replace( '-', '_', $key ) ) ] = $value;
	}

	public function get_header( $key ) {
		return $this->headers[ strtolower( str_replace( '-', '_', $key ) ) ] ?? null;
	}

	public function set_param( $key, $value ) {
		$this->params[ $key ] = $value;
	}

	public function get_param( $key ) {
		return $this->params[ $key ] ?? null;
	}
}

class WP_REST_Response {
	/** @var mixed */
	public $data;
	/** @var int */
	public $status;
	/** @var array<string, string> */
	public $headers = array();

	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	public function header( $key, $value ) {
		$this->headers[ $key ] = $value;
	}

	public function get_data() {
		return $this->data;
	}

	public function get_status() {
		return $this->status;
	}

	public function get_headers() {
		return $this->headers;
	}
}

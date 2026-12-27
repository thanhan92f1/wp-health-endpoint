<?php
/**
 * Minimal PSR-4 autoloader, so the plugin needs no Composer at runtime.
 *
 * @package WpHealthEndpoint
 */

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'WpHealthEndpoint\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = __DIR__ . '/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

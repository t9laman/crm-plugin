<?php
namespace AIWP\Core;

defined( 'ABSPATH' ) || exit;

final class Autoloader {
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class ): void {
		$prefix = 'AIWP\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$class_name = array_pop( $parts );
		$base = 'AIWP\\Modules\\' === substr( $class, 0, 13 ) ? AIWP_ASSISTANT_DIR . 'modules/' : AIWP_ASSISTANT_DIR . 'includes/';
		$path = $base . implode( '/', $parts ) . '/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}

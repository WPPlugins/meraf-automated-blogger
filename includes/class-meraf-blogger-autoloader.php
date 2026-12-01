<?php
/**
 * Loads the plugin's classes on first use: MERAF_Blogger_Foo_Bar lives in
 * includes/class-meraf-blogger-foo-bar.php.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The class autoloader.
 */
final class MERAF_Blogger_Autoloader {

	/**
	 * Registers the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( [ self::class, 'load' ] );
	}

	/**
	 * Loads one of the plugin's classes, and only those.
	 *
	 * @param string $class_name The class asked for.
	 */
	public static function load( string $class_name ): void {
		if ( 'MERAF_Blogger' !== $class_name && ! str_starts_with( $class_name, 'MERAF_Blogger_' ) ) {
			return;
		}

		$file = MERAF_BLOGGER_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}

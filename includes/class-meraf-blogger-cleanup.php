<?php
/**
 * The daily clean-up: spent tokens and codes, unused registrations, old log
 * entries.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs on the daily `meraf_blogger_cleanup` event.
 */
final class MERAF_Blogger_Cleanup {

	/**
	 * Hooks the event.
	 */
	public static function init(): void {
		add_action( 'meraf_blogger_cleanup', [ self::class, 'run' ] );
	}

	/**
	 * Cleans up.
	 */
	public static function run(): void {
		MERAF_Blogger_Tokens::cleanup();
		MERAF_Blogger_Clients::cleanup();
		MERAF_Blogger_Log::cleanup();
	}
}

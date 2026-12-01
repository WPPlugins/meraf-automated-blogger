<?php
/**
 * The watch, every fifteen minutes through WP-Cron: publishes scheduled
 * articles WP-Cron missed, makes pictures due, runs the website's own
 * writer when it writes by itself, tells the owner about articles stuck
 * with problems and slots coming up empty, and sends the weekly summary.
 *
 * WP-Cron runs only when something asks for wp-cron.php: a website whose
 * pages a cache serves needs a real cron (the setup guide says so).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The quarter-hourly watch.
 */
final class MERAF_Blogger_Watch {

	/**
	 * The watch's WP-Cron interval.
	 */
	public const INTERVAL = 'meraf_blogger_quarter_hour';

	/**
	 * How long an article may keep its problems before the owner hears.
	 */
	public const STUCK_AFTER = HOUR_IN_SECONDS;

	/**
	 * Hooks the watch.
	 */
	public static function init(): void {
		add_action( 'meraf_blogger_watch', [ self::class, 'run' ] );
	}

	/**
	 * One round.
	 */
	public static function run(): void {
		update_option( 'meraf_blogger_watch_ran', time(), false );

		MERAF_Blogger_Publisher::publish_missed();
		/**
		 * Fires in each round of the watch (every 15 minutes), after missed
		 * schedules are published and before the website's own writer and
		 * proposals: an extension's due work (pictures made by AI) runs here,
		 * within the same request's budget (MERAF_Blogger_AI::request_spent()).
		 */
		do_action( 'meraf_blogger_watch_after_publish' );
		// The website's own writer and proposals (1.5.0): a step each at
		// most, after the pictures, within the same request's budget.
		MERAF_Blogger_Proposer::due();
		/**
		 * Fires in each round of the watch after proposals and before the
		 * website's own writer: an extension queues its proposals here
		 * (research again on a schedule), for the next round.
		 */
		do_action( 'meraf_blogger_watch_before_writer' );
		MERAF_Blogger_Writer::due();
		self::stuck();
		self::empty_slots();
		self::digest();
	}

	/**
	 * Articles that still need changes an hour after Claude sent them.
	 */
	private static function stuck(): void {
		$posts = get_posts(
			[
				'post_type'      => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'    => 'draft',
				'posts_per_page' => 20,
				'meta_key'       => '_meraf_blogger_state', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the plugin's own articles, every fifteen minutes.
				'meta_value'     => 'needs_changes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the same query.
				'fields'         => 'ids',
			]
		);

		foreach ( $posts as $post_id ) {
			$sent = (int) get_post_meta( (int) $post_id, '_meraf_blogger_submitted_at', true );
			if ( $sent > 0 && $sent < time() - self::STUCK_AFTER ) {
				MERAF_Blogger_Notify::stuck( (int) $post_id );
			}
		}
	}

	/**
	 * Slots within twelve hours with nothing in them.
	 */
	private static function empty_slots(): void {
		$now   = time();
		$empty = array_values(
			array_filter(
				MERAF_Blogger_Slots::window( $now ),
				static fn( $slot ) => 'open' === $slot['state'] && $slot['at'] > $now && $slot['at'] <= $now + 12 * HOUR_IN_SECONDS
			)
		);

		MERAF_Blogger_Notify::empty_slots( $empty );
	}

	/**
	 * The weekly summary, on Monday morning in the website's time zone, for
	 * owners who chose it.
	 */
	private static function digest(): void {
		if ( ! MERAF_Blogger_Settings::get( 'email_digest' ) ) {
			return;
		}

		$week = wp_date( 'o-W' );
		if ( '1' !== wp_date( 'N' ) || (int) wp_date( 'G' ) < 8 || get_option( 'meraf_blogger_digest_week' ) === $week ) {
			return;
		}

		update_option( 'meraf_blogger_digest_week', $week, false );
		MERAF_Blogger_Notify::digest();
	}
}

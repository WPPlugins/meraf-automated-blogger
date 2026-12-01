<?php
/**
 * Creates and upgrades the plugin's tables, and schedules its daily clean-up.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tables and schedules.
 */
final class MERAF_Blogger_Installer {

	/**
	 * The plugin's tables, without the site's prefix.
	 */
	public const TABLES = [ 'meraf_blogger_clients', 'meraf_blogger_grants', 'meraf_blogger_tokens', 'meraf_blogger_log', 'meraf_blogger_slots', 'meraf_blogger_keywords' ];

	/**
	 * The plugin's scheduled events.
	 */
	public const EVENTS = [ 'meraf_blogger_cleanup', 'meraf_blogger_watch' ];

	/**
	 * On activation.
	 */
	public static function activate(): void {
		self::install_tables();
		self::schedule();
	}

	/**
	 * On deactivation: the clean-up stops; data stays (uninstall.php decides).
	 */
	public static function deactivate(): void {
		foreach ( self::EVENTS as $event ) {
			wp_clear_scheduled_hook( $event );
		}
		// One-off events carry arguments, which wp_clear_scheduled_hook()
		// matches; the watch finds their work again after reactivation (a
		// picture, an article or a proposal waiting is kept with its post or
		// option).
		foreach ( [ MERAF_Blogger_Writer::EVENT, MERAF_Blogger_Proposer::EVENT ] as $event ) {
			wp_unschedule_hook( $event );
		}

		/**
		 * Fires as MERAF Automated Blogger is deactivated: an extension
		 * clears its own events (it can't run without the free plugin).
		 */
		do_action( 'meraf_blogger_deactivated' );
	}

	/**
	 * On every load: builds the tables after an update, and puts the schedule
	 * back. Websites update without reactivating, so activation alone never
	 * sees a new version.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'meraf_blogger_db_version', 0 ) < MERAF_BLOGGER_DB_VERSION ) {
			self::install_tables();
		}
		self::schedule();
	}

	/**
	 * The full name of one of the plugin's tables.
	 *
	 * @param string $name A name from TABLES.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	/**
	 * Creates or updates every table, then checks they exist before
	 * recording the version.
	 */
	public static function install_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$clients  = self::table( 'meraf_blogger_clients' );
		$grants   = self::table( 'meraf_blogger_grants' );
		$tokens   = self::table( 'meraf_blogger_tokens' );
		$log      = self::table( 'meraf_blogger_log' );
		$slots    = self::table( 'meraf_blogger_slots' );
		$keywords = self::table( 'meraf_blogger_keywords' );

		// dbDelta() wants each column on its own line and two spaces after
		// PRIMARY KEY. No column is named with a MySQL reserved word: one made
		// dbDelta() create no table at all, silently (QRSVP Support, 21 Oct 2026).
		dbDelta(
			"CREATE TABLE {$clients} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				client_id varchar(255) NOT NULL,
				kind varchar(10) NOT NULL,
				client_name varchar(200) NOT NULL DEFAULT '',
				client_uri varchar(255) NOT NULL DEFAULT '',
				redirect_uris text NOT NULL,
				created_at datetime NOT NULL,
				refreshed_at datetime NOT NULL,
				last_used_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY client_id (client_id(191))
			) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$grants} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				grant_key char(32) NOT NULL,
				client_id varchar(255) NOT NULL,
				client_name varchar(200) NOT NULL DEFAULT '',
				redirect_host varchar(255) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL,
				scope varchar(100) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				last_used_at datetime NULL,
				revoked_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY grant_key (grant_key)
			) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$tokens} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token_hash char(64) NOT NULL,
				kind varchar(10) NOT NULL,
				grant_key char(32) NOT NULL,
				client_id varchar(255) NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				resource_url varchar(255) NOT NULL DEFAULT '',
				scope varchar(100) NOT NULL DEFAULT '',
				redirect_uri text NULL,
				code_challenge varchar(128) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				used_at datetime NULL,
				revoked_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token_hash (token_hash),
				KEY grant_key (grant_key),
				KEY expires_at (expires_at)
			) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				grant_key char(32) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				event_name varchar(40) NOT NULL,
				detail text NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY created_at (created_at)
			) {$collate};"
		);

		// A row exists only for a slot something happened to: reserved, filled,
		// skipped, or planned by the owner (a topic, keyword or notes for
		// Claude). An open slot has no row; the schedule works it out.
		dbDelta(
			"CREATE TABLE {$slots} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				slot_key varchar(40) NOT NULL,
				plan_id int(10) unsigned NOT NULL,
				slot_at datetime NOT NULL,
				slot_state varchar(12) NOT NULL,
				keyword varchar(200) NOT NULL DEFAULT '',
				keyword_norm varchar(200) NOT NULL DEFAULT '',
				topic varchar(255) NOT NULL DEFAULT '',
				reader_group varchar(60) NOT NULL DEFAULT '',
				stage varchar(20) NOT NULL DEFAULT '',
				article_type varchar(30) NOT NULL DEFAULT '',
				grant_key char(32) NOT NULL DEFAULT '',
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				reason text NULL,
				owner_topic varchar(255) NOT NULL DEFAULT '',
				owner_keyword varchar(200) NOT NULL DEFAULT '',
				owner_notes text NULL,
				reserved_at datetime NULL,
				expires_at datetime NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY slot_key (slot_key),
				KEY keyword_norm (keyword_norm(191)),
				KEY slot_at (slot_at),
				KEY post_id (post_id)
			) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$keywords} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				keyword varchar(200) NOT NULL,
				keyword_norm varchar(200) NOT NULL,
				volume int(10) unsigned NULL,
				difficulty smallint(5) unsigned NULL,
				intent varchar(20) NOT NULL DEFAULT '',
				priority tinyint(3) unsigned NOT NULL DEFAULT 0,
				plan_id int(10) unsigned NOT NULL DEFAULT 0,
				notes varchar(255) NOT NULL DEFAULT '',
				added_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY keyword_norm (keyword_norm(191))
			) {$collate};"
		);

		$missing = self::missing_tables();
		if ( [] !== $missing ) {
			update_option( 'meraf_blogger_db_error', implode( ', ', $missing ), false );
			return;
		}

		delete_option( 'meraf_blogger_db_error' );
		update_option( 'meraf_blogger_db_version', MERAF_BLOGGER_DB_VERSION, false );
	}

	/**
	 * The tables that should exist and don't.
	 *
	 * @return list<string>
	 */
	public static function missing_tables(): array {
		global $wpdb;

		$missing = [];
		foreach ( self::TABLES as $name ) {
			$table = self::table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checking the plugin's own table exists; nothing to cache.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $table !== $found ) {
				$missing[] = $table;
			}
		}

		return $missing;
	}

	/**
	 * Schedules the daily clean-up and the quarter-hourly watch, if they
	 * aren't. The watch publishes scheduled articles WP-Cron missed, and
	 * warns about slots coming up empty.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'meraf_blogger_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'meraf_blogger_cleanup' );
		}
		if ( ! wp_next_scheduled( 'meraf_blogger_watch' ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, MERAF_Blogger_Watch::INTERVAL, 'meraf_blogger_watch' );
		}
	}

	/**
	 * Adds the watch's interval to WP-Cron's list. Hooked in the main file,
	 * so the interval exists whenever WordPress reads its schedules.
	 *
	 * @param array<string, array{interval: int, display: string}> $schedules WP-Cron's intervals.
	 * @return array<string, array{interval: int, display: string}>
	 */
	public static function cron_schedules( $schedules ): array {
		$schedules = is_array( $schedules ) ? $schedules : [];

		$schedules[ MERAF_Blogger_Watch::INTERVAL ] = [
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (MERAF Automated Blogger)', 'meraf-automated-blogger' ),
		];

		return $schedules;
	}
}

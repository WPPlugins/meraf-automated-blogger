<?php
/**
 * The activity log: each connection, each tool Claude calls and what came of
 * it, kept 90 days. Never a token, a code or anything a reader typed.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes and reads the activity log.
 */
final class MERAF_Blogger_Log {

	/**
	 * How long entries are kept.
	 */
	public const KEEP_DAYS = 90;

	/**
	 * Adds an entry.
	 *
	 * @param string               $event_name A short name, e.g. 'connected'.
	 * @param array<string, mixed> $detail     What happened, as plain values.
	 * @param int                  $post_id    The post it concerns, if any.
	 * @param string               $grant_key  The connection it concerns, if any.
	 */
	public static function add( string $event_name, array $detail = [], int $post_id = 0, string $grant_key = '' ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own log table.
		$wpdb->insert(
			MERAF_Blogger_Installer::table( 'meraf_blogger_log' ),
			[
				'created_at' => current_time( 'mysql', true ),
				'grant_key'  => substr( $grant_key, 0, 32 ),
				'user_id'    => get_current_user_id(),
				'event_name' => substr( $event_name, 0, 40 ),
				'detail'     => [] === $detail ? null : wp_json_encode( $detail ),
				'post_id'    => $post_id,
			],
			[ '%s', '%s', '%d', '%s', '%s', '%d' ]
		);
	}

	/**
	 * The newest entries.
	 *
	 * @param int $limit How many.
	 * @return list<array<string, mixed>>
	 */
	public static function recent( int $limit = 50 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own log table, read for its screen.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
				MERAF_Blogger_Installer::table( 'meraf_blogger_log' ),
				max( 1, min( 500, $limit ) )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * A page of entries, newest first, and how many there are in all (the
	 * Activity tab's pages, owner, 20 Nov 2026).
	 *
	 * @param int $page     The page, from 1.
	 * @param int $per_page Entries a page, 1 to 999.
	 * @return array{rows: list<array<string, mixed>>, total: int}
	 */
	public static function page( int $page, int $per_page ): array {
		global $wpdb;

		$table    = MERAF_Blogger_Installer::table( 'meraf_blogger_log' );
		$per_page = max( 1, min( 999, $per_page ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own log table, counted for its screen.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the same table, one page of it.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A );

		return [
			'rows'  => is_array( $rows ) ? $rows : [],
			'total' => $total,
		];
	}

	/**
	 * Deletes entries older than KEEP_DAYS.
	 */
	public static function cleanup(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own log table.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < %s',
				MERAF_Blogger_Installer::table( 'meraf_blogger_log' ),
				gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS )
			)
		);
	}
}

<?php
/**
 * What has happened to each slot: reserved, filled or skipped.
 *
 * An open slot has no row. Reserving takes a MySQL named lock for the whole
 * website, so two runs never hold one slot or one keyword, and a row's key
 * is unique besides. A reservation lasts six hours; filling is a conditional
 * UPDATE guarded by the state and the connection that reserved it.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Slot states.
 */
final class MERAF_Blogger_Slots {

	/**
	 * How long a reservation holds a slot.
	 */
	public const HOLD = 6 * HOUR_IN_SECONDS;

	/**
	 * What counts as one run when limiting how much one run writes: the
	 * reservations one connection made in this many seconds.
	 */
	public const RUN_WINDOW = 4 * HOUR_IN_SECONDS;

	/**
	 * Hooks what frees a slot.
	 */
	public static function init(): void {
		add_action( 'wp_trash_post', [ self::class, 'post_gone' ] );
		add_action( 'before_delete_post', [ self::class, 'post_gone' ] );
	}

	/**
	 * The rows for some slots.
	 *
	 * @param list<string> $keys Slot keys.
	 * @return array<string, array<string, mixed>> Key => row.
	 */
	public static function rows( array $keys ): array {
		global $wpdb;

		$keys = array_values( array_unique( array_filter( array_map( 'strval', $keys ) ) ) );
		if ( [] === $keys ) {
			return [];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table; states change by the second.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE slot_key IN ( ' . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ' )', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				array_merge( [ MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ) ], $keys )
			),
			ARRAY_A
		);

		$by_key = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$by_key[ (string) $row['slot_key'] ] = $row;
		}

		return $by_key;
	}

	/**
	 * One slot's row.
	 *
	 * @param string $key A slot key.
	 * @return array<string, mixed>|null
	 */
	public static function row( string $key ): ?array {
		return self::rows( [ $key ] )[ $key ] ?? null;
	}

	/**
	 * The row of the slot a post fills.
	 *
	 * @param int $post_id A post.
	 * @return array<string, mixed>|null
	 */
	public static function by_post( int $post_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT 1', MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ), $post_id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * A row's state as it stands now: a reservation past its time is open.
	 *
	 * @param array<string, mixed>|null $row A row.
	 */
	public static function state( ?array $row ): string {
		if ( null === $row || 'planned' === $row['slot_state'] ) {
			return 'open'; // A slot the owner planned is open for Claude.
		}
		if ( 'reserved' === $row['slot_state'] && ( null === $row['expires_at'] || strtotime( $row['expires_at'] . ' UTC' ) <= time() ) ) {
			return 'open';
		}

		return (string) $row['slot_state'];
	}

	/**
	 * What the owner asked of a slot (a topic, a focus keyword, notes), or
	 * null.
	 *
	 * @param array<string, mixed>|null $row A row.
	 * @return array{topic: string, focus_keyword: string, notes: string}|null
	 */
	public static function owner_plan( ?array $row ): ?array {
		if ( null === $row ) {
			return null;
		}

		$plan = [
			'topic'         => (string) ( $row['owner_topic'] ?? '' ),
			'focus_keyword' => (string) ( $row['owner_keyword'] ?? '' ),
			'notes'         => (string) ( $row['owner_notes'] ?? '' ),
		];

		return '' === implode( '', $plan ) ? null : $plan;
	}

	/**
	 * Every plan's slots from now to the end of its write-ahead window, with
	 * their state: what the brief and the Dashboard show.
	 *
	 * @param int|null $now The moment (tests).
	 * @return list<array<string, mixed>> Sorted by time.
	 */
	public static function window( ?int $now = null ): array {
		$now   = $now ?? time();
		$slots = [];
		foreach ( MERAF_Blogger_Plans::enabled() as $plan ) {
			$to = $now + (int) $plan['write_ahead'] * DAY_IN_SECONDS;
			foreach ( MERAF_Blogger_Schedule::slots( $plan, $now, $to ) as $slot ) {
				$slots[ $slot['key'] ] = $slot;
			}
		}

		$rows = self::rows( array_keys( $slots ) );
		foreach ( $slots as $key => $slot ) {
			$slots[ $key ]['row']   = $rows[ $key ] ?? null;
			$slots[ $key ]['state'] = self::state( $rows[ $key ] ?? null );
		}

		$slots = array_values( $slots );
		usort( $slots, static fn( $a, $b ) => $a['at'] <=> $b['at'] ?: strcmp( $a['key'], $b['key'] ) );

		return $slots;
	}

	/**
	 * Every slot between two moments, for the calendar. What's to come is
	 * the schedule of the plans that are on, with its rows; what has passed
	 * is the rows alone (an article, a skip), as a past slot nobody wrote
	 * for leaves no record and a plan's times may have changed since. A
	 * filled slot sits at its article's date, which the owner may have moved
	 * in the editor; a slot whose article is gone isn't shown.
	 *
	 * @param int      $from    The first moment.
	 * @param int      $to      The moment after the last.
	 * @param int|null $now     The moment (tests).
	 * @param int      $plan_id One plan's slots only, or 0 for every plan's.
	 * @return list<array<string, mixed>> Each slot as the schedule makes it, with its row, state and post; publish_at is when it goes, or went, live.
	 */
	public static function between( int $from, int $to, ?int $now = null, int $plan_id = 0 ): array {
		global $wpdb;

		$now   = $now ?? time();
		$slots = [];
		if ( $to > $now ) {
			foreach ( MERAF_Blogger_Plans::enabled() as $plan ) {
				if ( $plan_id > 0 && (int) $plan['id'] !== $plan_id ) {
					continue;
				}
				foreach ( MERAF_Blogger_Schedule::slots( $plan, max( $from, $now ), $to, 1000 ) as $slot ) {
					$slots[ $slot['key'] ] = $slot;
				}
			}
		}

		// The rows of the range (an hour wider, for slots' few minutes' variation), and of articles dated in it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table, joined to its articles; states change by the second.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.* FROM %i AS s LEFT JOIN %i AS p ON p.ID = s.post_id WHERE ( %d = 0 OR s.plan_id = %d ) AND ( ( s.slot_at >= %s AND s.slot_at < %s ) OR ( s.post_id > 0 AND p.post_date_gmt >= %s AND p.post_date_gmt < %s ) )',
				self::table(),
				$wpdb->posts,
				$plan_id,
				$plan_id,
				gmdate( 'Y-m-d H:i:s', $from - HOUR_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $to + HOUR_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $from ),
				gmdate( 'Y-m-d H:i:s', $to )
			),
			ARRAY_A
		);

		$rows = [];
		foreach ( is_array( $found ) ? $found : [] as $row ) {
			$key          = (string) $row['slot_key'];
			$rows[ $key ] = $row;
			if ( ! isset( $slots[ $key ] ) ) {
				$at             = (int) strtotime( $row['slot_at'] . ' UTC' );
				$slots[ $key ]  = MERAF_Blogger_Schedule::from_key( $key ) ?? [
					'key'        => $key,
					'plan_id'    => (int) $row['plan_id'],
					'date'       => wp_date( 'Y-m-d', $at ),
					'time'       => wp_date( 'H:i', $at ),
					'at'         => $at,
					'publish_at' => $at,
				];
			}
		}

		$shown = [];
		foreach ( $slots as $key => $slot ) {
			$row   = $rows[ $key ] ?? null;
			$state = self::state( $row );
			$post  = null;
			if ( 'filled' === $state ) {
				$post = get_post( (int) $row['post_id'] );
				if ( ! $post instanceof WP_Post || 'trash' === $post->post_status ) {
					continue;
				}
				if ( in_array( $post->post_status, [ 'publish', 'future' ], true ) ) {
					$slot['publish_at'] = (int) strtotime( $post->post_date_gmt . ' UTC' );
				}
			}
			// Passed with nothing in it: nothing happened, and nothing will.
			if ( 'open' === $state && (int) $slot['at'] < $now ) {
				continue;
			}
			if ( (int) $slot['publish_at'] < $from || (int) $slot['publish_at'] >= $to ) {
				continue;
			}
			$shown[] = $slot + [
				'row'   => $row,
				'state' => $state,
				'post'  => $post,
			];
		}

		usort( $shown, static fn( $a, $b ) => $a['publish_at'] <=> $b['publish_at'] ?: strcmp( $a['key'], $b['key'] ) );

		return $shown;
	}

	/**
	 * The owner adds a one-off slot to a plan that's on, from the calendar.
	 *
	 * @param int    $plan_id The plan.
	 * @param string $date    The day, Y-m-d.
	 * @param string $time    The time, H:i.
	 * @return string|WP_Error The new slot's key.
	 */
	public static function add_one_off( int $plan_id, string $date, string $time ) {
		$plan = MERAF_Blogger_Plans::get( $plan_id );
		if ( null === $plan || empty( $plan['enabled'] ) ) {
			return new WP_Error( 'meraf_blogger_no_plan', __( 'Choose a plan that’s switched on.', 'meraf-automated-blogger' ) );
		}

		$date   = MERAF_Blogger_Plans::clean_date( $date );
		$moment = '' === $date || 1 !== preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? false : DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
		if ( false === $moment ) {
			return new WP_Error( 'meraf_blogger_bad_time', __( 'Choose a date and a time.', 'meraf-automated-blogger' ) );
		}
		if ( $moment->getTimestamp() < time() + MERAF_Blogger_Schedule::MIN_LEAD ) {
			return new WP_Error( 'meraf_blogger_too_soon', __( 'Choose a moment at least an hour from now.', 'meraf-automated-blogger' ) );
		}

		$key = MERAF_Blogger_Schedule::key( $plan_id, $date, $time );
		if ( null !== MERAF_Blogger_Schedule::from_key( $key ) ) {
			return new WP_Error( 'meraf_blogger_slot_exists', __( 'That plan already has a slot at that moment. If you skipped it, open it again instead.', 'meraf-automated-blogger' ) );
		}
		if ( ! MERAF_Blogger_Plans::add_extra( $plan_id, $date, $time ) ) {
			return new WP_Error( 'meraf_blogger_add_failed', __( 'The slot couldn’t be added to the plan.', 'meraf-automated-blogger' ) );
		}

		MERAF_Blogger_Log::add( 'slot_added', [ 'slot' => $key ] );

		return $key;
	}

	/**
	 * Reserves a slot for one keyword.
	 *
	 * @param string               $key       A slot key.
	 * @param array<string, mixed> $choice    keyword, topic, reader_group, stage, article_type (cleaned).
	 * @param string               $grant_key The connection reserving it.
	 * @return array<string, mixed>|WP_Error The row.
	 */
	public static function reserve( string $key, array $choice, string $grant_key ) {
		global $wpdb;

		$slot = MERAF_Blogger_Schedule::from_key( $key );
		if ( null === $slot ) {
			return new WP_Error( 'meraf_blogger_no_slot', 'There is no such slot: its plan is off, deleted, or no longer publishes at that time. Call get-brief for the open slots.' );
		}

		$plan = MERAF_Blogger_Plans::get( $slot['plan_id'] );
		$now  = time();
		if ( $slot['at'] < $now + MERAF_Blogger_Schedule::MIN_LEAD ) {
			return new WP_Error( 'meraf_blogger_slot_too_soon', 'That slot is less than an hour away, too soon to schedule an article. Call get-brief for the open slots.' );
		}
		if ( null === $plan || $slot['at'] > $now + (int) $plan['write_ahead'] * DAY_IN_SECONDS ) {
			return new WP_Error( 'meraf_blogger_slot_too_far', 'That slot is further ahead than this plan writes. Call get-brief for the open slots.' );
		}

		// One writer at a time (1.5.0): while the website writes by itself,
		// a Claude run still connected writes nothing, so nobody pays twice.
		if ( MERAF_Blogger_Providers::uses_api() && ! MERAF_Blogger_Writer::is_writer( $grant_key ) ) {
			return new WP_Error( 'meraf_blogger_other_writer', sprintf( 'This website\'s owner chose %s, through the website itself, to write its articles, so there is nothing for this connection to write. End the run.', MERAF_Blogger_Providers::name() ) );
		}

		$keyword = (string) ( $choice['keyword'] ?? '' );
		$norm    = MERAF_Blogger_Keywords::normalise( $keyword );
		if ( '' === $norm ) {
			return new WP_Error( 'meraf_blogger_no_keyword', 'Give the focus keyword this article targets.' );
		}

		if ( ! self::lock() ) {
			return new WP_Error( 'meraf_blogger_busy', 'Another run is reserving a slot right now. Try again in a few seconds.' );
		}

		try {
			$row   = self::row( $key );
			$state = self::state( $row );

			if ( 'filled' === $state ) {
				return new WP_Error( 'meraf_blogger_slot_filled', 'That slot already has an article. Call get-brief for the open slots.' );
			}
			if ( 'skipped' === $state ) {
				return new WP_Error( 'meraf_blogger_slot_skipped', 'That slot was skipped. Call get-brief for the open slots.' );
			}
			if ( 'reserved' === $state ) {
				if ( null !== $row && $row['grant_key'] === $grant_key && $row['keyword_norm'] === $norm ) {
					return $row; // The same run asking again: its hold stands.
				}
				return new WP_Error( 'meraf_blogger_slot_held', sprintf( 'That slot is reserved by another run until %s UTC. Choose another open slot.', (string) $row['expires_at'] ) );
			}

			$owner = self::owner_plan( $row );
			if ( null !== $owner && '' !== $owner['focus_keyword'] && MERAF_Blogger_Keywords::normalise( $owner['focus_keyword'] ) !== $norm ) {
				return new WP_Error( 'meraf_blogger_owner_keyword', sprintf( 'The owner chose the focus keyword "%s" for this slot: reserve it with that keyword.', $owner['focus_keyword'] ) );
			}

			$max   = (int) MERAF_Blogger_Settings::get( 'max_per_run' );
			$count = self::reserved_recently( $grant_key );
			if ( $count >= $max ) {
				return new WP_Error(
					'meraf_blogger_run_full',
					sprintf( 'This run has reserved %1$d slot(s), the most one run may write (the website allows %2$d per run, counted over four hours). Finish the reserved articles, then end the run: the next run continues.', $count, $max )
				);
			}

			$used = MERAF_Blogger_Keywords::used_by( $keyword, $key );
			if ( null !== $used ) {
				return new WP_Error(
					'meraf_blogger_keyword_used',
					'slot' === $used['by']
						? sprintf( 'Another run is writing for the focus keyword "%s" right now. Choose a different keyword.', $keyword )
						: sprintf(
							'The focus keyword "%1$s" already has an article: %2$s. Choose a different keyword (not a reworded one with the same search intent), or a different angle with its own keyword.',
							$keyword,
							// Another person's draft is never named (review, 27 Nov 2026).
							'' !== $used['title'] ? '"' . $used['title'] . '"' . ( '' !== $used['url'] ? ' (' . $used['url'] . ')' : ' (not yet published)' ) : 'an unpublished post on this website'
						)
				);
			}

			$values = [
				'slot_key'     => $key,
				'plan_id'      => $slot['plan_id'],
				'slot_at'      => gmdate( 'Y-m-d H:i:s', $slot['at'] ),
				'slot_state'   => 'reserved',
				'keyword'      => mb_substr( $keyword, 0, 200 ),
				'keyword_norm' => $norm,
				'topic'        => mb_substr( (string) ( $choice['topic'] ?? '' ), 0, 255 ),
				'reader_group' => substr( (string) ( $choice['reader_group'] ?? '' ), 0, 60 ),
				'stage'        => substr( (string) ( $choice['stage'] ?? '' ), 0, 20 ),
				'article_type' => substr( (string) ( $choice['article_type'] ?? '' ), 0, 30 ),
				'grant_key'    => substr( $grant_key, 0, 32 ),
				'post_id'      => 0,
				'reason'       => null,
				'reserved_at'  => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + self::HOLD ),
				'updated_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			];

			$table = MERAF_Blogger_Installer::table( 'meraf_blogger_slots' );
			if ( null === $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table, under its lock.
				$done = $wpdb->insert( $table, $values );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table, under its lock.
				$done = $wpdb->update( $table, $values, [ 'id' => (int) $row['id'] ] );
			}
			if ( false === $done ) {
				return new WP_Error( 'meraf_blogger_slot_error', 'The website couldn\'t save the reservation. Try again in a minute.' );
			}

			return self::row( $key ) ?? $values;
		} finally {
			self::unlock();
		}
	}

	/**
	 * Marks a reserved slot filled by a post: only if it's still this
	 * connection's hold for this keyword (a hold that ran out still counts,
	 * as long as nobody reserved it since).
	 *
	 * @param string $key       A slot key.
	 * @param int    $post_id   The post.
	 * @param string $grant_key The connection.
	 */
	public static function fill( string $key, int $post_id, string $grant_key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a guarded UPDATE: it changes the row only from the state it expects.
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET slot_state = %s, post_id = %d, expires_at = NULL, updated_at = %s WHERE slot_key = %s AND slot_state = %s AND grant_key = %s AND post_id = 0',
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				'filled',
				$post_id,
				current_time( 'mysql', true ),
				$key,
				'reserved',
				$grant_key
			)
		);

		return 1 === $changed;
	}

	/**
	 * Ends a connection's hold that has no article yet, as if it had run
	 * out: the website's own writer stopped (1.5.0). The row stays, so a
	 * plan the owner made for the slot stays with it; guarded by the state
	 * it expects.
	 *
	 * @param string $key       A slot key.
	 * @param string $grant_key The connection holding it.
	 */
	public static function let_go( string $key, string $grant_key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a guarded UPDATE: only this connection's hold with no article.
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET expires_at = %s, updated_at = %s WHERE slot_key = %s AND slot_state = %s AND grant_key = %s AND post_id = 0',
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				gmdate( 'Y-m-d H:i:s', time() - 1 ),
				current_time( 'mysql', true ),
				$key,
				'reserved',
				substr( $grant_key, 0, 32 )
			)
		);

		return 1 === $changed;
	}

	/**
	 * Skips a slot, with the reason. Only an open slot, or one this
	 * connection holds.
	 *
	 * @param string $key       A slot key.
	 * @param string $reason    Why.
	 * @param string $grant_key The connection.
	 * @return array<string, mixed>|WP_Error The row.
	 */
	public static function skip( string $key, string $reason, string $grant_key ) {
		global $wpdb;

		$slot = MERAF_Blogger_Schedule::from_key( $key );
		if ( null === $slot ) {
			return new WP_Error( 'meraf_blogger_no_slot', 'There is no such slot. Call get-brief for the open slots.' );
		}

		if ( ! self::lock() ) {
			return new WP_Error( 'meraf_blogger_busy', 'Another run is changing a slot right now. Try again in a few seconds.' );
		}

		try {
			$row   = self::row( $key );
			$state = self::state( $row );
			if ( 'filled' === $state || 'skipped' === $state ) {
				return new WP_Error( 'meraf_blogger_slot_done', 'That slot is already ' . $state . '.' );
			}
			if ( 'reserved' === $state && null !== $row && $row['grant_key'] !== $grant_key ) {
				return new WP_Error( 'meraf_blogger_slot_held', 'Another run holds that slot; it isn\'t yours to skip.' );
			}

			$now    = current_time( 'mysql', true );
			$values = [
				'slot_key'    => $key,
				'plan_id'     => $slot['plan_id'],
				'slot_at'     => gmdate( 'Y-m-d H:i:s', $slot['at'] ),
				'slot_state'  => 'skipped',
				'grant_key'   => substr( $grant_key, 0, 32 ),
				'reason'      => $reason,
				'expires_at'  => null,
				'updated_at'  => $now,
				'reserved_at' => null === $row ? $now : $row['reserved_at'],
			];

			$table = MERAF_Blogger_Installer::table( 'meraf_blogger_slots' );
			if ( null === $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table, under its lock.
				$wpdb->insert( $table, $values );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table, under its lock.
				$wpdb->update( $table, $values, [ 'id' => (int) $row['id'] ] );
			}

			return self::row( $key ) ?? $values;
		} finally {
			self::unlock();
		}
	}

	/**
	 * Opens a skipped slot again (the owner's choice on the Dashboard).
	 *
	 * @param string $key A slot key.
	 */
	public static function reopen( string $key ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table; only a skipped slot opens again.
		return 1 === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE slot_key = %s AND slot_state = %s', MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ), $key, 'skipped' ) );
	}

	/**
	 * The owner plans a slot: a topic, a focus keyword and notes for Claude.
	 * Kept through Claude's hold; empty values clear the plan.
	 *
	 * @param string $key     A slot key.
	 * @param string $topic   What to write about.
	 * @param string $keyword The focus keyword to use, or ''.
	 * @param string $notes   Anything else for Claude.
	 * @return true|WP_Error
	 */
	public static function plan_slot( string $key, string $topic, string $keyword, string $notes ) {
		global $wpdb;

		$slot = MERAF_Blogger_Schedule::from_key( $key );
		if ( null === $slot ) {
			return new WP_Error( 'meraf_blogger_no_slot', __( 'That slot is no longer in its plan.', 'meraf-automated-blogger' ) );
		}

		$row = self::row( $key );
		if ( null !== $row && 'filled' === $row['slot_state'] ) {
			return new WP_Error( 'meraf_blogger_slot_filled', __( 'That slot already has its article: change the article instead.', 'meraf-automated-blogger' ) );
		}
		if ( 'reserved' === self::state( $row ) ) {
			// The run already has the plan it was given; a new one would never reach it.
			return new WP_Error( 'meraf_blogger_slot_held', __( 'Claude is writing this slot’s article now: skip the slot, or change the article when it comes.', 'meraf-automated-blogger' ) );
		}

		$values = [
			'owner_topic'   => mb_substr( $topic, 0, 255 ),
			'owner_keyword' => mb_substr( $keyword, 0, 200 ),
			'owner_notes'   => '' === $notes ? null : $notes,
			'updated_at'    => current_time( 'mysql', true ),
		];
		$table  = self::table();

		if ( null === $row ) {
			if ( '' === $topic . $keyword . $notes ) {
				return true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table; the key is unique, so a run reserving the slot at the same moment wins.
			$done = $wpdb->insert(
				$table,
				$values + [
					'slot_key'   => $key,
					'plan_id'    => $slot['plan_id'],
					'slot_at'    => gmdate( 'Y-m-d H:i:s', $slot['at'] ),
					'slot_state' => 'planned',
				]
			);
			if ( 1 !== $done ) {
				return self::changed();
			}
		} elseif ( 'planned' === $row['slot_state'] && '' === $topic . $keyword . $notes ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table: an emptied plan is no plan, while it's still only a plan.
			$done = $wpdb->delete(
				$table,
				[
					'id'         => (int) $row['id'],
					'slot_state' => 'planned',
				]
			);
			if ( 1 !== $done ) {
				return self::changed();
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table: guarded by the state the slot was read in, so a hold taken meanwhile is never planned over.
			$done = $wpdb->update(
				$table,
				$values,
				[
					'id'         => (int) $row['id'],
					'slot_state' => $row['slot_state'],
					'expires_at' => $row['expires_at'],
				]
			);
			if ( 1 !== $done ) {
				// Saved twice in one second, MySQL counts no change: the plan is there all the same.
				$now = self::row( $key );
				if ( null === $now || $now['slot_state'] !== $row['slot_state'] || self::owner_plan( $now ) !== self::owner_plan( $values ) ) {
					return self::changed();
				}
			}
		}

		MERAF_Blogger_Log::add( 'slot_planned', [ 'slot' => $key ] );

		return true;
	}

	/**
	 * The owner leaves a slot empty: open, planned, or held by a run that
	 * hasn't sent its article yet (its article is then refused).
	 *
	 * @param string $key    A slot key.
	 * @param string $reason Why, for the record.
	 * @return true|WP_Error
	 */
	public static function owner_skip( string $key, string $reason ) {
		global $wpdb;

		$slot = MERAF_Blogger_Schedule::from_key( $key );
		$row  = self::row( $key );
		if ( null === $slot && null === $row ) {
			return new WP_Error( 'meraf_blogger_no_slot', __( 'That slot is no longer in its plan.', 'meraf-automated-blogger' ) );
		}
		if ( null !== $row && in_array( $row['slot_state'], [ 'filled', 'skipped' ], true ) ) {
			return new WP_Error( 'meraf_blogger_slot_done', __( 'That slot already has its article, or is skipped.', 'meraf-automated-blogger' ) );
		}

		$values = [
			'slot_state' => 'skipped',
			'reason'     => $reason,
			'expires_at' => null,
			'updated_at' => current_time( 'mysql', true ),
		];
		if ( null === $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table; the key is unique, so a run reserving the slot at the same moment wins.
			$done = $wpdb->insert(
				self::table(),
				$values + [
					'slot_key' => $key,
					'plan_id'  => $slot['plan_id'],
					'slot_at'  => gmdate( 'Y-m-d H:i:s', $slot['at'] ),
				]
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table: a guarded change from the state it expects.
			$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET slot_state = %s, reason = %s, expires_at = NULL, updated_at = %s WHERE id = %d AND slot_state IN ( %s, %s )', self::table(), 'skipped', $reason, $values['updated_at'], (int) $row['id'], 'reserved', 'planned' ) );
		}
		if ( 1 !== $done ) {
			// Claude's article came in between: the owner must see it, never "skipped".
			return self::changed();
		}

		MERAF_Blogger_Log::add( 'slot_skipped_by_owner', [ 'slot' => $key ] );

		return true;
	}

	/**
	 * The owner deletes a slot: it leaves its plan and the calendar, and
	 * nothing is written for it. A one-off slot leaves the plan's one-off
	 * slots; a slot of the plan's own days and times is skipped at that date
	 * and time alone (the day's other slots stay). Its row goes with it: the
	 * owner's plan for it, or its skip. Never a slot with its article, nor
	 * one Claude is writing (the owner stops that first, by skipping it).
	 *
	 * Under the slots' lock, which reserve() takes, so no run reserves the
	 * slot between this read and the plan's change. The row is deleted only
	 * in the state it was read in: a run whose hold ran out may still fill
	 * it (fill() takes no lock), and its article wins.
	 *
	 * @param string $key A slot key.
	 * @return true|WP_Error
	 */
	public static function owner_delete( string $key ) {
		global $wpdb;

		$parts = MERAF_Blogger_Schedule::parse_key( $key );
		if ( null === $parts ) {
			return new WP_Error( 'meraf_blogger_no_slot', __( 'That slot is no longer in its plan.', 'meraf-automated-blogger' ) );
		}
		if ( ! self::lock() ) {
			return new WP_Error( 'meraf_blogger_busy', __( 'Claude is reserving a slot right now. Try again in a few seconds.', 'meraf-automated-blogger' ) );
		}

		try {
			$row   = self::row( $key );
			$state = self::state( $row );
			if ( null === $row && null === MERAF_Blogger_Schedule::from_key( $key ) ) {
				return new WP_Error( 'meraf_blogger_no_slot', __( 'That slot is no longer in its plan.', 'meraf-automated-blogger' ) );
			}
			if ( 'filled' === $state ) {
				return new WP_Error( 'meraf_blogger_slot_filled', __( 'That slot has its article: to take it off the calendar, move the article to the bin.', 'meraf-automated-blogger' ) );
			}
			if ( 'reserved' === $state ) {
				return new WP_Error( 'meraf_blogger_slot_held', __( 'Claude is writing this slot’s article now: stop and skip it first, then delete it.', 'meraf-automated-blogger' ) );
			}

			if ( null !== $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table: a guarded delete, in the state the row was read in.
				$done = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND slot_state = %s AND post_id = 0', self::table(), (int) $row['id'], (string) $row['slot_state'] ) );
				if ( 1 !== $done ) {
					// Claude's article came in between: the owner must see it, never "deleted".
					return self::changed();
				}
			}

			if ( ! MERAF_Blogger_Plans::drop_moment( $parts['plan_id'], $parts['date'], $parts['time'] ) ) {
				return new WP_Error( 'meraf_blogger_delete_failed', __( 'The slot couldn’t be taken out of its plan.', 'meraf-automated-blogger' ) );
			}
		} finally {
			self::unlock();
		}

		MERAF_Blogger_Log::add( 'slot_deleted', [ 'slot' => $key ] );

		return true;
	}

	/**
	 * The owner moves a slot to another moment: a one-off slot is added to
	 * its plan, carrying the owner's plan for it, and the old one is
	 * skipped, saying where it went.
	 *
	 * @param string $key  A slot key.
	 * @param string $date The new Y-m-d.
	 * @param string $time The new H:i.
	 * @return string|WP_Error The new slot's key.
	 */
	public static function move( string $key, string $date, string $time ) {
		$slot = MERAF_Blogger_Schedule::from_key( $key );
		if ( null === $slot ) {
			return new WP_Error( 'meraf_blogger_no_slot', __( 'That slot is no longer in its plan.', 'meraf-automated-blogger' ) );
		}

		$date   = MERAF_Blogger_Plans::clean_date( $date );
		$moment = '' === $date ? false : DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
		if ( false === $moment || 1 !== preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return new WP_Error( 'meraf_blogger_bad_time', __( 'Choose a date and a time.', 'meraf-automated-blogger' ) );
		}
		if ( $moment->getTimestamp() < time() + MERAF_Blogger_Schedule::MIN_LEAD ) {
			return new WP_Error( 'meraf_blogger_too_soon', __( 'Choose a moment at least an hour from now.', 'meraf-automated-blogger' ) );
		}

		$new = MERAF_Blogger_Schedule::key( $slot['plan_id'], $date, $time );
		if ( $new === $key ) {
			return $key;
		}
		if ( null !== self::row( $new ) && 'open' !== self::state( self::row( $new ) ) ) {
			return new WP_Error( 'meraf_blogger_slot_taken', __( 'That moment already has a slot with an article or a hold.', 'meraf-automated-blogger' ) );
		}

		$owner = self::owner_plan( self::row( $key ) );
		$done  = self::owner_skip( $key, sprintf( 'Moved by the owner to %s.', wp_date( 'Y-m-d H:i', $moment->getTimestamp() ) ) );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( ! MERAF_Blogger_Plans::add_extra( $slot['plan_id'], $date, $time ) ) {
			return new WP_Error( 'meraf_blogger_move_failed', __( 'The new slot couldn’t be added to the plan.', 'meraf-automated-blogger' ) );
		}
		if ( null !== $owner ) {
			self::plan_slot( $new, $owner['topic'], $owner['focus_keyword'], $owner['notes'] );
		}

		MERAF_Blogger_Log::add(
			'slot_moved',
			[
				'from' => $key,
				'to'   => $new,
			]
		);

		return $new;
	}

	/**
	 * A slot that changed between the owner's page and the owner's change:
	 * a run reserved or filled it a moment before.
	 */
	private static function changed(): WP_Error {
		return new WP_Error( 'meraf_blogger_slot_changed', __( 'That slot changed a moment ago: Claude may have just reserved it or sent its article.', 'meraf-automated-blogger' ) );
	}

	/**
	 * The slots table's full name.
	 */
	private static function table(): string {
		return MERAF_Blogger_Installer::table( 'meraf_blogger_slots' );
	}

	/**
	 * A post in the bin or deleted gives its slot back, if the slot is still
	 * to come; its keyword is free again with it.
	 *
	 * @param int $post_id The post.
	 */
	public static function post_gone( $post_id ): void {
		global $wpdb;

		$row = self::by_post( (int) $post_id );
		if ( null === $row ) {
			return;
		}

		if ( strtotime( $row['slot_at'] . ' UTC' ) > time() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table.
			$wpdb->delete( MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ), [ 'id' => (int) $row['id'] ] );
			MERAF_Blogger_Log::add( 'slot_freed', [ 'slot' => (string) $row['slot_key'] ], (int) $post_id );
		}
	}

	/**
	 * A deleted plan lets go of its reservations (its filled slots keep
	 * their articles).
	 *
	 * @param int $plan_id The plan.
	 */
	public static function release_plan( int $plan_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE plan_id = %d AND slot_state <> %s', MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ), $plan_id, 'filled' ) );
	}

	/**
	 * Reservations a connection holds now and hasn't filled.
	 *
	 * @param string $grant_key The connection.
	 * @return list<array<string, mixed>>
	 */
	public static function held_by( string $grant_key ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE grant_key = %s AND slot_state = %s AND post_id = 0 AND expires_at > %s ORDER BY slot_at ASC',
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				$grant_key,
				'reserved',
				current_time( 'mysql', true )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * How many slots a connection reserved within the run window.
	 *
	 * @param string $grant_key The connection.
	 */
	public static function reserved_recently( string $grant_key ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table, counted under its lock.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE grant_key = %s AND slot_state IN ( %s, %s ) AND reserved_at > %s',
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				$grant_key,
				'reserved',
				'filled',
				gmdate( 'Y-m-d H:i:s', time() - self::RUN_WINDOW )
			)
		);
	}

	/**
	 * How often each value of a column was used by a plan's slots lately, for
	 * rotating reader groups, stages and article types.
	 *
	 * @param int    $plan_id The plan.
	 * @param string $column  reader_group, stage or article_type.
	 * @param int    $days    How far back.
	 * @return array<string, int>
	 */
	public static function recent_counts( int $plan_id, string $column, int $days = 90 ): array {
		global $wpdb;

		if ( ! in_array( $column, [ 'reader_group', 'stage', 'article_type' ], true ) ) {
			return [];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT %i AS item, COUNT(*) AS uses FROM %i WHERE plan_id = %d AND slot_state IN ( %s, %s ) AND slot_at > %s GROUP BY %i',
				$column,
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				$plan_id,
				'reserved',
				'filled',
				gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
				$column
			),
			ARRAY_A
		);

		$counts = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$counts[ (string) $row['item'] ] = (int) $row['uses'];
		}

		return $counts;
	}

	/**
	 * Takes the website's slot lock (a MySQL named lock: server-wide, so its
	 * name carries this database and prefix).
	 */
	private static function lock(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', self::lock_name() ) );
	}

	/**
	 * Lets go of the lock.
	 */
	private static function unlock(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name() ) );
	}

	/**
	 * The lock's name: at most 64 characters, unique to this website's
	 * database and table prefix.
	 */
	private static function lock_name(): string {
		global $wpdb;

		return 'meraf_blogger_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}
}

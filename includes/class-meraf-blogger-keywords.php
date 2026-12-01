<?php
/**
 * Focus keywords: the register that refuses a second article for one
 * keyword, and the owner's own keyword list (pasted, or a CSV from Ahrefs,
 * Semrush or Google's Keyword Planner).
 *
 * A keyword counts as used while a slot holds it, by an article of this
 * plugin's that isn't in the bin, or as the focus keyword an SEO plugin
 * stores for any post: two articles for one search compete with each other.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The register and the list.
 */
final class MERAF_Blogger_Keywords {

	/**
	 * The most rows one import adds.
	 */
	public const IMPORT_MAX = 5000;

	/**
	 * Search intents a row may carry.
	 */
	public const INTENTS = [ 'informational', 'commercial', 'transactional', 'navigational' ];

	/**
	 * A keyword reduced for comparing: lower case, straight quotes, no
	 * punctuation, hyphens as spaces, one space between words.
	 *
	 * @param string $keyword A keyword.
	 */
	public static function normalise( string $keyword ): string {
		$keyword = mb_strtolower( wp_strip_all_tags( $keyword ) );
		$keyword = str_replace( [ '’', '‘', '`' ], "'", $keyword );
		$keyword = (string) preg_replace( '/[^\p{L}\p{N}\'\s-]+/u', ' ', $keyword );
		$keyword = (string) preg_replace( '/[\s-]+/u', ' ', $keyword );

		return mb_substr( trim( $keyword, " '" ), 0, 200 );
	}

	/**
	 * What already uses a keyword, if anything.
	 *
	 * @param string $keyword     A keyword (any form).
	 * @param string $except_slot A slot whose own hold doesn't count.
	 * @param int    $except_post A post that doesn't count (the one being revised).
	 * @return array{by: string, post_id: int, title: string, url: string, slot: string}|null
	 */
	public static function used_by( string $keyword, string $except_slot = '', int $except_post = 0 ): ?array {
		global $wpdb;

		$norm = self::normalise( $keyword );
		if ( '' === $norm ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table; a hold changes by the second.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT slot_key, slot_state, post_id FROM %i WHERE keyword_norm = %s AND slot_key <> %s AND ( slot_state = %s OR ( slot_state = %s AND expires_at > %s ) ) ORDER BY id DESC LIMIT 1',
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				$norm,
				$except_slot,
				'filled',
				'reserved',
				current_time( 'mysql', true )
			),
			ARRAY_A
		);
		if ( is_array( $row ) ) {
			$post = (int) $row['post_id'] > 0 ? get_post( (int) $row['post_id'] ) : null;
			if ( 'reserved' === $row['slot_state'] ) {
				return [
					'by'      => 'slot',
					'post_id' => 0,
					'title'   => '',
					'url'     => '',
					'slot'    => (string) $row['slot_key'],
				];
			}
			if ( $post instanceof WP_Post && 'trash' !== $post->post_status && (int) $post->ID !== $except_post ) {
				return self::describe( $post, 'article', (string) $row['slot_key'] );
			}
		}

		// The plugin's own articles, and focus keywords SEO plugins keep in
		// post meta (Yoast SEO, Rank Math and SEOPress store a comma list).
		$lower = mb_strtolower( trim( wp_strip_all_tags( $keyword ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed lookup across post meta; nothing to cache between calls.
		$post_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID
				WHERE p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND p.ID <> %d AND (
					( m.meta_key = %s AND m.meta_value = %s )
					OR ( m.meta_key IN ( %s, %s, %s ) AND ( LOWER( m.meta_value ) = %s OR LOWER( m.meta_value ) LIKE %s ) )
				) ORDER BY p.ID DESC LIMIT 1",
				$wpdb->posts,
				$wpdb->postmeta,
				$except_post,
				'_meraf_blogger_keyword_norm',
				$norm,
				'_yoast_wpseo_focuskw',
				'rank_math_focus_keyword',
				'_seopress_analysis_target_kw',
				$lower,
				$wpdb->esc_like( $lower ) . ',%'
			)
		);
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				return self::describe( $post, 'article', '' );
			}
		}

		return null;
	}

	/**
	 * The focus keywords already used, newest first, for the brief.
	 *
	 * @param int $limit The most returned.
	 * @return list<array{keyword: string, title: string, url: string, date: string}>
	 */
	public static function used_list( int $limit = 200 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own articles' keywords, read once per brief.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, m.meta_value AS keyword FROM %i p INNER JOIN %i m ON m.post_id = p.ID
				WHERE m.meta_key = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
				ORDER BY p.post_date_gmt DESC LIMIT %d",
				$wpdb->posts,
				$wpdb->postmeta,
				'_meraf_blogger_keyword',
				max( 1, min( 1000, $limit ) )
			),
			ARRAY_A
		);

		$used = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$post = get_post( (int) $row['ID'] );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$used[] = [
				'keyword' => (string) $row['keyword'],
				'title'   => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
				'url'     => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
				'status'  => $post->post_status,
				'date'    => (string) get_post_time( 'Y-m-d', false, $post ),
			];
		}

		return $used;
	}

	/**
	 * The option holding Claude's proposed keywords.
	 */
	public const PROPOSAL = 'meraf_blogger_keyword_proposal';

	/**
	 * Claude's proposed keywords, waiting for the owner, or [].
	 *
	 * @return array<string, mixed>
	 */
	public static function proposal(): array {
		$stored = get_option( self::PROPOSAL, [] );

		return is_array( $stored ) ? $stored : [];
	}

	/**
	 * The waiting proposal's fingerprint, '' when none waits. The owner's
	 * form carries it: its ticked boxes are positions in the proposal it
	 * printed, and a newer proposal would have them pick other keywords
	 * (review, 27 Nov 2026).
	 */
	public static function seal(): string {
		$proposal = self::proposal();

		return [] !== $proposal ? md5( (string) wp_json_encode( $proposal ) ) : '';
	}

	/**
	 * The `save-keyword-ideas` ability: stores Claude's proposed keywords.
	 * Keywords already written for are left out here as well, and so are
	 * keywords already in the owner's list or deleted from it (1.6.0, the
	 * owner's request): research done again must not show the same ideas
	 * over and over, and ticking one again would overwrite its priority.
	 *
	 * @param mixed $input keywords ({keyword, intent, priority, plan, volume, difficulty, reason}), summary.
	 * @return array<string, mixed>
	 */
	public static function propose( $input ): array {
		$input   = is_array( $input ) ? $input : [];
		$used    = self::used_set();
		$listed  = self::in_list();
		$removed = self::removed();
		$plans   = [];
		foreach ( MERAF_Blogger_Plans::all() as $plan ) {
			$plans[ mb_strtolower( (string) $plan['name'] ) ] = (int) $plan['id'];
		}

		$keywords = [];
		$skipped  = [];
		$have     = [];
		$deleted  = [];
		$seen     = [];
		foreach ( array_slice( (array) ( $input['keywords'] ?? [] ), 0, 60 ) as $row ) {
			$row     = is_array( $row ) ? $row : [ 'keyword' => $row ];
			$keyword = MERAF_Blogger_Settings::text( $row['keyword'] ?? '', 200 );
			$norm    = self::normalise( $keyword );
			if ( '' === $norm || isset( $seen[ $norm ] ) ) {
				continue;
			}
			$seen[ $norm ] = true;
			if ( isset( $used[ $norm ] ) ) {
				$skipped[] = $keyword;
				continue;
			}
			if ( isset( $listed[ $norm ] ) ) {
				$have[] = $keyword;
				continue;
			}
			if ( isset( $removed[ $norm ] ) ) {
				$deleted[] = $keyword;
				continue;
			}
			$plan       = mb_strtolower( MERAF_Blogger_Settings::text( $row['plan'] ?? '', 80 ) );
			$keywords[] = [
				'keyword'    => $keyword,
				'intent'     => MERAF_Blogger_Settings::one_of( $row['intent'] ?? '', self::INTENTS, '' ),
				'priority'   => max( 0, min( 5, (int) ( $row['priority'] ?? 0 ) ) ),
				'plan_id'    => $plans[ $plan ] ?? 0,
				'volume'     => isset( $row['volume'] ) && is_numeric( $row['volume'] ) ? max( 0, (int) $row['volume'] ) : null,
				'difficulty' => isset( $row['difficulty'] ) && is_numeric( $row['difficulty'] ) ? max( 0, min( 100, (int) $row['difficulty'] ) ) : null,
				'reason'     => MERAF_Blogger_Settings::text( $row['reason'] ?? '', 255 ),
			];
		}

		update_option(
			self::PROPOSAL,
			[
				'keywords' => $keywords,
				'summary'  => MERAF_Blogger_Settings::textarea( $input['summary'] ?? '', 3000 ),
				'at'       => time(),
				'by'       => MERAF_Blogger_Auth::client_name(),
			],
			false
		);
		MERAF_Blogger_Log::add( 'tool_save_keyword_ideas', [ 'keywords' => count( $keywords ) ], 0, MERAF_Blogger_Auth::grant_key() );

		return MERAF_Blogger_Profile::saved(
			[
				'saved'            => true,
				'status'           => 'waiting_for_owner',
				'proposed'         => count( $keywords ),
				'already_written'  => $skipped,
				'already_in_list'  => $have,
				'deleted_by_owner' => $deleted,
				'message'          => 'Saved as a proposal in the plugin\'s Keywords tab, where the owner ticks the keywords to add to their list. Keywords already in the list, or that the owner deleted from it, were left out. Tell the person you are talking to where to find it.',
				'review'           => MERAF_Blogger::screen_url( [ 'tab' => 'keywords' ] ) . '#mb-keyword-proposal',
			],
			'keywords'
		);
	}

	/**
	 * Adds the ticked proposed keywords to the list, then clears the
	 * proposal.
	 *
	 * @param list<int> $indexes Positions in the proposal.
	 * @param string    $note    Words before each keyword's reason in its notes ("Added by scheduled research…").
	 * @return int How many were added or updated.
	 */
	public static function accept_proposal( array $indexes, string $note = '' ): int {
		$proposal = self::proposal();
		$added    = 0;
		foreach ( (array) ( $proposal['keywords'] ?? [] ) as $index => $row ) {
			if ( in_array( (int) $index, $indexes, true ) && 'skipped' !== self::upsert(
				[
					'keyword'    => $row['keyword'],
					'volume'     => $row['volume'],
					'difficulty' => $row['difficulty'],
					'intent'     => $row['intent'],
					'priority'   => $row['priority'],
					'plan_id'    => $row['plan_id'],
					'notes'      => trim( $note . ' ' . (string) $row['reason'] ),
				]
			) ) {
				++$added;
			}
		}

		delete_option( self::PROPOSAL );
		MERAF_Blogger_Log::add( 'keywords_accepted', [ 'keywords' => $added ] );

		return $added;
	}

	/**
	 * The option remembering keywords the owner deleted from the list one by
	 * one (1.6.0): scheduled research saving by itself never adds them back.
	 */
	public const REMOVED = 'meraf_blogger_keywords_removed';

	/**
	 * Every normalised keyword in the owner's list.
	 *
	 * @return array<string, true>
	 */
	public static function in_list(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		$norms = $wpdb->get_col( $wpdb->prepare( 'SELECT keyword_norm FROM %i', MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' ) ) );

		return array_fill_keys( array_map( 'strval', is_array( $norms ) ? $norms : [] ), true );
	}

	/**
	 * The keywords in the owner's list, as written, oldest first: what
	 * research done again compares its findings with (1.6.0).
	 *
	 * @param int $limit The most returned.
	 * @return list<string>
	 */
	public static function listed( int $limit = 1000 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		$keywords = $wpdb->get_col( $wpdb->prepare( 'SELECT keyword FROM %i ORDER BY id ASC LIMIT %d', MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' ), max( 1, $limit ) ) );

		return array_values( array_map( 'strval', is_array( $keywords ) ? $keywords : [] ) );
	}

	/**
	 * Normalised keywords the owner deleted one by one.
	 *
	 * @return array<string, true>
	 */
	public static function removed(): array {
		$removed = get_option( self::REMOVED, [] );

		return array_fill_keys( array_map( 'strval', is_array( $removed ) ? $removed : [] ), true );
	}

	/**
	 * Every normalised keyword in use (for filtering the list's ideas).
	 *
	 * @return array<string, true>
	 */
	public static function used_set(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own register, read once per call.
		$norms = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT m.meta_value FROM %i p INNER JOIN %i m ON m.post_id = p.ID WHERE m.meta_key = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )",
				$wpdb->posts,
				$wpdb->postmeta,
				'_meraf_blogger_keyword_norm'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table.
		$held = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT keyword_norm FROM %i WHERE slot_state = %s AND expires_at > %s',
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				'reserved',
				current_time( 'mysql', true )
			)
		);

		$set = [];
		foreach ( array_merge( is_array( $norms ) ? $norms : [], is_array( $held ) ? $held : [] ) as $norm ) {
			$set[ (string) $norm ] = true;
		}

		return $set;
	}

	/**
	 * Unused keywords from the owner's list: highest priority first, then the
	 * most searched, then the easiest.
	 *
	 * @param int    $limit   The most returned.
	 * @param int    $plan_id Only those for this plan (and any plan); 0 for all.
	 * @param string $search  Words the keyword must contain.
	 * @return list<array<string, mixed>>
	 */
	public static function ideas( int $limit = 30, int $plan_id = 0, string $search = '' ): array {
		global $wpdb;

		$search = self::normalise( $search );

		// One literal query: a filter that's off compares with its own empty value.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %d = 0 OR plan_id IN ( 0, %d ) ) AND ( %s = '' OR keyword_norm LIKE %s ) ORDER BY priority DESC, volume IS NULL, volume DESC, difficulty IS NULL, difficulty ASC, id ASC LIMIT %d",
				MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' ),
				$plan_id,
				$plan_id,
				$search,
				'%' . $wpdb->esc_like( $search ) . '%',
				500
			),
			ARRAY_A
		);

		$used  = self::used_set();
		$ideas = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			if ( isset( $used[ (string) $row['keyword_norm'] ] ) ) {
				continue;
			}
			$ideas[] = array_filter(
				[
					'keyword'    => (string) $row['keyword'],
					'volume'     => null === $row['volume'] ? null : (int) $row['volume'],
					'difficulty' => null === $row['difficulty'] ? null : (int) $row['difficulty'],
					'intent'     => (string) $row['intent'],
					'priority'   => (int) $row['priority'],
					'notes'      => (string) $row['notes'],
				],
				static fn( $value ) => null !== $value && '' !== $value && 0 !== $value
			);
			if ( count( $ideas ) >= $limit ) {
				break;
			}
		}

		return $ideas;
	}

	/**
	 * Adds or updates one keyword in the list.
	 *
	 * @param array<string, mixed> $row keyword, volume, difficulty, intent, priority, plan_id, notes.
	 * @return string 'added', 'updated' or 'skipped'.
	 */
	public static function upsert( array $row ): string {
		global $wpdb;

		$keyword = MERAF_Blogger_Settings::text( $row['keyword'] ?? '', 200 );
		$norm    = self::normalise( $keyword );
		if ( '' === $norm ) {
			return 'skipped';
		}

		$values = [
			'keyword'      => $keyword,
			'keyword_norm' => $norm,
			'volume'       => isset( $row['volume'] ) && null !== $row['volume'] ? max( 0, (int) $row['volume'] ) : null,
			'difficulty'   => isset( $row['difficulty'] ) && null !== $row['difficulty'] ? max( 0, min( 100, (int) $row['difficulty'] ) ) : null,
			'intent'       => MERAF_Blogger_Settings::one_of( $row['intent'] ?? '', self::INTENTS, '' ),
			'priority'     => max( 0, min( 5, (int) ( $row['priority'] ?? 0 ) ) ),
			'plan_id'      => max( 0, (int) ( $row['plan_id'] ?? 0 ) ),
			'notes'        => MERAF_Blogger_Settings::text( $row['notes'] ?? '', 255 ),
		];

		// Added again (an import, or ticked from a proposal): no longer removed.
		$removed = self::removed();
		if ( isset( $removed[ $norm ] ) ) {
			unset( $removed[ $norm ] );
			update_option( self::REMOVED, array_keys( $removed ), false );
		}

		$table = MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE keyword_norm = %s', $table, $norm ) );
		if ( $id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
			$wpdb->update( $table, $values, [ 'id' => $id ] );
			return 'updated';
		}

		$values['added_at'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		$wpdb->insert( $table, $values );

		return 'added';
	}

	/**
	 * Imports pasted lines or a CSV/TSV export. Reads a header row when the
	 * file has one (within its first five lines: Keyword Planner writes two
	 * lines of its own first), else takes the first column as the keyword.
	 * Keyword Planner's UTF-16 files are converted first.
	 *
	 * @param string $text    The file or pasted text.
	 * @param int    $plan_id The plan they're for, or 0 for any.
	 * @return array{added: int, updated: int, skipped: int}
	 */
	public static function import( string $text, int $plan_id = 0 ): array {
		$counts = [
			'added'   => 0,
			'updated' => 0,
			'skipped' => 0,
		];

		$text = self::to_utf8( $text );
		$rows = preg_split( '/\R/u', $text );
		$rows = array_values( array_filter( is_array( $rows ) ? $rows : [], static fn( $line ) => '' !== trim( (string) $line ) ) );
		if ( [] === $rows ) {
			return $counts;
		}

		$delimiter = self::delimiter( implode( "\n", array_slice( $rows, 0, 5 ) ) );
		$columns   = [ 'keyword' => 0 ];
		$start     = 0;
		foreach ( array_slice( $rows, 0, 5 ) as $index => $line ) {
			$found = self::header_columns( str_getcsv( (string) $line, $delimiter, '"', '' ) );
			if ( null !== $found ) {
				$columns = $found;
				$start   = $index + 1;
				break;
			}
		}

		foreach ( array_slice( $rows, $start, self::IMPORT_MAX ) as $line ) {
			$cells = str_getcsv( (string) $line, $delimiter, '"', '' );
			$row   = [
				'keyword'    => (string) ( $cells[ $columns['keyword'] ] ?? '' ),
				'volume'     => isset( $columns['volume'] ) ? self::number( (string) ( $cells[ $columns['volume'] ] ?? '' ) ) : null,
				'difficulty' => self::difficulty( isset( $columns['difficulty'] ) ? (string) ( $cells[ $columns['difficulty'] ] ?? '' ) : '' ) ?? self::difficulty( isset( $columns['competition'] ) ? (string) ( $cells[ $columns['competition'] ] ?? '' ) : '' ),
				'intent'     => isset( $columns['intent'] ) ? self::intent( (string) ( $cells[ $columns['intent'] ] ?? '' ) ) : '',
				'priority'   => isset( $columns['priority'] ) ? (int) ( $cells[ $columns['priority'] ] ?? 0 ) : 0,
				'plan_id'    => $plan_id,
			];
			++$counts[ self::upsert( $row ) ];
		}

		return $counts;
	}

	/**
	 * The list, a page at a time, for the Keywords tab.
	 *
	 * @param int    $page     The page, from 1.
	 * @param int    $per_page Rows per page.
	 * @param string $search   Words the keyword must contain.
	 * @return array{rows: list<array<string, mixed>>, total: int}
	 */
	public static function page( int $page, int $per_page, string $search = '' ): array {
		global $wpdb;

		$table  = MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' );
		$search = self::normalise( $search );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list, for its screen.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE keyword_norm LIKE %s', $table, $like ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list, for its screen.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE keyword_norm LIKE %s ORDER BY priority DESC, volume IS NULL, volume DESC, id ASC LIMIT %d OFFSET %d',
				$table,
				$like,
				$per_page,
				max( 0, ( $page - 1 ) * $per_page )
			),
			ARRAY_A
		);

		return [
			'rows'  => is_array( $rows ) ? $rows : [],
			'total' => $total,
		];
	}

	/**
	 * Deletes keywords from the list (the register is the articles; it
	 * stays).
	 *
	 * @param list<int> $ids Row ids; empty for every row.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;

		$table = MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' );
		if ( [] === $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- emptying the plugin's own keyword list, as the owner asked.
			return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
		}

		$ids = array_values( array_filter( array_map( 'intval', $ids ), static fn( $id ) => $id > 0 ) );
		if ( [] === $ids ) {
			return 0;
		}

		// Remembered, so scheduled research never adds them back by itself.
		// (Emptying the whole list isn't: that asks for a fresh start.)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		$norms = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT keyword_norm FROM %i WHERE id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				array_merge( [ $table ], $ids )
			)
		);
		if ( is_array( $norms ) && [] !== $norms ) {
			$removed = array_keys( self::removed() + array_fill_keys( array_map( 'strval', $norms ), true ) );
			update_option( self::REMOVED, array_slice( $removed, -2000 ), false );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		return (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				array_merge( [ $table ], $ids )
			)
		);
	}

	/**
	 * How many keywords the list holds.
	 */
	public static function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own keyword list.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', MERAF_Blogger_Installer::table( 'meraf_blogger_keywords' ) ) );
	}

	/**
	 * A post as the register describes it.
	 *
	 * @param WP_Post $post The post.
	 * @param string  $by   What holds the keyword.
	 * @param string  $slot Its slot, if any.
	 * @return array{by: string, post_id: int, title: string, url: string, slot: string}
	 */
	private static function describe( WP_Post $post, string $by, string $slot ): array {
		return [
			'by'      => $by,
			'post_id' => (int) $post->ID,
			// '' for another person's unpublished post (MERAF_Blogger_Research::nameable()).
			'title'   => MERAF_Blogger_Research::nameable( $post ) ? wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) : '',
			'url'     => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
			'slot'    => $slot,
		];
	}

	/**
	 * Text in UTF-8: Keyword Planner exports UTF-16 with a byte-order mark.
	 *
	 * @param string $text The file.
	 */
	private static function to_utf8( string $text ): string {
		if ( str_starts_with( $text, "\xFF\xFE" ) ) {
			return (string) mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16LE' );
		}
		if ( str_starts_with( $text, "\xFE\xFF" ) ) {
			return (string) mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16BE' );
		}
		if ( str_starts_with( $text, "\xEF\xBB\xBF" ) ) {
			return substr( $text, 3 );
		}

		return mb_check_encoding( $text, 'UTF-8' ) ? $text : (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
	}

	/**
	 * The file's column separator: tab, semicolon or comma, whichever the
	 * first lines use most.
	 *
	 * @param string $sample The first lines.
	 */
	private static function delimiter( string $sample ): string {
		$counts = [
			"\t" => substr_count( $sample, "\t" ),
			';'  => substr_count( $sample, ';' ),
			','  => substr_count( $sample, ',' ),
		];
		arsort( $counts );
		$first = (string) array_key_first( $counts );

		return $counts[ $first ] > 0 ? $first : ',';
	}

	/**
	 * The columns a header row names, or null if this row isn't a header.
	 *
	 * @param list<string|null> $cells A row's cells.
	 * @return array<string, int>|null
	 */
	private static function header_columns( array $cells ): ?array {
		$names = [
			'keyword'    => [ 'keyword', 'keywords', 'query', 'top queries', 'search term', 'term' ],
			'volume'     => [ 'volume', 'search volume', 'avg. monthly searches', 'avg monthly searches', 'monthly searches', 'impressions' ],
			'difficulty'  => [ 'difficulty', 'kd', 'keyword difficulty', 'kd %', 'competition (indexed value)' ],
			'competition' => [ 'competition' ],
			'intent'     => [ 'intent', 'intents', 'search intent' ],
			'priority'   => [ 'priority' ],
		];

		$lower = array_map( static fn( $cell ) => strtolower( trim( (string) $cell ) ), $cells );

		// Each field takes the column of its first-listed name. Keyword
		// Planner has both "Competition (indexed value)" (a number, wanted)
		// and "Competition" (Low, Medium, High: used when the number is
		// empty).
		$columns = [];
		foreach ( $names as $field => $headers ) {
			foreach ( $headers as $header ) {
				$index = array_search( $header, $lower, true );
				if ( false !== $index ) {
					$columns[ $field ] = (int) $index;
					break;
				}
			}
		}

		return isset( $columns['keyword'] ) ? $columns : null;
	}

	/**
	 * A count from an export: "1,300", "1.3K", or Keyword Planner's range
	 * "1K – 10K" (its lower bound).
	 *
	 * @param string $value A cell.
	 */
	private static function number( string $value ): ?int {
		if ( 1 !== preg_match( '/(\d[\d,.\s]*)\s*([kKmM])?/u', $value, $m ) ) {
			return null;
		}

		$digits = (string) preg_replace( '/[\s,]/', '', $m[1] );
		$number = (float) $digits;
		if ( isset( $m[2] ) && '' !== $m[2] ) {
			$number *= 'k' === strtolower( $m[2] ) ? 1000 : 1000000;
		}

		return (int) round( $number );
	}

	/**
	 * Difficulty from 0 to 100; Keyword Planner's Low, Medium and High as 20,
	 * 50 and 80.
	 *
	 * @param string $value A cell.
	 */
	private static function difficulty( string $value ): ?int {
		$word = strtolower( trim( $value ) );
		$map  = [
			'low'    => 20,
			'medium' => 50,
			'high'   => 80,
		];
		if ( isset( $map[ $word ] ) ) {
			return $map[ $word ];
		}

		$number = self::number( $value );

		return null === $number ? null : max( 0, min( 100, $number ) );
	}

	/**
	 * An intent from a word or Semrush's letters ("I", "C, T").
	 *
	 * @param string $value A cell.
	 */
	private static function intent( string $value ): string {
		$first = strtolower( substr( trim( $value ), 0, 1 ) );
		$map   = [
			'i' => 'informational',
			'c' => 'commercial',
			't' => 'transactional',
			'n' => 'navigational',
		];

		return $map[ $first ] ?? '';
	}
}

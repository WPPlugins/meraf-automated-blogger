<?php
/**
 * Content plans: each one stream of articles with its own schedule, focus,
 * categories, length and review. Stored together in one option,
 * `meraf_blogger_plans`.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, cleans and saves plans.
 */
final class MERAF_Blogger_Plans {

	/**
	 * The option's name.
	 */
	public const OPTION = 'meraf_blogger_plans';

	/**
	 * The most plans a website keeps.
	 */
	public const MAX_PLANS = 20;

	/**
	 * Where a plan's focus keywords come from, in the order Claude tries them.
	 */
	public const KEYWORD_SOURCES = [ 'search_console', 'list', 'research' ];

	/**
	 * The plans read this request.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $cache = null;

	/**
	 * Every plan, by id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, [] );
			$plans       = is_array( $stored ) && isset( $stored['plans'] ) && is_array( $stored['plans'] ) ? $stored['plans'] : [];
			self::$cache = [];
			foreach ( $plans as $id => $plan ) {
				if ( is_array( $plan ) && (int) $id > 0 ) {
					self::$cache[ (int) $id ] = array_merge( self::defaults(), $plan, [ 'id' => (int) $id ] );
				}
			}
			ksort( self::$cache );
		}

		return self::$cache;
	}

	/**
	 * The plans that are on.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function enabled(): array {
		return array_filter( self::all(), static fn( $plan ) => ! empty( $plan['enabled'] ) );
	}

	/**
	 * One plan.
	 *
	 * @param int $id A plan's id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * A new plan's values: from the website's preset where it has them.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$preset = MERAF_Blogger_Presets::current() ?? MERAF_Blogger_Presets::get( 'other' ) ?? [];
		$words  = isset( $preset['words'] ) && is_array( $preset['words'] ) ? $preset['words'] : [ 1000, 2000 ];
		$links  = isset( $preset['links'] ) && is_array( $preset['links'] ) ? $preset['links'] : [ 2, 6 ];
		$types  = isset( $preset['article_types'] ) && is_array( $preset['article_types'] ) ? $preset['article_types'] : [ 'how_to', 'guide', 'list' ];

		return [
			'id'              => 0,
			'name'            => __( 'Articles', 'meraf-automated-blogger' ),
			'enabled'         => false,
			'frequency'       => 'weekly',
			'times'           => [ '09:00' ],
			'days'            => [ 2 ],
			'month_mode'      => 'dates',
			'month_dates'     => [ '1' ],
			'month_weekdays'  => [ '1:1' ],
			'start'           => '',
			'end'             => '',
			'skip'            => [],
			'extra'           => [],
			'jitter'          => 0,
			'write_ahead'     => 3,
			'seeds'           => '',
			'keyword_sources' => self::KEYWORD_SOURCES,
			'category_mode'   => 'choose',
			'categories'      => [],
			'tags_mode'       => 'existing',
			'new_tags'        => 2,
			'max_tags'        => 5,
			'post_type'       => 'post',
			'article_types'   => array_values( array_intersect( $types, array_keys( MERAF_Blogger_Presets::article_types() ) ) ),
			'min_words'       => (int) $words[0],
			'max_words'       => (int) $words[1],
			'language'        => '',
			'author_id'       => 0,
			'review_mode'     => '',
			'image_mode'      => '',
			'links_min'       => (int) $links[0],
			'links_max'       => (int) $links[1],
			'sources_min'     => (int) ( $preset['sources_min'] ?? 2 ),
			'list_sources'    => true,
			'reader_groups'   => [],
			'stages'          => array_keys( MERAF_Blogger_Presets::stages() ),
			'instructions'    => '',
		];
	}

	/**
	 * Saves a plan, new (id 0) or existing, cleaned.
	 *
	 * @param array<string, mixed> $posted The plan's values, unslashed.
	 * @param int                  $id     The plan's id, or 0 for a new one.
	 * @return array<string, mixed>|WP_Error The saved plan.
	 */
	public static function save( array $posted, int $id = 0 ) {
		$stored = get_option( self::OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];
		$plans  = isset( $stored['plans'] ) && is_array( $stored['plans'] ) ? $stored['plans'] : [];
		$next   = max( 1, (int) ( $stored['next_id'] ?? 1 ) );

		if ( 0 === $id ) {
			if ( count( $plans ) >= self::MAX_PLANS ) {
				return new WP_Error( 'meraf_blogger_plans_full', __( 'A website can have 20 plans. Delete one you no longer use first.', 'meraf-automated-blogger' ) );
			}
			$id   = $next;
			$next = $id + 1;
		} elseif ( ! isset( $plans[ $id ] ) ) {
			return new WP_Error( 'meraf_blogger_no_plan', __( 'That plan no longer exists.', 'meraf-automated-blogger' ) );
		}

		$plan = self::clean( $posted );
		// The plan's image mode stays when its form posts it back, even one
		// no part of this request offers (an extension's, while it's off).
		$was = sanitize_key( (string) ( $plans[ $id ]['image_mode'] ?? '' ) );
		if ( '' === $plan['image_mode'] && '' !== $was && isset( $posted['image_mode'] ) && $was === $posted['image_mode'] ) {
			$plan['image_mode'] = $was;
		}
		$plan['id']   = $id;
		$plans[ $id ] = $plan;

		update_option(
			self::OPTION,
			[
				'next_id' => max( $next, $id + 1 ),
				'plans'   => $plans,
			]
		);
		self::$cache = null;

		return self::get( $id ) ?? $plan;
	}

	/**
	 * Adds a one-off slot to a plan. A slot of the plan's own that the owner
	 * deleted at that moment is no longer skipped: the moment is the plan's
	 * again, listed once.
	 *
	 * @param int    $id    The plan.
	 * @param string $date  Y-m-d.
	 * @param string $time  H:i.
	 */
	public static function add_extra( int $id, string $date, string $time ): bool {
		$plan = self::get( $id );
		if ( null === $plan ) {
			return false;
		}

		$moment          = $date . ' ' . $time;
		$plan['skip']    = array_values( array_diff( (array) $plan['skip'], [ $moment ] ) );
		$plan['extra'][] = $moment;
		$saved           = self::save( $plan, $id );

		return is_array( $saved ) && in_array( $moment, $saved['extra'], true );
	}

	/**
	 * Takes one moment out of a plan, for a slot the owner deletes: a one-off
	 * slot leaves the plan's one-off slots; a slot of the plan's own days and
	 * times is skipped at that date and time alone, the day's other slots
	 * kept.
	 *
	 * @param int    $id   The plan.
	 * @param string $date Y-m-d.
	 * @param string $time H:i.
	 * @return bool Whether the plan has no slot at that moment now.
	 */
	public static function drop_moment( int $id, string $date, string $time ): bool {
		$plan = self::get( $id );
		if ( null === $plan ) {
			return true;
		}

		$moment        = $date . ' ' . $time;
		$plan['extra'] = array_values( array_diff( (array) $plan['extra'], [ $moment ] ) );
		if ( MERAF_Blogger_Schedule::own( $plan, $date, $time ) ) {
			$plan['skip'][] = $moment;
		}

		$saved = self::save( $plan, $id );

		return is_array( $saved ) && ! MERAF_Blogger_Schedule::has( $saved, $date, $time );
	}

	/**
	 * Deletes a plan. Its articles stay; its reserved slots are let go.
	 *
	 * @param int $id A plan's id.
	 */
	public static function delete( int $id ): void {
		$stored = get_option( self::OPTION, [] );
		if ( ! is_array( $stored ) || ! isset( $stored['plans'][ $id ] ) ) {
			return;
		}

		unset( $stored['plans'][ $id ] );
		update_option( self::OPTION, $stored );
		self::$cache = null;

		MERAF_Blogger_Slots::release_plan( $id );
	}

	/**
	 * Forgets this request's copy.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Cleans a plan's values.
	 *
	 * @param array<string, mixed> $posted The plan's values.
	 * @return array<string, mixed>
	 */
	public static function clean( array $posted ): array {
		$defaults = self::defaults();
		$plan     = [];

		$plan['name']    = MERAF_Blogger_Settings::text( $posted['name'] ?? '', 80 );
		$plan['name']    = '' === $plan['name'] ? $defaults['name'] : $plan['name'];
		$plan['enabled'] = ! empty( $posted['enabled'] );

		$plan['frequency'] = MERAF_Blogger_Settings::one_of( $posted['frequency'] ?? '', [ 'daily', 'weekly', 'monthly' ], 'weekly' );

		$times = [];
		foreach ( self::as_list( $posted['times'] ?? [] ) as $time ) {
			if ( 1 === preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $time ), $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
				$times[] = sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
			}
		}
		$times = array_values( array_unique( $times ) );
		sort( $times );
		$plan['times'] = [] === $times ? $defaults['times'] : array_slice( $times, 0, 12 );

		$days = array_values( array_unique( array_filter( array_map( 'intval', self::as_list( $posted['days'] ?? [] ) ), static fn( $day ) => $day >= 1 && $day <= 7 ) ) );
		sort( $days );
		$plan['days'] = [] === $days ? $defaults['days'] : $days;

		$plan['month_mode'] = MERAF_Blogger_Settings::one_of( $posted['month_mode'] ?? '', [ 'dates', 'weekdays' ], 'dates' );

		$dates = [];
		foreach ( self::as_list( $posted['month_dates'] ?? [] ) as $date ) {
			$date = strtolower( trim( (string) $date ) );
			if ( 'last' === $date || ( ctype_digit( $date ) && (int) $date >= 1 && (int) $date <= 31 ) ) {
				$dates[] = 'last' === $date ? 'last' : (string) (int) $date;
			}
		}
		$dates = array_values( array_unique( $dates ) );
		usort( $dates, static fn( $a, $b ) => ( 'last' === $a ? 32 : (int) $a ) <=> ( 'last' === $b ? 32 : (int) $b ) );
		$plan['month_dates'] = [] === $dates ? $defaults['month_dates'] : $dates;

		$weekdays = [];
		foreach ( self::as_list( $posted['month_weekdays'] ?? [] ) as $pair ) {
			if ( 1 === preg_match( '/^([1-5]):([1-7])$/', trim( (string) $pair ) ) ) {
				$weekdays[] = trim( (string) $pair );
			}
		}
		$plan['month_weekdays'] = [] === $weekdays ? $defaults['month_weekdays'] : array_values( array_unique( $weekdays ) );

		$plan['start'] = self::clean_date( (string) ( $posted['start'] ?? '' ) );
		$plan['end']   = self::clean_date( (string) ( $posted['end'] ?? '' ) );
		if ( '' !== $plan['start'] && '' !== $plan['end'] && $plan['end'] < $plan['start'] ) {
			$plan['end'] = $plan['start'];
		}

		// Skipped: a whole day ("YYYY-MM-DD"), or one of the plan's own slots
		// ("YYYY-MM-DD HH:MM", a slot the owner deleted). Found by their shape,
		// never split at spaces: as_list() would read "2026-12-25 09:00" as
		// the whole of 25 December.
		$skip  = [];
		$given = is_array( $posted['skip'] ?? null ) ? implode( "\n", array_map( 'strval', $posted['skip'] ) ) : (string) ( $posted['skip'] ?? '' );
		preg_match_all( '/(?<![\d:-])(\d{4}-\d{2}-\d{2})(?:[ T](\d{1,2}):(\d{2}))?(?![\d:-])/', $given, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			if ( '' === self::clean_date( $m[1] ) ) {
				continue;
			}
			if ( ! isset( $m[2] ) ) {
				$skip[] = $m[1];
			} elseif ( (int) $m[2] < 24 && (int) $m[3] < 60 ) {
				$skip[] = $m[1] . ' ' . sprintf( '%02d:%02d', (int) $m[2], (int) $m[3] );
			}
		}
		$skip = array_values( array_unique( $skip ) );
		sort( $skip );
		// The newest 100, as with one-off slots: a slot just deleted is never the one dropped.
		$plan['skip'] = array_slice( $skip, -100 );

		// One-off slots: "YYYY-MM-DD HH:MM", one per line (and moved slots).
		$extra = [];
		$lines = preg_split( '/[\r\n,]+/', is_array( $posted['extra'] ?? null ) ? implode( "\n", array_map( 'strval', $posted['extra'] ) ) : (string) ( $posted['extra'] ?? '' ) );
		foreach ( is_array( $lines ) ? $lines : [] as $line ) {
			if ( 1 === preg_match( '/^\s*(\d{4}-\d{2}-\d{2})[ T](\d{1,2}):(\d{2})\s*$/', $line, $m ) && '' !== self::clean_date( $m[1] ) && (int) $m[2] < 24 && (int) $m[3] < 60 ) {
				$extra[] = $m[1] . ' ' . sprintf( '%02d:%02d', (int) $m[2], (int) $m[3] );
			}
		}
		$extra = array_values( array_unique( $extra ) );
		sort( $extra );
		// The newest 50: past ones go first, so a slot just added or moved is never the one dropped.
		$plan['extra'] = array_slice( $extra, -50 );

		$plan['jitter']      = max( 0, min( 30, (int) ( $posted['jitter'] ?? 0 ) ) );
		$plan['write_ahead'] = max( 1, min( 14, (int) ( $posted['write_ahead'] ?? $defaults['write_ahead'] ) ) );

		$plan['seeds'] = MERAF_Blogger_Settings::textarea( $posted['seeds'] ?? '', 4000 );

		// Not posted at all: the defaults. Posted with none ticked: Claude's
		// own research, as a plan needs some source.
		if ( array_key_exists( 'keyword_sources', $posted ) ) {
			$sources                 = array_map( 'strval', self::as_list( $posted['keyword_sources'] ) );
			$plan['keyword_sources'] = array_values( array_intersect( self::KEYWORD_SOURCES, $sources ) );
			if ( [] === $plan['keyword_sources'] ) {
				$plan['keyword_sources'] = [ 'research' ];
			}
		} else {
			$plan['keyword_sources'] = $defaults['keyword_sources'];
		}

		$plan['post_type'] = self::clean_post_type( (string) ( $posted['post_type'] ?? 'post' ) );

		$plan['category_mode'] = MERAF_Blogger_Settings::one_of( $posted['category_mode'] ?? '', [ 'fixed', 'choose' ], 'choose' );
		$categories            = [];
		foreach ( self::as_list( $posted['categories'] ?? [] ) as $term_id ) {
			$term = get_term( (int) $term_id, 'category' );
			if ( $term instanceof WP_Term ) {
				$categories[] = (int) $term->term_id;
			}
		}
		$plan['categories'] = array_values( array_unique( $categories ) );

		$plan['tags_mode'] = MERAF_Blogger_Settings::one_of( $posted['tags_mode'] ?? '', [ 'existing', 'new' ], 'existing' );
		$plan['new_tags']  = max( 0, min( 5, (int) ( $posted['new_tags'] ?? $defaults['new_tags'] ) ) );
		$plan['max_tags']  = max( 0, min( 10, (int) ( $posted['max_tags'] ?? $defaults['max_tags'] ) ) );

		$types                 = array_map( 'strval', self::as_list( $posted['article_types'] ?? [] ) );
		$plan['article_types'] = array_values( array_intersect( array_keys( MERAF_Blogger_Presets::article_types() ), $types ) );
		if ( [] === $plan['article_types'] ) {
			$plan['article_types'] = $defaults['article_types'];
		}

		$plan['min_words'] = max( 300, min( 6000, (int) ( $posted['min_words'] ?? $defaults['min_words'] ) ) );
		$plan['max_words'] = max( $plan['min_words'] + 100, min( 8000, (int) ( $posted['max_words'] ?? $defaults['max_words'] ) ) );

		$plan['language'] = MERAF_Blogger_Settings::clean_locale( (string) ( $posted['language'] ?? '' ) );

		$author            = get_userdata( max( 0, (int) ( $posted['author_id'] ?? 0 ) ) );
		$plan['author_id'] = $author && user_can( $author, 'edit_posts' ) ? (int) $author->ID : 0;

		$plan['review_mode'] = MERAF_Blogger_Settings::one_of( $posted['review_mode'] ?? '', array_merge( [ '' ], MERAF_Blogger_Settings::REVIEW_MODES ), '' );
		$plan['image_mode']  = MERAF_Blogger_Settings::one_of( $posted['image_mode'] ?? '', array_merge( [ '' ], MERAF_Blogger_Settings::image_modes() ), '' );

		$plan['links_min']    = max( 0, min( 20, (int) ( $posted['links_min'] ?? $defaults['links_min'] ) ) );
		$plan['links_max']    = max( $plan['links_min'], min( 30, (int) ( $posted['links_max'] ?? $defaults['links_max'] ) ) );
		$plan['sources_min']  = max( 0, min( 10, (int) ( $posted['sources_min'] ?? $defaults['sources_min'] ) ) );
		$plan['list_sources'] = ! empty( $posted['list_sources'] );

		$plan['reader_groups'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', self::as_list( $posted['reader_groups'] ?? [] ) ) ) ) ) );

		$stages         = array_map( 'strval', self::as_list( $posted['stages'] ?? [] ) );
		$plan['stages'] = array_values( array_intersect( array_keys( MERAF_Blogger_Presets::stages() ), $stages ) );
		if ( [] === $plan['stages'] ) {
			$plan['stages'] = $defaults['stages'];
		}

		$plan['instructions'] = MERAF_Blogger_Settings::textarea( $posted['instructions'] ?? '', 4000 );

		return $plan;
	}

	/**
	 * The post types a plan may write: public, shown in wp-admin, and edited
	 * in the block editor (an article is blocks).
	 *
	 * @return array<string, string> Name => label.
	 */
	public static function post_types(): array {
		$types = [];
		foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $type ) {
			if ( 'attachment' === $type->name || ! $type->show_ui || ! post_type_supports( $type->name, 'editor' ) ) {
				continue;
			}
			$types[ $type->name ] = $type->labels->singular_name;
		}

		return $types;
	}

	/**
	 * A post type a plan may use, or 'post'.
	 *
	 * @param string $type A post type.
	 */
	private static function clean_post_type( string $type ): string {
		return isset( self::post_types()[ $type ] ) ? $type : 'post';
	}

	/**
	 * A Y-m-d date, or ''.
	 *
	 * @param string $date A date.
	 */
	public static function clean_date( string $date ): string {
		$date = trim( $date );
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}

		return $date;
	}

	/**
	 * A posted value as a list: an array as it is, a text split at commas and
	 * new lines.
	 *
	 * @param mixed $value A value.
	 * @return list<mixed>
	 */
	public static function as_list( $value ): array {
		if ( is_array( $value ) ) {
			return array_values( $value );
		}
		if ( ! is_scalar( $value ) ) {
			return [];
		}

		$parts = preg_split( '/[\s,]+/', (string) $value );

		return array_values( array_filter( is_array( $parts ) ? $parts : [], 'strlen' ) );
	}
}

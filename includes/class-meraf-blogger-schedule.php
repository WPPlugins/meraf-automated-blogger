<?php
/**
 * The schedule's arithmetic: which moments a plan publishes at.
 *
 * Every time is worked out in the website's time zone, day by day, so a plan
 * set for 09:00 stays at 09:00 across daylight-saving changes. A time that
 * doesn't exist on a spring-forward night (02:30) moves on by the gap, as
 * PHP's own date handling does; a repeated hour in autumn is taken the first
 * time. A slot's key keeps the time as written, so it never changes when the
 * clocks do.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Slots from plans.
 */
final class MERAF_Blogger_Schedule {

	/**
	 * How far ahead the schedule is ever read, in days.
	 */
	public const HORIZON_DAYS = 400;

	/**
	 * A slot sooner than this isn't offered: there must be time to schedule
	 * the post, and for the owner to read it in the review modes.
	 */
	public const MIN_LEAD = HOUR_IN_SECONDS;

	/**
	 * A plan's slots from one moment (included) to another (excluded).
	 *
	 * @param array<string, mixed> $plan  A plan.
	 * @param int                  $from  A Unix time.
	 * @param int                  $to    A Unix time.
	 * @param int                  $limit The most slots returned.
	 * @return list<array{key: string, plan_id: int, date: string, time: string, at: int, publish_at: int}>
	 */
	public static function slots( array $plan, int $from, int $to, int $limit = 50 ): array {
		$zone  = wp_timezone();
		$day   = ( new DateTimeImmutable( '@' . $from ) )->setTimezone( $zone )->setTime( 0, 0 );
		$last  = ( new DateTimeImmutable( '@' . $to ) )->setTimezone( $zone )->setTime( 0, 0 );
		$slots = [];
		$days  = 0;

		while ( $day <= $last && $days <= self::HORIZON_DAYS && count( $slots ) < $limit ) {
			$date  = $day->format( 'Y-m-d' );
			$times = self::runs_on( $plan, $day ) ? array_map( 'strval', (array) $plan['times'] ) : [];
			// Without the slots of the plan's own the owner deleted (skipped at that time alone).
			$times = array_filter( $times, static fn( string $time ): bool => ! in_array( $date . ' ' . $time, (array) $plan['skip'], true ) );
			// One-off slots on this day, besides the plan's own times.
			foreach ( (array) ( $plan['extra'] ?? [] ) as $extra ) {
				if ( str_starts_with( (string) $extra, $date . ' ' ) ) {
					$times[] = substr( (string) $extra, 11, 5 );
				}
			}
			$times = array_values( array_unique( $times ) );
			sort( $times );

			foreach ( $times as $time ) {
				$slot = self::make( $plan, $date, $time );
				if ( null !== $slot && $slot['at'] >= $from && $slot['at'] < $to ) {
					$slots[] = $slot;
					if ( count( $slots ) >= $limit ) {
						break;
					}
				}
			}
			$day = $day->modify( '+1 day' );
			++$days;
		}

		return $slots;
	}

	/**
	 * A plan's next slots from now.
	 *
	 * @param array<string, mixed> $plan  A plan.
	 * @param int                  $count How many.
	 * @param int|null             $now   The moment to count from (tests).
	 * @return list<array{key: string, plan_id: int, date: string, time: string, at: int, publish_at: int}>
	 */
	public static function next( array $plan, int $count = 10, ?int $now = null ): array {
		$now = $now ?? time();

		return self::slots( $plan, $now, $now + self::HORIZON_DAYS * DAY_IN_SECONDS, $count );
	}

	/**
	 * Whether a plan publishes on a day.
	 *
	 * @param array<string, mixed> $plan A plan.
	 * @param DateTimeImmutable    $day  The day, in the website's time zone.
	 */
	public static function runs_on( array $plan, DateTimeImmutable $day ): bool {
		$date = $day->format( 'Y-m-d' );

		if ( '' !== (string) $plan['start'] && $date < (string) $plan['start'] ) {
			return false;
		}
		if ( '' !== (string) $plan['end'] && $date > (string) $plan['end'] ) {
			return false;
		}
		if ( in_array( $date, (array) $plan['skip'], true ) ) {
			return false;
		}

		switch ( $plan['frequency'] ) {
			case 'daily':
				return true;

			case 'weekly':
				return in_array( (int) $day->format( 'N' ), array_map( 'intval', (array) $plan['days'] ), true );

			case 'monthly':
				$dom  = (int) $day->format( 'j' );
				$dim  = (int) $day->format( 't' );
				$wday = (int) $day->format( 'N' );

				if ( 'weekdays' === $plan['month_mode'] ) {
					foreach ( (array) $plan['month_weekdays'] as $pair ) {
						[ $n, $weekday ] = array_map( 'intval', explode( ':', (string) $pair ) + [ 0, 0 ] );
						if ( $weekday !== $wday ) {
							continue;
						}
						// 5 means the last such weekday of the month.
						if ( ( 5 === $n && $dom + 7 > $dim ) || ( $n >= 1 && $n <= 4 && (int) ceil( $dom / 7 ) === $n ) ) {
							return true;
						}
					}
					return false;
				}

				// A date a month doesn't have (the 31st in April) is skipped:
				// "last day" is the setting for month ends.
				foreach ( (array) $plan['month_dates'] as $wanted ) {
					if ( ( 'last' === $wanted && $dom === $dim ) || ( 'last' !== $wanted && (int) $wanted === $dom ) ) {
						return true;
					}
				}
				return false;
		}

		return false;
	}

	/**
	 * A slot's key: the plan, and the date and time as written.
	 *
	 * @param int    $plan_id The plan's id.
	 * @param string $date    Y-m-d.
	 * @param string $time    H:i.
	 */
	public static function key( int $plan_id, string $date, string $time ): string {
		return 'p' . $plan_id . '-' . str_replace( '-', '', $date ) . str_replace( ':', '', $time );
	}

	/**
	 * A slot from its key, if the plan still has it and is on.
	 *
	 * @param string $key A slot's key.
	 * @return array{key: string, plan_id: int, date: string, time: string, at: int, publish_at: int}|null
	 */
	public static function from_key( string $key ): ?array {
		$parts = self::parse_key( $key );
		if ( null === $parts ) {
			return null;
		}

		$plan = MERAF_Blogger_Plans::get( $parts['plan_id'] );
		$date = $parts['date'];
		$time = $parts['time'];
		if ( null === $plan || empty( $plan['enabled'] ) || '' === MERAF_Blogger_Plans::clean_date( $date ) || ! self::has( $plan, $date, $time ) ) {
			return null;
		}

		return self::make( $plan, $date, $time );
	}

	/**
	 * A slot key's plan, date and time, whether or not the plan still has
	 * that slot.
	 *
	 * @param string $key A slot's key.
	 * @return array{plan_id: int, date: string, time: string}|null
	 */
	public static function parse_key( string $key ): ?array {
		if ( 1 !== preg_match( '/^p(\d{1,9})-(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})$/', $key, $m ) ) {
			return null;
		}

		return [
			'plan_id' => (int) $m[1],
			'date'    => $m[2] . '-' . $m[3] . '-' . $m[4],
			'time'    => $m[5] . ':' . $m[6],
		];
	}

	/**
	 * Whether a plan has a slot at a moment: a one-off slot (the plan's
	 * whatever its days and times), or one of its own days and times.
	 *
	 * @param array<string, mixed> $plan A plan.
	 * @param string               $date Y-m-d.
	 * @param string               $time H:i.
	 */
	public static function has( array $plan, string $date, string $time ): bool {
		return in_array( $date . ' ' . $time, (array) ( $plan['extra'] ?? [] ), true ) || self::own( $plan, $date, $time );
	}

	/**
	 * Whether a plan's own days and times have a slot at a moment, one-off
	 * slots aside: not when the owner deleted that slot (the plan skips that
	 * date and time alone).
	 *
	 * @param array<string, mixed> $plan A plan.
	 * @param string               $date Y-m-d.
	 * @param string               $time H:i.
	 */
	public static function own( array $plan, string $date, string $time ): bool {
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );

		return false !== $day && in_array( $time, (array) $plan['times'], true ) && self::runs_on( $plan, $day ) && ! in_array( $date . ' ' . $time, (array) $plan['skip'], true );
	}

	/**
	 * How many articles a plan publishes in an average week.
	 *
	 * @param array<string, mixed> $plan A plan.
	 * @param int|null             $now  The moment to count from (tests).
	 */
	public static function per_week( array $plan, ?int $now = null ): float {
		$now = $now ?? time();

		return count( self::slots( $plan, $now, $now + 364 * DAY_IN_SECONDS, 5000 ) ) / 52;
	}

	/**
	 * A slot on a day at a time.
	 *
	 * @param array<string, mixed> $plan A plan.
	 * @param string               $date Y-m-d.
	 * @param string               $time H:i.
	 * @return array{key: string, plan_id: int, date: string, time: string, at: int, publish_at: int}|null
	 */
	private static function make( array $plan, string $date, string $time ): ?array {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
		if ( false === $moment ) {
			return null;
		}

		$key = self::key( (int) $plan['id'], $date, $time );
		$at  = $moment->getTimestamp();

		return [
			'key'        => $key,
			'plan_id'    => (int) $plan['id'],
			'date'       => $date,
			'time'       => $time,
			'at'         => $at,
			'publish_at' => $at + 60 * self::jitter( $key, (int) $plan['jitter'] ),
		];
	}

	/**
	 * A slot's variation in minutes, the same every time it's worked out.
	 *
	 * @param string $key     The slot's key.
	 * @param int    $minutes The most it may move either way.
	 */
	public static function jitter( string $key, int $minutes ): int {
		if ( $minutes <= 0 ) {
			return 0;
		}

		return (int) ( crc32( $key ) % ( 2 * $minutes + 1 ) ) - $minutes;
	}
}

<?php
/**
 * The calendars (the owner's requests, 16 Nov 2026): the Dashboard's, with
 * every plan's slots, and one in each plan's card on the Plans tab. A month
 * with each slot pinned on its day, and the chosen day's slots below it,
 * with what the owner can do to each and a one-off slot to add on that day.
 *
 * Without a script every day is a link that reloads the page at that day;
 * the script shows a day's slots in place. Each day's slots are printed
 * once, hidden until chosen. A page may hold several calendars: each has
 * its own prefix for its ids, and the address's month and day are for the
 * one its `cal` names ('' the Dashboard's, p{id} a plan's).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The calendars.
 */
final class MERAF_Blogger_Admin_Calendar {

	/**
	 * The pins a day shows before "+N".
	 */
	private const PINS = 3;

	/**
	 * How many months either side of this one the calendar goes.
	 */
	private const REACH = 24;

	/**
	 * Hooks the form that adds a slot.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_slot_add', [ self::class, 'add' ] );
	}

	/**
	 * Adds a one-off slot to a plan on the chosen day.
	 */
	public static function add(): void {
		check_admin_referer( 'meraf_blogger_slot_add' );
		MERAF_Blogger_Admin::require_capability();

		$plan_id = isset( $_POST['plan_id'] ) ? max( 0, (int) $_POST['plan_id'] ) : 0;
		$day     = isset( $_POST['date'] ) ? MERAF_Blogger_Plans::clean_date( sanitize_text_field( wp_unslash( $_POST['date'] ) ) ) : '';
		$result  = MERAF_Blogger_Slots::add_one_off(
			$plan_id,
			$day,
			isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : ''
		);

		self::back( $day, is_wp_error( $result ) ? $result : 'slot_added', isset( $_POST['back'] ) && 'plans' === $_POST['back'] ? $plan_id : 0 );
	}

	/**
	 * Back to a calendar at a day, saying what happened.
	 *
	 * @param string          $day     The day, Y-m-d, or ''.
	 * @param string|WP_Error $done    What happened: a message's key, or the error.
	 * @param int             $plan_id The plan whose calendar (on the Plans tab), or 0 for the Dashboard's.
	 */
	public static function back( string $day, $done, int $plan_id = 0 ): void {
		if ( is_wp_error( $done ) ) {
			// Its own words on the page the owner returns to: kept a minute, for this user, never in the address.
			set_transient( MERAF_Blogger_Admin::SLOT_ERROR . get_current_user_id(), $done->get_error_message(), MINUTE_IN_SECONDS );
			$done = 'slot_error';
		}

		wp_safe_redirect( self::back_url( $day, $done, $plan_id ) );
		exit;
	}

	/**
	 * Where back() goes: the calendar's tab, its month and day, and its days.
	 *
	 * @param string $day     The day, Y-m-d, or ''.
	 * @param string $done    A message's key.
	 * @param int    $plan_id The plan whose calendar, or 0 for the Dashboard's.
	 */
	public static function back_url( string $day, string $done, int $plan_id = 0 ): string {
		$key  = $plan_id > 0 ? 'p' . $plan_id : '';
		$args = [
			'tab'  => '' === $key ? 'dashboard' : 'plans',
			'done' => $done,
		];
		if ( '' !== $key ) {
			$args['cal'] = $key;
		}
		if ( '' !== $day ) {
			$args['month'] = substr( $day, 0, 7 );
			$args['day']   = $day;
		}

		return MERAF_Blogger::screen_url( $args ) . '#' . self::prefix( $key ) . ( '' === $day ? '' : '-days' );
	}

	/**
	 * The plan a slot's key belongs to.
	 *
	 * @param string $key A slot key, p{plan}-YYYYMMDDHHMM.
	 */
	public static function plan_of( string $key ): int {
		return 1 === preg_match( '/^p(\d{1,9})-/', $key, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * The kinds of slot, in the legend's order, with their names.
	 *
	 * @return array<string, string>
	 */
	public static function kinds(): array {
		return [
			'published' => __( 'Published', 'meraf-automated-blogger' ),
			'scheduled' => __( 'Scheduled', 'meraf-automated-blogger' ),
			'waiting'   => __( 'Written, not scheduled', 'meraf-automated-blogger' ),
			'writing'   => sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( '%s is writing', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
			'planned'   => __( 'Planned by you', 'meraf-automated-blogger' ),
			'open'      => __( 'Open', 'meraf-automated-blogger' ),
			'skipped'   => __( 'Skipped', 'meraf-automated-blogger' ),
		];
	}

	/**
	 * What a slot is, for its pin and its line: published, scheduled,
	 * waiting (a draft or an article awaiting approval), writing, planned,
	 * open or skipped.
	 *
	 * @param array<string, mixed> $slot A slot with its row, and its post when filled.
	 */
	public static function kind( array $slot ): string {
		$row   = $slot['row'] ?? null;
		$state = (string) ( $slot['state'] ?? MERAF_Blogger_Slots::state( $row ) );

		if ( 'filled' === $state ) {
			$post   = ( $slot['post'] ?? null ) instanceof WP_Post ? $slot['post'] : get_post( (int) ( $row['post_id'] ?? 0 ) );
			$status = $post instanceof WP_Post ? $post->post_status : '';
			if ( 'publish' === $status ) {
				return 'published';
			}
			return 'future' === $status ? 'scheduled' : 'waiting';
		}
		if ( 'reserved' === $state ) {
			return 'writing';
		}
		if ( 'skipped' === $state ) {
			return 'skipped';
		}

		return null !== MERAF_Blogger_Slots::owner_plan( $row ) ? 'planned' : 'open';
	}

	/**
	 * The Dashboard's card: every plan's slots.
	 */
	public static function print_card(): void {
		self::print_calendar( 0 );
	}

	/**
	 * A calendar: every plan's (0: the Dashboard's card), or one plan's,
	 * inside its card on the Plans tab. A plan that's off shows its articles
	 * but no slots to come, and no slot to add.
	 *
	 * @param int $plan_id The plan, or 0 for every plan.
	 */
	public static function print_calendar( int $plan_id ): void {
		$plan = $plan_id > 0 ? MERAF_Blogger_Plans::get( $plan_id ) : null;
		if ( $plan_id > 0 && null === $plan ) {
			return;
		}

		$key    = null === $plan ? '' : 'p' . $plan_id;
		$prefix = self::prefix( $key );
		$mine   = self::asked_calendar() === $key;
		$now    = time();
		$today  = wp_date( 'Y-m-d', $now );
		$month  = self::month( $mine );
		$start  = (int) get_option( 'start_of_week', 0 );
		$first  = $month->modify( '-' . ( ( (int) $month->format( 'w' ) - $start + 7 ) % 7 ) . ' days' );
		$last   = $month->modify( 'last day of this month' );
		$end    = $last->modify( '+' . ( ( ( $start + 6 ) % 7 - (int) $last->format( 'w' ) + 7 ) % 7 + 1 ) . ' days' );
		$by_day = [];
		foreach ( MERAF_Blogger_Slots::between( $first->getTimestamp(), $end->getTimestamp(), $now, $plan_id ) as $slot ) {
			$by_day[ wp_date( 'Y-m-d', (int) $slot['publish_at'] ) ][] = $slot;
		}
		$chosen = self::chosen( $mine, $month, $first, $end, $today, $by_day );
		$back   = null === $plan ? 'dashboard' : 'plans';
		$base   = [ 'tab' => $back ] + ( '' === $key ? [] : [ 'cal' => $key ] );
		$adders = null === $plan ? array_values( MERAF_Blogger_Plans::enabled() ) : ( empty( $plan['enabled'] ) ? [] : [ $plan ] );
		$named  = null === $plan && count( MERAF_Blogger_Plans::all() ) > 1;
		$title  = null === $plan ? 'h2' : 'h3';
		$within = [
			'prefix' => $prefix,
			'base'   => $base,
			'back'   => $back,
			'plan'   => $plan,
		];

		printf(
			'<div class="%1$s" id="%2$s" data-mb-cal="%3$s" data-mb-month="%4$s"><div class="mb-cal-head">',
			esc_attr( null === $plan ? 'mb-card mb-calendar' : 'mb-calendar mb-calendar-plan' ),
			esc_attr( $prefix ),
			esc_attr( $key ),
			esc_attr( $month->format( 'Y-m' ) )
		);
		printf(
			'<%1$s id="%2$s-title">%3$s</%1$s>',
			tag_escape( $title ),
			esc_attr( $prefix ),
			esc_html( wp_date( _x( 'F Y', 'the calendar’s month', 'meraf-automated-blogger' ), $month->getTimestamp() ) )
		);
		self::print_nav( $month, $base, $prefix );
		echo '</div>';

		if ( null === $plan && [] === $adders ) {
			printf(
				'<p>%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'No plan is switched on, so no slots are coming. Articles already written still show here.', 'meraf-automated-blogger' ),
				esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'plans' ] ) ),
				esc_html__( 'Open Plans', 'meraf-automated-blogger' )
			);
		}
		if ( null !== $plan && empty( $plan['enabled'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Off: %s writes nothing for this plan until you switch it on. Its articles still show here.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ) );
		}
		?>
		<table class="mb-cal" aria-labelledby="<?php echo esc_attr( $prefix ); ?>-title">
			<thead>
				<tr>
					<?php self::print_weekdays( $start ); ?>
				</tr>
			</thead>
			<tbody>
				<?php
				for ( $day = $first; $day < $end; $day = $day->modify( '+1 day' ) ) {
					if ( 0 === ( (int) $day->format( 'w' ) - $start + 7 ) % 7 ) {
						echo '<tr>';
					}
					self::print_day( $day, $month, $today, $chosen, $by_day[ $day->format( 'Y-m-d' ) ] ?? [], $within );
					if ( 6 === ( (int) $day->format( 'w' ) - $start + 7 ) % 7 ) {
						echo '</tr>';
					}
				}
				?>
			</tbody>
		</table>
		<?php self::print_legend(); ?>
		<div class="mb-days" id="<?php echo esc_attr( $prefix ); ?>-days">
			<?php
			$heading = null === $plan ? 'h3' : 'h4';
			foreach ( $by_day as $date => $slots ) {
				$date = (string) $date;
				printf(
					'<section class="mb-day" id="%1$s-day-%2$s" data-mb-day="%2$s" aria-labelledby="%1$s-day-%2$s-title"%3$s>',
					esc_attr( $prefix ),
					esc_attr( $date ),
					$date === $chosen ? '' : ' hidden'
				);
				printf(
					'<%1$s class="mb-day-title" id="%2$s-day-%3$s-title" tabindex="-1">%4$s</%1$s>',
					tag_escape( $heading ),
					esc_attr( $prefix ),
					esc_attr( $date ),
					esc_html( self::long_label( self::moment( $date ) ) )
				);
				MERAF_Blogger_Admin_Plans::print_slot_list( $slots, $named, $date, $back );
				echo '</section>';
			}
			printf(
				'<section class="mb-day mb-day-none" id="%1$s-none" aria-labelledby="%1$s-none-title"%2$s>',
				esc_attr( $prefix ),
				isset( $by_day[ $chosen ] ) ? ' hidden' : ''
			);
			printf(
				'<%1$s class="mb-day-title" id="%2$s-none-title" tabindex="-1">%3$s</%1$s>',
				tag_escape( $heading ),
				esc_attr( $prefix ),
				esc_html( self::long_label( self::moment( $chosen ) ) )
			);
			printf( '<p class="description">%s</p></section>', esc_html__( 'No slots on this day.', 'meraf-automated-blogger' ) );
			self::print_add( $adders, $chosen, $today, $within );
			?>
		</div>
		</div>
		<?php
	}

	/**
	 * The previous and next months, and back to today.
	 *
	 * @param DateTimeImmutable    $month  The month shown.
	 * @param array<string, mixed> $base   The calendar's address: its tab, and its key.
	 * @param string               $prefix Its ids' prefix.
	 */
	private static function print_nav( DateTimeImmutable $month, array $base, string $prefix ): void {
		$this_month = self::this_month();
		$before     = $month->modify( '-1 month' );
		$after      = $month->modify( '+1 month' );
		$link       = static fn( array $args ): string => MERAF_Blogger::screen_url( $base + $args ) . '#' . $prefix;
		$short      = _x( 'M', 'a month on the calendar’s buttons', 'meraf-automated-blogger' );
		?>
		<p class="mb-cal-nav">
			<?php if ( $before >= $this_month->modify( '-' . self::REACH . ' months' ) ) : ?>
				<a class="button" href="<?php echo esc_url( $link( [ 'month' => $before->format( 'Y-m' ) ] ) ); ?>"><span aria-hidden="true">&lsaquo;</span> <span class="screen-reader-text"><?php esc_html_e( 'Previous month:', 'meraf-automated-blogger' ); ?></span> <?php echo esc_html( wp_date( $short, $before->getTimestamp() ) ); ?></a>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( $link( [] ) ); ?>"><?php esc_html_e( 'Today', 'meraf-automated-blogger' ); ?></a>
			<?php if ( $after <= $this_month->modify( '+' . self::REACH . ' months' ) ) : ?>
				<a class="button" href="<?php echo esc_url( $link( [ 'month' => $after->format( 'Y-m' ) ] ) ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Next month:', 'meraf-automated-blogger' ); ?></span> <?php echo esc_html( wp_date( $short, $after->getTimestamp() ) ); ?> <span aria-hidden="true">&rsaquo;</span></a>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * The weekdays' heads, from the website's first day of the week.
	 *
	 * @param int $start WordPress's start_of_week (0 is Sunday).
	 */
	private static function print_weekdays( int $start ): void {
		global $wp_locale;

		for ( $i = 0; $i < 7; $i++ ) {
			$name = $wp_locale->get_weekday( ( $start + $i ) % 7 );
			printf(
				'<th scope="col"><abbr title="%1$s"><span class="mb-wd-abbr">%2$s</span><span class="mb-wd-initial" aria-hidden="true">%3$s</span></abbr></th>',
				esc_attr( $name ),
				esc_html( $wp_locale->get_weekday_abbrev( $name ) ),
				esc_html( $wp_locale->get_weekday_initial( $name ) )
			);
		}
	}

	/**
	 * One day: a link to its slots, its number and its pins.
	 *
	 * @param DateTimeImmutable          $day    The day, at midnight.
	 * @param DateTimeImmutable          $month  The month shown.
	 * @param string                     $today  Today, Y-m-d.
	 * @param string                     $chosen The chosen day, Y-m-d.
	 * @param list<array<string, mixed>> $slots  Its slots.
	 * @param array<string, mixed>       $within The calendar: its prefix and address.
	 */
	private static function print_day( DateTimeImmutable $day, DateTimeImmutable $month, string $today, string $chosen, array $slots, array $within ): void {
		$date    = $day->format( 'Y-m-d' );
		$label   = self::long_label( $day->getTimestamp() );
		$classes = [ 'mb-cal-day' ];
		if ( $day->format( 'Y-m' ) !== $month->format( 'Y-m' ) ) {
			$classes[] = 'mb-cal-other';
		}
		if ( $date < $today ) {
			$classes[] = 'mb-cal-past';
		}
		if ( $date === $today ) {
			$classes[] = 'mb-cal-today';
		}
		if ( $date === $chosen ) {
			$classes[] = 'mb-cal-chosen';
		}
		$url = MERAF_Blogger::screen_url(
			$within['base'] + [
				'month' => $month->format( 'Y-m' ),
				'day'   => $date,
			]
		) . '#' . $within['prefix'] . '-days';

		printf(
			'<td class="%1$s"><a class="mb-cal-link" href="%2$s" data-mb-day="%3$s" data-mb-label="%4$s" data-mb-add="%5$s" aria-label="%6$s"%7$s>',
			esc_attr( implode( ' ', $classes ) ),
			esc_url( $url ),
			esc_attr( $date ),
			esc_attr( $label ),
			/* translators: %s: a short date, such as Nov 22 */
			esc_attr( sprintf( __( 'Add a slot on %s', 'meraf-automated-blogger' ), wp_date( _x( 'M j', 'a short day on the calendar', 'meraf-automated-blogger' ), $day->getTimestamp() ) ) ),
			esc_attr( self::summary( $label, $slots, $date === $today ) ),
			$date === $today ? ' aria-current="date"' : ''
		);
		printf( '<span class="mb-cal-num">%s</span>', esc_html( wp_date( 'j', $day->getTimestamp() ) ) );

		if ( [] !== $slots ) {
			echo '<span class="mb-pins">';
			foreach ( array_slice( $slots, 0, self::PINS ) as $slot ) {
				printf(
					'<span class="mb-pin mb-kind-%1$s"><span class="mb-pin-time">%2$s</span> <span class="mb-pin-text">%3$s</span></span>',
					esc_attr( self::kind( $slot ) ),
					esc_html( wp_date( (string) get_option( 'time_format' ), (int) $slot['publish_at'] ) ),
					esc_html( self::pin_text( $slot ) )
				);
			}
			if ( count( $slots ) > self::PINS ) {
				/* translators: %d: how many more slots the day has */
				printf( '<span class="mb-pin-more">%s</span>', esc_html( sprintf( __( '+%d more', 'meraf-automated-blogger' ), count( $slots ) - self::PINS ) ) );
			}
			echo '</span>';
		}
		echo '</a></td>';
	}

	/**
	 * The colours and their names.
	 */
	private static function print_legend(): void {
		echo '<ul class="mb-cal-legend">';
		foreach ( self::kinds() as $kind => $name ) {
			printf( '<li><span class="mb-swatch mb-kind-%1$s" aria-hidden="true"></span>%2$s</li>', esc_attr( $kind ), esc_html( $name ) );
		}
		/* translators: %s: the website's time zone */
		printf( '<li class="description">%s</li>', esc_html( sprintf( __( 'Times in %s', 'meraf-automated-blogger' ), wp_timezone_string() ) ) );
		echo '</ul>';
	}

	/**
	 * "Add a slot on …": a one-off slot in a plan that's on, on the chosen
	 * day. Shown from today on; the script moves it to the day chosen. On a
	 * plan's calendar the plan is that one.
	 *
	 * @param list<array<string, mixed>> $plans  The plans a slot may be added to.
	 * @param string                     $chosen The chosen day, Y-m-d.
	 * @param string                     $today  Today, Y-m-d.
	 * @param array<string, mixed>       $within The calendar: its prefix, tab and plan.
	 */
	private static function print_add( array $plans, string $chosen, string $today, array $within ): void {
		printf(
			'<div class="mb-day-add" id="%1$s-add" data-mb-today="%2$s"%3$s>',
			esc_attr( $within['prefix'] ),
			esc_attr( $today ),
			$chosen < $today ? ' hidden' : ''
		);
		if ( [] === $plans ) {
			if ( null === $within['plan'] ) {
				printf(
					'<p class="description">%1$s <a href="%2$s">%3$s</a></p>',
					esc_html__( 'To add a slot, switch a plan on first.', 'meraf-automated-blogger' ),
					esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'plans' ] ) ),
					esc_html__( 'Open Plans', 'meraf-automated-blogger' )
				);
			} else {
				printf( '<p class="description">%s</p>', esc_html__( 'Switch this plan on to add slots to it.', 'meraf-automated-blogger' ) );
			}
			echo '</div>';
			return;
		}

		$plans  = array_values( $plans );
		$hidden = [
			'date' => $chosen,
			'back' => $within['back'],
		];
		if ( 1 === count( $plans ) ) {
			$hidden['plan_id'] = (int) $plans[0]['id'];
		}
		$times = array_values( (array) $plans[0]['times'] );
		?>
		<details class="mb-day-add-box">
			<summary class="button"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <span class="mb-day-add-label">
				<?php
				/* translators: %s: a short date, such as Nov 22 */
				echo esc_html( sprintf( __( 'Add a slot on %s', 'meraf-automated-blogger' ), wp_date( _x( 'M j', 'a short day on the calendar', 'meraf-automated-blogger' ), self::moment( $chosen ) ) ) );
				?>
			</span></summary>
			<p class="description"><?php echo esc_html( sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'A one-off slot in a plan: %s writes for it as for the plan’s own slots, with the plan’s settings.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ); ?></p>
			<?php
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot_add', $hidden );
			MERAF_Blogger_Admin_UI::table_open();
			if ( count( $plans ) > 1 ) {
				MERAF_Blogger_Admin_UI::select( 'plan_id', __( 'Plan', 'meraf-automated-blogger' ), (string) $plans[0]['id'], array_column( $plans, 'name', 'id' ) );
			}
			$time_attrs = [
				'type'  => 'time',
				'class' => '',
				'id'    => $within['prefix'] . '-add-time',
			];
			MERAF_Blogger_Admin_UI::text( 'time', __( 'Time', 'meraf-automated-blogger' ), (string) ( $times[0] ?? '09:00' ), __( 'At least an hour from now.', 'meraf-automated-blogger' ), $time_attrs );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Add the slot', 'meraf-automated-blogger' ) );
			?>
		</details>
		</div>
		<?php
	}

	/**
	 * A pin's words: the article's title, the keyword Claude chose, the
	 * owner's topic, or the slot's state.
	 *
	 * @param array<string, mixed> $slot A slot with its row and post.
	 */
	private static function pin_text( array $slot ): string {
		$row = $slot['row'] ?? null;
		switch ( self::kind( $slot ) ) {
			case 'published':
			case 'scheduled':
			case 'waiting':
				return $slot['post'] instanceof WP_Post ? get_the_title( $slot['post'] ) : '';
			case 'writing':
				return (string) ( $row['keyword'] ?? '' );
			case 'planned':
				$owner = (array) MERAF_Blogger_Slots::owner_plan( $row );
				return '' !== (string) ( $owner['topic'] ?? '' ) ? (string) $owner['topic'] : (string) ( $owner['focus_keyword'] ?? '' );
			default:
				return self::kinds()[ self::kind( $slot ) ];
		}
	}

	/**
	 * What a screen reader hears for a day: the date and its slots by kind.
	 *
	 * @param string                     $label    The day in full.
	 * @param list<array<string, mixed>> $slots    Its slots.
	 * @param bool                       $is_today Whether it's today.
	 */
	private static function summary( string $label, array $slots, bool $is_today ): string {
		$counts = [];
		foreach ( $slots as $slot ) {
			$kind            = self::kind( $slot );
			$counts[ $kind ] = ( $counts[ $kind ] ?? 0 ) + 1;
		}

		$parts = [];
		foreach ( self::kinds() as $kind => $name ) {
			if ( isset( $counts[ $kind ] ) ) {
				/* translators: 1: a kind of slot, such as Scheduled; 2: how many */
				$parts[] = sprintf( __( '%1$s: %2$d', 'meraf-automated-blogger' ), $name, $counts[ $kind ] );
			}
		}

		/* translators: 1: the day; 2: its slots, such as "Scheduled: 1, Open: 2" */
		$text = sprintf( __( '%1$s. %2$s', 'meraf-automated-blogger' ), $label, [] === $parts ? __( 'No slots.', 'meraf-automated-blogger' ) : implode( ', ', $parts ) );

		/* translators: %s: the day and its slots */
		return $is_today ? sprintf( __( 'Today, %s', 'meraf-automated-blogger' ), $text ) : $text;
	}

	/**
	 * A calendar's ids' prefix: mb-cal for the Dashboard's, mb-cal-p{id}
	 * for a plan's.
	 *
	 * @param string $key '' or p{id}.
	 */
	private static function prefix( string $key ): string {
		return '' === $key ? 'mb-cal' : 'mb-cal-' . $key;
	}

	/**
	 * The calendar the address's month and day are for: '' (the
	 * Dashboard's) or p{id}.
	 */
	private static function asked_calendar(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which calendar to show at a month and day; nothing is changed.
		return isset( $_GET['cal'] ) ? sanitize_key( wp_unslash( $_GET['cal'] ) ) : '';
	}

	/**
	 * The month to show: ?month=YYYY-MM when the address is for this
	 * calendar, within REACH months; else this month.
	 *
	 * @param bool $mine Whether the address's month is this calendar's.
	 * @return DateTimeImmutable Its first day, at midnight in the website's time zone.
	 */
	private static function month( bool $mine ): DateTimeImmutable {
		$this_month = self::this_month();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which month to show; nothing is changed.
		$asked = $mine && isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
		if ( 1 !== preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $asked ) ) {
			return $this_month;
		}

		$month = DateTimeImmutable::createFromFormat( '!Y-m-d', $asked . '-01', wp_timezone() );
		if ( false === $month || $month < $this_month->modify( '-' . self::REACH . ' months' ) || $month > $this_month->modify( '+' . self::REACH . ' months' ) ) {
			return $this_month;
		}

		return $month;
	}

	/**
	 * This month's first day, at midnight in the website's time zone.
	 */
	private static function this_month(): DateTimeImmutable {
		return ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'first day of this month' )->setTime( 0, 0 );
	}

	/**
	 * The day to show: ?day= when the address is for this calendar and the
	 * day is on its page, else today in this month, else the month's first
	 * day with slots, else its first day.
	 *
	 * @param bool                                      $mine   Whether the address's day is this calendar's.
	 * @param DateTimeImmutable                         $month  The month shown.
	 * @param DateTimeImmutable                         $first  The page's first day.
	 * @param DateTimeImmutable                         $end    The day after its last.
	 * @param string                                    $today  Today, Y-m-d.
	 * @param array<string, list<array<string, mixed>>> $by_day The slots, by day, in time order.
	 */
	private static function chosen( bool $mine, DateTimeImmutable $month, DateTimeImmutable $first, DateTimeImmutable $end, string $today, array $by_day ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which day to show; nothing is changed.
		$asked = $mine && isset( $_GET['day'] ) ? MERAF_Blogger_Plans::clean_date( sanitize_text_field( wp_unslash( $_GET['day'] ) ) ) : '';
		if ( '' !== $asked && $asked >= $first->format( 'Y-m-d' ) && $asked < $end->format( 'Y-m-d' ) ) {
			return $asked;
		}

		$ym = $month->format( 'Y-m' );
		if ( str_starts_with( $today, $ym ) ) {
			return $today;
		}
		foreach ( array_keys( $by_day ) as $day ) {
			if ( str_starts_with( (string) $day, $ym ) ) {
				return (string) $day;
			}
		}

		return $month->format( 'Y-m-d' );
	}

	/**
	 * A day's midnight in the website's time zone.
	 *
	 * @param string $day Y-m-d.
	 */
	private static function moment( string $day ): int {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, wp_timezone() );

		return false === $moment ? time() : $moment->getTimestamp();
	}

	/**
	 * A day in full, in the website's own date format: "Sunday, November 22, 2026".
	 *
	 * @param int $moment A moment on that day.
	 */
	private static function long_label( int $moment ): string {
		/* translators: 1: a weekday; 2: a date in the website's format */
		return sprintf( __( '%1$s, %2$s', 'meraf-automated-blogger' ), wp_date( 'l', $moment ), wp_date( (string) get_option( 'date_format' ), $moment ) );
	}
}

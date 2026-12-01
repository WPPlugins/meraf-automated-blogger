<?php
/**
 * The Plans tab: each plan with its schedule in words and its own calendar
 * (MERAF_Blogger_Admin_Calendar), and the form that adds or changes one.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Plans tab.
 */
final class MERAF_Blogger_Admin_Plans {

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_plan_save', [ self::class, 'save' ] );
		add_action( 'admin_post_meraf_blogger_plan_delete', [ self::class, 'delete' ] );
		add_action( 'admin_post_meraf_blogger_plan_toggle', [ self::class, 'toggle' ] );
		add_action( 'admin_post_meraf_blogger_slot', [ self::class, 'slot' ] );
	}

	/**
	 * Changes one slot: plans it (topic, keyword, notes), moves it, skips
	 * it, deletes it, or clears its plan.
	 */
	public static function slot(): void {
		check_admin_referer( 'meraf_blogger_slot' );
		MERAF_Blogger_Admin::require_capability();

		$key  = isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( $_POST['slot'] ) ) : '';
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$back = isset( $_POST['back'] ) && 'dashboard' === $_POST['back'] ? 'dashboard' : 'plans';

		switch ( $do ) {
			case 'plan':
				$result = MERAF_Blogger_Slots::plan_slot(
					$key,
					isset( $_POST['topic'] ) ? sanitize_text_field( wp_unslash( $_POST['topic'] ) ) : '',
					isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '',
					isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : ''
				);
				$done   = 'slot_planned';
				break;
			case 'clear':
				$result = MERAF_Blogger_Slots::plan_slot( $key, '', '', '' );
				$done   = 'slot_cleared';
				break;
			case 'move':
				$result = MERAF_Blogger_Slots::move(
					$key,
					isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '',
					isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : ''
				);
				$done   = 'slot_moved';
				break;
			case 'delete':
				$result = MERAF_Blogger_Slots::owner_delete( $key );
				$done   = 'slot_deleted';
				break;
			default:
				$result = MERAF_Blogger_Slots::owner_skip( $key, 'Skipped by the owner.' );
				$done   = 'slot_skipped';
		}

		$day = isset( $_POST['cal'] ) ? MERAF_Blogger_Plans::clean_date( sanitize_text_field( wp_unslash( $_POST['cal'] ) ) ) : '';
		if ( '' !== $day ) {
			// Back to the calendar it came from; a moved slot is shown on the day it moved to.
			$moved = 'slot_moved' === $done && is_string( $result ) ? MERAF_Blogger_Schedule::from_key( $result ) : null;
			MERAF_Blogger_Admin_Calendar::back( null !== $moved ? (string) $moved['date'] : $day, is_wp_error( $result ) ? $result : $done, 'plans' === $back ? MERAF_Blogger_Admin_Calendar::plan_of( $key ) : 0 );
		}
		if ( is_wp_error( $result ) ) {
			// Its own words on the page the owner returns to: kept a minute, for this user, never in the address.
			set_transient( MERAF_Blogger_Admin::SLOT_ERROR . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
			MERAF_Blogger_Admin::back( $back, 'slot_error' );
		}
		MERAF_Blogger_Admin::back( $back, $done );
	}

	/**
	 * Saves a plan.
	 */
	public static function save(): void {
		check_admin_referer( 'meraf_blogger_plan_save' );
		MERAF_Blogger_Admin::require_capability();

		$id     = isset( $_POST['plan_id'] ) ? max( 0, (int) $_POST['plan_id'] ) : 0;
		$posted = isset( $_POST['plan'] ) && is_array( $_POST['plan'] ) ? map_deep( wp_unslash( $_POST['plan'] ), 'sanitize_textarea_field' ) : [];

		$saved = MERAF_Blogger_Plans::save( $posted, $id );
		if ( is_wp_error( $saved ) ) {
			MERAF_Blogger_Admin::back( 'plans', 'plans_full' );
		}

		MERAF_Blogger_Log::add( 'plan_saved', [ 'plan' => (int) $saved['id'] ] );
		MERAF_Blogger_Admin::back( 'plans', 'plan_saved', 'mb-plan-' . (int) $saved['id'], [ 'plan' => (int) $saved['id'] ] );
	}

	/**
	 * Deletes a plan.
	 */
	public static function delete(): void {
		check_admin_referer( 'meraf_blogger_plan_delete' );
		MERAF_Blogger_Admin::require_capability();

		$id = isset( $_POST['plan_id'] ) ? max( 0, (int) $_POST['plan_id'] ) : 0;
		MERAF_Blogger_Plans::delete( $id );
		MERAF_Blogger_Log::add( 'plan_deleted', [ 'plan' => $id ] );

		MERAF_Blogger_Admin::back( 'plans', 'plan_deleted' );
	}

	/**
	 * Switches a plan on or off.
	 */
	public static function toggle(): void {
		check_admin_referer( 'meraf_blogger_plan_toggle' );
		MERAF_Blogger_Admin::require_capability();

		$id   = isset( $_POST['plan_id'] ) ? max( 0, (int) $_POST['plan_id'] ) : 0;
		$plan = MERAF_Blogger_Plans::get( $id );
		if ( null !== $plan ) {
			$plan['enabled'] = empty( $plan['enabled'] );
			MERAF_Blogger_Plans::save( $plan, $id );
			MERAF_Blogger_Log::add( $plan['enabled'] ? 'plan_on' : 'plan_off', [ 'plan' => $id ] );
		}

		MERAF_Blogger_Admin::back( 'plans', 'plan_saved', 'mb-plan-' . $id, [ 'plan' => $id ] );
	}

	/**
	 * Prints the tab: the form when one is asked for, else the list.
	 */
	public static function print_tab(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which plan to show in the form; nothing is changed.
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		if ( 'new' === $edit ) {
			self::print_form( MERAF_Blogger_Plans::defaults() );
			return;
		}
		if ( '' !== $edit && null !== MERAF_Blogger_Plans::get( (int) $edit ) ) {
			self::print_form( MERAF_Blogger_Plans::get( (int) $edit ) );
			return;
		}

		self::print_list();
	}

	/**
	 * The address of a plan's form: a plan's id, or 'new'.
	 *
	 * @param string $edit Which plan.
	 */
	private static function edit_url( string $edit ): string {
		return MERAF_Blogger::screen_url(
			[
				'tab'  => 'plans',
				'edit' => $edit,
			]
		);
	}

	/**
	 * The plans, each a card that opens on a click, a tap or a key (the
	 * owner, 19 Nov 2026: with several plans, their calendars made a long
	 * page). Closed, a card says what the plan does and its next slot; open,
	 * its calendar and buttons. A <details> each, so it works without the
	 * script, from the keyboard and to screen readers; admin.js slides it.
	 * Open from the start: the only plan, or the one the address is for
	 * (`plan`, after saving or switching it; `cal`, its calendar's month or
	 * day), and with the script the one its anchor names.
	 */
	private static function print_list(): void {
		$plans  = MERAF_Blogger_Plans::all();
		$advice = MERAF_Blogger_Guide::recommendation();
		$asked  = self::asked_plan();
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Content plans', 'meraf-automated-blogger' ); ?></h2>
			<p><?php echo esc_html( sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'A plan is one stream of articles with its own schedule and focus: for example “Guides, Tuesdays and Fridays” beside “News, every weekday”. %s fills each plan’s slots a few days ahead, and this website publishes each article at its slot’s time.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ); ?></p>
			<?php if ( count( $plans ) > 1 ) : ?>
				<p><?php esc_html_e( 'Select a plan to open it: its calendar, and the buttons to change it, switch it off or delete it.', 'meraf-automated-blogger' ); ?></p>
			<?php endif; ?>
			<?php
			if ( [] !== MERAF_Blogger_Plans::enabled() ) {
				if ( MERAF_Blogger_Providers::uses_api() ) {
					self::print_writer_pace( (float) $advice['per_day'] );
				} else {
					MERAF_Blogger_Admin_UI::notice( $advice['advice'], $advice['enough'] ? 'info' : 'warning' );
				}
			}
			?>
			<p><a class="button button-primary" href="<?php echo esc_url( self::edit_url( 'new' ) ); ?>"><?php esc_html_e( 'Add a plan', 'meraf-automated-blogger' ); ?></a></p>
		</div>

		<?php foreach ( $plans as $plan ) : ?>
			<?php $id = (int) $plan['id']; ?>
			<details class="mb-card mb-plan" id="mb-plan-<?php echo esc_attr( (string) $id ); ?>"<?php echo 1 === count( $plans ) || $asked === $id ? ' open' : ''; ?>>
				<summary class="mb-plan-head">
					<span class="dashicons dashicons-arrow-right-alt2 mb-plan-chevron" aria-hidden="true"></span>
					<h2>
						<?php echo esc_html( $plan['name'] ); ?>
						<span class="mb-badge <?php echo $plan['enabled'] ? 'mb-badge-on' : 'mb-badge-off'; ?>"><?php echo $plan['enabled'] ? esc_html__( 'On', 'meraf-automated-blogger' ) : esc_html__( 'Off', 'meraf-automated-blogger' ); ?></span>
					</h2>
					<span class="mb-plan-meta">
						<?php echo esc_html( self::summary( $plan ) ); ?>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of articles */
								__( 'About %s articles a week.', 'meraf-automated-blogger' ),
								number_format_i18n( MERAF_Blogger_Schedule::per_week( $plan ), 1 )
							)
						);
						?>
						<?php echo esc_html( self::next_slot( $plan ) ); ?>
					</span>
				</summary>
				<div class="mb-plan-body">
					<?php MERAF_Blogger_Admin_Calendar::print_calendar( $id ); ?>
					<div class="mb-row-actions">
						<a class="button" href="<?php echo esc_url( self::edit_url( (string) $id ) ); ?>"><?php esc_html_e( 'Change', 'meraf-automated-blogger' ); ?></a>
						<?php
						MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_plan_toggle', [ 'plan_id' => $id ] );
						MERAF_Blogger_Admin_UI::close_form( $plan['enabled'] ? __( 'Switch off', 'meraf-automated-blogger' ) : __( 'Switch on', 'meraf-automated-blogger' ), 'button' );
						MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_plan_delete', [ 'plan_id' => $id ] );
						MERAF_Blogger_Admin_UI::close_form( __( 'Delete', 'meraf-automated-blogger' ), 'button button-link-delete', __( 'Delete this plan? Its articles stay; its reserved slots are let go.', 'meraf-automated-blogger' ) );
						?>
					</div>
				</div>
			</details>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * The plan the address is for: `plan` (after saving or switching it, or
	 * back from its form) or its calendar's `cal` (p{id}), else 0.
	 */
	private static function asked_plan(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which plan to show open; nothing is changed.
		$plan = isset( $_GET['plan'] ) ? max( 0, (int) $_GET['plan'] ) : 0;
		if ( $plan > 0 ) {
			return $plan;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the same.
		$cal = isset( $_GET['cal'] ) ? sanitize_key( wp_unslash( $_GET['cal'] ) ) : '';

		return 1 === preg_match( '/^p(\d{1,9})$/', $cal, $match ) ? (int) $match[1] : 0;
	}

	/**
	 * A plan's next slot in words, for its closed card: when, and whether
	 * it's open, being written or written. Skipped slots are passed over.
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	private static function next_slot( array $plan ): string {
		if ( empty( $plan['enabled'] ) ) {
			return __( 'Switched off: no slots ahead.', 'meraf-automated-blogger' );
		}

		foreach ( MERAF_Blogger_Schedule::next( $plan, 10 ) as $slot ) {
			$state = MERAF_Blogger_Slots::state( MERAF_Blogger_Slots::row( (string) $slot['key'] ) );
			if ( 'skipped' === $state ) {
				continue;
			}
			$when  = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $slot['publish_at'] );
			$words = [
				/* translators: %s: a date and time */
				'open'     => __( 'Next slot: %s, open.', 'meraf-automated-blogger' ),
				/* translators: %s: a date and time */
				'reserved' => __( 'Next slot: %s, being written.', 'meraf-automated-blogger' ),
				/* translators: %s: a date and time */
				'filled'   => __( 'Next slot: %s, written.', 'meraf-automated-blogger' ),
			];

			$said  = sprintf( $words[ $state ] ?? $words['open'], $when );
			$reach = 'open' === $state ? self::reach( $slot, $plan ) : '';

			return '' !== $reach ? $said . ' ' . $reach : $said;
		}

		return __( 'No slots ahead: check the plan’s days, times and dates.', 'meraf-automated-blogger' );
	}

	/**
	 * How the website's own writer keeps up with the plans (1.5.0's API
	 * providers), in place of the advice for Claude's scheduled task, which
	 * told an owner with Gemini chosen to run "the task" hourly within "your
	 * Claude plan's usage limits" (owner, 20 Nov 2026). The writer looks
	 * every 15 minutes and reserves at most "Most articles per run" in any
	 * four hours (MERAF_Blogger_Slots::reserve()), so six times that a day,
	 * and stops for the month at "Articles a month" (MERAF_Blogger_Writer).
	 *
	 * @param float $per_day Articles a day the plans switched on need.
	 */
	private static function print_writer_pace( float $per_day ): void {
		$most      = max( 1, (int) MERAF_Blogger_Settings::get( 'max_per_run' ) );
		$capacity  = $most * (int) ( DAY_IN_SECONDS / MERAF_Blogger_Slots::RUN_WINDOW );
		$limit     = (int) MERAF_Blogger_Settings::get( 'ai_month_limit' );
		$per_month = $per_day * 365 / 12;
		if ( $limit > 0 && $per_month > $limit ) {
			MERAF_Blogger_Admin_UI::notice(
				sprintf(
					/* translators: 1: articles a month the plans need, 2: the monthly limit, 3: the tab it is set on, such as "Connect Gemini" */
					__( 'Your plans need about %1$s articles a month, and your website writes at most %2$d a month (%3$s → Articles a month): past it, slots stay empty until the next month. Raise the limit, or ask for fewer articles.', 'meraf-automated-blogger' ),
					number_format_i18n( $per_month ),
					$limit,
					MERAF_Blogger_Providers::tab_label()
				),
				'warning'
			);
		}
		if ( $per_day <= $capacity ) {
			MERAF_Blogger_Admin_UI::notice(
				sprintf(
					/* translators: 1: the AI provider, such as Gemini; 2: articles per four hours */
					_n( 'Your website writes your plans’ articles by itself with %1$s: every 15 minutes it looks for slots within each plan’s write-ahead days, and writes at most %2$d article in any four hours (Settings → Most articles per run).', 'Your website writes your plans’ articles by itself with %1$s: every 15 minutes it looks for slots within each plan’s write-ahead days, and writes at most %2$d articles in any four hours (Settings → Most articles per run).', $most, 'meraf-automated-blogger' ),
					MERAF_Blogger_Providers::name(),
					$most
				),
				'info'
			);
			return;
		}

		MERAF_Blogger_Admin_UI::notice(
			sprintf(
				/* translators: 1: articles a day the plans need, 2: articles per four hours, 3: articles a day at that pace, 4: suggested articles per run */
				__( 'Your plans need about %1$s articles a day, and your website writes at most %2$d in any four hours, %3$d a day. Raise “Most articles per run” in Settings to %4$d.', 'meraf-automated-blogger' ),
				number_format_i18n( $per_day, 1 ),
				$most,
				$capacity,
				(int) ceil( $per_day * MERAF_Blogger_Slots::RUN_WINDOW / DAY_IN_SECONDS )
			),
			'warning'
		);
	}

	/**
	 * When the AI provider may write an open slot still beyond its plan's
	 * write ahead, in words, or '' once it may (owner, 20 Nov 2026). The
	 * brief offers only slots within each plan's write ahead
	 * (MERAF_Blogger_Slots::window(): a slot's `at` before now plus those
	 * days), so on qrsvp.pro a Tips & Tricks slot four days out stood open
	 * on the calendar while every run wrote General Articles' later slots
	 * (seven days ahead), and the owner took it for a fault.
	 *
	 * @param array<string, mixed>      $slot A slot from the schedule.
	 * @param array<string, mixed>|null $plan Its plan.
	 * @param int|null                  $now  The moment (tests).
	 */
	public static function reach( array $slot, ?array $plan, ?int $now = null ): string {
		if ( null === $plan ) {
			return '';
		}
		$days = (int) $plan['write_ahead'];
		$from = (int) ( $slot['at'] ?? $slot['publish_at'] ) - $days * DAY_IN_SECONDS;
		if ( $from < ( $now ?? time() ) ) {
			return '';
		}

		return sprintf(
			/* translators: 1: the AI provider, such as Claude; 2: a date and time; 3: the plan's write ahead, such as "3 days ahead" */
			__( '%1$s can write it from %2$s (%3$s).', 'meraf-automated-blogger' ),
			MERAF_Blogger_Providers::name(),
			MERAF_Blogger_Admin_UI::when( $from ),
			/* translators: %d: a number of days */
			sprintf( _n( '%d day ahead', '%d days ahead', $days, 'meraf-automated-blogger' ), $days )
		);
	}

	/**
	 * Slots with what has happened to each, and what the owner can do with
	 * each: plan it for Claude, move it, skip it, delete it. On the calendar (a day
	 * given) each shows its time only and its kind's colour, a slot that has
	 * passed offers nothing to change, and each form comes back to the day.
	 *
	 * @param list<array<string, mixed>> $slots     Slots; with their row, state and post when the caller has them.
	 * @param bool                       $show_plan Whether to name each slot's plan.
	 * @param string                     $day       The calendar's day (Y-m-d), or ''.
	 * @param string                     $back      The tab its forms come back to: dashboard or plans.
	 */
	public static function print_slot_list( array $slots, bool $show_plan, string $day = '', string $back = 'plans' ): void {
		if ( [] === $slots ) {
			printf( '<p>%s</p>', esc_html__( 'No slots ahead: check the plan’s days, times and dates.', 'meraf-automated-blogger' ) );
			return;
		}

		$rows = MERAF_Blogger_Slots::rows( array_column( array_filter( $slots, static fn( $slot ) => ! array_key_exists( 'row', $slot ) ), 'key' ) );
		echo '<ul class="mb-slots">';
		foreach ( $slots as $slot ) {
			$row   = array_key_exists( 'row', $slot ) ? $slot['row'] : ( $rows[ $slot['key'] ] ?? null );
			$state = MERAF_Blogger_Slots::state( $row );
			$plan  = $show_plan ? MERAF_Blogger_Plans::get( (int) $slot['plan_id'] ) : null;
			$owner = MERAF_Blogger_Slots::owner_plan( $row );
			$past  = (int) $slot['publish_at'] < time();

			if ( '' === $day ) {
				printf( '<li class="mb-slot mb-slot-%s">', esc_attr( $state ) );
				printf( '<span class="mb-slot-time">%s</span> ', esc_html( MERAF_Blogger_Admin_UI::when( (int) $slot['publish_at'] ) ) );
			} else {
				printf( '<li class="mb-slot mb-slot-%1$s mb-kind-%2$s">', esc_attr( $state ), esc_attr( MERAF_Blogger_Admin_Calendar::kind( $slot + [ 'row' => $row ] ) ) );
				printf( '<span class="mb-slot-time">%s</span> ', esc_html( wp_date( (string) get_option( 'time_format' ), (int) $slot['publish_at'] ) ) );
			}
			if ( null !== $plan ) {
				printf( '<span class="mb-slot-plan">%s</span> ', esc_html( $plan['name'] ) );
			}

			echo '<span class="mb-slot-state">';
			switch ( $state ) {
				case 'filled':
					$post = ( $slot['post'] ?? null ) instanceof WP_Post ? $slot['post'] : get_post( (int) $row['post_id'] );
					if ( $post instanceof WP_Post ) {
						printf(
							'<a href="%1$s">%2$s</a> (%3$s)',
							esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ),
							esc_html( get_the_title( $post ) ),
							esc_html( MERAF_Blogger_Notify::status_label( $post ) )
						);
					} else {
						esc_html_e( 'Filled', 'meraf-automated-blogger' );
					}
					break;

				case 'reserved':
					echo esc_html(
						sprintf(
							/* translators: 1: the AI provider, such as Claude or Gemini; 2: focus keyword */
							__( '%1$s is writing it: “%2$s”', 'meraf-automated-blogger' ),
							MERAF_Blogger_Providers::name(),
							(string) $row['keyword']
						)
					);
					break;

				case 'skipped':
					echo esc_html__( 'Skipped:', 'meraf-automated-blogger' ) . ' ' . esc_html( (string) $row['reason'] );
					break;

				default:
					if ( null !== $owner ) {
						echo esc_html__( 'Open, planned by you:', 'meraf-automated-blogger' ) . ' ' . esc_html( implode( ' · ', array_filter( [ $owner['topic'], '' !== $owner['focus_keyword'] ? '“' . $owner['focus_keyword'] . '”' : '' ] ) ) );
					} else {
						echo esc_html( sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Open: %s writes it in a run before then.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
					}
					$reach = $past ? '' : self::reach( $slot, MERAF_Blogger_Plans::get( (int) $slot['plan_id'] ) );
					if ( '' !== $reach ) {
						printf( '<span class="mb-slot-reach">%s</span>', esc_html( $reach ) );
					}
			}
			echo '</span>';

			if ( ! $past || 'reserved' === $state ) {
				self::print_slot_actions( $slot, $state, $owner, $back, $day );
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * What the owner can do with one slot, behind a "Change" toggle.
	 *
	 * @param array<string, mixed>                                            $slot      The slot.
	 * @param string                                                          $state     Its state.
	 * @param array{topic: string, focus_keyword: string, notes: string}|null $owner     The owner's plan for it.
	 * @param string                                                          $back      The tab its forms come back to: dashboard or plans (said, never guessed: with one plan the Dashboard names none).
	 * @param string                                                          $day       The calendar's day (Y-m-d), or ''.
	 */
	private static function print_slot_actions( array $slot, string $state, ?array $owner, string $back, string $day = '' ): void {
		$key    = (string) $slot['key'];
		$id     = 'mb-slot-' . preg_replace( '/[^a-z0-9]/', '', strtolower( $key ) );
		$hidden = [
			'slot' => $key,
			'back' => 'dashboard' === $back ? 'dashboard' : 'plans',
		];
		if ( '' !== $day ) {
			$hidden['cal'] = $day; // Back to this day on the calendar.
		}

		if ( 'filled' === $state ) {
			printf( '<span class="description mb-slot-note">%s</span>', esc_html__( 'To change it, edit the article; to move it, change its date in the editor.', 'meraf-automated-blogger' ) );
			return;
		}
		if ( 'skipped' === $state ) {
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_reopen', $hidden );
			MERAF_Blogger_Admin_UI::close_form( __( 'Open it again', 'meraf-automated-blogger' ), 'button button-small' );
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'delete' ] );
			MERAF_Blogger_Admin_UI::close_form( __( 'Delete it', 'meraf-automated-blogger' ), 'button button-small button-link-delete', __( 'Delete this slot? It leaves the calendar and its plan, and nothing is written for it. To have it back, add a slot at that moment.', 'meraf-automated-blogger' ) );
			return;
		}
		if ( 'reserved' === $state ) {
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'skip' ] );
			MERAF_Blogger_Admin_UI::close_form( __( 'Stop and skip it', 'meraf-automated-blogger' ), 'button button-small', sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Stop %1$s writing this slot and leave it empty? The article %1$s is writing will be refused.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
			return;
		}

		$moment = ( new DateTimeImmutable( '@' . (int) $slot['at'] ) )->setTimezone( wp_timezone() );
		?>
		<details class="mb-slot-edit">
			<summary><?php esc_html_e( 'Change', 'meraf-automated-blogger' ); ?></summary>
			<div class="mb-slot-forms">
				<div class="mb-slot-form">
					<h4><?php echo esc_html( sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Plan it for %s', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ); ?></h4>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'What this article should be about. %s writes it for this slot; a focus keyword you give is the one it uses.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ); ?></p>
					<?php
					MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'plan' ] );
					MERAF_Blogger_Admin_UI::table_open();
					$topic_attrs = [
						'class' => 'large-text',
						'id'    => $id . '-topic',
					];
					MERAF_Blogger_Admin_UI::text( 'topic', __( 'Topic', 'meraf-automated-blogger' ), (string) ( $owner['topic'] ?? '' ), '', $topic_attrs );
					$keyword_attrs = [
						'class' => 'regular-text',
						'id'    => $id . '-keyword',
					];
					MERAF_Blogger_Admin_UI::text( 'keyword', __( 'Focus keyword', 'meraf-automated-blogger' ), (string) ( $owner['focus_keyword'] ?? '' ), sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Optional. Empty: %s chooses one.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ), $keyword_attrs );
					MERAF_Blogger_Admin_UI::textarea( 'notes', sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Notes for %s', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ), (string) ( $owner['notes'] ?? '' ), '', 3, $id . '-notes' );
					MERAF_Blogger_Admin_UI::table_close();
					MERAF_Blogger_Admin_UI::close_form( __( 'Save the plan', 'meraf-automated-blogger' ), 'button' );
					if ( null !== $owner ) {
						MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'clear' ] );
						MERAF_Blogger_Admin_UI::close_form( __( 'Clear the plan', 'meraf-automated-blogger' ), 'button button-link' );
					}
					?>
				</div>
				<div class="mb-slot-form">
					<h4><?php esc_html_e( 'Move it', 'meraf-automated-blogger' ); ?></h4>
					<p class="description"><?php esc_html_e( 'Only this one slot moves; the plan’s other slots stay as they are.', 'meraf-automated-blogger' ); ?></p>
					<?php
					MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'move' ] );
					MERAF_Blogger_Admin_UI::table_open();
					$date_attrs = [
						'type'  => 'date',
						'class' => '',
						'id'    => $id . '-date',
					];
					MERAF_Blogger_Admin_UI::text( 'date', __( 'Date', 'meraf-automated-blogger' ), $moment->format( 'Y-m-d' ), '', $date_attrs );
					$time_attrs = [
						'type'  => 'time',
						'class' => '',
						'id'    => $id . '-time',
					];
					MERAF_Blogger_Admin_UI::text( 'time', __( 'Time', 'meraf-automated-blogger' ), (string) $slot['time'], '', $time_attrs );
					MERAF_Blogger_Admin_UI::table_close();
					MERAF_Blogger_Admin_UI::close_form( __( 'Move it', 'meraf-automated-blogger' ), 'button' );
					?>
				</div>
				<div class="mb-slot-form">
					<h4><?php esc_html_e( 'Skip it', 'meraf-automated-blogger' ); ?></h4>
					<p class="description"><?php esc_html_e( 'No article at this time. It stays on the calendar as skipped, and you can open it again later.', 'meraf-automated-blogger' ); ?></p>
					<?php
					MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'skip' ] );
					MERAF_Blogger_Admin_UI::close_form( __( 'Skip this slot', 'meraf-automated-blogger' ), 'button' );
					?>
				</div>
				<div class="mb-slot-form">
					<h4><?php esc_html_e( 'Delete it', 'meraf-automated-blogger' ); ?></h4>
					<p class="description">
						<?php
						esc_html_e( 'Takes it off the calendar and out of its plan, and nothing is written for it. The plan’s other slots stay. To have it back, add a slot at this moment.', 'meraf-automated-blogger' );
						if ( null !== $owner ) {
							echo ' ' . esc_html__( 'What you planned for it (its topic, keyword and notes) goes too.', 'meraf-automated-blogger' );
						}
						?>
					</p>
					<?php
					MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_slot', $hidden + [ 'do' => 'delete' ] );
					MERAF_Blogger_Admin_UI::close_form( __( 'Delete this slot', 'meraf-automated-blogger' ), 'button button-link-delete', __( 'Delete this slot? It leaves the calendar and its plan.', 'meraf-automated-blogger' ) );
					?>
				</div>
			</div>
		</details>
		<?php
	}

	/**
	 * A plan's schedule in words.
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	public static function summary( array $plan ): string {
		global $wp_locale;

		$times = wp_sprintf( '%l', (array) $plan['times'] );

		switch ( $plan['frequency'] ) {
			case 'daily':
				/* translators: %s: times */
				$text = sprintf( __( 'Every day at %s.', 'meraf-automated-blogger' ), $times );
				break;

			case 'monthly':
				if ( 'weekdays' === $plan['month_mode'] ) {
					$which = [
						1 => __( 'the first', 'meraf-automated-blogger' ),
						2 => __( 'the second', 'meraf-automated-blogger' ),
						3 => __( 'the third', 'meraf-automated-blogger' ),
						4 => __( 'the fourth', 'meraf-automated-blogger' ),
						5 => __( 'the last', 'meraf-automated-blogger' ),
					];
					$parts = [];
					foreach ( (array) $plan['month_weekdays'] as $pair ) {
						[ $n, $day ] = array_map( 'intval', explode( ':', (string) $pair ) + [ 0, 0 ] );
						$parts[]     = ( $which[ $n ] ?? '' ) . ' ' . $wp_locale->get_weekday( $day % 7 );
					}
					/* translators: 1: e.g. "the first Monday and the last Friday", 2: times */
					$text = sprintf( __( 'On %1$s of each month, at %2$s.', 'meraf-automated-blogger' ), wp_sprintf( '%l', $parts ), $times );
				} else {
					$dates = array_map( static fn( $date ) => 'last' === $date ? __( 'the last day', 'meraf-automated-blogger' ) : $date, (array) $plan['month_dates'] );
					/* translators: 1: days of the month, 2: times */
					$text = sprintf( __( 'On day %1$s of each month, at %2$s.', 'meraf-automated-blogger' ), wp_sprintf( '%l', $dates ), $times );
				}
				break;

			default:
				$days = array_map( static fn( $day ) => $wp_locale->get_weekday( (int) $day % 7 ), (array) $plan['days'] );
				/* translators: 1: weekdays, 2: times */
				$text = sprintf( __( 'Every %1$s at %2$s.', 'meraf-automated-blogger' ), wp_sprintf( '%l', $days ), $times );
		}

		return $text;
	}

	/**
	 * The form that adds or changes a plan, in WordPress's settings tables:
	 * the weekly and monthly rows are table sections of their own, shown for
	 * their frequency (all show without the script).
	 *
	 * @param array<string, mixed> $plan The plan (defaults for a new one).
	 */
	private static function print_form( array $plan ): void {
		global $wp_locale;

		$id      = (int) $plan['id'];
		$weekday = [];
		foreach ( [ 1, 2, 3, 4, 5, 6, 7 ] as $day ) {
			$weekday[ (string) $day ] = $wp_locale->get_weekday( $day % 7 );
		}
		$ui = MERAF_Blogger_Admin_UI::class;
		?>
		<div class="mb-card">
			<h2><?php echo 0 === $id ? esc_html__( 'Add a plan', 'meraf-automated-blogger' ) : esc_html( sprintf( /* translators: %s: plan name */ __( 'Change “%s”', 'meraf-automated-blogger' ), $plan['name'] ) ); ?></h2>
			<p><a href="<?php echo esc_url( 0 === $id ? MERAF_Blogger::screen_url( [ 'tab' => 'plans' ] ) : MERAF_Blogger::screen_url( [ 'tab' => 'plans', 'plan' => $id ] ) . '#mb-plan-' . $id ); ?>"><?php esc_html_e( '← Back to the plans', 'meraf-automated-blogger' ); ?></a></p>

			<?php $ui::open_form( 'meraf_blogger_plan_save', [ 'plan_id' => $id ] ); ?>

			<h3><?php esc_html_e( 'The plan', 'meraf-automated-blogger' ); ?></h3>
			<?php
			$ui::table_open();
			$ui::text( 'plan[name]', __( 'Name', 'meraf-automated-blogger' ), (string) $plan['name'], sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'For you: %s sees it too, so a name like “Event planning guides” helps.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
			$ui::checkbox( 'plan[enabled]', sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'On: %s writes for this plan', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ), (bool) $plan['enabled'], __( 'Leave it off while you set it up; nothing is written until it’s on.', 'meraf-automated-blogger' ), __( 'Switched on', 'meraf-automated-blogger' ) );
			$ui::table_close();
			?>

			<h3><?php esc_html_e( 'When articles go out', 'meraf-automated-blogger' ); ?></h3>
			<?php
			$ui::table_open();
			$ui::radios(
				'plan[frequency]',
				__( 'How often', 'meraf-automated-blogger' ),
				(string) $plan['frequency'],
				[
					'daily'   => [ 'label' => __( 'Every day', 'meraf-automated-blogger' ) ],
					'weekly'  => [ 'label' => __( 'On days of the week', 'meraf-automated-blogger' ) ],
					'monthly' => [ 'label' => __( 'On days of the month', 'meraf-automated-blogger' ) ],
				]
			);
			$ui::text(
				'plan[times]',
				__( 'At these times', 'meraf-automated-blogger' ),
				implode( ', ', (array) $plan['times'] ),
				sprintf(
					/* translators: %s: the website's time zone */
					__( '24-hour times separated by commas, in the website’s time zone (%s), for example 09:00, 15:30. Each time is one article.', 'meraf-automated-blogger' ),
					wp_timezone_string()
				),
				[ 'inputmode' => 'numeric' ]
			);
			?>
			</tbody><tbody data-mb-show="plan[frequency]=weekly">
			<?php $ui::checkboxes( 'plan[days]', __( 'On these days', 'meraf-automated-blogger' ), array_map( 'strval', (array) $plan['days'] ), $weekday ); ?>
			</tbody><tbody data-mb-show="plan[frequency]=monthly">
			<?php
			$ui::radios(
				'plan[month_mode]',
				__( 'Which days of the month', 'meraf-automated-blogger' ),
				(string) $plan['month_mode'],
				[
					'dates'    => [ 'label' => __( 'Dates', 'meraf-automated-blogger' ) ],
					'weekdays' => [ 'label' => __( 'Weekdays, such as the first Monday', 'meraf-automated-blogger' ) ],
				]
			);
			$ui::text( 'plan[month_dates]', __( 'Dates', 'meraf-automated-blogger' ), implode( ', ', (array) $plan['month_dates'] ), __( 'Days of the month separated by commas, and “last” for the last day: for example 1, 15, last. A date a month doesn’t have (the 31st in April) is skipped.', 'meraf-automated-blogger' ) );
			$ui::row_open( __( 'Weekdays', 'meraf-automated-blogger' ), '' );
			?>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Weekdays', 'meraf-automated-blogger' ); ?></legend>
				<input type="hidden" name="plan[month_weekdays][]" value="">
				<div class="mb-weekday-grid">
					<?php
					$which = [
						1 => __( 'First', 'meraf-automated-blogger' ),
						2 => __( 'Second', 'meraf-automated-blogger' ),
						3 => __( 'Third', 'meraf-automated-blogger' ),
						4 => __( 'Fourth', 'meraf-automated-blogger' ),
						5 => __( 'Last', 'meraf-automated-blogger' ),
					];
					foreach ( $which as $n => $label ) {
						echo '<div class="mb-weekday-row"><span class="mb-weekday-n">' . esc_html( $label ) . '</span>';
						foreach ( $weekday as $day => $day_name ) {
							$value = $n . ':' . $day;
							$field = 'mb-mw-' . $n . '-' . $day;
							printf(
								'<label class="mb-check" for="%1$s"><input type="checkbox" id="%1$s" name="plan[month_weekdays][]" value="%2$s"%3$s> %4$s</label>',
								esc_attr( $field ),
								esc_attr( $value ),
								checked( in_array( $value, (array) $plan['month_weekdays'], true ), true, false ),
								esc_html( $wp_locale->get_weekday_abbrev( $day_name ) )
							);
						}
						echo '</div>';
					}
					?>
				</div>
			</fieldset>
			<?php
			$ui::row_close();
			?>
			</tbody><tbody>
			<?php
			$date_field = [
				'type'  => 'date',
				'class' => '',
			];
			$ui::text( 'plan[start]', __( 'From', 'meraf-automated-blogger' ), (string) $plan['start'], __( 'Optional: the first day it publishes.', 'meraf-automated-blogger' ), $date_field );
			$ui::text( 'plan[end]', __( 'Until', 'meraf-automated-blogger' ), (string) $plan['end'], __( 'Optional: the last day it publishes.', 'meraf-automated-blogger' ), $date_field );
			$ui::textarea( 'plan[skip]', __( 'Skip these dates and times', 'meraf-automated-blogger' ), implode( "\n", (array) $plan['skip'] ), __( 'One per line: a date, as 2026-12-25, for no article that day, or a date and time, as 2026-12-25 09:00, for that one slot. Deleting one of the plan’s own slots adds it here.', 'meraf-automated-blogger' ), 3 );
			$ui::textarea( 'plan[extra]', __( 'One-off slots', 'meraf-automated-blogger' ), implode( "\n", (array) $plan['extra'] ), __( 'Extra slots outside the pattern above, one per line, as 2026-12-24 09:00. Moving a single slot adds one here.', 'meraf-automated-blogger' ), 3 );
			$ui::text( 'plan[jitter]', __( 'Vary the time by up to (minutes)', 'meraf-automated-blogger' ), (string) $plan['jitter'], __( 'So articles don’t all go out on the exact minute. 0 keeps the times exact.', 'meraf-automated-blogger' ), [ 'type' => 'number', 'min' => '0', 'max' => '30', 'class' => 'small-text' ] );
			$ui::text( 'plan[write_ahead]', __( 'Write ahead (days)', 'meraf-automated-blogger' ), (string) $plan['write_ahead'], sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'How far ahead %s may fill slots. More days leave room for a run that fails or hits a usage limit; news needs fewer.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ), [ 'type' => 'number', 'min' => '1', 'max' => '14', 'class' => 'small-text' ] );
			$ui::table_close();
			?>

			<h3><?php esc_html_e( 'What it writes about', 'meraf-automated-blogger' ); ?></h3>
			<?php
			$ui::table_open();
			$ui::textarea( 'plan[seeds]', __( 'Topics', 'meraf-automated-blogger' ), (string) $plan['seeds'], sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Optional, one per line: the subjects this plan covers. %1$s finds the searches within them. Empty: %1$s chooses within your website’s niche.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ), 4 );
			$ui::checkboxes(
				'plan[keyword_sources]',
				__( 'Focus keywords from', 'meraf-automated-blogger' ),
				(array) $plan['keyword_sources'],
				[
					'search_console' => __( 'Search Console: searches your website already appears for (needs Site Kit by Google)', 'meraf-automated-blogger' ),
					'list'           => __( 'Your keyword list (Keywords tab)', 'meraf-automated-blogger' ),
					'research'       => sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( '%s’s own research', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
				],
				__( 'Tried in this order.', 'meraf-automated-blogger' )
			);
			$ui::checkboxes( 'plan[article_types]', __( 'Article types to rotate', 'meraf-automated-blogger' ), (array) $plan['article_types'], MERAF_Blogger_Presets::article_types(), sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( '%s takes them in turn, unless a keyword’s search intent suits another of these better.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );

			$groups = [];
			foreach ( MERAF_Blogger_Profile::groups() as $group ) {
				$groups[ $group['key'] ] = $group['name'];
			}
			$ui::checkboxes( 'plan[reader_groups]', __( 'For these readers', 'meraf-automated-blogger' ), (array) $plan['reader_groups'], $groups, __( 'Each article is written for one group; they take turns. None ticked: all of them. Groups come from the Writing tab.', 'meraf-automated-blogger' ) );
			$ui::checkboxes( 'plan[stages]', __( 'At these stages', 'meraf-automated-blogger' ), (array) $plan['stages'], MERAF_Blogger_Presets::stages(), __( 'Where the reader is: just learning, comparing options, or ready to choose.', 'meraf-automated-blogger' ) );
			$ui::text( 'plan[min_words]', __( 'Shortest article (words)', 'meraf-automated-blogger' ), (string) $plan['min_words'], '', [ 'type' => 'number', 'min' => '300', 'max' => '6000', 'class' => 'small-text' ] );
			$ui::text( 'plan[max_words]', __( 'Longest article (words)', 'meraf-automated-blogger' ), (string) $plan['max_words'], sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'The website refuses an article outside this range. %s is told never to pad.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ), [ 'type' => 'number', 'min' => '400', 'max' => '8000', 'class' => 'small-text' ] );
			$ui::text( 'plan[links_min]', __( 'Links to your own pages, at least', 'meraf-automated-blogger' ), (string) $plan['links_min'], '', [ 'type' => 'number', 'min' => '0', 'max' => '20', 'class' => 'small-text' ] );
			$ui::text( 'plan[links_max]', __( 'Links to your own pages, at most', 'meraf-automated-blogger' ), (string) $plan['links_max'], __( 'Every link is checked: it must be a published page of this website.', 'meraf-automated-blogger' ), [ 'type' => 'number', 'min' => '0', 'max' => '30', 'class' => 'small-text' ] );
			$ui::text( 'plan[sources_min]', __( 'Sources, at least', 'meraf-automated-blogger' ), (string) $plan['sources_min'], __( 'Pages on other websites the facts come from, each https.', 'meraf-automated-blogger' ), [ 'type' => 'number', 'min' => '0', 'max' => '10', 'class' => 'small-text' ] );
			$ui::checkbox( 'plan[list_sources]', __( 'List the sources under each article', 'meraf-automated-blogger' ), (bool) $plan['list_sources'], '', __( 'Sources list', 'meraf-automated-blogger' ) );
			$ui::select( 'plan[language]', __( 'Language', 'meraf-automated-blogger' ), (string) $plan['language'], self::languages(), sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'The language %s writes in.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
			$ui::textarea( 'plan[instructions]', __( 'Instructions for this plan alone', 'meraf-automated-blogger' ), (string) $plan['instructions'], __( 'Optional. Added to the website’s own instructions (Writing tab) for this plan’s articles.', 'meraf-automated-blogger' ), 4 );
			$ui::table_close();
			?>

			<h3><?php esc_html_e( 'Where it goes', 'meraf-automated-blogger' ); ?></h3>
			<?php
			$ui::table_open();
			$ui::select( 'plan[post_type]', __( 'Post type', 'meraf-automated-blogger' ), (string) $plan['post_type'], MERAF_Blogger_Plans::post_types() );
			$ui::radios(
				'plan[category_mode]',
				__( 'Category', 'meraf-automated-blogger' ),
				(string) $plan['category_mode'],
				[
					'choose' => [
						'label' => sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( '%s chooses one of those ticked below', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
						'help'  => sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'None ticked: WordPress’s default category. %s never makes a new one.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
					],
					'fixed'  => [
						'label' => __( 'Always the first one ticked below', 'meraf-automated-blogger' ),
					],
				]
			);
			$categories = [];
			foreach ( get_categories(
				[
					'hide_empty' => false,
					'number'     => 100,
				]
			) as $term ) {
				$categories[ (string) $term->term_id ] = $term->name;
			}
			$ui::checkboxes( 'plan[categories]', __( 'Categories', 'meraf-automated-blogger' ), array_map( 'strval', (array) $plan['categories'] ), $categories );
			$ui::radios(
				'plan[tags_mode]',
				__( 'Tags', 'meraf-automated-blogger' ),
				(string) $plan['tags_mode'],
				[
					'existing' => [ 'label' => __( 'Only tags that already exist', 'meraf-automated-blogger' ) ],
					'new'      => [ 'label' => __( 'Existing tags, and a few new ones', 'meraf-automated-blogger' ) ],
				]
			);
			$ui::text( 'plan[new_tags]', __( 'New tags per article, at most', 'meraf-automated-blogger' ), (string) $plan['new_tags'], '', [ 'type' => 'number', 'min' => '0', 'max' => '5', 'class' => 'small-text' ] );
			$ui::text( 'plan[max_tags]', __( 'Tags per article, at most', 'meraf-automated-blogger' ), (string) $plan['max_tags'], __( '0: no tags.', 'meraf-automated-blogger' ), [ 'type' => 'number', 'min' => '0', 'max' => '10', 'class' => 'small-text' ] );
			$ui::table_close();
			?>

			<h3><?php esc_html_e( 'Who publishes it, and how', 'meraf-automated-blogger' ); ?></h3>
			<?php
			$ui::table_open();
			$ui::select( 'plan[author_id]', __( 'Author', 'meraf-automated-blogger' ), (string) $plan['author_id'], MERAF_Blogger_Admin_Settings::authors( __( 'The website’s author (Settings tab)', 'meraf-automated-blogger' ) ), __( 'A real account: a person on your team or the business itself, never an invented person.', 'meraf-automated-blogger' ) );
			$ui::select( 'plan[review_mode]', __( 'Review', 'meraf-automated-blogger' ), (string) $plan['review_mode'], [ '' => __( 'The website’s review mode (Settings tab)', 'meraf-automated-blogger' ) ] + MERAF_Blogger_Admin_Settings::review_modes() );
			$ui::select( 'plan[image_mode]', __( 'Images', 'meraf-automated-blogger' ), (string) $plan['image_mode'], [ '' => __( 'The website’s image option (SEO and images tab)', 'meraf-automated-blogger' ) ] + MERAF_Blogger_Admin_Seo::image_mode_choices( (string) $plan['image_mode'] ) );
			$ui::table_close();
			$ui::close_form( __( 'Save the plan', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}

	/**
	 * The languages a plan can write in: the website's, and those installed.
	 * Shown by their codes: their names would need a request to
	 * WordPress.org, and this screen makes none.
	 *
	 * @return array<string, string>
	 */
	public static function languages(): array {
		$choices = [
			''      => sprintf(
				/* translators: %s: the website's language code */
				__( 'The website’s language (%s)', 'meraf-automated-blogger' ),
				get_locale()
			),
			'en_US' => 'en_US',
		];
		foreach ( get_available_languages() as $locale ) {
			$choices[ $locale ] = $locale;
		}

		return $choices;
	}
}

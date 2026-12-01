<?php
/**
 * The emails the plugin sends the website's owner: an article scheduled,
 * waiting for approval or live; a slot coming up empty; a run's problems; or
 * one weekly summary instead of the first three.
 *
 * Plain text, in the website's language, from the website's own address
 * (whatever wp_mail() sends from). Each is sent once: posts remember what
 * they were emailed about, and slots are remembered for two weeks.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Emails.
 */
final class MERAF_Blogger_Notify {

	/**
	 * The option that remembers which empty slots were reported.
	 */
	public const WARNED = 'meraf_blogger_warned';

	/**
	 * An article was filed: scheduled, waiting for approval, or saved as a
	 * draft. "Schedule and email me" and "Hold for my approval" always
	 * email; the others when the owner asked to hear about scheduled posts.
	 *
	 * @param int    $post_id The post.
	 * @param string $mode    The review mode it was filed by.
	 */
	public static function filed( int $post_id, string $mode ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$always = in_array( $mode, [ 'notify', 'approve' ], true );
		if ( ! $always && ( ! MERAF_Blogger_Settings::get( 'email_scheduled' ) || MERAF_Blogger_Settings::get( 'email_digest' ) ) ) {
			return;
		}
		if ( ! self::first_time( $post_id, 'filed' ) ) {
			return;
		}

		$when   = self::when( (int) get_post_meta( $post_id, '_meraf_blogger_publish_at', true ) );
		$title  = self::title( $post );
		$writer = self::writer( $post_id );
		$lines  = [];

		switch ( $mode ) {
			case 'approve':
				/* translators: 1: website name, 2: article title */
				$subject = sprintf( __( '[%1$s] Waiting for your approval: %2$s', 'meraf-automated-blogger' ), self::site(), $title );
				/* translators: 1: an AI's name, such as Claude, 2: date and time */
				$lines[] = sprintf( __( '%1$s wrote an article for your blog. It waits for you: approve it and it goes live on %2$s, at its slot.', 'meraf-automated-blogger' ), $writer, $when );
				break;

			case 'draft':
				/* translators: 1: website name, 2: article title */
				$subject = sprintf( __( '[%1$s] Saved as a draft: %2$s', 'meraf-automated-blogger' ), self::site(), $title );
				/* translators: %s: an AI's name, such as Claude */
				$lines[] = sprintf( __( '%s wrote an article for your blog and saved it as a draft. Publish it yourself when it’s ready.', 'meraf-automated-blogger' ), $writer );
				break;

			default:
				/* translators: 1: website name, 2: date and time, 3: article title */
				$subject = sprintf( __( '[%1$s] Scheduled for %2$s: %3$s', 'meraf-automated-blogger' ), self::site(), $when, $title );
				/* translators: 1: an AI's name, such as Claude, 2: date and time */
				$lines[] = sprintf( __( '%1$s wrote an article for your blog. It goes live on %2$s.', 'meraf-automated-blogger' ), $writer, $when );
				if ( 'notify' === $mode ) {
					$lines[] = __( 'To stop it, open it and switch it to Draft before then. Anything you change stays.', 'meraf-automated-blogger' );
				}
		}

		$lines[] = '';
		$lines[] = $title;
		$lines[] = '';
		/* translators: %s: address */
		$lines[] = sprintf( __( 'Read it: %s', 'meraf-automated-blogger' ), get_preview_post_link( $post ) );
		/* translators: %s: address */
		$lines[] = sprintf( __( 'Change it: %s', 'meraf-automated-blogger' ), self::edit_link( $post_id ) );
		if ( 'approve' === $mode ) {
			/* translators: %s: address */
			$lines[] = sprintf( __( 'Approve it: %s', 'meraf-automated-blogger' ), MERAF_Blogger::screen_url() . '#mb-waiting' );
		}

		$lines = array_merge( $lines, self::details( $post_id ) );

		self::send( $subject, $lines, $post_id, 'filed' );
	}

	/**
	 * An article went live.
	 *
	 * @param int $post_id The post.
	 */
	public static function published( int $post_id ): void {
		if ( ! MERAF_Blogger_Settings::get( 'email_published' ) || MERAF_Blogger_Settings::get( 'email_digest' ) || ! self::first_time( $post_id, 'published' ) ) {
			return;
		}

		$post  = get_post( $post_id );
		$title = $post instanceof WP_Post ? self::title( $post ) : '';
		/* translators: 1: website name, 2: article title */
		$subject = sprintf( __( '[%1$s] Live now: %2$s', 'meraf-automated-blogger' ), self::site(), $title );
		$lines   = [
			/* translators: %s: an AI's name, such as Claude */
			sprintf( __( 'An article %s wrote is live on your blog.', 'meraf-automated-blogger' ), self::writer( $post_id ) ),
			'',
			$title,
			(string) get_permalink( $post_id ),
		];

		self::send( $subject, $lines, $post_id, 'published' );
	}

	/**
	 * An article still has problems an hour after Claude sent it.
	 *
	 * @param int $post_id The post.
	 */
	public static function stuck( int $post_id ): void {
		if ( ! MERAF_Blogger_Settings::get( 'email_problems' ) || ! self::first_time( $post_id, 'stuck' ) ) {
			return;
		}

		$post     = get_post( $post_id );
		$title    = $post instanceof WP_Post ? self::title( $post ) : '';
		$problems = (array) get_post_meta( $post_id, '_meraf_blogger_problems', true );
		/* translators: 1: website name, 2: article title */
		$subject = sprintf( __( '[%1$s] An article needs changes before it can go live: %2$s', 'meraf-automated-blogger' ), self::site(), $title );
		$lines   = [
			/* translators: %s: an AI's name, such as Claude */
			sprintf( __( '%s sent an article that doesn’t yet meet your rules, and hasn’t fixed it. It waits as a draft; nothing goes live until it’s fixed.', 'meraf-automated-blogger' ), self::writer( $post_id ) ),
			'',
			$title,
			/* translators: %s: address */
			sprintf( __( 'Open it: %s', 'meraf-automated-blogger' ), self::edit_link( $post_id ) ),
			'',
			__( 'What the website found:', 'meraf-automated-blogger' ),
		];
		foreach ( array_slice( $problems, 0, 10 ) as $problem ) {
			$lines[] = '- ' . (string) $problem;
		}
		$lines[] = '';
		$lines[] = MERAF_Blogger_Writer::is_writer( (string) get_post_meta( $post_id, '_meraf_blogger_grant', true ) )
			? __( 'Fix it yourself and publish it.', 'meraf-automated-blogger' )
			: __( 'Fix it yourself and publish it, or ask Claude in a chat to fix it with revise-post.', 'meraf-automated-blogger' );

		self::send( $subject, $lines, $post_id, 'stuck' );
	}

	/**
	 * The website's own writer stopped an article after its last try
	 * (1.5.0). One email for the same problem a day: a key that stopped
	 * working fails every job until it's fixed.
	 *
	 * @param string               $message The provider's last answer.
	 * @param array<string, mixed> $job     The writer's job.
	 */
	public static function writer_failed( string $message, array $job ): void {
		if ( ! MERAF_Blogger_Settings::get( 'email_problems' ) ) {
			return;
		}
		$told = get_option( 'meraf_blogger_writer_told', [] );
		$hash = md5( $message );
		if ( is_array( $told ) && ( $told['hash'] ?? '' ) === $hash && (int) ( $told['at'] ?? 0 ) > time() - DAY_IN_SECONDS ) {
			return;
		}
		update_option(
			'meraf_blogger_writer_told',
			[
				'hash' => $hash,
				'at'   => time(),
			],
			false
		);

		$slot   = (array) ( $job['slot_brief'] ?? [] );
		$writer = MERAF_Blogger_Providers::name( (string) ( $job['provider'] ?? '' ) );
		/* translators: 1: website name, 2: an AI's name, such as OpenAI */
		$subject = sprintf( __( '[%1$s] %2$s couldn’t write an article', 'meraf-automated-blogger' ), self::site(), $writer );
		$lines   = [
			/* translators: 1: an AI's name, such as OpenAI, 2: how many times it was tried */
			sprintf( __( '%1$s, writing through your website, couldn’t finish an article after %2$d tries, so it stopped. Its slot is open again, and the website waits an hour before it starts another.', 'meraf-automated-blogger' ), $writer, MERAF_Blogger_Writer::TRIES ),
			'',
		];
		if ( '' !== (string) ( $slot['publishes_at'] ?? '' ) ) {
			/* translators: 1: date and time, 2: plan name */
			$lines[] = sprintf( __( 'Slot: %1$s (%2$s)', 'meraf-automated-blogger' ), self::when( (int) strtotime( (string) $slot['publishes_at'] ) ), (string) ( $slot['plan'] ?? '' ) );
		}
		if ( '' !== (string) ( $job['keyword'] ?? '' ) ) {
			/* translators: %s: keyword */
			$lines[] = sprintf( __( 'Focus keyword: %s', 'meraf-automated-blogger' ), (string) $job['keyword'] );
		}
		$lines = array_merge(
			$lines,
			[
				'',
				__( 'The last answer:', 'meraf-automated-blogger' ),
				$message,
				'',
				__( 'Check the key in Settings → Connectors, and your account’s billing and limits with the provider. Then press “Write the next article now” on the plugin’s tab:', 'meraf-automated-blogger' ),
				MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ),
			]
		);

		self::send( $subject, $lines, (int) ( $job['post_id'] ?? 0 ), 'writer_failed' );
	}

	/**
	 * This month's articles written through the website are used up: told
	 * once a month (MERAF_Blogger_AI::tell_limit_once()).
	 *
	 * @param int $limit The limit.
	 */
	public static function writer_limit( int $limit ): void {
		if ( ! MERAF_Blogger_Settings::get( 'email_problems' ) ) {
			return;
		}

		/* translators: 1: website name, 2: an AI's name, such as OpenAI */
		$subject = sprintf( __( '[%1$s] This month’s articles by %2$s are used up', 'meraf-automated-blogger' ), self::site(), MERAF_Blogger_Providers::name() );
		$lines   = [
			/* translators: 1: number of articles, 2: an AI's name, such as OpenAI */
			sprintf( __( 'Your website has written %1$d articles with %2$s this month, your limit. Until the 1st it writes no more, and slots stay empty.', 'meraf-automated-blogger' ), $limit, MERAF_Blogger_Providers::name() ),
			'',
			/* translators: %s: a tab's name, such as Connect OpenAI */
			sprintf( __( 'To change the limit: Posts → Automated Blogger → %s.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::tab_label() ),
			MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) . '#mb-ai-model',
		];

		self::send( $subject, $lines, 0, 'writer_limit' );
	}

	/**
	 * Claude skipped a slot.
	 *
	 * @param array<string, mixed> $row The slot's row.
	 */
	public static function skipped( array $row ): void {
		if ( ! MERAF_Blogger_Settings::get( 'email_problems' ) ) {
			return;
		}

		$plan = MERAF_Blogger_Plans::get( (int) $row['plan_id'] );
		$when = self::when( (int) strtotime( $row['slot_at'] . ' UTC' ) );
		/* translators: 1: website name, 2: plan name, 3: date and time */
		$subject = sprintf( __( '[%1$s] Claude skipped a slot: %2$s, %3$s', 'meraf-automated-blogger' ), self::site(), null !== $plan ? $plan['name'] : '', $when );
		$lines   = [
			__( 'Claude couldn’t fill this slot well, so it left it empty rather than pad an article. Its reason:', 'meraf-automated-blogger' ),
			'',
			(string) $row['reason'],
			'',
			__( 'Nothing else is needed. To have the slot written after all, open it again on the Dashboard.', 'meraf-automated-blogger' ),
			MERAF_Blogger::screen_url(),
		];

		self::send( $subject, $lines );
	}

	/**
	 * Slots within twelve hours that nothing fills, reported once each.
	 *
	 * @param list<array<string, mixed>> $slots The slots.
	 */
	public static function empty_slots( array $slots ): void {
		if ( [] === $slots || ! MERAF_Blogger_Settings::get( 'email_empty_slot' ) || MERAF_Blogger_Settings::get( 'email_digest' ) ) {
			return;
		}

		$warned = get_option( self::WARNED, [] );
		$warned = is_array( $warned ) ? array_filter( $warned, static fn( $at ) => (int) $at > time() - 14 * DAY_IN_SECONDS ) : [];
		$new    = array_values( array_filter( $slots, static fn( $slot ) => ! isset( $warned[ $slot['key'] ] ) ) );
		if ( [] === $new ) {
			return;
		}

		foreach ( $new as $slot ) {
			$warned[ $slot['key'] ] = time();
		}
		update_option( self::WARNED, $warned, false );

		$subject = sprintf(
			/* translators: 1: website name, 2: number of slots */
			_n( '[%1$s] %2$d slot in the next 12 hours has no article', '[%1$s] %2$d slots in the next 12 hours have no article', count( $new ), 'meraf-automated-blogger' ),
			self::site(),
			count( $new )
		);
		$lines = [ __( 'These slots have nothing in them yet:', 'meraf-automated-blogger' ), '' ];
		foreach ( $new as $slot ) {
			$plan    = MERAF_Blogger_Plans::get( (int) $slot['plan_id'] );
			$lines[] = '- ' . self::when( (int) $slot['at'] ) . ( null !== $plan ? ' (' . $plan['name'] . ')' : '' );
		}
		$lines[] = '';
		if ( MERAF_Blogger_Providers::uses_api() ) {
			/* translators: 1: an AI's name, such as OpenAI, 2: a tab's name, such as Connect OpenAI */
			$lines[] = sprintf( __( '%1$s, writing through your website, may have stopped: its tab, %2$s, says why, and has a button to write the next article now.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name(), MERAF_Blogger_Providers::tab_label() );
			$lines[] = MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] );
		} else {
			$lines[] = __( 'Claude’s scheduled task may not have run, or may have stopped at your plan’s usage limit. Check the task in Claude (Scheduled), then the Activity tab here. You can also start a run yourself: open a chat in Claude and ask it to write the scheduled blog posts.', 'meraf-automated-blogger' );
			$lines[] = MERAF_Blogger::screen_url( [ 'tab' => 'activity' ] );
		}

		self::send( $subject, $lines );
	}

	/**
	 * The weekly summary, for owners who chose it instead of one email per
	 * article.
	 */
	public static function digest(): void {
		$since = time() - WEEK_IN_SECONDS;
		$posts = get_posts(
			[
				'post_type'      => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'    => [ 'publish', 'future', 'pending', 'draft' ],
				'posts_per_page' => 50,
				'meta_key'       => '_meraf_blogger_submitted_at', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the plugin's own articles, once a week.
				'meta_value'     => $since, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the same query.
				'meta_compare'   => '>=',
				'meta_type'      => 'NUMERIC',
			]
		);

		$lines = [];
		if ( [] === $posts ) {
			/* translators: %s: an AI's name, such as Claude */
			$lines[] = sprintf( __( '%s sent no articles this week.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() );
		} else {
			$lines[] = __( 'Articles written this week:', 'meraf-automated-blogger' );
			foreach ( $posts as $post ) {
				$lines[] = '- ' . self::title( $post ) . ' (' . self::status_label( $post ) . ')';
				$lines[] = '  ' . ( 'publish' === $post->post_status ? (string) get_permalink( $post ) : self::edit_link( $post->ID ) );
			}
		}

		$empty = array_filter( MERAF_Blogger_Slots::window(), static fn( $slot ) => 'open' === $slot['state'] && $slot['at'] < time() + WEEK_IN_SECONDS );
		$lines[] = '';
		/* translators: %d: number of slots */
		$lines[] = sprintf( _n( '%d slot in the coming week has no article yet.', '%d slots in the coming week have no article yet.', count( $empty ), 'meraf-automated-blogger' ), count( $empty ) );
		$lines[] = MERAF_Blogger::screen_url();

		/* translators: %s: website name */
		self::send( sprintf( __( '[%s] Your blog this week', 'meraf-automated-blogger' ), self::site() ), $lines );
	}

	/**
	 * A post's status in words.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function status_label( WP_Post $post ): string {
		if ( 'needs_changes' === get_post_meta( $post->ID, '_meraf_blogger_state', true ) ) {
			return __( 'needs changes', 'meraf-automated-blogger' );
		}

		switch ( $post->post_status ) {
			case 'publish':
				return __( 'live', 'meraf-automated-blogger' );
			case 'future':
				/* translators: %s: date and time */
				return sprintf( __( 'scheduled for %s', 'meraf-automated-blogger' ), self::when( (int) get_post_time( 'U', true, $post ) ) );
			case 'pending':
				return __( 'waiting for your approval', 'meraf-automated-blogger' );
			default:
				return __( 'draft', 'meraf-automated-blogger' );
		}
	}

	/**
	 * A moment in the website's time zone and formats.
	 *
	 * @param int $timestamp A Unix time.
	 */
	public static function when( int $timestamp ): string {
		return wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $timestamp );
	}

	/**
	 * The note, keyword, plan and warnings under an article's email.
	 *
	 * @param int $post_id The post.
	 * @return list<string>
	 */
	private static function details( int $post_id ): array {
		$lines = [ '' ];
		$plan  = MERAF_Blogger_Plans::get( (int) get_post_meta( $post_id, '_meraf_blogger_plan', true ) );
		/* translators: %s: keyword */
		$lines[] = sprintf( __( 'Focus keyword: %s', 'meraf-automated-blogger' ), (string) get_post_meta( $post_id, '_meraf_blogger_keyword', true ) );
		if ( null !== $plan ) {
			/* translators: %s: plan name */
			$lines[] = sprintf( __( 'Plan: %s', 'meraf-automated-blogger' ), $plan['name'] );
		}

		$note = (string) get_post_meta( $post_id, '_meraf_blogger_note', true );
		if ( '' !== $note ) {
			$lines[] = '';
			/* translators: %s: an AI's name, such as Claude */
			$lines[] = sprintf( __( 'A note for you from %s:', 'meraf-automated-blogger' ), self::writer( $post_id ) );
			$lines[] = $note;
		}

		$warnings = (array) get_post_meta( $post_id, '_meraf_blogger_warnings', true );
		if ( [] !== array_filter( $warnings ) ) {
			$lines[] = '';
			$lines[] = __( 'Worth a look:', 'meraf-automated-blogger' );
			foreach ( array_slice( $warnings, 0, 8 ) as $warning ) {
				$lines[] = '- ' . (string) $warning;
			}
		}

		return $lines;
	}

	/**
	 * Sends one email to the owner, with the plugin's footer, and logs it.
	 *
	 * @param string       $subject The subject.
	 * @param list<string> $lines   The body's lines.
	 * @param int          $post_id The post it's about, if any.
	 * @param string       $kind    What it's about, for the log.
	 */
	public static function send( string $subject, array $lines, int $post_id = 0, string $kind = '' ): void {
		$to = MERAF_Blogger_Settings::email_recipients();
		if ( [] === $to ) {
			return;
		}

		$lines[] = '';
		$lines[] = '--';
		/* translators: %s: website name */
		$lines[] = sprintf( __( 'MERAF Automated Blogger on %s', 'meraf-automated-blogger' ), self::site() );
		/* translators: %s: address */
		$lines[] = sprintf( __( 'Choose which emails you get: %s', 'meraf-automated-blogger' ), MERAF_Blogger::screen_url( [ 'tab' => 'settings' ] ) );

		$sent = wp_mail( $to, wp_specialchars_decode( $subject, ENT_QUOTES ), implode( "\n", $lines ), [ 'Content-Type: text/plain; charset=UTF-8' ] );

		MERAF_Blogger_Log::add(
			$sent ? 'email_sent' : 'email_failed',
			[
				'kind'    => '' !== $kind ? $kind : 'notice',
				'subject' => mb_substr( $subject, 0, 150 ),
			],
			$post_id
		);
	}

	/**
	 * Whether a post hasn't yet been emailed about this; marks it if not.
	 *
	 * @param int    $post_id The post.
	 * @param string $kind    What about.
	 */
	public static function first_time( int $post_id, string $kind ): bool {
		$key = '_meraf_blogger_emailed_' . $kind;
		if ( '' !== (string) get_post_meta( $post_id, $key, true ) ) {
			return false;
		}
		update_post_meta( $post_id, $key, time() );

		return true;
	}

	/**
	 * A post's title as plain text.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function title( WP_Post $post ): string {
		return wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
	}

	/**
	 * Who wrote an article: the AI provider whose writer sent it, or Claude
	 * for a connection's article.
	 *
	 * @param int $post_id The post.
	 */
	private static function writer( int $post_id ): string {
		$grant = (string) get_post_meta( $post_id, '_meraf_blogger_grant', true );

		return MERAF_Blogger_Writer::is_writer( $grant ) ? MERAF_Blogger_Providers::name( substr( $grant, 3 ) ) : 'Claude';
	}

	/**
	 * The website's name as plain text.
	 */
	public static function site(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * A post's edit address, without the HTML-escaped ampersands
	 * get_edit_post_link() returns by default (this is plain text).
	 *
	 * @param int $post_id The post.
	 */
	public static function edit_link( int $post_id ): string {
		return add_query_arg(
			[
				'post'   => $post_id,
				'action' => 'edit',
			],
			admin_url( 'post.php' )
		);
	}
}

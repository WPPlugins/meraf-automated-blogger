<?php
/**
 * The Help panel (WordPress's own, beside Screen Options) on every tab of
 * the plugin's screen (owner, 20 Nov 2026): for someone with no idea how
 * the plugin works, how it works, what the tab open does and what its
 * options mean, how to start, the words it uses, what to do when something
 * goes wrong, and what it costs. Worded for the AI provider chosen.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Help panel.
 */
final class MERAF_Blogger_Admin_Help {

	/**
	 * The help tabs' ids, in order. "tab" is the one for the tab open.
	 */
	public const TABS = [ 'overview', 'tab', 'start', 'words', 'trouble', 'costs' ];

	/**
	 * On the screen's load: adds the help tabs and the sidebar.
	 */
	public static function add(): void {
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab is open; nothing is changed here.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$tabs = MERAF_Blogger_Admin::tabs();
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';

		$titles = [
			'overview' => __( 'How it works', 'meraf-automated-blogger' ),
			/* translators: %s: a tab's name, such as Plans */
			'tab'      => sprintf( __( 'The %s tab', 'meraf-automated-blogger' ), $tabs[ $tab ] ),
			'start'    => __( 'Getting started', 'meraf-automated-blogger' ),
			'words'    => __( 'Words to know', 'meraf-automated-blogger' ),
			'trouble'  => __( 'Troubleshooting', 'meraf-automated-blogger' ),
			'costs'    => __( 'Costs and limits', 'meraf-automated-blogger' ),
		];
		foreach ( self::TABS as $id ) {
			$screen->add_help_tab(
				[
					'id'      => 'meraf-blogger-' . $id,
					'title'   => $titles[ $id ],
					'content' => self::content( $id, $tab ),
				]
			);
		}
		$screen->set_help_sidebar( self::sidebar() );
	}

	/**
	 * A help tab's content, as HTML.
	 *
	 * @param string $id  A help tab's id (TABS).
	 * @param string $tab The plugin's tab open.
	 */
	public static function content( string $id, string $tab ): string {
		switch ( $id ) {
			case 'overview':
				return self::overview();
			case 'tab':
				return self::tab( $tab );
			case 'start':
				return self::start();
			case 'words':
				return self::words();
			case 'trouble':
				return self::trouble();
			case 'costs':
				return self::costs();
		}

		return '';
	}

	/**
	 * How it works, from a plan to an article live.
	 */
	private static function overview(): string {
		$ai  = MERAF_Blogger_Providers::name();
		$api = MERAF_Blogger_Providers::uses_api();

		return self::p( __( 'Automated Blogger plans, writes and publishes your blog’s articles. You decide what your blog covers and when articles go out; an AI writes each article; your website checks it and publishes it at its time.', 'meraf-automated-blogger' ) )
			. self::ol(
				[
					__( 'Your plans (Plans tab) set the moments articles go out, called slots, and what each plan writes about.', 'meraf-automated-blogger' ),
					$api
						/* translators: %s: the AI provider, such as Gemini */
						? sprintf( __( 'A few days before each slot, your website writes the article by itself with %s and your API key: every 15 minutes it looks for slots coming up.', 'meraf-automated-blogger' ), $ai )
						: __( 'A few days before each slot, Claude writes the article in your own Claude account: a scheduled task in Claude connects to this website, reads its brief (your website, readers, voice, rules and the open slots), and writes what’s due.', 'meraf-automated-blogger' ),
					__( 'For each article the AI chooses a focus keyword people search for, researches it on the web, and writes for one of your reader groups, in your voice, with sources.', 'meraf-automated-blogger' ),
					__( 'Your website checks every article before anything else happens: its length, links, sources, your words never to use, its search title and description, its characters. One with problems waits as a draft until the AI fixes it.', 'meraf-automated-blogger' ),
					__( 'Then it does what Settings → When an article arrives says: schedules it for its slot, emails you, holds it for your approval, or keeps it as a draft.', 'meraf-automated-blogger' ),
					__( 'At the slot’s time WordPress publishes it, with its featured picture, categories, tags and search fields filled in.', 'meraf-automated-blogger' ),
				]
			)
			. self::p( __( 'You stay in charge: nothing the AI proposes (a voice guide, reader groups, words and facts, keywords) is used until you accept it, an article you edit is yours, and the Activity tab shows every step.', 'meraf-automated-blogger' ) );
	}

	/**
	 * Getting started, in order.
	 */
	private static function start(): string {
		$api     = MERAF_Blogger_Providers::uses_api();
		$connect = MERAF_Blogger_Providers::tab_label();

		return self::p( __( 'The Dashboard lists what’s left to set up, each step with a button to it. In order:', 'meraf-automated-blogger' ) )
			. self::ol(
				[
					__( 'Settings → Your AI provider: Claude in your own Claude account, or OpenAI, Gemini or Claude through an API key, which your website then writes with by itself.', 'meraf-automated-blogger' ),
					/* translators: %s: a tab's name, such as "Connect Claude" */
					sprintf( __( 'The %s tab: follow its steps to connect it.', 'meraf-automated-blogger' ), $connect ),
					__( 'Writing: describe your website, then have the AI propose your voice guide, reader groups and words and facts, and accept them (or write your own).', 'meraf-automated-blogger' ),
					__( 'Keywords (optional): paste or import keywords you want articles for, or have the AI propose some.', 'meraf-automated-blogger' ),
					__( 'Plans: add a plan with its days and times, how far ahead to write, its article types and categories, and switch it on.', 'meraf-automated-blogger' ),
					$api
						? __( 'Let it write: your website starts by itself within 15 minutes; on the Dashboard, “Write the next article now” starts one at once.', 'meraf-automated-blogger' )
						: __( 'Schedule Claude’s task (a step of Connect Claude), then run it once and watch the Activity tab.', 'meraf-automated-blogger' ),
					__( 'Settings → When an article arrives: start with “Hold for my approval” to read the first articles before they go live.', 'meraf-automated-blogger' ),
				]
			);
	}

	/**
	 * The words the screens use.
	 */
	private static function words(): string {
		return self::terms(
			[
				__( 'Plan', 'meraf-automated-blogger' )                 => __( 'One stream of articles with its own schedule and focus, such as “Guides, Tuesdays and Fridays”. A website can have several.', 'meraf-automated-blogger' ),
				__( 'Slot', 'meraf-automated-blogger' )                 => __( 'A moment in a plan when an article goes live. On the calendar each is coloured by what has happened to it: open, being written, planned by you, scheduled, published or skipped.', 'meraf-automated-blogger' ),
				__( 'Write ahead', 'meraf-automated-blogger' )          => __( 'How many days before a slot the AI may write for it (1 to 14, per plan). A slot further out waits, and says from when it can be written.', 'meraf-automated-blogger' ),
				__( 'Brief', 'meraf-automated-blogger' )                => __( 'What the AI reads before writing: your website, readers, voice, rules, keywords already used, and the open slots.', 'meraf-automated-blogger' ),
				__( 'Run', 'meraf-automated-blogger' )                  => __( 'One writing session: Claude’s scheduled task, or your website’s own writer. “Most articles per run” caps how many articles one run writes, counted over four hours.', 'meraf-automated-blogger' ),
				__( 'Focus keyword', 'meraf-automated-blogger' )        => __( 'The search an article is written to answer. Each is used once: never two articles for one keyword.', 'meraf-automated-blogger' ),
				__( 'Reader group and stage', 'meraf-automated-blogger' ) => __( 'Who an article is for, and where they are: just learning, comparing options, or ready to choose.', 'meraf-automated-blogger' ),
				__( 'Voice guide', 'meraf-automated-blogger' )          => __( 'How your articles sound: the words, tone and habits of your brand.', 'meraf-automated-blogger' ),
				__( 'Words and facts', 'meraf-automated-blogger' )      => __( 'Words to prefer and never to use, facts about your business the AI may state, and claims it must never make.', 'meraf-automated-blogger' ),
				__( 'Needs changes', 'meraf-automated-blogger' )        => __( 'An article your website’s checks stopped: it waits as a draft until the problems listed are fixed.', 'meraf-automated-blogger' ),
				__( 'Title card', 'meraf-automated-blogger' )           => __( 'A featured image your website draws with the article’s title in your colours, when no other picture is used.', 'meraf-automated-blogger' ),
				__( 'Connection', 'meraf-automated-blogger' )           => __( 'An app you approved to reach this website, such as Claude’s connector. Connect Claude lists them, each with Disconnect.', 'meraf-automated-blogger' ),
			]
		);
	}

	/**
	 * What to do when something goes wrong.
	 */
	private static function trouble(): string {
		$api     = MERAF_Blogger_Providers::uses_api();
		$connect = MERAF_Blogger_Providers::tab_label();
		$items   = [
			__( 'A slot stays open', 'meraf-automated-blogger' ) => $api
				? __( 'Check that its plan is on, and that the slot is within its plan’s write-ahead days (a slot further out says from when it can be written). Your website writes at most “Most articles per run” in any four hours, and stops for the month at its articles-a-month limit: the Plans tab warns when your plans need more.', 'meraf-automated-blogger' )
				: __( 'Check that its plan is on, and that the slot is within its plan’s write-ahead days (a slot further out says from when it can be written). Then check that Claude’s task ran: the Dashboard says when Claude last read the brief, and the Activity tab shows each call. A run writes at most “Most articles per run”, counted over four hours.', 'meraf-automated-blogger' ),
			__( 'Nothing seems to happen', 'meraf-automated-blogger' ) => __( 'Open the Activity tab: it lists every step and its answer, newest first. Often no plan is on, or nothing is due yet.', 'meraf-automated-blogger' ),
			__( 'An article waits under “Needs changes”', 'meraf-automated-blogger' ) => $api
				? __( 'Your website asks the AI to fix it, twice at most. If it stays, open it, fix the problems listed on the Dashboard, and publish it yourself.', 'meraf-automated-blogger' )
				: __( 'Claude usually fixes it in the same run. If it stays, open it and fix the problems listed on the Dashboard, or ask Claude in a chat to fix it.', 'meraf-automated-blogger' ),
			__( 'Articles go live late', 'meraf-automated-blogger' ) => __( 'WordPress’s scheduler runs only when someone visits, and a page cache answers most visits. This plugin’s watch publishes anything missed within 15 minutes of a visit; for exact times, ask your host for a cron job that calls wp-cron.php every five minutes.', 'meraf-automated-blogger' ),
		];
		if ( ! $api ) {
			$items[ __( 'Claude can’t connect', 'meraf-automated-blogger' ) ]      = sprintf( /* translators: %s: a tab's name, such as "Connect Claude" */ __( 'The %s tab’s Troubleshooting covers the messages Claude shows: usually a firewall, security plugin or page cache stands between Claude and this website.', 'meraf-automated-blogger' ), $connect );
			$items[ __( 'Claude stopped at a usage limit', 'meraf-automated-blogger' ) ] = __( 'Lower “Most articles per run” (Settings), or run the task at a quieter hour. What was written is kept; the next run goes on.', 'meraf-automated-blogger' );
		}
		/**
		 * Filters the Help panel's Troubleshooting: an extension adds its
		 * own failures (problem => what to do), in plain text.
		 *
		 * @param array<string, string> $items Problem => what to do.
		 */
		$items = array_merge( $items, self::texts( apply_filters( 'meraf_blogger_help_trouble', [] ) ) );
		$items[ __( 'No emails arrive', 'meraf-automated-blogger' ) ] = __( 'Check Settings → Emails (where they go, and which you get). If WordPress’s other emails don’t arrive either, an SMTP plugin usually fixes it.', 'meraf-automated-blogger' );
		$items[ __( 'Search Console’s numbers are missing', 'meraf-automated-blogger' ) ] = __( 'They come through Site Kit by Google: install it and connect Search Console. Without it the AI chooses keywords from your list and its own research.', 'meraf-automated-blogger' );
		$items[ __( 'You edited an article, and the AI can’t change it', 'meraf-automated-blogger' ) ] = __( 'That’s on purpose: once you edit an article, it’s yours, and the AI never overwrites your changes.', 'meraf-automated-blogger' );

		return self::terms( $items );
	}

	/**
	 * What it costs, and the limits that keep it in hand.
	 */
	private static function costs(): string {
		$ai = MERAF_Blogger_Providers::name();

		return ( MERAF_Blogger_Providers::uses_api()
				/* translators: %s: the AI provider, such as Gemini */
				? self::p( sprintf( __( 'Your AI provider bills your account for each article your website writes with %s, and for each research. Its tab says what an article costs, with a link to its prices. Two limits keep it in hand: “Most articles per run” in any four hours (Settings), and articles a month (its tab).', 'meraf-automated-blogger' ), $ai ) )
				: self::p( __( 'With Claude in your Claude account, writing uses your Claude plan’s usage, like any chat: nothing is billed to this website. A long run can reach the plan’s usage limit; “Most articles per run” (Settings) keeps each run within it.', 'meraf-automated-blogger' ) ) )
			/**
			 * Filters the Help panel's costs: an extension adds a paragraph
			 * for each thing it bills or uses, in plain text.
			 *
			 * @param list<string> $paragraphs Paragraphs.
			 */
			. implode( '', array_map( [ self::class, 'p' ], array_values( self::texts( apply_filters( 'meraf_blogger_help_costs', [] ) ) ) ) );
	}

	/**
	 * An extension's texts, as strings only.
	 *
	 * @param mixed $texts What a filter gave.
	 * @return array<string|int, string>
	 */
	private static function texts( $texts ): array {
		return is_array( $texts ) ? array_filter( $texts, static fn( $text ) => is_string( $text ) && '' !== $text ) : [];
	}

	/**
	 * A tab's terms, with an extension's.
	 *
	 * @param array<string, string> $terms Term => meaning.
	 * @param string                $tab   The tab.
	 * @return array<string, string>
	 */
	private static function with_terms( array $terms, string $tab ): array {
		/**
		 * Filters the terms the Help panel explains for a tab (term =>
		 * meaning, plain text): an extension adds its own options, or
		 * says more about Free's where it adds to them.
		 *
		 * @param array<string, string> $terms Term => meaning.
		 * @param string                $tab   The tab: seo, settings, dashboard…
		 */
		return self::texts( apply_filters( 'meraf_blogger_help_terms', $terms, $tab ) ) + $terms;
	}

	/**
	 * The tab open: what it's for, and what its options mean.
	 *
	 * @param string $tab A tab of the screen.
	 */
	private static function tab( string $tab ): string {
		$ai      = MERAF_Blogger_Providers::name();
		$api     = MERAF_Blogger_Providers::uses_api();
		$connect = MERAF_Blogger_Providers::tab_label();

		switch ( $tab ) {
			case 'plans':
				return self::p( __( 'A plan is one stream of articles with its own schedule and focus. Each plan is a card: select it to open its calendar and buttons.', 'meraf-automated-blogger' ) )
					. self::terms(
						[
							__( 'Schedule', 'meraf-automated-blogger' ) => __( 'Daily, weekly or monthly, at the times you list, from a start date to an end date. One-off slots can be added, and days skipped (holidays).', 'meraf-automated-blogger' ),
							__( 'Write ahead (days)', 'meraf-automated-blogger' ) => __( 'How far before a slot the AI may write for it. More days leave room for a run that fails; news needs fewer.', 'meraf-automated-blogger' ),
							__( 'Topics and keyword sources', 'meraf-automated-blogger' ) => __( 'What the plan covers, and where focus keywords come from: Search Console, your keyword list, or the AI’s own research.', 'meraf-automated-blogger' ),
							__( 'Article types, length and language', 'meraf-automated-blogger' ) => __( 'The kinds of article it takes in turn (guides, lists, comparisons…), the shortest and longest it accepts, and the language it writes in.', 'meraf-automated-blogger' ),
							__( 'Categories and tags', 'meraf-automated-blogger' ) => __( 'The categories the AI chooses from (it never makes a new one), and how many new tags it may add.', 'meraf-automated-blogger' ),
							__( 'Readers and stages', 'meraf-automated-blogger' ) => __( 'The reader groups and stages the plan writes for, taken in turn.', 'meraf-automated-blogger' ),
							__( 'A slot’s Change button', 'meraf-automated-blogger' ) => __( 'Plan it (your topic, focus keyword and notes for the AI), move it, skip it, or delete it.', 'meraf-automated-blogger' ),
						]
					);

			case 'writing':
				return self::p( __( 'What the AI reads about your website before every article. The Generate buttons have the AI research and propose; nothing it proposes is used until you accept it, and what you write yourself always wins.', 'meraf-automated-blogger' ) )
					. self::terms(
						[
							__( 'Your website', 'meraf-automated-blogger' ) => __( 'What kind of website it is and what it offers, in your words.', 'meraf-automated-blogger' ),
							__( 'Voice guide', 'meraf-automated-blogger' ) => __( 'How your articles sound.', 'meraf-automated-blogger' ),
							__( 'Your readers', 'meraf-automated-blogger' ) => __( 'The groups of people you write for, each with their situation and questions; plans choose among them.', 'meraf-automated-blogger' ),
							__( 'Words and facts', 'meraf-automated-blogger' ) => __( 'Words to prefer and never to use, phrases that sound machine-made, facts the AI may state about your business, and claims it must never make. Your website refuses an article that uses a word never to use.', 'meraf-automated-blogger' ),
							__( 'Links, call to action and instructions', 'meraf-automated-blogger' ) => __( 'Pages the articles may link to, the call to action they end with, competitors, and anything else the AI should know.', 'meraf-automated-blogger' ),
						]
					);

			case 'keywords':
				return self::p( __( 'Focus keywords are the searches your articles answer. The AI chooses one for each article, from the sources its plan names; each keyword is used once.', 'meraf-automated-blogger' ) )
					. self::terms(
						[
							__( 'Add keywords', 'meraf-automated-blogger' ) => __( 'Paste keywords, or import an export from Ahrefs, Semrush or Google Keyword Planner, with their volume and difficulty.', 'meraf-automated-blogger' ),
							__( 'Generate', 'meraf-automated-blogger' ) => __( 'The AI researches your niche and proposes keywords; untick any you don’t want, then add the rest.', 'meraf-automated-blogger' ),
							__( 'Your keyword list', 'meraf-automated-blogger' ) => __( 'Every keyword, with its plan and whether an article was written for it. Deleting one never deletes an article.', 'meraf-automated-blogger' ),
						]
					);

			case 'seo':
				return self::terms(
					self::with_terms(
						[
							__( 'SEO plugin', 'meraf-automated-blogger' ) => __( 'Where each article’s search title, description and focus keyword are stored: Yoast SEO, Rank Math, SEOPress, All in One SEO, The SEO Framework or Slim SEO. Without one, this plugin can print the description itself.', 'meraf-automated-blogger' ),
							__( 'Caches and IndexNow', 'meraf-automated-blogger' ) => __( 'When an article goes live, the page caches of it and the pages that list it are cleared; IndexNow, when you turn it on, tells search engines at once.', 'meraf-automated-blogger' ),
							__( 'Images', 'meraf-automated-blogger' ) => __( 'Where featured pictures come from: your Media Library, or title cards drawn in your colours.', 'meraf-automated-blogger' ),
						],
						'seo'
					)
				);

			case 'connect':
				return $api
					/* translators: %s: the AI provider, such as Gemini */
					? self::p( sprintf( __( 'How your website writes by itself with %s: the key, entered in WordPress’s Settings → Connectors, the model it writes with, how many articles a month, what it costs and what is sent, and “Write the next article now”.', 'meraf-automated-blogger' ), $ai ) )
					: self::p( __( 'How Claude connects to this website: the steps to add it as a custom connector in Claude, approve it, and schedule its task; Claude Code and other apps; what to do when it can’t connect; and the connections approved, each with Disconnect.', 'meraf-automated-blogger' ) );

			case 'activity':
				return self::p( __( 'Every step your AI provider took, what came of it, and what this website did by itself, newest first, kept for 90 days. Screen Options, at the top right, sets how many entries a page shows.', 'meraf-automated-blogger' ) );

			case 'settings':
				return self::terms(
					self::with_terms(
						[
						__( 'Your AI provider', 'meraf-automated-blogger' ) => __( 'Who writes: Claude in your own Claude account (through its scheduled task), or OpenAI, Gemini or Claude through an API key, which your website writes with by itself. One writes at a time.', 'meraf-automated-blogger' ),
						__( 'When an article arrives', 'meraf-automated-blogger' ) => __( 'Publish at the slot (scheduled at once, live at its time); Schedule and email me; Hold for my approval (you approve it on the Dashboard); or Draft only (you publish it yourself). A plan can choose its own.', 'meraf-automated-blogger' ),
						__( 'Author, AI line and comments', 'meraf-automated-blogger' ) => __( 'The account articles are published under, a line at the end saying AI helped write it, and whether comments are open.', 'meraf-automated-blogger' ),
						__( 'Most articles per run', 'meraf-automated-blogger' ) => __( 'The most one run writes, counted over four hours: lower it if Claude reaches its usage limit, raise it if your plans need more.', 'meraf-automated-blogger' ),
						__( 'Emails', 'meraf-automated-blogger' ) => __( 'Where they go, and which you get: an article scheduled or live, a slot 12 hours away with nothing in it, problems, or one weekly summary instead.', 'meraf-automated-blogger' ),
						__( 'Access and removal', 'meraf-automated-blogger' ) => __( 'Only Claude may connect (no other app), and whether deleting the plugin removes its data.', 'meraf-automated-blogger' ),
						],
						'settings'
					)
				);
		}

		/**
		 * Filters the Help panel's text for an extension's tab
		 * (`meraf_blogger_tabs`): its paragraphs, plain text.
		 *
		 * @param list<string> $paragraphs Paragraphs; none for Free's tabs.
		 * @param string       $tab        The tab.
		 */
		$own = array_values( self::texts( isset( MERAF_Blogger_Admin::tabs()[ $tab ] ) && 'dashboard' !== $tab ? apply_filters( 'meraf_blogger_help_tab', [], $tab ) : [] ) );
		if ( [] !== $own ) {
			return implode( '', array_map( [ self::class, 'p' ], $own ) );
		}

		// The Dashboard.
		return self::p( __( 'Where things stand. Until everything is set up, it lists the steps left, each with a button to it.', 'meraf-automated-blogger' ) )
			. self::terms(
				self::with_terms(
					[
					__( 'The calendar', 'meraf-automated-blogger' ) => sprintf(
						/* translators: %s: the AI provider, such as Claude or Gemini */
						__( 'Every slot of every plan, coloured by what has happened to it: published, scheduled, written but not scheduled, %s writing, planned by you, open or skipped. Select a day to see its slots and change one.', 'meraf-automated-blogger' ),
						$ai
					),
					__( 'Waiting for your approval', 'meraf-automated-blogger' ) => __( 'Articles held for you (Settings → When an article arrives): read each, then schedule it.', 'meraf-automated-blogger' ),
					__( 'Needs changes', 'meraf-automated-blogger' ) => __( 'Articles your website’s checks stopped, with their problems.', 'meraf-automated-blogger' ),
					__( 'Published lately', 'meraf-automated-blogger' ) => sprintf(
						/* translators: %s: a tab's name, such as "Connect Claude" */
						__( 'The newest articles live. How the writing is going is on the %s and Activity tabs.', 'meraf-automated-blogger' ),
						$connect
					),
					],
					'dashboard'
				)
			);
	}

	/**
	 * The sidebar: where to go next.
	 */
	private static function sidebar(): string {
		$links = [
			MERAF_Blogger::screen_url( [ 'tab' => 'dashboard' ] ) => __( 'Your setup steps (Dashboard)', 'meraf-automated-blogger' ),
			MERAF_Blogger::screen_url( [ 'tab' => 'activity' ] )  => __( 'Every step, as it happened (Activity)', 'meraf-automated-blogger' ),
			MERAF_Blogger::screen_url( [ 'tab' => 'settings' ] )  => __( 'Your settings', 'meraf-automated-blogger' ),
		];
		if ( MERAF_Blogger_Providers::uses_api() ) {
			$links[ admin_url( 'options-connectors.php' ) ] = __( 'WordPress’s Settings → Connectors', 'meraf-automated-blogger' );
		} else {
			$links[ MERAF_Blogger_Guide::HELP_CONNECTORS ] = __( 'Claude’s help: custom connectors', 'meraf-automated-blogger' );
			$links[ MERAF_Blogger_Guide::HELP_SCHEDULED ]  = __( 'Claude’s help: scheduled tasks', 'meraf-automated-blogger' );
		}

		$html = '<p><strong>' . esc_html__( 'For more information:', 'meraf-automated-blogger' ) . '</strong></p>';
		foreach ( $links as $url => $label ) {
			$html .= sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html( $label ) );
		}

		return $html;
	}

	/**
	 * A paragraph.
	 *
	 * @param string $text Its text.
	 */
	private static function p( string $text ): string {
		return '<p>' . esc_html( $text ) . '</p>';
	}

	/**
	 * A numbered list.
	 *
	 * @param list<string> $items Its items.
	 */
	private static function ol( array $items ): string {
		return '<ol>' . implode( '', array_map( static fn( string $item ): string => '<li>' . esc_html( $item ) . '</li>', $items ) ) . '</ol>';
	}

	/**
	 * Terms and what they mean, each a paragraph led by the term in bold.
	 *
	 * @param array<string, string> $terms Each term, and its meaning.
	 */
	private static function terms( array $terms ): string {
		$html = '';
		foreach ( $terms as $term => $meaning ) {
			$html .= '<p><strong>' . esc_html( (string) $term ) . '</strong><br>' . esc_html( $meaning ) . '</p>';
		}

		return $html;
	}
}

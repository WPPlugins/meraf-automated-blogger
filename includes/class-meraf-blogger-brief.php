<?php
/**
 * The writing brief: everything Claude needs for one run.
 *
 * The rules live here, not in the Claude task's prompt: the prompt never
 * needs changing, and a setting changed on the website applies from the
 * next run. Everything addressed to Claude is in English, which Claude reads
 * whatever language the articles are in; the brief says which that is.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the brief.
 */
final class MERAF_Blogger_Brief {

	/**
	 * The `get-brief` ability.
	 *
	 * @param mixed $input The tool's input (none).
	 * @return array<string, mixed>
	 */
	public static function get( $input = null ): array {
		unset( $input );

		$connection = MERAF_Blogger_Auth::connection_key();
		$brief      = self::build( $connection );

		MERAF_Blogger_Log::add(
			'tool_get_brief',
			[
				'status' => $brief['status'],
				'slots'  => count( $brief['open_slots'] ),
			],
			0,
			MERAF_Blogger_Auth::grant_key()
		);

		return $brief;
	}

	/**
	 * Builds the brief for a connection.
	 *
	 * @param string   $connection Who asks (MERAF_Blogger_Auth::connection_key()).
	 * @param int|null $now        The moment (tests).
	 * @return array<string, mixed>
	 */
	public static function build( string $connection, ?int $now = null ): array {
		$now      = $now ?? time();
		$settings = MERAF_Blogger_Settings::all();
		$plans    = MERAF_Blogger_Plans::enabled();
		$held     = MERAF_Blogger_Slots::held_by( $connection );
		$max      = (int) $settings['max_per_run'];
		$room     = max( 0, $max - MERAF_Blogger_Slots::reserved_recently( $connection ) );

		$open = [];
		if ( $room > 0 ) {
			$window = array_filter(
				MERAF_Blogger_Slots::window( $now ),
				static fn( $slot ) => 'open' === $slot['state'] && $slot['at'] >= $now + MERAF_Blogger_Schedule::MIN_LEAD
			);
			$open   = self::describe_slots( array_slice( array_values( $window ), 0, $room ) );
		}

		// While the website writes by itself (1.5.0), a Claude run still
		// connected is told so and gets no slots: one writer, paid once. The
		// rest of the brief stays, for chats about the website.
		$other = MERAF_Blogger_Providers::uses_api() && ! MERAF_Blogger_Writer::is_writer( $connection );
		if ( $other ) {
			$open = [];
		}

		$to_fix  = $other ? [] : self::to_fix();
		$status  = 'ready';
		$message = 'Write the open slots, one at a time: for each, choose a focus keyword, check it with search-site, reserve-slot, research, write, submit-post. Fix any problems with revise-post. End the run with a short summary for the owner.';
		if ( [] !== $to_fix ) {
			$message = 'First fix the articles in to_fix with revise-post (an earlier run left them with problems, perhaps cut off by a usage limit), then ' . lcfirst( $message );
		}
		if ( $other ) {
			$status  = 'other_writer';
			$message = sprintf( 'This website\'s owner chose %s, through the website itself, to write its articles (Posts → Automated Blogger → Settings), so there is nothing for you to write. End the run, and tell the person you are talking to.', MERAF_Blogger_Providers::name() );
		} elseif ( [] === $plans ) {
			$status  = 'setting_up';
			$message = 'The website has no content plan switched on yet, so there is nothing to write. Tell the person you are talking to: in WordPress, open Posts → Automated Blogger → Plans, add a plan and switch it on.';
		} elseif ( [] === $open && [] === $held && [] === $to_fix ) {
			$status  = 'nothing_due';
			$message = $room > 0
				? 'Nothing is due: every slot within the plans\' write-ahead window has an article. End the run without writing.'
				: sprintf( 'This run has already written its %d article(s) (the most per run, counted over four hours). End the run: the next one continues.', $max );
		}

		$brief = [
			'status'          => $status,
			'message'         => $message,
			'website'         => self::website( $settings ),
			'how_to_work'     => self::steps(),
			'voice'           => self::voice( $settings ),
			'readers'         => array_map(
				static fn( $group ) => [
					'key'     => $group['key'],
					'name'    => $group['name'],
					'profile' => $group['text'],
				],
				MERAF_Blogger_Profile::groups()
			),
			'facts'           => MERAF_Blogger_Settings::lines( 'facts' ),
			'claims_never'    => MERAF_Blogger_Settings::lines( 'claims_never' ),
			'cautions'        => MERAF_Blogger_Settings::lines( 'cautions' ),
			'instructions'    => (string) $settings['instructions'],
			'links'           => self::links( $settings ),
			'competitors'     => [
				'names'    => MERAF_Blogger_Settings::lines( 'competitors' ),
				'may_name' => (bool) $settings['name_competitors'],
				'rule'     => $settings['name_competitors'] ? 'You may name these competitors where it helps the reader, fairly and with facts from their own pages.' : 'Study these competitors\' pages for what readers need, but never name them in an article.',
			],
			'rules'           => self::rules(),
			'keywords'        => [
				'how_to_choose'  => self::keyword_method(),
				'used'           => MERAF_Blogger_Keywords::used_list( 200 ),
				'search_console' => MERAF_Blogger_Search_Console::highlights(),
				'owner_list'     => MERAF_Blogger_Keywords::ideas( 15 ),
			],
			'recent_posts'    => self::recent_posts(),
			'this_run'        => [
				'most_articles'   => $max,
				'still_allowed'   => $room,
				'reserved_by_you' => array_map(
					static fn( $row ) => [
						'slot'          => (string) $row['slot_key'],
						'focus_keyword' => (string) $row['keyword'],
						'hold_ends'     => wp_date( 'c', (int) strtotime( $row['expires_at'] . ' UTC' ) ),
					],
					$held
				),
			],
			'to_fix'          => $to_fix,
			'open_slots'      => $open,
			'tools'           => [
				'search-site'            => 'Find this website\'s posts and pages: to avoid repeating a topic and to choose internal links.',
				'get-search-performance' => MERAF_Blogger_Search_Console::available() ? 'Search Console\'s searches and pages (28 or 90 days).' : 'Not available: Site Kit isn\'t active.',
				'get-keyword-ideas'      => 0 < MERAF_Blogger_Keywords::count() ? 'More unused keywords from the owner\'s list.' : 'The owner\'s list is empty.',
				'search-media'           => 'Images in the Media Library, when a slot\'s images come from there.',
			],
		];

		/**
		 * Filters the writing brief a run reads (get-brief, and the website's
		 * own writer): an extension adds its parts (skills, research the
		 * owner scheduled) and may change `status` and `message`.
		 * `this_run.still_allowed` says how many articles the run may still
		 * write. Insert with insert_after() and add_step().
		 *
		 * @param array<string, mixed> $brief      The brief.
		 * @param string               $connection Who reads it (MERAF_Blogger_Auth::connection_key()).
		 * @param int                  $now        The moment.
		 */
		$brief = apply_filters( 'meraf_blogger_brief', $brief, $connection, $now );

		return is_array( $brief ) ? $brief : [];
	}

	/**
	 * The brief with parts added after one of its keys, for an extension.
	 *
	 * @param array<string, mixed> $brief The brief.
	 * @param string               $after The key to add them after (at the end if it isn't there).
	 * @param array<string, mixed> $parts Key => value.
	 * @return array<string, mixed>
	 */
	public static function insert_after( array $brief, string $after, array $parts ): array {
		$brief = array_diff_key( $brief, $parts );
		$at    = array_search( $after, array_keys( $brief ), true );
		if ( false === $at ) {
			return $brief + $parts;
		}

		return array_slice( $brief, 0, (int) $at + 1, true ) + $parts + array_slice( $brief, (int) $at + 1, null, true );
	}

	/**
	 * The run's steps with one more before the last (the summary for the
	 * owner), each numbered again in order.
	 *
	 * @param list<string> $steps The steps.
	 * @param string       $step  The step to add, without its number.
	 * @return list<string>
	 */
	public static function add_step( array $steps, string $step ): array {
		$plain = array_map( static fn( $line ) => (string) preg_replace( '/^\d+\.\s*/', '', (string) $line ), array_values( $steps ) );
		$last  = array_pop( $plain );
		$plain = array_merge( $plain, [ $step ], null === $last ? [] : [ $last ] );

		return array_map( static fn( $line, $i ) => ( $i + 1 ) . '. ' . $line, $plain, array_keys( $plain ) );
	}

	/**
	 * The plugin's articles still waiting for fixes, oldest first: a run that
	 * stopped half-way (a usage limit, an error) is finished by the next.
	 *
	 * @return list<array{post_id: int, title: string, problems: list<string>}>
	 */
	public static function to_fix(): array {
		$posts = get_posts(
			[
				'post_type'      => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'    => 'draft',
				'posts_per_page' => 5,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_key'       => '_meraf_blogger_state', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the plugin's own articles, read for the brief.
				'meta_value'     => 'needs_changes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the same query.
			]
		);

		$list = [];
		foreach ( $posts as $post ) {
			// An article a person has edited is theirs: never offered for fixing.
			if ( md5( (string) $post->post_content ) !== (string) get_post_meta( $post->ID, '_meraf_blogger_content_hash', true ) ) {
				continue;
			}
			$list[] = [
				'post_id'  => (int) $post->ID,
				'title'    => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
				'problems' => array_slice( array_map( 'strval', (array) get_post_meta( $post->ID, '_meraf_blogger_problems', true ) ), 0, 8 ),
			];
		}

		return $list;
	}

	/**
	 * The steps of a run.
	 *
	 * @return list<string>
	 */
	public static function steps(): array {
		return [
			'1. Read this brief: the website, its readers and voice, the rules, and the open slots. If to_fix lists articles, fix those first with revise-post.',
			'2. For each open slot, in order: choose a focus keyword as keywords.how_to_choose says, for the slot\'s reader group and stage. Check it isn\'t in keywords.used and that search-site finds no post on the same question.',
			'3. Call reserve-slot with the slot, the focus keyword and your topic. If it refuses, follow its reason.',
			'4. Research on the web: the pages ranking now for the keyword, what they leave unanswered, the readers\' own questions, and sources for every fact.',
			'5. Write the article for that reader, in the voice, following the rules and the slot\'s length, links and sources.',
			'6. Call submit-post. If it lists problems, fix them with revise-post (only the fields that change). Never pad to reach a length.',
			'7. If a slot can\'t be filled well (no keyword worth writing for, sources you can\'t confirm), call skip-slot with the reason rather than write something weak.',
			'8. End with a short summary for the owner: what you submitted, and anything in note_for_owner.',
		];
	}

	/**
	 * The writing rules (the plan, §4.5 and §4.9).
	 *
	 * @return array<string, list<string>>
	 */
	public static function rules(): array {
		return [
			'reader'     => [
				'Write for the slot\'s reader group and stage: open in their situation, use their words, and answer the questions they actually ask.',
				'Just learning: explain, define, show the whole picture. Comparing options: criteria, trade-offs, tables, when each choice fits. Ready to choose: the steps, the costs, what to expect, and the call to action.',
			],
			'human'      => [
				'Open in the reader\'s situation: never with a definition, "in today\'s world" or a rhetorical question.',
				'Plain words, contractions, varied sentence length, short paragraphs (one to three sentences), and the brand\'s own phrases from the voice.',
				'Concrete detail: real steps, real tools and places, figures with their sources, and the facts this brief supplies.',
				'One clear point per section. No filler, no hedging, no closing summary that repeats the article.',
				'Opinions only where this brief states the brand holds them.',
				'Avoid every phrase in voice.machine_phrases: the website flags them, and more than three blocks the article.',
			],
			'honesty'    => [
				'Never invent people, customers, experiences, quotes, reviews, testimonials, case studies or statistics.',
				'Every fact that isn\'t common knowledge comes from a source you list in sources (https, another website) or from this brief\'s facts. A figure links to its source in the same paragraph.',
				'If you can\'t confirm something, leave it out, or ask the owner in note_for_owner.',
				'Write as the website\'s own team, under its author; never pose as an independent reviewer or as a person who isn\'t real.',
				'Original writing in your own words: never copy sentences from sources or competitors. Quote only real published words, with the quote\'s url.',
			],
			'structure'  => [
				'Answer the main question within the first 100 words.',
				'An intro, then at least two level-2 sections with clear headings; level-3 headings only under a level-2 one.',
				'Three to five key_takeaways. Questions and answers (faq) when readers really ask them. A table for any comparison.',
				'A table of contents is added by the website over 1,500 words; don\'t write one.',
				'End with a conclusion that leads to the call to action, when links.call_to_action has one.',
			],
			'seo'        => [
				'The focus keyword in the title, the seo_title (60 characters at most), the meta_description (70 to 155 characters) and the first 100 words, and naturally in a heading or two. Never stuff it.',
				'A short slug built on the focus keyword (60 characters at most), or leave slug empty and the website makes one.',
				'Internal links only to this website\'s published addresses from search-site or links.pages, between the slot\'s minimum and maximum, each where it helps the reader.',
			],
			'formatting' => [
				'Plain text in every field. Inline only: **bold**, *italic*, `code` and [label](https://address). No HTML, no Markdown headings: headings are sections.',
				'Blocks: paragraph (text), list (items, ordered), table (header, rows, caption), quote (text, url, cite), image (media_id, alt; only when the slot\'s images come from the Media Library).',
				'Ordinary characters only: the letters, numbers and punctuation of the article\'s language, and currency signs. No symbols such as ☐ ✓ ✗ ★ or emoji: many fonts don\'t have them, readers see an empty box, and the website refuses them. A checklist is a list; in a table, write Yes or No.',
				'labels: when the article isn\'t in English, give contents, key_takeaways, faq and sources in its language.',
			],
		];
	}

	/**
	 * How to choose a focus keyword (the plan, §4.4).
	 */
	public static function keyword_method(): string {
		return 'Choose focus keywords that the slot\'s readers really search for and where this website can realistically rank, in the order the slot\'s keyword_sources lists: '
			. 'search_console = the searches the website already appears for in positions 8 to 30 (keywords.search_console, or get-search-performance); '
			. 'list = the owner\'s keyword list (keywords.owner_list, or get-keyword-ideas); '
			. 'research = your own research of what people in this niche search for, which pages rank now, and what those pages leave unanswered. '
			. 'Match the article type to the keyword\'s search intent. For each keyword, study the pages ranking now and write an article that is more useful, more accurate and more complete than theirs. '
			. 'Never a keyword in keywords.used, nor one that asks the same question as an existing post (check with search-site). Nothing can promise a ranking: aim for real demand, a fair chance to compete, and the best answer.';
	}

	/**
	 * The open slots, as the brief describes them.
	 *
	 * @param list<array<string, mixed>> $slots Slots from the schedule.
	 * @return list<array<string, mixed>>
	 */
	public static function describe_slots( array $slots ): array {
		$types   = MERAF_Blogger_Presets::article_types();
		$guides  = MERAF_Blogger_Presets::article_type_guidance();
		$stages  = MERAF_Blogger_Presets::stages();
		$groups  = MERAF_Blogger_Profile::groups();
		$counted = [];
		$out     = [];

		foreach ( $slots as $slot ) {
			$plan = MERAF_Blogger_Plans::get( (int) $slot['plan_id'] );
			if ( null === $plan ) {
				continue;
			}
			$id = (int) $plan['id'];
			if ( ! isset( $counted[ $id ] ) ) {
				$counted[ $id ] = [
					'reader_group' => MERAF_Blogger_Slots::recent_counts( $id, 'reader_group' ),
					'stage'        => MERAF_Blogger_Slots::recent_counts( $id, 'stage' ),
					'article_type' => MERAF_Blogger_Slots::recent_counts( $id, 'article_type' ),
				];
			}

			$group_keys = array_column( $groups, 'key' );
			if ( [] !== $plan['reader_groups'] ) {
				$group_keys = array_values( array_intersect( $group_keys, $plan['reader_groups'] ) ) ?: array_column( $groups, 'key' );
			}
			$group = self::least_used( $group_keys, $counted[ $id ]['reader_group'], $slot['key'] );
			$stage = self::least_used( $plan['stages'], $counted[ $id ]['stage'], $slot['key'] );
			$type  = self::least_used( $plan['article_types'], $counted[ $id ]['article_type'], $slot['key'] );
			$counted[ $id ]['reader_group'][ $group ] = ( $counted[ $id ]['reader_group'][ $group ] ?? 0 ) + 1;
			$counted[ $id ]['stage'][ $stage ]        = ( $counted[ $id ]['stage'][ $stage ] ?? 0 ) + 1;
			$counted[ $id ]['article_type'][ $type ]  = ( $counted[ $id ]['article_type'][ $type ] ?? 0 ) + 1;

			$group_name = '';
			foreach ( $groups as $candidate ) {
				if ( $candidate['key'] === $group ) {
					$group_name = $candidate['name'];
				}
			}

			$owner      = MERAF_Blogger_Slots::owner_plan( $slot['row'] ?? null );
			$out[]      = [
				'slot'            => $slot['key'],
				'plan'            => $plan['name'],
				'publishes_at'    => wp_date( 'c', (int) $slot['publish_at'] ),
				'language'        => MERAF_Blogger_Settings::language( $plan ),
				'reader_group'    => [
					'key'  => $group,
					'name' => $group_name,
				],
				'stage'           => [
					'key'  => $stage,
					'name' => $stages[ $stage ] ?? $stage,
				],
				'article_type'    => [
					'suggested' => $type,
					'allowed'   => array_map(
						static fn( $key ) => [
							'key'   => $key,
							'name'  => $types[ $key ] ?? $key,
							'means' => $guides[ $key ] ?? '',
						],
						$plan['article_types']
					),
					'rule'      => 'Use the suggested type unless the keyword\'s search intent fits another allowed type better.',
				],
				'length_words'    => [
					'min' => (int) $plan['min_words'],
					'max' => (int) $plan['max_words'],
				],
				'internal_links'  => [
					'min' => (int) $plan['links_min'],
					'max' => (int) $plan['links_max'],
				],
				'sources'         => [
					'min'    => (int) $plan['sources_min'],
					'listed' => (bool) $plan['list_sources'],
				],
				'categories'      => 'fixed' === $plan['category_mode']
					? [
						'mode' => 'fixed',
						'note' => 'The website sets the category; leave category empty.',
					]
					: [
						'mode'        => 'choose',
						'choose_from' => array_values( MERAF_Blogger_Article::category_names( $plan ) ),
					],
				'tags'            => [
					'most'        => (int) $plan['max_tags'],
					'new_allowed' => 'new' === $plan['tags_mode'] ? (int) $plan['new_tags'] : 0,
					'existing'    => self::existing_tags(),
				],
				'images'          => self::slot_images( $plan ),
				'owner_plan'      => null === $owner ? null : $owner + [ 'rule' => 'The owner planned this slot: write about this topic and follow the notes. If focus_keyword is given, it is this article\'s focus keyword.' ],
				'keyword_sources' => $plan['keyword_sources'],
				'seed_topics'     => MERAF_Blogger_Settings::split_lines( (string) $plan['seeds'] ),
				'instructions'    => (string) $plan['instructions'],
			];
		}

		return $out;
	}

	/**
	 * The value used least lately, ties broken the same way for a slot each
	 * time the brief is read.
	 *
	 * @param list<string>       $values The values allowed.
	 * @param array<string, int> $counts How often each was used.
	 * @param string             $key    The slot's key.
	 */
	private static function least_used( array $values, array $counts, string $key ): string {
		if ( [] === $values ) {
			return '';
		}

		$best  = null;
		$score = PHP_INT_MAX;
		foreach ( $values as $value ) {
			$uses = ( $counts[ $value ] ?? 0 ) * 1000 + crc32( $key . '|' . $value ) % 1000;
			if ( $uses < $score ) {
				$best  = $value;
				$score = $uses;
			}
		}

		return (string) $best;
	}

	/**
	 * The website, as the brief describes it.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return array<string, mixed>
	 */
	private static function website( array $settings ): array {
		$type = (string) $settings['site_type'];

		return [
			'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'tagline'   => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'address'   => home_url( '/' ),
			'type'      => '' !== $type ? (string) ( MERAF_Blogger_Presets::get( $type )['name'] ?? $type ) : '',
			'about'     => (string) $settings['about'],
			'region'    => (string) $settings['region'],
			'language'  => '' !== $settings['language'] ? (string) $settings['language'] : get_locale(),
			'time_zone' => wp_timezone_string(),
			'now'       => wp_date( 'c' ),
			'ideas'     => '' !== $type ? (string) ( MERAF_Blogger_Presets::get( $type )['ideas'] ?? '' ) : '',
		];
	}

	/**
	 * The voice: the accepted guide when there is one, and the owner's
	 * settings, which always apply.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return array<string, mixed>
	 */
	private static function voice( array $settings ): array {
		$points   = [
			'we_you'  => 'Write as "we" (the website\'s team) to "you" (the reader).',
			'i_you'   => 'Write as "I" (the named author, a real person) to "you".',
			'neutral' => 'Write in a neutral voice, to "you"; no "we".',
		];
		$levels   = [
			'plain'   => 'Plain: anyone can read it (about a 12-year-old\'s reading level). Short words and sentences.',
			'general' => 'General: an educated adult reader, no jargon without explaining it.',
			'expert'  => 'Expert: readers who know the field; precise terms are fine.',
		];
		$spelling = [
			'auto'   => 'Follow the article\'s language and region.',
			'us'     => 'American English spelling.',
			'uk'     => 'British English spelling (-ise).',
			'oxford' => 'British English spelling with -ize (organize, colour, licence).',
		];

		return array_filter(
			[
				'guide'           => MERAF_Blogger_Profile::voice_text(),
				'tone'            => (string) $settings['tone'],
				'point_of_view'   => $points[ $settings['point_of_view'] ] ?? '',
				'reading_level'   => $levels[ $settings['reading_level'] ] ?? '',
				'spelling'        => $spelling[ $settings['spelling'] ] ?? '',
				'words_to_prefer' => MERAF_Blogger_Settings::lines( 'words_prefer' ),
				'words_never'     => MERAF_Blogger_Settings::lines( 'words_never' ),
				'machine_phrases' => MERAF_Blogger_Settings::lines( 'machine_phrases' ),
			],
			static fn( $value ) => '' !== $value && [] !== $value
		);
	}

	/**
	 * The pages to link to and the call to action.
	 *
	 * @param array<string, mixed> $settings The settings.
	 * @return array<string, mixed>
	 */
	private static function links( array $settings ): array {
		$links = [ 'pages' => MERAF_Blogger_Links::parse_pages( (string) $settings['link_pages'] ) ];

		if ( 'end' === $settings['cta_mode'] && '' !== MERAF_Blogger_Settings::cta_url() ) {
			$links['call_to_action'] = [
				'url'  => MERAF_Blogger_Settings::cta_url(),
				'text' => (string) $settings['cta_text'],
				'how'  => 'End the article with one natural sentence or short paragraph that leads to this, linking to the url (the website checks the link is there). Mention it earlier only where it truly helps the reader.',
			];
		}

		return $links;
	}

	/**
	 * The newest published posts.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function recent_posts(): array {
		$posts = get_posts(
			[
				'post_type'      => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 15,
			]
		);

		return array_map( static fn( $post ) => MERAF_Blogger_Research::describe( $post, true ), $posts );
	}

	/**
	 * The tags that exist, most used first.
	 *
	 * @return list<string>
	 */
	private static function existing_tags(): array {
		static $tags = null;

		if ( null === $tags ) {
			$terms = get_terms(
				[
					'taxonomy'   => 'post_tag',
					'hide_empty' => false,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => 60,
				]
			);
			$tags  = is_array( $terms ) ? array_map( static fn( $term ) => wp_specialchars_decode( $term->name, ENT_QUOTES ), $terms ) : [];
		}

		return $tags;
	}

	/**
	 * A slot's images in the brief: the mode its articles get now, and what
	 * to do about it.
	 *
	 * @param array<string, mixed> $plan The slot's plan.
	 * @return array{mode: string, note: string}
	 */
	private static function slot_images( array $plan ): array {
		$mode   = MERAF_Blogger_Settings::effective_image_mode( $plan );
		$notes  = [
			'none'       => 'No images: leave image out.',
			'media'      => 'Choose a featured image (image) and any images in the text from the Media Library with search-media, each with alt text.' . ( MERAF_Blogger_Title_Card::available() ? ' If no picture fits the article, leave image out: the website then makes a title card from the title.' : '' ),
			'title_card' => 'The website makes the featured image from the title: leave image out.',
		];
		$images = [
			'mode' => $mode,
			'note' => $notes[ $mode ] ?? '',
		];

		/**
		 * Filters a slot's image instructions in the brief: an extension
		 * writes its own mode's note (pictures made by AI), or changes the
		 * Media Library's when it makes a picture where none fits.
		 *
		 * @param array{mode: string, note: string} $images The mode and its note.
		 * @param array<string, mixed>              $plan   The slot's plan.
		 */
		$filtered = apply_filters( 'meraf_blogger_slot_images', $images, $plan );

		return is_array( $filtered ) && isset( $filtered['mode'], $filtered['note'] ) ? [
			'mode' => (string) $filtered['mode'],
			'note' => (string) $filtered['note'],
		] : $images;
	}
}

<?php
/**
 * The website writes by itself (1.5.0, the owner's request of 18 Nov 2026):
 * with OpenAI, Gemini or Claude through Anthropic's API, chosen in Settings,
 * the website fills its plans' slots without a Claude account, through
 * WordPress's own AI Client and the key in Settings → Connectors.
 *
 * It does what a Claude run does, through the same code: the brief, the
 * slot reserved under its lock, the article submitted to the same checks
 * and filed by the same review mode, problems fixed with the same revise.
 * Only the hands differ: here the website asks its provider, a step at a
 * time, from WP-Cron:
 *
 *   choose  the focus keyword (JSON), then reserve the slot with it
 *   research  it on the web (the provider's web search, plain text)
 *   write  the article (JSON), then submit it
 *   fix  what the checks found (JSON), then revise it; twice at most
 *
 * One step per request, each one request to the provider: a step takes up
 * to a few minutes, and WP-Cron runs every due event in one request, so an
 * article's publishing never waits behind more than one. The job is kept in
 * an option between steps, under a MySQL named lock not waited for (WP-Cron's
 * own lock lasts a minute, a step longer). A try is recorded before its
 * request, so one PHP stopped part-way can't repeat for ever: three tries a
 * step, then the job stops, its hold is let go, the owner gets one email,
 * and the writer waits an hour.
 *
 * Sources an article cites are opened before it's submitted: a model
 * without a browser can name an address that doesn't exist, and an address
 * no server answers, or a 404, goes back to the model as a problem.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The website's own writer.
 */
final class MERAF_Blogger_Writer {

	/**
	 * The job being written, the last one's outcome, and when the writer
	 * may start again after a failure.
	 */
	public const OPTION = 'meraf_blogger_writer_job';
	public const LAST   = 'meraf_blogger_writer_last';
	public const PAUSE  = 'meraf_blogger_writer_pause';

	/**
	 * The WP-Cron event that runs the next step.
	 */
	public const EVENT = 'meraf_blogger_write';

	/**
	 * Tries per step and the wait after each failed one; fixing rounds; the
	 * wait after a job fails.
	 */
	public const TRIES       = 3;
	public const WAITS       = [ 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS ];
	public const FIXES       = 2;
	public const PAUSE_AFTER = HOUR_IN_SECONDS;

	/**
	 * Seconds of AI requests (text and pictures) one request may have spent
	 * before a step waits for the next round.
	 */
	public const BUDGET = 150;

	/**
	 * Sources opened per article at most, and how long each may take.
	 */
	private const SOURCES_CHECKED = 12;
	private const SOURCE_TIMEOUT  = 6;

	/**
	 * Refusals of a keyword: another keyword may do. Any other refusal means
	 * the slot itself can't be written now.
	 */
	private const KEYWORD_REFUSALS = [ 'meraf_blogger_keyword_used', 'meraf_blogger_owner_keyword', 'meraf_blogger_no_keyword', 'meraf_blogger_article_type', 'meraf_blogger_stage', 'meraf_blogger_reader_group' ];

	/**
	 * Whether this request ran a step already.
	 *
	 * @var bool
	 */
	private static bool $stepped = false;

	/**
	 * Hooks the step.
	 */
	public static function init(): void {
		add_action( self::EVENT, [ self::class, 'run' ] );
	}

	/**
	 * Who the website's writer is, for holding slots and counting a run:
	 * "ai-openai", "ai-google", "ai-anthropic". At most 32 characters, as
	 * the slots table keeps it.
	 *
	 * @param string|null $provider A provider; the chosen one when null.
	 */
	public static function connection( ?string $provider = null ): string {
		return 'ai-' . ( $provider ?? MERAF_Blogger_Providers::current() );
	}

	/**
	 * Whether a connection key is the website's own writer's.
	 *
	 * @param string $key A connection key.
	 */
	public static function is_writer( string $key ): bool {
		return str_starts_with( $key, 'ai-' );
	}

	/**
	 * The job being written, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function job(): ?array {
		wp_cache_delete( self::OPTION, 'options' );
		$job = get_option( self::OPTION, null );

		return is_array( $job ) && isset( $job['id'], $job['step'], $job['slot'] ) ? $job : null;
	}

	/**
	 * How the last job ended: [ at, result (done, failed, stopped), error,
	 * post_id, keyword, name ], or [].
	 *
	 * @return array<string, mixed>
	 */
	public static function last(): array {
		$last = get_option( self::LAST, [] );

		return is_array( $last ) ? $last : [];
	}

	/**
	 * Until when the writer waits after a failed job (0: it doesn't).
	 */
	public static function paused_until(): int {
		$until = (int) get_option( self::PAUSE, 0 );

		return $until > time() ? $until : 0;
	}

	/**
	 * Forgets that this request ran a step (the tests run many).
	 */
	public static function forget(): void {
		self::$stepped = false;
	}

	/**
	 * Run by the watch every fifteen minutes: the job's next step when it's
	 * due, or a new job when a slot is open.
	 */
	public static function due(): void {
		if ( ! MERAF_Blogger_Providers::uses_api() ) {
			if ( null !== self::job() ) {
				self::run(); // Lets go of a job left from before the switch.
			}
			return;
		}

		$job = self::job();
		if ( null !== $job ? (int) $job['next'] > time() : self::paused_until() > 0 ) {
			return;
		}
		self::run();
	}

	/**
	 * "Write the next article now": the pause after a failure ends, and the
	 * next step runs from WP-Cron within a minute or two.
	 *
	 * @return string '' when asked; otherwise why not: claude, no_model, limit.
	 */
	public static function start_now(): string {
		if ( ! MERAF_Blogger_Providers::uses_api() ) {
			return 'claude';
		}
		MERAF_Blogger_AI::forget();
		if ( ! MERAF_Blogger_AI::available() ) {
			return 'no_model';
		}
		$limit = (int) MERAF_Blogger_Settings::get( 'ai_month_limit' );
		if ( null === self::job() && $limit > 0 && MERAF_Blogger_AI::month()['articles'] >= $limit ) {
			return 'limit';
		}

		delete_option( self::PAUSE );
		$job = self::job();
		if ( null !== $job && (int) $job['next'] > time() ) {
			$job['next'] = time();
			self::save( $job );
		}
		wp_schedule_single_event( time(), self::EVENT, [ 'now-' . time() ] );
		MERAF_Blogger_Log::add( 'writer_asked' );

		return '';
	}

	/**
	 * Stops the job being written, letting go of its slot: the owner's
	 * Stop. An article already sent stays, as a draft or filed.
	 *
	 * @return bool Whether there was a job to stop now (false while a step
	 *              is running: it holds the lock).
	 */
	public static function stop(): bool {
		if ( ! self::lock() ) {
			return false;
		}
		try {
			$job = self::job();
			if ( null === $job ) {
				return false;
			}
			self::abandon( $job, __( 'You stopped it.', 'meraf-automated-blogger' ) );
			return true;
		} finally {
			self::unlock();
		}
	}

	/**
	 * The step, from WP-Cron or the watch: at most one a request.
	 *
	 * @param mixed $why The event's argument (unused: it only keeps events apart).
	 */
	public static function run( $why = '' ): void {
		unset( $why );
		if ( self::$stepped || MERAF_Blogger_AI::request_spent() >= self::BUDGET ) {
			return; // The watch's next round, or the next event, goes on.
		}
		if ( ! self::lock() ) {
			return; // Another process is on a step already.
		}

		self::$stepped = true;
		try {
			self::step();
		} finally {
			self::unlock();
		}
	}

	/**
	 * Runs the job's next step, or starts a job, holding the lock.
	 */
	private static function step(): void {
		$job = self::job();
		if ( ! MERAF_Blogger_Providers::uses_api() ) {
			if ( null !== $job ) {
				self::abandon( $job, __( 'Your AI provider is now Claude, in your Claude account.', 'meraf-automated-blogger' ) );
			}
			return;
		}
		if ( null !== $job && MERAF_Blogger_Providers::current() !== $job['provider'] ) {
			self::abandon( $job, __( 'Your AI provider was changed.', 'meraf-automated-blogger' ) );
			$job = null;
		}

		MERAF_Blogger_AI::forget();
		$found = MERAF_Blogger_AI::resolve();
		if ( null === $found ) {
			return; // The provider's tab says what's missing.
		}

		if ( null === $job ) {
			if ( self::paused_until() > 0 ) {
				return;
			}
			$job = self::start( $found );
			if ( null === $job ) {
				return;
			}
		}
		if ( (int) $job['next'] > time() + 5 ) {
			return;
		}

		MERAF_Blogger_Auth::act_as( self::connection(), $found['name'] );
		try {
			$job = match ( $job['step'] ) {
				'research' => self::research( $job ),
				'write'    => self::write( $job ),
				'fix'      => self::fix( $job ),
				default    => self::choose( $job ),
			};
		} finally {
			MERAF_Blogger_Auth::stop_acting();
		}

		if ( null !== $job ) {
			self::save( $job );
			wp_schedule_single_event( max( time(), (int) $job['next'] ), self::EVENT, [ $job['id'] . '-' . $job['step'] . '-' . (int) $job['tries'] ] );
		}
	}

	/**
	 * Starts a job for the next open slot, if any, within this month's
	 * limit.
	 *
	 * @param array<string, string> $found The model.
	 * @return array<string, mixed>|null
	 */
	private static function start( array $found ): ?array {
		$brief = MERAF_Blogger_Brief::build( self::connection() );
		if ( 'ready' !== $brief['status'] || [] === $brief['open_slots'] ) {
			return null;
		}

		if ( ! MERAF_Blogger_AI::take_article() ) {
			$limit = (int) MERAF_Blogger_Settings::get( 'ai_month_limit' );
			if ( MERAF_Blogger_AI::tell_limit_once() ) {
				MERAF_Blogger_Log::add( 'writer_limit', [ 'limit' => $limit ] );
				MERAF_Blogger_Notify::writer_limit( $limit );
			}
			return null;
		}

		$slot = (array) $brief['open_slots'][0];
		$job  = [
			'id'           => wp_generate_password( 12, false, false ),
			'provider'     => $found['provider'],
			'model'        => $found['model'],
			'name'         => $found['name'],
			'slot'         => (string) $slot['slot'],
			'slot_brief'   => $slot,
			'step'         => 'choose',
			'tries'        => 0,
			'next'         => time(),
			'started'      => time(),
			'keyword'      => '',
			'topic'        => '',
			'reader_group' => (string) ( $slot['reader_group']['key'] ?? '' ),
			'stage'        => (string) ( $slot['stage']['key'] ?? '' ),
			'article_type' => (string) ( $slot['article_type']['suggested'] ?? '' ),
			'refused'      => [],
			'notes'        => '',
			'article'      => [],
			'post_id'      => 0,
			'fixes'        => 0,
			'problems'     => [],
			'error'        => '',
			'tokens'       => 0,
		];
		self::save( $job );
		MERAF_Blogger_Log::add(
			'writer_started',
			[
				'slot' => $job['slot'],
				'plan' => (string) ( $slot['plan'] ?? '' ),
			]
		);

		return $job;
	}

	/**
	 * Chooses the focus keyword and reserves the slot with it; a keyword the
	 * owner planned for the slot is reserved as it is.
	 *
	 * @param array<string, mixed> $job The job.
	 * @return array<string, mixed>|null
	 */
	private static function choose( array $job ): ?array {
		$slot  = (array) $job['slot_brief'];
		$owner = is_array( $slot['owner_plan'] ?? null ) ? $slot['owner_plan'] : [];

		if ( '' !== (string) ( $owner['focus_keyword'] ?? '' ) ) {
			$candidates = [
				[
					'focus_keyword' => (string) $owner['focus_keyword'],
					'topic'         => (string) ( $owner['topic'] ?? '' ),
				],
			];
		} else {
			$job    = self::try_once( $job );
			$answer = MERAF_Blogger_AI::json( MERAF_Blogger_Writer_Prompts::system(), MERAF_Blogger_Writer_Prompts::choose( MERAF_Blogger_Brief::build( self::connection() ), $slot, (array) $job['refused'] ), MERAF_Blogger_Schemas::choice( $slot ) );
			if ( is_wp_error( $answer ) ) {
				return self::failed_try( $job, $answer->get_error_message() );
			}
			$job['tokens'] += $answer['tokens'];
			$data           = $answer['data'];
			$candidates     = array_slice( array_values( array_filter( (array) ( $data['candidates'] ?? [] ), 'is_array' ) ), 0, 3 );
			foreach ( [ 'reader_group', 'stage', 'article_type' ] as $field ) {
				if ( '' !== (string) ( $data[ $field ] ?? '' ) ) {
					$job[ $field ] = sanitize_key( (string) $data[ $field ] );
				}
			}
		}

		foreach ( $candidates as $candidate ) {
			$keyword = trim( (string) ( $candidate['focus_keyword'] ?? '' ) );
			$held    = self::reserve( $job, $keyword, (string) ( $candidate['topic'] ?? '' ) );
			if ( is_wp_error( $held ) && in_array( $held->get_error_code(), [ 'meraf_blogger_article_type', 'meraf_blogger_stage', 'meraf_blogger_reader_group' ], true ) ) {
				// The model chose something the plan doesn't write: the
				// slot's own suggestion stands, and the keyword is tried again.
				$job['reader_group'] = (string) ( $slot['reader_group']['key'] ?? '' );
				$job['stage']        = (string) ( $slot['stage']['key'] ?? '' );
				$job['article_type'] = (string) ( $slot['article_type']['suggested'] ?? '' );
				$held                = self::reserve( $job, $keyword, (string) ( $candidate['topic'] ?? '' ) );
			}
			if ( ! is_wp_error( $held ) ) {
				$job['keyword'] = (string) $held['focus_keyword'];
				$job['topic']   = MERAF_Blogger_Settings::text( $candidate['topic'] ?? '', 255 );
				return self::next( $job, 'research' );
			}
			if ( ! in_array( $held->get_error_code(), self::KEYWORD_REFUSALS, true ) ) {
				if ( 'meraf_blogger_busy' === $held->get_error_code() ) {
					return self::failed_try( $job, $held->get_error_message() );
				}
				self::abandon( $job, $held->get_error_message() );
				return null;
			}
			$job['refused'][] = '' !== $keyword ? $keyword . ': ' . $held->get_error_message() : $held->get_error_message();
		}

		if ( [] !== $owner && '' !== (string) ( $owner['focus_keyword'] ?? '' ) ) {
			// The owner's keyword can't be written (already used): only the
			// owner can change it.
			self::fail( $job, (string) end( $job['refused'] ) );
			return null;
		}

		$job['refused'] = array_slice( (array) $job['refused'], -9 );
		return self::failed_try( $job, __( 'Every keyword the AI provider proposed was refused.', 'meraf-automated-blogger' ) );
	}

	/**
	 * Reserves the job's slot for a keyword, through the reserve-slot tool.
	 *
	 * @param array<string, mixed> $job     The job.
	 * @param string               $keyword The focus keyword.
	 * @param string               $topic   The angle.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function reserve( array $job, string $keyword, string $topic ) {
		return MERAF_Blogger_Tools::reserve_slot(
			[
				'slot'          => $job['slot'],
				'focus_keyword' => $keyword,
				'topic'         => $topic,
				'reader_group'  => $job['reader_group'],
				'stage'         => $job['stage'],
				'article_type'  => $job['article_type'],
			]
		);
	}

	/**
	 * Researches the keyword with the provider's web search.
	 *
	 * @param array<string, mixed> $job The job.
	 * @return array<string, mixed>|null
	 */
	private static function research( array $job ): ?array {
		$job    = self::try_once( $job );
		$answer = MERAF_Blogger_AI::research( MERAF_Blogger_Writer_Prompts::system(), MERAF_Blogger_Writer_Prompts::research( MERAF_Blogger_Brief::build( self::connection() ), $job ) );
		if ( is_wp_error( $answer ) ) {
			return self::failed_try( $job, $answer->get_error_message() );
		}

		$job['tokens'] += $answer['tokens'];
		$job['notes']   = mb_substr( $answer['text'], 0, MERAF_Blogger_Writer_Prompts::NOTES_MAX );
		MERAF_Blogger_Log::add(
			'writer_researched',
			[
				'keyword' => $job['keyword'],
				'seconds' => $answer['seconds'],
			]
		);

		return self::next( $job, 'write' );
	}

	/**
	 * Writes the article and sends it.
	 *
	 * @param array<string, mixed> $job The job.
	 * @return array<string, mixed>|null
	 */
	private static function write( array $job ): ?array {
		$job    = self::try_once( $job );
		$brief  = MERAF_Blogger_Brief::build( self::connection() );
		$answer = MERAF_Blogger_AI::json( MERAF_Blogger_Writer_Prompts::system(), MERAF_Blogger_Writer_Prompts::write( $brief, $job, self::context( $brief, $job ) ), MERAF_Blogger_Schemas::article() );
		if ( is_wp_error( $answer ) ) {
			return self::failed_try( $job, $answer->get_error_message() );
		}

		$job['tokens'] += $answer['tokens'];
		$job['article'] = (array) MERAF_Blogger_Schemas::prune( $answer['data'] );

		return self::send( $job );
	}

	/**
	 * Fixes what the website's checks found, and sends it again.
	 *
	 * @param array<string, mixed> $job The job.
	 * @return array<string, mixed>|null
	 */
	private static function fix( array $job ): ?array {
		$job    = self::try_once( $job );
		$brief  = MERAF_Blogger_Brief::build( self::connection() );
		$answer = MERAF_Blogger_AI::json( MERAF_Blogger_Writer_Prompts::system(), MERAF_Blogger_Writer_Prompts::fix( $brief, $job, self::context( $brief, $job ), (array) $job['problems'] ), MERAF_Blogger_Schemas::article() );
		if ( is_wp_error( $answer ) ) {
			return self::failed_try( $job, $answer->get_error_message() );
		}

		$job['tokens'] += $answer['tokens'];
		$job['article'] = (array) MERAF_Blogger_Schemas::prune( $answer['data'] );
		++$job['fixes'];

		return self::send( $job );
	}

	/**
	 * Opens the article's sources, then submits it (or revises the post sent
	 * before), and finishes or asks for fixes.
	 *
	 * @param array<string, mixed> $job The job, with its article.
	 * @return array<string, mixed>|null
	 */
	private static function send( array $job ): ?array {
		$dead = self::dead_sources( (array) ( $job['article']['sources'] ?? [] ), $job );
		if ( [] !== $dead && $job['fixes'] < self::FIXES ) {
			$job['problems'] = array_values( $dead );
			return self::next( $job, 'fix' );
		}
		if ( [] !== $dead ) {
			// No fixing round left: the sources that don't open are left
			// out, and the owner is told; too few sources is then a problem
			// the checks report, and the article waits as a draft.
			$job['article']['sources']        = array_values( array_filter( (array) $job['article']['sources'], static fn( $source ) => ! isset( $dead[ (string) ( $source['url'] ?? '' ) ] ) ) );
			$job['article']['note_for_owner'] = trim( (string) ( $job['article']['note_for_owner'] ?? '' ) . ' The website left out sources it couldn\'t open: ' . implode( ', ', array_keys( $dead ) ) . '.' );
		}

		if ( (int) $job['post_id'] > 0 ) {
			// Every field, the empty ones too: revise-post keeps a field it
			// isn't sent, and a FAQ the model took out must go.
			$result = MERAF_Blogger_Publisher::revise( [ 'post_id' => (int) $job['post_id'] ] + self::every_field( $job['article'] ) );
		} else {
			$result = MERAF_Blogger_Publisher::submit(
				$job['article'] + [
					'slot'          => $job['slot'],
					'focus_keyword' => $job['keyword'],
					'reader_group'  => $job['reader_group'],
					'stage'         => $job['stage'],
					'article_type'  => $job['article_type'],
				]
			);
		}

		if ( is_wp_error( $result ) ) {
			if ( in_array( $result->get_error_code(), [ 'meraf_blogger_post_failed', 'meraf_blogger_no_author' ], true ) ) {
				self::fail( $job, $result->get_error_message() );
			} else {
				// The slot was lost, filled or switched off meanwhile, or a
				// person edited the article: nothing to fix here.
				self::abandon( $job, $result->get_error_message() );
			}
			return null;
		}

		$job['post_id'] = (int) $result['post_id'];
		if ( 'needs_changes' === $result['status'] && $job['fixes'] < self::FIXES ) {
			$job['problems'] = array_values( array_map( 'strval', (array) $result['problems'] ) );
			return self::next( $job, 'fix' );
		}

		self::finish( $job, $result );
		return null;
	}

	/**
	 * An article with every field the tools take, empty where the model
	 * left it empty.
	 *
	 * @param array<string, mixed> $article A pruned article.
	 * @return array<string, mixed>
	 */
	private static function every_field( array $article ): array {
		$full = [];
		foreach ( MERAF_Blogger_Article::field_schemas() as $name => $schema ) {
			if ( array_key_exists( $name, $article ) ) {
				$full[ $name ] = $article[ $name ];
				continue;
			}
			$full[ $name ] = match ( $schema['type'] ?? 'string' ) {
				'array'  => [],
				'object' => 'image' === $name ? null : [],
				default  => '',
			};
		}

		return $full;
	}

	/**
	 * What writing and fixing read besides the brief: this website's pages
	 * to link to (the brief's own, then what the keyword finds), and the
	 * Media Library's pictures when the slot takes them from there.
	 *
	 * @param array<string, mixed> $brief The brief.
	 * @param array<string, mixed> $job   The job.
	 * @return array{pages: list<array<string, string>>, media: list<array<string, mixed>>}
	 */
	private static function context( array $brief, array $job ): array {
		$pages = [];
		foreach ( (array) ( $brief['links']['pages'] ?? [] ) as $page ) {
			$pages[ (string) $page['url'] ] = [
				'url'   => (string) $page['url'],
				'title' => (string) ( $page['label'] ?? '' ),
			];
		}

		// Searched by the keyword, then by its longer words: WordPress's
		// search wants every word, and a long keyword finds nothing.
		$words   = array_filter( preg_split( '/\s+/u', (string) $job['keyword'] ) ?: [], static fn( $word ) => mb_strlen( $word ) > 3 );
		$queries = array_slice( array_unique( array_merge( [ (string) $job['keyword'] ], array_values( $words ) ) ), 0, 4 );
		foreach ( $queries as $query ) {
			foreach ( self::search( $query ) as $page ) {
				$pages[ $page['url'] ] = $page;
			}
			if ( count( $pages ) >= 15 ) {
				break;
			}
		}
		foreach ( (array) ( $brief['recent_posts'] ?? [] ) as $post ) {
			if ( count( $pages ) >= 20 ) {
				break;
			}
			if ( '' !== (string) ( $post['url'] ?? '' ) ) {
				$pages[ (string) $post['url'] ] = [
					'url'   => (string) $post['url'],
					'title' => (string) ( $post['title'] ?? '' ),
				];
			}
		}

		$media = [];
		if ( 'media' === ( $job['slot_brief']['images']['mode'] ?? '' ) ) {
			$found = MERAF_Blogger_Research::search_media(
				[
					'query' => (string) $job['keyword'],
					'limit' => 10,
				]
			);
			if ( is_array( $found ) ) {
				foreach ( (array) $found['images'] as $image ) {
					$media[] = array_intersect_key( (array) $image, array_flip( [ 'media_id', 'title', 'alt', 'caption' ] ) );
				}
			}
		}

		return [
			'pages' => array_values( array_slice( $pages, 0, 20 ) ),
			'media' => $media,
		];
	}

	/**
	 * This website's published pages for some words, as links.
	 *
	 * @param string $query Words.
	 * @return list<array{url: string, title: string, summary: string}>
	 */
	private static function search( string $query ): array {
		$found = new WP_Query(
			[
				'post_type'              => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'            => 'publish',
				's'                      => $query,
				'posts_per_page'         => 8,
				'has_password'           => false,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
			]
		);

		$pages = [];
		foreach ( $found->posts as $post ) {
			$about   = MERAF_Blogger_Research::describe( $post, true );
			$pages[] = [
				'url'     => (string) ( $about['url'] ?? '' ),
				'title'   => (string) ( $about['title'] ?? '' ),
				'summary' => (string) ( $about['summary'] ?? '' ),
			];
		}

		return array_values( array_filter( $pages, static fn( $page ) => '' !== $page['url'] ) );
	}

	/**
	 * The sources that don't open, as problems for the model: an address
	 * no server answers for, or a 404 or 410. Not a timeout, a firewall's
	 * 403 or a server error: those aren't proof the page doesn't exist.
	 *
	 * @param list<array<string, mixed>> $sources The article's sources.
	 * @param array<string, mixed>       $job     The job, whose earlier checks are kept a round.
	 * @return array<string, string> url => problem.
	 */
	private static function dead_sources( array $sources, array &$job ): array {
		/**
		 * Filters whether the website opens the sources an article written
		 * by its AI provider cites, before submitting it.
		 *
		 * @param bool $check Whether to check. Default true.
		 */
		if ( ! apply_filters( 'meraf_blogger_check_sources', true ) ) {
			return [];
		}

		$dead    = [];
		$checked = (array) ( $job['checked'] ?? [] );
		foreach ( array_slice( $sources, 0, self::SOURCES_CHECKED ) as $source ) {
			$url = trim( (string) ( $source['url'] ?? '' ) );
			if ( '' === $url || isset( $dead[ $url ] ) ) {
				continue;
			}
			// Opened once a job: a fixing round keeps most of its sources.
			$why             = $checked[ $url ] ?? self::unreachable( $url );
			$checked[ $url ] = $why;
			if ( '' !== $why ) {
				$dead[ $url ] = sprintf( 'The source "%1$s" (%2$s) couldn\'t be opened (%3$s). Replace it with a page your research found, or leave out what it supports.', (string) ( $source['title'] ?? '' ), $url, $why );
			}
		}
		$job['checked'] = array_slice( $checked, -40, null, true );

		return $dead;
	}

	/**
	 * Why an address doesn't open, or '' when it does (or may).
	 *
	 * @param string $url An address.
	 */
	private static function unreachable( string $url ): string {
		$args     = [
			'timeout'             => self::SOURCE_TIMEOUT,
			'redirection'         => 4,
			'limit_response_size' => 65536,
		];
		$response = wp_safe_remote_head( $url, $args );
		if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), [ 403, 404, 405, 501 ], true ) ) {
			// Some servers answer HEAD differently from a reader's GET.
			$response = wp_safe_remote_get( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			// Only a name no server answers for, or an address WordPress
			// refuses to open (a private one), says the page isn't there.
			return 1 === preg_match( '/resolve host|could not resolve|name or service not known|connection refused|valid URL was not provided/i', $response->get_error_message() ) ? 'no server answers at that address' : '';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return in_array( $code, [ 404, 410 ], true ) ? sprintf( 'HTTP %d', $code ) : '';
	}

	/**
	 * Records a try before its request: a PHP stopped part-way counts.
	 *
	 * @param array<string, mixed> $job The job.
	 * @return array<string, mixed>
	 */
	private static function try_once( array $job ): array {
		++$job['tries'];
		$job['next'] = time() + ( self::WAITS[ $job['tries'] - 1 ] ?? HOUR_IN_SECONDS );
		self::save( $job );

		return $job;
	}

	/**
	 * A step that failed: tried again after its wait, or the job stops
	 * after the last try.
	 *
	 * @param array<string, mixed> $job     The job, with this try counted.
	 * @param string               $message What went wrong.
	 * @return array<string, mixed>|null
	 */
	private static function failed_try( array $job, string $message ): ?array {
		$job['error'] = mb_substr( $message, 0, 500 );
		MERAF_Blogger_Log::add(
			'writer_error',
			[
				'step'    => $job['step'],
				'try'     => $job['tries'],
				'message' => mb_substr( $message, 0, 300 ),
			],
			(int) $job['post_id']
		);
		if ( $job['tries'] >= self::TRIES ) {
			self::fail( $job, $message );
			return null;
		}

		return $job;
	}

	/**
	 * Moves the job on to a step.
	 *
	 * @param array<string, mixed> $job  The job.
	 * @param string               $step The next step.
	 * @return array<string, mixed>
	 */
	private static function next( array $job, string $step ): array {
		$job['step']  = $step;
		$job['tries'] = 0;
		$job['next']  = time();
		$job['error'] = '';

		return $job;
	}

	/**
	 * The article is filed (or waits with problems the fixes didn't solve):
	 * the job is done, and the next open slot is looked at in a minute.
	 *
	 * @param array<string, mixed> $job    The job.
	 * @param array<string, mixed> $result Publisher's answer.
	 */
	private static function finish( array $job, array $result ): void {
		delete_option( self::OPTION );
		update_option(
			self::LAST,
			[
				'at'      => time(),
				'result'  => 'done',
				'status'  => (string) $result['status'],
				'post_id' => (int) $result['post_id'],
				'keyword' => (string) $job['keyword'],
				'name'    => (string) $job['name'],
				'tokens'  => (int) $job['tokens'],
				'error'   => '',
			],
			false
		);
		MERAF_Blogger_Log::add(
			'writer_done',
			[
				'status'   => (string) $result['status'],
				'keyword'  => (string) $job['keyword'],
				'words'    => (int) $result['words'],
				'problems' => count( (array) $result['problems'] ),
				'fixes'    => (int) $job['fixes'],
				'tokens'   => (int) $job['tokens'],
			],
			(int) $result['post_id']
		);
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::EVENT, [ 'after-' . $job['id'] ] );
	}

	/**
	 * The job stops after its last try: its slot is let go, the owner gets
	 * one email, and the writer waits an hour.
	 *
	 * @param array<string, mixed> $job     The job.
	 * @param string               $message Why.
	 */
	private static function fail( array $job, string $message ): void {
		self::end( $job, 'failed', $message );
		update_option( self::PAUSE, time() + self::PAUSE_AFTER, false );
		MERAF_Blogger_Log::add(
			'writer_failed',
			[
				'step'    => $job['step'],
				'message' => mb_substr( $message, 0, 300 ),
			],
			(int) $job['post_id']
		);
		MERAF_Blogger_Notify::writer_failed( $message, $job );
	}

	/**
	 * The job stops for a reason that isn't a failure (the slot was taken,
	 * the provider changed, the owner pressed Stop): no email, no wait.
	 *
	 * @param array<string, mixed> $job The job.
	 * @param string               $why Why.
	 */
	private static function abandon( array $job, string $why ): void {
		self::end( $job, 'stopped', $why );
		MERAF_Blogger_Log::add(
			'writer_stopped',
			[
				'slot'   => $job['slot'],
				'reason' => mb_substr( $why, 0, 300 ),
			],
			(int) $job['post_id']
		);
	}

	/**
	 * Ends a job: its hold let go, the month's count given back when nothing
	 * was written, and how it ended kept for the screen.
	 *
	 * @param array<string, mixed> $job    The job.
	 * @param string               $result failed or stopped.
	 * @param string               $why    Why.
	 */
	private static function end( array $job, string $result, string $why ): void {
		MERAF_Blogger_Slots::let_go( (string) $job['slot'], self::connection( (string) $job['provider'] ) );
		if ( 0 === (int) $job['post_id'] ) {
			MERAF_Blogger_AI::give_back_article();
		}
		delete_option( self::OPTION );
		update_option(
			self::LAST,
			[
				'at'      => time(),
				'result'  => $result,
				'status'  => '',
				'post_id' => (int) $job['post_id'],
				'keyword' => (string) $job['keyword'],
				'name'    => (string) $job['name'],
				'tokens'  => (int) $job['tokens'],
				'error'   => mb_substr( $why, 0, 500 ),
			],
			false
		);
	}

	/**
	 * Stores the job.
	 *
	 * @param array<string, mixed> $job The job.
	 */
	private static function save( array $job ): void {
		update_option( self::OPTION, $job, false );
	}

	/**
	 * Takes the writer's lock, not waited for.
	 */
	private static function lock(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', self::lock_name() ) );
	}

	/**
	 * Lets go of the writer's lock.
	 */
	private static function unlock(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name() ) );
	}

	/**
	 * The lock's name: server-wide, so it carries this database and table
	 * prefix (dev and qrsvp.pro share a prefix).
	 */
	public static function lock_name(): string {
		global $wpdb;

		return 'meraf_blogger_writer_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}
}

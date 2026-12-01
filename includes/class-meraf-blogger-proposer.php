<?php
/**
 * "Generate with OpenAI" (or Gemini, or Claude through Anthropic's API;
 * 1.5.0): the voice guide, the readers, the words and facts and the
 * keywords, proposed by the AI provider in Settings → Connectors when the
 * website writes by itself.
 *
 * The website does what Claude does when the owner sends "Generate with
 * Claude"'s request in a chat: it reads the website, researches the niche
 * on the web, and saves its proposal through the same tool handlers
 * (save-voice-guide…), where it waits for the owner as Claude's does. Two
 * requests, a WP-Cron event each: research with web search, then the
 * proposal in JSON. The page waits as it waits for Claude
 * (MERAF_Blogger_Generate::status()).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Proposals made through the website.
 */
final class MERAF_Blogger_Proposer {

	/**
	 * The jobs: [ kind => job ].
	 */
	public const OPTION = 'meraf_blogger_proposal_jobs';

	/**
	 * The WP-Cron event that runs a job's next step (its kind).
	 */
	public const EVENT = 'meraf_blogger_propose';

	/**
	 * Tries per step, and the wait after a failed one: the owner is waiting.
	 */
	public const TRIES = 3;
	public const WAIT  = 2 * MINUTE_IN_SECONDS;

	/**
	 * The proposal tools' handlers.
	 */
	private const HANDLERS = [
		'voice'    => [ MERAF_Blogger_Profile::class, 'propose_voice' ],
		'readers'  => [ MERAF_Blogger_Profile::class, 'propose_audience' ],
		'words'    => [ MERAF_Blogger_Profile::class, 'propose_words' ],
		'keywords' => [ MERAF_Blogger_Keywords::class, 'propose' ],
	];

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
	 * Asks for a proposal: its research starts on the next WP-Cron run.
	 *
	 * @param string $kind      A key of MERAF_Blogger_Generate::KINDS.
	 * @param bool   $scheduled Research again on a schedule (1.6.0): an update of what the website has.
	 * @return true|WP_Error
	 */
	public static function queue( string $kind, bool $scheduled = false ) {
		if ( ! isset( self::HANDLERS[ $kind ] ) ) {
			return new WP_Error( 'meraf_blogger_kind', __( 'There is nothing of that kind to generate.', 'meraf-automated-blogger' ) );
		}
		MERAF_Blogger_AI::forget();
		if ( ! MERAF_Blogger_Providers::uses_api() || ! MERAF_Blogger_AI::available() ) {
			return new WP_Error(
				'meraf_blogger_no_model',
				/* translators: %s: an AI's name */
				sprintf( __( '%s isn’t set up yet: follow the steps on its Connect tab first.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() )
			);
		}

		$jobs          = self::jobs();
		$jobs[ $kind ] = [
			'step'      => 'research',
			'tries'     => 0,
			'next'      => time(),
			'started'   => time(),
			'notes'     => '',
			'error'     => '',
			'scheduled' => $scheduled,
		];
		update_option( self::OPTION, $jobs, false );
		wp_schedule_single_event( time(), self::EVENT, [ $kind, 'research-' . time() ] );

		return true;
	}

	/**
	 * How a kind's request stands: running, or failed with the provider's
	 * words.
	 *
	 * @param string $kind A kind.
	 * @return array{running: bool, error: string}
	 */
	public static function status( string $kind ): array {
		$job = self::jobs()[ $kind ] ?? null;

		return [
			'running' => is_array( $job ) && 'failed' !== $job['step'],
			'error'   => is_array( $job ) && 'failed' === $job['step'] ? (string) $job['error'] : '',
		];
	}

	/**
	 * Run by the watch: proposals whose step is due (an event WP-Cron missed).
	 */
	public static function due(): void {
		foreach ( self::jobs() as $kind => $job ) {
			if ( 'failed' !== $job['step'] && (int) $job['next'] <= time() ) {
				self::run( (string) $kind );
				return;
			}
		}
	}

	/**
	 * A job's next step: at most one a request, under the kind's lock.
	 *
	 * @param mixed $kind A kind.
	 * @param mixed $why  The event's second argument (unused: it only keeps events apart).
	 */
	public static function run( $kind = '', $why = '' ): void {
		unset( $why );
		$kind = sanitize_key( (string) $kind );
		if ( self::$stepped || ! isset( self::HANDLERS[ $kind ] ) || MERAF_Blogger_AI::request_spent() >= MERAF_Blogger_Writer::BUDGET ) {
			return;
		}

		global $wpdb;
		$lock = 'meraf_blogger_propose_' . md5( DB_NAME . '|' . $wpdb->prefix . '|' . $kind );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) {
			return;
		}

		self::$stepped = true;
		try {
			self::step( $kind );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}
	}

	/**
	 * Forgets that this request ran a step (the tests run many).
	 */
	public static function forget(): void {
		self::$stepped = false;
	}

	/**
	 * The step, holding the lock.
	 *
	 * @param string $kind A kind.
	 */
	private static function step( string $kind ): void {
		$job = self::jobs()[ $kind ] ?? null;
		if ( ! is_array( $job ) || 'failed' === $job['step'] || (int) $job['next'] > time() + 5 ) {
			return;
		}
		MERAF_Blogger_AI::forget();
		$found = MERAF_Blogger_AI::resolve();
		if ( ! MERAF_Blogger_Providers::uses_api() || null === $found ) {
			self::save( $kind, null );
			return;
		}

		// The try is recorded before the request.
		++$job['tries'];
		$job['next'] = time() + self::WAIT;
		self::save( $kind, $job );

		$context = self::context( $kind, ! empty( $job['scheduled'] ) );
		$system  = MERAF_Blogger_Writer_Prompts::system();
		if ( 'research' === $job['step'] ) {
			$answer = MERAF_Blogger_AI::research( $system, MERAF_Blogger_Writer_Prompts::proposal_research( $kind, $context ) );
			if ( ! is_wp_error( $answer ) ) {
				$job = array_merge(
					$job,
					[
						'step'  => 'propose',
						'tries' => 0,
						'next'  => time(),
						'notes' => mb_substr( $answer['text'], 0, MERAF_Blogger_Writer_Prompts::NOTES_MAX ),
						'error' => '',
					]
				);
				self::save( $kind, $job );
				wp_schedule_single_event( time(), self::EVENT, [ $kind, 'propose-' . time() ] );
				return;
			}
		} else {
			$answer = MERAF_Blogger_AI::json( $system, MERAF_Blogger_Writer_Prompts::proposal( $kind, (string) $job['notes'], $context ), MERAF_Blogger_Schemas::proposal( $kind ) );
			if ( ! is_wp_error( $answer ) ) {
				MERAF_Blogger_Auth::act_as( MERAF_Blogger_Writer::connection(), $found['name'] );
				try {
					call_user_func( self::HANDLERS[ $kind ], MERAF_Blogger_Schemas::prune( $answer['data'] ) );
				} finally {
					MERAF_Blogger_Auth::stop_acting();
				}
				self::save( $kind, null );
				return;
			}
		}

		$job['error'] = mb_substr( $answer->get_error_message(), 0, 500 );
		MERAF_Blogger_Log::add(
			'proposal_error',
			[
				'kind'    => $kind,
				'try'     => $job['tries'],
				'message' => mb_substr( $job['error'], 0, 300 ),
			]
		);
		if ( $job['tries'] >= self::TRIES ) {
			$job['step'] = 'failed';
		} else {
			wp_schedule_single_event( $job['next'], self::EVENT, [ $kind, $job['step'] . '-' . $job['next'] ] );
		}
		self::save( $kind, $job );
	}

	/**
	 * What the website gives the provider for a kind: the website, its own
	 * words, and for keywords what the brief says about keywords; for a
	 * scheduled update, also what it has now (MERAF_Blogger_Refresh).
	 *
	 * @param string $kind      A kind.
	 * @param bool   $scheduled Research again on a schedule.
	 * @return array<string, mixed>
	 */
	private static function context( string $kind, bool $scheduled = false ): array {
		$samples = MERAF_Blogger_Research::site_samples();
		$context = [
			'website' => $samples['website'] + [
				'type'     => (string) MERAF_Blogger_Settings::get( 'site_type' ),
				'language' => MERAF_Blogger_Settings::language( [] ),
			],
			'owner'   => $samples['owner'],
		];

		if ( 'keywords' === $kind ) {
			$brief               = MERAF_Blogger_Brief::build( MERAF_Blogger_Writer::connection() );
			$context['plans']    = array_map(
				static fn( $plan ) => [
					'name'        => $plan['name'],
					'seed_topics' => MERAF_Blogger_Settings::split_lines( (string) $plan['seeds'] ),
				],
				array_values( MERAF_Blogger_Plans::enabled() )
			);
			$context['readers']  = $brief['readers'];
			$context['keywords'] = [
				'keywords_used'  => array_column( (array) $brief['keywords']['used'], 'keyword' ),
				'search_console' => $brief['keywords']['search_console'],
				'owner_list'     => $brief['keywords']['owner_list'],
			];
			$context['recent_posts'] = array_column( (array) $brief['recent_posts'], 'title' );
		} else {
			$context['samples'] = $samples['samples'];
		}
		/**
		 * Filters what the website gives its AI provider for a proposal: an
		 * extension adds what's saved now (`current`) to a scheduled one, so
		 * only what's new comes back.
		 *
		 * @param array<string, mixed> $context   What's given.
		 * @param string               $kind      keywords, words, readers or voice.
		 * @param bool                 $scheduled Whether an extension queued it (MERAF_Blogger_Proposer::queue()).
		 */
		$filtered = apply_filters( 'meraf_blogger_proposal_context', $context, $kind, $scheduled );

		return is_array( $filtered ) ? $filtered : $context;
	}

	/**
	 * The jobs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function jobs(): array {
		wp_cache_delete( self::OPTION, 'options' );
		$jobs = get_option( self::OPTION, [] );

		return is_array( $jobs ) ? array_filter( $jobs, static fn( $job ) => is_array( $job ) && isset( $job['step'] ) ) : [];
	}

	/**
	 * Stores one kind's job, or takes it out.
	 *
	 * @param string                    $kind A kind.
	 * @param array<string, mixed>|null $job  The job, or null.
	 */
	private static function save( string $kind, ?array $job ): void {
		$jobs = self::jobs();
		if ( null === $job ) {
			unset( $jobs[ $kind ] );
		} else {
			$jobs[ $kind ] = $job;
		}
		update_option( self::OPTION, $jobs, false );
	}
}

<?php
/**
 * Text from the AI provider in WordPress's Settings → Connectors (1.5.0):
 * the model that researches and writes when the website writes by itself,
 * found and asked through WordPress's own AI Client. The plugin never holds
 * the key.
 *
 * Two kinds of request, never mixed: research with the provider's web
 * search, answered in plain text; and an answer in JSON to a schema
 * (MERAF_Blogger_Schemas), with no tools. Gemini 2.5 refuses a JSON schema
 * together with Google Search, and Anthropic's structured outputs don't
 * take citations, which its web search adds; two requests work everywhere.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Tools\DTO\WebSearch;

/**
 * The text model.
 */
final class MERAF_Blogger_AI {

	/**
	 * This month's use: [ month => 'Y-m', articles => int, tokens => int,
	 * told => bool ].
	 */
	public const MONTH_OPTION = 'meraf_blogger_ai_month';

	/**
	 * How long one request may take: a researched answer with web search,
	 * or a long article from a reasoning model, takes minutes.
	 */
	public const TIMEOUT = 300;

	/**
	 * The most tokens an answer may have. Anthropic requires a number (its
	 * provider's default, 4,096, cuts an article off); 16,000 holds a long
	 * article in JSON with room for a model's reasoning.
	 */
	public const MAX_TOKENS = 16000;

	/**
	 * Models that list text generation but don't write articles: music,
	 * speech, pictures, embeddings, agents and robots (Google's list on dev,
	 * 18 Nov 2026, offered "Lyria", "Robotics" and the "Nano Banana" picture
	 * models as text models).
	 */
	private const NOT_WRITERS = '/(image|imagen|banana|tts|audio|transcribe|speech|embed|lyria|music|robotics|computer-use|realtime|deep-research|antigravity|dall-e|whisper|moderation|codex|veo)/i';

	/**
	 * The model found for this request, or false for none.
	 *
	 * @var array{provider: string, model: string, provider_name: string, name: string}|false|null
	 */
	private static $resolved = null;

	/**
	 * Seconds this request has spent asking the text model.
	 *
	 * @var float
	 */
	private static float $spent = 0.0;

	/**
	 * Whether the website can write with the chosen provider now: the AI
	 * Client (WordPress 7.0), AI allowed here, and a model of that provider
	 * that writes JSON and searches the web.
	 */
	public static function available(): bool {
		return null !== self::resolve();
	}

	/**
	 * Forgets the model found (a setting or provider changed in the same
	 * request: the screens, the tests).
	 */
	public static function forget(): void {
		self::$resolved = null;
	}

	/**
	 * Seconds this request has spent on the text model.
	 */
	public static function spent(): float {
		return self::$spent;
	}

	/**
	 * Seconds this request has spent on AI providers: the text model, and
	 * what an extension adds (pictures made by AI). The website's writer and
	 * proposer leave their step for the next round past their budget.
	 */
	public static function request_spent(): float {
		/**
		 * Filters the seconds this request has spent on AI work other than
		 * the text model's.
		 *
		 * @param float $seconds Seconds, 0 so far.
		 */
		$other = apply_filters( 'meraf_blogger_other_ai_seconds', 0.0 );

		return self::$spent + ( is_numeric( $other ) ? max( 0.0, (float) $other ) : 0.0 );
	}

	/**
	 * The writing models of a provider set up in Settings → Connectors:
	 * text generation, answers in JSON to a schema, and web search.
	 * "provider|model" => "Provider: model", in the provider's order.
	 *
	 * @param string $provider An AI Client provider id; the chosen one when ''.
	 * @return array<string, string>
	 */
	public static function models( string $provider = '' ): array {
		$provider = '' !== $provider ? $provider : MERAF_Blogger_Providers::current();
		if ( ! function_exists( 'wp_ai_client_prompt' ) || ! class_exists( AiClient::class ) || ! MERAF_Blogger_Providers::uses_api( $provider ) ) {
			return [];
		}

		$models = [];
		try {
			$registry = AiClient::defaultRegistry();
			if ( ! $registry->hasProvider( $provider ) || ! $registry->isProviderConfigured( $provider ) ) {
				return [];
			}
			$found = $registry->findProviderModelsMetadataForSupport( $provider, new ModelRequirements( [ CapabilityEnum::textGeneration() ], [] ) );
			$name  = $registry->getProviderClassName( $provider )::metadata()->getName();
			foreach ( $found as $model ) {
				if ( self::writes( $model ) ) {
					$models[ $provider . '|' . $model->getId() ] = $name . ': ' . $model->getName();
				}
			}
		} catch ( Throwable $e ) {
			return [];
		}

		return $models;
	}

	/**
	 * The model the website writes with now: the owner's choice while the
	 * chosen provider still offers it, else that provider's first writing
	 * model. Null when the website doesn't write by itself, or can't.
	 *
	 * @return array{provider: string, model: string, provider_name: string, name: string}|null
	 */
	public static function resolve(): ?array {
		if ( null === self::$resolved ) {
			self::$resolved = false;
			$provider       = MERAF_Blogger_Providers::current();
			if ( function_exists( 'wp_supports_ai' ) && wp_supports_ai() ) {
				$models = self::models( $provider );
				$chosen = (string) MERAF_Blogger_Settings::get( 'ai_model' );
				$key    = isset( $models[ $chosen ] ) ? $chosen : (string) array_key_first( $models );
				if ( '' !== $key ) {
					[ $id, $model ]  = explode( '|', $key, 2 );
					self::$resolved = [
						'provider'      => $id,
						'model'         => $model,
						'provider_name' => explode( ': ', $models[ $key ], 2 )[0],
						'name'          => $models[ $key ],
					];
				}
			}
		}

		return false === self::$resolved ? null : self::$resolved;
	}

	/**
	 * Asks for research, with the provider's web search: plain text back.
	 *
	 * @param string $system Who the model is, and the rules.
	 * @param string $prompt The request.
	 * @return array{text: string, tokens: int, seconds: int}|WP_Error
	 */
	public static function research( string $system, string $prompt ) {
		return self::ask( $system, $prompt, null, true, self::TIMEOUT );
	}

	/**
	 * Asks for an answer in JSON to a schema, without tools.
	 *
	 * @param string               $system  Who the model is, and the rules.
	 * @param string               $prompt  The request.
	 * @param array<string, mixed> $schema  A schema from MERAF_Blogger_Schemas.
	 * @param int                  $timeout Seconds it may take.
	 * @return array{data: array<string, mixed>, text: string, tokens: int, seconds: int}|WP_Error
	 */
	public static function json( string $system, string $prompt, array $schema, int $timeout = self::TIMEOUT ) {
		$answer = self::ask( $system, $prompt, $schema, false, $timeout );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$data = self::decode( $answer['text'] );
		if ( null === $data ) {
			return new WP_Error( 'meraf_blogger_ai_not_json', __( 'The AI provider’s answer wasn’t the JSON the website asked for.', 'meraf-automated-blogger' ) );
		}

		return [ 'data' => $data ] + $answer;
	}

	/**
	 * This month's use, in the website's time zone.
	 *
	 * @return array{month: string, articles: int, tokens: int, told: bool}
	 */
	public static function month(): array {
		$stored = get_option( self::MONTH_OPTION, [] );
		$month  = wp_date( 'Y-m' );
		if ( ! is_array( $stored ) || ( $stored['month'] ?? '' ) !== $month ) {
			return [
				'month'    => $month,
				'articles' => 0,
				'tokens'   => 0,
				'told'     => false,
			];
		}

		return [
			'month'    => $month,
			'articles' => (int) ( $stored['articles'] ?? 0 ),
			'tokens'   => (int) ( $stored['tokens'] ?? 0 ),
			'told'     => ! empty( $stored['told'] ),
		];
	}

	/**
	 * Counts an article against this month's limit, or refuses at the limit.
	 * Counted before it's written, under a lock, so two at once can't both
	 * pass (QRSVP's lesson: counted after, a burst all passed).
	 */
	public static function take_article(): bool {
		return self::change_month(
			static function ( array $month ): ?array {
				$limit = (int) MERAF_Blogger_Settings::get( 'ai_month_limit' );
				if ( $limit > 0 && $month['articles'] >= $limit ) {
					return null;
				}
				++$month['articles'];
				return $month;
			}
		);
	}

	/**
	 * Gives back an article counted for a run that wrote nothing.
	 */
	public static function give_back_article(): void {
		self::change_month(
			static function ( array $month ): array {
				$month['articles'] = max( 0, $month['articles'] - 1 );
				return $month;
			}
		);
	}

	/**
	 * Marks this month's limit as told to the owner; false if it already was.
	 */
	public static function tell_limit_once(): bool {
		$first = false;
		self::change_month(
			static function ( array $month ) use ( &$first ): ?array {
				if ( $month['told'] ) {
					return null;
				}
				$first         = true;
				$month['told'] = true;
				return $month;
			}
		);

		return $first;
	}

	/**
	 * A short request that shows the key, the model and JSON answers work:
	 * the provider tab's "Test the connection".
	 *
	 * @return array{name: string, seconds: int}|WP_Error
	 */
	public static function test() {
		$found = self::resolve();
		if ( null === $found ) {
			return new WP_Error( 'meraf_blogger_no_model', __( 'No model that can research and write is offered: check the steps above.', 'meraf-automated-blogger' ) );
		}

		$answer = self::json(
			'You check a connection. Answer only with the JSON asked for.',
			'Reply with ok set to true and the word "ready" as word.',
			MERAF_Blogger_Schemas::portable(
				[
					'type'       => 'object',
					'properties' => [
						'ok'   => [ 'type' => 'boolean' ],
						'word' => [ 'type' => 'string' ],
					],
				]
			),
			60
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( true !== ( $answer['data']['ok'] ?? null ) ) {
			return new WP_Error( 'meraf_blogger_ai_test', __( 'The AI provider answered, but not as asked.', 'meraf-automated-blogger' ) );
		}

		return [
			'name'    => $found['name'],
			'seconds' => $answer['seconds'],
		];
	}

	/**
	 * One request to the model.
	 *
	 * @param string                    $system  The system instruction.
	 * @param string                    $prompt  The request.
	 * @param array<string, mixed>|null $schema  A JSON schema, or null for text.
	 * @param bool                      $web     Whether the provider may search the web.
	 * @param int                       $timeout Seconds it may take.
	 * @return array{text: string, tokens: int, seconds: int}|WP_Error
	 */
	private static function ask( string $system, string $prompt, ?array $schema, bool $web, int $timeout ) {
		$found = self::resolve();
		$model = null;
		if ( null !== $found ) {
			try {
				$model = AiClient::defaultRegistry()->getProviderModel( $found['provider'], $found['model'] );
			} catch ( Throwable $e ) {
				$model = null;
			}
		}
		if ( null === $model ) {
			return new WP_Error(
				'meraf_blogger_no_model',
				/* translators: %s: an AI's name */
				sprintf( __( 'No %s model that can research and write is set up: see the plugin’s Connect tab.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() )
			);
		}

		$builder = wp_ai_client_prompt( $prompt )
			->using_request_options( RequestOptions::fromArray( [ RequestOptions::KEY_TIMEOUT => $timeout ] ) )
			->using_model( $model )
			->using_system_instruction( $system )
			->using_max_tokens( self::MAX_TOKENS );
		if ( $web ) {
			$builder = $builder->using_web_search( new WebSearch() );
		}
		if ( null !== $schema ) {
			$builder = $builder->as_json_response( $schema );
		}

		$started = microtime( true );
		try {
			$result = $builder->generate_text_result();
		} catch ( Throwable $e ) {
			// The AI Client answers with a WP_Error; a provider's plugin may
			// still throw.
			$result = new WP_Error( 'meraf_blogger_provider_error', $e->getMessage() );
		} finally {
			self::$spent += microtime( true ) - $started;
		}
		$seconds = (int) round( microtime( true ) - $started );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result instanceof GenerativeAiResult || [] === $result->getCandidates() ) {
			return new WP_Error( 'meraf_blogger_provider_error', __( 'The AI provider gave no answer.', 'meraf-automated-blogger' ) );
		}

		$tokens = $result->getTokenUsage()->getTotalTokens();
		self::add_tokens( $tokens );

		$reason = $result->getCandidates()[0]->getFinishReason();
		if ( $reason->isLength() ) {
			return new WP_Error( 'meraf_blogger_ai_cut_off', __( 'The AI provider’s answer was cut off at its length limit.', 'meraf-automated-blogger' ) );
		}
		if ( $reason->isContentFilter() ) {
			return new WP_Error( 'meraf_blogger_ai_filtered', __( 'The AI provider’s safety filter stopped the answer.', 'meraf-automated-blogger' ) );
		}

		$text = self::text_of( $result );
		if ( '' === trim( $text ) ) {
			return new WP_Error( 'meraf_blogger_provider_error', __( 'The AI provider answered without text.', 'meraf-automated-blogger' ) );
		}

		return [
			'text'    => $text,
			'tokens'  => $tokens,
			'seconds' => $seconds,
		];
	}

	/**
	 * The answer's text: every text part of the first candidate, in order.
	 * The AI Client's toText() returns only the first part, and Anthropic's
	 * answer with web search comes in parts between its search results.
	 *
	 * @param GenerativeAiResult $result An answer.
	 */
	private static function text_of( GenerativeAiResult $result ): string {
		$text = '';
		foreach ( $result->getCandidates()[0]->getMessage()->getParts() as $part ) {
			if ( $part->getChannel()->isContent() && null !== $part->getText() ) {
				$text .= $part->getText();
			}
		}

		return $text;
	}

	/**
	 * The JSON in an answer, or null. A model sometimes wraps it in a
	 * Markdown fence even when a schema was asked for.
	 *
	 * @param string $text The answer.
	 * @return array<string, mixed>|null
	 */
	public static function decode( string $text ): ?array {
		$text = trim( $text );
		if ( 1 === preg_match( '/^```(?:json)?\s*(.*?)\s*```$/s', $text, $match ) ) {
			$text = $match[1];
		}
		$data = json_decode( $text, true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Whether a model writes: JSON to a schema, web search, and not one of
	 * the music, speech or picture models some providers list for text.
	 *
	 * @param \WordPress\AiClient\Providers\Models\DTO\ModelMetadata $model A model.
	 */
	private static function writes( $model ): bool {
		if ( 1 === preg_match( self::NOT_WRITERS, $model->getId() ) ) {
			return false;
		}

		$options = [];
		foreach ( $model->getSupportedOptions() as $option ) {
			$options[ $option->getName()->value ] = $option;
		}
		if ( ! isset( $options['webSearch'], $options['outputSchema'], $options['outputMimeType'] ) ) {
			return false;
		}

		return $options['outputMimeType']->isSupportedValue( 'application/json' );
	}

	/**
	 * Adds an answer's tokens to this month's count.
	 *
	 * @param int $tokens Tokens.
	 */
	private static function add_tokens( int $tokens ): void {
		if ( $tokens <= 0 ) {
			return;
		}
		self::change_month(
			static function ( array $month ) use ( $tokens ): array {
				$month['tokens'] += $tokens;
				return $month;
			}
		);
	}

	/**
	 * Changes this month's record under its lock.
	 *
	 * @param callable $change Takes the month, returns it changed or null for no change.
	 */
	private static function change_month( callable $change ): bool {
		global $wpdb;

		$lock = 'meraf_blogger_aimonth_' . md5( DB_NAME . '|' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $lock ) ) ) {
			return false;
		}

		try {
			wp_cache_delete( self::MONTH_OPTION, 'options' );
			$changed = $change( self::month() );
			if ( ! is_array( $changed ) ) {
				return false;
			}
			update_option( self::MONTH_OPTION, $changed, false );

			return true;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, not a query to cache.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}
	}
}

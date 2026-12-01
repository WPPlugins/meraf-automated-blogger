<?php
/**
 * The plugin's abilities (WordPress's Abilities API): the verbs its MCP
 * server offers Claude as tools.
 *
 * Each is kept off the MCP Adapter's default server (`mcp.public` false)
 * and out of the REST API's abilities routes (`show_in_rest` false): they
 * reach a client only through this plugin's own server and its sign-in.
 * No tool deletes anything, publishes outside a slot, edits other content,
 * changes settings, uploads files or adds users.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the abilities.
 */
final class MERAF_Blogger_Abilities {

	/**
	 * The abilities' category.
	 */
	public const CATEGORY = 'meraf-automated-blogger';

	/**
	 * Hooks the Abilities API.
	 */
	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', [ self::class, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ self::class, 'register' ] );
	}

	/**
	 * The names of the abilities the MCP server offers, in the order a run
	 * uses them.
	 *
	 * @return list<string>
	 */
	public static function names(): array {
		$names = array_keys( self::definitions() );
		/**
		 * Filters the tools the MCP server offers now, by name without the
		 * namespace: an extension withholds its own while they're off.
		 *
		 * @param list<string> $names Every ability's name, in order.
		 */
		$offered = apply_filters( 'meraf_blogger_offered_tools', $names );
		$names   = array_values( array_intersect( $names, is_array( $offered ) ? array_map( 'strval', $offered ) : $names ) );

		return array_values( array_map( static fn( $name ) => MERAF_Blogger::ABILITY_NAMESPACE . '/' . $name, $names ) );
	}

	/**
	 * Registers the category.
	 */
	public static function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			[
				'label'       => __( 'Automated Blogger', 'meraf-automated-blogger' ),
				'description' => __( 'Research, write and schedule this website’s blog posts.', 'meraf-automated-blogger' ),
			]
		);
	}

	/**
	 * Registers the abilities.
	 */
	public static function register(): void {
		foreach ( self::definitions() as $name => $definition ) {
			wp_register_ability(
				MERAF_Blogger::ABILITY_NAMESPACE . '/' . $name,
				[
					'label'               => $definition['label'],
					'description'         => $definition['description'],
					'category'            => self::CATEGORY,
					'input_schema'        => $definition['input'],
					'output_schema'       => [ 'type' => 'object' ],
					'execute_callback'    => $definition['run'],
					'permission_callback' => [ self::class, 'can_write' ],
					'meta'                => self::meta( $definition['readonly'] ),
				]
			);
		}
	}

	/**
	 * Every ability's permission: the plugin's capability.
	 */
	public static function can_write(): bool {
		return current_user_can( MERAF_Blogger::capability() );
	}

	/**
	 * The abilities: label, description (what Claude reads), input schema,
	 * handler and whether it only reads.
	 *
	 * @return array<string, array{label: string, description: string, input: array<string, mixed>, run: callable, readonly: bool}>
	 */
	public static function definitions(): array {
		// No "properties" at all: WordPress's schema check reads them as an
		// array, and an empty object there would be a fatal error.
		$none   = [
			'type'                 => 'object',
			'additionalProperties' => false,
		];
		$fields = MERAF_Blogger_Article::field_schemas();

		$own = [
			'get-brief'              => [
				'label'       => __( 'Get the writing brief', 'meraf-automated-blogger' ),
				'description' => 'Call this first, every time. Returns everything for this run: the website, its readers and voice, the rules every article follows, the focus keywords already used, and the publishing slots open now (never more than this run may fill).',
				'input'       => $none,
				'run'         => [ MERAF_Blogger_Brief::class, 'get' ],
				'readonly'    => true,
			],
			'search-site'            => [
				'label'       => __( 'Search the website', 'meraf-automated-blogger' ),
				'description' => 'Finds this website\'s published posts and pages by words: to avoid writing about a question it already answers, and to choose internal links (use the exact url returned). Also lists this plugin\'s articles waiting to be published.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'query' => [
							'type'        => 'string',
							'description' => 'Words to search for.',
							'minLength'   => 1,
							'maxLength'   => 200,
						],
						'limit' => [
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
						],
					],
					'required'             => [ 'query' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Research::class, 'search_site' ],
				'readonly'    => true,
			],
			'get-search-performance' => [
				'label'       => __( 'Get Search Console’s numbers', 'meraf-automated-blogger' ),
				'description' => 'Search Console\'s searches (or pages) for this website over 28 or 90 days: clicks, impressions, click-through rate and average position, with the "almost there" searches. Only when Site Kit by Google is connected. Totals only.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'days'      => [
							'type' => 'integer',
							'enum' => [ 28, 90 ],
						],
						'dimension' => [
							'type' => 'string',
							'enum' => [ 'query', 'page' ],
						],
						'limit'     => [
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 250,
						],
					],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Search_Console::class, 'performance' ],
				'readonly'    => true,
			],
			'get-keyword-ideas'      => [
				'label'       => __( 'Get keyword ideas', 'meraf-automated-blogger' ),
				'description' => 'Unused keywords from the owner\'s own keyword list (from their SEO tool), highest priority first, with volume, difficulty and intent where known.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'limit'   => [
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						],
						'plan_id' => [ 'type' => 'integer' ],
						'search'  => [
							'type'      => 'string',
							'maxLength' => 200,
						],
					],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Tools::class, 'keyword_ideas' ],
				'readonly'    => true,
			],
			'get-site-samples'       => [
				'label'       => __( 'Get the website’s own words', 'meraf-automated-blogger' ),
				'description' => 'The website\'s own writing as plain text (home, About, product or service pages, its best posts) and the owner\'s notes, for learning its voice and readers. Use it when asked to learn the website\'s voice, then call save-voice-guide and save-audience-profile.',
				'input'       => $none,
				'run'         => [ MERAF_Blogger_Research::class, 'site_samples' ],
				'readonly'    => true,
			],
			'save-voice-guide'       => [
				'label'       => __( 'Propose a voice guide', 'meraf-automated-blogger' ),
				'description' => 'Saves your proposed voice guide for the owner to read and accept: how the brand sounds, its sentence and paragraph habits, the words it uses and avoids, and short examples written in that voice. Describe the voice the website really has.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'summary'        => [
							'type'        => 'string',
							'description' => 'Two to four sentences: who is speaking, to whom, and how it feels.',
							'maxLength'   => 1500,
						],
						'traits'         => self::strings( 12, 400, 'How it sounds, one trait each.' ),
						'sentences'      => self::strings( 12, 400, 'Sentence and paragraph habits.' ),
						'words_we_use'   => self::strings( 12, 400, 'Words and phrases the brand uses.' ),
						'words_we_avoid' => self::strings( 12, 400, 'Words and phrases it avoids.' ),
						'examples'       => self::strings( 12, 400, 'Short examples written in this voice (new sentences, not copied).' ),
					],
					'required'             => [ 'summary' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Profile::class, 'propose_voice' ],
				'readonly'    => false,
			],
			'save-audience-profile'  => [
				'label'       => __( 'Propose reader groups', 'meraf-automated-blogger' ),
				'description' => 'Saves your proposed audience profile for the owner to read and accept: two to five groups of readers, each with who they are, what they want, what worries them, the questions they ask, the words they use and what they already know. From your research of real readers, never invented people.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'groups' => [
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => MERAF_Blogger_Profile::MAX_GROUPS,
							'items'    => [
								'type'                 => 'object',
								'properties'           => [
									'key'       => [
										'type'        => 'string',
										'maxLength'   => 50,
										'description' => 'When this group is one the website already has (readers[].key in get-brief), its key, so the plans that write for it keep it; empty for a new group.',
									],
									'name'      => [
										'type'      => 'string',
										'maxLength' => 80,
									],
									'who'       => [
										'type'      => 'string',
										'maxLength' => 600,
									],
									'wants'     => self::strings( 10, 300, '' ),
									'worries'   => self::strings( 10, 300, '' ),
									'questions' => self::strings( 10, 300, '' ),
									'words'     => self::strings( 10, 300, '' ),
									'knows'     => [
										'type'      => 'string',
										'maxLength' => 600,
									],
								],
								'required'             => [ 'name', 'who' ],
								'additionalProperties' => false,
							],
						],
					],
					'required'             => [ 'groups' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Profile::class, 'propose_audience' ],
				'readonly'    => false,
			],
			'save-words-facts'       => [
				'label'       => __( 'Propose words and facts', 'meraf-automated-blogger' ),
				'description' => 'Saves your proposed words and facts for the owner to accept: words to use (and what they replace), words never to use, facts the articles may state about the business (each from the website\'s own pages, with the page\'s address as source), claims never to make, cautions for this field, and a summary of your research.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'words_to_use' => self::strings( 40, 300, 'Words and phrases to use, each with what it replaces if any.' ),
						'words_never'  => self::strings( 40, 300, 'Single words or short phrases the articles must never use.' ),
						'facts'        => [
							'type'        => 'array',
							'description' => 'Facts the articles may state about the business, each from its own pages.',
							'maxItems'    => 40,
							'items'       => [
								'type'                 => 'object',
								'properties'           => [
									'fact'   => [
										'type'      => 'string',
										'maxLength' => 300,
									],
									'source' => [
										'type'        => 'string',
										'description' => 'The address of the page the fact is from: https://…, or a path on this website such as /pricing/. If it needs more than one page, their addresses separated by spaces. Addresses only: any other words are left out.',
										'maxLength'   => 2000,
									],
								],
								'required'             => [ 'fact' ],
								'additionalProperties' => false,
							],
						],
						'claims_never' => self::strings( 20, 300, 'Claims the articles must never make.' ),
						'cautions'     => self::strings( 20, 300, 'Cautions for this field.' ),
						'summary'      => [
							'type'        => 'string',
							'description' => 'A summary of your research: the market, trends and competitors, for the owner.',
							'maxLength'   => 3000,
						],
					],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Profile::class, 'propose_words' ],
				'readonly'    => false,
			],
			'save-keyword-ideas'     => [
				'label'       => __( 'Propose keywords', 'meraf-automated-blogger' ),
				'description' => 'Saves your proposed focus keywords for the owner to tick into their keyword list: each with its search intent, a priority from 1 (low) to 5 (high), the plan it suits (by name), monthly volume and difficulty (0 to 100) only if you found real data, and a one-line reason. Keywords the website already has an article for are left out.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'keywords' => [
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 60,
							'items'    => [
								'type'                 => 'object',
								'properties'           => [
									'keyword'    => [
										'type'      => 'string',
										'maxLength' => 200,
									],
									'intent'     => [
										'type' => 'string',
										'enum' => MERAF_Blogger_Keywords::INTENTS,
									],
									'priority'   => [
										'type'    => 'integer',
										'minimum' => 1,
										'maximum' => 5,
									],
									'plan'       => [
										'type'      => 'string',
										'maxLength' => 80,
									],
									'volume'     => [
										'type'    => 'integer',
										'minimum' => 0,
									],
									'difficulty' => [
										'type'    => 'integer',
										'minimum' => 0,
										'maximum' => 100,
									],
									'reason'     => [
										'type'      => 'string',
										'maxLength' => 255,
									],
								],
								'required'             => [ 'keyword' ],
								'additionalProperties' => false,
							],
						],
						'summary'  => [
							'type'        => 'string',
							'description' => 'A summary of your research: the market, trends and competitors, for the owner.',
							'maxLength'   => 3000,
						],
					],
					'required'             => [ 'keywords' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Keywords::class, 'propose' ],
				'readonly'    => false,
			],
			'search-media'           => [
				'label'       => __( 'Search the Media Library', 'meraf-automated-blogger' ),
				'description' => 'Finds images in the website\'s Media Library by words in their title, caption or description. Only when a slot\'s images come from the Media Library.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'query' => [
							'type'      => 'string',
							'maxLength' => 200,
						],
						'limit' => [
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
						],
					],
					'required'             => [ 'query' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Research::class, 'search_media' ],
				'readonly'    => true,
			],
			'reserve-slot'           => [
				'label'       => __( 'Reserve a slot', 'meraf-automated-blogger' ),
				'description' => 'Holds an open slot for one focus keyword for six hours, before you research and write. Refuses a keyword the website already has an article for (and names it), a slot another run holds, and more slots than one run may write.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'slot'          => [
							'type'        => 'string',
							'description' => 'The slot\'s id from get-brief.',
							'maxLength'   => 40,
						],
						'focus_keyword' => [
							'type'        => 'string',
							'description' => 'The one search this article targets.',
							'minLength'   => 2,
							'maxLength'   => 200,
						],
						'topic'         => [
							'type'        => 'string',
							'description' => 'The article\'s angle in a sentence.',
							'maxLength'   => 255,
						],
						'reader_group'  => [
							'type'      => 'string',
							'maxLength' => 60,
						],
						'stage'         => [
							'type' => 'string',
							'enum' => array_keys( MERAF_Blogger_Presets::stages() ),
						],
						'article_type'  => [
							'type' => 'string',
							'enum' => array_keys( MERAF_Blogger_Presets::article_types() ),
						],
					],
					'required'             => [ 'slot', 'focus_keyword' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Tools::class, 'reserve_slot' ],
				'readonly'    => false,
			],
			'submit-post'            => [
				'label'       => __( 'Submit an article', 'meraf-automated-blogger' ),
				'description' => 'Sends the article for a slot you reserved, as structured sections. The website builds WordPress blocks from it, checks it against the brief\'s rules and files it by the owner\'s review mode (scheduled for the slot, waiting for approval, or a draft). Answers with the post_id, its status and any problems: fix those with revise-post.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'slot'          => [
							'type'      => 'string',
							'maxLength' => 40,
						],
						'focus_keyword' => [
							'type'      => 'string',
							'maxLength' => 200,
						],
					] + $fields,
					'required'             => [ 'slot', 'title', 'meta_description', 'intro', 'sections' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Publisher::class, 'submit' ],
				'readonly'    => false,
			],
			'revise-post'            => [
				'label'       => __( 'Revise an article', 'meraf-automated-blogger' ),
				'description' => 'Changes an article you submitted that isn\'t published yet: send the post_id and only the fields that change (each replaces the stored one), or replace_sections to swap single sections by their position (from 0). It\'s checked again; once its problems are fixed it\'s filed by the review mode. Refused if a person has edited the post since.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'post_id'          => [ 'type' => 'integer' ],
						'replace_sections' => [
							'type'     => 'array',
							'maxItems' => 40,
							'items'    => [
								'type'                 => 'object',
								'properties'           => [
									'index'   => [
										'type'    => 'integer',
										'minimum' => 0,
									],
									'heading' => [
										'type'      => 'string',
										'maxLength' => 200,
									],
									'level'   => [
										'type' => 'integer',
										'enum' => [ 2, 3 ],
									],
									'blocks'  => [
										'type'     => 'array',
										'maxItems' => 60,
										'items'    => MERAF_Blogger_Article::block_schema(),
									],
								],
								'required'             => [ 'index' ],
								'additionalProperties' => false,
							],
						],
					] + $fields,
					'required'             => [ 'post_id' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Publisher::class, 'revise' ],
				'readonly'    => false,
			],
			'skip-slot'              => [
				'label'       => __( 'Skip a slot', 'meraf-automated-blogger' ),
				'description' => 'Leaves a slot empty with the reason, when it can\'t be filled well (no keyword worth writing for, facts you can\'t confirm). The owner is told why. Better than a weak article.',
				'input'       => [
					'type'                 => 'object',
					'properties'           => [
						'slot'   => [
							'type'      => 'string',
							'maxLength' => 40,
						],
						'reason' => [
							'type'      => 'string',
							'minLength' => 10,
							'maxLength' => 1000,
						],
					],
					'required'             => [ 'slot', 'reason' ],
					'additionalProperties' => false,
				],
				'run'         => [ MERAF_Blogger_Publisher::class, 'skip' ],
				'readonly'    => false,
			],
		];

		/**
		 * Filters the abilities: an extension adds its own tools (skills),
		 * registered with Free's permission and meta. Free's can't be
		 * replaced. Withhold a tool while it's off with
		 * `meraf_blogger_offered_tools`; keep it registered, or a run that
		 * already read the list would call a tool that's gone.
		 *
		 * @param array<string, array<string, mixed>> $definitions Name => label, description, input, run, readonly.
		 */
		$all = apply_filters( 'meraf_blogger_abilities', $own );

		return array_merge( is_array( $all ) ? $all : [], $own );
	}

	/**
	 * A list of strings' schema.
	 *
	 * @param int    $items       The most items.
	 * @param int    $length      The most characters each.
	 * @param string $description What it is.
	 * @return array<string, mixed>
	 */
	private static function strings( int $items, int $length, string $description ): array {
		$schema = [
			'type'     => 'array',
			'maxItems' => $items,
			'items'    => [
				'type'      => 'string',
				'maxLength' => $length,
			],
		];
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * An ability's meta: how it behaves, and kept off every other door.
	 *
	 * @param bool $readonly Whether it only reads.
	 * @return array<string, mixed>
	 */
	private static function meta( bool $readonly ): array {
		return [
			'annotations'  => [
				'readonly'    => $readonly,
				'destructive' => false,
				'idempotent'  => $readonly,
			],
			'show_in_rest' => false,
			'mcp'          => [ 'public' => false ],
		];
	}
}

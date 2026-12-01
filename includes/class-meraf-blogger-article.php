<?php
/**
 * An article as Claude sends it: structured sections, cleaned, built into
 * WordPress's own blocks, and checked against the rules the brief gives.
 *
 * Why structure rather than HTML: the website builds the blocks itself, so
 * a post looks like one written in the editor and works in any theme, and
 * it can't carry a script, a form or a frame, whatever the research turned
 * up. Text carries a small inline syntax only: **bold**, *italic*,
 * `code` and [a link](https://…); everything else is escaped.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clean, build, check.
 */
final class MERAF_Blogger_Article {

	/**
	 * The block types a section may hold.
	 */
	public const BLOCK_TYPES = [ 'paragraph', 'list', 'table', 'quote', 'image' ];

	/**
	 * Over this many words, the article gets a table of contents.
	 */
	public const CONTENTS_FROM = 1500;

	/**
	 * Similarity to an existing post that blocks the article, and that warns.
	 */
	public const SIMILAR_BLOCK = 0.25;
	public const SIMILAR_WARN  = 0.12;

	/**
	 * Symbols an article may use though Unicode files them with ☐ and ✓:
	 * every font has these (odd_characters()).
	 */
	public const KEPT_SYMBOLS = [ '©', '®', '°', '™', '℠', '№', '℃', '℉' ];

	/**
	 * Symbol ranges East Asian writing uses (CJK symbols, kana, enclosed
	 * CJK, Yi radicals, compatibility and full-width forms): a font for
	 * those languages has them (odd_characters()).
	 */
	private const EAST_ASIAN_SYMBOLS = [ [ 0x2E80, 0x33FF ], [ 0xA490, 0xA4CF ], [ 0xFE30, 0xFE4F ], [ 0xFF00, 0xFFEF ] ];

	/**
	 * The JSON schema of one content block, for the tools' input.
	 *
	 * @return array<string, mixed>
	 */
	public static function block_schema(): array {
		return [
			'type'                 => 'object',
			'description'          => 'One block. paragraph: text. list: items (and ordered). table: header and rows (and caption). quote: text and url (the source quoted; never an invented quote), and cite. image: media_id from search-media, and alt. Text may use **bold**, *italic*, `code` and [label](https://address) only; no HTML. Ordinary characters only: no symbols such as ☐ ✓ ★ or emoji.',
			'properties'           => [
				'type'     => [
					'type' => 'string',
					'enum' => self::BLOCK_TYPES,
				],
				'text'     => [
					'type'      => 'string',
					'maxLength' => 5000,
				],
				'items'    => [
					'type'     => 'array',
					'maxItems' => 40,
					'items'    => [
						'type'      => 'string',
						'maxLength' => 1500,
					],
				],
				'ordered'  => [ 'type' => 'boolean' ],
				'header'   => [
					'type'     => 'array',
					'maxItems' => 8,
					'items'    => [
						'type'      => 'string',
						'maxLength' => 200,
					],
				],
				'rows'     => [
					'type'     => 'array',
					'maxItems' => 60,
					'items'    => [
						'type'     => 'array',
						'maxItems' => 8,
						'items'    => [
							'type'      => 'string',
							'maxLength' => 600,
						],
					],
				],
				'caption'  => [
					'type'      => 'string',
					'maxLength' => 300,
				],
				'cite'     => [
					'type'      => 'string',
					'maxLength' => 300,
				],
				'url'      => [
					'type'      => 'string',
					'maxLength' => 2000,
				],
				'media_id' => [ 'type' => 'integer' ],
				'alt'      => [
					'type'      => 'string',
					'maxLength' => 300,
				],
			],
			'required'             => [ 'type' ],
			'additionalProperties' => false,
		];
	}

	/**
	 * The JSON schema of the article fields submit-post and revise-post
	 * share.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function field_schemas(): array {
		$block   = self::block_schema();
		$strings = static fn( int $max_items, int $max_length ) => [
			'type'     => 'array',
			'maxItems' => $max_items,
			'items'    => [
				'type'      => 'string',
				'maxLength' => $max_length,
			],
		];

		$own = [
			'title'            => [
				'type'        => 'string',
				'description' => 'The headline readers see, in the article\'s language.',
				'maxLength'   => 200,
			],
			'slug'             => [
				'type'        => 'string',
				'description' => 'The address\'s last part: short, lower case, hyphens, built on the focus keyword (60 characters at most).',
				'maxLength'   => 200,
			],
			'seo_title'        => [
				'type'        => 'string',
				'description' => 'The title for search results, with the focus keyword: 60 characters at most.',
				'maxLength'   => 200,
			],
			'meta_description' => [
				'type'        => 'string',
				'description' => 'The description for search results, 70 to 155 characters, with the focus keyword. Also the excerpt.',
				'maxLength'   => 400,
			],
			'keywords'         => $strings( 10, 200 ) + [ 'description' => 'Secondary keywords the article also answers.' ],
			'intro'            => [
				'type'        => 'array',
				'description' => 'The opening blocks, before the first heading: start in the reader\'s situation and answer the main question early.',
				'maxItems'    => 10,
				'items'       => $block,
			],
			'key_takeaways'    => $strings( 8, 400 ) + [ 'description' => 'Three to five short takeaways, shown near the top.' ],
			'sections'         => [
				'type'        => 'array',
				'description' => 'The body, in order: each a heading (level 2, or 3 under a level 2) and its blocks.',
				'maxItems'    => 40,
				'items'       => [
					'type'                 => 'object',
					'properties'           => [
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
							'items'    => $block,
						],
					],
					'required'             => [ 'heading', 'blocks' ],
					'additionalProperties' => false,
				],
			],
			'faq'              => [
				'type'        => 'array',
				'description' => 'Questions readers really ask, each answered directly in its first sentence.',
				'maxItems'    => 12,
				'items'       => [
					'type'                 => 'object',
					'properties'           => [
						'question' => [
							'type'      => 'string',
							'maxLength' => 300,
						],
						'answer'   => [
							'type'      => 'string',
							'maxLength' => 3000,
						],
					],
					'required'             => [ 'question', 'answer' ],
					'additionalProperties' => false,
				],
			],
			'sources'          => [
				'type'        => 'array',
				'description' => 'The pages the facts come from: https, not this website.',
				'maxItems'    => 20,
				'items'       => [
					'type'                 => 'object',
					'properties'           => [
						'title'     => [
							'type'      => 'string',
							'maxLength' => 300,
						],
						'url'       => [
							'type'      => 'string',
							'maxLength' => 2000,
						],
						'publisher' => [
							'type'      => 'string',
							'maxLength' => 200,
						],
					],
					'required'             => [ 'title', 'url' ],
					'additionalProperties' => false,
				],
			],
			'category'         => [
				'type'        => 'string',
				'description' => 'One of the categories the brief lists for this slot, by name.',
				'maxLength'   => 200,
			],
			'tags'             => $strings( 10, 100 ) + [ 'description' => 'Tags, as the brief allows (existing ones, or a few new ones).' ],
			'image'            => [
				'type'                 => 'object',
				'description'          => 'The featured image, when the brief says images come from the Media Library: media_id from search-media, and alt text.',
				'properties'           => [
					'media_id' => [ 'type' => 'integer' ],
					'alt'      => [
						'type'      => 'string',
						'maxLength' => 300,
					],
				],
				'required'             => [ 'media_id' ],
				'additionalProperties' => false,
			],
			'labels'           => [
				'type'                 => 'object',
				'description'          => 'The few headings the website adds, in the article\'s language: contents, key_takeaways, faq, sources.',
				'properties'           => [
					'contents'      => [
						'type'      => 'string',
						'maxLength' => 80,
					],
					'key_takeaways' => [
						'type'      => 'string',
						'maxLength' => 80,
					],
					'faq'           => [
						'type'      => 'string',
						'maxLength' => 80,
					],
					'sources'       => [
						'type'      => 'string',
						'maxLength' => 80,
					],
				],
				'additionalProperties' => false,
			],
			'note_for_owner'   => [
				'type'        => 'string',
				'description' => 'Anything the website\'s owner should check before it goes live (a figure you couldn\'t confirm, a claim to verify). Shown to them, never published.',
				'maxLength'   => 1000,
			],
		];

		// An extension's fields come after Free's image (pictures made by AI).
		$fields = [];
		foreach ( $own as $name => $schema ) {
			$fields[ $name ] = $schema;
			if ( 'image' === $name ) {
				$fields += array_diff_key( self::extra_fields(), $own );
			}
		}

		return $fields;
	}

	/**
	 * The fields an extension adds to the article (pictures made by AI:
	 * image_prompt and image_alt), each a line of text with its maxLength.
	 * Free's own can't be replaced.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function extra_fields(): array {
		/**
		 * Filters the fields an extension adds to submit-post and revise-post.
		 *
		 * Each is a string field (`type` string, a `description` for the
		 * model, a `maxLength`): cleaned as a line of text, given to the
		 * extension's checks (`meraf_blogger_article_checks`) and stored with
		 * the article. Claude's tools close their objects, so a field is
		 * offered whenever the extension is active, whatever it does with it.
		 *
		 * @param array<string, array<string, mixed>> $fields Field => JSON schema.
		 */
		$fields = apply_filters( 'meraf_blogger_article_fields', [] );
		$extra  = [];
		foreach ( is_array( $fields ) ? $fields : [] as $name => $schema ) {
			if ( is_string( $name ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $name ) && is_array( $schema ) && 'string' === ( $schema['type'] ?? '' ) ) {
				$extra[ $name ] = $schema;
			}
		}

		return $extra;
	}

	/**
	 * Cleans an article. Problems found while cleaning (HTML in text, an
	 * address that isn't http(s), an empty heading) are returned with it.
	 *
	 * @param array<string, mixed> $input The tool's input.
	 * @return array{article: array<string, mixed>, problems: list<string>}
	 */
	public static function clean( array $input ): array {
		$problems = [];

		$article = [
			'title'            => self::line( $input['title'] ?? '', 200, 'the title', $problems ),
			'slug'             => sanitize_title( (string) ( $input['slug'] ?? '' ) ),
			'seo_title'        => self::line( $input['seo_title'] ?? '', 200, 'seo_title', $problems ),
			'meta_description' => self::line( $input['meta_description'] ?? '', 400, 'meta_description', $problems ),
			'focus_keyword'    => self::line( $input['focus_keyword'] ?? '', 200, 'focus_keyword', $problems ),
			'keywords'         => [],
			'intro'            => [],
			'key_takeaways'    => [],
			'sections'         => [],
			'faq'              => [],
			'sources'          => [],
			'category'         => self::line( $input['category'] ?? '', 200, 'category', $problems ),
			'tags'             => [],
			'image'            => null,
			'labels'           => [],
			'reader_group'     => sanitize_key( (string) ( $input['reader_group'] ?? '' ) ),
			'stage'            => sanitize_key( (string) ( $input['stage'] ?? '' ) ),
			'article_type'     => sanitize_key( (string) ( $input['article_type'] ?? '' ) ),
			'note_for_owner'   => MERAF_Blogger_Settings::textarea( $input['note_for_owner'] ?? '', 1000 ),
		];

		// An extension's fields, each a line of text, after the image.
		$extra = [];
		foreach ( array_diff_key( self::extra_fields(), $article ) as $name => $schema ) {
			$extra[ $name ] = self::line( $input[ $name ] ?? '', max( 1, min( 4000, (int) ( $schema['maxLength'] ?? 300 ) ) ), $name, $problems );
		}
		if ( [] !== $extra ) {
			$at      = (int) array_search( 'image', array_keys( $article ), true ) + 1;
			$article = array_slice( $article, 0, $at, true ) + $extra + array_slice( $article, $at, null, true );
		}

		foreach ( (array) ( $input['keywords'] ?? [] ) as $keyword ) {
			$keyword = self::line( $keyword, 200, 'keywords', $problems );
			if ( '' !== $keyword ) {
				$article['keywords'][] = $keyword;
			}
		}
		$article['keywords'] = array_slice( array_values( array_unique( $article['keywords'] ) ), 0, 10 );

		foreach ( array_values( (array) ( $input['intro'] ?? [] ) ) as $i => $block ) {
			$clean = self::clean_block( $block, sprintf( 'intro block %d', $i + 1 ), $problems );
			if ( null !== $clean ) {
				$article['intro'][] = $clean;
			}
		}

		foreach ( (array) ( $input['key_takeaways'] ?? [] ) as $takeaway ) {
			$takeaway = self::line( $takeaway, 400, 'key_takeaways', $problems );
			if ( '' !== $takeaway ) {
				$article['key_takeaways'][] = $takeaway;
			}
		}

		foreach ( array_values( (array) ( $input['sections'] ?? [] ) ) as $s => $section ) {
			$article['sections'][] = self::clean_section( is_array( $section ) ? $section : [], $s, $problems );
		}

		foreach ( array_values( (array) ( $input['faq'] ?? [] ) ) as $q => $item ) {
			$item     = is_array( $item ) ? $item : [];
			$question = self::line( $item['question'] ?? '', 300, sprintf( 'faq %d question', $q + 1 ), $problems );
			$answer   = self::line( $item['answer'] ?? '', 3000, sprintf( 'faq %d answer', $q + 1 ), $problems );
			if ( '' !== $question || '' !== $answer ) {
				$article['faq'][] = [
					'question' => $question,
					'answer'   => $answer,
				];
			}
		}

		$seen = [];
		foreach ( array_values( (array) ( $input['sources'] ?? [] ) ) as $n => $source ) {
			$source = is_array( $source ) ? $source : [];
			$raw    = trim( (string) ( $source['url'] ?? '' ) );
			$url    = MERAF_Blogger_Links::absolute( $raw );
			if ( '' === $url ) {
				$problems[] = sprintf( 'Source %d: "%s" isn\'t a web address (http or https).', $n + 1, mb_substr( $raw, 0, 100 ) );
				continue;
			}
			if ( isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ]         = true;
			$article['sources'][] = [
				'title'     => self::line( $source['title'] ?? '', 300, sprintf( 'source %d title', $n + 1 ), $problems ),
				'url'       => $url,
				'publisher' => self::line( $source['publisher'] ?? '', 200, sprintf( 'source %d publisher', $n + 1 ), $problems ),
			];
		}

		foreach ( (array) ( $input['tags'] ?? [] ) as $tag ) {
			$tag = self::line( $tag, 100, 'tags', $problems );
			if ( '' !== $tag ) {
				$article['tags'][] = $tag;
			}
		}
		$article['tags'] = array_values( array_unique( $article['tags'] ) );

		if ( isset( $input['image'] ) && is_array( $input['image'] ) ) {
			$article['image'] = [
				'media_id' => max( 0, (int) ( $input['image']['media_id'] ?? 0 ) ),
				'alt'      => self::line( $input['image']['alt'] ?? '', 300, 'image alt', $problems ),
			];
		}

		foreach ( [ 'contents', 'key_takeaways', 'faq', 'sources' ] as $label ) {
			$value = self::line( $input['labels'][ $label ] ?? '', 80, 'labels', $problems );
			if ( '' !== $value ) {
				$article['labels'][ $label ] = $value;
			}
		}

		return [
			'article'  => $article,
			'problems' => array_values( array_unique( $problems ) ),
		];
	}

	/**
	 * Applies revise-post's changes to an article: each field given replaces
	 * the stored one; replace_sections swaps single sections by position.
	 *
	 * @param array<string, mixed> $stored  The stored (cleaned) article.
	 * @param array<string, mixed> $changes The tool's input.
	 * @return array{article: array<string, mixed>, problems: list<string>}
	 */
	public static function merge( array $stored, array $changes ): array {
		$input = $stored;
		foreach ( array_keys( self::field_schemas() ) as $field ) {
			if ( array_key_exists( $field, $changes ) ) {
				$input[ $field ] = $changes[ $field ];
			}
		}

		$problems = [];
		foreach ( (array) ( $changes['replace_sections'] ?? [] ) as $replacement ) {
			$replacement = is_array( $replacement ) ? $replacement : [];
			$index       = (int) ( $replacement['index'] ?? -1 );
			if ( $index < 0 || $index >= count( (array) $input['sections'] ) ) {
				$problems[] = sprintf( 'replace_sections: there is no section %d (sections count from 0; the article has %d).', $index, count( (array) $input['sections'] ) );
				continue;
			}
			unset( $replacement['index'] );
			$input['sections'][ $index ] = array_merge( (array) $input['sections'][ $index ], $replacement );
		}

		$cleaned             = self::clean( $input );
		$cleaned['problems'] = array_values( array_unique( array_merge( $problems, $cleaned['problems'] ) ) );

		return $cleaned;
	}

	/**
	 * Builds the post's blocks from a cleaned article.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @param array<string, mixed> $plan    Its plan.
	 * @return array{content: string, text: string, words: int, links: list<array{url: string, where: string}>, bad_links: list<array{url: string, where: string}>, headings: list<array{level: int, text: string}>}
	 */
	public static function build( array $article, array $plan ): array {
		$out   = [];
		$text  = [];
		$links = [];
		$bad   = [];

		$collect = static function ( array $found, string $where ) use ( &$links, &$bad ): void {
			foreach ( $found as $link ) {
				if ( ! empty( $link['bad'] ) ) {
					$bad[] = [
						'url'   => $link['url'],
						'where' => $where,
					];
				} else {
					$links[] = [
						'url'   => $link['url'],
						'where' => $where,
					];
				}
			}
		};

		foreach ( $article['intro'] as $i => $block ) {
			$out[] = self::block_markup( $block, $found, $plain );
			$collect( $found, sprintf( 'intro block %d', $i + 1 ) );
			$text[] = $plain;
		}

		$labels = self::labels( $article );

		if ( [] !== $article['key_takeaways'] ) {
			$out[] = self::paragraph( '<strong>' . esc_html( $labels['key_takeaways'] ) . '</strong>' );
			$items = [];
			foreach ( $article['key_takeaways'] as $takeaway ) {
				$items[] = self::inline( $takeaway, $found );
				$collect( $found, 'key_takeaways' );
				$text[] = self::plain( $takeaway );
			}
			$out[] = self::list_markup( $items, false );
		}

		// Anchors for every heading, so a table of contents can link to them.
		$anchors  = [];
		$headings = [];
		foreach ( $article['sections'] as $s => $section ) {
			$anchors[ $s ] = self::anchor( $section['heading'], $anchors );
			$headings[]    = [
				'level' => (int) $section['level'],
				'text'  => $section['heading'],
			];
		}
		$faq_anchor = [] !== $article['faq'] ? self::anchor( $labels['faq'], $anchors ) : '';

		$count_so_far = self::count_words( implode( ' ', $text ) );
		$body_words   = $count_so_far;
		foreach ( $article['sections'] as $section ) {
			$body_words += self::count_words( $section['heading'] . ' ' . self::section_text( $section ) );
		}
		foreach ( $article['faq'] as $item ) {
			$body_words += self::count_words( $item['question'] . ' ' . $item['answer'] );
		}

		$level_two = array_filter( $article['sections'], static fn( $section ) => 2 === (int) $section['level'] );
		if ( $body_words > self::CONTENTS_FROM && count( $level_two ) >= 3 ) {
			$out[] = self::paragraph( '<strong>' . esc_html( $labels['contents'] ) . '</strong>' );
			$items = [];
			foreach ( $article['sections'] as $s => $section ) {
				if ( 2 === (int) $section['level'] ) {
					$items[] = '<a href="#' . esc_attr( $anchors[ $s ] ) . '">' . esc_html( self::plain( $section['heading'] ) ) . '</a>';
				}
			}
			if ( '' !== $faq_anchor ) {
				$items[] = '<a href="#' . esc_attr( $faq_anchor ) . '">' . esc_html( $labels['faq'] ) . '</a>';
			}
			$out[] = self::list_markup( $items, false );
		}

		foreach ( $article['sections'] as $s => $section ) {
			$out[]  = self::heading( esc_html( self::plain( $section['heading'] ) ), (int) $section['level'], $anchors[ $s ] );
			$text[] = self::plain( $section['heading'] );
			foreach ( $section['blocks'] as $b => $block ) {
				$out[] = self::block_markup( $block, $found, $plain );
				$collect( $found, sprintf( 'section %d ("%s") block %d', $s, mb_substr( $section['heading'], 0, 40 ), $b + 1 ) );
				$text[] = $plain;
			}
		}

		if ( [] !== $article['faq'] ) {
			$out[]  = self::heading( esc_html( $labels['faq'] ), 2, $faq_anchor );
			$taken  = $anchors;
			$taken[] = $faq_anchor;
			foreach ( $article['faq'] as $q => $item ) {
				$anchor  = self::anchor( $item['question'], $taken );
				$taken[] = $anchor;
				$out[]   = self::heading( esc_html( self::plain( $item['question'] ) ), 3, $anchor );
				$out[]   = self::paragraph( self::inline( $item['answer'], $found ) );
				$collect( $found, sprintf( 'faq %d', $q + 1 ) );
				$text[] = self::plain( $item['question'] ) . ' ' . self::plain( $item['answer'] );
			}
		}

		if ( ! empty( $plan['list_sources'] ) && [] !== $article['sources'] ) {
			$out[] = self::heading( esc_html( $labels['sources'] ), 2, self::anchor( $labels['sources'], $anchors ) );
			$items = [];
			foreach ( $article['sources'] as $source ) {
				$title   = '' !== $source['title'] ? $source['title'] : $source['url'];
				$item    = '<a href="' . esc_url( $source['url'] ) . '">' . esc_html( $title ) . '</a>';
				$items[] = '' !== $source['publisher'] ? $item . ', ' . esc_html( $source['publisher'] ) : $item;
			}
			$out[] = self::list_markup( $items, true );
		}

		if ( MERAF_Blogger_Settings::get( 'ai_line' ) ) {
			$line = (string) MERAF_Blogger_Settings::get( 'ai_line_text' );
			$line = '' !== $line ? $line : __( 'This article was written with AI assistance.', 'meraf-automated-blogger' );
			$out[] = self::paragraph( '<em>' . esc_html( $line ) . '</em>' );
		}

		$plain_text = trim( implode( "\n", array_filter( $text, 'strlen' ) ) );

		return [
			// No bracket stays a bracket: WordPress runs shortcodes over
			// the_content, and an article's words come from a model that read
			// the web, so "[gallery]" in a paragraph printed the gallery
			// (review, 27 Nov 2026). Readers see the same [ and ], an address
			// with one opens as before, and the builder's own markup has none.
			'content'   => str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], implode( "\n\n", array_filter( $out, 'strlen' ) ) ),
			'text'      => $plain_text,
			'words'     => self::count_words( $plain_text ),
			'links'     => $links,
			'bad_links' => $bad,
			'headings'  => $headings,
		];
	}

	/**
	 * Checks a built article against the rules (the plan, §4.5). Problems
	 * keep it from being scheduled; warnings are passed on.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @param array<string, mixed> $built   Its build.
	 * @param array<string, mixed> $plan    Its plan.
	 * @param int                  $post_id The post it already is, or 0.
	 * @return array{problems: list<string>, warnings: list<string>}
	 */
	public static function check( array $article, array $built, array $plan, int $post_id = 0 ): array {
		$problems = [];
		$warnings = [];
		$keyword  = $article['focus_keyword'];
		$lower    = static fn( string $value ) => mb_strtolower( str_replace( '’', "'", $value ) );

		// The title, the address and the search snippet.
		$title_length = mb_strlen( $article['title'] );
		if ( $title_length < 10 || $title_length > 120 ) {
			$problems[] = sprintf( 'The title is %d characters; give one of 10 to 120.', $title_length );
		}
		$same = self::same_title( $article['title'], $post_id );
		if ( null !== $same ) {
			$problems[] = sprintf( 'Another post already has this title: "%s". Write a title of its own.', $same );
		}

		// An empty slug is made from the focus keyword, short by design.
		$slug = $article['slug'];
		if ( '' !== $slug && ( strlen( $slug ) > 60 || count( explode( '-', $slug ) ) > 8 ) ) {
			$problems[] = sprintf( 'The slug "%s" is too long: keep it to 60 characters and eight words at most, built on the focus keyword.', $slug );
		}

		$seo_title = '' !== $article['seo_title'] ? $article['seo_title'] : $article['title'];
		if ( mb_strlen( $seo_title ) > 60 ) {
			$problems[] = sprintf( 'seo_title is %d characters; search results show about 60. Shorten it to 60 or fewer.', mb_strlen( $seo_title ) );
		}
		$description_length = mb_strlen( $article['meta_description'] );
		if ( $description_length < 70 || $description_length > 155 ) {
			$problems[] = sprintf( 'meta_description is %d characters; give one of 70 to 155.', $description_length );
		}

		if ( '' !== $keyword ) {
			if ( ! str_contains( $lower( $article['title'] . ' ' . $seo_title ), $lower( $keyword ) ) ) {
				$warnings[] = 'The focus keyword isn\'t in the title or seo_title; searchers look for their words there.';
			}
			if ( ! str_contains( $lower( $article['meta_description'] ), $lower( $keyword ) ) ) {
				$warnings[] = 'The focus keyword isn\'t in meta_description.';
			}
			$opening = implode( ' ', array_slice( preg_split( '/\s+/u', $built['text'] ) ?: [], 0, 120 ) );
			if ( ! str_contains( $lower( $opening ), $lower( $keyword ) ) ) {
				$warnings[] = 'The focus keyword doesn\'t appear in the first 120 words.';
			}
		}

		// Length and structure.
		$min = (int) $plan['min_words'];
		$max = (int) $plan['max_words'];
		if ( $built['words'] < $min || $built['words'] > $max ) {
			$problems[] = sprintf( 'The article is %1$d words; this plan asks for %2$d to %3$d. Change the substance, never pad.', $built['words'], $min, $max );
		}

		$level_two = count( array_filter( $article['sections'], static fn( $section ) => 2 === (int) $section['level'] ) );
		if ( $level_two < 2 ) {
			$problems[] = 'Give the body at least two level-2 sections, each a clear heading.';
		}
		if ( isset( $article['sections'][0] ) && 3 === (int) $article['sections'][0]['level'] ) {
			$problems[] = 'The first section is level 3; a level-3 heading belongs under a level-2 one.';
		}
		foreach ( $article['sections'] as $s => $section ) {
			if ( '' === $section['heading'] ) {
				$problems[] = sprintf( 'Section %d has no heading.', $s );
			}
			if ( [] === $section['blocks'] ) {
				$problems[] = sprintf( 'Section %d ("%s") has no content.', $s, mb_substr( $section['heading'], 0, 60 ) );
			}
		}
		if ( [] === $article['intro'] ) {
			$problems[] = 'Give an intro: the opening paragraphs before the first heading.';
		}
		if ( [] === $article['key_takeaways'] && $built['words'] > 1000 ) {
			$warnings[] = 'No key_takeaways: three to five short ones help readers who skim.';
		}

		// Links: this website's, published; others http(s).
		foreach ( $built['bad_links'] as $link ) {
			$problems[] = sprintf( 'In %1$s, "%2$s" isn\'t a web address; links must be http(s).', $link['where'], mb_substr( $link['url'], 0, 100 ) );
		}
		$internal = [];
		foreach ( $built['links'] as $link ) {
			if ( ! MERAF_Blogger_Links::is_internal( $link['url'] ) ) {
				continue;
			}
			if ( null === MERAF_Blogger_Links::resolve( $link['url'] ) ) {
				$problems[] = sprintf( 'In %1$s, %2$s isn\'t a published page of this website. Link only to addresses from search-site or the brief.', $link['where'], $link['url'] );
				continue;
			}
			$internal[ MERAF_Blogger_Links::normalise( $link['url'] ) ] = true;
		}
		$count = count( $internal );
		if ( $count < (int) $plan['links_min'] || $count > (int) $plan['links_max'] ) {
			$problems[] = sprintf( 'The article links to %1$d different pages of this website; this plan asks for %2$d to %3$d. Use search-site to find relevant ones.', $count, (int) $plan['links_min'], (int) $plan['links_max'] );
		}

		$cta = MERAF_Blogger_Settings::cta_url();
		if ( 'end' === MERAF_Blogger_Settings::get( 'cta_mode' ) && '' !== $cta ) {
			$found = false;
			foreach ( $built['links'] as $link ) {
				if ( MERAF_Blogger_Links::normalise( $link['url'] ) === MERAF_Blogger_Links::normalise( $cta ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$problems[] = sprintf( 'The call to action is missing: end the article with a natural sentence that links to %s.', $cta );
			}
		}

		// Sources.
		$sources = 0;
		foreach ( $article['sources'] as $n => $source ) {
			if ( MERAF_Blogger_Links::is_internal( $source['url'] ) ) {
				$problems[] = sprintf( 'Source %1$d (%2$s) is this website; sources are other websites. Link to this website in the text instead.', $n + 1, $source['url'] );
				continue;
			}
			if ( 'https' !== strtolower( (string) wp_parse_url( $source['url'], PHP_URL_SCHEME ) ) ) {
				$problems[] = sprintf( 'Source %1$d (%2$s) isn\'t https; use the https address or another source.', $n + 1, $source['url'] );
				continue;
			}
			++$sources;
		}
		if ( $sources < (int) $plan['sources_min'] ) {
			$problems[] = sprintf( 'The article has %1$d sources; this plan asks for at least %2$d, each an https page that supports a fact in it.', $sources, (int) $plan['sources_min'] );
		}

		// Words never to use, and phrases that sound machine-made.
		$all_text = $article['title'] . "\n" . $seo_title . "\n" . $article['meta_description'] . "\n" . $built['text'];
		foreach ( MERAF_Blogger_Settings::lines( 'words_never' ) as $word ) {
			$hits = self::occurrences( $all_text, $word );
			if ( $hits > 0 ) {
				$problems[] = sprintf( 'The article uses "%1$s" (%2$d times), which this website never uses. Rewrite those sentences.', $word, $hits );
			}
		}

		$machine = [];
		$total   = 0;
		foreach ( MERAF_Blogger_Settings::lines( 'machine_phrases' ) as $phrase ) {
			$hits = self::occurrences( $all_text, $phrase );
			if ( $hits > 0 ) {
				$machine[] = sprintf( '"%1$s" (%2$d)', $phrase, $hits );
				$total    += $hits;
			}
		}
		if ( $total > 3 ) {
			$problems[] = sprintf( 'The article has %1$d phrases readers recognise as machine-written: %2$s. Rewrite them in plain words.', $total, implode( ', ', $machine ) );
		} elseif ( $total > 0 ) {
			$warnings[] = sprintf( 'Phrases readers recognise as machine-written: %s. Consider plain words instead.', implode( ', ', $machine ) );
		}

		// Symbols many fonts don't have (owner, 20 Nov 2026): Claude drew a
		// printed list's tick boxes as "In ☐ and Paid ☐", and on a phone
		// qrsvp.pro showed them as a broken character.
		foreach ( self::odd_characters( $article ) as $where => $chars ) {
			$problems[] = sprintf(
				'In %1$s: %2$s. Many fonts don\'t have such symbols, so readers may see an empty box or a broken character. Use words instead: a list for a checklist, Yes or No in a table.',
				$where,
				implode( ', ', array_map( static fn( string $char ): string => sprintf( '"%1$s" (U+%2$04X)', $char, MERAF_Blogger_Title_Card::code_points( $char )[0] ?? 0 ), $chars ) )
			);
		}

		// Figures with no source near them.
		$unsourced = self::unsourced_figures( $article );
		if ( [] !== $unsourced ) {
			$warnings[] = sprintf( 'Figures without a link to their source in the same paragraph: %s. Link each to its source, or take it out unless it comes from the brief\'s facts.', implode( '; ', array_slice( $unsourced, 0, 5 ) ) );
		}

		// Images.
		$image_mode = MERAF_Blogger_Settings::image_mode( $plan );
		foreach ( self::image_blocks( $article ) as $where => $block ) {
			if ( 'media' !== $image_mode ) {
				$problems[] = sprintf( 'In %s: this plan doesn\'t put images in articles. Remove the image block.', $where );
				continue;
			}
			if ( ! wp_attachment_is_image( (int) $block['media_id'] ) ) {
				$problems[] = sprintf( 'In %1$s, media_id %2$d isn\'t an image in the Media Library. Use search-media.', $where, (int) $block['media_id'] );
			}
			if ( '' === $block['alt'] ) {
				$problems[] = sprintf( 'In %s, the image has no alt text. Describe what it shows.', $where );
			}
		}
		if ( null !== $article['image'] ) {
			if ( 'media' !== $image_mode ) {
				$warnings[] = 'This plan doesn\'t take a featured image from the Media Library, so the image was left out.';
			} elseif ( ! wp_attachment_is_image( (int) $article['image']['media_id'] ) ) {
				$problems[] = sprintf( 'image.media_id %d isn\'t an image in the Media Library. Use search-media.', (int) $article['image']['media_id'] );
			} elseif ( '' === $article['image']['alt'] && '' === (string) get_post_meta( (int) $article['image']['media_id'], '_wp_attachment_image_alt', true ) ) {
				$problems[] = 'The featured image has no alt text. Give image.alt.';
			}
		}

		/**
		 * Filters an article's problems and warnings: an extension checks its
		 * own fields (pictures made by AI: image_prompt and image_alt). A
		 * problem keeps the article a draft until it's fixed.
		 *
		 * @param array{problems: list<string>, warnings: list<string>} $checks  Its own, empty.
		 * @param array<string, mixed>                                  $article The cleaned article.
		 * @param array<string, mixed>                                  $plan    Its plan.
		 * @param int                                                   $post_id The post, or 0 before it exists.
		 */
		$extra = apply_filters( 'meraf_blogger_article_checks', [ 'problems' => [], 'warnings' => [] ], $article, $plan, $post_id );
		if ( is_array( $extra ) ) {
			$problems = array_merge( $problems, array_map( 'strval', (array) ( $extra['problems'] ?? [] ) ) );
			$warnings = array_merge( $warnings, array_map( 'strval', (array) ( $extra['warnings'] ?? [] ) ) );
		}

		// The few headings the website adds, in the article's language.
		$language = MERAF_Blogger_Settings::language( $plan );
		if ( ! str_starts_with( $language, 'en' ) ) {
			$needed = [];
			if ( [] !== $article['faq'] && ! isset( $article['labels']['faq'] ) ) {
				$needed[] = 'faq';
			}
			if ( [] !== $article['key_takeaways'] && ! isset( $article['labels']['key_takeaways'] ) ) {
				$needed[] = 'key_takeaways';
			}
			if ( ! empty( $plan['list_sources'] ) && [] !== $article['sources'] && ! isset( $article['labels']['sources'] ) ) {
				$needed[] = 'sources';
			}
			if ( $built['words'] > self::CONTENTS_FROM && ! isset( $article['labels']['contents'] ) ) {
				$needed[] = 'contents';
			}
			if ( [] !== $needed ) {
				$problems[] = sprintf( 'This article is in %1$s: give labels.%2$s in that language.', $language, implode( ', labels.', $needed ) );
			}
		}

		// Too close to something already on the website.
		foreach ( self::similar( $built['text'], $keyword, $post_id ) as $match ) {
			$which = '' !== $match['title'] ? '"' . $match['title'] . '"' : 'an unpublished post on this website';
			if ( $match['score'] >= self::SIMILAR_BLOCK ) {
				$problems[] = sprintf( 'About %1$d%% of this article\'s phrasing matches %2$s. Write it in your own words, from a different angle.', (int) round( 100 * $match['score'] ), $which );
			} elseif ( $match['score'] >= self::SIMILAR_WARN ) {
				$warnings[] = sprintf( 'About %1$d%% of this article\'s phrasing matches %2$s.', (int) round( 100 * $match['score'] ), $which );
			}
		}

		return [
			'problems' => array_values( array_unique( $problems ) ),
			'warnings' => array_values( array_unique( $warnings ) ),
		];
	}

	/**
	 * The categories a post gets, from the plan's rules and Claude's choice.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @param array<string, mixed> $plan    Its plan.
	 * @return array{ids: list<int>, problems: list<string>}
	 */
	public static function categories( array $article, array $plan ): array {
		if ( ! is_object_in_taxonomy( (string) $plan['post_type'], 'category' ) ) {
			return [
				'ids'      => [],
				'problems' => [],
			];
		}

		$ticked = array_values( array_filter( array_map( 'intval', (array) $plan['categories'] ), static fn( $id ) => get_term( $id, 'category' ) instanceof WP_Term ) );
		if ( 'fixed' === $plan['category_mode'] ) {
			return [
				'ids'      => [ $ticked[0] ?? (int) get_option( 'default_category' ) ],
				'problems' => [],
			];
		}

		$names = self::category_names( $plan );
		if ( '' === $article['category'] ) {
			// With none ticked, WordPress's default category applies.
			return [
				'ids'      => [],
				'problems' => [] === $ticked ? [] : [ sprintf( 'Choose a category: one of %s.', implode( ', ', array_map( static fn( $name ) => '"' . $name . '"', $names ) ) ) ],
			];
		}

		$wanted = mb_strtolower( $article['category'] );
		foreach ( $names as $id => $name ) {
			if ( mb_strtolower( $name ) === $wanted || ( get_term( $id, 'category' ) instanceof WP_Term && get_term( $id, 'category' )->slug === sanitize_title( $article['category'] ) ) ) {
				return [
					'ids'      => [ (int) $id ],
					'problems' => [],
				];
			}
		}

		return [
			'ids'      => [],
			'problems' => [ sprintf( 'The category "%1$s" isn\'t one this plan may use. Choose one of %2$s; the website never makes a new category.', $article['category'], implode( ', ', array_map( static fn( $name ) => '"' . $name . '"', $names ) ) ) ],
		];
	}

	/**
	 * The categories a plan offers, by id.
	 *
	 * @param array<string, mixed> $plan A plan.
	 * @return array<int, string>
	 */
	public static function category_names( array $plan ): array {
		$ids   = array_map( 'intval', (array) $plan['categories'] );
		$terms = get_terms(
			[
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'include'    => [] === $ids ? [] : $ids,
				'number'     => 100,
			]
		);

		$names = [];
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$names[ (int) $term->term_id ] = wp_specialchars_decode( $term->name, ENT_QUOTES );
		}

		return $names;
	}

	/**
	 * The tags a post gets: existing ones, and new ones only as far as the
	 * plan allows.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @param array<string, mixed> $plan    Its plan.
	 * @return array{names: list<string>, warnings: list<string>}
	 */
	public static function tags( array $article, array $plan ): array {
		if ( ! is_object_in_taxonomy( (string) $plan['post_type'], 'post_tag' ) || 0 === (int) $plan['max_tags'] ) {
			return [
				'names'    => [],
				'warnings' => [] === $article['tags'] ? [] : [ 'This plan doesn\'t tag articles, so the tags were left out.' ],
			];
		}

		$names    = [];
		$new      = 0;
		$dropped  = [];
		$allow    = 'new' === $plan['tags_mode'] ? (int) $plan['new_tags'] : 0;
		foreach ( $article['tags'] as $tag ) {
			$term = get_term_by( 'name', $tag, 'post_tag' );
			if ( ! $term instanceof WP_Term ) {
				$term = get_term_by( 'slug', sanitize_title( $tag ), 'post_tag' );
			}
			if ( $term instanceof WP_Term ) {
				$names[] = wp_specialchars_decode( $term->name, ENT_QUOTES );
			} elseif ( $new < $allow ) {
				$names[] = $tag;
				++$new;
			} else {
				$dropped[] = $tag;
			}
		}

		$names    = array_values( array_unique( $names ) );
		$warnings = [];
		if ( [] !== $dropped ) {
			$warnings[] = sprintf( 'Tags left out (this plan adds at most %1$d new tag(s) per article): %2$s.', $allow, implode( ', ', $dropped ) );
		}
		if ( count( $names ) > (int) $plan['max_tags'] ) {
			$warnings[] = sprintf( 'Only the first %d tags were kept.', (int) $plan['max_tags'] );
			$names      = array_slice( $names, 0, (int) $plan['max_tags'] );
		}

		return [
			'names'    => $names,
			'warnings' => $warnings,
		];
	}

	/**
	 * Words in a text: runs of letters and digits, and every two CJK
	 * characters as one (those languages don't separate words with spaces).
	 *
	 * @param string $text Plain text.
	 */
	public static function count_words( string $text ): int {
		$cjk   = preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', $text );
		$text  = (string) preg_replace( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', ' ', $text );
		$words = preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’\-]*/u', $text );

		return (int) $words + (int) ceil( (int) $cjk / 2 );
	}

	/**
	 * How often a word or phrase occurs, whole words only, ignoring case and
	 * the kind of apostrophe.
	 *
	 * @param string $text   Text.
	 * @param string $phrase A word or phrase.
	 */
	public static function occurrences( string $text, string $phrase ): int {
		$phrase = trim( str_replace( '’', "'", $phrase ) );
		if ( '' === $phrase ) {
			return 0;
		}

		$pattern = '/(?<![\p{L}\p{N}])' . str_replace( '\'', '[\'’]', preg_quote( $phrase, '/' ) ) . '(?![\p{L}\p{N}])/iu';

		return (int) preg_match_all( $pattern, $text );
	}

	/**
	 * Posts whose wording overlaps the article: the share of the article's
	 * five-word runs found in each, for the closest few.
	 *
	 * @param string $text    The article's plain text.
	 * @param string $keyword Its focus keyword.
	 * @param int    $exclude Its own post.
	 * @return list<array{post_id: int, title: string, score: float}>
	 */
	public static function similar( string $text, string $keyword, int $exclude = 0 ): array {
		$mine = self::shingles( $text );
		if ( [] === $mine ) {
			return [];
		}

		$ids = [];
		foreach ( array_filter( [ $keyword, implode( ' ', array_slice( preg_split( '/\s+/u', $text ) ?: [], 0, 6 ) ) ] ) as $search ) {
			$query = new WP_Query(
				[
					'post_type'              => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
					'post_status'            => [ 'publish', 'future', 'pending', 'draft' ],
					's'                      => $search,
					'posts_per_page'         => 8,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				]
			);
			$ids = array_merge( $ids, array_map( 'intval', $query->posts ) );
		}

		$matches = [];
		foreach ( array_unique( $ids ) as $id ) {
			if ( $id === $exclude ) {
				continue; // The article itself, being revised.
			}
			$post = get_post( $id );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$theirs = self::shingles( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) );
			if ( [] === $theirs ) {
				continue;
			}
			$score = count( array_intersect_key( $mine, $theirs ) ) / count( $mine );
			if ( $score >= self::SIMILAR_WARN ) {
				$matches[] = [
					'post_id' => (int) $post->ID,
					// '' for another person's unpublished post: its title isn't the
					// connection's to read (MERAF_Blogger_Research::nameable()).
					'title'   => MERAF_Blogger_Research::nameable( $post ) ? wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) : '',
					'score'   => $score,
				];
			}
		}

		usort( $matches, static fn( $a, $b ) => $b['score'] <=> $a['score'] );

		return array_slice( $matches, 0, 3 );
	}

	/**
	 * Five-word runs of a text, as a set.
	 *
	 * @param string $text Plain text.
	 * @return array<string, true>
	 */
	private static function shingles( string $text ): array {
		preg_match_all( '/[\p{L}\p{N}]+/u', mb_strtolower( $text ), $m );
		$words = $m[0];
		$set   = [];
		for ( $i = 0, $n = count( $words ) - 4; $i < $n && count( $set ) < 5000; $i++ ) {
			$set[ implode( ' ', array_slice( $words, $i, 5 ) ) ] = true;
		}

		return $set;
	}

	/**
	 * Figures (percentages, money, large numbers, "3 in 5") in paragraphs,
	 * list items and table cells that link to nothing.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @return list<string> Snippets.
	 */
	private static function unsourced_figures( array $article ): array {
		$pattern = '/(?:[$€£¥₹₱]\s?\d[\d,.]*|\d[\d,.]*\s?(?:%|percent|per cent)|\b\d+(?:[.,]\d+)?\s(?:million|billion|thousand)\b|\b\d+\s(?:in|out of)\s\d+\b|\b\d{1,3}(?:,\d{3})+\b)/iu';

		$pieces = [];
		$blocks = $article['intro'];
		foreach ( $article['sections'] as $section ) {
			$blocks = array_merge( $blocks, $section['blocks'] );
		}
		foreach ( $blocks as $block ) {
			switch ( $block['type'] ) {
				case 'paragraph':
				case 'quote':
					$pieces[] = $block['text'];
					break;
				case 'list':
					$pieces = array_merge( $pieces, $block['items'] );
					break;
				case 'table':
					foreach ( $block['rows'] as $row ) {
						$pieces[] = implode( ' | ', $row );
					}
					break;
			}
		}
		foreach ( $article['faq'] as $item ) {
			$pieces[] = $item['answer'];
		}

		$snippets = [];
		foreach ( $pieces as $piece ) {
			if ( str_contains( $piece, '](' ) || ! preg_match( $pattern, $piece, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$plain      = self::plain( $piece );
			$at         = max( 0, mb_strpos( $plain, $m[0][0] ) - 30 );
			$snippets[] = '"…' . trim( mb_substr( $plain, (int) $at, 80 ) ) . '…"';
		}

		return $snippets;
	}

	/**
	 * The characters in an article that many fonts don't have, by where
	 * they are, in build()'s words (owner, 20 Nov 2026). The store theme's
	 * font had no ☐: a phone borrowed one from another font, and elsewhere
	 * it may be an empty box; either way readers took it for a broken
	 * character. Refused: Unicode's "other symbols" from U+2000 on (☐ ✓ ★,
	 * emoji), characters for private use and characters Unicode hasn't
	 * assigned. Kept: letters, marks, numbers and punctuation of every
	 * script, currency and maths signs, KEPT_SYMBOLS, the symbols East Asian
	 * writing uses, and a script's own signs below U+2000 (Arabic, Tamil,
	 * Tibetan…), so an article in any language passes.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @return array<string, list<string>>
	 */
	public static function odd_characters( array $article ): array {
		$places = [
			'title'            => $article['title'],
			'seo_title'        => $article['seo_title'],
			'meta_description' => $article['meta_description'],
		];
		foreach ( $article['intro'] as $i => $block ) {
			$places[ sprintf( 'intro block %d', $i + 1 ) ] = self::visible_text( $block );
		}
		$places['key_takeaways'] = implode( "\n", $article['key_takeaways'] );
		foreach ( $article['sections'] as $s => $section ) {
			$places[ sprintf( 'section %d heading', $s ) ] = $section['heading'];
			foreach ( $section['blocks'] as $b => $block ) {
				$places[ sprintf( 'section %d block %d', $s, $b + 1 ) ] = self::visible_text( $block );
			}
		}
		foreach ( $article['faq'] as $f => $item ) {
			$places[ sprintf( 'faq item %d', $f + 1 ) ] = $item['question'] . "\n" . $item['answer'];
		}
		foreach ( $article['sources'] as $n => $source ) {
			$places[ sprintf( 'source %d', $n + 1 ) ] = $source['title'];
		}
		$places['tags']   = implode( "\n", $article['tags'] );
		$places['labels'] = implode( "\n", $article['labels'] );
		/**
		 * Filters the article's text readers see, checked for characters many
		 * fonts lack: an extension adds its own fields (a picture's alt text).
		 *
		 * @param array<string, string> $places  Where => text.
		 * @param array<string, mixed>  $article The cleaned article.
		 */
		$places = (array) apply_filters( 'meraf_blogger_article_text', $places, $article );
		if ( null !== $article['image'] ) {
			$places['image.alt'] = $article['image']['alt'];
		}

		$found = [];
		foreach ( $places as $where => $text ) {
			if ( ! preg_match_all( '/[\p{So}\p{Co}\p{Cn}]/u', (string) $text, $matches ) ) {
				continue;
			}
			$odd = array_values( array_unique( array_filter( $matches[0], static fn( string $char ): bool => self::is_odd( $char ) ) ) );
			if ( [] !== $odd ) {
				$found[ $where ] = $odd;
			}
		}

		return $found;
	}

	/**
	 * Whether a symbol is one many fonts lack (odd_characters()).
	 *
	 * @param string $char One character of Unicode's "other symbol", private
	 *                     use or unassigned kind.
	 */
	private static function is_odd( string $char ): bool {
		if ( in_array( $char, self::KEPT_SYMBOLS, true ) ) {
			return false;
		}
		if ( 1 === preg_match( '/[\p{Co}\p{Cn}]/u', $char ) ) {
			return true; // No font the reader has draws these.
		}
		// Never mb_ord(): WordPress's own only from 7.1 (Plugin Check's error).
		$code = MERAF_Blogger_Title_Card::code_points( $char )[0] ?? 0;
		if ( $code < 0x2000 ) {
			return false; // A script's own sign, drawn by that script's fonts.
		}
		foreach ( self::EAST_ASIAN_SYMBOLS as [ $from, $to ] ) {
			if ( $code >= $from && $code <= $to ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The words a reader sees in a block: every text, never its type, an
	 * address or a media id.
	 *
	 * @param array<string, mixed> $block A cleaned block.
	 */
	private static function visible_text( array $block ): string {
		$parts = [];
		array_walk_recursive(
			$block,
			static function ( $value, $key ) use ( &$parts ): void {
				if ( is_string( $value ) && ! in_array( $key, [ 'type', 'url', 'media_id' ], true ) ) {
					$parts[] = $value;
				}
			}
		);

		return implode( "\n", $parts );
	}

	/**
	 * The image blocks of an article, by where they are.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @return array<string, array<string, mixed>>
	 */
	private static function image_blocks( array $article ): array {
		$images = [];
		foreach ( $article['intro'] as $i => $block ) {
			if ( 'image' === $block['type'] ) {
				$images[ sprintf( 'intro block %d', $i + 1 ) ] = $block;
			}
		}
		foreach ( $article['sections'] as $s => $section ) {
			foreach ( $section['blocks'] as $b => $block ) {
				if ( 'image' === $block['type'] ) {
					$images[ sprintf( 'section %d block %d', $s, $b + 1 ) ] = $block;
				}
			}
		}

		return $images;
	}

	/**
	 * Another post with the same title, if one exists.
	 *
	 * @param string $title   A title.
	 * @param int    $exclude A post that doesn't count.
	 */
	private static function same_title( string $title, int $exclude ): ?string {
		global $wpdb;

		if ( '' === $title ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one lookup by title, no cache to keep in step.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_title FROM %i WHERE LOWER( post_title ) = %s AND ID <> %d AND post_status IN ( 'publish', 'future', 'pending', 'draft', 'private' ) AND post_type NOT IN ( 'revision', 'nav_menu_item', 'attachment' ) LIMIT 1",
				$wpdb->posts,
				mb_strtolower( $title ),
				$exclude
			)
		);

		return is_string( $found ) ? $found : null;
	}

	/**
	 * The added headings' words: the article's own, else the website's
	 * language.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @return array{contents: string, key_takeaways: string, faq: string, sources: string}
	 */
	private static function labels( array $article ): array {
		return array_merge(
			[
				'contents'      => __( 'Contents', 'meraf-automated-blogger' ),
				'key_takeaways' => __( 'Key takeaways', 'meraf-automated-blogger' ),
				'faq'           => __( 'Frequently asked questions', 'meraf-automated-blogger' ),
				'sources'       => __( 'Sources', 'meraf-automated-blogger' ),
			],
			$article['labels']
		);
	}

	/**
	 * Cleans one section.
	 *
	 * @param array<string, mixed> $section  The section.
	 * @param int                  $s        Its position.
	 * @param list<string>         $problems Problems found.
	 * @return array{heading: string, level: int, blocks: list<array<string, mixed>>}
	 */
	private static function clean_section( array $section, int $s, array &$problems ): array {
		$heading = self::line( $section['heading'] ?? '', 200, sprintf( 'section %d heading', $s ), $problems );
		$blocks  = [];
		foreach ( array_values( (array) ( $section['blocks'] ?? [] ) ) as $b => $block ) {
			$clean = self::clean_block( $block, sprintf( 'section %d ("%s") block %d', $s, mb_substr( $heading, 0, 40 ), $b + 1 ), $problems );
			if ( null !== $clean ) {
				$blocks[] = $clean;
			}
		}

		return [
			'heading' => $heading,
			'level'   => 3 === (int) ( $section['level'] ?? 2 ) ? 3 : 2,
			'blocks'  => $blocks,
		];
	}

	/**
	 * Cleans one block, or null if it's empty.
	 *
	 * @param mixed        $block    The block.
	 * @param string       $where    Where it is, for problems.
	 * @param list<string> $problems Problems found.
	 * @return array<string, mixed>|null
	 */
	private static function clean_block( $block, string $where, array &$problems ): ?array {
		if ( ! is_array( $block ) ) {
			return null;
		}

		$type = (string) ( $block['type'] ?? 'paragraph' );
		switch ( $type ) {
			case 'list':
				$items = [];
				foreach ( (array) ( $block['items'] ?? [] ) as $item ) {
					$item = self::line( $item, 1500, $where, $problems );
					if ( '' !== $item ) {
						$items[] = $item;
					}
				}
				if ( [] === $items ) {
					$problems[] = sprintf( 'In %s, the list has no items.', $where );
					return null;
				}
				return [
					'type'    => 'list',
					'ordered' => ! empty( $block['ordered'] ),
					'items'   => $items,
				];

			case 'table':
				$header = [];
				foreach ( (array) ( $block['header'] ?? [] ) as $cell ) {
					$header[] = self::line( $cell, 200, $where, $problems );
				}
				$rows = [];
				foreach ( (array) ( $block['rows'] ?? [] ) as $row ) {
					$cells = [];
					foreach ( (array) $row as $cell ) {
						$cells[] = self::line( $cell, 600, $where, $problems );
					}
					if ( [] !== array_filter( $cells, 'strlen' ) ) {
						$rows[] = $cells;
					}
				}
				if ( [] === $rows ) {
					$problems[] = sprintf( 'In %s, the table has no rows.', $where );
					return null;
				}
				$width = max( count( $header ), max( array_map( 'count', $rows ) ) );
				if ( [] !== $header && count( $header ) < $width ) {
					$header = array_pad( $header, $width, '' );
				}
				foreach ( $rows as $r => $cells ) {
					$rows[ $r ] = array_pad( $cells, $width, '' );
				}
				return [
					'type'    => 'table',
					'header'  => $header,
					'rows'    => $rows,
					'caption' => self::line( $block['caption'] ?? '', 300, $where, $problems ),
				];

			case 'quote':
				$text = self::line( $block['text'] ?? '', 5000, $where, $problems );
				$url  = MERAF_Blogger_Links::absolute( (string) ( $block['url'] ?? '' ) );
				if ( '' === $text ) {
					return null;
				}
				if ( '' === $url || MERAF_Blogger_Links::is_internal( $url ) ) {
					$problems[] = sprintf( 'In %s, the quote needs url: the address of the page it\'s quoted from. Quote only real, published words.', $where );
				}
				return [
					'type' => 'quote',
					'text' => $text,
					'cite' => self::line( $block['cite'] ?? '', 300, $where, $problems ),
					'url'  => $url,
				];

			case 'image':
				return [
					'type'     => 'image',
					'media_id' => max( 0, (int) ( $block['media_id'] ?? 0 ) ),
					'alt'      => self::line( $block['alt'] ?? '', 300, $where, $problems ),
					'caption'  => self::line( $block['caption'] ?? '', 300, $where, $problems ),
				];

			default:
				if ( 'paragraph' !== $type ) {
					$problems[] = sprintf( 'In %1$s, "%2$s" isn\'t a block type; use paragraph, list, table, quote or image.', $where, mb_substr( $type, 0, 30 ) );
				}
				$text = self::line( $block['text'] ?? '', 5000, $where, $problems );
				return '' === $text ? null : [
					'type' => 'paragraph',
					'text' => $text,
				];
		}
	}

	/**
	 * One line of text: tags removed (and reported), white space made
	 * single, cut to a length.
	 *
	 * @param mixed        $value    A value.
	 * @param int          $max      The most characters.
	 * @param string       $where    Where it is, for problems.
	 * @param list<string> $problems Problems found.
	 */
	private static function line( $value, int $max, string $where, array &$problems ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 1 === preg_match( '/<\/?[a-z][a-z0-9-]*(?:\s[^>]*)?>/i', $value ) ) {
			$problems[] = sprintf( 'In %s, remove the HTML tags: write plain text, with **bold**, *italic* and [label](https://address) only.', $where );
			$value      = wp_strip_all_tags( $value );
		}
		$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		$value = trim( (string) preg_replace( '/\s+/u', ' ', $value ) );

		return mb_substr( $value, 0, $max );
	}

	/**
	 * A section's text, for counting.
	 *
	 * @param array<string, mixed> $section A cleaned section.
	 */
	private static function section_text( array $section ): string {
		$text = [];
		foreach ( $section['blocks'] as $block ) {
			self::block_markup( $block, $found, $plain );
			$text[] = $plain;
		}

		return implode( ' ', $text );
	}

	/**
	 * One block's markup, the links it holds and its plain text.
	 *
	 * @param array<string, mixed>                                      $block A cleaned block.
	 * @param list<array{url: string, label?: string, bad?: bool}>|null $found Links found (out).
	 * @param string|null                                               $plain Plain text (out).
	 */
	private static function block_markup( array $block, ?array &$found, ?string &$plain ): string {
		$found = [];

		switch ( $block['type'] ) {
			case 'list':
				$items = [];
				$texts = [];
				foreach ( $block['items'] as $item ) {
					$items[] = self::inline( $item, $links );
					$found   = array_merge( $found, $links );
					$texts[] = self::plain( $item );
				}
				$plain = implode( "\n", $texts );
				return self::list_markup( $items, (bool) $block['ordered'] );

			case 'table':
				$head  = '';
				$texts = [];
				if ( [] !== array_filter( $block['header'], 'strlen' ) ) {
					$cells = '';
					foreach ( $block['header'] as $cell ) {
						$cells  .= '<th>' . self::inline( $cell, $links ) . '</th>';
						$found   = array_merge( $found, $links );
						$texts[] = self::plain( $cell );
					}
					$head = '<thead><tr>' . $cells . '</tr></thead>';
				}
				$body = '';
				foreach ( $block['rows'] as $row ) {
					$cells = '';
					foreach ( $row as $cell ) {
						$cells  .= '<td>' . self::inline( $cell, $links ) . '</td>';
						$found   = array_merge( $found, $links );
						$texts[] = self::plain( $cell );
					}
					$body .= '<tr>' . $cells . '</tr>';
				}
				$caption = '';
				if ( '' !== $block['caption'] ) {
					$caption = '<figcaption class="wp-element-caption">' . self::inline( $block['caption'], $links ) . '</figcaption>';
					$found   = array_merge( $found, $links );
				}
				$plain = implode( ' ', $texts );
				return "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\">" . $head . '<tbody>' . $body . '</tbody></table>' . $caption . "</figure>\n<!-- /wp:table -->";

			case 'quote':
				$inner = self::paragraph( self::inline( $block['text'], $links ) );
				$found = $links;
				if ( '' !== $block['url'] ) {
					$found[] = [ 'url' => $block['url'] ];
				}
				$cite  = '' !== $block['cite'] ? $block['cite'] : (string) wp_parse_url( $block['url'], PHP_URL_HOST );
				$cite  = '' !== $block['url'] && '' !== $cite ? '<a href="' . esc_url( $block['url'] ) . '">' . esc_html( $cite ) . '</a>' : esc_html( $cite );
				$plain = self::plain( $block['text'] );
				return "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . $inner . ( '' !== $cite ? '<cite>' . $cite . '</cite>' : '' ) . "</blockquote>\n<!-- /wp:quote -->";

			case 'image':
				$plain = '';
				$id    = (int) $block['media_id'];
				$src   = wp_get_attachment_image_src( $id, 'large' );
				if ( ! is_array( $src ) ) {
					return '';
				}
				$attrs   = wp_json_encode(
					[
						'id'              => $id,
						'sizeSlug'        => 'large',
						'linkDestination' => 'none',
					]
				);
				$caption = '' !== $block['caption'] ? '<figcaption class="wp-element-caption">' . esc_html( $block['caption'] ) . '</figcaption>' : '';
				return '<!-- wp:image ' . $attrs . " -->\n<figure class=\"wp-block-image size-large\"><img src=\"" . esc_url( $src[0] ) . '" alt="' . esc_attr( $block['alt'] ) . '" class="wp-image-' . $id . '"/>' . $caption . "</figure>\n<!-- /wp:image -->";

			default:
				$plain = self::plain( $block['text'] );
				$html  = self::inline( $block['text'], $links );
				$found = $links;
				return self::paragraph( $html );
		}
	}

	/**
	 * A paragraph block.
	 *
	 * @param string $html Its inner HTML, escaped.
	 */
	private static function paragraph( string $html ): string {
		return "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->";
	}

	/**
	 * A heading block with an anchor.
	 *
	 * @param string $html   Its inner HTML, escaped.
	 * @param int    $level  2 or 3.
	 * @param string $anchor Its id.
	 */
	private static function heading( string $html, int $level, string $anchor ): string {
		$tag     = 'h' . $level;
		$comment = 2 === $level ? '<!-- wp:heading -->' : '<!-- wp:heading {"level":' . $level . '} -->';

		return $comment . "\n<" . $tag . ' class="wp-block-heading" id="' . esc_attr( $anchor ) . '">' . $html . '</' . $tag . ">\n<!-- /wp:heading -->";
	}

	/**
	 * A list block with list-item blocks.
	 *
	 * @param list<string> $items   Items' inner HTML, escaped.
	 * @param bool         $ordered Numbered.
	 */
	private static function list_markup( array $items, bool $ordered ): string {
		$inner = [];
		foreach ( $items as $item ) {
			$inner[] = "<!-- wp:list-item -->\n<li>" . $item . "</li>\n<!-- /wp:list-item -->";
		}
		$tag     = $ordered ? 'ol' : 'ul';
		$comment = $ordered ? '<!-- wp:list {"ordered":true} -->' : '<!-- wp:list -->';

		return $comment . "\n<" . $tag . ' class="wp-block-list">' . implode( "\n\n", $inner ) . '</' . $tag . ">\n<!-- /wp:list -->";
	}

	/**
	 * Text with the inline syntax turned into HTML; everything else escaped.
	 * Links are swapped out first so the emphasis rules never reach inside
	 * an address.
	 *
	 * @param string                                                    $text  Cleaned text.
	 * @param list<array{url: string, label?: string, bad?: bool}>|null $links Links found (out).
	 */
	public static function inline( string $text, ?array &$links ): string {
		$links = [];
		$html  = esc_html( $text );
		$saved = [];

		$html = (string) preg_replace_callback(
			'/\[([^\[\]]{1,300})\]\(([^()\s]{1,2000})\)/u',
			static function ( array $m ) use ( &$links, &$saved ): string {
				$raw   = wp_specialchars_decode( $m[2], ENT_QUOTES );
				$url   = MERAF_Blogger_Links::absolute( $raw );
				$label = self::emphasis( $m[1] );
				if ( '' === $url ) {
					$links[] = [
						'url' => $raw,
						'bad' => true,
					];
					return $label;
				}
				$links[] = [
					'url'   => $url,
					'label' => wp_specialchars_decode( $m[1], ENT_QUOTES ),
				];
				$saved[] = '<a href="' . esc_url( $url ) . '">' . $label . '</a>';
				return "\x01" . ( count( $saved ) - 1 ) . "\x02";
			},
			$html
		);

		$html = self::emphasis( $html );

		return (string) preg_replace_callback(
			'/\x01(\d+)\x02/',
			static fn( array $m ) => $saved[ (int) $m[1] ] ?? '',
			$html
		);
	}

	/**
	 * **bold**, *italic* and `code` in escaped text.
	 *
	 * @param string $html Escaped text.
	 */
	private static function emphasis( string $html ): string {
		$html = (string) preg_replace( '/`([^`]{1,200})`/u', '<code>$1</code>', $html );
		$html = (string) preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $html );

		return (string) preg_replace( '/(?<![\*\p{L}\p{N}])\*(?=\S)([^*]+?)(?<=\S)\*(?![\*\p{L}\p{N}])/u', '<em>$1</em>', $html );
	}

	/**
	 * Text without the inline syntax.
	 *
	 * @param string $text Cleaned text.
	 */
	public static function plain( string $text ): string {
		$text = (string) preg_replace( '/\[([^\[\]]{1,300})\]\(([^()\s]{1,2000})\)/u', '$1', $text );
		$text = str_replace( [ '**', '`' ], '', $text );

		return (string) preg_replace( '/(?<![\p{L}\p{N}])\*(?=\S)([^*]+?)(?<=\S)\*(?![\p{L}\p{N}])/u', '$1', $text );
	}

	/**
	 * An anchor for a heading, not yet taken.
	 *
	 * @param string       $heading A heading.
	 * @param list<string> $taken   Anchors taken.
	 */
	private static function anchor( string $heading, array $taken ): string {
		$base   = substr( sanitize_title( self::plain( $heading ) ), 0, 60 );
		$base   = '' === $base || is_numeric( $base[0] ) ? 'section-' . $base : $base;
		$base   = rtrim( $base, '-' );
		$anchor = $base;
		$n      = 2;
		while ( in_array( $anchor, $taken, true ) ) {
			$anchor = $base . '-' . $n++;
		}

		return $anchor;
	}
}

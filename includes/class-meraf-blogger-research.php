<?php
/**
 * What Claude may read on the website: its published posts and pages (to
 * avoid overlap and choose internal links), its own words (to learn the
 * voice), and its Media Library's images.
 *
 * Only what's published and public, plus this plugin's own articles that
 * wait for their time; never a private post, a draft of anyone else's, a
 * password-protected page or anything about a person.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reading tools.
 */
final class MERAF_Blogger_Research {

	/**
	 * The most characters get-site-samples returns in all.
	 */
	public const SAMPLES_MAX = 24000;

	/**
	 * The `search-site` ability.
	 *
	 * @param mixed $input query, limit.
	 * @return array<string, mixed>
	 */
	public static function search_site( $input ): array {
		$input = is_array( $input ) ? $input : [];
		$query = MERAF_Blogger_Settings::text( $input['query'] ?? '', 200 );
		$limit = max( 1, min( 20, (int) ( $input['limit'] ?? 10 ) ) );

		$types = array_values( array_keys( MERAF_Blogger_Plans::post_types() ) );
		$found = new WP_Query(
			[
				'post_type'              => $types,
				'post_status'            => 'publish',
				's'                      => $query,
				'posts_per_page'         => $limit,
				'has_password'           => false,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
			]
		);

		$results = [];
		foreach ( $found->posts as $post ) {
			$results[] = self::describe( $post, true );
		}

		// This plugin's own articles that wait for their time: to avoid
		// overlap, never to link to (they aren't published yet).
		$waiting = new WP_Query(
			[
				'post_type'              => $types,
				'post_status'            => [ 'future', 'pending', 'draft' ],
				's'                      => $query,
				'posts_per_page'         => 5,
				'meta_key'               => '_meraf_blogger_slot', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the plugin's own articles only.
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			]
		);
		foreach ( $waiting->posts as $post ) {
			$results[] = self::describe( $post, false );
		}

		MERAF_Blogger_Log::add(
			'tool_search_site',
			[
				'query'   => $query,
				'results' => count( $results ),
			],
			0,
			MERAF_Blogger_Auth::grant_key()
		);

		return [
			'query'   => $query,
			'results' => $results,
			'note'    => 'Link only to results with linkable true, by their exact url. Results with linkable false are this plugin\'s articles waiting to be published: don\'t repeat their topic.',
		];
	}

	/**
	 * The `get-site-samples` ability: the website's own words as plain text,
	 * for learning its voice (the plan, §4.9).
	 *
	 * @param mixed $input Nothing yet.
	 * @return array<string, mixed>
	 */
	public static function site_samples( $input = null ): array {
		unset( $input );

		$posts = [];
		$front = (int) get_option( 'page_on_front' );
		$home  = 'page' === get_option( 'show_on_front' ) && $front > 0 ? get_post( $front ) : null;
		// Published and without a password, as every other sample is: the
		// front page alone was read whatever it was (review, 27 Nov 2026).
		if ( $home instanceof WP_Post && 'publish' === $home->post_status && '' === $home->post_password ) {
			$posts['home'] = [ $home ];
		}

		$about = get_posts(
			[
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 1,
				'post_name__in'  => [ 'about', 'about-us', 'our-story', 'who-we-are' ],
			]
		);
		if ( [] !== $about ) {
			$posts['about'] = $about;
		}

		$offer = [];
		foreach ( MERAF_Blogger_Links::parse_pages( (string) MERAF_Blogger_Settings::get( 'link_pages' ) ) as $page ) {
			$found = MERAF_Blogger_Links::is_internal( $page['url'] ) ? MERAF_Blogger_Links::resolve( $page['url'] ) : null;
			if ( null !== $found && 'post' === $found['kind'] ) {
				$offer[] = get_post( $found['id'] );
			}
			if ( count( $offer ) >= 4 ) {
				break;
			}
		}
		if ( post_type_exists( 'product' ) && count( $offer ) < 4 ) {
			$offer = array_merge(
				$offer,
				get_posts(
					[
						'post_type'      => 'product',
						'post_status'    => 'publish',
						'has_password'   => false,
						'posts_per_page' => 4 - count( $offer ),
						'orderby'        => 'menu_order date',
					]
				)
			);
		}
		if ( [] !== $offer ) {
			$posts['offer'] = $offer;
		}

		$best = get_posts(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 4,
				'orderby'        => 'comment_count date',
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the website's own writing, not this plugin's.
					[
						'key'     => '_meraf_blogger_slot',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);
		if ( [] !== $best ) {
			$posts['posts'] = $best;
		}

		$samples = [];
		$left    = self::SAMPLES_MAX;
		$seen    = [];
		foreach ( $posts as $kind => $list ) {
			foreach ( $list as $post ) {
				if ( ! $post instanceof WP_Post || isset( $seen[ $post->ID ] ) || $left < 500 ) {
					continue;
				}
				$seen[ $post->ID ] = true;
				$text              = mb_substr( self::text_of( $post ), 0, min( 4000, $left ) );
				if ( mb_strlen( $text ) < 80 ) {
					continue;
				}
				$left     -= mb_strlen( $text );
				$samples[] = [
					'kind'  => $kind,
					'title' => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
					'url'   => (string) get_permalink( $post ),
					'text'  => $text,
				];
			}
		}

		MERAF_Blogger_Log::add( 'tool_get_site_samples', [ 'samples' => count( $samples ) ], 0, MERAF_Blogger_Auth::grant_key() );

		return [
			'website' => [
				'name'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'tagline' => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
				'address' => home_url( '/' ),
			],
			'owner'   => [
				'about'   => (string) MERAF_Blogger_Settings::get( 'about' ),
				'readers' => (string) MERAF_Blogger_Settings::get( 'readers' ),
				'tone'    => (string) MERAF_Blogger_Settings::get( 'tone' ),
				'region'  => (string) MERAF_Blogger_Settings::get( 'region' ),
			],
			'samples' => $samples,
			'next'    => 'Study these and the readers\' own words on the web (forums, Q&A sites, reviews), then call save-voice-guide and save-audience-profile. Both wait for the owner to accept them. Describe the voice that is really there; never invent facts about the business.',
		];
	}

	/**
	 * The `search-media` ability: images in the Media Library.
	 *
	 * @param mixed $input query, limit.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function search_media( $input ) {
		$uses_media = 'media' === MERAF_Blogger_Settings::get( 'image_mode' );
		foreach ( MERAF_Blogger_Plans::enabled() as $plan ) {
			$uses_media = $uses_media || 'media' === $plan['image_mode'];
		}
		if ( ! $uses_media ) {
			return new WP_Error( 'meraf_blogger_media_off', 'No plan takes images from the Media Library, so there is nothing to search. Leave images out.' );
		}

		$input = is_array( $input ) ? $input : [];
		$query = MERAF_Blogger_Settings::text( $input['query'] ?? '', 200 );
		$limit = max( 1, min( 20, (int) ( $input['limit'] ?? 10 ) ) );

		$found = new WP_Query(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				's'              => $query,
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
			]
		);

		$images = [];
		foreach ( $found->posts as $attachment ) {
			$src = wp_get_attachment_image_src( $attachment->ID, 'medium_large' );
			// The plugin's own pictures (title cards, made pictures) belong to
			// one article each, never offered to another.
			if ( ! is_array( $src ) || MERAF_Blogger_Publisher::is_own_picture( (int) $attachment->ID ) ) {
				continue;
			}
			$images[] = [
				'media_id' => (int) $attachment->ID,
				'title'    => wp_specialchars_decode( get_the_title( $attachment ), ENT_QUOTES ),
				'alt'      => (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
				'caption'  => wp_strip_all_tags( $attachment->post_excerpt ),
				'url'      => (string) $src[0],
				'width'    => (int) $src[1],
				'height'   => (int) $src[2],
			];
		}

		MERAF_Blogger_Log::add(
			'tool_search_media',
			[
				'query'  => $query,
				'images' => count( $images ),
			],
			0,
			MERAF_Blogger_Auth::grant_key()
		);

		return [
			'query'  => $query,
			'images' => $images,
		];
	}

	/**
	 * A post as the tools describe it.
	 *
	 * @param WP_Post $post     The post.
	 * @param bool    $linkable Whether articles may link to it.
	 * @return array<string, mixed>
	 */
	public static function describe( WP_Post $post, bool $linkable ): array {
		$keyword = (string) get_post_meta( $post->ID, '_meraf_blogger_keyword', true );

		return array_filter(
			[
				'id'            => (int) $post->ID,
				'title'         => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
				'url'           => $linkable ? (string) get_permalink( $post ) : '',
				'type'          => $post->post_type,
				'date'          => (string) get_post_time( 'Y-m-d', false, $post ),
				'summary'       => mb_substr( '' !== $post->post_excerpt ? wp_strip_all_tags( $post->post_excerpt ) : wp_trim_words( self::text_of( $post ), 40, '…' ), 0, 300 ),
				'focus_keyword' => $keyword,
				'linkable'      => $linkable,
			],
			static fn( $value ) => '' !== $value
		);
	}

	/**
	 * Whether a connection may read a post's title: a published one, or one
	 * of this plugin's own articles, as the approval screen says. Another
	 * person's draft is "an unpublished post": the similarity check named
	 * it in its problems (review, 27 Nov 2026).
	 *
	 * @param WP_Post $post The post.
	 */
	public static function nameable( WP_Post $post ): bool {
		return 'publish' === $post->post_status || '' !== (string) get_post_meta( $post->ID, '_meraf_blogger_slot', true );
	}

	/**
	 * A post's words as plain text, without rendering it (no shortcodes,
	 * no dynamic blocks, nothing a page builder would run).
	 *
	 * @param WP_Post $post The post.
	 */
	public static function text_of( WP_Post $post ): string {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );

		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}
}

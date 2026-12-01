<?php
/**
 * Puts an article's SEO title, meta description and focus keyword where the
 * website's SEO plugin reads them.
 *
 * Each plugin's fields were checked against its own code on 16 Nov 2026:
 * Yoast SEO 28.8, Rank Math 1.0.282, SEOPress 10.4, All in One SEO 5.0.5.1
 * (its own table, written through its Post model), The SEO Framework 5.2.1
 * and Slim SEO 4.11.6. Without one, the meta description is the excerpt,
 * and the plugin prints a description tag on its own articles unless a
 * theme says it prints one itself.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO plugins.
 */
final class MERAF_Blogger_SEO {

	/**
	 * The SEO plugins it writes for: name, and the post meta keys for the
	 * title, description and focus keyword ('' where the plugin keeps none).
	 */
	public const PLUGINS = [
		'yoast'    => [
			'name'        => 'Yoast SEO',
			'title'       => '_yoast_wpseo_title',
			'description' => '_yoast_wpseo_metadesc',
			'keyword'     => '_yoast_wpseo_focuskw',
		],
		'rankmath' => [
			'name'        => 'Rank Math',
			'title'       => 'rank_math_title',
			'description' => 'rank_math_description',
			'keyword'     => 'rank_math_focus_keyword',
		],
		'seopress' => [
			'name'        => 'SEOPress',
			'title'       => '_seopress_titles_title',
			'description' => '_seopress_titles_desc',
			'keyword'     => '_seopress_analysis_target_kw',
		],
		'aioseo'   => [
			'name'        => 'All in One SEO',
			'title'       => '',
			'description' => '',
			'keyword'     => '',
		],
		'tsf'      => [
			'name'        => 'The SEO Framework',
			'title'       => '_genesis_title',
			'description' => '_genesis_description',
			'keyword'     => '',
		],
		'slimseo'  => [
			'name'        => 'Slim SEO',
			'title'       => '',
			'description' => '',
			'keyword'     => '',
		],
	];

	/**
	 * Hooks the description tag.
	 */
	public static function init(): void {
		add_action( 'wp_head', [ self::class, 'print_description' ], 2 );
		add_action( 'wp_head', [ self::class, 'print_schema' ], 20 );
	}

	/**
	 * The active SEO plugin's key, as the setting chooses or as found.
	 */
	public static function active(): string {
		$chosen = (string) MERAF_Blogger_Settings::get( 'seo_plugin' );
		if ( 'none' === $chosen || isset( self::PLUGINS[ $chosen ] ) ) {
			return $chosen;
		}

		return self::detect();
	}

	/**
	 * The SEO plugin that's active, found by its own constants and functions,
	 * or 'none'.
	 */
	public static function detect(): string {
		$found = 'none';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$found = 'yoast';
		} elseif ( defined( 'RANK_MATH_VERSION' ) ) {
			$found = 'rankmath';
		} elseif ( defined( 'SEOPRESS_VERSION' ) ) {
			$found = 'seopress';
		} elseif ( function_exists( 'aioseo' ) && class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
			$found = 'aioseo';
		} elseif ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			$found = 'tsf';
		} elseif ( defined( 'SLIM_SEO_VER' ) ) {
			$found = 'slimseo';
		}

		/**
		 * Filters which SEO plugin MERAF Automated Blogger writes for.
		 *
		 * @param string $found A key of MERAF_Blogger_SEO::PLUGINS, or 'none'.
		 */
		$found = apply_filters( 'meraf_blogger_seo_plugin', $found );

		return is_string( $found ) && ( 'none' === $found || isset( self::PLUGINS[ $found ] ) ) ? $found : 'none';
	}

	/**
	 * The post meta to save with the post (so an SEO plugin's own save_post
	 * handlers see it), for plugins that keep their fields in post meta.
	 *
	 * @param array<string, mixed> $article A cleaned article.
	 * @return array<string, mixed>
	 */
	public static function meta_input( array $article ): array {
		$plugin = self::active();
		$title  = '' !== $article['seo_title'] ? $article['seo_title'] : $article['title'];
		$meta   = [];

		if ( isset( self::PLUGINS[ $plugin ] ) ) {
			$fields = self::PLUGINS[ $plugin ];
			if ( '' !== $fields['title'] ) {
				$meta[ $fields['title'] ] = $title;
			}
			if ( '' !== $fields['description'] ) {
				$meta[ $fields['description'] ] = $article['meta_description'];
			}
			if ( '' !== $fields['keyword'] ) {
				$meta[ $fields['keyword'] ] = $article['focus_keyword'];
			}
		}

		if ( 'slimseo' === $plugin ) {
			$meta['slim_seo'] = [
				'title'       => $title,
				'description' => $article['meta_description'],
			];
		}

		return $meta;
	}

	/**
	 * Writes the fields of plugins that don't keep them in post meta, after
	 * the post is saved: All in One SEO's own table, through its model.
	 *
	 * @param int                  $post_id The post.
	 * @param array<string, mixed> $article A cleaned article.
	 */
	public static function after_save( int $post_id, array $article ): void {
		if ( 'aioseo' !== self::active() || ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) || ! method_exists( '\AIOSEO\Plugin\Common\Models\Post', 'savePost' ) ) {
			return;
		}

		try {
			\AIOSEO\Plugin\Common\Models\Post::savePost(
				$post_id,
				[
					'title'         => '' !== $article['seo_title'] ? $article['seo_title'] : $article['title'],
					'description'   => $article['meta_description'],
					'focus_keyword' => $article['focus_keyword'],
				]
			);
		} catch ( Throwable $error ) {
			MERAF_Blogger_Log::add( 'seo_error', [ 'plugin' => 'aioseo', 'message' => $error->getMessage() ], $post_id );
		}
	}

	/**
	 * Prints a description tag on the plugin's own articles when no SEO
	 * plugin does: "auto" prints it when none is found and the theme doesn't
	 * say it prints its own (through the meraf_blogger_print_description
	 * filter).
	 */
	public static function print_description(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || '' === (string) get_post_meta( $post->ID, '_meraf_blogger_slot', true ) || '' === $post->post_excerpt ) {
			return;
		}

		$setting = (string) MERAF_Blogger_Settings::get( 'print_description' );
		$print   = 'on' === $setting || ( 'auto' === $setting && 'none' === self::active() );

		/**
		 * Filters whether MERAF Automated Blogger prints a meta description on its articles.
		 * A theme that prints its own (from the excerpt) returns false.
		 *
		 * @param bool    $print Whether to print it.
		 * @param WP_Post $post  The article.
		 */
		if ( ! apply_filters( 'meraf_blogger_print_description', $print, $post ) ) {
			return;
		}

		printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( wp_strip_all_tags( $post->post_excerpt ) ) );
	}

	/**
	 * Prints BlogPosting structured data on the plugin's own articles when no
	 * SEO plugin does: "auto" prints it when none is found and the theme
	 * doesn't say it prints its own (the meraf_blogger_print_schema filter).
	 * Search engines read the headline, dates, author, image and publisher.
	 */
	public static function print_schema(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' === (string) get_post_meta( $post->ID, '_meraf_blogger_slot', true ) ) {
			return;
		}

		$setting = (string) MERAF_Blogger_Settings::get( 'print_schema' );
		$print   = 'on' === $setting || ( 'auto' === $setting && 'none' === self::active() );

		/**
		 * Filters whether MERAF Automated Blogger prints BlogPosting structured data on its articles.
		 * A theme that prints its own returns false.
		 *
		 * @param bool    $print Whether to print it.
		 * @param WP_Post $post  The article.
		 */
		if ( ! apply_filters( 'meraf_blogger_print_schema', $print, $post ) ) {
			return;
		}

		// WordPress's own script printer; the JSON's tags and ampersands are
		// escaped so it can never close the script.
		wp_print_inline_script_tag(
			(string) wp_json_encode( self::schema( $post ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ),
			[ 'type' => 'application/ld+json' ]
		);
	}

	/**
	 * An article's BlogPosting data.
	 *
	 * @param WP_Post $post The article.
	 * @return array<string, mixed>
	 */
	public static function schema( WP_Post $post ): array {
		$author = get_userdata( (int) $post->post_author );
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$type   = 'organization' === MERAF_Blogger_Settings::get( 'author_is' ) ? 'Organization' : 'Person';

		$data = [
			'@context'         => 'https://schema.org',
			'@type'            => 'BlogPosting',
			'headline'         => mb_substr( wp_strip_all_tags( get_the_title( $post ) ), 0, 110 ),
			'description'      => wp_strip_all_tags( $post->post_excerpt ),
			'datePublished'    => (string) get_post_time( DATE_W3C, true, $post ),
			'dateModified'     => (string) get_post_modified_time( DATE_W3C, true, $post ),
			'mainEntityOfPage' => (string) get_permalink( $post ),
			'url'              => (string) get_permalink( $post ),
			'inLanguage'       => str_replace( '_', '-', get_locale() ),
			'publisher'        => [
				'@type' => 'Organization',
				'name'  => $site,
				'url'   => home_url( '/' ),
			],
		];

		if ( $author ) {
			$data['author'] = [
				'@type' => $type,
				'name'  => $author->display_name,
				'url'   => (string) get_author_posts_url( $author->ID ),
			];
		}

		$keywords = array_filter( array_merge( [ (string) get_post_meta( $post->ID, '_meraf_blogger_keyword', true ) ], (array) get_post_meta( $post->ID, '_meraf_blogger_keywords', true ) ) );
		if ( [] !== $keywords ) {
			$data['keywords'] = implode( ', ', array_map( 'strval', $keywords ) );
		}

		$image = (int) get_post_thumbnail_id( $post );
		$src   = $image > 0 ? wp_get_attachment_image_src( $image, 'full' ) : false;
		if ( is_array( $src ) ) {
			$data['image'] = [
				'@type'  => 'ImageObject',
				'url'    => (string) $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
			];
		}

		$icon = get_site_icon_url( 512 );
		if ( '' !== $icon ) {
			$data['publisher']['logo'] = [
				'@type' => 'ImageObject',
				'url'   => $icon,
			];
		}

		/**
		 * Filters the BlogPosting data MERAF Automated Blogger prints on an article.
		 *
		 * @param array<string, mixed> $data The data.
		 * @param WP_Post              $post The article.
		 */
		return (array) apply_filters( 'meraf_blogger_schema', $data, $post );
	}
}

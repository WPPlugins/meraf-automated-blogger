<?php
/**
 * Search engines, when an article goes live: the page caches cleared for it
 * and the pages that list it, and (if the owner turns it on) IndexNow told.
 *
 * Google learns of new pages from the sitemap and links: it retired its
 * sitemap "ping" in 2023 and takes no part in IndexNow, so the sitemap
 * (WordPress's own, or the SEO plugin's) is submitted once in Search
 * Console, and each new article shows in it with its date. IndexNow tells
 * Bing, Yandex, Seznam, Naver and Yep at once, through api.indexnow.org.
 * Its key file is answered by WordPress at the website's root, so nothing
 * is written into the web root.
 *
 * Caches: WP Fastest Cache clears a new post's home and archive pages only
 * when its own "New Post" option is on (qrsvp.pro's was off, 16 Nov 2026),
 * so the plugin asks each cache plugin it finds to clear them.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Caches and IndexNow.
 */
final class MERAF_Blogger_Indexing {

	/**
	 * Where IndexNow submissions go (shared by every engine taking part).
	 */
	public const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * The option holding this website's IndexNow key.
	 */
	public const KEY_OPTION = 'meraf_blogger_indexnow_key';

	/**
	 * Hooks the key file and the delayed submission.
	 */
	public static function init(): void {
		add_action( 'parse_request', [ self::class, 'serve_key' ], 0 );
		add_action( 'meraf_blogger_indexnow', [ self::class, 'submit' ] );
	}

	/**
	 * An article went live: caches cleared now, IndexNow a minute later from
	 * WP-Cron, so publishing never waits for another server.
	 *
	 * @param int $post_id The post.
	 */
	public static function published( int $post_id ): void {
		if ( MERAF_Blogger_Settings::get( 'purge_cache' ) ) {
			self::purge( $post_id );
		}

		if ( self::indexnow_on() && ! wp_next_scheduled( 'meraf_blogger_indexnow', [ $post_id ] ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'meraf_blogger_indexnow', [ $post_id ] );
		}
	}

	/**
	 * Whether IndexNow submissions are on: the owner's setting, a website
	 * that asks search engines to index it, and no theme or plugin saying
	 * this copy isn't the public one (QRSVP Site says so on its dev copy).
	 */
	public static function indexnow_on(): bool {
		$on = MERAF_Blogger_Settings::get( 'indexnow' ) && '1' === (string) get_option( 'blog_public' );

		/**
		 * Filters whether MERAF Automated Blogger tells IndexNow about new articles.
		 *
		 * @param bool $on Whether it does.
		 */
		return (bool) apply_filters( 'meraf_blogger_indexnow_enabled', $on );
	}

	/**
	 * This website's IndexNow key, made the first time it's needed.
	 */
	public static function key(): string {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ) {
			$key = wp_generate_password( 32, false, false );
			update_option( self::KEY_OPTION, $key, true );
		}

		return $key;
	}

	/**
	 * The key file's address: the website's root, so it covers every page.
	 */
	public static function key_url(): string {
		return home_url( '/' . self::key() . '.txt' );
	}

	/**
	 * Answers /<key>.txt with the key, as IndexNow checks it. Only when
	 * IndexNow is on, and only the exact key.
	 *
	 * @param WP $wp The request.
	 */
	public static function serve_key( $wp ): void {
		unset( $wp );
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' === $key || ! MERAF_Blogger_Settings::get( 'indexnow' ) ) {
			return;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( $path !== $home . '/' . $key . '.txt' ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * Tells IndexNow about an article and the pages that list it. Run by
	 * WP-Cron a minute after the article went live.
	 *
	 * @param int $post_id The post.
	 */
	public static function submit( $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! self::indexnow_on() ) {
			return;
		}

		$urls = array_values( array_unique( array_filter( array_merge( [ (string) get_permalink( $post ) ], self::listing_urls( $post ) ) ) ) );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$response = wp_remote_post(
			self::ENDPOINT,
			[
				'timeout' => 10,
				'headers' => [ 'Content-Type' => 'application/json; charset=utf-8' ],
				'body'    => wp_json_encode(
					[
						'host'        => $host,
						'key'         => self::key(),
						'keyLocation' => self::key_url(),
						'urlList'     => $urls,
					]
				),
			]
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		MERAF_Blogger_Log::add(
			in_array( $code, [ 200, 202 ], true ) ? 'indexnow_sent' : 'indexnow_failed',
			[
				'code' => is_wp_error( $response ) ? $response->get_error_message() : $code,
				'urls' => count( $urls ),
			],
			(int) $post->ID
		);
	}

	/**
	 * Asks every page cache found to clear an article and the pages that
	 * list it. Each through the cache plugin's own function, when it exists.
	 *
	 * @param int $post_id The post.
	 */
	public static function purge( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$urls = array_values( array_unique( array_filter( array_merge( [ (string) get_permalink( $post ) ], self::listing_urls( $post ) ) ) ) );

		// WP Fastest Cache.
		if ( function_exists( 'wpfc_clear_post_cache_by_id' ) ) {
			wpfc_clear_post_cache_by_id( $post_id );
		}
		if ( function_exists( 'wpfc_clear_cache_by_url' ) ) {
			foreach ( $urls as $url ) {
				wpfc_clear_cache_by_url( $url );
			}
		}

		// WP Rocket.
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		}
		if ( function_exists( 'rocket_clean_home' ) ) {
			rocket_clean_home();
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $post_id );
		}
		if ( function_exists( 'w3tc_flush_url' ) ) {
			foreach ( $urls as $url ) {
				w3tc_flush_url( $url );
			}
		}

		// LiteSpeed Cache and WP Super Cache, through their own hooks and function.
		do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
		foreach ( $urls as $url ) {
			do_action( 'litespeed_purge_url', $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
		}
		if ( function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $post_id );
		}

		/**
		 * Fires after MERAF Automated Blogger asked the page caches to clear an article.
		 *
		 * @param int          $post_id The article.
		 * @param list<string> $urls    The addresses cleared: the article and the pages that list it.
		 */
		do_action( 'meraf_blogger_purged', $post_id, $urls );

		MERAF_Blogger_Log::add( 'cache_cleared', [ 'urls' => count( $urls ) ], $post_id );
	}

	/**
	 * The pages that list an article: the home page, the posts page, its
	 * categories and tags, and its post type's archive.
	 *
	 * @param WP_Post $post The post.
	 * @return list<string>
	 */
	public static function listing_urls( WP_Post $post ): array {
		$urls = [ home_url( '/' ) ];

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page > 0 && 'publish' === get_post_status( $posts_page ) ) {
			$urls[] = (string) get_permalink( $posts_page );
		}

		// Posts' "archive" is the home or blog page, listed already.
		$archive = 'post' === $post->post_type ? false : get_post_type_archive_link( $post->post_type );
		if ( is_string( $archive ) ) {
			$urls[] = $archive;
		}

		foreach ( [ 'category', 'post_tag' ] as $taxonomy ) {
			if ( ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $post, $taxonomy );
			foreach ( is_array( $terms ) ? $terms : [] as $term ) {
				$link = get_term_link( $term );
				if ( is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}

		$unique = [];
		foreach ( $urls as $url ) {
			$unique[ MERAF_Blogger_Links::normalise( $url ) ] ??= $url;
		}

		return array_values( $unique );
	}

	/**
	 * Where the website's sitemap is, and whether the articles are in it.
	 *
	 * @return array{url: string, by: string, articles: bool}
	 */
	public static function sitemap(): array {
		$seo = MERAF_Blogger_SEO::active();
		if ( 'yoast' === $seo ) {
			return [
				'url'      => home_url( '/sitemap_index.xml' ),
				'by'       => 'Yoast SEO',
				'articles' => true,
			];
		}
		if ( 'rankmath' === $seo ) {
			return [
				'url'      => home_url( '/sitemap_index.xml' ),
				'by'       => 'Rank Math',
				'articles' => true,
			];
		}

		$server  = function_exists( 'wp_sitemaps_get_server' ) ? wp_sitemaps_get_server() : null;
		$enabled = null !== $server && $server->sitemaps_enabled();

		return [
			'url'      => $enabled ? (string) get_sitemap_url( 'index' ) : '',
			'by'       => 'WordPress',
			'articles' => $enabled && in_array( 'post', array_keys( get_post_types( [ 'public' => true ] ) ), true ),
		];
	}
}

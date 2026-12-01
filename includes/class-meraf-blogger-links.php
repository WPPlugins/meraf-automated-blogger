<?php
/**
 * Addresses: the owner's list of pages to link to, and whether an address
 * in an article is this website's and published.
 *
 * An internal link is checked against WordPress itself (a published post,
 * page or product, a term's archive, the home or posts page), never fetched:
 * a loopback request per link would make a submission slow on every host.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Link helpers.
 */
final class MERAF_Blogger_Links {

	/**
	 * A fact's sources at the end of its line, in brackets: one address or
	 * more, each a path on this website or an http(s) address, separated by
	 * a comma or a space. "(free plan)" isn't one, nor is a bracket with a
	 * word in it that isn't an address.
	 */
	public const SOURCES_AT_END = '/\s*\(((?:\/|https?:\/\/)[^\s()]*(?:,?\s+(?:\/|https?:\/\/)[^\s()]*)*)\)\s*$/u';

	/**
	 * Every address in a fact's source, each as stored(): this website's as
	 * a path. Only words that are addresses count: Claude sometimes names two
	 * pages ("/ and https://wordpress.org/plugins/example/") or adds a note
	 * ("/ (the owner's answer)"), and the whole of it read as one address
	 * lost its spaces to esc_url_raw()'s %20, then to sanitize_text_field()
	 * on saving: "/andhttps://wordpress.org/plugins/example/", on a live
	 * website (24 Nov 2026).
	 *
	 * @param string $source A source as given: addresses, perhaps with words between.
	 * @return list<string> At most five, each once.
	 */
	public static function sources( string $source ): array {
		$found = [];
		$words = preg_split( '/\s+/u', trim( $source ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( is_array( $words ) ? $words : [] as $word ) {
			// A list's punctuation and a note's brackets aren't the address's.
			$word = ltrim( $word, '(' );
			$word = rtrim( $word, ',;.' );
			if ( ! str_contains( $word, '(' ) ) {
				$word = rtrim( $word, ')' );
			}
			$path = str_starts_with( $word, '/' ) && ! str_starts_with( $word, '//' );
			if ( ! $path && 1 !== preg_match( '#^https?://#i', $word ) ) {
				continue;
			}
			$stored = self::stored( $word );
			if ( '' !== $stored && ! in_array( $stored, $found, true ) ) {
				$found[] = $stored;
			}
			if ( count( $found ) >= 5 ) {
				break;
			}
		}

		return $found;
	}

	/**
	 * Parses "address | what it is" lines. Relative addresses are made this
	 * website's; anything not http(s) is dropped.
	 *
	 * @param string $text Lines.
	 * @return list<array{url: string, label: string}>
	 */
	public static function parse_pages( string $text ): array {
		$pages = [];
		foreach ( MERAF_Blogger_Settings::split_lines( $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$url   = self::absolute( $parts[0] );
			if ( '' === $url ) {
				continue;
			}
			$pages[] = [
				'url'   => $url,
				'label' => MERAF_Blogger_Settings::text( $parts[1] ?? '', 200 ),
			];
			if ( count( $pages ) >= 50 ) {
				break;
			}
		}

		return $pages;
	}

	/**
	 * An address made absolute against the home URL when it starts with "/",
	 * and kept only if it's http(s).
	 *
	 * @param string $url An address.
	 */
	public static function absolute( string $url ): string {
		$url = trim( $url );
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			$url = home_url( $url );
		}

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return '';
		}

		return esc_url_raw( $url, [ 'http', 'https' ] );
	}

	/**
	 * An address as someone typed it, made whole. Without a scheme it's a
	 * path on this website ("pricing/" becomes "/pricing/") or, typed as
	 * another website's, an https address ("wordpress.org/plugins/x/"), as a
	 * browser's address bar reads it: esc_url_raw() would make both
	 * http://. A host and port ("example.com:8080/x") isn't a scheme.
	 *
	 * @param string $address   What was typed.
	 * @param bool   $this_site Whether it was typed as a page on this website.
	 */
	public static function typed( string $address, bool $this_site ): string {
		$address = trim( $address );
		if ( '' === $address || str_starts_with( $address, '/' ) || 1 === preg_match( '/^[a-z][a-z0-9+.-]*:(?!\d)/i', $address ) ) {
			return $address;
		}

		return ( $this_site ? '/' : 'https://' ) . $address;
	}

	/**
	 * Whether a stored address is another website's (not a path, nor this
	 * website's own address).
	 *
	 * @param string $stored An address as the settings keep it.
	 */
	public static function is_outside( string $stored ): bool {
		return '' !== $stored && ! self::is_internal( self::absolute( $stored ) );
	}

	/**
	 * How an address is stored in the settings: this website's own as a
	 * path, so a copy of the database on another host (dev cloned to the
	 * live site) still points at its own pages; any other in full.
	 *
	 * @param string $url An address, absolute or "/path".
	 */
	public static function stored( string $url ): string {
		$absolute = self::absolute( $url );
		if ( '' === $absolute || ! self::is_internal( $absolute ) ) {
			return $absolute;
		}

		$home  = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$path  = (string) wp_parse_url( $absolute, PHP_URL_PATH );
		$query = (string) wp_parse_url( $absolute, PHP_URL_QUERY );
		$path  = '' !== $home && str_starts_with( $path, $home ) ? substr( $path, strlen( $home ) ) : $path;

		return ( '' === $path ? '/' : $path ) . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Whether an address is on this website (the home URL's host).
	 *
	 * @param string $url An absolute address.
	 */
	public static function is_internal( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		return '' !== $host && self::bare_host( $host ) === self::bare_host( $home );
	}

	/**
	 * What a link to this website points at, if it's published.
	 *
	 * @param string $url An absolute address on this website.
	 * @return array{kind: string, id: int, title: string}|null
	 */
	public static function resolve( string $url ): ?array {
		$normal = self::normalise( $url );

		// WordPress's own lookup first: it reads ?p= and ?page_id= too, which
		// the comparison below ignores (an address's query isn't compared).
		$post_id = url_to_postid( $url );
		if ( 0 === $post_id && '' === (string) wp_parse_url( $url, PHP_URL_QUERY ) && self::normalise( home_url( '/' ) ) === $normal ) {
			return [
				'kind'  => 'home',
				'id'    => 0,
				'title' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			];
		}

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type ) ) {
				return [
					'kind'  => 'post',
					'id'    => (int) $post->ID,
					'title' => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
				];
			}

			return null;
		}

		$path  = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$parts = '' === $path ? [] : explode( '/', $path );
		$slug  = sanitize_title( (string) end( $parts ) );
		if ( '' === $slug ) {
			return null;
		}

		$terms = get_terms(
			[
				'taxonomy'   => get_taxonomies( [ 'public' => true ] ),
				'slug'       => $slug,
				'hide_empty' => false,
				'number'     => 10,
			]
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( is_string( $link ) && self::normalise( $link ) === $normal ) {
					return [
						'kind'  => 'term',
						'id'    => (int) $term->term_id,
						'title' => $term->name,
					];
				}
			}
		}

		return null;
	}

	/**
	 * An address reduced for comparing: no scheme, "www.", query, fragment or
	 * trailing slash, in lower case.
	 *
	 * @param string $url An address.
	 */
	public static function normalise( string $url ): string {
		$host = self::bare_host( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		$port = wp_parse_url( $url, PHP_URL_PORT );
		$path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );

		return $host . ( $port ? ':' . $port : '' ) . strtolower( rawurldecode( $path ) );
	}

	/**
	 * A host without a leading "www.".
	 *
	 * @param string $host A host.
	 */
	private static function bare_host( string $host ): string {
		return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
}

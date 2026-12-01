<?php
/**
 * The OAuth clients that may ask for a connection.
 *
 * Two kinds, as Claude uses them (Anthropic's "Authentication for
 * connectors", checked 16 Nov 2026):
 *
 * - A Client ID Metadata Document ("Use Claude's published identity", the
 *   option Claude recommends): the client_id is an https address, and the
 *   document there names the client and where it may be sent back. Fetched
 *   with WordPress's SSRF-safe HTTP API, cached for a day.
 * - Dynamic Client Registration (RFC 7591), for clients that don't publish
 *   a document: they register here and get a random client_id.
 *
 * Every client is public: there is no client secret. PKCE (S256) and the
 * exact redirect address are what tie a code to the client that asked.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds, registers and checks clients.
 */
final class MERAF_Blogger_Clients {

	/**
	 * Registrations kept at most; the unused are pruned first.
	 */
	public const MAX_REGISTERED = 1000;

	/**
	 * When registrations are full, a registration never used is let go
	 * once it is this old: an app registers just before it asks to connect.
	 */
	public const UNUSED_AFTER = HOUR_IN_SECONDS;

	/**
	 * The most registrations pruned at once when full.
	 */
	public const PRUNE_AT_ONCE = 100;

	/**
	 * The most registrations the Activity log records in an hour.
	 */
	public const LOGGED_PER_HOUR = 20;

	/**
	 * A fetched metadata document is used without asking again for a day.
	 */
	public const DOCUMENT_FRESH = DAY_IN_SECONDS;

	/**
	 * If the publisher can't be reached, the last good copy holds for a week.
	 */
	public const DOCUMENT_STALE = 7 * DAY_IN_SECONDS;

	/**
	 * The largest metadata document read. Claude's is a few hundred bytes.
	 */
	public const DOCUMENT_MAX_BYTES = 5120;

	/**
	 * Schemes a native app may not use for its redirect: each would run
	 * something, read a file or leave the app entirely.
	 */
	private const BAD_SCHEMES = [ 'javascript', 'data', 'file', 'vbscript', 'about', 'blob', 'ftp', 'ws', 'wss', 'mailto', 'tel', 'sms', 'view-source', 'chrome', 'resource' ];

	/**
	 * Hosts whose metadata documents are shown as a verified publisher.
	 *
	 * @return list<string>
	 */
	public static function trusted_hosts(): array {
		/**
		 * Filters the hosts whose Client ID Metadata Documents the approval
		 * screen shows as a verified publisher. Others get a warning.
		 *
		 * @param list<string> $hosts Hosts. Default Claude's.
		 */
		$hosts = apply_filters( 'meraf_blogger_trusted_client_hosts', [ 'claude.ai', 'claude.com' ] );

		return is_array( $hosts ) ? array_values( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) : [];
	}

	/**
	 * Finds a client by its client_id.
	 *
	 * @param string $client_id A registered client_id, or a metadata document's address.
	 * @param bool   $fetch     Whether a document may be fetched; without, only one read before is found.
	 * @return array{client_id: string, kind: string, client_name: string, client_uri: string, redirect_uris: list<string>}|WP_Error
	 */
	public static function resolve( string $client_id, bool $fetch = true ) {
		if ( '' === $client_id || strlen( $client_id ) > 255 ) {
			return self::error( 'invalid_client', __( 'The app didn’t say which app it is.', 'meraf-automated-blogger' ) );
		}

		if ( self::is_document_address( $client_id ) ) {
			return self::from_document( $client_id, $fetch );
		}

		$row = self::find( $client_id );
		if ( null === $row || 'dcr' !== $row['kind'] ) {
			return self::error( 'invalid_client', __( 'This website doesn’t know that app. Remove the connector in the app and add it again.', 'meraf-automated-blogger' ) );
		}

		return self::shape( $row );
	}

	/**
	 * Whether a client_id has the shape of a Client ID Metadata Document's
	 * address: https on port 443, a path, and nothing else.
	 *
	 * @param string $client_id The client_id.
	 */
	public static function is_document_address( string $client_id ): bool {
		$parts = wp_parse_url( $client_id );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}

		$path = (string) ( $parts['path'] ?? '' );
		return '' !== $path && '/' !== $path && ! preg_match( '#/\.\.?(/|$)#', $path );
	}

	/**
	 * Registers a client (Dynamic Client Registration, RFC 7591).
	 *
	 * @param array<string, mixed> $metadata The client's registration request.
	 * @return array<string, mixed>|WP_Error The registration response, or why not.
	 */
	public static function register( array $metadata ) {
		$uris = $metadata['redirect_uris'] ?? null;
		if ( ! is_array( $uris ) || [] === $uris || count( $uris ) > 10 ) {
			return self::error( 'invalid_redirect_uri', __( 'Give between one and ten redirect addresses.', 'meraf-automated-blogger' ) );
		}
		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::valid_redirect_uri( $uri ) ) {
				return self::error( 'invalid_redirect_uri', __( 'A redirect address isn’t one this website can send people back to.', 'meraf-automated-blogger' ) );
			}
		}
		$uris = array_values( array_unique( $uris ) );

		// Lists of strings only: array_diff() on a list holding an array
		// warned "Array to string conversion" into debug.log, from anyone
		// (review, 27 Nov 2026).
		$strings     = static fn( $items ): bool => is_array( $items ) && count( array_filter( $items, 'is_string' ) ) === count( $items );
		$grant_types = $metadata['grant_types'] ?? [ 'authorization_code', 'refresh_token' ];
		if ( ! $strings( $grant_types ) || [] !== array_diff( $grant_types, [ 'authorization_code', 'refresh_token' ] ) ) {
			return self::error( 'invalid_client_metadata', __( 'Only the authorization code and refresh token grants are offered.', 'meraf-automated-blogger' ) );
		}
		$response_types = $metadata['response_types'] ?? [ 'code' ];
		if ( ! $strings( $response_types ) || [] !== array_diff( $response_types, [ 'code' ] ) ) {
			return self::error( 'invalid_client_metadata', __( 'Only the code response type is offered.', 'meraf-automated-blogger' ) );
		}

		$name       = mb_substr( sanitize_text_field( is_string( $metadata['client_name'] ?? null ) ? $metadata['client_name'] : '' ), 0, 100 );
		$client_uri = self::https_url( $metadata['client_uri'] ?? '' );

		if ( self::count_registered() >= self::MAX_REGISTERED ) {
			self::cleanup();
			self::prune_unused();
			if ( self::count_registered() >= self::MAX_REGISTERED ) {
				return self::error( 'temporarily_unavailable', __( 'Too many apps have registered. Try again tomorrow.', 'meraf-automated-blogger' ), 503 );
			}
		}

		$client_id = 'mabc_' . wp_generate_password( 32, false, false );
		$now       = current_time( 'mysql', true );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table.
		$saved = $wpdb->insert(
			MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ),
			[
				'client_id'     => $client_id,
				'kind'          => 'dcr',
				'client_name'   => $name,
				'client_uri'    => $client_uri,
				'redirect_uris' => (string) wp_json_encode( $uris ),
				'created_at'    => $now,
				'refreshed_at'  => $now,
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
		if ( false === $saved ) {
			return self::error( 'server_error', __( 'The registration couldn’t be saved.', 'meraf-automated-blogger' ), 500 );
		}

		// Registration is public: a flood of it must not bury the Activity
		// log (review, 27 Nov 2026). An app that connects is logged then
		// (MERAF_Blogger_Consent: connected).
		if ( MERAF_Blogger_Throttle::take( 'register-log', self::LOGGED_PER_HOUR, HOUR_IN_SECONDS, 'all' ) ) {
			MERAF_Blogger_Log::add( 'client_registered', [ 'client' => '' !== $name ? $name : $client_id ] );
		}

		$response = [
			'client_id'                  => $client_id,
			'client_id_issued_at'        => time(),
			'redirect_uris'              => $uris,
			'grant_types'                => [ 'authorization_code', 'refresh_token' ],
			'response_types'             => [ 'code' ],
			'token_endpoint_auth_method' => 'none',
		];
		if ( '' !== $name ) {
			$response['client_name'] = $name;
		}
		if ( '' !== $client_uri ) {
			$response['client_uri'] = $client_uri;
		}

		return $response;
	}

	/**
	 * Whether a client may be sent back to this address.
	 *
	 * @param array{redirect_uris: list<string>} $client The client.
	 * @param string                             $uri    The address asked for.
	 */
	public static function redirect_allowed( array $client, string $uri ): bool {
		if ( ! self::valid_redirect_uri( $uri ) ) {
			return false;
		}

		foreach ( $client['redirect_uris'] as $registered ) {
			if ( $registered === $uri ) {
				return true;
			}
			// A native client listens on whatever port it's given (RFC 8252
			// §7.3), so the port isn't compared on a loopback address. Claude
			// Code declares http://localhost/callback and
			// http://127.0.0.1/callback and runs on a new port each session.
			if ( self::is_loopback( $registered ) && self::is_loopback( $uri ) && self::without_port( $registered ) === self::without_port( $uri ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an address can be a redirect at all: https, http only to this
	 * computer (loopback), or a native app's own scheme.
	 *
	 * @param string $uri The address.
	 */
	public static function valid_redirect_uri( string $uri ): bool {
		if ( '' === $uri || strlen( $uri ) > 2000 || 1 === preg_match( '/[\s<>"\'\\\\]/', $uri ) ) {
			return false;
		}

		$parts = wp_parse_url( $uri );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}
		if ( 'http' === $scheme ) {
			return self::is_loopback( $uri );
		}

		return 1 === preg_match( '/^[a-z][a-z0-9+.\-]*$/', $scheme ) && ! in_array( $scheme, self::BAD_SCHEMES, true );
	}

	/**
	 * Whether an address is http on this computer.
	 *
	 * @param string $uri The address.
	 */
	public static function is_loopback( string $uri ): bool {
		$parts = wp_parse_url( $uri );

		return is_array( $parts )
			&& 'http' === strtolower( (string) ( $parts['scheme'] ?? '' ) )
			&& in_array( strtolower( (string) ( $parts['host'] ?? '' ) ), [ 'localhost', '127.0.0.1', '[::1]' ], true );
	}

	/**
	 * Whether the approval screen may call this client's publisher verified.
	 *
	 * @param array{client_id: string, kind: string} $client The client.
	 */
	public static function is_trusted( array $client ): bool {
		if ( 'cimd' !== $client['kind'] ) {
			return false;
		}

		$host = strtolower( (string) wp_parse_url( $client['client_id'], PHP_URL_HOST ) );
		return in_array( $host, self::trusted_hosts(), true );
	}

	/**
	 * Whether a client_id is a document on a trusted publisher's host,
	 * decided from the address alone, before anything is fetched: with
	 * "Only Claude may connect" on, no other host is ever asked for its
	 * document. A registered client is never a trusted one.
	 *
	 * @param string $client_id The client_id as the request gave it.
	 */
	public static function is_trusted_address( string $client_id ): bool {
		if ( ! self::is_document_address( $client_id ) ) {
			return false;
		}

		$host = strtolower( (string) wp_parse_url( $client_id, PHP_URL_HOST ) );
		return in_array( $host, self::trusted_hosts(), true );
	}

	/**
	 * The name to show for a client.
	 *
	 * @param array{client_id: string, client_name: string} $client The client.
	 */
	public static function display_name( array $client ): string {
		if ( '' !== $client['client_name'] ) {
			return $client['client_name'];
		}

		$host = (string) wp_parse_url( $client['client_id'], PHP_URL_HOST );
		return '' !== $host ? $host : __( 'An unnamed app', 'meraf-automated-blogger' );
	}

	/**
	 * Notes that a client connected, so the clean-up keeps it.
	 *
	 * @param string $client_id The client_id.
	 */
	public static function touch( string $client_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table.
		$wpdb->update(
			MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ),
			[ 'last_used_at' => current_time( 'mysql', true ) ],
			[ 'client_id' => $client_id ],
			[ '%s' ],
			[ '%s' ]
		);
	}

	/**
	 * Forgets registrations and documents nobody has used for 30 days and no
	 * live connection needs.
	 */
	public static function cleanup(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE c FROM %i c WHERE COALESCE( c.last_used_at, c.created_at ) < %s AND NOT EXISTS ( SELECT 1 FROM %i g WHERE g.client_id = c.client_id AND g.revoked_at IS NULL )',
				MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ),
				gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ),
				MERAF_Blogger_Installer::table( 'meraf_blogger_grants' )
			)
		);
	}

	/**
	 * When registrations are full: lets go of the oldest that never
	 * connected and no live connection holds, once UNUSED_AFTER old.
	 * Registration is public, so a flood of it (20 an hour from each of 50
	 * addresses) filled the 1,000 and every app was turned away for the 30
	 * days cleanup() waits (review, 27 Nov 2026).
	 *
	 * @return int How many were let go.
	 */
	public static function prune_unused(): int {
		global $wpdb;

		$clients = MERAF_Blogger_Installer::table( 'meraf_blogger_clients' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table, when it's full.
		$pruned = (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE kind = %s AND last_used_at IS NULL AND created_at < %s AND NOT EXISTS ( SELECT 1 FROM %i g WHERE g.client_id = %i.client_id AND g.revoked_at IS NULL ) ORDER BY created_at ASC LIMIT %d',
				$clients,
				'dcr',
				gmdate( 'Y-m-d H:i:s', time() - self::UNUSED_AFTER ),
				MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ),
				$clients,
				self::PRUNE_AT_ONCE
			)
		);
		if ( $pruned > 0 ) {
			MERAF_Blogger_Log::add( 'clients_pruned', [ 'clients' => $pruned ] );
		}

		return $pruned;
	}

	/**
	 * A client from its metadata document: the cached copy while fresh,
	 * otherwise fetched again. Without $fetch, the copy last read while it
	 * is still kept, or not_fetched.
	 *
	 * @param string $address The document's address, which is the client_id.
	 * @param bool   $fetch   Whether it may be fetched.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function from_document( string $address, bool $fetch = true ) {
		$row = self::find( $address );
		$age = null !== $row ? time() - (int) strtotime( $row['refreshed_at'] . ' UTC' ) : PHP_INT_MAX;
		if ( null !== $row && 'cimd' === $row['kind'] && $age < self::DOCUMENT_FRESH ) {
			return self::shape( $row );
		}

		if ( ! $fetch ) {
			// As last read, or not yet: nothing is fetched until an
			// administrator chooses Allow (MERAF_Blogger_Consent::handle()).
			if ( null !== $row && 'cimd' === $row['kind'] && $age < self::DOCUMENT_STALE ) {
				return self::shape( $row );
			}
			return self::error( 'not_fetched', __( 'This app’s published description hasn’t been read yet.', 'meraf-automated-blogger' ) );
		}

		$document = self::fetch_document( $address );
		if ( is_wp_error( $document ) ) {
			if ( null !== $row && 'cimd' === $row['kind'] && $age < self::DOCUMENT_STALE ) {
				return self::shape( $row );
			}
			return $document;
		}

		global $wpdb;
		$now    = current_time( 'mysql', true );
		$fields = [
			'client_name'   => $document['client_name'],
			'client_uri'    => $document['client_uri'],
			'redirect_uris' => (string) wp_json_encode( $document['redirect_uris'] ),
			'refreshed_at'  => $now,
		];

		if ( null === $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table.
			$wpdb->insert(
				MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ),
				array_merge(
					$fields,
					[
						'client_id'  => $address,
						'kind'       => 'cimd',
						'created_at' => $now,
					]
				),
				[ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table.
			$wpdb->update(
				MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ),
				array_merge( $fields, [ 'kind' => 'cimd' ] ),
				[ 'client_id' => $address ],
				[ '%s', '%s', '%s', '%s', '%s' ],
				[ '%s' ]
			);
		}

		return [
			'client_id'     => $address,
			'kind'          => 'cimd',
			'client_name'   => $document['client_name'],
			'client_uri'    => $document['client_uri'],
			'redirect_uris' => $document['redirect_uris'],
		];
	}

	/**
	 * Fetches and checks a Client ID Metadata Document.
	 *
	 * wp_safe_remote_get() refuses private and loopback addresses and odd
	 * ports, so a client_id can't make this website fetch from its own
	 * network. Redirects aren't followed, the size is capped, and a shared
	 * limit of 30 fetches a minute means made-up client_ids can't turn the
	 * website into a fetcher.
	 *
	 * @param string $address The document's address.
	 * @return array{client_name: string, client_uri: string, redirect_uris: list<string>}|WP_Error
	 */
	private static function fetch_document( string $address ) {
		if ( ! MERAF_Blogger_Throttle::take( 'client-document', 30, MINUTE_IN_SECONDS, 'all' ) ) {
			return self::error( 'temporarily_unavailable', __( 'Too many connection requests just now. Try again in a minute.', 'meraf-automated-blogger' ), 503 );
		}

		$response = wp_safe_remote_get(
			$address,
			[
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => self::DOCUMENT_MAX_BYTES,
				'headers'             => [ 'Accept' => 'application/json' ],
			]
		);

		$unreadable = self::error( 'invalid_client', __( 'The app’s published identity couldn’t be read. Try again in a moment.', 'meraf-automated-blogger' ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $unreadable;
		}

		$body = (string) wp_remote_retrieve_body( $response );
		// A body as long as the cap may have been cut short: never read half a document.
		if ( '' === $body || strlen( $body ) >= self::DOCUMENT_MAX_BYTES ) {
			return $unreadable;
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || ( $data['client_id'] ?? null ) !== $address ) {
			// The document must name itself: anything else is someone else's.
			return $unreadable;
		}

		$uris = $data['redirect_uris'] ?? null;
		if ( ! is_array( $uris ) || [] === $uris || count( $uris ) > 20 ) {
			return $unreadable;
		}
		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::valid_redirect_uri( $uri ) ) {
				return $unreadable;
			}
		}

		return [
			'client_name'   => mb_substr( sanitize_text_field( is_string( $data['client_name'] ?? null ) ? $data['client_name'] : '' ), 0, 100 ),
			'client_uri'    => self::https_url( $data['client_uri'] ?? '' ),
			'redirect_uris' => array_values( array_unique( $uris ) ),
		];
	}

	/**
	 * A stored client by client_id.
	 *
	 * @param string $client_id The client_id.
	 * @return array<string, string>|null
	 */
	private static function find( string $client_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table; a sign-in must see the latest row.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE client_id = %s', MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ), $client_id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * How many clients registered themselves.
	 */
	private static function count_registered(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own clients table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s', MERAF_Blogger_Installer::table( 'meraf_blogger_clients' ), 'dcr' ) );
	}

	/**
	 * A stored row as a client.
	 *
	 * @param array<string, string> $row The row.
	 * @return array{client_id: string, kind: string, client_name: string, client_uri: string, redirect_uris: list<string>}
	 */
	private static function shape( array $row ): array {
		$uris = json_decode( (string) $row['redirect_uris'], true );

		return [
			'client_id'     => (string) $row['client_id'],
			'kind'          => (string) $row['kind'],
			'client_name'   => (string) $row['client_name'],
			'client_uri'    => (string) $row['client_uri'],
			'redirect_uris' => is_array( $uris ) ? array_values( array_filter( $uris, 'is_string' ) ) : [],
		];
	}

	/**
	 * A loopback address without its port, for comparing.
	 *
	 * @param string $uri The address.
	 */
	private static function without_port( string $uri ): string {
		$parts = (array) wp_parse_url( $uri );

		return strtolower( (string) ( $parts['scheme'] ?? '' ) ) . '://' . strtolower( (string) ( $parts['host'] ?? '' ) )
			. (string) ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * An https address, or nothing.
	 *
	 * @param mixed $value A value from a client.
	 */
	private static function https_url( $value ): string {
		if ( ! is_string( $value ) || strlen( $value ) > 255 ) {
			return '';
		}

		return 'https' === strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) ) ? esc_url_raw( $value, [ 'https' ] ) : '';
	}

	/**
	 * An OAuth error.
	 *
	 * @param string $code    The error code (RFC 6749 §5.2, RFC 7591 §3.2.2).
	 * @param string $message What went wrong, for a person.
	 * @param int    $status  The HTTP status.
	 */
	private static function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => $status ] );
	}
}

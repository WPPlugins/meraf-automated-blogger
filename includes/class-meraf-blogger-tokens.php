<?php
/**
 * Connections ("grants"), authorization codes and tokens.
 *
 * A grant is one approval: a person allowed one client to write for this
 * website. Its codes and tokens live in one table, stored only as keyed
 * hashes (wp_hash() with the site's auth salt, which lives in wp-config.php,
 * not the database), so a copy of the database opens nothing.
 *
 * - A code lasts 10 minutes and is spent once. Used twice, the grant it made
 *   is ended (RFC 6749 §4.1.2).
 * - An access token lasts an hour and is bound to this website's MCP server
 *   address: it opens nothing else, here or anywhere.
 * - A refresh token lasts 30 days and is replaced each time it's used
 *   (OAuth 2.1's rotation for public clients, which Claude's guide asks
 *   for). An old one used again more than a minute later ends the grant.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Issues, checks and ends grants and tokens.
 */
final class MERAF_Blogger_Tokens {

	public const CODE_TTL    = 10 * MINUTE_IN_SECONDS;
	public const ACCESS_TTL  = HOUR_IN_SECONDS;
	public const REFRESH_TTL = 30 * DAY_IN_SECONDS;

	/**
	 * How long a just-replaced refresh token may still be used. Claude can
	 * refresh twice at once: two calls answered 401 together each refresh
	 * with the same token. Both get new tokens; only later reuse means theft.
	 */
	public const REUSE_GRACE = 60;

	/**
	 * A grant's "last used" time is written at most this often.
	 */
	public const TOUCH_EVERY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Records an approval.
	 *
	 * @param array{client_id: string, client_name: string} $client       The client.
	 * @param int                                           $user_id      Who approved it.
	 * @param string                                        $redirect_uri Where the client is sent back.
	 * @return string The grant's key.
	 */
	public static function create_grant( array $client, int $user_id, string $redirect_uri ): string {
		global $wpdb;

		$key  = wp_generate_password( 32, false, false );
		$host = (string) wp_parse_url( $redirect_uri, PHP_URL_HOST );
		if ( '' === $host ) {
			$host = (string) wp_parse_url( $redirect_uri, PHP_URL_SCHEME ) . ':';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants table.
		$wpdb->insert(
			MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ),
			[
				'grant_key'     => $key,
				'client_id'     => $client['client_id'],
				'client_name'   => mb_substr( MERAF_Blogger_Clients::display_name( $client ), 0, 200 ),
				'redirect_host' => mb_substr( $host, 0, 255 ),
				'user_id'       => $user_id,
				'scope'         => MERAF_Blogger::SCOPE,
				'created_at'    => current_time( 'mysql', true ),
			],
			[ '%s', '%s', '%s', '%s', '%d', '%s', '%s' ]
		);

		return $key;
	}

	/**
	 * Issues the authorization code that ends an approval.
	 *
	 * @param string $grant_key    The grant.
	 * @param string $client_id    The client.
	 * @param int    $user_id      Who approved.
	 * @param string $redirect_uri The redirect the authorization request named ('' if none).
	 * @param string $challenge    The PKCE S256 code challenge.
	 * @return string The code.
	 */
	public static function issue_code( string $grant_key, string $client_id, int $user_id, string $redirect_uri, string $challenge ): string {
		$code = self::make( 'mabcode_' );
		self::store( $code, 'code', $grant_key, $client_id, $user_id, self::CODE_TTL, $redirect_uri, $challenge );

		return $code;
	}

	/**
	 * Exchanges a code for tokens (RFC 6749 §4.1.3, with PKCE).
	 *
	 * @param string $code         The code.
	 * @param string $client_id    The client presenting it.
	 * @param string $redirect_uri The redirect it presents.
	 * @param string $verifier     The PKCE code verifier.
	 * @param string $resource_url The resource it asks for ('' if none).
	 * @return array<string, mixed>|WP_Error The token response, or an OAuth error.
	 */
	public static function exchange_code( string $code, string $client_id, string $redirect_uri, string $verifier, string $resource_url ) {
		$row = self::find( $code, 'code' );
		if ( null === $row ) {
			return self::error( 'invalid_grant', __( 'The code is unknown or has expired.', 'meraf-automated-blogger' ) );
		}

		// Spent before anything else is checked: one try per code, so a
		// wrong verifier can't be guessed at.
		if ( null !== $row['used_at'] || ! self::spend( (int) $row['id'] ) ) {
			self::revoke_grant( $row['grant_key'], 'code_reused' );
			return self::error( 'invalid_grant', __( 'This code was already used, so the connection it made has been ended. Connect again.', 'meraf-automated-blogger' ) );
		}

		if ( self::expired( $row['expires_at'] ) ) {
			return self::error( 'invalid_grant', __( 'The code has expired. Connect again.', 'meraf-automated-blogger' ) );
		}
		if ( ! hash_equals( $row['client_id'], $client_id ) ) {
			return self::error( 'invalid_grant', __( 'The code was issued to another app.', 'meraf-automated-blogger' ) );
		}
		if ( (string) $row['redirect_uri'] !== $redirect_uri ) {
			return self::error( 'invalid_grant', __( 'The redirect address doesn’t match the one the code was issued for.', 'meraf-automated-blogger' ) );
		}
		if ( ! self::pkce_matches( $verifier, (string) $row['code_challenge'] ) ) {
			return self::error( 'invalid_grant', __( 'The code verifier doesn’t match.', 'meraf-automated-blogger' ) );
		}
		if ( '' !== $resource_url && $resource_url !== $row['resource_url'] ) {
			return self::error( 'invalid_target', __( 'Tokens from this website are only for its MCP server.', 'meraf-automated-blogger' ) );
		}
		if ( null !== $row['grant_revoked_at'] ) {
			return self::error( 'invalid_grant', __( 'This connection was ended. Connect again.', 'meraf-automated-blogger' ) );
		}
		if ( ! user_can( (int) $row['user_id'], MERAF_Blogger::capability() ) ) {
			self::revoke_grant( $row['grant_key'], 'user_lost_access' );
			return self::error( 'invalid_grant', __( 'The person who approved this connection can no longer approve one.', 'meraf-automated-blogger' ) );
		}

		MERAF_Blogger_Clients::touch( $row['client_id'] );

		return self::issue_pair( $row['grant_key'], $row['client_id'], (int) $row['user_id'] );
	}

	/**
	 * Exchanges a refresh token for new tokens (RFC 6749 §6), replacing it.
	 *
	 * @param string $refresh   The refresh token.
	 * @param string $client_id The client presenting it.
	 * @return array<string, mixed>|WP_Error The token response, or an OAuth error.
	 */
	public static function refresh( string $refresh, string $client_id ) {
		$row = self::find( $refresh, 'refresh' );
		if ( null === $row || null !== $row['grant_revoked_at'] || ( null !== $row['revoked_at'] && null === $row['used_at'] ) ) {
			return self::error( 'invalid_grant', __( 'This connection has ended. Connect again.', 'meraf-automated-blogger' ) );
		}
		if ( ! hash_equals( $row['client_id'], $client_id ) ) {
			return self::error( 'invalid_grant', __( 'The refresh token was issued to another app.', 'meraf-automated-blogger' ) );
		}
		if ( self::expired( $row['expires_at'] ) ) {
			return self::error( 'invalid_grant', __( 'This connection expired after 30 days without use. Connect again.', 'meraf-automated-blogger' ) );
		}

		// The first use spends it. Inside the grace, one more use (Claude's
		// double refresh) is allowed, and only one: it marks the token used
		// up, by a guarded UPDATE, so even two at the same moment get two
		// pairs between them. Any number of pairs came out of the grace
		// before (review, 27 Nov 2026).
		if ( null !== $row['used_at'] || ! self::spend( (int) $row['id'] ) ) {
			$used = null !== $row['used_at'] ? (int) strtotime( $row['used_at'] . ' UTC' ) : time();
			if ( time() - $used > self::REUSE_GRACE ) {
				self::revoke_grant( $row['grant_key'], 'refresh_reused' );
				return self::error( 'invalid_grant', __( 'An old refresh token was used again, so this connection has been ended for safety. Connect again.', 'meraf-automated-blogger' ) );
			}
			if ( ! self::use_up( (int) $row['id'] ) ) {
				return self::error( 'invalid_grant', __( 'This refresh token was already used twice. Use the newest one.', 'meraf-automated-blogger' ) );
			}
		}

		if ( ! user_can( (int) $row['user_id'], MERAF_Blogger::capability() ) ) {
			self::revoke_grant( $row['grant_key'], 'user_lost_access' );
			return self::error( 'invalid_grant', __( 'The person who approved this connection can no longer approve one.', 'meraf-automated-blogger' ) );
		}

		return self::issue_pair( $row['grant_key'], $row['client_id'], (int) $row['user_id'] );
	}

	/**
	 * Checks an access token presented to the MCP server.
	 *
	 * @param string $access The token.
	 * @return array{user_id: int, grant_key: string, client_id: string}|null Who it is, or null.
	 */
	public static function authenticate( string $access ): ?array {
		$row = self::find( $access, 'access' );
		if ( null === $row || null !== $row['revoked_at'] || null !== $row['grant_revoked_at'] || self::expired( $row['expires_at'] ) ) {
			return null;
		}
		// A token is for this website's MCP server alone (RFC 8707). The
		// address changes if the site moves; then people connect again.
		if ( MERAF_Blogger::mcp_url() !== $row['resource_url'] ) {
			return null;
		}

		$last = null !== $row['grant_last_used_at'] ? (int) strtotime( $row['grant_last_used_at'] . ' UTC' ) : 0;
		if ( time() - $last > self::TOUCH_EVERY ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants table.
			$wpdb->update(
				MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ),
				[ 'last_used_at' => current_time( 'mysql', true ) ],
				[ 'grant_key' => $row['grant_key'] ],
				[ '%s' ],
				[ '%s' ]
			);
		}

		return [
			'user_id'   => (int) $row['user_id'],
			'grant_key' => (string) $row['grant_key'],
			'client_id' => (string) $row['client_id'],
		];
	}

	/**
	 * Revokes a token (RFC 7009). A refresh token ends its whole grant; an
	 * access token ends alone. Unknown tokens, or another client's, change
	 * nothing: the endpoint answers 200 either way.
	 *
	 * @param string $token     The token.
	 * @param string $client_id The client asking.
	 */
	public static function revoke( string $token, string $client_id ): void {
		$row = self::find( $token, 'refresh' ) ?? self::find( $token, 'access' );
		if ( null === $row || ! hash_equals( $row['client_id'], $client_id ) ) {
			return;
		}

		if ( 'refresh' === $row['kind'] ) {
			self::revoke_grant( $row['grant_key'], 'revoked_by_client' );
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$wpdb->update(
			MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' ),
			[ 'revoked_at' => current_time( 'mysql', true ) ],
			[ 'id' => (int) $row['id'] ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Ends a grant and every token it holds.
	 *
	 * @param string $grant_key The grant.
	 * @param string $reason    Why, for the activity log.
	 */
	public static function revoke_grant( string $grant_key, string $reason ): void {
		global $wpdb;

		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants table.
		$ended = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET revoked_at = %s WHERE grant_key = %s AND revoked_at IS NULL', MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ), $now, $grant_key )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET revoked_at = %s WHERE grant_key = %s AND revoked_at IS NULL', MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' ), $now, $grant_key )
		);

		if ( $ended ) {
			MERAF_Blogger_Log::add( 'disconnected', [ 'reason' => $reason ], 0, $grant_key );
		}
	}

	/**
	 * The live connections, newest first.
	 *
	 * @return list<array<string, string>>
	 */
	public static function grants(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants table, read for its screen.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE revoked_at IS NULL ORDER BY created_at DESC', MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ) ),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * One connection, revoked or not, kept for the request.
	 *
	 * @param string $grant_key The connection.
	 * @return array<string, string>|null
	 */
	public static function grant( string $grant_key ): ?array {
		global $wpdb;
		static $seen = [];

		if ( '' === $grant_key ) {
			return null;
		}
		if ( ! array_key_exists( $grant_key, $seen ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants table, once per request.
			$row               = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE grant_key = %s', MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ), $grant_key ), ARRAY_A );
			$seen[ $grant_key ] = is_array( $row ) ? $row : null;
		}

		return $seen[ $grant_key ];
	}

	/**
	 * Deletes what has expired, and ends connections whose refresh tokens
	 * have all run out: nobody can use them any more.
	 */
	public static function cleanup(): void {
		global $wpdb;

		$tokens = MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' );
		$grants = MERAF_Blogger_Installer::table( 'meraf_blogger_grants' );
		$now    = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at < %s', $tokens, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE revoked_at IS NOT NULL AND revoked_at < %s', $tokens, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants and tokens tables.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i g SET g.revoked_at = %s WHERE g.revoked_at IS NULL AND g.created_at < %s AND NOT EXISTS ( SELECT 1 FROM %i t WHERE t.grant_key = g.grant_key AND t.kind = %s AND t.revoked_at IS NULL AND t.expires_at > %s )',
				$grants,
				$now,
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				$tokens,
				'refresh',
				$now
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own grants table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE revoked_at IS NOT NULL AND revoked_at < %s', $grants, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * The keyed hash a token is stored by.
	 *
	 * @param string $token The token.
	 */
	public static function hash( string $token ): string {
		return wp_hash( $token, 'auth', 'sha256' );
	}

	/**
	 * Whether a PKCE verifier matches its S256 challenge (RFC 7636 §4.6).
	 *
	 * @param string $verifier  The code verifier.
	 * @param string $challenge The code challenge.
	 */
	public static function pkce_matches( string $verifier, string $challenge ): bool {
		if ( '' === $challenge || 1 !== preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) ) {
			return false;
		}

		// base64url without padding (RFC 7636 §4.2). Sodium's own encoder,
		// which WordPress's sodium_compat provides wherever PHP lacks it.
		$expected = sodium_bin2base64( hash( 'sha256', $verifier, true ), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );

		return hash_equals( $expected, $challenge );
	}

	/**
	 * Issues an access token and a refresh token for a grant.
	 *
	 * @param string $grant_key The grant.
	 * @param string $client_id The client.
	 * @param int    $user_id   Whose grant it is.
	 * @return array<string, mixed> The token response (RFC 6749 §5.1).
	 */
	private static function issue_pair( string $grant_key, string $client_id, int $user_id ): array {
		$access  = self::make( 'mabat_' );
		$refresh = self::make( 'mabrt_' );

		self::store( $access, 'access', $grant_key, $client_id, $user_id, self::ACCESS_TTL );
		self::store( $refresh, 'refresh', $grant_key, $client_id, $user_id, self::REFRESH_TTL );

		return [
			'access_token'  => $access,
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TTL,
			'refresh_token' => $refresh,
			'scope'         => MERAF_Blogger::SCOPE,
		];
	}

	/**
	 * Stores a code or token by its hash.
	 *
	 * @param string $token        The code or token.
	 * @param string $kind         'code', 'access' or 'refresh'.
	 * @param string $grant_key    The grant.
	 * @param string $client_id    The client.
	 * @param int    $user_id      Whose it is.
	 * @param int    $ttl          Lifetime, in seconds.
	 * @param string $redirect_uri Codes: the redirect asked for.
	 * @param string $challenge    Codes: the PKCE challenge.
	 */
	private static function store( string $token, string $kind, string $grant_key, string $client_id, int $user_id, int $ttl, string $redirect_uri = '', string $challenge = '' ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$wpdb->insert(
			MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' ),
			[
				'token_hash'     => self::hash( $token ),
				'kind'           => $kind,
				'grant_key'      => $grant_key,
				'client_id'      => $client_id,
				'user_id'        => $user_id,
				'resource_url'   => MERAF_Blogger::mcp_url(),
				'scope'          => MERAF_Blogger::SCOPE,
				'redirect_uri'   => 'code' === $kind ? $redirect_uri : null,
				'code_challenge' => $challenge,
				'created_at'     => current_time( 'mysql', true ),
				'expires_at'     => gmdate( 'Y-m-d H:i:s', time() + $ttl ),
			],
			[ '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
	}

	/**
	 * A stored code or token, with its grant's state.
	 *
	 * @param string $token The code or token.
	 * @param string $kind  Its kind.
	 * @return array<string, string|null>|null
	 */
	private static function find( string $token, string $kind ): ?array {
		global $wpdb;

		if ( '' === $token || strlen( $token ) > 200 ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables; a token is checked against the latest row, never a cache.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT t.*, g.id AS grant_row, g.revoked_at AS grant_revoked_at, g.last_used_at AS grant_last_used_at FROM %i t LEFT JOIN %i g ON g.grant_key = t.grant_key WHERE t.token_hash = %s AND t.kind = %s',
				MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' ),
				MERAF_Blogger_Installer::table( 'meraf_blogger_grants' ),
				self::hash( $token ),
				$kind
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		// A token whose grant row is gone counts as ended.
		if ( null === $row['grant_row'] ) {
			$row['grant_revoked_at'] = current_time( 'mysql', true );
		}

		return $row;
	}

	/**
	 * Spends a code or refresh token: one request only, by a conditional
	 * UPDATE guarded by the state it expects, never a read-then-write.
	 *
	 * @param int $id The row.
	 * @return bool Whether this request spent it.
	 */
	private static function spend( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$changed = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET used_at = %s WHERE id = %d AND used_at IS NULL', MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' ), current_time( 'mysql', true ), $id )
		);

		return 1 === $changed;
	}

	/**
	 * Uses up a spent refresh token's one use inside the grace: a guarded
	 * UPDATE, so only one request does.
	 *
	 * @param int $id The row.
	 * @return bool Whether this request used it up.
	 */
	private static function use_up( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tokens table.
		$changed = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET revoked_at = %s WHERE id = %d AND used_at IS NOT NULL AND revoked_at IS NULL', MERAF_Blogger_Installer::table( 'meraf_blogger_tokens' ), current_time( 'mysql', true ), $id )
		);

		return 1 === $changed;
	}

	/**
	 * Whether a UTC time from the database has passed.
	 *
	 * @param string|null $when The time.
	 */
	private static function expired( ?string $when ): bool {
		return null === $when || (int) strtotime( $when . ' UTC' ) <= time();
	}

	/**
	 * A new random code or token: 48 characters from 62 is 285 bits. The
	 * prefix says what it is, to a person or a secret scanner, and nothing
	 * about whom it's for.
	 *
	 * @param string $prefix The prefix.
	 */
	private static function make( string $prefix ): string {
		return $prefix . wp_generate_password( 48, false, false );
	}

	/**
	 * An OAuth error.
	 *
	 * @param string $code    The error code (RFC 6749 §5.2).
	 * @param string $message What went wrong, for a person.
	 */
	private static function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => 400 ] );
	}
}

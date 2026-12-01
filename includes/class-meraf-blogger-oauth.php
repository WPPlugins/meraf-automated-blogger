<?php
/**
 * The OAuth 2.1 authorization server Claude signs in through.
 *
 * Built to what Claude's connectors ask of a server (Anthropic's
 * "Authentication for connectors", checked 16 Nov 2026):
 *
 * - The MCP server answers 401 with a pointer to its protected-resource
 *   metadata (MERAF_Blogger_Auth). That document names this issuer.
 * - The issuer's metadata advertises `client_id_metadata_document_supported`
 *   and the `none` client authentication, so Claude uses its published
 *   identity (CIMD); a registration endpoint serves clients without one.
 * - PKCE S256 on every authorization; the redirect is checked exactly
 *   (loopback addresses on any port, for Claude Code).
 * - Refresh tokens rotate; a dead one answers `invalid_grant`.
 *
 * Every document is served at a REST address, which works on every host,
 * and at its /.well-known/ form for clients that look there, when the host
 * hands those paths to WordPress. The root /.well-known/ paths are never
 * claimed: another plugin's server may own them.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The OAuth endpoints and discovery documents.
 */
final class MERAF_Blogger_OAuth {

	/**
	 * How long a person has to approve a connection.
	 */
	public const REQUEST_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * The most connection requests kept at once, from everyone: one each
	 * for ten minutes (REQUEST_TTL).
	 */
	public const REQUESTS_KEPT = 600;

	/**
	 * Hooks the routes and the /.well-known/ paths.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
		add_action( 'parse_request', [ self::class, 'well_known' ], 0 );
	}

	/**
	 * Registers the endpoints. Each is public: OAuth's own checks are the
	 * permission, and each one is rate-limited.
	 */
	public static function routes(): void {
		$namespace = MERAF_Blogger::REST_NAMESPACE;
		$public    = [ 'permission_callback' => '__return_true' ];

		register_rest_route( $namespace, '/oauth/protected-resource', $public + [ 'methods' => 'GET', 'callback' => [ self::class, 'protected_resource' ] ] );
		register_rest_route( $namespace, '/oauth/metadata', $public + [ 'methods' => 'GET', 'callback' => [ self::class, 'server_metadata' ] ] );
		// The issuer has a path, so OpenID Connect's "path appended" discovery
		// lands under it; some clients try RFC 8414's name there too.
		register_rest_route( $namespace, '/oauth/\.well-known/(?:openid-configuration|oauth-authorization-server)', $public + [ 'methods' => 'GET', 'callback' => [ self::class, 'server_metadata' ] ] );
		register_rest_route( $namespace, '/oauth/register', $public + [ 'methods' => 'POST', 'callback' => [ self::class, 'register' ] ] );
		register_rest_route( $namespace, '/oauth/authorize', $public + [ 'methods' => 'GET', 'callback' => [ self::class, 'authorize' ] ] );
		register_rest_route( $namespace, '/oauth/token', $public + [ 'methods' => 'POST', 'callback' => [ self::class, 'token' ] ] );
		register_rest_route( $namespace, '/oauth/revoke', $public + [ 'methods' => 'POST', 'callback' => [ self::class, 'revoke' ] ] );
	}

	/**
	 * The protected-resource metadata (RFC 9728). Its `resource` is the MCP
	 * server's address exactly as people paste it into Claude.
	 *
	 * @return array<string, mixed>
	 */
	public static function protected_resource_document(): array {
		return [
			'resource'                 => MERAF_Blogger::mcp_url(),
			'authorization_servers'    => [ MERAF_Blogger::issuer() ],
			'scopes_supported'         => [ MERAF_Blogger::SCOPE ],
			'bearer_methods_supported' => [ 'header' ],
			'resource_name'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' - MERAF Automated Blogger',
		];
	}

	/**
	 * The authorization server's metadata (RFC 8414).
	 *
	 * @return array<string, mixed>
	 */
	public static function server_metadata_document(): array {
		$base = MERAF_Blogger::REST_NAMESPACE . '/oauth/';

		return [
			'issuer'                                         => MERAF_Blogger::issuer(),
			'authorization_endpoint'                         => rest_url( $base . 'authorize' ),
			'token_endpoint'                                 => rest_url( $base . 'token' ),
			'registration_endpoint'                          => rest_url( $base . 'register' ),
			'revocation_endpoint'                            => rest_url( $base . 'revoke' ),
			'response_types_supported'                       => [ 'code' ],
			'response_modes_supported'                       => [ 'query' ],
			'grant_types_supported'                          => [ 'authorization_code', 'refresh_token' ],
			'code_challenge_methods_supported'               => [ 'S256' ],
			'token_endpoint_auth_methods_supported'          => [ 'none' ],
			'revocation_endpoint_auth_methods_supported'     => [ 'none' ],
			// offline_access listed so Claude asks for it, and so for a refresh token.
			'scopes_supported'                               => [ MERAF_Blogger::SCOPE, 'offline_access' ],
			'client_id_metadata_document_supported'          => true,
			'authorization_response_iss_parameter_supported' => true,
		];
	}

	/**
	 * GET …/oauth/protected-resource
	 */
	public static function protected_resource(): WP_REST_Response {
		return self::json( self::protected_resource_document() );
	}

	/**
	 * GET …/oauth/metadata, and its /.well-known/ names under the issuer.
	 */
	public static function server_metadata(): WP_REST_Response {
		return self::json( self::server_metadata_document() );
	}

	/**
	 * Serves the documents at their /.well-known/ addresses when the host
	 * passes those paths to WordPress. No rewrite rules: the path is
	 * compared as WordPress parses it, so nothing needs flushing on update.
	 *
	 * @param WP $wp The request.
	 */
	public static function well_known( WP $wp ): void {
		$path = trim( (string) $wp->request, '/' );
		if ( ! str_starts_with( $path, '.well-known/' ) ) {
			return;
		}

		$mcp    = trim( (string) wp_parse_url( MERAF_Blogger::mcp_url(), PHP_URL_PATH ), '/' );
		$issuer = trim( (string) wp_parse_url( MERAF_Blogger::issuer(), PHP_URL_PATH ), '/' );

		if ( '.well-known/oauth-protected-resource/' . $mcp === $path ) {
			$document = self::protected_resource_document();
		} elseif ( '.well-known/oauth-authorization-server/' . $issuer === $path || '.well-known/openid-configuration/' . $issuer === $path ) {
			$document = self::server_metadata_document();
		} else {
			return;
		}

		MERAF_Blogger::no_page_cache();
		nocache_headers();
		wp_send_json( $document, 200 );
	}

	/**
	 * POST …/oauth/register: Dynamic Client Registration (RFC 7591).
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function register( WP_REST_Request $request ): WP_REST_Response {
		if ( ! MERAF_Blogger_Throttle::take( 'register', 20, HOUR_IN_SECONDS ) ) {
			return self::busy();
		}

		if ( MERAF_Blogger_Settings::get( 'only_claude' ) ) {
			return self::error_response( new WP_Error( 'invalid_client_metadata', __( 'This website accepts connections from Claude only.', 'meraf-automated-blogger' ), [ 'status' => 403 ] ) );
		}

		$metadata = $request->get_json_params();
		if ( ! is_array( $metadata ) ) {
			return self::error_response( new WP_Error( 'invalid_client_metadata', __( 'Send the registration as JSON.', 'meraf-automated-blogger' ), [ 'status' => 400 ] ) );
		}

		$result = MERAF_Blogger_Clients::register( $metadata );
		if ( is_wp_error( $result ) ) {
			return self::error_response( $result );
		}

		return self::json( $result, 201 );
	}

	/**
	 * GET …/oauth/authorize: keeps the request as the app sent it, then sends
	 * the person to the approval screen in wp-admin, which asks them to sign
	 * in first. The request is checked when an administrator answers it
	 * there (prepare()): this endpoint is public, so it fetches nothing and
	 * stores no client. Only "Only Claude may connect" is decided here, from
	 * the client_id's host alone.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function authorize( WP_REST_Request $request ): WP_REST_Response {
		if ( ! MERAF_Blogger_Throttle::take( 'authorize', 60, 10 * MINUTE_IN_SECONDS ) ) {
			return self::to_screen( 'busy' );
		}
		// And for everyone together: each request is kept for ten minutes,
		// and a flood spread over many addresses filled wp_options on a site
		// without an object cache (review, 27 Nov 2026).
		if ( ! MERAF_Blogger_Throttle::take( 'authorize-all', self::REQUESTS_KEPT, 10 * MINUTE_IN_SECONDS, 'all' ) ) {
			MERAF_Blogger_Throttle::give_back( 'authorize', 10 * MINUTE_IN_SECONDS );
			return self::to_screen( 'busy' );
		}

		$asked = [
			'client_id'             => self::param( $request, 'client_id', 255 ),
			'redirect_uri'          => self::param( $request, 'redirect_uri' ),
			'state'                 => self::param( $request, 'state', 1000 ),
			'response_type'         => self::param( $request, 'response_type', 50 ),
			'code_challenge'        => self::param( $request, 'code_challenge', 200 ),
			'code_challenge_method' => self::param( $request, 'code_challenge_method', 50 ),
			'resource'              => self::param( $request, 'resource' ),
		];

		if ( '' === $asked['client_id'] ) {
			return self::to_screen( 'client' );
		}
		if ( MERAF_Blogger_Settings::get( 'only_claude' ) && ! MERAF_Blogger_Clients::is_trusted_address( $asked['client_id'] ) ) {
			return self::to_screen( 'only_claude' );
		}

		$id = wp_generate_password( 32, false, false );
		set_transient( 'meraf_blogger_ar_' . $id, [ 'asked' => $asked ], self::REQUEST_TTL );

		return self::redirect( MERAF_Blogger::screen_url( [ 'approve' => $id ] ) );
	}

	/**
	 * The app a request names and the address it returns to, checked: the
	 * app is found (its published document fetched only with $fetch), "Only
	 * Claude may connect" is applied, and the redirect address must be one
	 * the app registered. Until it is, nothing is sent back to the app (RFC
	 * 6749 §4.1.2.1): the person sees the problem on this website instead.
	 *
	 * @param array<string, mixed> $asked The request's parameters, as authorize() kept it.
	 * @param bool                 $fetch Whether an app's published document may be fetched.
	 * @return array{screen: string}|array{client: array<string, mixed>, back_to: string} A problem (not_fetched: a document not read yet), or the app and its address.
	 */
	public static function client_for( array $asked, bool $fetch ): array {
		$get          = static fn( string $name ): string => is_string( $asked[ $name ] ?? null ) ? $asked[ $name ] : '';
		$redirect_uri = $get( 'redirect_uri' );

		$client = MERAF_Blogger_Clients::resolve( $get( 'client_id' ), $fetch );
		if ( is_wp_error( $client ) ) {
			return [ 'screen' => 'not_fetched' === $client->get_error_code() ? 'not_fetched' : 'client' ];
		}
		if ( MERAF_Blogger_Settings::get( 'only_claude' ) && ! MERAF_Blogger_Clients::is_trusted( $client ) ) {
			return [ 'screen' => 'only_claude' ];
		}

		if ( '' === $redirect_uri ) {
			// Allowed only when the client registered one address (RFC 6749
			// §3.1.2.3), and never a loopback one, whose port varies.
			$only = 1 === count( $client['redirect_uris'] ) ? $client['redirect_uris'][0] : '';
			if ( '' === $only || MERAF_Blogger_Clients::is_loopback( $only ) ) {
				return [ 'screen' => 'redirect' ];
			}
			$back_to = $only;
		} elseif ( MERAF_Blogger_Clients::redirect_allowed( $client, $redirect_uri ) ) {
			$back_to = $redirect_uri;
		} else {
			return [ 'screen' => 'redirect' ];
		}

		return [
			'client'  => $client,
			'back_to' => $back_to,
		];
	}

	/**
	 * A connection request as authorize() kept it, checked as an
	 * administrator answers it (MERAF_Blogger_Consent::handle(), after its
	 * nonce): the app is identified, its published document fetched if it
	 * has one and $fetch allows, and the request checked as RFC 6749 asks.
	 * Only choosing Allow fetches. The approval screen and Don't allow ask
	 * without $fetch.
	 * - Fetched by the public authorize endpoint (before 2.0.2), anyone could
	 *   make the website call any server and store what it found.
	 * - Fetched when the screen opened (2.0.2), a link alone made a signed-in
	 *   administrator fetch the document an attacker named (WordPress.org's
	 *   reviews, 23 and 26 Nov 2026).
	 *
	 * @param array<string, mixed> $asked The request's parameters, as authorize() kept it.
	 * @param bool                 $fetch Whether an app's published document may be fetched.
	 * @return array{screen: string}|array{back: string}|array{request: array<string, mixed>} A problem to show, an error to send back to the app, or the request to answer.
	 */
	public static function prepare( array $asked, bool $fetch = true ): array {
		$found = self::client_for( $asked, $fetch );
		if ( ! isset( $found['client'] ) ) {
			return $found;
		}

		$get     = static fn( string $name ): string => is_string( $asked[ $name ] ?? null ) ? $asked[ $name ] : '';
		$client  = $found['client'];
		$back_to = $found['back_to'];
		$state   = $get( 'state' );

		// From here, problems go back to the client.
		if ( 'code' !== $get( 'response_type' ) ) {
			return [ 'back' => self::back_url( $back_to, 'unsupported_response_type', __( 'Only the code response type is offered.', 'meraf-automated-blogger' ), $state ) ];
		}

		$challenge = $get( 'code_challenge' );
		if ( 'S256' !== $get( 'code_challenge_method' ) || 1 !== preg_match( '/^[A-Za-z0-9\-_]{43}$/', $challenge ) ) {
			return [ 'back' => self::back_url( $back_to, 'invalid_request', __( 'PKCE with S256 is required.', 'meraf-automated-blogger' ), $state ) ];
		}

		$resource_url = $get( 'resource' );
		if ( '' !== $resource_url && MERAF_Blogger::mcp_url() !== $resource_url ) {
			return [ 'back' => self::back_url( $back_to, 'invalid_target', __( 'Tokens from this website are only for its MCP server.', 'meraf-automated-blogger' ), $state ) ];
		}

		return [
			'request' => [
				'client'       => $client,
				'redirect_uri' => $get( 'redirect_uri' ),
				'back_to'      => $back_to,
				'challenge'    => $challenge,
				'state'        => $state,
			],
		];
	}

	/**
	 * POST …/oauth/token: a code or a refresh token for tokens.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function token( WP_REST_Request $request ): WP_REST_Response {
		if ( ! MERAF_Blogger_Throttle::take( 'token', 120, 10 * MINUTE_IN_SECONDS ) ) {
			return self::busy();
		}

		$grant_type   = self::param( $request, 'grant_type' );
		$client_id    = self::param( $request, 'client_id' );
		$resource_url = self::param( $request, 'resource' );

		if ( '' === $client_id ) {
			return self::error_response( new WP_Error( 'invalid_client', __( 'Send the client_id.', 'meraf-automated-blogger' ), [ 'status' => 401 ] ) );
		}

		if ( 'authorization_code' === $grant_type ) {
			$result = MERAF_Blogger_Tokens::exchange_code(
				self::param( $request, 'code' ),
				$client_id,
				self::param( $request, 'redirect_uri' ),
				self::param( $request, 'code_verifier' ),
				$resource_url
			);
		} elseif ( 'refresh_token' === $grant_type ) {
			if ( '' !== $resource_url && MERAF_Blogger::mcp_url() !== $resource_url ) {
				return self::error_response( new WP_Error( 'invalid_target', __( 'Tokens from this website are only for its MCP server.', 'meraf-automated-blogger' ), [ 'status' => 400 ] ) );
			}
			$result = MERAF_Blogger_Tokens::refresh( self::param( $request, 'refresh_token' ), $client_id );
		} else {
			return self::error_response( new WP_Error( 'unsupported_grant_type', __( 'Use authorization_code or refresh_token.', 'meraf-automated-blogger' ), [ 'status' => 400 ] ) );
		}

		return is_wp_error( $result ) ? self::error_response( $result ) : self::json( $result );
	}

	/**
	 * POST …/oauth/revoke: token revocation (RFC 7009). Always 200.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function revoke( WP_REST_Request $request ): WP_REST_Response {
		if ( ! MERAF_Blogger_Throttle::take( 'revoke', 60, 10 * MINUTE_IN_SECONDS ) ) {
			return self::busy();
		}

		$token     = self::param( $request, 'token' );
		$client_id = self::param( $request, 'client_id' );
		if ( '' !== $token && '' !== $client_id ) {
			MERAF_Blogger_Tokens::revoke( $token, $client_id );
		}

		return self::json( [] );
	}

	/**
	 * An address with query arguments added, each encoded once:
	 * add_query_arg() doesn't encode values itself.
	 *
	 * @param string               $url  The address.
	 * @param array<string, string> $args The arguments.
	 */
	public static function with_query( string $url, array $args ): string {
		return add_query_arg( array_map( 'rawurlencode', $args ), $url );
	}

	/**
	 * Plain ASCII for an OAuth error description, which RFC 6749 §5.2 limits
	 * to printable ASCII without quotes or backslashes.
	 *
	 * @param string $text A message.
	 */
	public static function ascii( string $text ): string {
		$text = str_replace( [ '’', '‘', '“', '”', '—', '–', '…' ], [ "'", "'", '', '', '-', '-', '...' ], $text );
		return (string) preg_replace( '/[^\x20-\x21\x23-\x5B\x5D-\x7E]/', '', $text );
	}

	/**
	 * A string parameter, from the query or a form body, never an array.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $name    The parameter.
	 * @param int             $max     The longest value accepted.
	 */
	private static function param( WP_REST_Request $request, string $name, int $max = 2000 ): string {
		$value = $request->get_param( $name );
		if ( ! is_string( $value ) || strlen( $value ) > $max ) {
			return '';
		}

		return $value;
	}

	/**
	 * JSON that no cache keeps (RFC 6749 §5.1 asks it of token responses).
	 *
	 * @param array<mixed> $data   The body.
	 * @param int          $status The status.
	 */
	private static function json( array $data, int $status = 200 ): WP_REST_Response {
		MERAF_Blogger::no_page_cache();

		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * An OAuth error response (RFC 6749 §5.2).
	 *
	 * @param WP_Error $error The error.
	 */
	private static function error_response( WP_Error $error ): WP_REST_Response {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;

		return self::json(
			[
				'error'             => (string) $error->get_error_code(),
				'error_description' => self::ascii( $error->get_error_message() ),
			],
			$status
		);
	}

	/**
	 * Too many requests.
	 */
	private static function busy(): WP_REST_Response {
		$response = self::json(
			[
				'error'             => 'temporarily_unavailable',
				'error_description' => 'Too many requests. Try again in a few minutes.',
			],
			429
		);
		$response->header( 'Retry-After', '600' );

		return $response;
	}

	/**
	 * A redirect. REST answers redirect through their response object, the
	 * REST API's own way: wp_safe_redirect() would end the request before
	 * WordPress's REST server sends its headers. The address is cleaned by
	 * wp_sanitize_redirect() either way.
	 *
	 * @param string $url Where to.
	 */
	private static function redirect( string $url ): WP_REST_Response {
		MERAF_Blogger::no_page_cache();

		$response = new WP_REST_Response( null, 302 );
		$response->header( 'Location', wp_sanitize_redirect( $url ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Sends the person to the approval screen to read a problem there.
	 *
	 * @param string $why One of the screen's known problems.
	 */
	private static function to_screen( string $why ): WP_REST_Response {
		return self::redirect( MERAF_Blogger::screen_url( [ 'approve' => 'error', 'why' => $why ] ) );
	}

	/**
	 * The client's checked redirect address with an error added.
	 *
	 * @param string $back_to     The client's redirect address.
	 * @param string $code        The error code.
	 * @param string $description What went wrong.
	 * @param string $state       The client's state, returned as given.
	 */
	private static function back_url( string $back_to, string $code, string $description, string $state ): string {
		$args = [
			'error'             => $code,
			'error_description' => self::ascii( $description ),
			'iss'               => MERAF_Blogger::issuer(),
		];
		if ( '' !== $state ) {
			$args['state'] = $state;
		}

		return self::with_query( $back_to, $args );
	}
}

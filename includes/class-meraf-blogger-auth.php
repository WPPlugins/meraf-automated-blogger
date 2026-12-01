<?php
/**
 * Signs in a request to the MCP server by its OAuth bearer token, and tells
 * a client without one where to sign in.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bearer tokens on the MCP server.
 */
final class MERAF_Blogger_Auth {

	/**
	 * The token this request signed in with.
	 *
	 * @var array{user_id: int, grant_key: string, client_id: string}|null
	 */
	private static ?array $token = null;

	/**
	 * Whether the request carried a bearer token at all, valid or not.
	 */
	private static bool $bearer = false;

	/**
	 * Whether the header has been read.
	 */
	private static bool $checked = false;

	/**
	 * Whether WordPress signed the request in with an Application Password.
	 */
	private static bool $application_password = false;

	/**
	 * The website's own writer, acting for this request (1.5.0): its
	 * connection key ("ai-openai"…) and name ("OpenAI: GPT-5"), or null.
	 *
	 * @var array{key: string, name: string}|null
	 */
	private static ?array $acting = null;

	/**
	 * Whether this request was signed in by this plugin's token: it may then
	 * reach the MCP server only (only_mcp()), and the user's capabilities are
	 * limited for it (limit()).
	 */
	private static bool $by_token = false;

	/**
	 * What a connection never does, whatever the approving administrator may:
	 * its tools write the blog's articles and proposals, and nothing on the
	 * MCP server needs these. Denied for the token's request (limit()), so a
	 * mistake in a tool can't reach them either (WordPress.org's review,
	 * 23 Nov 2026).
	 */
	public const NEVER_CAPS = [
		'activate_plugins',
		'install_plugins',
		'update_plugins',
		'delete_plugins',
		'edit_plugins',
		'resume_plugins',
		'install_themes',
		'update_themes',
		'delete_themes',
		'edit_themes',
		'switch_themes',
		'edit_theme_options',
		'resume_themes',
		'update_core',
		'install_languages',
		'update_languages',
		'edit_files',
		'create_users',
		'add_users',
		'edit_users',
		'delete_users',
		'promote_users',
		'remove_users',
		'list_users',
		'export',
		'import',
		// What a token's request saves goes through WordPress's kses (review,
		// 27 Nov 2026): the builder writes its own markup, which kses keeps,
		// as for the website's own writer, which works signed out.
		'unfiltered_html',
		'unfiltered_upload',
		'export_others_personal_data',
		'erase_others_personal_data',
		'manage_privacy_options',
		'manage_network',
		'manage_sites',
		'manage_network_users',
		'manage_network_plugins',
		'manage_network_themes',
		'manage_network_options',
		'upgrade_network',
		'setup_network',
		'create_sites',
		'delete_sites',
	];

	/**
	 * Hooks what needs no early start. The determine_current_user filter is
	 * added by the main file, before any plugin can ask who the user is.
	 */
	public static function init(): void {
		add_action( 'application_password_did_authenticate', [ self::class, 'note_application_password' ] );
		add_filter( 'rest_post_dispatch', [ self::class, 'after_dispatch' ], 10, 3 );
		// Last, so no other check's answer can open another route to a token.
		add_filter( 'rest_authentication_errors', [ self::class, 'only_mcp' ], PHP_INT_MAX );
		// The first moment the token can be read (WordPress builds its
		// rewrite object just before), and before any plugin's init.
		add_action( 'setup_theme', [ self::class, 'sign_in_early' ], PHP_INT_MIN );
	}

	/**
	 * setup_theme, first: signs in an MCP request that was asked about too
	 * early to answer (during plugins_loaded, or before this plugin loaded:
	 * WordPress keeps that first answer, nobody). mcp_permission() would
	 * sign it in, but only after init, and some plugins read the user once
	 * at init and keep it: Site Kit by Google reads its Google sign-in for
	 * init's user (its init -999), so on qrsvp.pro its Search Console
	 * route answered "you haven't granted all permissions" for a user who
	 * had (19 Nov 2026).
	 */
	public static function sign_in_early(): void {
		if ( self::$checked || ! self::is_mcp_request() || is_user_logged_in() ) {
			return;
		}

		$info = self::read_token();
		if ( null !== $info ) {
			wp_set_current_user( self::by_token( $info ) );
		}
	}

	/**
	 * determine_current_user: a request to the MCP server with a valid
	 * bearer token is its grant's user. Runs after the cookie (10) and
	 * Application Passwords (20), and only when nobody is signed in yet.
	 *
	 * @param int|false $user_id The user so far.
	 * @return int|false
	 */
	public static function determine_user( $user_id ) {
		if ( ! empty( $user_id ) || ! self::is_mcp_request() ) {
			return $user_id;
		}
		// Asked during plugins_loaded, before WordPress builds its rewrite
		// object, the MCP server's address can't be worked out yet:
		// mcp_permission() signs the request in later instead.
		if ( ! ( $GLOBALS['wp_rewrite'] ?? null ) instanceof WP_Rewrite ) {
			return $user_id;
		}

		$info = self::read_token();
		return null !== $info ? self::by_token( $info ) : $user_id;
	}

	/**
	 * The MCP server's transport permission: a user with the capability,
	 * signed in by this plugin's token or by an Application Password
	 * (for Claude Code and other clients that send a fixed header). A
	 * browser's cookie never opens it.
	 *
	 * @return bool
	 */
	public static function mcp_permission(): bool {
		// Another plugin may have asked who the user is before this one
		// loaded, and WordPress keeps that first answer: sign in here then.
		if ( ! self::$checked && ! is_user_logged_in() ) {
			$info = self::read_token();
			if ( null !== $info ) {
				wp_set_current_user( self::by_token( $info ) );
			}
		}

		if ( ! is_user_logged_in() || ( null === self::$token && ! self::$application_password ) ) {
			return false;
		}

		return current_user_can( MERAF_Blogger::capability() );
	}

	/**
	 * The website's own writer acts from here on (MERAF_Blogger_Writer, 1.5.0):
	 * the tools it calls hold slots, count its run and name it as they would
	 * a connection.
	 *
	 * @param string $key  Its connection key, "ai-<provider>".
	 * @param string $name Its name, the provider and model.
	 */
	public static function act_as( string $key, string $name ): void {
		self::$acting = [
			'key'  => substr( $key, 0, 32 ),
			'name' => $name,
		];
	}

	/**
	 * The website's own writer stops acting.
	 */
	public static function stop_acting(): void {
		self::$acting = null;
	}

	/**
	 * The connection this request came through, if it came through one (the
	 * website's own writer's key while it acts).
	 */
	public static function grant_key(): string {
		if ( null !== self::$acting ) {
			return self::$acting['key'];
		}

		return null !== self::$token ? self::$token['grant_key'] : '';
	}

	/**
	 * Who is calling, for holding slots and counting a run: the connection,
	 * else the user (an Application Password, or a call from the website's
	 * own code). At most 32 characters, as the slots table keeps it.
	 */
	public static function connection_key(): string {
		if ( null !== self::$acting ) {
			return self::$acting['key'];
		}
		if ( null !== self::$token ) {
			return self::$token['grant_key'];
		}

		return ( self::$application_password ? 'app-' : 'user-' ) . get_current_user_id();
	}

	/**
	 * The name of the app calling, as its approval recorded it.
	 */
	public static function client_name(): string {
		if ( null !== self::$acting ) {
			return self::$acting['name'];
		}
		if ( null !== self::$token ) {
			$grant = MERAF_Blogger_Tokens::grant( self::$token['grant_key'] );
			if ( null !== $grant && '' !== (string) $grant['client_name'] ) {
				return (string) $grant['client_name'];
			}
			return 'Claude';
		}

		return self::$application_password ? 'Application Password' : 'WordPress';
	}

	/**
	 * Notes an Application Password sign-in on the MCP server.
	 */
	public static function note_application_password(): void {
		if ( self::is_mcp_request() ) {
			self::$application_password = true;
		}
	}

	/**
	 * rest_post_dispatch: keeps the plugin's answers out of page caches, and
	 * adds to the MCP server's 401 the pointer Claude needs to sign in
	 * (RFC 9728 §5.1). Claude ignores the header on anything but a 401.
	 *
	 * @param WP_HTTP_Response|mixed $response The response.
	 * @param WP_REST_Server         $server   The server.
	 * @param WP_REST_Request        $request  The request.
	 * @return WP_HTTP_Response|mixed
	 */
	public static function after_dispatch( $response, $server, $request ) {
		unset( $server );
		if ( ! $request instanceof WP_REST_Request || ! str_starts_with( $request->get_route(), '/' . MERAF_Blogger::REST_NAMESPACE . '/' ) ) {
			return $response;
		}

		MERAF_Blogger::no_page_cache();

		if ( $response instanceof WP_HTTP_Response && 401 === $response->get_status() && '/' . MERAF_Blogger::REST_NAMESPACE . '/mcp' === $request->get_route() ) {
			$challenge = sprintf( 'Bearer resource_metadata="%s", scope="%s"', MERAF_Blogger::resource_metadata_url(), MERAF_Blogger::SCOPE );
			if ( self::$bearer && null === self::$token ) {
				$challenge .= ', error="invalid_token", error_description="The access token is invalid or has expired"';
			}
			$response->header( 'WWW-Authenticate', $challenge );
		}

		return $response;
	}

	/**
	 * A request signed in by this plugin's token: noted, and the token's
	 * user limited for the rest of it.
	 *
	 * @param array{user_id: int, grant_key: string, client_id: string} $info The token.
	 * @return int The user it signs in.
	 */
	private static function by_token( array $info ): int {
		if ( ! self::$by_token ) {
			self::$by_token = true;
			add_filter( 'user_has_cap', [ self::class, 'limit' ], PHP_INT_MAX, 4 );
		}

		return (int) $info['user_id'];
	}

	/**
	 * user_has_cap, while a token signs the request in: the token's user
	 * keeps their capabilities but NEVER_CAPS.
	 *
	 * @param array<string, bool> $allcaps The user's capabilities.
	 * @param string[]            $caps    The primitive capabilities asked for.
	 * @param array<int, mixed>   $args    The capability check's arguments.
	 * @param WP_User|null        $user    The user.
	 * @return array<string, bool>
	 */
	public static function limit( $allcaps, $caps, $args, $user ) {
		unset( $caps, $args );
		if ( ! is_array( $allcaps ) || null === self::$token || ! $user instanceof WP_User || (int) $user->ID !== (int) self::$token['user_id'] ) {
			return $allcaps;
		}

		foreach ( self::NEVER_CAPS as $cap ) {
			$allcaps[ $cap ] = false;
		}

		return $allcaps;
	}

	/**
	 * rest_authentication_errors, last: a request this plugin's token signed
	 * in is answered only on the MCP server. is_mcp_request() decides as
	 * WordPress does; this holds the route WordPress actually serves to it
	 * too, as the route that answers the HTTP request (the tools' own calls
	 * to other routes, such as Site Kit's, never come here).
	 *
	 * @param WP_Error|null|true $result What the checks before found.
	 * @return WP_Error|null|true
	 */
	public static function only_mcp( $result ) {
		if ( ! self::$by_token ) {
			return $result;
		}

		$wp    = $GLOBALS['wp'] ?? null;
		$route = $wp instanceof WP && isset( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';
		if ( '/' . MERAF_Blogger::REST_NAMESPACE . '/mcp' === '/' . trim( $route, '/' ) ) {
			return $result;
		}

		return new WP_Error( 'rest_forbidden', __( 'This connection opens this plugin’s MCP server only.', 'meraf-automated-blogger' ), [ 'status' => 403 ] );
	}

	/**
	 * Whether this request is for the MCP server, decided from the request
	 * alone: a plugin may ask who the user is before WordPress knows the
	 * request is REST, and REST_REQUEST isn't set yet then.
	 *
	 * Decided as WordPress picks the route it answers (WP::parse_request()):
	 * a posted rest_route first, then the query's, either before the path.
	 * Decided by the path, the MCP server's address with ?rest_route=/wp/v2/…
	 * signed a token's request in as the approving administrator on any
	 * route (WordPress.org's review, 23 Nov 2026).
	 *
	 * Only on WordPress's front controller, which serves every REST request:
	 * admin-ajax.php, admin-post.php, wp-comments-post.php, wp-login.php,
	 * wp-cron.php and xmlrpc.php never serve one, whatever rest_route they
	 * are given, and only_mcp() never runs on them. Decided by rest_route
	 * alone, admin-ajax.php?rest_route=…/mcp signed a token in as the
	 * administrator, and ran any plugin's AJAX handler as them (review,
	 * 27 Nov 2026). $pagenow is set (wp-includes/vars.php) before ordinary
	 * plugins load, and the token is read no earlier than setup_theme.
	 */
	public static function is_mcp_request(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || 'index.php' !== ( $GLOBALS['pagenow'] ?? 'index.php' ) ) {
			return false;
		}

		$route = '/' . MERAF_Blogger::REST_NAMESPACE . '/mcp';

		// No nonce: this reads which route the request names, as WordPress's
		// own WP::parse_request() does, to decide whether a bearer token may
		// sign it in; nothing is changed. Cleaned, a list is '' and never the
		// route, and only_mcp() holds the route WordPress serves, as it is.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- the route WordPress will answer, compared only (above).
		if ( isset( $_POST['rest_route'] ) ) {
			$given = sanitize_text_field( wp_unslash( $_POST['rest_route'] ) );
		} elseif ( isset( $_GET['rest_route'] ) ) {
			$given = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) );
		} else {
			$given = null;
		}
		// phpcs:enable

		if ( null !== $given ) {
			return '/' . trim( $given, '/' ) === $route;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$rest = '/' . rest_get_url_prefix() . $route;

		// The REST prefix right after the website's own path, as WordPress's
		// rewrite rule reads it, with or without index.php before it (the
		// "PATHINFO" permalinks): rest_url() can't be asked this early.
		return $home . $rest === $path || $home . '/index.php' . $rest === $path;
	}

	/**
	 * Reads and checks the bearer token, once per request.
	 *
	 * @return array{user_id: int, grant_key: string, client_id: string}|null
	 */
	private static function read_token(): ?array {
		if ( self::$checked ) {
			return self::$token;
		}
		self::$checked = true;

		$header = self::authorization_header();
		if ( 1 !== preg_match( '/^Bearer\s+(\S{1,200})$/i', $header, $match ) ) {
			return null;
		}

		self::$bearer = true;
		self::$token  = MERAF_Blogger_Tokens::authenticate( $match[1] );

		return self::$token;
	}

	/**
	 * The request's Authorization header. Apache hands it to PHP only through
	 * the rewrite WordPress's .htaccess sets up, under one of two names.
	 */
	private static function authorization_header(): string {
		foreach ( [ 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ] as $name ) {
			if ( isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ) {
				return trim( sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) );
			}
		}

		return '';
	}
}

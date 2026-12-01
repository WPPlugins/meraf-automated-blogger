<?php
/**
 * The plugin's entry point: starts each part, and holds the few addresses
 * and names every part shares.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Boot and shared values.
 */
final class MERAF_Blogger {

	/**
	 * The REST namespace of the MCP server and its sign-in endpoints.
	 */
	public const REST_NAMESPACE = 'meraf-automated-blogger/v1';

	/**
	 * The namespace of the plugin's abilities (WordPress's Abilities API).
	 */
	public const ABILITY_NAMESPACE = 'meraf-automated-blogger';

	/**
	 * The slug of the plugin's screen under Posts.
	 */
	public const PAGE = 'meraf-automated-blogger';

	/**
	 * The one scope a connection is given.
	 */
	public const SCOPE = 'blogger';

	/**
	 * Starts every part, on plugins_loaded.
	 */
	public static function boot(): void {
		MERAF_Blogger_Installer::maybe_upgrade();

		MERAF_Blogger_Auth::init();
		MERAF_Blogger_OAuth::init();
		MERAF_Blogger_Abilities::init();
		MERAF_Blogger_MCP::init();
		MERAF_Blogger_Cleanup::init();
		MERAF_Blogger_Slots::init();
		MERAF_Blogger_Publisher::init();
		MERAF_Blogger_Writer::init();
		MERAF_Blogger_Proposer::init();
		MERAF_Blogger_SEO::init();
		MERAF_Blogger_Indexing::init();
		MERAF_Blogger_Watch::init();

		if ( is_admin() ) {
			MERAF_Blogger_Admin::init();
			MERAF_Blogger_Consent::init();
			// "View details" on the Plugins screen, until WordPress.org lists the plugin.
			MERAF_Blogger_Details::init();
			// Where MERAF Automated Blogger Pro is mentioned, within
			// WordPress.org's guideline 11 (never with Pro installed).
			MERAF_Blogger_Upsell::init();
		}

		/**
		 * Fires once MERAF Automated Blogger has started, on plugins_loaded:
		 * where an extension (MERAF Automated Blogger Pro) hooks itself in.
		 * Check MERAF_BLOGGER_API_VERSION first.
		 */
		do_action( 'meraf_blogger_loaded' );
		// Settings read before an extension added its own are read again.
		MERAF_Blogger_Settings::flush();
	}

	/**
	 * The capability that approves a connection and changes the plugin's
	 * settings. Administrators by default; a site can widen it.
	 */
	public static function capability(): string {
		/**
		 * Filters who may connect AI clients and change MERAF Automated Blogger's settings.
		 *
		 * @param string $capability A capability. Default 'manage_options'.
		 */
		$capability = apply_filters( 'meraf_blogger_capability', 'manage_options' );

		return is_string( $capability ) && '' !== $capability ? $capability : 'manage_options';
	}

	/**
	 * The MCP server's address: what people paste into Claude, and the
	 * `resource` every token is bound to. It must stay byte for byte the same
	 * everywhere it's written, because Claude compares them exactly.
	 */
	public static function mcp_url(): string {
		return rest_url( self::REST_NAMESPACE . '/mcp' );
	}

	/**
	 * The authorization server's issuer identifier.
	 */
	public static function issuer(): string {
		return rest_url( self::REST_NAMESPACE . '/oauth' );
	}

	/**
	 * Where the protected-resource metadata is served, as the 401 points to it.
	 * A REST address works on every host; the /.well-known/ forms need the
	 * host to hand those paths to WordPress.
	 */
	public static function resource_metadata_url(): string {
		return rest_url( self::REST_NAMESPACE . '/oauth/protected-resource' );
	}

	/**
	 * Keeps the current response out of page caches.
	 *
	 * WP Fastest Cache keeps pages that DONOTCACHEPAGE asks it to leave
	 * (seen on qrsvp.pro, 14 Nov 2026), so a page is also excluded through
	 * its own function. Never a JSON answer: that function makes it add
	 * "<!-- This page has been excluded -->" after whatever is sent, and on
	 * qrsvp.pro the sign-in documents stopped being JSON — Claude couldn't
	 * read where to sign in and gave up: "Couldn't register with … sign-in
	 * service" (17 Nov 2026). WP Fastest Cache never keeps a JSON answer or
	 * a POST's anyway (1.5.5: unless the site defines WPFC_CACHE_JSON).
	 * Every answer this plugin sends from its routes is JSON or a redirect.
	 *
	 * @param bool $page Whether the answer is a page (HTML).
	 */
	public static function no_page_cache( bool $page = false ): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page-cache plugins' constant, not ours.
		}
		if ( $page && function_exists( 'wpfc_exclude_current_page' ) ) {
			wpfc_exclude_current_page();
		}
	}

	/**
	 * Letters and digits only: request ids and connection keys, which are
	 * mixed case, so sanitize_key() (lower case) would change them.
	 *
	 * @param string $value A value from a form or address.
	 */
	public static function alnum( string $value ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9]/', '', $value ), 0, 64 );
	}

	/**
	 * The plugin's screen, with optional query arguments.
	 *
	 * @param array<string, string> $args Query arguments to add.
	 */
	public static function screen_url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::PAGE ], $args ), admin_url( 'edit.php' ) );
	}
}

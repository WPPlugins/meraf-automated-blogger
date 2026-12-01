<?php
/**
 * The website's AI provider (1.5.0, the owner's request of 18 Nov 2026):
 * who writes the articles and the proposals, chosen once in Settings.
 *
 * - Claude, in the owner's own Claude account: Claude connects to the
 *   website through its MCP server and a scheduled task in Claude writes
 *   (the plugin as it was built first; the Connect Claude tab).
 * - OpenAI, Google's Gemini, or Claude through Anthropic's API: the website
 *   writes by itself, through WordPress's own AI Client and the key in
 *   WordPress's Settings → Connectors (MERAF_Blogger_Writer). The plugin
 *   never holds the key.
 *
 * The tab after Skills follows the choice ("Connect OpenAI"…), so the owner
 * sees the steps for the provider they chose and no other.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\AiClient;

/**
 * The provider choice, and what the screens say about each provider.
 */
final class MERAF_Blogger_Providers {

	/**
	 * The choices, in the order the Settings tab lists them. "claude" is
	 * the Claude account by MCP; the others are AI Client provider ids.
	 */
	public const CHOICES = [ 'claude', 'openai', 'google', 'anthropic' ];

	/**
	 * The provider chosen in Settings.
	 */
	public static function current(): string {
		$chosen = (string) MERAF_Blogger_Settings::get( 'ai_provider' );

		return in_array( $chosen, self::CHOICES, true ) ? $chosen : 'claude';
	}

	/**
	 * Whether the website writes by itself, with an API key (anything but
	 * the Claude account).
	 *
	 * @param string|null $id A choice; the current one when null.
	 */
	public static function uses_api( ?string $id = null ): bool {
		return 'claude' !== ( $id ?? self::current() );
	}

	/**
	 * The writer's name as the screens and emails say it ("Generate with
	 * …"): Claude, OpenAI, Gemini, or Claude again through Anthropic's API.
	 * A brand name, never translated.
	 *
	 * @param string|null $id A choice; the current one when null.
	 */
	public static function name( ?string $id = null ): string {
		return [
			'claude'    => 'Claude',
			'openai'    => 'OpenAI',
			'google'    => 'Gemini',
			'anthropic' => 'Claude',
		][ $id ?? self::current() ] ?? 'Claude';
	}

	/**
	 * The label of the tab after Skills, which follows the choice.
	 *
	 * @param string|null $id A choice; the current one when null.
	 */
	public static function tab_label( ?string $id = null ): string {
		$id = $id ?? self::current();

		return 'anthropic' === $id
			? __( 'Connect Anthropic', 'meraf-automated-blogger' )
			/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
			: sprintf( __( 'Connect %s', 'meraf-automated-blogger' ), self::name( $id ) );
	}

	/**
	 * The choices as the Settings tab offers them.
	 *
	 * @return array<string, array{label: string, help: string}>
	 */
	public static function choices(): array {
		return [
			'claude'    => [
				'label' => __( 'Claude, in your Claude account', 'meraf-automated-blogger' ),
				'help'  => __( 'Claude connects to your website as a custom connector and writes in your own Claude plan, from a scheduled task in Claude. Nothing more to pay; each article uses your plan’s allowance.', 'meraf-automated-blogger' ),
			],
			'openai'    => [
				'label' => __( 'OpenAI, with an API key', 'meraf-automated-blogger' ),
				'help'  => __( 'Your website writes by itself with OpenAI’s GPT models, through WordPress’s Settings → Connectors. OpenAI bills your API account for what each article uses.', 'meraf-automated-blogger' ),
			],
			'google'    => [
				'label' => __( 'Google Gemini, with an API key', 'meraf-automated-blogger' ),
				'help'  => __( 'Your website writes by itself with Google’s Gemini models, through WordPress’s Settings → Connectors. Google bills your account for what each article uses beyond its free tier.', 'meraf-automated-blogger' ),
			],
			'anthropic' => [
				'label' => __( 'Claude, with an Anthropic API key', 'meraf-automated-blogger' ),
				'help'  => __( 'For a website without a Claude plan: your website writes by itself with Claude through Anthropic’s API and Settings → Connectors. Anthropic bills your API account for what each article uses.', 'meraf-automated-blogger' ),
			],
		];
	}

	/**
	 * What the provider's tab needs to know about it: its plugin from
	 * WordPress.org, where its keys are made, its prices, terms and privacy
	 * policy. The keys' pages are the ones WordPress's own Settings →
	 * Connectors links to (wp-includes/connectors.php, 7.1.5).
	 *
	 * @param string $id An API choice.
	 * @return array{company: string, plugin: string, plugin_name: string, keys_url: string, pricing_url: string, terms_url: string, privacy_url: string}
	 */
	public static function info( string $id ): array {
		$all = [
			'openai'    => [
				'company'     => 'OpenAI',
				'plugin'      => 'ai-provider-for-openai',
				'plugin_name' => 'AI Provider for OpenAI',
				'keys_url'    => 'https://platform.openai.com/api-keys',
				'pricing_url' => 'https://openai.com/api/pricing/',
				'terms_url'   => 'https://openai.com/policies/terms-of-use',
				'privacy_url' => 'https://openai.com/policies/privacy-policy',
			],
			'google'    => [
				'company'     => 'Google',
				'plugin'      => 'ai-provider-for-google',
				'plugin_name' => 'AI Provider for Google',
				'keys_url'    => 'https://aistudio.google.com/api-keys',
				'pricing_url' => 'https://ai.google.dev/pricing',
				'terms_url'   => 'https://ai.google.dev/gemini-api/terms',
				'privacy_url' => 'https://policies.google.com/privacy',
			],
			'anthropic' => [
				'company'     => 'Anthropic',
				'plugin'      => 'ai-provider-for-anthropic',
				'plugin_name' => 'AI Provider for Anthropic',
				'keys_url'    => 'https://platform.claude.com/settings/keys',
				'pricing_url' => 'https://claude.com/pricing',
				'terms_url'   => 'https://www.anthropic.com/legal/commercial-terms',
				'privacy_url' => 'https://www.anthropic.com/legal/privacy',
			],
		];

		return $all[ $id ] ?? $all['openai'];
	}

	/**
	 * Whether the provider's plugin is installed and active: "active" (the
	 * AI Client knows the provider), "installed" or "missing".
	 *
	 * @param string $id An API choice.
	 */
	public static function plugin_state( string $id ): string {
		if ( self::registered( $id ) ) {
			return 'active';
		}

		return '' !== self::plugin_file( $id ) ? 'installed' : 'missing';
	}

	/**
	 * Whether the AI Client knows the provider (its plugin is active).
	 *
	 * @param string $id An API choice.
	 */
	public static function registered( string $id ): bool {
		if ( ! class_exists( AiClient::class ) ) {
			return false;
		}
		try {
			return AiClient::defaultRegistry()->hasProvider( $id );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Whether the provider has its key in Settings → Connectors.
	 *
	 * @param string $id An API choice.
	 */
	public static function configured( string $id ): bool {
		if ( ! self::registered( $id ) ) {
			return false;
		}
		try {
			return AiClient::defaultRegistry()->isProviderConfigured( $id );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * The provider plugin's file, if it's installed ("" if not).
	 *
	 * @param string $id An API choice.
	 */
	public static function plugin_file( string $id ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$slug = self::info( $id )['plugin'];
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( str_starts_with( (string) $file, $slug . '/' ) ) {
				return (string) $file;
			}
		}

		return '';
	}

	/**
	 * Where the provider's plugin is installed or activated from, for a user
	 * who may; "" otherwise.
	 *
	 * @param string $id An API choice.
	 */
	public static function plugin_action_url( string $id ): string {
		$state = self::plugin_state( $id );
		if ( 'missing' === $state && current_user_can( 'install_plugins' ) ) {
			$slug = self::info( $id )['plugin'];
			return wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . $slug ), 'install-plugin_' . $slug );
		}
		if ( 'installed' === $state && current_user_can( 'activate_plugins' ) ) {
			$file = self::plugin_file( $id );
			return wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
		}

		return '';
	}

	/**
	 * WordPress's Settings → Connectors screen.
	 */
	public static function connectors_url(): string {
		return admin_url( 'options-connectors.php' );
	}
}

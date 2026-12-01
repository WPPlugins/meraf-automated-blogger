<?php
/**
 * The plugin's own MCP server, made by WordPress's MCP Adapter.
 *
 * It offers only this plugin's abilities, never through the Adapter's
 * default server (each ability says `mcp.public` false), so a connection
 * opens nothing else on the website. Its transport permission is
 * MERAF_Blogger_Auth::mcp_permission(): this plugin's tokens or an
 * Application Password, and the plugin's capability.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the MCP server.
 */
final class MERAF_Blogger_MCP {

	/**
	 * The server's id within the Adapter.
	 */
	public const SERVER_ID = 'meraf-automated-blogger';

	/**
	 * The most tool calls one connection makes in an hour. A run uses about
	 * fifteen per article; this stops a loop, never a run.
	 */
	public const CALLS_PER_HOUR = 300;

	/**
	 * Hooks the Adapter.
	 */
	public static function init(): void {
		add_action( 'mcp_adapter_init', [ self::class, 'create_server' ] );
		add_filter( 'mcp_adapter_tool_name', [ self::class, 'tool_name' ], 10, 2 );
		add_filter( 'mcp_adapter_pre_tool_call', [ self::class, 'limit_calls' ], 10, 4 );
	}

	/**
	 * Creates the server, on mcp_adapter_init.
	 *
	 * @param object $adapter The Adapter.
	 */
	public static function create_server( $adapter ): void {
		if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) || ! class_exists( '\WP\MCP\Transport\HttpTransport' ) ) {
			return;
		}

		$result = $adapter->create_server(
			self::SERVER_ID,
			MERAF_Blogger::REST_NAMESPACE,
			'mcp',
			'MERAF Automated Blogger',
			self::instructions(),
			MERAF_BLOGGER_VERSION,
			[ \WP\MCP\Transport\HttpTransport::class ],
			null,
			null,
			MERAF_Blogger_Abilities::names(),
			[],
			self::prompts(),
			[ MERAF_Blogger_Auth::class, 'mcp_permission' ]
		);

		if ( is_wp_error( $result ) ) {
			MERAF_Blogger_Log::add( 'mcp_server_error', [ 'message' => $result->get_error_message() ] );
		}
	}

	/**
	 * Gives the plugin's tools their short names: `get-brief`, not
	 * `meraf-automated-blogger-get-brief`. Claude shows a connector's tools
	 * under the connector's name already.
	 *
	 * @param string $name    The name the Adapter made.
	 * @param mixed  $ability The ability.
	 */
	public static function tool_name( $name, $ability ) {
		if ( $ability instanceof WP_Ability && str_starts_with( $ability->get_name(), MERAF_Blogger::ABILITY_NAMESPACE . '/' ) ) {
			return substr( $ability->get_name(), strlen( MERAF_Blogger::ABILITY_NAMESPACE ) + 1 );
		}

		return $name;
	}

	/**
	 * Limits tool calls per connection, on this server only. A refusal is a
	 * tool error Claude reads, not an HTTP error that would sign it out.
	 *
	 * @param array<string, mixed>|WP_Error $args      The tool's arguments.
	 * @param string                        $tool_name The tool.
	 * @param mixed                         $tool      The tool object.
	 * @param mixed                         $server    The MCP server.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function limit_calls( $args, $tool_name, $tool, $server ) {
		unset( $tool_name, $tool );
		if ( is_wp_error( $args ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || self::SERVER_ID !== $server->get_server_id() ) {
			return $args;
		}

		if ( ! MERAF_Blogger_Throttle::take( 'mcp-call', self::CALLS_PER_HOUR, HOUR_IN_SECONDS, MERAF_Blogger_Auth::connection_key() ) ) {
			MERAF_Blogger_Log::add( 'calls_limited', [], 0, MERAF_Blogger_Auth::grant_key() );
			return new WP_Error( 'meraf_blogger_too_many_calls', 'This connection has made too many calls in the last hour. Stop the run now; the next run continues.' );
		}

		return $args;
	}

	/**
	 * The server's prompts: "Write the scheduled posts", for a run started
	 * by hand in a chat.
	 *
	 * @return list<object>
	 */
	private static function prompts(): array {
		if ( ! class_exists( '\WP\MCP\Domain\Prompts\McpPrompt' ) || ! method_exists( '\WP\MCP\Domain\Prompts\McpPrompt', 'fromArray' ) ) {
			return [];
		}

		$prompt = \WP\MCP\Domain\Prompts\McpPrompt::fromArray(
			[
				'name'        => 'write-scheduled-posts',
				'title'       => 'Write the scheduled posts',
				'description' => 'Writes the articles the website\'s plans have due, as its scheduled task does.',
				'handler'     => static fn() => [
					'messages' => [
						[
							'role'    => 'user',
							'content' => [
								'type' => 'text',
								'text' => MERAF_Blogger_Guide::task_prompt(),
							],
						],
					],
				],
				'permission'  => [ MERAF_Blogger_Abilities::class, 'can_write' ],
			]
		);

		return is_wp_error( $prompt ) ? [] : [ $prompt ];
	}

	/**
	 * What Claude reads when it connects (the MCP `instructions`): how to
	 * work with this server. Written for Claude, so in English; the brief
	 * says which language each article is in.
	 */
	private static function instructions(): string {
		return sprintf(
			'This server belongs to the WordPress website "%1$s" (%2$s). Through it you research, write and schedule that website\'s blog posts, for the people who run it. '
			. 'Always call get-brief first and follow it exactly: it describes the website, its readers, its voice, the rules every article follows and the publishing slots that are open. '
			. 'For each slot: choose a focus keyword, check it with search-site, reserve it with reserve-slot, research it on the web, write, and submit-post; fix problems with revise-post; skip-slot when a slot can\'t be filled well. '
			. 'Never invent people, quotes, reviews, statistics or experiences, and never claim anything about the website the brief doesn\'t state. '
			. 'Write as the website\'s own team, under the author the brief names. '
			. 'When asked to learn the website\'s voice and readers, use get-site-samples, research the readers on the web, then save-voice-guide and save-audience-profile: the owner accepts them on the website.',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			home_url( '/' )
		);
	}
}

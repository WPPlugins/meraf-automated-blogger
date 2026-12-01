<?php
/**
 * The Connect Claude tab: the checks, the eight setup steps, other apps,
 * troubleshooting, and the connections with Disconnect.
 *
 * The words that name Claude's own screens are in MERAF_Blogger_Guide.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Connect Claude tab.
 */
final class MERAF_Blogger_Admin_Connect {

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_disconnect', [ self::class, 'disconnect' ] );
		add_action( 'admin_post_meraf_blogger_recheck', [ self::class, 'recheck' ] );
	}

	/**
	 * Ends a connection.
	 */
	public static function disconnect(): void {
		check_admin_referer( 'meraf_blogger_disconnect' );
		if ( ! current_user_can( MERAF_Blogger::capability() ) ) {
			wp_die( esc_html__( 'Only an administrator can end a connection.', 'meraf-automated-blogger' ), 403 );
		}

		$grant_key = MERAF_Blogger::alnum( isset( $_POST['grant'] ) ? sanitize_text_field( wp_unslash( $_POST['grant'] ) ) : '' );
		if ( '' !== $grant_key ) {
			MERAF_Blogger_Tokens::revoke_grant( $grant_key, 'disconnected_by_admin' );
		}

		MERAF_Blogger_Admin::back( 'connect', 'disconnected', 'mb-connections' );
	}

	/**
	 * Runs the reachability check again.
	 */
	public static function recheck(): void {
		check_admin_referer( 'meraf_blogger_recheck' );
		MERAF_Blogger_Admin::require_capability();

		delete_transient( 'meraf_blogger_reach' );
		wp_safe_redirect( MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) );
		exit;
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		$name   = MERAF_Blogger_Guide::connector_name();
		$checks = self::checks();
		$ready  = ! in_array( false, array_column( $checks, 'ok' ), true );
		$advice = MERAF_Blogger_Guide::recommendation();
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Before you start', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'These are checked here on the website. They can’t prove Claude reaches it from outside: step 4 is the real test.', 'meraf-automated-blogger' ); ?></p>
			<ul class="mb-checks">
				<?php foreach ( $checks as $check ) : ?>
					<li class="<?php echo $check['ok'] ? 'mb-ok' : 'mb-bad'; ?>">
						<span class="dashicons <?php echo $check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo $check['ok'] ? esc_html__( 'Done:', 'meraf-automated-blogger' ) : esc_html__( 'To fix:', 'meraf-automated-blogger' ); ?></span>
						<strong><?php echo esc_html( $check['label'] ); ?></strong>
						<?php if ( ! $check['ok'] ) : ?>
							<br><span class="mb-fix"><?php echo esc_html( $check['fix'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_recheck' );
			printf( '<p class="description">%s</p>', esc_html__( 'Changed something? Run the checks again.', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::close_form( __( 'Check again', 'meraf-automated-blogger' ), 'button' );
			?>
		</div>

		<div class="mb-card">
			<h2><?php esc_html_e( 'Connect Claude', 'meraf-automated-blogger' ); ?></h2>
			<?php if ( ! $ready ) : ?>
				<div class="mb-warning"><p><?php esc_html_e( 'Fix what’s marked above first: Claude won’t be able to connect until then.', 'meraf-automated-blogger' ); ?></p></div>
			<?php endif; ?>

			<ol class="mb-steps">
				<li id="mb-step-address">
					<h3><?php esc_html_e( 'Copy your website’s MCP server address', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'This is the address Claude connects to. Paste it exactly as it is.', 'meraf-automated-blogger' ); ?></p>
					<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-server-url', MERAF_Blogger::mcp_url() ); ?>
				</li>
				<li id="mb-step-add">
					<h3><?php esc_html_e( 'Add it to Claude', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'Custom connectors come with every Claude plan; Free allows one. The button opens Claude’s connectors in a new tab. There:', 'meraf-automated-blogger' ); ?></p>
					<ol class="mb-substeps">
						<li><?php esc_html_e( 'Select Add, then Add custom connector.', 'meraf-automated-blogger' ); ?></li>
						<li>
							<?php
							/* translators: %s: suggested connector name, e.g. "QRSVP Blogger" */
							echo esc_html( sprintf( __( 'Name it, for example “%s”, paste the address and select Continue.', 'meraf-automated-blogger' ), $name ) );
							?>
						</li>
						<li><?php esc_html_e( 'Keep the options Claude marks Detected: Sign in now, and Use Claude’s published identity.', 'meraf-automated-blogger' ); ?></li>
						<li><?php esc_html_e( 'Select Add, then Connect.', 'meraf-automated-blogger' ); ?></li>
					</ol>
					<p><?php MERAF_Blogger_Admin_UI::external_link( MERAF_Blogger_Guide::CONNECTORS_URL, __( 'Open Claude’s connectors', 'meraf-automated-blogger' ), 'button button-primary' ); ?></p>
				</li>
				<li id="mb-step-approve">
					<h3><?php esc_html_e( 'Approve it on this website', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'Claude opens this website’s approval page. Sign in as an administrator if asked, read what the connection may and may not do, and select Allow. You’re sent back to Claude.', 'meraf-automated-blogger' ); ?></p>
				</li>
				<li id="mb-step-try">
					<h3><?php esc_html_e( 'Try it', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'In a new chat in Claude, send this. Claude answers with what it would write next, or what’s left to set up.', 'meraf-automated-blogger' ); ?></p>
					<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-test-prompt', MERAF_Blogger_Guide::test_prompt() ); ?>
				</li>
				<li id="mb-step-learn">
					<h3><?php esc_html_e( 'Teach it your voice and readers', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'Send this in a chat. Claude reads your website, researches your readers on the web and proposes a voice guide and reader groups. Then open the Writing tab, read both, change what you like and accept them: they shape every article.', 'meraf-automated-blogger' ); ?></p>
					<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-learn-prompt', MERAF_Blogger_Guide::learn_prompt(), true ); ?>
					<p><a class="button" href="<?php echo esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ) . '#mb-voice' ); ?>"><?php esc_html_e( 'Open the voice guide', 'meraf-automated-blogger' ); ?></a></p>
				</li>
				<li id="mb-step-allow">
					<h3><?php esc_html_e( 'Let the writing tools run unattended', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'A scheduled run has nobody to select Allow, so the connector’s tools must be allowed ahead. They can only do what the approval page listed.', 'meraf-automated-blogger' ); ?></p>
					<ol class="mb-substeps">
						<li>
							<?php
							/* translators: %s: the connector's name */
							echo esc_html( sprintf( __( 'In Claude, open Customize → Connectors and select “%s”.', 'meraf-automated-blogger' ), $name ) );
							?>
						</li>
						<li><?php esc_html_e( 'Set each of its tools to Always allow.', 'meraf-automated-blogger' ); ?></li>
					</ol>
					<p class="description"><?php esc_html_e( 'On a Team or Enterprise plan, an owner may require approval for tools that write; ask them to allow these.', 'meraf-automated-blogger' ); ?></p>
				</li>
				<li id="mb-step-task">
					<h3><?php esc_html_e( 'Make it automatic', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'A scheduled task in Claude runs the writing for you, in Anthropic’s cloud, even while your computer is off. It uses your Claude plan’s allowance like a chat. The prompt never needs changing: your settings here reach Claude with every run.', 'meraf-automated-blogger' ); ?></p>
					<ol class="mb-substeps">
						<li><?php esc_html_e( 'In Claude, select Scheduled in the sidebar, then New task, then Set up manually.', 'meraf-automated-blogger' ); ?></li>
						<li><?php esc_html_e( 'Name it, and paste this prompt:', 'meraf-automated-blogger' ); ?></li>
					</ol>
					<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-task-prompt', MERAF_Blogger_Guide::task_prompt(), true ); ?>
					<ol class="mb-substeps" start="3">
						<li><?php esc_html_e( 'Approval mode: Auto. Your tools are already allowed (step 6); Auto checks everything else.', 'meraf-automated-blogger' ); ?></li>
						<li>
							<?php
							/* translators: %s: the recommended frequency, e.g. "Daily, at 05:00…" */
							echo esc_html( sprintf( __( 'Frequency: %s', 'meraf-automated-blogger' ), $advice['advice'] ) );
							?>
						</li>
						<li><?php esc_html_e( 'Select Save. Then run it once now to see it work.', 'meraf-automated-blogger' ); ?></li>
					</ol>
					<p><?php MERAF_Blogger_Admin_UI::external_link( MERAF_Blogger_Guide::CLAUDE_URL, __( 'Open Claude', 'meraf-automated-blogger' ), 'button button-primary' ); ?></p>
				</li>
				<li id="mb-step-watch">
					<h3><?php esc_html_e( 'Watch the first run', 'meraf-automated-blogger' ); ?></h3>
					<p><?php esc_html_e( 'The Dashboard shows each slot filled, waiting or skipped, and the Activity tab every call Claude made. Your review mode decides whether an article goes live by itself or waits for you.', 'meraf-automated-blogger' ); ?></p>
					<p><a class="button" href="<?php echo esc_url( MERAF_Blogger::screen_url() ); ?>"><?php esc_html_e( 'Open the Dashboard', 'meraf-automated-blogger' ); ?></a></p>
				</li>
			</ol>

			<p class="description">
				<?php
				/* translators: %s: a date */
				echo esc_html( sprintf( __( 'These steps were checked against Claude’s screens on %s. If they have changed since, Anthropic’s own guides show them:', 'meraf-automated-blogger' ), wp_date( (string) get_option( 'date_format' ), (int) strtotime( MERAF_Blogger_Guide::CHECKED . ' 12:00 UTC' ) ) ) );
				?>
				<?php MERAF_Blogger_Admin_UI::external_link( MERAF_Blogger_Guide::HELP_CONNECTORS, __( 'custom connectors', 'meraf-automated-blogger' ) ); ?>,
				<?php MERAF_Blogger_Admin_UI::external_link( MERAF_Blogger_Guide::HELP_PERMISSIONS, __( 'tool permissions', 'meraf-automated-blogger' ) ); ?>,
				<?php MERAF_Blogger_Admin_UI::external_link( MERAF_Blogger_Guide::HELP_SCHEDULED, __( 'scheduled tasks', 'meraf-automated-blogger' ) ); ?>.
			</p>
		</div>

		<?php self::print_other_apps( $name ); ?>
		<?php self::print_troubleshooting(); ?>
		<?php self::print_connections(); ?>
		<?php
	}

	/**
	 * Claude Code and other MCP clients.
	 *
	 * @param string $name The connector's suggested name.
	 */
	private static function print_other_apps( string $name ): void {
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Claude Code and other apps', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'In Claude Code, add the server in a terminal, then type /mcp to sign in through the same approval page, and /schedule for a scheduled task:', 'meraf-automated-blogger' ); ?></p>
			<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-claude-code', sprintf( 'claude mcp add --transport http "%s" %s', $name, MERAF_Blogger::mcp_url() ) ); ?>
			<p><?php esc_html_e( 'Any app that speaks MCP and signs in with OAuth 2.1 (PKCE) can connect the same way. It finds the sign-in from the server’s first answer; these are the documents it reads:', 'meraf-automated-blogger' ); ?></p>
			<ul class="mb-list">
				<li><?php esc_html_e( 'Protected resource:', 'meraf-automated-blogger' ); ?> <code><?php echo esc_html( MERAF_Blogger::resource_metadata_url() ); ?></code></li>
				<li><?php esc_html_e( 'Authorization server:', 'meraf-automated-blogger' ); ?> <code><?php echo esc_html( rest_url( MERAF_Blogger::REST_NAMESPACE . '/oauth/metadata' ) ); ?></code></li>
			</ul>
			<?php if ( MERAF_Blogger_Settings::get( 'only_claude' ) ) : ?>
				<p class="description"><?php esc_html_e( 'Settings → Only Claude may connect is on, so other apps are refused.', 'meraf-automated-blogger' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What usually goes wrong, and what to do.
	 */
	private static function print_troubleshooting(): void {
		$rows = [
			[ __( '“Couldn’t reach the MCP server”', 'meraf-automated-blogger' ), __( 'A firewall, security plugin or Cloudflare blocks Claude’s addresses (160.79.104.0/21); a page cache answers /wp-json/; or the host answers /.well-known/ itself. Allow /wp-json/meraf-automated-blogger/ and /.well-known/oauth- for those addresses.', 'meraf-automated-blogger' ) ],
			[ __( '“Authorization failed”', 'meraf-automated-blogger' ), __( 'You weren’t signed in as an administrator, or something blocked the approval page. Remove the connector in Claude and add it again.', 'meraf-automated-blogger' ) ],
			[ __( 'The task ran and nothing was scheduled', 'meraf-automated-blogger' ), __( 'The Activity tab shows each call and its answer: often no plan is on, or nothing is due yet.', 'meraf-automated-blogger' ) ],
			[ __( 'Claude stopped at a usage limit', 'meraf-automated-blogger' ), __( 'Lower Most articles per run (Settings), or run the task at a quieter hour.', 'meraf-automated-blogger' ) ],
			[ __( 'Articles went live late, or warnings came late', 'meraf-automated-blogger' ), __( 'WordPress’s scheduler runs only when someone visits, and a page cache answers most visits. Ask your host for a cron job that calls wp-cron.php every five minutes.', 'meraf-automated-blogger' ) ],
		];
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Troubleshooting', 'meraf-automated-blogger' ); ?></h2>
			<dl class="mb-trouble">
				<?php foreach ( $rows as $row ) : ?>
					<dt><?php echo esc_html( $row[0] ); ?></dt>
					<dd><?php echo esc_html( $row[1] ); ?></dd>
				<?php endforeach; ?>
			</dl>
		</div>
		<?php
	}

	/**
	 * The live connections, each with Disconnect.
	 */
	private static function print_connections(): void {
		$grants = MERAF_Blogger_Tokens::grants();
		?>
		<div class="mb-card" id="mb-connections">
			<h2><?php esc_html_e( 'Connections', 'meraf-automated-blogger' ); ?></h2>
			<?php if ( [] === $grants ) : ?>
				<p><?php esc_html_e( 'No app is connected.', 'meraf-automated-blogger' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Each is an app someone approved. Disconnect ends it at once: the app can’t reach this website again until someone approves it again. Remove the connector in the app too.', 'meraf-automated-blogger' ); ?></p>
				<ul class="mb-connections">
					<?php foreach ( $grants as $grant ) : ?>
						<?php
						$approver = get_userdata( (int) $grant['user_id'] );
						$used     = null !== $grant['last_used_at'] ? MERAF_Blogger_Admin_UI::local_time( (string) $grant['last_used_at'] ) : __( 'not yet', 'meraf-automated-blogger' );
						?>
						<li class="mb-connection">
							<div class="mb-connection-text">
								<strong><?php echo esc_html( (string) $grant['client_name'] ); ?></strong><br>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: who approved, 2: when, 3: when last used, 4: where the app returns to */
										__( 'Approved by %1$s on %2$s. Last used: %3$s. Returns to %4$s.', 'meraf-automated-blogger' ),
										$approver ? $approver->display_name : __( 'a deleted user', 'meraf-automated-blogger' ),
										MERAF_Blogger_Admin_UI::local_time( (string) $grant['created_at'] ),
										$used,
										(string) $grant['redirect_host']
									)
								);
								?>
							</div>
							<?php
							MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_disconnect', [ 'grant' => (string) $grant['grant_key'] ] );
							MERAF_Blogger_Admin_UI::close_form( __( 'Disconnect', 'meraf-automated-blogger' ), 'button' );
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What the website can check itself before Claude connects.
	 *
	 * @return list<array{ok: bool, label: string, fix: string}>
	 */
	private static function checks(): array {
		$ran = (int) get_option( 'meraf_blogger_watch_ran', 0 );

		return [
			[
				'ok'    => function_exists( 'wp_register_ability' ),
				'label' => __( 'WordPress 6.9 or later', 'meraf-automated-blogger' ),
				'fix'   => __( 'Update WordPress under Dashboard → Updates.', 'meraf-automated-blogger' ),
			],
			[
				'ok'    => class_exists( '\WP\MCP\Core\McpAdapter' ),
				'label' => __( 'The MCP Adapter plugin is active', 'meraf-automated-blogger' ),
				'fix'   => __( 'Install and activate “MCP Adapter” under Plugins → Add New. It’s WordPress.org’s own plugin, and the one that speaks MCP.', 'meraf-automated-blogger' ),
			],
			[
				'ok'    => str_starts_with( MERAF_Blogger::mcp_url(), 'https://' ),
				'label' => __( 'The website uses HTTPS', 'meraf-automated-blogger' ),
				'fix'   => __( 'Claude connects only over HTTPS. Ask your host for a certificate, then change both addresses under Settings → General to https://.', 'meraf-automated-blogger' ),
			],
			[
				'ok'    => '' !== (string) get_option( 'permalink_structure' ),
				'label' => __( 'Pretty permalinks are on', 'meraf-automated-blogger' ),
				'fix'   => __( 'Under Settings → Permalinks, choose any structure except Plain.', 'meraf-automated-blogger' ),
			],
			[
				'ok'    => [] === MERAF_Blogger_Installer::missing_tables(),
				'label' => __( 'The plugin’s database tables exist', 'meraf-automated-blogger' ),
				'fix'   => __( 'Deactivate and activate the plugin. If this stays, ask your host whether the database user may create tables.', 'meraf-automated-blogger' ),
			],
			[
				'ok'    => self::reachable(),
				'label' => __( 'The sign-in documents answer visitors who aren’t signed in', 'meraf-automated-blogger' ),
				'fix'   => __( 'Something blocks this website’s REST API (/wp-json/) for visitors: often a security plugin or a firewall rule. Allow addresses starting with /wp-json/meraf-automated-blogger/.', 'meraf-automated-blogger' ),
			],
			[
				'ok'    => 0 === $ran || $ran > time() - 2 * HOUR_IN_SECONDS,
				'label' => __( 'WordPress’s scheduler (WP-Cron) runs', 'meraf-automated-blogger' ),
				'fix'   => __( 'It hasn’t run in two hours, so articles may go live late. Ask your host for a cron job that calls wp-cron.php every five minutes.', 'meraf-automated-blogger' ),
			],
		];
	}

	/**
	 * Whether the protected-resource document answers over the website's own
	 * address. Remembered for an hour when it does, five minutes when not.
	 */
	private static function reachable(): bool {
		$cached = get_transient( 'meraf_blogger_reach' );
		if ( is_array( $cached ) ) {
			return (bool) $cached['ok'];
		}

		$response = wp_remote_get(
			MERAF_Blogger::resource_metadata_url(),
			[
				'timeout' => 10,
				'headers' => [ 'Accept' => 'application/json' ],
			]
		);
		$data = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$ok   = is_array( $data ) && ( $data['resource'] ?? '' ) === MERAF_Blogger::mcp_url();

		set_transient( 'meraf_blogger_reach', [ 'ok' => $ok ], $ok ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );

		return $ok;
	}
}

<?php
/**
 * The tab after Skills when the website writes by itself (1.5.0): "Connect
 * OpenAI", "Connect Gemini" or "Connect Anthropic", as Settings chose. Its
 * checks, the setup in steps (each with the button that does it), the
 * model, a test of the connection, what the writer is doing, what it costs
 * and what is sent. Claude's own tab is MERAF_Blogger_Admin_Connect.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The provider's tab.
 */
final class MERAF_Blogger_Admin_Provider {

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_ai_test', [ self::class, 'test' ] );
		add_action( 'admin_post_meraf_blogger_write_now', [ self::class, 'write_now' ] );
		add_action( 'admin_post_meraf_blogger_write_stop', [ self::class, 'write_stop' ] );
	}

	/**
	 * "Test the connection": one short request, its answer on the page.
	 */
	public static function test(): void {
		check_admin_referer( 'meraf_blogger_ai_test' );
		MERAF_Blogger_Admin::require_capability();

		$result = MERAF_Blogger_AI::test();
		if ( is_wp_error( $result ) ) {
			MERAF_Blogger_Log::add( 'ai_test_failed', [ 'message' => mb_substr( $result->get_error_message(), 0, 300 ) ] );
			self::say( $result->get_error_message() );
			MERAF_Blogger_Admin::back( 'connect', 'ai_test_failed', 'mb-ai-test' );
		}

		MERAF_Blogger_Log::add(
			'ai_tested',
			[
				'model'   => $result['name'],
				'seconds' => $result['seconds'],
			]
		);
		self::say(
			sprintf(
				/* translators: 1: an AI provider and model, such as "OpenAI: GPT-5", 2: seconds */
				__( 'It works: %1$s answered in %2$d seconds.', 'meraf-automated-blogger' ),
				$result['name'],
				$result['seconds']
			)
		);
		MERAF_Blogger_Admin::back( 'connect', 'ai_tested', 'mb-ai-test' );
	}

	/**
	 * "Write the next article now".
	 */
	public static function write_now(): void {
		check_admin_referer( 'meraf_blogger_write_now' );
		MERAF_Blogger_Admin::require_capability();

		// The writer runs in WP-Cron, where Site Kit answers nobody: it uses
		// what is read here, for the owner.
		MERAF_Blogger_Search_Console::refresh();
		$why = MERAF_Blogger_Writer::start_now();
		if ( '' === $why ) {
			MERAF_Blogger_Admin::back( 'connect', 'write_asked', 'mb-ai-status' );
		}

		$messages = [
			'claude'   => __( 'Nothing was asked: Claude, in your Claude account, writes your articles (Settings).', 'meraf-automated-blogger' ),
			/* translators: %s: an AI's name, such as OpenAI */
			'no_model' => sprintf( __( 'Nothing was asked: %s isn’t set up yet. Follow the steps on this tab first.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
			'limit'    => __( 'Nothing was asked: this month’s limit of articles is reached. Raise it below, or wait for the 1st.', 'meraf-automated-blogger' ),
		];
		self::say( $messages[ $why ] ?? '' );
		MERAF_Blogger_Admin::back( 'connect', 'write_refused', 'mb-ai-status' );
	}

	/**
	 * "Stop" beside the article being written.
	 */
	public static function write_stop(): void {
		check_admin_referer( 'meraf_blogger_write_stop' );
		MERAF_Blogger_Admin::require_capability();

		MERAF_Blogger_Admin::back( 'connect', MERAF_Blogger_Writer::stop() ? 'write_stopped' : 'write_busy', 'mb-ai-status' );
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		$id     = MERAF_Blogger_Providers::current();
		$name   = MERAF_Blogger_Providers::name();
		$info   = MERAF_Blogger_Providers::info( $id );
		$checks = self::checks( $id );
		$ready  = ! in_array( false, array_column( $checks, 'ok' ), true );
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Before you start', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: an AI's name, such as OpenAI, 2: a company, such as Google */
						__( 'Your website writes its articles by itself with %1$s, through WordPress’s own Settings → Connectors and your API key, which %2$s bills for what it uses. These are checked here on the website:', 'meraf-automated-blogger' ),
						$name,
						$info['company']
					)
				);
				?>
			</p>
			<ul class="mb-checks">
				<?php foreach ( $checks as $check ) : ?>
					<li class="<?php echo $check['ok'] ? 'mb-ok' : 'mb-bad'; ?>">
						<span class="dashicons <?php echo $check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo $check['ok'] ? esc_html__( 'Done:', 'meraf-automated-blogger' ) : esc_html__( 'To fix:', 'meraf-automated-blogger' ); ?></span>
						<strong><?php echo esc_html( $check['label'] ); ?></strong>
						<?php if ( ! $check['ok'] ) : ?>
							<br><span class="mb-fix"><?php echo esc_html( $check['fix'] ); ?></span>
							<?php if ( '' !== $check['url'] ) : ?>
								<br><a class="button" href="<?php echo esc_url( $check['url'] ); ?>"><?php echo esc_html( $check['button'] ); ?></a>
							<?php endif; ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! $ready ) : ?>
				<p class="description">
					<?php
					/* translators: %s: an AI's name, such as OpenAI */
					echo esc_html( sprintf( __( 'Until these are done, nothing is sent to %s and no article is written.', 'meraf-automated-blogger' ), $name ) );
					?>
				</p>
			<?php endif; ?>
		</div>

		<?php self::print_steps( $id, $name, $info ); ?>
		<?php self::print_status( $name ); ?>
		<?php self::print_costs( $id, $name, $info ); ?>
		<?php self::print_claude_connections(); ?>
		<?php
	}

	/**
	 * The setup, in steps.
	 *
	 * @param string                $id   The provider.
	 * @param string                $name Its writer's name.
	 * @param array<string, string> $info What the tab knows about it.
	 */
	private static function print_steps( string $id, string $name, array $info ): void {
		$state  = MERAF_Blogger_Providers::plugin_state( $id );
		$action = MERAF_Blogger_Providers::plugin_action_url( $id );
		$models = MERAF_Blogger_AI::models( $id );
		$using  = MERAF_Blogger_AI::resolve();
		$chosen = (string) MERAF_Blogger_Settings::get( 'ai_model' );
		$month  = MERAF_Blogger_AI::month();
		$limit  = (int) MERAF_Blogger_Settings::get( 'ai_month_limit' );
		?>
		<div class="mb-card">
			<h2>
				<?php
				/* translators: %s: an AI's name, such as OpenAI */
				echo esc_html( sprintf( __( 'Set up %s', 'meraf-automated-blogger' ), $name ) );
				?>
			</h2>
			<ol class="mb-steps">
				<li id="mb-ai-plugin">
					<h3>
						<?php
						/* translators: %s: a plugin's name, such as "AI Provider for OpenAI" */
						echo esc_html( sprintf( __( 'Install %s', 'meraf-automated-blogger' ), $info['plugin_name'] ) );
						?>
					</h3>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: a plugin's name, 2: a company */
								__( '%1$s is WordPress.org’s own plugin that lets WordPress talk to %2$s. It adds %2$s to Settings → Connectors.', 'meraf-automated-blogger' ),
								$info['plugin_name'],
								$info['company']
							)
						);
						?>
					</p>
					<?php if ( 'active' === $state ) : ?>
						<p class="mb-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Installed and active.', 'meraf-automated-blogger' ); ?></p>
					<?php elseif ( '' !== $action ) : ?>
						<p><a class="button button-primary" href="<?php echo esc_url( $action ); ?>"><?php echo 'installed' === $state ? esc_html__( 'Activate it', 'meraf-automated-blogger' ) : esc_html__( 'Install it now', 'meraf-automated-blogger' ); ?></a></p>
						<?php if ( 'missing' === $state ) : ?>
							<p class="description"><?php esc_html_e( 'After installing, WordPress offers to activate it: do, then come back to this tab.', 'meraf-automated-blogger' ); ?></p>
						<?php endif; ?>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Ask an administrator who may install plugins to install and activate it.', 'meraf-automated-blogger' ); ?></p>
					<?php endif; ?>
				</li>
				<li id="mb-ai-key">
					<h3>
						<?php
						/* translators: %s: a company, such as OpenAI */
						echo esc_html( sprintf( __( 'Make an API key at %s', 'meraf-automated-blogger' ), $info['company'] ) );
						?>
					</h3>
					<p><?php echo esc_html( self::key_help( $id ) ); ?></p>
					<p><?php MERAF_Blogger_Admin_UI::external_link( $info['keys_url'], __( 'Make a key', 'meraf-automated-blogger' ), 'button' ); ?></p>
				</li>
				<li id="mb-ai-connector">
					<h3><?php esc_html_e( 'Paste it in Settings → Connectors', 'meraf-automated-blogger' ); ?></h3>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: a company, such as OpenAI */
								__( 'Open Settings → Connectors, find %s and paste the key. WordPress keeps it; this plugin never sees it. A key can also come from wp-config.php or the server, as that screen explains.', 'meraf-automated-blogger' ),
								$info['company']
							)
						);
						?>
					</p>
					<?php if ( MERAF_Blogger_Providers::configured( $id ) ) : ?>
						<p class="mb-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'A key is set.', 'meraf-automated-blogger' ); ?></p>
					<?php endif; ?>
					<p><a class="button<?php echo MERAF_Blogger_Providers::configured( $id ) ? '' : ' button-primary'; ?>" href="<?php echo esc_url( MERAF_Blogger_Providers::connectors_url() ); ?>"><?php esc_html_e( 'Open Settings → Connectors', 'meraf-automated-blogger' ); ?></a></p>
				</li>
				<li id="mb-ai-model">
					<h3><?php esc_html_e( 'Choose the model, and a monthly limit', 'meraf-automated-blogger' ); ?></h3>
					<?php if ( null !== $using ) : ?>
						<p>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: an AI provider and model, such as "OpenAI: GPT-5" */
									__( 'Articles and proposals are written with %s.', 'meraf-automated-blogger' ),
									$using['name']
								)
							);
							?>
						</p>
					<?php else : ?>
						<p><?php esc_html_e( 'The models appear here once the key is set: only those that can search the web and answer in the form the website reads.', 'meraf-automated-blogger' ); ?></p>
					<?php endif; ?>
					<?php
					$choices = [ '' => __( 'Your provider’s first model that writes', 'meraf-automated-blogger' ) ] + $models;
					if ( '' !== $chosen && ! isset( $choices[ $chosen ] ) ) {
						/* translators: %s: a model the provider no longer offers */
						$choices[ $chosen ] = sprintf( __( '%s (not offered now: your provider’s first model is used)', 'meraf-automated-blogger' ), $chosen );
					}
					MERAF_Blogger_Admin_UI::open_form(
						'meraf_blogger_save',
						[
							'section' => 'ai_setup',
							'tab'     => 'connect',
							'anchor'  => 'mb-ai-model',
						]
					);
					MERAF_Blogger_Admin_UI::table_open();
					MERAF_Blogger_Admin_UI::select( 'ai_model', __( 'Model', 'meraf-automated-blogger' ), $chosen, $choices, __( 'A larger model writes better and costs more per article. The provider’s own price list says what each costs.', 'meraf-automated-blogger' ) );
					MERAF_Blogger_Admin_UI::text(
						'ai_month_limit',
						__( 'Articles a month', 'meraf-automated-blogger' ),
						(string) $limit,
						sprintf(
							/* translators: %d: articles written this month */
							_n( 'The most articles the website writes in a month; 0 for no limit. At the limit, slots stay empty until the 1st and you get one email. %d article written this month.', 'The most articles the website writes in a month; 0 for no limit. At the limit, slots stay empty until the 1st and you get one email. %d articles written this month.', $month['articles'], 'meraf-automated-blogger' ),
							$month['articles']
						),
						[
							'type'  => 'number',
							'min'   => '0',
							'max'   => '1000',
							'class' => 'small-text',
						]
					);
					MERAF_Blogger_Admin_UI::table_close();
					MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
					?>
				</li>
				<li id="mb-ai-test">
					<h3><?php esc_html_e( 'Test the connection', 'meraf-automated-blogger' ); ?></h3>
					<p>
						<?php
						/* translators: %s: an AI's name, such as OpenAI */
						echo esc_html( sprintf( __( 'Sends %s one very short request and shows its answer here: the key, the model and the website’s requests all work, or you see what’s wrong. It costs next to nothing.', 'meraf-automated-blogger' ), $name ) );
						?>
					</p>
					<?php
					MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_ai_test' );
					MERAF_Blogger_Admin_UI::close_form( __( 'Test the connection', 'meraf-automated-blogger' ), 'button' );
					?>
				</li>
				<li id="mb-ai-learn">
					<h3><?php esc_html_e( 'Teach it your voice and readers', 'meraf-automated-blogger' ); ?></h3>
					<p>
						<?php
						/* translators: %s: an AI's name, such as OpenAI */
						echo esc_html( sprintf( __( 'On the Writing tab, “Generate with %s” proposes a voice guide, reader groups, and words and facts from your website and your market; the Keywords tab proposes keywords. Read each, change what you like, and accept it: they shape every article.', 'meraf-automated-blogger' ), $name ) );
						?>
					</p>
					<p><a class="button" href="<?php echo esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ) . '#mb-voice' ); ?>"><?php esc_html_e( 'Open the voice guide', 'meraf-automated-blogger' ); ?></a></p>
				</li>
				<li id="mb-ai-run">
					<h3><?php esc_html_e( 'Let it write', 'meraf-automated-blogger' ); ?></h3>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: articles per four hours */
								_n( 'Nothing to schedule: every 15 minutes, WordPress’s scheduler looks for slots within your plans’ write-ahead days, and the website writes them one at a time, at most %d article every four hours (Settings → Most articles per run). Each article is checked, filed by your review mode and emailed as you chose.', 'Nothing to schedule: every 15 minutes, WordPress’s scheduler looks for slots within your plans’ write-ahead days, and the website writes them one at a time, at most %d articles every four hours (Settings → Most articles per run). Each article is checked, filed by your review mode and emailed as you chose.', (int) MERAF_Blogger_Settings::get( 'max_per_run' ), 'meraf-automated-blogger' ),
								(int) MERAF_Blogger_Settings::get( 'max_per_run' )
							)
						);
						?>
					</p>
					<p><?php esc_html_e( 'To see the first one now, press Write the next article now, below. It takes a few minutes, in the background.', 'meraf-automated-blogger' ); ?></p>
				</li>
			</ol>
		</div>
		<?php
	}

	/**
	 * What the writer is doing, the last article, this month's use, and its
	 * buttons.
	 *
	 * @param string $name The writer's name.
	 */
	private static function print_status( string $name ): void {
		$job    = MERAF_Blogger_Writer::job();
		$last   = MERAF_Blogger_Writer::last();
		$paused = MERAF_Blogger_Writer::paused_until();
		$month  = MERAF_Blogger_AI::month();
		$steps  = [
			'choose'   => __( 'choosing the focus keyword', 'meraf-automated-blogger' ),
			'research' => __( 'researching on the web', 'meraf-automated-blogger' ),
			'write'    => __( 'writing', 'meraf-automated-blogger' ),
			'fix'      => __( 'fixing what the website’s checks found', 'meraf-automated-blogger' ),
		];
		?>
		<div class="mb-card" id="mb-ai-status">
			<h2><?php esc_html_e( 'Writing now', 'meraf-automated-blogger' ); ?></h2>
			<?php if ( null !== $job ) : ?>
				<?php $slot = (array) $job['slot_brief']; ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: an AI's name, 2: what it's doing, 3: date and time of the slot, 4: plan name */
							__( '%1$s is %2$s, for the slot on %3$s (%4$s).', 'meraf-automated-blogger' ),
							$name,
							$steps[ $job['step'] ] ?? $job['step'],
							MERAF_Blogger_Admin_UI::when( (int) strtotime( (string) ( $slot['publishes_at'] ?? '' ) ) ),
							(string) ( $slot['plan'] ?? '' )
						)
					);
					if ( '' !== (string) $job['keyword'] ) {
						echo ' ';
						/* translators: %s: keyword */
						echo esc_html( sprintf( __( 'Focus keyword: %s.', 'meraf-automated-blogger' ), (string) $job['keyword'] ) );
					}
					?>
				</p>
				<?php if ( '' !== (string) $job['error'] ) : ?>
					<?php
					MERAF_Blogger_Admin_UI::notice(
						sprintf(
							/* translators: 1: try number, 2: tries in all, 3: the provider's answer, 4: date and time */
							__( 'Try %1$d of %2$d didn’t work: %3$s It tries again on %4$s.', 'meraf-automated-blogger' ),
							(int) $job['tries'],
							MERAF_Blogger_Writer::TRIES,
							rtrim( (string) $job['error'], '.' ) . '.',
							MERAF_Blogger_Admin_UI::when( (int) $job['next'] )
						),
						'warning'
					);
					?>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Stop lets go of the slot: nothing more is sent for it, and an article already sent stays as it is.', 'meraf-automated-blogger' ); ?></p>
				<?php
				MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_write_stop' );
				MERAF_Blogger_Admin_UI::close_form( __( 'Stop', 'meraf-automated-blogger' ), 'button', __( 'Stop writing this article?', 'meraf-automated-blogger' ) );
				?>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing is being written now.', 'meraf-automated-blogger' ); ?></p>
				<?php if ( $paused > 0 ) : ?>
					<?php
					MERAF_Blogger_Admin_UI::notice(
						sprintf(
							/* translators: %s: date and time */
							__( 'The last article couldn’t be written, so the website waits until %s before it starts another. Fix what’s below, then write now.', 'meraf-automated-blogger' ),
							MERAF_Blogger_Admin_UI::when( $paused )
						),
						'warning'
					);
					?>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Write the next article now writes the next open slot within your plans’ write-ahead days, starting within a minute or two. Nothing happens when no slot is open, or this run’s articles are written already.', 'meraf-automated-blogger' ); ?></p>
				<?php
				MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_write_now' );
				MERAF_Blogger_Admin_UI::close_form( __( 'Write the next article now', 'meraf-automated-blogger' ) );
				?>
			<?php endif; ?>

			<?php if ( [] !== $last ) : ?>
				<h3><?php esc_html_e( 'The last article', 'meraf-automated-blogger' ); ?></h3>
				<p>
					<?php
					$when = MERAF_Blogger_Admin_UI::when( (int) $last['at'] );
					if ( 'done' === $last['result'] ) {
						$post = get_post( (int) $last['post_id'] );
						echo esc_html(
							sprintf(
								/* translators: 1: date and time, 2: article title, 3: its status */
								__( 'On %1$s: “%2$s”, %3$s.', 'meraf-automated-blogger' ),
								$when,
								$post instanceof WP_Post ? wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) : (string) $last['keyword'],
								$post instanceof WP_Post ? MERAF_Blogger_Notify::status_label( $post ) : __( 'deleted since', 'meraf-automated-blogger' )
							)
						);
						if ( $post instanceof WP_Post ) {
							printf( ' <a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ), esc_html__( 'Open it', 'meraf-automated-blogger' ) );
						}
					} else {
						echo esc_html(
							sprintf(
								/* translators: 1: date and time, 2: why it stopped */
								__( 'On %1$s it stopped: %2$s', 'meraf-automated-blogger' ),
								$when,
								(string) $last['error']
							)
						);
					}
					?>
				</p>
			<?php endif; ?>

			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: articles this month, 2: tokens this month */
						__( 'This month: %1$s articles written, %2$s tokens used (articles, proposals and tests). Your provider’s own usage page has the cost.', 'meraf-automated-blogger' ),
						number_format_i18n( $month['articles'] ),
						number_format_i18n( $month['tokens'] )
					)
				);
				?>
			</p>
			<p><a class="button" href="<?php echo esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'activity' ] ) ); ?>"><?php esc_html_e( 'See every step in Activity', 'meraf-automated-blogger' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * What it costs, what is sent, and the provider's terms.
	 *
	 * @param string                $id   The provider.
	 * @param string                $name Its writer's name.
	 * @param array<string, string> $info What the tab knows about it.
	 */
	private static function print_costs( string $id, string $name, array $info ): void {
		unset( $id );
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'What it costs, and what is sent', 'meraf-automated-blogger' ); ?></h2>
			<ul class="mb-list">
				<li>
					<?php
					/* translators: 1: a company, 2: an AI's name */
					echo esc_html( sprintf( __( '%1$s bills your API account for what %2$s uses. An article is four to six requests: choosing its keyword, researching it with web search, writing it, and fixing what the website’s checks find (twice at most). A proposal is two. Web search and long answers cost the most.', 'meraf-automated-blogger' ), $info['company'], $name ) );
					?>
				</li>
				<li><?php esc_html_e( 'What is sent: your settings for this plugin (your website’s description, voice, readers, words and facts), your published titles, addresses and own words, your keyword list, and Search Console’s totals if Site Kit is connected. Never anything about your visitors.', 'meraf-automated-blogger' ); ?></li>
				<li><?php esc_html_e( 'Before an article is filed, your website opens each source it cites, so an address that doesn’t exist goes back to be fixed.', 'meraf-automated-blogger' ); ?></li>
				<li><?php esc_html_e( 'The same checks as for Claude apply: nothing with a problem is scheduled, and your review mode decides whether an article goes live by itself.', 'meraf-automated-blogger' ); ?></li>
			</ul>
			<p>
				<?php MERAF_Blogger_Admin_UI::external_link( $info['pricing_url'], __( 'Prices', 'meraf-automated-blogger' ) ); ?> ·
				<?php MERAF_Blogger_Admin_UI::external_link( $info['terms_url'], __( 'Terms', 'meraf-automated-blogger' ) ); ?> ·
				<?php MERAF_Blogger_Admin_UI::external_link( $info['privacy_url'], __( 'Privacy policy', 'meraf-automated-blogger' ) ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Claude's connections, while another provider writes: each can still
	 * be ended here, as their tab is hidden.
	 */
	private static function print_claude_connections(): void {
		$grants = MERAF_Blogger_Tokens::grants();
		if ( [] === $grants ) {
			return;
		}
		?>
		<div class="mb-card" id="mb-connections">
			<h2><?php esc_html_e( 'Claude is still connected', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				/* translators: %s: an AI's name, such as OpenAI */
				echo esc_html( sprintf( __( 'While %s writes, a Claude run that connects is told so and writes nothing; Claude can still read your website in a chat. If you no longer use it, end the connection, and delete the scheduled task in Claude.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
				?>
			</p>
			<ul class="mb-connections">
				<?php foreach ( $grants as $grant ) : ?>
					<li class="mb-connection">
						<div class="mb-connection-text">
							<strong><?php echo esc_html( (string) $grant['client_name'] ); ?></strong><br>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: date and time */
									__( 'Approved on %s.', 'meraf-automated-blogger' ),
									MERAF_Blogger_Admin_UI::local_time( (string) $grant['created_at'] )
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
		</div>
		<?php
	}

	/**
	 * How to make a key, per provider.
	 *
	 * @param string $id The provider.
	 */
	private static function key_help( string $id ): string {
		return [
			'openai'    => __( 'Sign in at OpenAI’s platform, add a payment method or credit under Billing (the API is billed apart from a ChatGPT subscription), then create a secret key. Keep it to yourself.', 'meraf-automated-blogger' ),
			'google'    => __( 'Sign in at Google AI Studio and create a key. Gemini has a free tier with daily limits, and Google may use what’s sent on that tier to improve its products; with billing set up on the key’s Google Cloud project, it doesn’t, and the limits are higher. Keep the key to yourself.', 'meraf-automated-blogger' ),
			'anthropic' => __( 'Sign in at the Claude Developer Platform, buy credits under Billing (the API is billed apart from a Claude subscription), then create a key. Keep it to yourself.', 'meraf-automated-blogger' ),
		][ $id ] ?? '';
	}

	/**
	 * What the website can check itself.
	 *
	 * @param string $id The provider.
	 * @return list<array{ok: bool, label: string, fix: string, url: string, button: string}>
	 */
	private static function checks( string $id ): array {
		$info  = MERAF_Blogger_Providers::info( $id );
		$name  = MERAF_Blogger_Providers::name( $id );
		$state = MERAF_Blogger_Providers::plugin_state( $id );
		$ran   = (int) get_option( 'meraf_blogger_watch_ran', 0 );

		return [
			[
				'ok'     => function_exists( 'wp_ai_client_prompt' ),
				'label'  => __( 'WordPress 7.0 or later', 'meraf-automated-blogger' ),
				'fix'    => __( 'The website writes through WordPress’s own AI Client, new in WordPress 7.0. Update WordPress.', 'meraf-automated-blogger' ),
				'url'    => current_user_can( 'update_core' ) ? admin_url( 'update-core.php' ) : '',
				'button' => __( 'Open Updates', 'meraf-automated-blogger' ),
			],
			[
				'ok'     => ! function_exists( 'wp_supports_ai' ) || wp_supports_ai(),
				'label'  => __( 'AI is allowed on this website', 'meraf-automated-blogger' ),
				'fix'    => __( 'Something turns WordPress’s AI features off here: the WP_AI_SUPPORT constant in wp-config.php, or a plugin using the wp_supports_ai filter. Ask whoever set it up.', 'meraf-automated-blogger' ),
				'url'    => '',
				'button' => '',
			],
			[
				'ok'     => 'active' === $state,
				/* translators: %s: a plugin's name */
				'label'  => sprintf( __( '%s is installed and active', 'meraf-automated-blogger' ), $info['plugin_name'] ),
				'fix'    => 'installed' === $state ? __( 'It’s installed, but not active.', 'meraf-automated-blogger' ) : __( 'It isn’t installed yet: it’s WordPress.org’s own plugin.', 'meraf-automated-blogger' ),
				'url'    => MERAF_Blogger_Providers::plugin_action_url( $id ),
				'button' => 'installed' === $state ? __( 'Activate it', 'meraf-automated-blogger' ) : __( 'Install it now', 'meraf-automated-blogger' ),
			],
			[
				'ok'     => MERAF_Blogger_Providers::configured( $id ),
				/* translators: %s: a company */
				'label'  => sprintf( __( 'Your %s key is in Settings → Connectors', 'meraf-automated-blogger' ), $info['company'] ),
				'fix'    => __( 'Make a key (step 2 below), then paste it there.', 'meraf-automated-blogger' ),
				'url'    => MERAF_Blogger_Providers::connectors_url(),
				'button' => __( 'Open Settings → Connectors', 'meraf-automated-blogger' ),
			],
			[
				'ok'     => [] !== MERAF_Blogger_AI::models( $id ),
				/* translators: %s: an AI's name */
				'label'  => sprintf( __( 'A %s model that searches the web and writes is offered', 'meraf-automated-blogger' ), $name ),
				'fix'    => __( 'None of the provider’s models offered for your key can search the web and answer in the form the website reads. Check the key’s access on the provider’s site.', 'meraf-automated-blogger' ),
				'url'    => '',
				'button' => '',
			],
			[
				'ok'     => 0 === $ran || $ran > time() - 2 * HOUR_IN_SECONDS,
				'label'  => __( 'WordPress’s scheduler (WP-Cron) runs', 'meraf-automated-blogger' ),
				'fix'    => __( 'The website writes from WordPress’s scheduler, which hasn’t run in two hours. Ask your host for a cron job that calls wp-cron.php every five minutes.', 'meraf-automated-blogger' ),
				'url'    => '',
				'button' => '',
			],
		];
	}

	/**
	 * Keeps a message for the page the owner returns to, a minute.
	 *
	 * @param string $message The words.
	 */
	private static function say( string $message ): void {
		set_transient( MERAF_Blogger_Admin::SLOT_ERROR . get_current_user_id(), $message, MINUTE_IN_SECONDS );
	}
}

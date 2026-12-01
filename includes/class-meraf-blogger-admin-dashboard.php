<?php
/**
 * The Dashboard tab: what's set up and what isn't, articles waiting for the
 * owner, the calendar of every plan's slots (MERAF_Blogger_Admin_Calendar),
 * and the last run.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Dashboard tab.
 */
final class MERAF_Blogger_Admin_Dashboard {

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_reopen', [ self::class, 'reopen' ] );
	}

	/**
	 * Opens a skipped slot again.
	 */
	public static function reopen(): void {
		check_admin_referer( 'meraf_blogger_reopen' );
		MERAF_Blogger_Admin::require_capability();

		$key = isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( $_POST['slot'] ) ) : '';
		MERAF_Blogger_Slots::reopen( $key );
		MERAF_Blogger_Log::add( 'slot_reopened', [ 'slot' => $key ] );

		// Back to the calendar it came from, the Dashboard's or the plan's.
		$day = isset( $_POST['cal'] ) ? MERAF_Blogger_Plans::clean_date( sanitize_text_field( wp_unslash( $_POST['cal'] ) ) ) : '';
		if ( '' !== $day ) {
			MERAF_Blogger_Admin_Calendar::back( $day, 'reopened', isset( $_POST['back'] ) && 'plans' === $_POST['back'] ? MERAF_Blogger_Admin_Calendar::plan_of( $key ) : 0 );
		}
		MERAF_Blogger_Admin::back( 'dashboard', 'reopened' );
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		self::print_setup();
		self::print_waiting();
		self::print_needs_changes();
		/**
		 * Prints an extension's sections of the Dashboard, after the
		 * articles that need changes and before the calendar (pictures made
		 * by AI that couldn't be made).
		 */
		do_action( 'meraf_blogger_dashboard_sections' );
		MERAF_Blogger_Admin_Calendar::print_card();
		self::print_recent();
	}

	/**
	 * The setup checklist, until everything is done; then where things stand.
	 */
	private static function print_setup(): void {
		$settings = MERAF_Blogger_Settings::all();
		$profile  = MERAF_Blogger_Profile::all();
		$grants   = MERAF_Blogger_Tokens::grants();
		$ran      = (int) get_option( 'meraf_blogger_watch_ran', 0 );
		$site     = MERAF_Blogger_Providers::uses_api();
		$name     = MERAF_Blogger_Providers::name();

		$steps = [
			[
				'done'   => '' !== $settings['site_type'] && '' !== $settings['about'],
				'label'  => __( 'Describe your website', 'meraf-automated-blogger' ),
				'why'    => __( 'Its type fills in a voice and cautions; what it offers and who it’s for shape every article.', 'meraf-automated-blogger' ),
				'url'    => MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ),
				'button' => __( 'Open Writing', 'meraf-automated-blogger' ),
			],
			[
				'done'   => [] !== MERAF_Blogger_Plans::enabled(),
				'label'  => __( 'Add a plan and switch it on', 'meraf-automated-blogger' ),
				'why'    => __( 'A plan says when articles go out and what they cover. Nothing is written without one.', 'meraf-automated-blogger' ),
				'url'    => MERAF_Blogger::screen_url(
					[
						'tab'  => 'plans',
						'edit' => 'new',
					]
				),
				'button' => __( 'Add a plan', 'meraf-automated-blogger' ),
			],
			$site
				? [
					'done'   => MERAF_Blogger_AI::available(),
					/* translators: %s: an AI's name, such as OpenAI */
					'label'  => sprintf( __( 'Set up %s', 'meraf-automated-blogger' ), $name ),
					/* translators: %s: an AI's name, such as OpenAI */
					'why'    => sprintf( __( 'Its plugin from WordPress.org and your API key in Settings → Connectors: then your website writes with %s by itself.', 'meraf-automated-blogger' ), $name ),
					'url'    => MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ),
					'button' => MERAF_Blogger_Providers::tab_label(),
				]
				: [
					'done'   => [] !== $grants,
					'label'  => __( 'Connect Claude', 'meraf-automated-blogger' ),
					'why'    => __( 'Claude, in your own Claude account, writes the articles through this connection.', 'meraf-automated-blogger' ),
					'url'    => MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ),
					'button' => __( 'Connect Claude', 'meraf-automated-blogger' ),
				],
			[
				'done'   => is_array( $profile['voice']['accepted'] ) && is_array( $profile['audience']['accepted'] ),
				'label'  => __( 'Accept your voice guide and readers', 'meraf-automated-blogger' ),
				'why'    => is_array( $profile['voice']['proposed'] ) || is_array( $profile['audience']['proposed'] )
					? __( 'Proposals are waiting: read them, change what you like, and accept.', 'meraf-automated-blogger' )
					: ( $site
						/* translators: %s: an AI's name, such as OpenAI */
						? sprintf( __( 'Press “Generate with %s” beside the voice guide and the reader groups, then accept what it proposes.', 'meraf-automated-blogger' ), $name )
						: __( 'Ask Claude to learn your website’s voice and readers (step 5 of Connect Claude), then accept what it proposes.', 'meraf-automated-blogger' ) ),
				'url'    => MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ) . '#mb-voice',
				'button' => __( 'Open the voice guide', 'meraf-automated-blogger' ),
			],
			$site
				? [
					'done'   => self::has_run(),
					'label'  => __( 'See its first article', 'meraf-automated-blogger' ),
					'why'    => __( 'Your website writes from WordPress’s scheduler every 15 minutes when a slot is open; Write the next article now starts one at once.', 'meraf-automated-blogger' ),
					'url'    => MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) . '#mb-ai-status',
					'button' => __( 'Write the next article now', 'meraf-automated-blogger' ),
				]
				: [
					'done'   => self::has_run(),
					'label'  => __( 'Schedule Claude’s task, and see its first run', 'meraf-automated-blogger' ),
					'why'    => __( 'A scheduled task in Claude runs the writing for you, even while your computer is off.', 'meraf-automated-blogger' ),
					'url'    => MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) . '#mb-step-task',
					'button' => __( 'Show me how', 'meraf-automated-blogger' ),
				],
		];

		$left = array_filter( $steps, static fn( $step ) => ! $step['done'] );
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Where things stand', 'meraf-automated-blogger' ); ?></h2>
			<?php if ( [] !== $left ) : ?>
				<p>
					<?php
					echo esc_html(
						$site
							/* translators: %s: an AI's name, such as OpenAI */
							? sprintf( __( '%s writes your articles through your website, with your API key, and your website publishes them at the times you set. These steps are left:', 'meraf-automated-blogger' ), $name )
							: __( 'Claude writes your articles in your own Claude account, and this website publishes them at the times you set. These steps are left:', 'meraf-automated-blogger' )
					);
					?>
				</p>
				<ol class="mb-todo">
					<?php foreach ( $steps as $step ) : ?>
						<li class="<?php echo $step['done'] ? 'mb-ok' : 'mb-bad'; ?>">
							<span class="dashicons <?php echo $step['done'] ? 'dashicons-yes-alt' : 'dashicons-marker'; ?>" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php echo $step['done'] ? esc_html__( 'Done:', 'meraf-automated-blogger' ) : esc_html__( 'To do:', 'meraf-automated-blogger' ); ?></span>
							<strong><?php echo esc_html( $step['label'] ); ?></strong>
							<?php if ( ! $step['done'] ) : ?>
								<br><span class="description"><?php echo esc_html( $step['why'] ); ?></span>
								<br><a class="button" href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['button'] ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						$site
							/* translators: %s: an AI's name, such as OpenAI */
							? sprintf( __( 'Everything is set up. Your website writes the articles your plans need with %s, and publishes them at their times.', 'meraf-automated-blogger' ), $name )
							: __( 'Everything is set up. Claude’s scheduled task writes the articles your plans need, and this website publishes them at their times.', 'meraf-automated-blogger' )
					);
					?>
				</p>
			<?php endif; ?>

			<?php
			$last = $site ? null : self::last_event( [ 'tool_get_brief' ] );
			if ( $site ) {
				self::print_writer( $name );
			}
			if ( null !== $last ) {
				printf(
					'<p>%s</p>',
					esc_html(
						sprintf(
							/* translators: %s: date and time */
							__( 'Claude last read the brief on %s.', 'meraf-automated-blogger' ),
							MERAF_Blogger_Admin_UI::local_time( (string) $last['created_at'] )
						)
					)
				);
			}

			$advice = MERAF_Blogger_Guide::recommendation();
			if ( ! $site && ! $advice['enough'] ) {
				MERAF_Blogger_Admin_UI::notice( $advice['advice'], 'warning' );
			}

			if ( $ran > 0 && $ran < time() - 2 * HOUR_IN_SECONDS ) {
				MERAF_Blogger_Admin_UI::notice(
					sprintf(
						/* translators: %s: date and time */
						__( 'WordPress’s scheduler (WP-Cron) last ran this plugin’s checks on %s. Scheduled articles may go live late until it runs again. A website whose pages a cache serves needs a real cron job calling wp-cron.php: ask your host, or see Connect Claude → Troubleshooting.', 'meraf-automated-blogger' ),
						MERAF_Blogger_Admin_UI::when( $ran )
					),
					'warning'
				);
			}
			?>
		</div>
		<?php
	}

	/**
	 * Articles waiting for the owner's approval, each with Approve.
	 */
	private static function print_waiting(): void {
		$posts = self::posts( 'pending' );
		if ( [] === $posts ) {
			return;
		}
		?>
		<div class="mb-card" id="mb-waiting">
			<h2><?php esc_html_e( 'Waiting for your approval', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'Read each article first. Approve schedules it for its slot, or for the plan’s next free slot if that time has passed. To change it, edit it, then approve it here.', 'meraf-automated-blogger' ); ?></p>
			<ul class="mb-list">
				<?php foreach ( $posts as $post ) : ?>
					<li class="mb-row">
						<div class="mb-row-text">
							<strong><?php echo esc_html( get_the_title( $post ) ); ?></strong><br>
							<span class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: date and time, 2: focus keyword */
										__( 'Slot: %1$s. Focus keyword: %2$s.', 'meraf-automated-blogger' ),
										MERAF_Blogger_Admin_UI::when( (int) get_post_meta( $post->ID, '_meraf_blogger_publish_at', true ) ),
										(string) get_post_meta( $post->ID, '_meraf_blogger_keyword', true )
									)
								);
								?>
							</span>
							<?php self::print_note( $post->ID ); ?>
						</div>
						<div class="mb-row-actions">
							<a class="button" href="<?php echo esc_url( (string) get_preview_post_link( $post ) ); ?>"><?php esc_html_e( 'Read', 'meraf-automated-blogger' ); ?></a>
							<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ); ?>"><?php esc_html_e( 'Edit', 'meraf-automated-blogger' ); ?></a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="meraf_blogger_approve">
								<input type="hidden" name="post" value="<?php echo esc_attr( (string) $post->ID ); ?>">
								<?php wp_nonce_field( 'meraf_blogger_approve' ); ?>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve', 'meraf-automated-blogger' ); ?></button>
							</form>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Articles Claude sent that don't meet the rules yet.
	 */
	private static function print_needs_changes(): void {
		$posts = array_filter( self::posts( 'draft' ), static fn( $post ) => 'needs_changes' === get_post_meta( $post->ID, '_meraf_blogger_state', true ) );
		if ( [] === $posts ) {
			return;
		}
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Needs changes', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					MERAF_Blogger_Providers::uses_api()
						/* translators: %s: an AI's name, such as OpenAI */
						? sprintf( __( 'These don’t meet your rules yet, so they wait as drafts and nothing goes live. %s fixes them twice at most; if one stays here, fix it yourself and publish it.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() )
						: __( 'Claude sent these, but they don’t meet your rules yet, so they wait as drafts and nothing goes live. Claude usually fixes them in the same run. If one stays here, fix it yourself and publish it, or ask Claude in a chat to fix it.', 'meraf-automated-blogger' )
				);
				?>
			</p>
			<ul class="mb-list">
				<?php foreach ( $posts as $post ) : ?>
					<li class="mb-row">
						<div class="mb-row-text">
							<strong><?php echo esc_html( get_the_title( $post ) ); ?></strong>
							<ul class="mb-problems">
								<?php foreach ( array_slice( (array) get_post_meta( $post->ID, '_meraf_blogger_problems', true ), 0, 6 ) as $problem ) : ?>
									<li><?php echo esc_html( (string) $problem ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
						<div class="mb-row-actions">
							<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ); ?>"><?php esc_html_e( 'Edit', 'meraf-automated-blogger' ); ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Articles that went live lately.
	 */
	private static function print_recent(): void {
		$posts = self::posts( 'publish', 5 );
		if ( [] === $posts ) {
			return;
		}
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Published lately', 'meraf-automated-blogger' ); ?></h2>
			<ul class="mb-list">
				<?php foreach ( $posts as $post ) : ?>
					<li>
						<a href="<?php echo esc_url( (string) get_permalink( $post ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a>
						<span class="description"><?php echo esc_html( MERAF_Blogger_Admin_UI::when( (int) get_post_time( 'U', true, $post ) ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Claude's note for the owner on an article, if any.
	 *
	 * @param int $post_id The post.
	 */
	private static function print_note( int $post_id ): void {
		$note = (string) get_post_meta( $post_id, '_meraf_blogger_note', true );
		if ( '' === $note ) {
			return;
		}

		printf( '<br><span class="mb-note"><strong>%1$s</strong> %2$s</span>', esc_html__( 'Note for you:', 'meraf-automated-blogger' ), esc_html( $note ) );
	}

	/**
	 * The plugin's articles in a status, newest first.
	 *
	 * @param string $status A post status.
	 * @param int    $limit  How many.
	 * @return list<WP_Post>
	 */
	private static function posts( string $status, int $limit = 20 ): array {
		return get_posts(
			[
				'post_type'      => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'    => $status,
				'posts_per_page' => $limit,
				'meta_key'       => '_meraf_blogger_slot', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the plugin's own articles, for its screen.
				'orderby'        => 'date',
				'order'          => 'publish' === $status ? 'DESC' : 'ASC',
			]
		);
	}

	/**
	 * Whether Claude has ever sent an article.
	 */
	private static function has_run(): bool {
		return null !== self::last_event( [ 'tool_submit_post', 'tool_skip_slot', 'writer_done' ] );
	}

	/**
	 * One line on what the website's own writer is doing, or did last.
	 *
	 * @param string $name The writer's name.
	 */
	private static function print_writer( string $name ): void {
		$job  = MERAF_Blogger_Writer::job();
		$last = MERAF_Blogger_Writer::last();
		if ( null !== $job ) {
			$text = sprintf(
				/* translators: 1: an AI's name, 2: date and time of the slot */
				__( '%1$s is writing the article for the slot on %2$s.', 'meraf-automated-blogger' ),
				$name,
				MERAF_Blogger_Admin_UI::when( (int) strtotime( (string) ( $job['slot_brief']['publishes_at'] ?? '' ) ) )
			);
		} elseif ( [] !== $last ) {
			$text = 'done' === $last['result']
				/* translators: %s: date and time */
				? sprintf( __( 'The last article was written on %s.', 'meraf-automated-blogger' ), MERAF_Blogger_Admin_UI::when( (int) $last['at'] ) )
				/* translators: 1: date and time, 2: why */
				: sprintf( __( 'The last article stopped on %1$s: %2$s', 'meraf-automated-blogger' ), MERAF_Blogger_Admin_UI::when( (int) $last['at'] ), (string) $last['error'] );
		} else {
			return;
		}

		printf(
			'<p>%1$s <a href="%2$s">%3$s</a></p>',
			esc_html( $text ),
			esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) . '#mb-ai-status' ),
			esc_html__( 'Details', 'meraf-automated-blogger' )
		);
	}

	/**
	 * The newest log entry of some events.
	 *
	 * @param list<string> $events Event names.
	 * @return array<string, mixed>|null
	 */
	private static function last_event( array $events ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own log, for its screen.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE event_name IN ( ' . implode( ', ', array_fill( 0, count( $events ), '%s' ) ) . ' ) ORDER BY id DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				array_merge( [ MERAF_Blogger_Installer::table( 'meraf_blogger_log' ) ], $events )
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}
}

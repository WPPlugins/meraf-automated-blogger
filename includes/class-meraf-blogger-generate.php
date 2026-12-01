<?php
/**
 * "Generate with Claude" (owner's request, 16 Nov 2026): a button beside
 * the voice guide, the readers, the words and facts and the keyword list.
 * Since 1.5.0 it names the AI provider chosen in Settings: with OpenAI,
 * Gemini or Claude through Anthropic's API, the website asks the provider
 * itself, in the background (MERAF_Blogger_Proposer), and the page waits
 * the same way. What follows is Claude's own way, in the owner's account.
 *
 * The website can't start Claude by itself: a Claude subscription offers no
 * way for a plugin to send it work, only Claude's own apps. So the button
 * explains what the task costs, then opens a new Claude chat with the
 * request typed in (claude.ai's `q` parameter fills the box; it never
 * sends), and the page waits. Claude researches the website and its niche
 * on the web, and sends its proposal back through the plugin's tools; the
 * page shows it for the owner to accept.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generation requests.
 */
final class MERAF_Blogger_Generate {

	/**
	 * What can be generated, each with the anchor its proposal shows at.
	 */
	public const KINDS = [
		'voice'    => 'mb-voice',
		'readers'  => 'mb-audience',
		'words'    => 'mb-words',
		'keywords' => 'mb-keyword-proposal',
	];

	/**
	 * The option holding when each was last asked for.
	 */
	public const OPTION = 'meraf_blogger_requests';

	/**
	 * Hooks the two requests the page makes in the background.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_meraf_blogger_generate', [ self::class, 'ajax_request' ] );
		add_action( 'wp_ajax_meraf_blogger_generate_status', [ self::class, 'ajax_status' ] );
		add_action( 'admin_post_meraf_blogger_generate', [ self::class, 'post_request' ] );
	}

	/**
	 * The research request Claude receives. In English: it's for Claude.
	 * Each asks for research of the market as it is now, because the owner
	 * wants articles that convert, not only fields filled in.
	 *
	 * @param string $kind   A key of KINDS.
	 * @param string $update What an update of what the website has says first (research again on a schedule), or ''.
	 */
	public static function prompt( string $kind, string $update = '' ): string {
		$name     = MERAF_Blogger_Guide::connector_name();
		$research = MERAF_Blogger_Writer_Prompts::MARKET . ( '' !== trim( $update ) ? ' ' . trim( $update ) : '' );

		switch ( $kind ) {
			case 'readers':
				return sprintf(
					'Using %1$s, build this website\'s reader profile. Call get-brief and get-site-samples to understand the website. %2$s Then call save-audience-profile with two to five groups of real readers, each with who they are, what they want, what worries them, the questions they ask, the words they use and what they already know. End with a short summary of your research for me.',
					$name,
					$research
				);

			case 'words':
				return sprintf(
					'Using %1$s, propose this website\'s words and facts, so its articles sound like the brand and convert. Call get-brief and get-site-samples, and read its product and service pages. %2$s Then call save-words-facts with: the words to use (and what they replace), the words never to use, facts the articles may state about the business (each from the website\'s own pages, with the page\'s address), claims never to make (overclaims, legal or trust risks in this niche), cautions for this field, and a summary of your research. End with a short summary for me.',
					$name,
					$research
				);

			case 'keywords':
				return sprintf(
					'Using %1$s, research focus keywords for this website. Call get-brief (its plans, topics and the keywords already used), get-search-performance if it\'s available, and get-keyword-ideas. %2$s Look for what the website\'s readers search for now, trending topics, the keywords competitors rank for, the questions people ask, and where this website can realistically compete. Then call save-keyword-ideas with 20 to 50 keywords: each with its search intent, a priority from 1 to 5, the plan it suits, monthly volume and difficulty only if you found real data, and a one-line reason (a trend, a gap, a competitor\'s weakness). Never a keyword the website already has an article for, or one already in the owner\'s list (get-keyword-ideas): those are left out. Add a summary of your research. End with a short summary for me.',
					$name,
					$research
				);

			default:
				return sprintf(
					'Using %1$s, build this website\'s voice guide. Call get-brief and get-site-samples and study the website\'s own words. %2$s Work out a voice that sounds like this brand, fits its readers, stands apart from its competitors and converts: clear benefits, trust, and a natural call to action. Then call save-voice-guide with the summary, traits, sentence habits, words it uses and avoids, and short examples written in that voice. Describe the voice that is really there. End with a short summary of your research for me.',
					$name,
					$research
				);
		}
	}

	/**
	 * Claude's address with the request typed into a new chat.
	 *
	 * @param string $kind A key of KINDS.
	 */
	public static function claude_url( string $kind ): string {
		return MERAF_Blogger_Guide::CLAUDE_URL . 'new?q=' . rawurlencode( self::prompt( $kind ) );
	}

	/**
	 * When each kind's newest proposal arrived, and when it was last asked
	 * for, for the waiting page; with the website asking its provider, also
	 * whether that's still running and the provider's words if it failed.
	 *
	 * @return array<string, array{requested: int, proposed: int, running: bool, error: string}>
	 */
	public static function status(): array {
		$requests = get_option( self::OPTION, [] );
		$requests = is_array( $requests ) ? $requests : [];
		$profile  = MERAF_Blogger_Profile::all();
		$keywords = MERAF_Blogger_Keywords::proposal();

		$proposed = [
			'voice'    => (int) ( $profile['voice']['proposed']['at'] ?? 0 ),
			'readers'  => (int) ( $profile['audience']['proposed']['at'] ?? 0 ),
			'words'    => (int) ( $profile['words']['proposed']['at'] ?? 0 ),
			'keywords' => (int) ( $keywords['at'] ?? 0 ),
		];

		$status = [];
		foreach ( array_keys( self::KINDS ) as $kind ) {
			$status[ $kind ] = [
				'requested' => (int) ( $requests[ $kind ] ?? 0 ),
				'proposed'  => $proposed[ $kind ],
			] + MERAF_Blogger_Proposer::status( $kind );
		}

		return $status;
	}

	/**
	 * The page asked Claude for something: noted, so it can wait for it.
	 */
	public static function ajax_request(): void {
		check_ajax_referer( 'meraf_blogger_generate' );
		if ( ! current_user_can( MERAF_Blogger::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			wp_send_json_error( null, 400 );
		}

		$asked = self::ask( $kind );
		if ( is_wp_error( $asked ) ) {
			wp_send_json_error( [ 'message' => $asked->get_error_message() ], 409 );
		}

		wp_send_json_success( self::status() );
	}

	/**
	 * The button without the page's script, when the website asks its
	 * provider: a form that starts the request and comes back.
	 */
	public static function post_request(): void {
		check_admin_referer( 'meraf_blogger_generate' );
		MERAF_Blogger_Admin::require_capability();

		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			wp_die( esc_html__( 'There is nothing of that kind to generate.', 'meraf-automated-blogger' ), 400 );
		}

		$asked = self::ask( $kind );
		$tab   = 'keywords' === $kind ? 'keywords' : 'writing';
		if ( is_wp_error( $asked ) ) {
			set_transient( MERAF_Blogger_Admin::SLOT_ERROR . get_current_user_id(), $asked->get_error_message(), MINUTE_IN_SECONDS );
			MERAF_Blogger_Admin::back( $tab, 'generate_error', self::KINDS[ $kind ] );
		}
		MERAF_Blogger_Admin::back( $tab, 'generate_started', self::KINDS[ $kind ] );
	}

	/**
	 * Notes a request, and with the website asking its provider, starts it.
	 *
	 * @param string $kind A key of KINDS.
	 * @return true|WP_Error
	 */
	private static function ask( string $kind ) {
		/**
		 * Fires as the owner asks for a proposal with its Generate button:
		 * what comes back is the owner's to read, never saved by itself (an
		 * extension that saves research by itself notes it).
		 *
		 * @param string $kind keywords, words, readers or voice.
		 */
		do_action( 'meraf_blogger_generate_asked', $kind );
		if ( MERAF_Blogger_Providers::uses_api() ) {
			$queued = MERAF_Blogger_Proposer::queue( $kind );
			if ( is_wp_error( $queued ) ) {
				return $queued;
			}
		}

		$requests          = get_option( self::OPTION, [] );
		$requests          = is_array( $requests ) ? $requests : [];
		$requests[ $kind ] = time();
		update_option( self::OPTION, $requests, false );
		MERAF_Blogger_Log::add(
			'generate_requested',
			[
				'kind' => $kind,
				'by'   => MERAF_Blogger_Providers::name(),
			]
		);

		return true;
	}

	/**
	 * Whether the proposals have arrived.
	 */
	public static function ajax_status(): void {
		check_ajax_referer( 'meraf_blogger_generate' );
		if ( ! current_user_can( MERAF_Blogger::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		nocache_headers();
		wp_send_json_success( self::status() );
	}

	/**
	 * The button, named after the AI provider chosen in Settings. Claude's
	 * opens a new Claude chat (without the page's script, directly); the
	 * others are a form that starts the request on the website.
	 *
	 * @param string $kind A key of KINDS.
	 */
	public static function print_button( string $kind ): void {
		$status  = self::status()[ $kind ] ?? [
			'requested' => 0,
			'proposed'  => 0,
			'running'   => false,
			'error'     => '',
		];
		$labels  = [
			'voice'    => __( 'You’ll get a proposed voice guide: how your brand sounds, its habits, and short examples in its voice.', 'meraf-automated-blogger' ),
			'readers'  => __( 'You’ll get proposed reader groups: who your readers are, what they want and worry about, and the words they use.', 'meraf-automated-blogger' ),
			'words'    => __( 'You’ll get proposed words to use and to avoid, facts from your own pages, claims never to make, and cautions for your field.', 'meraf-automated-blogger' ),
			'keywords' => __( 'You’ll get 20 to 50 proposed keywords, each with its search intent, a priority and the reason it’s worth writing for.', 'meraf-automated-blogger' ),
		];
		$site    = MERAF_Blogger_Providers::uses_api();
		$name    = MERAF_Blogger_Providers::name();
		$waiting = $site ? $status['running'] : $status['requested'] > $status['proposed'] && $status['requested'] > time() - HOUR_IN_SECONDS;
		/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
		$label = sprintf( __( 'Generate with %s', 'meraf-automated-blogger' ), $name );
		?>
		<div class="mb-generate">
			<?php if ( $site ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mb-generate-form">
					<input type="hidden" name="action" value="meraf_blogger_generate">
					<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
					<?php wp_nonce_field( 'meraf_blogger_generate' ); ?>
					<button type="submit" class="button mb-generate-button"
						data-mb-generate="<?php echo esc_attr( $kind ); ?>"
						data-mb-what="<?php echo esc_attr( $labels[ $kind ] ?? '' ); ?>"
						data-mb-anchor="<?php echo esc_attr( self::KINDS[ $kind ] ?? '' ); ?>"
						data-mb-requested="<?php echo esc_attr( (string) $status['requested'] ); ?>">
						<span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
						<?php echo esc_html( $label ); ?>
					</button>
				</form>
			<?php else : ?>
				<a class="button mb-generate-button" href="<?php echo esc_url( self::claude_url( $kind ) ); ?>" target="_blank" rel="noopener noreferrer"
					data-mb-generate="<?php echo esc_attr( $kind ); ?>"
					data-mb-what="<?php echo esc_attr( $labels[ $kind ] ?? '' ); ?>"
					data-mb-anchor="<?php echo esc_attr( self::KINDS[ $kind ] ?? '' ); ?>"
					data-mb-prompt="<?php echo esc_attr( self::prompt( $kind ) ); ?>"
					data-mb-requested="<?php echo esc_attr( (string) $status['requested'] ); ?>">
					<span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
					<?php echo esc_html( $label ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'meraf-automated-blogger' ); ?></span>
				</a>
			<?php endif; ?>
			<p class="mb-generate-status description" aria-live="polite"<?php echo $waiting ? '' : ' hidden'; ?>>
				<?php
				echo esc_html(
					$site
						/* translators: %s: an AI's name, such as OpenAI */
						? sprintf( __( '%s is researching and writing its proposal, on your website’s behalf. It appears here when it’s ready, usually within a few minutes; you can keep working, or leave this page.', 'meraf-automated-blogger' ), $name )
						: __( 'Waiting for Claude’s proposal. It appears here when Claude sends it; you can keep working.', 'meraf-automated-blogger' )
				);
				?>
			</p>
			<?php
			/**
			 * Fires under a Generate button: an extension says when it next
			 * researches that part by itself.
			 *
			 * @param string $kind keywords, words, readers or voice.
			 */
			do_action( 'meraf_blogger_generate_button_after', $kind );
			?>
			<div class="notice notice-error inline mb-generate-error"<?php echo '' !== $status['error'] ? '' : ' hidden'; ?>>
				<p>
					<strong><?php esc_html_e( 'The last request didn’t work:', 'meraf-automated-blogger' ); ?></strong>
					<span class="mb-generate-error-text"><?php echo esc_html( $status['error'] ); ?></span>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * The modal that explains the task before it starts: printed once per
	 * screen, filled in by the script for each button. For Claude it opens a
	 * new chat; for the other providers it starts the request here.
	 */
	public static function print_dialog(): void {
		if ( MERAF_Blogger_Providers::uses_api() ) {
			self::print_site_dialog();
			return;
		}
		?>
		<?php
		/*
		 * The modal opens at its heading (autofocus, tabindex -1), so the
		 * warning is read first: Chrome makes a scrolling box focusable, and
		 * with nothing marked the prompt's box took the focus, scrolling the
		 * heading off a phone's screen. The prompt waits in a fold below the
		 * buttons; the warning is the dialog's description.
		 */
		?>
		<dialog class="mb-dialog" id="mb-generate-dialog" aria-labelledby="mb-generate-title" aria-describedby="mb-generate-warning">
			<form method="dialog">
				<h2 id="mb-generate-title" tabindex="-1" autofocus><?php esc_html_e( 'Generate with Claude', 'meraf-automated-blogger' ); ?></h2>
				<p><?php esc_html_e( 'Claude does this in your own Claude account. It reads your website, then researches your niche on the web as it is today: the market, what’s trending, your competitors and the words your customers use. Its proposal comes back here for you to read and accept.', 'meraf-automated-blogger' ); ?></p>
				<p><strong class="mb-dialog-what"></strong></p>
				<div class="notice notice-warning inline">
					<p id="mb-generate-warning"><strong><?php esc_html_e( 'This is a big task for Claude.', 'meraf-automated-blogger' ); ?></strong> <?php esc_html_e( 'The research can use a large share of your Claude plan’s current session, and some of its weekly limit, and take several minutes. If Claude reaches a limit it stops, and nothing on your website changes: a proposal is only used once you accept it.', 'meraf-automated-blogger' ); ?></p>
				</div>
				<ol>
					<li><?php esc_html_e( 'Select Open Claude: a new chat opens in a new tab with the request already typed.', 'meraf-automated-blogger' ); ?></li>
					<li><?php esc_html_e( 'Read it, then send it.', 'meraf-automated-blogger' ); ?></li>
					<li><?php esc_html_e( 'Come back here: the proposal appears on this page when Claude sends it.', 'meraf-automated-blogger' ); ?></li>
				</ol>
				<p class="mb-actions">
					<a class="button button-primary mb-dialog-open" href="<?php echo esc_url( MERAF_Blogger_Guide::CLAUDE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Claude', 'meraf-automated-blogger' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'meraf-automated-blogger' ); ?></span></a>
					<button type="submit" class="button" value="cancel"><?php esc_html_e( 'Cancel', 'meraf-automated-blogger' ); ?></button>
				</p>
				<details class="mb-dialog-copy">
					<summary><?php esc_html_e( 'If the chat opens empty: copy the request and paste it', 'meraf-automated-blogger' ); ?></summary>
					<?php self::copy_box_empty(); ?>
				</details>
			</form>
		</dialog>
		<?php
	}

	/**
	 * The modal when the website asks its provider (1.5.0): what it does,
	 * that the provider bills for it, and Start. It opens at its heading, as
	 * Claude's does.
	 */
	private static function print_site_dialog(): void {
		$id   = MERAF_Blogger_Providers::current();
		$name = MERAF_Blogger_Providers::name();
		$info = MERAF_Blogger_Providers::info( $id );
		/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
		$title = sprintf( __( 'Generate with %s', 'meraf-automated-blogger' ), $name );
		?>
		<dialog class="mb-dialog" id="mb-generate-dialog" data-mb-site="1" aria-labelledby="mb-generate-title" aria-describedby="mb-generate-warning">
			<form method="dialog">
				<h2 id="mb-generate-title" tabindex="-1" autofocus><?php echo esc_html( $title ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: an AI's name, such as OpenAI */
							__( 'Your website asks %s for this, with the key in Settings → Connectors. It reads your website’s own words, then researches your niche on the web as it is today: the market, what’s trending, your competitors and the words your customers use. Its proposal comes back here for you to read and accept.', 'meraf-automated-blogger' ),
							$name
						)
					);
					?>
				</p>
				<p><strong class="mb-dialog-what"></strong></p>
				<div class="notice notice-warning inline">
					<p id="mb-generate-warning">
						<strong>
							<?php
							/* translators: %s: a company, such as OpenAI or Google */
							echo esc_html( sprintf( __( '%s bills your account for this.', 'meraf-automated-blogger' ), $info['company'] ) );
							?>
						</strong>
						<?php esc_html_e( 'It takes two requests: research with web search, then the proposal. Searching the web and a long answer cost more than a short chat. Nothing on your website changes until you accept the proposal.', 'meraf-automated-blogger' ); ?>
						<?php MERAF_Blogger_Admin_UI::external_link( $info['pricing_url'], __( 'Prices', 'meraf-automated-blogger' ) ); ?>
					</p>
				</div>
				<ol>
					<li>
						<?php
						/* translators: %s: an AI's name, such as OpenAI */
						echo esc_html( sprintf( __( 'Select Start: your website sends the request to %s in the background, within a minute or two.', 'meraf-automated-blogger' ), $name ) );
						?>
					</li>
					<li><?php esc_html_e( 'Keep working, or leave this page: the proposal appears here when it’s ready, usually within a few minutes.', 'meraf-automated-blogger' ); ?></li>
				</ol>
				<p class="mb-actions">
					<button type="button" class="button button-primary mb-dialog-open"><?php esc_html_e( 'Start', 'meraf-automated-blogger' ); ?></button>
					<button type="submit" class="button" value="cancel"><?php esc_html_e( 'Cancel', 'meraf-automated-blogger' ); ?></button>
				</p>
			</form>
		</dialog>
		<?php
	}

	/**
	 * The modal's copy box, filled by the script.
	 */
	private static function copy_box_empty(): void {
		?>
		<div class="mb-copy mb-copy-block">
			<code id="mb-dialog-prompt"></code>
			<button type="button" class="button" data-mb-copy="mb-dialog-prompt" data-mb-copied="<?php esc_attr_e( 'Copied', 'meraf-automated-blogger' ); ?>"><?php esc_html_e( 'Copy', 'meraf-automated-blogger' ); ?></button>
			<span class="mb-copy-status screen-reader-text" aria-live="polite"></span>
		</div>
		<?php
	}

	/**
	 * What the screen's script needs: where to ask, and its nonce.
	 *
	 * @return array<string, string>
	 */
	public static function script_data(): array {
		return [
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'meraf_blogger_generate' ),
		];
	}
}

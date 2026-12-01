<?php
/**
 * The plugin's screen: Posts → Automated Blogger, in tabs.
 *
 * Each tab is its own class with its own handlers; this one adds the menu,
 * loads the assets on its page only, routes the tabs and says what a
 * handler did after it sends the owner back.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu, tabs and shared handlers.
 */
final class MERAF_Blogger_Admin {

	/**
	 * A slot or picture change's error, kept a minute for the page the owner
	 * returns to; the user's id follows.
	 */
	public const SLOT_ERROR = 'meraf_blogger_slot_error_';

	/**
	 * The screen's hook suffix.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hooks the menu, assets and every tab's handlers.
	 */
	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
		add_action( 'admin_notices', [ self::class, 'notices' ] );
		add_action( 'admin_init', [ self::class, 'privacy_text' ] );
		add_action( 'admin_post_meraf_blogger_save', [ self::class, 'save' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( MERAF_BLOGGER_FILE ), [ self::class, 'action_links' ] );

		MERAF_Blogger_Generate::init();
		MERAF_Blogger_Admin_Dashboard::init();
		MERAF_Blogger_Admin_Calendar::init();
		MERAF_Blogger_Admin_Plans::init();
		MERAF_Blogger_Admin_Writing::init();
		MERAF_Blogger_Admin_Keywords::init();
		MERAF_Blogger_Admin_Seo::init();
		MERAF_Blogger_Admin_Connect::init();
		MERAF_Blogger_Admin_Provider::init();
		MERAF_Blogger_Admin_Settings::init();
		MERAF_Blogger_Admin_Activity::init();
	}

	/**
	 * The tabs, in order.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		$own = self::own_tabs();
		/**
		 * Filters the screen's tabs, in order: an extension adds its own
		 * (key => label) and prints it on `meraf_blogger_print_tab_{$key}`.
		 * Free's can't be removed or renamed.
		 *
		 * @param array<string, string> $tabs Key => label.
		 */
		$tabs = apply_filters( 'meraf_blogger_tabs', $own );

		return array_merge( is_array( $tabs ) ? array_map( 'strval', $tabs ) : [], $own );
	}

	/**
	 * Free's own tabs, in order.
	 *
	 * @return array<string, string>
	 */
	private static function own_tabs(): array {
		return [
			'dashboard' => __( 'Dashboard', 'meraf-automated-blogger' ),
			'plans'     => __( 'Plans', 'meraf-automated-blogger' ),
			'writing'   => __( 'Writing', 'meraf-automated-blogger' ),
			'keywords'  => __( 'Keywords', 'meraf-automated-blogger' ),
			'seo'       => __( 'SEO and images', 'meraf-automated-blogger' ),
			// Named after the AI provider chosen in Settings (1.5.0): its
			// key stays "connect", so every link to it still works.
			'connect'   => MERAF_Blogger_Providers::tab_label(),
			'activity'  => __( 'Activity', 'meraf-automated-blogger' ),
			'settings'  => __( 'Settings', 'meraf-automated-blogger' ),
		];
	}

	/**
	 * The tabs with a key inserted before another's (an extension's tab).
	 *
	 * @param array<string, string> $tabs   The tabs.
	 * @param string                $before The key to insert before (at the end if it isn't there).
	 * @param string                $key    The new tab's key.
	 * @param string                $label  Its label.
	 * @return array<string, string>
	 */
	public static function tab_before( array $tabs, string $before, string $key, string $label ): array {
		unset( $tabs[ $key ] );
		$at = array_search( $before, array_keys( $tabs ), true );
		if ( false === $at ) {
			return $tabs + [ $key => $label ];
		}

		return array_slice( $tabs, 0, (int) $at, true ) + [ $key => $label ] + array_slice( $tabs, (int) $at, null, true );
	}

	/**
	 * Adds the screen under Posts.
	 */
	public static function menu(): void {
		$hook = add_posts_page(
			__( 'Automated Blogger', 'meraf-automated-blogger' ),
			__( 'Automated Blogger', 'meraf-automated-blogger' ),
			MERAF_Blogger::capability(),
			MERAF_Blogger::PAGE,
			[ self::class, 'render' ]
		);

		self::$hook = is_string( $hook ) ? $hook : '';
		if ( '' !== self::$hook ) {
			// Someone is signed in here, from before init: the moment Site
			// Kit gives the numbers the website's writer uses in WP-Cron.
			add_action( 'load-' . self::$hook, [ MERAF_Blogger_Search_Console::class, 'refresh' ] );
			add_action( 'load-' . self::$hook, [ MERAF_Blogger_Admin_Activity::class, 'screen_options' ] );
			// The Help panel, on every tab (owner, 20 Nov 2026).
			add_action( 'load-' . self::$hook, [ MERAF_Blogger_Admin_Help::class, 'add' ] );
		}
	}

	/**
	 * The screen's hook suffix (admin_enqueue_scripts' $hook): an extension
	 * loads its own assets on the screen only. '' before the menu exists.
	 */
	public static function hook(): string {
		return self::$hook;
	}

	/**
	 * Loads the screen's stylesheet and script, on its own page only.
	 *
	 * @param string $hook The page's hook suffix.
	 */
	public static function assets( string $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}

		// Versioned by the file's last change too: a browser kept Phase 0's
		// stylesheet while the plugin's version stayed the same (16 Nov 2026).
		wp_enqueue_style( 'meraf-blogger-admin', MERAF_BLOGGER_URL . 'assets/css/admin.css', [], self::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script(
			'meraf-blogger-admin',
			MERAF_BLOGGER_URL . 'assets/js/admin.js',
			[],
			self::asset_version( 'assets/js/admin.js' ),
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
		wp_add_inline_script( 'meraf-blogger-admin', 'window.merafBlogger = ' . wp_json_encode( MERAF_Blogger_Generate::script_data() ) . ';', 'before' );
	}

	/**
	 * An asset's version: the plugin's, and the file's last change.
	 *
	 * @param string $file The file, from the plugin's folder.
	 */
	public static function asset_version( string $file ): string {
		$changed = file_exists( MERAF_BLOGGER_DIR . $file ) ? (int) filemtime( MERAF_BLOGGER_DIR . $file ) : 0;

		return MERAF_BLOGGER_VERSION . ( $changed > 0 ? '.' . $changed : '' );
	}

	/**
	 * The Plugins screen's link to the setup guide.
	 *
	 * @param array<string, string> $links The plugin's links.
	 * @return array<string, string>
	 */
	public static function action_links( array $links ): array {
		$links['meraf_blogger_connect'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( MERAF_Blogger::screen_url( [ 'tab' => 'connect' ] ) ),
			esc_html( MERAF_Blogger_Providers::tab_label() )
		);

		return $links;
	}

	/**
	 * Says when the plugin's tables couldn't be made.
	 */
	public static function notices(): void {
		$missing = (string) get_option( 'meraf_blogger_db_error', '' );
		if ( '' === $missing || ! current_user_can( MERAF_Blogger::capability() ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: the missing database tables */
					__( 'MERAF Automated Blogger couldn’t create its database tables (%s), so Claude can’t connect yet. Deactivate and activate the plugin; if this stays, ask your host whether the database user may create tables.', 'meraf-automated-blogger' ),
					$missing
				)
			)
		);
	}

	/**
	 * Suggests a sentence for the website's Privacy Policy.
	 */
	public static function privacy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		if ( MERAF_Blogger_Providers::uses_api() ) {
			$info = MERAF_Blogger_Providers::info( MERAF_Blogger_Providers::current() );
			$text = sprintf(
				/* translators: 1: an AI's name, such as Gemini, 2: a company, such as Google */
				__( 'Some articles on this website are researched and drafted with %1$s, an AI model by %2$s, through our own API account, and published by our team. %2$s receives the website’s published titles and addresses and our writing guidelines, never anything about our visitors. If Site Kit by Google is connected, it may also receive Search Console’s totals for this website (how often searches showed our pages), which contain nothing about a person.', 'meraf-automated-blogger' ),
				MERAF_Blogger_Providers::name(),
				$info['company']
			);
		} else {
			$text = __( 'Some articles on this website are researched and drafted with Claude, an AI assistant by Anthropic, through our own Claude account, and published by our team. Claude receives the website’s published titles and addresses and our writing guidelines, never anything about our visitors. If Site Kit by Google is connected, Claude may also receive Search Console’s totals for this website (how often searches showed our pages), which contain nothing about a person.', 'meraf-automated-blogger' );
		}

		wp_add_privacy_policy_content( __( 'MERAF Automated Blogger', 'meraf-automated-blogger' ), '<p>' . esc_html( $text ) . '</p>' );
	}

	/**
	 * Prints the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( MERAF_Blogger::capability() ) ) {
			wp_die( esc_html__( 'You can’t open this page.', 'meraf-automated-blogger' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen and tab to show, and what was just done; nothing is changed here.
		$approve = isset( $_GET['approve'] ) ? MERAF_Blogger::alnum( sanitize_text_field( wp_unslash( $_GET['approve'] ) ) ) : '';
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$done    = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' !== $approve ) {
			MERAF_Blogger_Consent::print_screen( $approve );
			return;
		}

		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'dashboard';
		}
		?>
		<div class="wrap meraf-blogger">
			<h1><?php esc_html_e( 'Automated Blogger', 'meraf-automated-blogger' ); ?></h1>

			<?php self::print_done( $done ); ?>
			<?php MERAF_Blogger_Upsell::print_bar(); ?>

			<nav class="nav-tab-wrapper mb-tabs" aria-label="<?php esc_attr_e( 'Automated Blogger sections', 'meraf-automated-blogger' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( MERAF_Blogger::screen_url( [ 'tab' => $key ] ) ); ?>" class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			switch ( $tab ) {
				case 'plans':
					MERAF_Blogger_Admin_Plans::print_tab();
					break;
				case 'writing':
					MERAF_Blogger_Admin_Writing::print_tab();
					break;
				case 'keywords':
					MERAF_Blogger_Admin_Keywords::print_tab();
					break;
				case 'seo':
					MERAF_Blogger_Admin_Seo::print_tab();
					break;
				case 'connect':
					if ( MERAF_Blogger_Providers::uses_api() ) {
						MERAF_Blogger_Admin_Provider::print_tab();
					} else {
						MERAF_Blogger_Admin_Connect::print_tab();
					}
					break;
				case 'activity':
					MERAF_Blogger_Admin_Activity::print_tab();
					break;
				case 'settings':
					MERAF_Blogger_Admin_Settings::print_tab();
					break;
				default:
					if ( isset( self::own_tabs()[ $tab ] ) ) {
						MERAF_Blogger_Admin_Dashboard::print_tab();
						break;
					}
					/**
					 * Prints an extension's tab (`meraf_blogger_tabs`).
					 */
					do_action( "meraf_blogger_print_tab_{$tab}" );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Saves one section of the settings (Writing, SEO and images, Settings).
	 */
	public static function save(): void {
		check_admin_referer( 'meraf_blogger_save' );
		self::require_capability();

		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$tab     = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'settings';
		$anchor  = isset( $_POST['anchor'] ) ? sanitize_key( wp_unslash( $_POST['anchor'] ) ) : '';

		// Cleaned where it arrives, then again by each setting's own rule.
		// Addresses keep their %-encoded characters, which
		// sanitize_textarea_field() would strip.
		$posted = [];
		foreach ( MERAF_Blogger_Settings::sections()[ $section ] ?? [] as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			if ( 'cta_url' === $key ) {
				// A page on this website or another website's address, each in
				// its own field (MERAF_Blogger_Admin_UI::page_or_address()):
				// only the chosen one is read, so what's left in the hidden one
				// never wins.
				$other          = isset( $_POST['cta_url_where'] ) && 'other' === sanitize_key( wp_unslash( $_POST['cta_url_where'] ) );
				$field          = $other ? 'cta_url_other' : 'cta_url';
				$typed          = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? wp_strip_all_tags( wp_unslash( $_POST[ $field ] ) ) : '';
				$posted[ $key ] = esc_url_raw( MERAF_Blogger_Links::typed( $typed, ! $other ) );
			} elseif ( 'link_pages' === $key ) {
				// A string, or nothing: (string) of a posted list warned "Array to
				// string conversion" (review, 27 Nov 2026).
				$posted[ $key ] = is_string( $_POST[ $key ] ) ? wp_strip_all_tags( wp_unslash( $_POST[ $key ] ) ) : '';
			} else {
				$posted[ $key ] = map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_textarea_field' );
			}
		}
		$posted['apply_preset']  = ! empty( $_POST['apply_preset'] );
		$posted['reset_phrases'] = ! empty( $_POST['reset_phrases'] );

		if ( 'website' === $section && ! empty( $posted['apply_preset'] ) && MERAF_Blogger_Presets::exists( (string) ( $posted['site_type'] ?? '' ) ) ) {
			MERAF_Blogger_Presets::apply( (string) $posted['site_type'] );
		}
		if ( 'words' === $section && ! empty( $posted['reset_phrases'] ) ) {
			$posted['machine_phrases'] = implode( "\n", MERAF_Blogger_Settings::default_machine_phrases() );
		}

		$before = MERAF_Blogger_Providers::current();
		$saved  = MERAF_Blogger_Settings::save_section( $section, $posted );
		if ( 'seo' === $section && ! empty( $saved['indexnow'] ) ) {
			MERAF_Blogger_Indexing::key();
		}
		// A new AI provider: straight to its tab, where its steps are.
		if ( 'ai' === $section && MERAF_Blogger_Providers::current() !== $before ) {
			MERAF_Blogger_Log::add(
				'provider_changed',
				[
					'from' => MERAF_Blogger_Providers::name( $before ),
					'to'   => MERAF_Blogger_Providers::name(),
				]
			);
			self::back( 'connect', 'provider_saved' );
		}

		self::back( $tab, 'saved', $anchor );
	}

	/**
	 * Stops a handler for anyone without the plugin's capability.
	 */
	public static function require_capability(): void {
		if ( ! current_user_can( MERAF_Blogger::capability() ) ) {
			wp_die( esc_html__( 'You can’t change Automated Blogger’s settings.', 'meraf-automated-blogger' ), 403 );
		}
	}

	/**
	 * Sends the owner back to a tab, saying what was done.
	 *
	 * @param string               $tab    The tab.
	 * @param string               $done   What was done (a key of print_done()).
	 * @param string               $anchor An element to scroll to.
	 * @param array<string, mixed> $more   More query arguments.
	 */
	public static function back( string $tab, string $done, string $anchor = '', array $more = [] ): void {
		$url = MERAF_Blogger::screen_url(
			array_merge(
				[
					'tab'  => $tab,
					'done' => $done,
				],
				$more
			)
		);
		wp_safe_redirect( $url . ( '' !== $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/**
	 * What a handler did, after it sent the owner back.
	 *
	 * @param string $done The key.
	 */
	private static function print_done( string $done ): void {
		$messages = [
			/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
			'saved'         => [ 'success', sprintf( __( 'Saved. %s follows it from the next article.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ],
			/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
			'provider_saved' => [ 'success', sprintf( __( 'Saved: %s writes your articles now. Follow the steps below to set it up.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ],
			'generate_started' => [ 'success', __( 'Asked. The proposal appears here when it’s ready, usually within a few minutes.', 'meraf-automated-blogger' ) ],
			'generate_error' => [ 'error', __( 'That couldn’t be asked for.', 'meraf-automated-blogger' ) ],
			'ai_tested'     => [ 'success', __( 'It works.', 'meraf-automated-blogger' ) ],
			'ai_test_failed' => [ 'error', __( 'The test didn’t work.', 'meraf-automated-blogger' ) ],
			'write_asked'   => [ 'success', __( 'Asked. The next open slot is written in the background, starting within a minute or two; this tab shows each step.', 'meraf-automated-blogger' ) ],
			'write_refused' => [ 'error', __( 'Nothing was asked.', 'meraf-automated-blogger' ) ],
			'write_stopped' => [ 'success', __( 'Stopped. Its slot is open again.', 'meraf-automated-blogger' ) ],
			'write_busy'    => [ 'warning', __( 'It’s in the middle of a step right now, or has just finished: try Stop again in a minute.', 'meraf-automated-blogger' ) ],
			'disconnected'  => [ 'success', __( 'Disconnected. That app can no longer reach this website; remove its connector in the app too.', 'meraf-automated-blogger' ) ],
			'plan_saved'    => [ 'success', __( 'Plan saved. Its next slots are listed below.', 'meraf-automated-blogger' ) ],
			'plan_deleted'  => [ 'success', __( 'Plan deleted. Its articles stay; its reserved slots were let go.', 'meraf-automated-blogger' ) ],
			'plans_full'    => [ 'error', __( 'A website can have 20 plans. Delete one you no longer use first.', 'meraf-automated-blogger' ) ],
			'accepted'      => [ 'success', __( 'Accepted. Articles use it from the next run, and you can still change it below.', 'meraf-automated-blogger' ) ],
			'discarded'     => [ 'success', __( 'Proposal discarded.', 'meraf-automated-blogger' ) ],
			'proposal_changed' => [ 'warning', __( 'A newer proposal arrived while you were reading, so nothing was changed. Read it below, then choose again.', 'meraf-automated-blogger' ) ],
			'restored'      => [ 'success', __( 'The previous version is back. It counts as yours now: scheduled research never replaces it by itself.', 'meraf-automated-blogger' ) ],
			'imported'      => [ 'success', __( 'Keywords imported.', 'meraf-automated-blogger' ) ],
			'import_empty'  => [ 'warning', __( 'Nothing was imported: paste keywords or choose a file first.', 'meraf-automated-blogger' ) ],
			'keywords_gone' => [ 'success', __( 'Keywords deleted from your list. Articles already written keep theirs.', 'meraf-automated-blogger' ) ],
			'approved'      => [ 'success', __( 'Approved. It’s scheduled for its slot.', 'meraf-automated-blogger' ) ],
			'not_approved'  => [ 'error', __( 'That article isn’t waiting for approval any more.', 'meraf-automated-blogger' ) ],
			'reopened'      => [ 'success', __( 'The slot is open again: Claude’s next run can write it.', 'meraf-automated-blogger' ) ],
			'slot_planned'  => [ 'success', sprintf( /* translators: %s: the AI provider, such as Claude or Gemini */ __( 'Slot planned. %s writes it with your topic, keyword and notes.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ],
			'slot_cleared'  => [ 'success', __( 'Plan cleared: Claude chooses this slot’s topic again.', 'meraf-automated-blogger' ) ],
			'slot_moved'    => [ 'success', __( 'Slot moved. It’s listed at its new time, and its plan went with it.', 'meraf-automated-blogger' ) ],
			'slot_skipped'  => [ 'success', __( 'Slot skipped: nothing is written for it. You can open it again.', 'meraf-automated-blogger' ) ],
			'slot_added'    => [ 'success', __( 'Slot added. Claude writes for it as for the plan’s other slots.', 'meraf-automated-blogger' ) ],
			'slot_deleted'  => [ 'success', __( 'Slot deleted: it’s off the calendar and its plan. To have it back, add a slot at that moment.', 'meraf-automated-blogger' ) ],
			'slot_error'    => [ 'error', __( 'That slot couldn’t be changed: it may already have its article, or the moment chosen is less than an hour away or taken.', 'meraf-automated-blogger' ) ],
		];
		$why_kept = [ 'slot_error', 'generate_error', 'ai_tested', 'ai_test_failed', 'write_refused' ];
		/**
		 * Filters what the screen says after a handler sent the owner back
		 * with `done=<key>` (MERAF_Blogger_Admin::back()): an extension adds
		 * its own, key => [ type, text, uses_reason ]. Type: success,
		 * warning, error or info. With uses_reason true, the words its
		 * handler kept for one minute (MERAF_Blogger_Admin::SLOT_ERROR) are
		 * shown instead of text.
		 *
		 * @param array<string, array{0: string, 1: string, 2?: bool}> $messages Key => message.
		 */
		$extra = apply_filters( 'meraf_blogger_done_messages', [] );
		foreach ( is_array( $extra ) ? $extra : [] as $key => $message ) {
			if ( is_string( $key ) && ! isset( $messages[ $key ] ) && is_array( $message ) && isset( $message[0], $message[1] ) && in_array( $message[0], [ 'success', 'warning', 'error', 'info' ], true ) ) {
				$messages[ $key ] = [ (string) $message[0], (string) $message[1] ];
				if ( ! empty( $message[2] ) ) {
					$why_kept[] = $key;
				}
			}
		}
		if ( ! isset( $messages[ $done ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- how many keywords an import added, to show; nothing is changed.
		$counts = isset( $_GET['counts'] ) ? array_map( 'intval', explode( '-', sanitize_text_field( wp_unslash( $_GET['counts'] ) ) ) ) : [];
		$text   = $messages[ $done ][1];
		if ( in_array( $done, $why_kept, true ) ) {
			$why = get_transient( self::SLOT_ERROR . get_current_user_id() );
			if ( is_string( $why ) && '' !== $why ) {
				delete_transient( self::SLOT_ERROR . get_current_user_id() );
				$text = $why;
			}
		}
		if ( 'imported' === $done && 3 === count( $counts ) ) {
			$text = sprintf(
				/* translators: 1: keywords added, 2: keywords updated, 3: lines skipped */
				__( 'Keywords imported: %1$d added, %2$d updated, %3$d lines skipped.', 'meraf-automated-blogger' ),
				$counts[0],
				$counts[1],
				$counts[2]
			);
		}

		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $done ][0] ), esc_html( $text ) );
	}
}

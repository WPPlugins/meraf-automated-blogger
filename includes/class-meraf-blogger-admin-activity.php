<?php
/**
 * The Activity tab: each call Claude made and what came of it, connections,
 * and what the website did on its own, kept 90 days.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Activity tab.
 */
final class MERAF_Blogger_Admin_Activity {

	/**
	 * Entries a page unless the person chose another number (owner, 20 Nov
	 * 2026: the list, 200 entries on one page, was getting long).
	 */
	public const PER_PAGE = 20;

	/**
	 * The person's own number, from Screen Options: a user setting, named
	 * as WordPress's `_per_page` options are, so WordPress saves it.
	 */
	public const PER_PAGE_OPTION = 'meraf_blogger_activity_per_page';

	/**
	 * Hooks in: WordPress saves Screen Options in wp-admin/admin.php before
	 * admin_init, so the filter is added when the plugin loads.
	 */
	public static function init(): void {
		add_filter( 'set_screen_option_' . self::PER_PAGE_OPTION, [ self::class, 'save_per_page' ], 10, 3 );
	}

	/**
	 * On the screen's load: "Entries per page" in Screen Options, on the
	 * Activity tab only (the screen's other tabs have nothing to set there).
	 */
	public static function screen_options(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab is open; nothing is changed here.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( 'activity' !== $tab ) {
			return;
		}

		add_screen_option(
			'per_page',
			[
				'label'   => __( 'Entries per page', 'meraf-automated-blogger' ),
				'default' => self::PER_PAGE,
				'option'  => self::PER_PAGE_OPTION,
			]
		);
	}

	/**
	 * What WordPress saves when the person applies Screen Options: it has
	 * checked the form's nonce, and saves nothing when this returns false.
	 *
	 * @param mixed  $keep   WordPress's answer so far: false, nothing saved.
	 * @param string $option The option's name.
	 * @param mixed  $value  The number typed.
	 * @return int|false
	 */
	public static function save_per_page( $keep, string $option, $value ) {
		$value = is_numeric( $value ) ? (int) $value : 0;

		return self::PER_PAGE_OPTION === $option && $value >= 1 && $value <= 999 ? $value : $keep;
	}

	/**
	 * Entries a page for the person signed in.
	 */
	public static function per_page(): int {
		$value = (int) get_user_meta( get_current_user_id(), self::PER_PAGE_OPTION, true );

		return $value >= 1 && $value <= 999 ? $value : self::PER_PAGE;
	}

	/**
	 * Prints the tab, a page at a time.
	 */
	public static function print_tab(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page of the list; nothing is changed here.
		$page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = self::per_page();
		$result   = MERAF_Blogger_Log::page( $page, $per_page );
		$pages    = max( 1, (int) ceil( $result['total'] / $per_page ) );
		if ( $page > $pages ) {
			// A page past the end (fewer entries now, or more a page): the last.
			$page   = $pages;
			$result = MERAF_Blogger_Log::page( $page, $per_page );
		}
		$rows = $result['rows'];
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Activity', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of days */
						__( 'Every step your AI provider takes, what came of it, and what this website did by itself, newest first. Kept for %d days. Screen Options, at the top right, sets how many entries a page shows.', 'meraf-automated-blogger' ),
						MERAF_Blogger_Log::KEEP_DAYS
					)
				);
				?>
			</p>
			<?php if ( [] === $rows ) : ?>
				<p><?php esc_html_e( 'Nothing yet.', 'meraf-automated-blogger' ); ?></p>
			<?php else : ?>
				<div class="mb-table-wrap">
					<table class="widefat striped mb-table">
						<thead>
							<tr>
								<th scope="col" class="mb-col-words"><?php esc_html_e( 'When', 'meraf-automated-blogger' ); ?></th>
								<th scope="col" class="mb-col-words"><?php esc_html_e( 'What', 'meraf-automated-blogger' ); ?></th>
								<th scope="col" class="mb-col-text"><?php esc_html_e( 'Details', 'meraf-automated-blogger' ); ?></th>
								<th scope="col" class="mb-col-words"><?php esc_html_e( 'By', 'meraf-automated-blogger' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td><?php echo esc_html( MERAF_Blogger_Admin_UI::local_time( (string) $row['created_at'] ) ); ?></td>
									<td><?php echo esc_html( self::label( (string) $row['event_name'], MERAF_Blogger_Writer::is_writer( (string) $row['grant_key'] ) ) ); ?></td>
									<td class="mb-col-text">
										<?php
										echo esc_html( self::details( (string) $row['detail'] ) );
										$post_id = (int) $row['post_id'];
										if ( $post_id > 0 && get_post( $post_id ) instanceof WP_Post ) {
											printf( ' <a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $post_id, 'raw' ) ), esc_html( get_the_title( $post_id ) ) );
										}
										?>
									</td>
									<td><?php echo esc_html( self::by( $row ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="mb-pages">
					<span class="mb-pages-count">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of entries */
								_n( '%s entry', '%s entries', $result['total'], 'meraf-automated-blogger' ),
								number_format_i18n( $result['total'] )
							)
						);
						?>
					</span>
					<?php
					if ( $pages > 1 ) {
						echo wp_kses_post(
							paginate_links(
								[
									'base'    => add_query_arg( 'paged', '%#%', MERAF_Blogger::screen_url( [ 'tab' => 'activity' ] ) ),
									'format'  => '',
									'current' => $page,
									'total'   => $pages,
								]
							) ?? ''
						);
					}
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * An event's name in words.
	 *
	 * @param string $event  An event name.
	 * @param bool   $writer Whether the website's own writer did it (1.5.0):
	 *                       the tools' events, in words that don't say Claude.
	 */
	public static function label( string $event, bool $writer = false ): string {
		$by_writer = [
			'tool_reserve_slot'          => __( 'A slot was reserved', 'meraf-automated-blogger' ),
			'tool_reserve_refused'       => __( 'A reservation was refused', 'meraf-automated-blogger' ),
			'tool_submit_post'           => __( 'An article was sent', 'meraf-automated-blogger' ),
			'tool_revise_post'           => __( 'An article was fixed', 'meraf-automated-blogger' ),
			'tool_save_voice_guide'      => __( 'A voice guide was proposed', 'meraf-automated-blogger' ),
			'tool_save_audience_profile' => __( 'Reader groups were proposed', 'meraf-automated-blogger' ),
			'tool_save_words_facts'      => __( 'Words and facts were proposed', 'meraf-automated-blogger' ),
			'tool_save_keyword_ideas'    => __( 'Keywords were proposed', 'meraf-automated-blogger' ),
			'tool_search_media'          => __( 'The Media Library was searched', 'meraf-automated-blogger' ),
		];
		if ( $writer && isset( $by_writer[ $event ] ) ) {
			return $by_writer[ $event ];
		}

		$labels = [
			'connected'                   => __( 'An app was connected', 'meraf-automated-blogger' ),
			'connection_refused'          => __( 'A connection was refused', 'meraf-automated-blogger' ),
			'disconnected'                => __( 'An app was disconnected', 'meraf-automated-blogger' ),
			'client_registered'           => __( 'An app registered itself', 'meraf-automated-blogger' ),
			'clients_pruned'              => __( 'Apps that registered but never connected were let go, to make room', 'meraf-automated-blogger' ),
			'tool_get_brief'              => __( 'Claude read the brief', 'meraf-automated-blogger' ),
			'tool_search_site'            => __( 'Claude searched the website', 'meraf-automated-blogger' ),
			'tool_get_search_performance' => __( 'Claude read Search Console’s numbers', 'meraf-automated-blogger' ),
			'tool_get_keyword_ideas'      => __( 'Claude read your keyword list', 'meraf-automated-blogger' ),
			'tool_get_site_samples'       => __( 'Claude read the website’s own words', 'meraf-automated-blogger' ),
			'tool_save_voice_guide'       => __( 'Claude proposed a voice guide', 'meraf-automated-blogger' ),
			'tool_save_audience_profile'  => __( 'Claude proposed reader groups', 'meraf-automated-blogger' ),
			'tool_search_media'           => __( 'Claude searched the Media Library', 'meraf-automated-blogger' ),
			'tool_reserve_slot'           => __( 'Claude reserved a slot', 'meraf-automated-blogger' ),
			'tool_reserve_refused'        => __( 'A reservation was refused', 'meraf-automated-blogger' ),
			'tool_submit_post'            => __( 'Claude sent an article', 'meraf-automated-blogger' ),
			'tool_revise_post'            => __( 'Claude revised an article', 'meraf-automated-blogger' ),
			'tool_skip_slot'              => __( 'Claude skipped a slot', 'meraf-automated-blogger' ),
			'calls_limited'               => __( 'Too many calls: refused', 'meraf-automated-blogger' ),
			'published'                   => __( 'An article went live', 'meraf-automated-blogger' ),
			'published_late'              => __( 'A late article was published', 'meraf-automated-blogger' ),
			'approved'                    => __( 'An article was approved', 'meraf-automated-blogger' ),
			'slot_freed'                  => __( 'A slot was freed (its article went to the bin)', 'meraf-automated-blogger' ),
			'slot_reopened'               => __( 'A skipped slot was opened again', 'meraf-automated-blogger' ),
			'slot_planned'                => __( 'You planned a slot for Claude', 'meraf-automated-blogger' ),
			'slot_added'                  => __( 'You added a slot', 'meraf-automated-blogger' ),
			'slot_moved'                  => __( 'You moved a slot', 'meraf-automated-blogger' ),
			'slot_skipped_by_owner'       => __( 'You skipped a slot', 'meraf-automated-blogger' ),
			'slot_deleted'                => __( 'You deleted a slot', 'meraf-automated-blogger' ),
			'email_sent'                  => __( 'An email was sent', 'meraf-automated-blogger' ),
			'email_failed'                => __( 'An email couldn’t be sent', 'meraf-automated-blogger' ),
			'plan_saved'                  => __( 'A plan was saved', 'meraf-automated-blogger' ),
			'plan_deleted'                => __( 'A plan was deleted', 'meraf-automated-blogger' ),
			'plan_on'                     => __( 'A plan was switched on', 'meraf-automated-blogger' ),
			'plan_off'                    => __( 'A plan was switched off', 'meraf-automated-blogger' ),
			'profile_accepted'            => __( 'A proposal was accepted', 'meraf-automated-blogger' ),
			'keywords_imported'           => __( 'Keywords were imported', 'meraf-automated-blogger' ),
			'keywords_deleted'            => __( 'Keywords were deleted', 'meraf-automated-blogger' ),
			'title_card_error'            => __( 'A title card couldn’t be made', 'meraf-automated-blogger' ),
			'seo_error'                   => __( 'The SEO plugin refused the fields', 'meraf-automated-blogger' ),
			'mcp_server_error'            => __( 'The MCP server couldn’t start', 'meraf-automated-blogger' ),
			'cache_cleared'               => __( 'Page caches were cleared for an article', 'meraf-automated-blogger' ),
			'indexnow_sent'               => __( 'Search engines were told (IndexNow)', 'meraf-automated-blogger' ),
			'indexnow_failed'             => __( 'IndexNow refused or didn’t answer', 'meraf-automated-blogger' ),
			'tool_save_words_facts'       => __( 'Claude proposed words and facts', 'meraf-automated-blogger' ),
			'tool_save_keyword_ideas'     => __( 'Claude proposed keywords', 'meraf-automated-blogger' ),
			'generate_requested'          => __( 'You asked for a proposal', 'meraf-automated-blogger' ),
			'provider_changed'            => __( 'You changed the AI provider', 'meraf-automated-blogger' ),
			'ai_tested'                   => __( 'You tested the AI provider: it works', 'meraf-automated-blogger' ),
			'ai_test_failed'              => __( 'You tested the AI provider: it didn’t work', 'meraf-automated-blogger' ),
			'writer_asked'                => __( 'You asked for the next article now', 'meraf-automated-blogger' ),
			'writer_started'              => __( 'The website started an article', 'meraf-automated-blogger' ),
			'writer_researched'           => __( 'The website researched an article on the web', 'meraf-automated-blogger' ),
			'writer_done'                 => __( 'The website finished an article', 'meraf-automated-blogger' ),
			'writer_error'                => __( 'A step of an article didn’t work (tried again)', 'meraf-automated-blogger' ),
			'writer_failed'               => __( 'An article couldn’t be written', 'meraf-automated-blogger' ),
			'writer_stopped'              => __( 'An article was stopped', 'meraf-automated-blogger' ),
			'writer_limit'                => __( 'This month’s limit of articles was reached', 'meraf-automated-blogger' ),
			'proposal_error'              => __( 'A proposal’s step didn’t work', 'meraf-automated-blogger' ),
			'profile_restored'            => __( 'You restored the previous version', 'meraf-automated-blogger' ),
		];

		/**
		 * Filters the Activity tab's names for its entries: an extension
		 * names its own kinds (MERAF_Blogger_Log::add()).
		 *
		 * @param array<string, string> $labels Kind => what happened, in plain words.
		 */
		$extra  = apply_filters( 'meraf_blogger_activity_labels', [] );
		$labels = array_merge( is_array( $extra ) ? array_filter( $extra, 'is_string' ) : [], $labels );

		// A kind no part names (an extension's entries, kept 90 days, while it's
		// off) in plain words rather than its code.
		return $labels[ $event ] ?? ucfirst( str_replace( '_', ' ', $event ) );
	}

	/**
	 * An entry's details as short text.
	 *
	 * @param string $json The stored details.
	 */
	private static function details( string $json ): string {
		$detail = json_decode( $json, true );
		if ( ! is_array( $detail ) ) {
			return '';
		}

		$parts = [];
		foreach ( $detail as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
			}
			if ( '' === (string) $value ) {
				continue;
			}
			$parts[] = str_replace( '_', ' ', (string) $key ) . ': ' . mb_substr( (string) $value, 0, 200 );
		}

		return implode( '; ', $parts );
	}

	/**
	 * Who did it: the app, or the person signed in.
	 *
	 * @param array<string, mixed> $row A log row.
	 */
	private static function by( array $row ): string {
		if ( MERAF_Blogger_Writer::is_writer( (string) $row['grant_key'] ) ) {
			/* translators: %s: an AI's name, such as OpenAI */
			return sprintf( __( '%s, through this website', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name( substr( (string) $row['grant_key'], 3 ) ) );
		}

		$grant = MERAF_Blogger_Tokens::grant( (string) $row['grant_key'] );
		if ( null !== $grant ) {
			return (string) $grant['client_name'];
		}

		$user = (int) $row['user_id'] > 0 ? get_userdata( (int) $row['user_id'] ) : false;

		return $user ? $user->display_name : __( 'This website', 'meraf-automated-blogger' );
	}
}

<?php
/**
 * The Keywords tab: how focus keywords are chosen, the owner's own list
 * (pasted or imported from an SEO tool's export) and the register of
 * keywords already written for.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Keywords tab.
 */
final class MERAF_Blogger_Admin_Keywords {

	/**
	 * The largest file an import reads.
	 */
	public const MAX_FILE = 2 * MB_IN_BYTES;

	/**
	 * Rows per page.
	 */
	public const PER_PAGE = 50;

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_keywords_import', [ self::class, 'import' ] );
		add_action( 'admin_post_meraf_blogger_keywords_delete', [ self::class, 'delete' ] );
		add_action( 'admin_post_meraf_blogger_keywords_proposal', [ self::class, 'proposal' ] );
	}

	/**
	 * Adds the ticked keywords Claude proposed, or discards the proposal.
	 */
	public static function proposal(): void {
		check_admin_referer( 'meraf_blogger_keywords_proposal' );
		MERAF_Blogger_Admin::require_capability();

		// The proposal the page showed, or nothing: a newer one would be
		// discarded unread, or its keywords picked by the old one's positions.
		$seal = isset( $_POST['seal'] ) ? sanitize_key( wp_unslash( $_POST['seal'] ) ) : '';
		if ( '' === $seal || MERAF_Blogger_Keywords::seal() !== $seal ) {
			MERAF_Blogger_Admin::back( 'keywords', 'proposal_changed', 'mb-keyword-proposal' );
		}

		if ( ! empty( $_POST['discard'] ) ) {
			delete_option( MERAF_Blogger_Keywords::PROPOSAL );
			MERAF_Blogger_Admin::back( 'keywords', 'discarded' );
		}

		$ticked = isset( $_POST['ticked'] ) && is_array( $_POST['ticked'] ) ? array_map( 'absint', wp_unslash( $_POST['ticked'] ) ) : [];
		$added  = MERAF_Blogger_Keywords::accept_proposal( $ticked );

		MERAF_Blogger_Admin::back( 'keywords', 'imported', '', [ 'counts' => $added . '-0-0' ] );
	}

	/**
	 * Imports pasted keywords or an uploaded export.
	 */
	public static function import(): void {
		check_admin_referer( 'meraf_blogger_keywords_import' );
		MERAF_Blogger_Admin::require_capability();

		$plan_id = isset( $_POST['plan_id'] ) ? max( 0, (int) $_POST['plan_id'] ) : 0;
		$text    = isset( $_POST['keywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keywords'] ) ) : '';

		// An uploaded file is only read, never kept: its text goes into the
		// list. The file's own encoding is converted by the import.
		if ( isset( $_FILES['file']['tmp_name'], $_FILES['file']['size'], $_FILES['file']['error'] ) && UPLOAD_ERR_OK === (int) $_FILES['file']['error'] ) {
			$tmp  = sanitize_text_field( (string) $_FILES['file']['tmp_name'] );
			$size = (int) $_FILES['file']['size'];
			if ( $size > 0 && $size <= self::MAX_FILE && is_uploaded_file( $tmp ) ) {
				$files    = MERAF_Blogger_Presets::filesystem();
				$contents = $files ? $files->get_contents( $tmp ) : false;
				if ( is_string( $contents ) ) {
					$text .= "\n" . $contents;
				}
			}
		}

		if ( '' === trim( $text ) ) {
			MERAF_Blogger_Admin::back( 'keywords', 'import_empty' );
		}

		$counts = MERAF_Blogger_Keywords::import( $text, $plan_id );
		MERAF_Blogger_Log::add( 'keywords_imported', $counts );

		MERAF_Blogger_Admin::back( 'keywords', 'imported', '', [ 'counts' => $counts['added'] . '-' . $counts['updated'] . '-' . $counts['skipped'] ] );
	}

	/**
	 * Deletes keywords from the list.
	 */
	public static function delete(): void {
		check_admin_referer( 'meraf_blogger_keywords_delete' );
		MERAF_Blogger_Admin::require_capability();

		$all = ! empty( $_POST['all'] );
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : [];
		if ( $all || [] !== $ids ) {
			$deleted = MERAF_Blogger_Keywords::delete( $all ? [] : $ids );
			MERAF_Blogger_Log::add( 'keywords_deleted', [ 'rows' => $deleted ] );
		}

		MERAF_Blogger_Admin::back( 'keywords', 'keywords_gone' );
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which page of the list and what to search for; nothing is changed.
		$page   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$plans = [ '0' => __( 'Any plan', 'meraf-automated-blogger' ) ];
		foreach ( MERAF_Blogger_Plans::all() as $plan ) {
			$plans[ (string) $plan['id'] ] = $plan['name'];
		}
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'How focus keywords are chosen', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				echo esc_html( sprintf( __( 'Each article targets one search. %s chooses it from three sources, in the order each plan sets:', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
				?>
			</p>
			<ol>
				<li>
					<strong><?php esc_html_e( 'Search Console', 'meraf-automated-blogger' ); ?></strong>:
					<?php
					echo MERAF_Blogger_Search_Console::available()
						? esc_html__( 'the searches your website already appears for, on pages 1 to 3 below the top places. Site Kit by Google is active, so they’re read.', 'meraf-automated-blogger' )
						: esc_html__( 'the searches your website already appears for. Install and connect Site Kit by Google to use them.', 'meraf-automated-blogger' );
					?>
					<?php if ( MERAF_Blogger_Search_Console::available() ) : ?>
						<?php $read = MERAF_Blogger_Search_Console::read_at(); ?>
						<?php if ( $read > 0 ) : ?>
							<?php
							/* translators: %s: a date and time */
							echo esc_html( sprintf( __( 'Last read on %s. Site Kit gives them only to someone signed in, so they’re read again whenever Claude connects or you open these screens, and the website’s own writer uses the last ones read.', 'meraf-automated-blogger' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $read ) ) );
							?>
						<?php else : ?>
							<?php esc_html_e( 'Site Kit hasn’t given them to your account yet. Open Site Kit and check you’re signed in with Google there and Search Console is connected.', 'meraf-automated-blogger' ); ?>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=googlesitekit-dashboard' ) ); ?>"><?php esc_html_e( 'Open Site Kit', 'meraf-automated-blogger' ); ?></a>
						<?php endif; ?>
					<?php endif; ?>
				</li>
				<li><strong><?php esc_html_e( 'Your keyword list', 'meraf-automated-blogger' ); ?></strong>: <?php esc_html_e( 'below, from your SEO tool or your own ideas.', 'meraf-automated-blogger' ); ?></li>
				<li><strong><?php esc_html_e( 'Research on the web', 'meraf-automated-blogger' ); ?></strong>: <?php esc_html_e( 'what people in your niche search for, which pages rank now, and what those pages leave unanswered.', 'meraf-automated-blogger' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'The website never accepts a second article for a keyword it already has one for. Nothing can promise a ranking: the aim is real demand, a fair chance to compete, and the best answer.', 'meraf-automated-blogger' ); ?></p>
		</div>

		<div class="mb-card" id="mb-add-keywords">
			<h2><?php esc_html_e( 'Add keywords', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				echo esc_html( sprintf( __( 'Let %s research them: what your readers search for now, trending topics, the keywords your competitors rank for, and where your website can compete. Its proposal appears below for you to tick into your list.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
				?>
			</p>
			<?php MERAF_Blogger_Generate::print_button( 'keywords' ); ?>
			<p><?php esc_html_e( 'Or add your own: paste one keyword per line, or choose an export from Ahrefs, Semrush or Google’s Keyword Planner (CSV or tab-separated, up to 2 MB). Columns are found by their headings: keyword, volume, difficulty, intent and priority. Keywords already in the list are updated.', 'meraf-automated-blogger' ); ?></p>
			<?php
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_keywords_import', [], true );
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::textarea( 'keywords', __( 'Keywords', 'meraf-automated-blogger' ), '', '', 5 );
			MERAF_Blogger_Admin_UI::row_open( __( 'Or a file', 'meraf-automated-blogger' ), 'mb-keywords-file' );
			?>
			<input type="file" id="mb-keywords-file" name="file" accept=".csv,.tsv,.txt,text/csv,text/plain">
			<?php
			MERAF_Blogger_Admin_UI::row_close();
			MERAF_Blogger_Admin_UI::select( 'plan_id', __( 'For', 'meraf-automated-blogger' ), '0', $plans );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Add to the list', 'meraf-automated-blogger' ) );
			?>
		</div>

		<?php self::print_proposal( $plans ); ?>

		<?php self::print_list( $page, $search, $plans ); ?>
		<?php self::print_used(); ?>
		<?php
		MERAF_Blogger_Generate::print_dialog();
	}

	/**
	 * Claude's proposed keywords, each to tick into the list.
	 *
	 * @param array<string, string> $plans Plan names by id.
	 */
	private static function print_proposal( array $plans ): void {
		$proposal = MERAF_Blogger_Keywords::proposal();
		$keywords = (array) ( $proposal['keywords'] ?? [] );
		if ( [] === $keywords && '' === (string) ( $proposal['summary'] ?? '' ) ) {
			return;
		}
		?>
		<div class="mb-card" id="mb-keyword-proposal">
			<h2><?php esc_html_e( 'Proposed keywords', 'meraf-automated-blogger' ); ?></h2>
			<?php MERAF_Blogger_Admin_Writing::print_proposed_by( $proposal ); ?>
			<?php if ( '' !== (string) ( $proposal['summary'] ?? '' ) ) : ?>
				<details class="mb-research">
					<summary><?php esc_html_e( 'Research notes', 'meraf-automated-blogger' ); ?></summary>
					<pre class="mb-proposal-text"><?php echo esc_html( (string) $proposal['summary'] ); ?></pre>
				</details>
			<?php endif; ?>
			<p><?php esc_html_e( 'Untick any you don’t want, then add the rest to your list. Volume and difficulty show only where real figures were found.', 'meraf-automated-blogger' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="meraf_blogger_keywords_proposal">
				<input type="hidden" name="seal" value="<?php echo esc_attr( MERAF_Blogger_Keywords::seal() ); ?>">
				<?php wp_nonce_field( 'meraf_blogger_keywords_proposal' ); ?>
				<div class="mb-table-wrap">
					<table class="widefat striped mb-table">
						<thead>
							<tr>
								<td class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Add', 'meraf-automated-blogger' ); ?></span></td>
								<th scope="col" class="mb-col-words"><?php esc_html_e( 'Keyword', 'meraf-automated-blogger' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Intent', 'meraf-automated-blogger' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Priority', 'meraf-automated-blogger' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Volume', 'meraf-automated-blogger' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Difficulty', 'meraf-automated-blogger' ); ?></th>
								<th scope="col" class="mb-col-words"><?php esc_html_e( 'Plan', 'meraf-automated-blogger' ); ?></th>
								<th scope="col" class="mb-col-text"><?php esc_html_e( 'Why', 'meraf-automated-blogger' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $keywords as $index => $row ) : ?>
								<tr>
									<th scope="row" class="check-column">
										<input type="checkbox" name="ticked[]" value="<?php echo esc_attr( (string) $index ); ?>" id="mb-kp-<?php echo esc_attr( (string) $index ); ?>" checked>
										<label for="mb-kp-<?php echo esc_attr( (string) $index ); ?>" class="screen-reader-text"><?php echo esc_html( (string) $row['keyword'] ); ?></label>
									</th>
									<td><?php echo esc_html( (string) $row['keyword'] ); ?></td>
									<td><?php echo esc_html( (string) $row['intent'] ); ?></td>
									<td><?php echo (int) $row['priority'] > 0 ? esc_html( (string) $row['priority'] ) : ''; ?></td>
									<td><?php echo null === $row['volume'] ? '' : esc_html( number_format_i18n( (int) $row['volume'] ) ); ?></td>
									<td><?php echo null === $row['difficulty'] ? '' : esc_html( (string) $row['difficulty'] ); ?></td>
									<td><?php echo esc_html( $plans[ (string) $row['plan_id'] ] ?? '' ); ?></td>
									<td class="mb-col-text"><?php echo esc_html( (string) $row['reason'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="mb-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Add the ticked keywords to my list', 'meraf-automated-blogger' ); ?></button>
					<button type="submit" class="button" name="discard" value="1"><?php esc_html_e( 'Discard', 'meraf-automated-blogger' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * The owner's list, a page at a time.
	 *
	 * @param int                   $page   The page.
	 * @param string                $search Words to search for.
	 * @param array<string, string> $plans  Plan names by id.
	 */
	private static function print_list( int $page, string $search, array $plans ): void {
		$result = MERAF_Blogger_Keywords::page( $page, self::PER_PAGE, $search );
		$used   = MERAF_Blogger_Keywords::used_set();
		$pages  = max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) );
		?>
		<div class="mb-card">
			<h2>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of keywords */
						__( 'Your keyword list (%s)', 'meraf-automated-blogger' ),
						number_format_i18n( $result['total'] )
					)
				);
				?>
			</h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="mb-search">
				<input type="hidden" name="page" value="<?php echo esc_attr( MERAF_Blogger::PAGE ); ?>">
				<input type="hidden" name="tab" value="keywords">
				<label for="mb-keyword-search" class="screen-reader-text"><?php esc_html_e( 'Search keywords', 'meraf-automated-blogger' ); ?></label>
				<input type="search" id="mb-keyword-search" name="s" value="<?php echo esc_attr( $search ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'meraf-automated-blogger' ); ?></button>
			</form>

			<?php if ( [] === $result['rows'] ) : ?>
				<p><?php esc_html_e( 'No keywords in the list.', 'meraf-automated-blogger' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="meraf_blogger_keywords_delete">
					<?php wp_nonce_field( 'meraf_blogger_keywords_delete' ); ?>
					<div class="mb-table-wrap">
						<table class="widefat striped mb-table">
							<thead>
								<tr>
									<td class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'meraf-automated-blogger' ); ?></span></td>
									<th scope="col" class="mb-col-words"><?php esc_html_e( 'Keyword', 'meraf-automated-blogger' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Volume', 'meraf-automated-blogger' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Difficulty', 'meraf-automated-blogger' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Intent', 'meraf-automated-blogger' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Priority', 'meraf-automated-blogger' ); ?></th>
									<th scope="col" class="mb-col-words"><?php esc_html_e( 'Plan', 'meraf-automated-blogger' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Written', 'meraf-automated-blogger' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $result['rows'] as $row ) : ?>
									<tr>
										<th scope="row" class="check-column">
											<input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" id="mb-kw-<?php echo esc_attr( (string) $row['id'] ); ?>">
											<label for="mb-kw-<?php echo esc_attr( (string) $row['id'] ); ?>" class="screen-reader-text"><?php echo esc_html( (string) $row['keyword'] ); ?></label>
										</th>
										<td><?php echo esc_html( (string) $row['keyword'] ); ?></td>
										<td><?php echo null === $row['volume'] ? '' : esc_html( number_format_i18n( (int) $row['volume'] ) ); ?></td>
										<td><?php echo null === $row['difficulty'] ? '' : esc_html( (string) $row['difficulty'] ); ?></td>
										<td><?php echo esc_html( (string) $row['intent'] ); ?></td>
										<td><?php echo (int) $row['priority'] > 0 ? esc_html( (string) $row['priority'] ) : ''; ?></td>
										<td><?php echo esc_html( $plans[ (string) $row['plan_id'] ] ?? '' ); ?></td>
										<td><?php echo isset( $used[ (string) $row['keyword_norm'] ] ) ? esc_html__( 'Yes', 'meraf-automated-blogger' ) : ''; ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<p class="mb-actions">
						<button type="submit" class="button"><?php esc_html_e( 'Delete the ticked keywords', 'meraf-automated-blogger' ); ?></button>
						<button type="submit" class="button button-link-delete" name="all" value="1" data-mb-confirm="<?php esc_attr_e( 'Delete every keyword in your list? Articles already written keep theirs.', 'meraf-automated-blogger' ); ?>"><?php esc_html_e( 'Delete the whole list', 'meraf-automated-blogger' ); ?></button>
					</p>
				</form>
				<?php if ( $pages > 1 ) : ?>
					<p class="mb-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								[
									'base'    => add_query_arg( 'paged', '%#%', MERAF_Blogger::screen_url( [ 'tab' => 'keywords', 's' => $search ] ) ),
									'format'  => '',
									'current' => $page,
									'total'   => $pages,
								]
							) ?? ''
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Keywords already written for.
	 */
	private static function print_used(): void {
		$used = MERAF_Blogger_Keywords::used_list( 50 );
		?>
		<div class="mb-card">
			<h2><?php esc_html_e( 'Keywords already written for', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'Each has its article; the website refuses a second one for the same search. Moving an article to the bin frees its keyword.', 'meraf-automated-blogger' ); ?></p>
			<?php if ( [] === $used ) : ?>
				<p><?php esc_html_e( 'None yet.', 'meraf-automated-blogger' ); ?></p>
			<?php else : ?>
				<ul class="mb-list">
					<?php foreach ( $used as $item ) : ?>
						<li>
							<strong><?php echo esc_html( $item['keyword'] ); ?></strong>:
							<?php if ( '' !== $item['url'] ) : ?>
								<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $item['title'] ); ?>
							<?php endif; ?>
							<span class="description"><?php echo esc_html( $item['date'] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}
}

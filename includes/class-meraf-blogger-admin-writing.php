<?php
/**
 * The Writing tab: the website, its voice and readers (with Claude's
 * proposals to accept), its words and facts, and its links and call to
 * action. What the owner writes here always wins.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Writing tab.
 */
final class MERAF_Blogger_Admin_Writing {

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_profile', [ self::class, 'profile' ] );
	}

	/**
	 * Accepts, discards or saves the voice guide, the reader groups or the
	 * words and facts.
	 */
	public static function profile(): void {
		check_admin_referer( 'meraf_blogger_profile' );
		MERAF_Blogger_Admin::require_capability();

		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$anchor = str_contains( $do, 'voice' ) ? 'mb-voice' : ( str_contains( $do, 'words' ) ? 'mb-words' : 'mb-audience' );
		$done   = 'saved';

		// What acts on a proposal acts on the one the page showed, or not at
		// all: a run's newer proposal was accepted unread in its place
		// (review, 27 Nov 2026).
		$part = [
			'accept_voice'     => 'voice',
			'discard_voice'    => 'voice',
			'accept_audience'  => 'audience',
			'discard_audience' => 'audience',
			'add_words'        => 'words',
			'replace_words'    => 'words',
			'discard_words'    => 'words',
		][ $do ] ?? '';
		if ( '' !== $part ) {
			$seal = isset( $_POST['seal'] ) ? sanitize_key( wp_unslash( $_POST['seal'] ) ) : '';
			if ( '' === $seal || MERAF_Blogger_Profile::seal( $part ) !== $seal ) {
				MERAF_Blogger_Admin::back( 'writing', 'proposal_changed', $anchor );
			}
		}

		switch ( $do ) {
			case 'accept_voice':
				MERAF_Blogger_Profile::accept( 'voice' );
				$done = 'accepted';
				break;
			case 'accept_audience':
				MERAF_Blogger_Profile::accept( 'audience' );
				$done = 'accepted';
				break;
			case 'replace_words':
			case 'add_words':
				MERAF_Blogger_Profile::accept_words( 'add_words' === $do ? 'add' : 'replace' );
				$done = 'accepted';
				break;
			case 'discard_voice':
				MERAF_Blogger_Profile::discard( 'voice' );
				$done = 'discarded';
				break;
			case 'discard_audience':
				MERAF_Blogger_Profile::discard( 'audience' );
				$done = 'discarded';
				break;
			case 'discard_words':
				MERAF_Blogger_Profile::discard( 'words' );
				$done = 'discarded';
				break;
			case 'restore_voice':
			case 'restore_audience':
				$done = MERAF_Blogger_Profile::restore( 'restore_voice' === $do ? 'voice' : 'audience' ) ? 'restored' : 'saved';
				break;
			case 'save_voice':
				MERAF_Blogger_Profile::save_voice( isset( $_POST['voice_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['voice_text'] ) ) : '' );
				break;
			case 'save_groups':
				$groups = isset( $_POST['groups'] ) && is_array( $_POST['groups'] ) ? map_deep( wp_unslash( $_POST['groups'] ), 'sanitize_textarea_field' ) : [];
				MERAF_Blogger_Profile::save_groups( array_values( array_filter( $groups, 'is_array' ) ) );
				break;
		}

		MERAF_Blogger_Admin::back( 'writing', $done, $anchor );
	}

	/**
	 * Opens a form that acts on a waiting proposal, with its fingerprint
	 * (MERAF_Blogger_Profile::seal()): profile() changes nothing if the
	 * proposal changed since this page was printed.
	 *
	 * @param string $action What the form does, e.g. accept_voice.
	 * @param string $part   voice, audience or words.
	 */
	private static function open_proposal_form( string $action, string $part ): void {
		MERAF_Blogger_Admin_UI::open_form(
			'meraf_blogger_profile',
			[
				'do'   => $action,
				'seal' => MERAF_Blogger_Profile::seal( $part ),
			]
		);
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		$settings = MERAF_Blogger_Settings::all();

		self::print_website( $settings );
		self::print_voice( $settings );
		self::print_profile();
		self::print_words( $settings );
		self::print_links( $settings );
		MERAF_Blogger_Generate::print_dialog();
	}

	/**
	 * The website: its type, what it offers, who it's for.
	 *
	 * @param array<string, mixed> $settings The settings.
	 */
	private static function print_website( array $settings ): void {
		$types = [ '' => __( 'Choose one…', 'meraf-automated-blogger' ) ];
		foreach ( array_keys( MERAF_Blogger_Presets::all() ) as $key ) {
			$types[ $key ] = MERAF_Blogger_Presets::label( $key );
		}
		?>
		<div class="mb-card" id="mb-website">
			<h2><?php esc_html_e( 'Your website', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				echo esc_html( sprintf( __( '%s reads all of this before every article. Plain sentences work best: write as you would to a new writer on your team.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
				?>
			</p>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'website',
					'tab'     => 'writing',
					'anchor'  => 'mb-website',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::select( 'site_type', __( 'Website type', 'meraf-automated-blogger' ), (string) $settings['site_type'], $types, __( 'It suggests a voice, the cautions that suit your field, and the article types new plans start with. Everything stays editable.', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'apply_preset', __( 'Fill in the voice, cautions and review mode from this type', 'meraf-automated-blogger' ), false, __( 'Replaces what’s in those fields now. Leave it unticked to keep yours.', 'meraf-automated-blogger' ), __( 'Use the type’s settings', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::textarea( 'about', __( 'What the website is and offers', 'meraf-automated-blogger' ), (string) $settings['about'], __( 'Its products or services, what makes them different, and what a visitor can do here.', 'meraf-automated-blogger' ), 4 );
			MERAF_Blogger_Admin_UI::textarea(
				'readers',
				__( 'Who it’s for', 'meraf-automated-blogger' ),
				(string) $settings['readers'],
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				sprintf( __( 'Your customers in your own words. %s can propose detailed reader groups too (below).', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
				3
			);
			MERAF_Blogger_Admin_UI::text( 'region', __( 'Where it operates', 'meraf-automated-blogger' ), (string) $settings['region'], __( 'A country, region or town: for spelling, prices, rules and local searches. Empty: anywhere.', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::select( 'language', __( 'Language of the articles', 'meraf-automated-blogger' ), (string) $settings['language'], MERAF_Blogger_Admin_Plans::languages(), __( 'A plan can choose another.', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}

	/**
	 * The voice settings the owner writes.
	 *
	 * @param array<string, mixed> $settings The settings.
	 */
	private static function print_voice( array $settings ): void {
		?>
		<div class="mb-card" id="mb-voice-settings">
			<h2><?php esc_html_e( 'How it sounds', 'meraf-automated-blogger' ); ?></h2>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'voice',
					'tab'     => 'writing',
					'anchor'  => 'mb-voice-settings',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::textarea( 'tone', __( 'Tone', 'meraf-automated-blogger' ), (string) $settings['tone'], __( 'For example: “Warm, plain and practical: someone who has run many events helping a reader plan theirs.”', 'meraf-automated-blogger' ), 3 );
			MERAF_Blogger_Admin_UI::radios(
				'point_of_view',
				__( 'Who is speaking', 'meraf-automated-blogger' ),
				(string) $settings['point_of_view'],
				[
					'we_you'  => [ 'label' => __( '“We” (your team) to “you” (the reader)', 'meraf-automated-blogger' ) ],
					'i_you'   => [
						'label' => __( '“I” to “you”', 'meraf-automated-blogger' ),
						'help'  => __( 'Only when the author is a real person who stands behind it.', 'meraf-automated-blogger' ),
					],
					'neutral' => [ 'label' => __( 'Neutral, to “you”', 'meraf-automated-blogger' ) ],
				]
			);
			MERAF_Blogger_Admin_UI::radios(
				'reading_level',
				__( 'Reading level', 'meraf-automated-blogger' ),
				(string) $settings['reading_level'],
				[
					'plain'   => [ 'label' => __( 'Plain: anyone can read it', 'meraf-automated-blogger' ) ],
					'general' => [ 'label' => __( 'General: an adult reader, jargon explained', 'meraf-automated-blogger' ) ],
					'expert'  => [ 'label' => __( 'Expert: readers who know the field', 'meraf-automated-blogger' ) ],
				]
			);
			MERAF_Blogger_Admin_UI::select(
				'spelling',
				__( 'Spelling', 'meraf-automated-blogger' ),
				(string) $settings['spelling'],
				[
					'auto'   => __( 'As the language and region suggest', 'meraf-automated-blogger' ),
					'us'     => __( 'American English', 'meraf-automated-blogger' ),
					'uk'     => __( 'British English (-ise)', 'meraf-automated-blogger' ),
					'oxford' => __( 'British English with -ize (organize, colour)', 'meraf-automated-blogger' ),
				]
			);
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}

	/**
	 * The voice guide and reader groups: Claude's proposals and the
	 * accepted versions.
	 */
	private static function print_profile(): void {
		$profile = MERAF_Blogger_Profile::all();
		$voice   = $profile['voice'];
		$readers = $profile['audience'];
		?>
		<div class="mb-card" id="mb-voice">
			<h2><?php esc_html_e( 'Voice guide', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				echo esc_html( sprintf( __( 'How your brand sounds, its habits, and examples in its voice. %s proposes one after studying your website, your market and your competitors; you read it, change it if you like, and accept it. Until then, articles use your settings above.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
				?>
			</p>
			<?php MERAF_Blogger_Generate::print_button( 'voice' ); ?>
			<?php self::print_saved_by_schedule( 'voice', $voice ); ?>

			<?php if ( is_array( $voice['proposed'] ) ) : ?>
				<div class="mb-proposal">
					<?php self::print_proposed_by( $voice['proposed'] ); ?>
					<pre class="mb-proposal-text"><?php echo esc_html( (string) $voice['proposed']['text'] ); ?></pre>
					<p class="description"><?php esc_html_e( 'Accept it to use it from the next run; you can change any word afterwards. Accepting replaces the guide you have now.', 'meraf-automated-blogger' ); ?></p>
					<div class="mb-row-actions">
						<?php
						self::open_proposal_form( 'accept_voice', 'voice' );
						MERAF_Blogger_Admin_UI::close_form( __( 'Accept this voice guide', 'meraf-automated-blogger' ) );
						self::open_proposal_form( 'discard_voice', 'voice' );
						MERAF_Blogger_Admin_UI::close_form( __( 'Discard', 'meraf-automated-blogger' ), 'button' );
						?>
					</div>
				</div>
			<?php endif; ?>

			<?php
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_profile', [ 'do' => 'save_voice' ] );
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::textarea(
				'voice_text',
				__( 'Your voice guide', 'meraf-automated-blogger' ),
				MERAF_Blogger_Profile::voice_text(),
				is_array( $voice['accepted'] )
					/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
					? sprintf( __( '%s follows this in every article. Empty it to go back to the settings above.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() )
					/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
					: sprintf( __( 'Empty for now. Generate one with %s, or write your own.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
				12
			);
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save the voice guide', 'meraf-automated-blogger' ) );
			?>
		</div>

		<div class="mb-card" id="mb-audience">
			<h2><?php esc_html_e( 'Your readers', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'Two to five groups of readers, each with what they want, what worries them, the questions they ask and the words they use. Each article is written for one group, in turn, so none is forgotten.', 'meraf-automated-blogger' ); ?></p>
			<?php MERAF_Blogger_Generate::print_button( 'readers' ); ?>
			<?php self::print_saved_by_schedule( 'audience', $readers ); ?>

			<?php if ( is_array( $readers['proposed'] ) ) : ?>
				<div class="mb-proposal">
					<?php self::print_proposed_by( $readers['proposed'] ); ?>
					<?php foreach ( (array) $readers['proposed']['groups'] as $group ) : ?>
						<h4><?php echo esc_html( (string) $group['name'] ); ?></h4>
						<pre class="mb-proposal-text"><?php echo esc_html( (string) $group['text'] ); ?></pre>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Accepting replaces the groups you have now; you can change them afterwards.', 'meraf-automated-blogger' ); ?></p>
					<div class="mb-row-actions">
						<?php
						self::open_proposal_form( 'accept_audience', 'audience' );
						MERAF_Blogger_Admin_UI::close_form( __( 'Accept these readers', 'meraf-automated-blogger' ) );
						self::open_proposal_form( 'discard_audience', 'audience' );
						MERAF_Blogger_Admin_UI::close_form( __( 'Discard', 'meraf-automated-blogger' ), 'button' );
						?>
					</div>
				</div>
			<?php endif; ?>

			<?php
			$groups = is_array( $readers['accepted'] ) ? array_values( (array) $readers['accepted']['groups'] ) : [];
			MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_profile', [ 'do' => 'save_groups' ] );
			if ( [] === $groups ) {
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				printf( '<p class="description">%s</p>', esc_html( sprintf( __( 'No groups yet: articles are written for the readers you describe under “Who it’s for”. Generate them with %s, or add a group here.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) ) );
			}
			$rows = array_slice( array_merge( $groups, [ [ 'key' => '', 'name' => '', 'text' => '' ] ] ), 0, MERAF_Blogger_Profile::MAX_GROUPS );
			foreach ( $rows as $index => $group ) {
				printf( '<h3 class="mb-group-title">%s</h3>', '' === $group['name'] ? esc_html__( 'Add a group', 'meraf-automated-blogger' ) : esc_html( (string) $group['name'] ) );
				printf( '<input type="hidden" name="groups[%1$d][key]" value="%2$s">', (int) $index, esc_attr( (string) $group['key'] ) );
				MERAF_Blogger_Admin_UI::table_open();
				MERAF_Blogger_Admin_UI::text( 'groups[' . $index . '][name]', __( 'Name', 'meraf-automated-blogger' ), (string) $group['name'], '' === $group['name'] ? __( 'Empty a group’s name to remove it.', 'meraf-automated-blogger' ) : '' );
				MERAF_Blogger_Admin_UI::textarea( 'groups[' . $index . '][text]', __( 'About them', 'meraf-automated-blogger' ), (string) $group['text'], '', 6 );
				MERAF_Blogger_Admin_UI::table_close();
			}
			MERAF_Blogger_Admin_UI::close_form( __( 'Save the readers', 'meraf-automated-blogger' ) );
			?>

			<?php if ( ! MERAF_Blogger_Providers::uses_api() ) : ?>
				<h3><?php esc_html_e( 'Or ask Claude in a chat yourself', 'meraf-automated-blogger' ); ?></h3>
				<p><?php esc_html_e( 'This prompt learns your voice and your readers together. Claude’s two proposals appear on this page for you to accept.', 'meraf-automated-blogger' ); ?></p>
				<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-learn-prompt', MERAF_Blogger_Guide::learn_prompt(), true ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * After scheduled research saved a voice guide or reader groups by
	 * itself (1.6.0): when, and the button that puts back what it replaced.
	 *
	 * @param string               $part voice or audience.
	 * @param array<string, mixed> $now  The part: proposed, accepted, previous.
	 */
	private static function print_saved_by_schedule( string $part, array $now ): void {
		if ( ! is_array( $now['accepted'] ) || empty( $now['accepted']['auto'] ) ) {
			return;
		}
		?>
		<div class="notice notice-info inline">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: date and time */
						'voice' === $part ? __( 'Scheduled research updated this voice guide on %s, as you chose in Settings.', 'meraf-automated-blogger' ) : __( 'Scheduled research updated these reader groups on %s, as you chose in Settings.', 'meraf-automated-blogger' ),
						MERAF_Blogger_Admin_UI::when( (int) ( $now['accepted']['at'] ?? 0 ) )
					)
				);
				?>
				<?php if ( is_array( $now['previous'] ) ) : ?>
					<?php esc_html_e( 'To go back to the version before, restore it: it then counts as yours, and scheduled research never replaces it by itself.', 'meraf-automated-blogger' ); ?>
				<?php endif; ?>
			</p>
			<?php
			if ( is_array( $now['previous'] ) ) {
				MERAF_Blogger_Admin_UI::open_form( 'meraf_blogger_profile', [ 'do' => 'voice' === $part ? 'restore_voice' : 'restore_audience' ] );
				MERAF_Blogger_Admin_UI::close_form( __( 'Restore the previous version', 'meraf-automated-blogger' ), 'button' );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Words to use and avoid, and the facts Claude may state.
	 *
	 * @param array<string, mixed> $settings The settings.
	 */
	private static function print_words( array $settings ): void {
		$proposal = MERAF_Blogger_Profile::all()['words']['proposed'];
		?>
		<div class="mb-card" id="mb-words">
			<h2><?php esc_html_e( 'Words and facts', 'meraf-automated-blogger' ); ?></h2>
			<p>
				<?php
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				echo esc_html( sprintf( __( 'The words your brand uses and avoids, what articles may say about your business, and what they must never claim. %s can propose them from your own pages and research of your market.', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ) );
				?>
			</p>
			<?php MERAF_Blogger_Generate::print_button( 'words' ); ?>

			<?php if ( is_array( $proposal ) ) : ?>
				<div class="mb-proposal">
					<?php self::print_proposed_by( $proposal ); ?>
					<?php
					$parts = [
						'words_to_use' => __( 'Words to use', 'meraf-automated-blogger' ),
						'words_never'  => __( 'Words never to use', 'meraf-automated-blogger' ),
						'facts'        => __( 'Facts articles may state about you', 'meraf-automated-blogger' ),
						'claims_never' => __( 'Claims never to make', 'meraf-automated-blogger' ),
						'cautions'     => __( 'Cautions for your field', 'meraf-automated-blogger' ),
					];
					foreach ( $parts as $field => $heading ) :
						$lines = array_map( 'strval', (array) ( $proposal[ $field ] ?? [] ) );
						if ( [] === $lines ) {
							continue;
						}
						?>
						<h4><?php echo esc_html( $heading ); ?></h4>
						<ul class="mb-list">
							<?php foreach ( $lines as $line ) : ?>
								<li><?php echo esc_html( $line ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
					<?php if ( '' !== (string) ( $proposal['summary'] ?? '' ) ) : ?>
						<details class="mb-research">
							<summary><?php esc_html_e( 'Research notes', 'meraf-automated-blogger' ); ?></summary>
							<pre class="mb-proposal-text"><?php echo esc_html( (string) $proposal['summary'] ); ?></pre>
						</details>
					<?php endif; ?>
					<?php if ( ! empty( $proposal['new_only'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'Scheduled research: only the lines your lists haven’t got. Check each fact against your business before you use it: articles may state them. “Add these to mine” keeps all your lines and adds these.', 'meraf-automated-blogger' ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Check each fact against your business before you use it: articles may state them. “Add these to mine” keeps your lines and adds the proposal’s new ones; “Replace mine” swaps each list the proposal filled.', 'meraf-automated-blogger' ); ?></p>
					<?php endif; ?>
					<div class="mb-row-actions">
						<?php
						self::open_proposal_form( 'add_words', 'words' );
						MERAF_Blogger_Admin_UI::close_form( __( 'Add these to mine', 'meraf-automated-blogger' ) );
						// New lines only can't replace a list: it would lose the rest.
						if ( empty( $proposal['new_only'] ) ) {
							self::open_proposal_form( 'replace_words', 'words' );
							MERAF_Blogger_Admin_UI::close_form( __( 'Replace mine', 'meraf-automated-blogger' ), 'button', __( 'Replace your lists with the proposal’s? Lists it left empty stay as they are.', 'meraf-automated-blogger' ) );
						}
						self::open_proposal_form( 'discard_words', 'words' );
						MERAF_Blogger_Admin_UI::close_form( __( 'Discard', 'meraf-automated-blogger' ), 'button' );
						?>
					</div>
				</div>
			<?php endif; ?>

			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'words',
					'tab'     => 'writing',
					'anchor'  => 'mb-words',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::textarea( 'words_prefer', __( 'Words to use', 'meraf-automated-blogger' ), (string) $settings['words_prefer'], __( 'One per line, with what they replace if you like: “group, not party”.', 'meraf-automated-blogger' ), 5 );
			MERAF_Blogger_Admin_UI::textarea( 'words_never', __( 'Words never to use', 'meraf-automated-blogger' ), (string) $settings['words_never'], __( 'One word or phrase per line. The website refuses an article that uses one, so choose words with no innocent meaning.', 'meraf-automated-blogger' ), 4 );
			MERAF_Blogger_Admin_UI::textarea( 'machine_phrases', __( 'Phrases that sound machine-written', 'meraf-automated-blogger' ), (string) $settings['machine_phrases'], __( 'Readers now recognise these as AI writing. The website flags any it finds, and refuses an article with more than three. One per line; for another language, write your own.', 'meraf-automated-blogger' ), 6 );
			MERAF_Blogger_Admin_UI::checkbox( 'reset_phrases', __( 'Use the plugin’s own list again', 'meraf-automated-blogger' ), false, '', __( 'Reset the phrases', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::textarea( 'facts', __( 'Facts articles may state about you', 'meraf-automated-blogger' ), (string) $settings['facts'], __( 'One per line: what you can prove (prices, features, awards, numbers). Articles never claim anything about your business that isn’t here or on your website.', 'meraf-automated-blogger' ), 6 );
			MERAF_Blogger_Admin_UI::textarea( 'claims_never', __( 'Claims never to make', 'meraf-automated-blogger' ), (string) $settings['claims_never'], __( 'One per line: for example “the cheapest”, or a feature you don’t offer.', 'meraf-automated-blogger' ), 3 );
			MERAF_Blogger_Admin_UI::textarea( 'cautions', __( 'Cautions for your field', 'meraf-automated-blogger' ), (string) $settings['cautions'], __( 'One per line. The website type fills these in; add your own.', 'meraf-automated-blogger' ), 4 );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}

	/**
	 * Pages to link to, the call to action, competitors and instructions.
	 *
	 * @param array<string, mixed> $settings The settings.
	 */
	private static function print_links( array $settings ): void {
		?>
		<div class="mb-card" id="mb-links">
			<h2><?php esc_html_e( 'Links, call to action and instructions', 'meraf-automated-blogger' ); ?></h2>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'links',
					'tab'     => 'writing',
					'anchor'  => 'mb-links',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::textarea( 'link_pages', __( 'Pages to link to', 'meraf-automated-blogger' ), (string) $settings['link_pages'], __( 'One per line: the page’s path on your website (or another website’s full address), then “|” and what it is. For example: /pricing/ | Pricing. Articles link to these where they help the reader, besides related articles.', 'meraf-automated-blogger' ), 6 );
			MERAF_Blogger_Admin_UI::text( 'cta_text', __( 'Call to action', 'meraf-automated-blogger' ), (string) $settings['cta_text'], __( 'What you want readers to do next, in your words: “Create your first event free”.', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::page_or_address(
				'cta_url',
				__( 'Its page', 'meraf-automated-blogger' ),
				(string) $settings['cta_url'],
				__( 'The page’s path on your website, such as /pricing/. Your website’s address is added for you.', 'meraf-automated-blogger' ),
				__( 'The whole address, such as your plugin’s page on WordPress.org or your shop on another website. It starts with https://.', 'meraf-automated-blogger' )
			);
			MERAF_Blogger_Admin_UI::radios(
				'cta_mode',
				__( 'Use it', 'meraf-automated-blogger' ),
				(string) $settings['cta_mode'],
				[
					'end'  => [
						'label' => __( 'At the end of every article', 'meraf-automated-blogger' ),
						'help'  => __( 'In a natural sentence that links to its page; the website checks the link is there.', 'meraf-automated-blogger' ),
					],
					'none' => [ 'label' => __( 'Never', 'meraf-automated-blogger' ) ],
				]
			);
			MERAF_Blogger_Admin_UI::textarea( 'competitors', __( 'Competitors to study', 'meraf-automated-blogger' ), (string) $settings['competitors'], __( 'One per line: names or websites. They’re studied for what readers find there.', 'meraf-automated-blogger' ), 3 );
			MERAF_Blogger_Admin_UI::checkbox( 'name_competitors', __( 'Articles may name competitors', 'meraf-automated-blogger' ), (bool) $settings['name_competitors'], __( 'Off: they’re studied, never named. On: named fairly, with facts from their own pages.', 'meraf-automated-blogger' ), __( 'Naming competitors', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::textarea(
				'instructions',
				/* translators: %s: an AI's name: Claude, OpenAI or Gemini */
				sprintf( __( 'Additional instructions for %s', 'meraf-automated-blogger' ), MERAF_Blogger_Providers::name() ),
				(string) $settings['instructions'],
				__( 'Anything else, for every article: what to focus on, what to avoid, how to choose keywords. Each plan can add its own.', 'meraf-automated-blogger' ),
				6
			);
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}

	/**
	 * Who proposed something, and when.
	 *
	 * @param array<string, mixed> $proposal A proposal.
	 */
	public static function print_proposed_by( array $proposal ): void {
		printf(
			'<h3>%s</h3>',
			esc_html(
				sprintf(
					/* translators: 1: an app's name, 2: date and time */
					__( 'Proposed by %1$s on %2$s', 'meraf-automated-blogger' ),
					(string) ( $proposal['by'] ?? 'Claude' ),
					MERAF_Blogger_Admin_UI::when( (int) ( $proposal['at'] ?? 0 ) )
				)
			)
		);
	}
}

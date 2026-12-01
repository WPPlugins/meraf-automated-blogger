<?php
/**
 * The Settings tab: how articles are published and reviewed, who signs
 * them, the emails, who may connect, and what uninstalling removes.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Settings tab.
 */
final class MERAF_Blogger_Admin_Settings {

	/**
	 * Nothing to hook: the tab's forms save through MERAF_Blogger_Admin.
	 */
	public static function init(): void {}

	/**
	 * The review modes, with their words.
	 *
	 * @return array<string, string>
	 */
	public static function review_modes(): array {
		return [
			'publish' => __( 'Publish at the slot', 'meraf-automated-blogger' ),
			'notify'  => __( 'Schedule and email me', 'meraf-automated-blogger' ),
			'approve' => __( 'Hold for my approval', 'meraf-automated-blogger' ),
			'draft'   => __( 'Draft only', 'meraf-automated-blogger' ),
		];
	}

	/**
	 * The accounts that may sign articles: anyone who can write posts.
	 *
	 * @param string $empty The words for "not chosen".
	 * @return array<string, string>
	 */
	public static function authors( string $empty ): array {
		$authors = [ '0' => $empty ];
		$users   = get_users(
			[
				'capability' => 'edit_posts',
				'orderby'    => 'display_name',
				'number'     => 200,
				'fields'     => [ 'ID', 'display_name' ],
			]
		);
		foreach ( $users as $user ) {
			$authors[ (string) $user->ID ] = $user->display_name;
		}

		return $authors;
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		$settings = MERAF_Blogger_Settings::all();
		$locked   = MERAF_Blogger_Presets::review_locked();
		?>
		<div class="mb-card" id="mb-ai">
			<h2><?php esc_html_e( 'AI provider', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'Who researches and writes your articles and proposals. The tab before Activity follows your choice, with the steps to set it up. You can change it at any time: articles already written stay, and the same checks, review mode and emails apply.', 'meraf-automated-blogger' ); ?></p>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'ai',
					'tab'     => 'settings',
					'anchor'  => 'mb-ai',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::radios(
				'ai_provider',
				__( 'Your AI provider', 'meraf-automated-blogger' ),
				MERAF_Blogger_Providers::current(),
				MERAF_Blogger_Providers::choices(),
				__( 'With an API key, your website writes by itself from WordPress’s scheduler: no Claude account or scheduled task. It needs WordPress 7.0 or later and the provider’s plugin from WordPress.org.', 'meraf-automated-blogger' )
			);
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save and set it up', 'meraf-automated-blogger' ) );
			?>
		</div>

		<?php
		/**
		 * Prints an extension's cards on the Settings tab, after the AI
		 * provider (research again on a schedule).
		 *
		 * @param array<string, mixed> $settings The settings.
		 */
		do_action( 'meraf_blogger_settings_cards', $settings );
		?>

		<div class="mb-card" id="mb-publishing">
			<h2><?php esc_html_e( 'Publishing', 'meraf-automated-blogger' ); ?></h2>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'publishing',
					'tab'     => 'settings',
					'anchor'  => 'mb-publishing',
				]
			);
			if ( $locked ) {
				MERAF_Blogger_Admin_UI::notice( __( 'Your website type is Health, money or law: every article waits for your approval, whatever is chosen here, as advice in these fields affects people’s lives.', 'meraf-automated-blogger' ), 'info' );
			}
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::radios(
				'review_mode',
				__( 'When an article arrives', 'meraf-automated-blogger' ),
				(string) $settings['review_mode'],
				[
					'publish' => [
						'label' => __( 'Publish at the slot', 'meraf-automated-blogger' ),
						'help'  => __( 'Scheduled at once, and live at its time.', 'meraf-automated-blogger' ),
					],
					'notify'  => [
						'label' => __( 'Schedule and email me', 'meraf-automated-blogger' ),
						'help'  => __( 'The same, and you get an email with its link at once, so you can change or stop it before it goes live (you get at least 30 minutes).', 'meraf-automated-blogger' ),
					],
					'approve' => [
						'label' => __( 'Hold for my approval', 'meraf-automated-blogger' ),
						'help'  => __( 'It waits as Pending review until you approve it on the Dashboard; then it’s scheduled for its slot, or the plan’s next free slot if that time has passed.', 'meraf-automated-blogger' ),
					],
					'draft'   => [
						'label' => __( 'Draft only', 'meraf-automated-blogger' ),
						'help'  => __( 'Saved as a draft; you publish it yourself.', 'meraf-automated-blogger' ),
					],
				],
				__( 'Each plan can choose differently. Nothing with a problem is ever scheduled.', 'meraf-automated-blogger' )
			);
			MERAF_Blogger_Admin_UI::select( 'author_id', __( 'Author', 'meraf-automated-blogger' ), (string) $settings['author_id'], self::authors( __( 'The first administrator', 'meraf-automated-blogger' ) ), __( 'The account articles are published under: a person on your team, or an account for the business itself (for example “The Example Team”). Never an invented person.', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::radios(
				'author_is',
				__( 'The author account is', 'meraf-automated-blogger' ),
				(string) $settings['author_is'],
				[
					'person'       => [ 'label' => __( 'A person', 'meraf-automated-blogger' ) ],
					'organization' => [ 'label' => __( 'The business itself', 'meraf-automated-blogger' ) ],
				],
				__( 'What search engines are told about the author, in the articles’ structured data.', 'meraf-automated-blogger' )
			);
			MERAF_Blogger_Admin_UI::checkbox( 'ai_line', __( 'Add a line saying the article was written with AI assistance', 'meraf-automated-blogger' ), (bool) $settings['ai_line'], __( 'At the end of each article, in your words below.', 'meraf-automated-blogger' ), __( 'AI line', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::text( 'ai_line_text', __( 'Its words', 'meraf-automated-blogger' ), (string) $settings['ai_line_text'], __( 'Empty: “This article was written with AI assistance.”', 'meraf-automated-blogger' ), [ 'class' => 'large-text' ] );
			MERAF_Blogger_Admin_UI::select(
				'comments',
				__( 'Comments on articles', 'meraf-automated-blogger' ),
				(string) $settings['comments'],
				[
					'default' => __( 'As Settings → Discussion says', 'meraf-automated-blogger' ),
					'open'    => __( 'Open', 'meraf-automated-blogger' ),
					'closed'  => __( 'Closed', 'meraf-automated-blogger' ),
				]
			);
			MERAF_Blogger_Admin_UI::text(
				'max_per_run',
				__( 'Most articles per run', 'meraf-automated-blogger' ),
				(string) $settings['max_per_run'],
				MERAF_Blogger_Providers::uses_api()
					? __( 'How many articles your website may write every four hours. Each is billed by your AI provider: start with 1 and watch its usage page the first week.', 'meraf-automated-blogger' )
					: __( 'How many articles one run of Claude’s task may write (counted over four hours). Each uses your Claude plan’s allowance: start with 1 and watch your usage in Claude the first week.', 'meraf-automated-blogger' ),
				[
					'type'  => 'number',
					'min'   => '1',
					'max'   => '10',
					'class' => 'small-text',
				]
			);
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>

		<div class="mb-card" id="mb-emails">
			<h2><?php esc_html_e( 'Emails', 'meraf-automated-blogger' ); ?></h2>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'emails',
					'tab'     => 'settings',
					'anchor'  => 'mb-emails',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::text(
				'email_to',
				__( 'Send them to', 'meraf-automated-blogger' ),
				(string) $settings['email_to'],
				sprintf(
					/* translators: %s: the website's admin email address */
					__( 'Up to five addresses, separated by commas. Empty: %s (Settings → General).', 'meraf-automated-blogger' ),
					(string) get_option( 'admin_email' )
				),
				[ 'class' => 'large-text' ]
			);
			MERAF_Blogger_Admin_UI::checkbox( 'email_scheduled', __( 'When an article is scheduled or saved', 'meraf-automated-blogger' ), (bool) $settings['email_scheduled'], __( '“Schedule and email me” and “Hold for my approval” always email you.', 'meraf-automated-blogger' ), __( 'Scheduled', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'email_published', __( 'When an article goes live', 'meraf-automated-blogger' ), (bool) $settings['email_published'], '', __( 'Live', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'email_empty_slot', __( 'When a slot is 12 hours away with nothing in it', 'meraf-automated-blogger' ), (bool) $settings['email_empty_slot'], '', __( 'Empty slots', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'email_problems', __( 'When a run has a problem (a skipped slot, an article left with problems)', 'meraf-automated-blogger' ), (bool) $settings['email_problems'], '', __( 'Problems', 'meraf-automated-blogger' ) );
			/**
			 * Prints an extension's email switches, before the weekly summary
			 * (scheduled research): they save with the emails section.
			 *
			 * @param array<string, mixed> $settings The settings.
			 */
			do_action( 'meraf_blogger_email_rows', $settings );
			MERAF_Blogger_Admin_UI::checkbox( 'email_digest', __( 'One weekly summary instead', 'meraf-automated-blogger' ), (bool) $settings['email_digest'], __( 'On Monday mornings, instead of the scheduled, live and empty-slot emails. Problems and the two review modes still email you at once.', 'meraf-automated-blogger' ), __( 'Weekly summary', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>

		<div class="mb-card" id="mb-access">
			<h2><?php esc_html_e( 'Access and removal', 'meraf-automated-blogger' ); ?></h2>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'access',
					'tab'     => 'settings',
					'anchor'  => 'mb-access',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::checkbox( 'only_claude', __( 'Only Claude may connect', 'meraf-automated-blogger' ), (bool) $settings['only_claude'], __( 'Refuses every other app, even when an administrator would approve it. Claude is recognised by its published identity at claude.ai.', 'meraf-automated-blogger' ), __( 'Who may connect', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'remove_data', __( 'Remove the plugin’s data when it’s deleted', 'meraf-automated-blogger' ), (bool) $settings['remove_data'], __( 'Its settings, plans, keyword list, connections and activity. Articles always stay: they’re your posts.', 'meraf-automated-blogger' ), __( 'When deleting the plugin', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}
}

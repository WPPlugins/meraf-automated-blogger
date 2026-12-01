<?php
/**
 * Where the free plugin mentions MERAF Automated Blogger Pro (owner, 21 Nov
 * 2026; plan.md §18), modelled on QRSVP's QRSVP_Upsell. WordPress.org's
 * guideline 11 allows upgrade prompts "limited in scope and used sparingly,
 * be that contextually or only on the plugin's setting page", and wants
 * anything shown widely to be dismissible. So, and nowhere else:
 *   - the Plugins screen: "Get Pro" in the plugin's own row;
 *   - the SEO and images tab, where an image source is chosen: one row on
 *     pictures made by AI;
 *   - the Settings tab: one card on what Pro adds (pictures made by AI,
 *     research again on a schedule, skills);
 *   - the plugin's screen: one bar, once a plan exists, that the person can
 *     close for good.
 * Free has no limit to meet (guideline 5): every mention is of something
 * Pro adds, never of something Free holds back, and never of a Pro feature
 * that doesn't exist yet. Never on the public site, in an email or a
 * dashboard widget; never to someone who can't install plugins; never with
 * Pro installed, whatever its licence says. The links carry no tracking
 * ("tracking referrals via those ads is not permitted"), and nothing is
 * fetched from merafsolutions.com: the words are here.
 *
 * A site can hide every one of them:
 * add_filter( 'meraf_blogger_show_upgrade_prompts', '__return_false' );
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The free plugin's mentions of Pro.
 */
final class MERAF_Blogger_Upsell {

	/**
	 * Pro's page on merafsolutions.com.
	 */
	public const URL = 'https://merafsolutions.com/product/meraf-automated-blogger-pro/';

	/**
	 * The bar's user meta: the campaign the person closed. A new campaign
	 * shows the bar once more; change it rarely, as WordPress.org counts a
	 * notice that keeps coming back as a nag.
	 */
	private const CLOSED   = 'meraf_blogger_pro_bar_closed';
	private const CAMPAIGN = '2026-11';

	/**
	 * Hooks the mentions, in wp-admin.
	 */
	public static function init(): void {
		add_filter( 'plugin_action_links_' . plugin_basename( MERAF_BLOGGER_FILE ), [ self::class, 'action_links' ], 20 );
		add_action( 'meraf_blogger_images_choices', [ self::class, 'print_images_row' ] );
		add_action( 'meraf_blogger_settings_cards', [ self::class, 'print_settings_card' ] );
		add_action( 'admin_post_meraf_blogger_close_pro_bar', [ self::class, 'close_bar' ] );
	}

	/**
	 * Whether Pro is mentioned to this person at all: not with Pro here
	 * (any licence state), and only to someone who can install plugins.
	 */
	public static function shown(): bool {
		/**
		 * Whether the free plugin may mention MERAF Automated Blogger Pro: the
		 * Plugins screen link, the SEO and images tab's row, the Settings
		 * tab's card and the bar. Return false to hide them all, for example
		 * on a client's website. Never to someone who can't install plugins,
		 * whatever this says.
		 *
		 * @param bool $show Whether to: not while Pro is installed.
		 */
		$show = (bool) apply_filters( 'meraf_blogger_show_upgrade_prompts', ! class_exists( 'MERAF_Blogger_Pro' ) );

		return $show && current_user_can( 'install_plugins' );
	}

	/**
	 * Where every mention links: Pro's page, for someone who could install
	 * it; '' for anyone else.
	 */
	public static function url(): string {
		/**
		 * Where the free plugin's mentions of Pro link; '' shows none.
		 *
		 * @param string $url The address.
		 */
		return (string) apply_filters( 'meraf_blogger_upgrade_url', self::shown() ? self::URL : '' );
	}

	/**
	 * "Get Pro" in the plugin's row on the Plugins screen.
	 *
	 * @param array<int|string, string> $links The row's links.
	 * @return array<int|string, string>
	 */
	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : [];
		if ( self::shown() && '' !== self::url() ) {
			$links['meraf-blogger-pro'] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener" style="font-weight:600">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( self::url() ),
				esc_html__( 'Get Pro', 'meraf-automated-blogger' ),
				esc_html__( '(opens in a new tab)', 'meraf-automated-blogger' )
			);
		}

		return $links;
	}

	/**
	 * A row under the image options, where pictures made by AI would be.
	 */
	public static function print_images_row(): void {
		if ( ! self::shown() || '' === self::url() ) {
			return;
		}
		MERAF_Blogger_Admin_UI::row_open( __( 'Pictures made by AI', 'meraf-automated-blogger' ), '' );
		?>
		<p><?php esc_html_e( 'With MERAF Automated Blogger Pro, every article can get a picture made by AI: Claude describes one scene, and your AI provider in Settings → Connectors makes it, in your style, cropped for link previews and captioned as made with AI. Your provider bills you for each picture.', 'meraf-automated-blogger' ); ?></p>
		<p><?php self::print_link( __( 'See MERAF Automated Blogger Pro', 'meraf-automated-blogger' ) ); ?></p>
		<?php
		MERAF_Blogger_Admin_UI::row_close();
	}

	/**
	 * One card on the Settings tab: what Pro adds.
	 */
	public static function print_settings_card(): void {
		if ( ! self::shown() || '' === self::url() ) {
			return;
		}
		?>
		<div class="mb-card" id="mb-pro">
			<h2><?php esc_html_e( 'More with MERAF Automated Blogger Pro', 'meraf-automated-blogger' ); ?></h2>
			<ul class="mb-list">
				<li><strong><?php esc_html_e( 'Pictures made by AI', 'meraf-automated-blogger' ); ?></strong>: <?php esc_html_e( 'a picture for every article, in your style, through your AI provider; and “Make a new picture” in the post editor.', 'meraf-automated-blogger' ); ?></li>
				<li><strong><?php esc_html_e( 'Research again on a schedule', 'meraf-automated-blogger' ); ?></strong>: <?php esc_html_e( 'the research behind your keyword ideas, words and facts, readers and voice guide done again every week to every six months, saved for you within your rules or waiting for your approval; and Run now.', 'meraf-automated-blogger' ); ?></li>
				<li><strong><?php esc_html_e( 'Skills', 'meraf-automated-blogger' ); ?></strong>: <?php esc_html_e( 'a content style skill and a research skill Claude builds from your website, given to every run and downloadable as Claude skills.', 'meraf-automated-blogger' ); ?></li>
			</ul>
			<p><?php esc_html_e( 'Everything here keeps working without it: Pro only adds.', 'meraf-automated-blogger' ); ?></p>
			<p><?php self::print_link( __( 'See MERAF Automated Blogger Pro', 'meraf-automated-blogger' ), 'button' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The bar at the top of the plugin's screen: once a plan exists, until
	 * the person closes it.
	 */
	public static function print_bar(): void {
		if ( ! self::shown() || '' === self::url() || self::closed() || [] === MERAF_Blogger_Plans::all() ) {
			return;
		}
		?>
		<div class="notice notice-info mb-pro-bar">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="float:right;margin:6px 0 0 12px">
				<input type="hidden" name="action" value="meraf_blogger_close_pro_bar">
				<?php wp_nonce_field( 'meraf_blogger_close_pro_bar' ); ?>
				<button type="submit" class="button-link"><?php esc_html_e( 'Close for good', 'meraf-automated-blogger' ); ?></button>
			</form>
			<p><strong><?php esc_html_e( 'MERAF Automated Blogger Pro', 'meraf-automated-blogger' ); ?></strong>: <?php esc_html_e( 'a picture made by AI for every article, research kept up to date on a schedule, and skills for Claude.', 'meraf-automated-blogger' ); ?> <?php self::print_link( __( 'See what it adds', 'meraf-automated-blogger' ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * Closing the bar: for good, for this person.
	 */
	public static function close_bar(): void {
		check_admin_referer( 'meraf_blogger_close_pro_bar' );
		// Only someone shown the bar (shown()'s capability) closes it.
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'meraf-automated-blogger' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::CLOSED, self::CAMPAIGN );
		wp_safe_redirect( MERAF_Blogger::screen_url() );
		exit;
	}

	/**
	 * Whether this person closed the bar.
	 */
	public static function closed(): bool {
		return self::CAMPAIGN === (string) get_user_meta( get_current_user_id(), self::CLOSED, true );
	}

	/**
	 * A link to Pro's page, opening in a new tab.
	 *
	 * @param string $label The words.
	 * @param string $class A class for it ('button'), or ''.
	 */
	private static function print_link( string $label, string $class = '' ): void {
		printf(
			'<a href="%1$s" target="_blank" rel="noopener"%2$s>%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( self::url() ),
			'' !== $class ? ' class="' . esc_attr( $class ) . '"' : '',
			esc_html( $label ),
			esc_html__( '(opens in a new tab)', 'meraf-automated-blogger' )
		);
	}
}

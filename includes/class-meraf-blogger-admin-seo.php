<?php
/**
 * The SEO and images tab: which SEO plugin gets the fields, the description
 * tag, and the images (none, the Media Library, pictures made by the AI
 * provider in Settings → Connectors, or title cards with a preview and
 * their colours' contrast).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The SEO and images tab.
 */
final class MERAF_Blogger_Admin_Seo {

	/**
	 * Hooks its handlers.
	 */
	public static function init(): void {
		add_action( 'admin_post_meraf_blogger_card_preview', [ self::class, 'preview' ] );
	}

	/**
	 * The image options, with their words.
	 *
	 * @return array<string, string>
	 */
	public static function image_modes(): array {
		$own = [
			'none'       => __( 'No images', 'meraf-automated-blogger' ),
			'media'      => __( 'From the Media Library', 'meraf-automated-blogger' ),
			'title_card' => __( 'A title card in your colours', 'meraf-automated-blogger' ),
		];
		/**
		 * Filters the image modes' names: an extension names its own
		 * (MERAF_Blogger_Settings::image_modes()).
		 *
		 * @param array<string, string> $labels Mode => name, in order.
		 */
		$labels = apply_filters( 'meraf_blogger_image_mode_labels', $own );

		return array_merge( is_array( $labels ) ? array_map( 'strval', $labels ) : [], $own );
	}

	/**
	 * The image modes to choose from, with a mode chosen before that no part
	 * of this request offers now (an extension's, while it's off), so saving
	 * keeps it.
	 *
	 * @param string $chosen The mode chosen.
	 * @return array<string, string>
	 */
	public static function image_mode_choices( string $chosen ): array {
		$labels = self::image_modes();
		if ( '' !== $chosen && ! isset( $labels[ $chosen ] ) ) {
			/* translators: %s: an image option's key */
			$labels[ $chosen ] = sprintf( __( 'Your earlier choice (%s): not available now, so articles get a title card', 'meraf-automated-blogger' ), $chosen );
		}

		return $labels;
	}

	/**
	 * Sends a title card's picture for the preview, drawn with the colours
	 * the form shows.
	 */
	public static function preview(): void {
		check_admin_referer( 'meraf_blogger_card_preview' );
		MERAF_Blogger_Admin::require_capability();

		$options = [];
		foreach ( [ 'background', 'text', 'accent' ] as $part ) {
			$color = isset( $_GET[ $part ] ) ? sanitize_hex_color( '#' . ltrim( sanitize_text_field( wp_unslash( $_GET[ $part ] ) ), '#' ) ) : null;
			if ( is_string( $color ) && 7 === strlen( $color ) ) {
				$options[ $part ] = $color;
			}
		}
		$title = isset( $_GET['title'] ) ? sanitize_text_field( wp_unslash( $_GET['title'] ) ) : '';
		$title = '' !== $title ? $title : __( 'How to plan a guest list your check-in team will thank you for', 'meraf-automated-blogger' );

		$image = MERAF_Blogger_Title_Card::draw( mb_substr( $title, 0, 200 ), $options );
		if ( is_wp_error( $image ) ) {
			wp_die( esc_html( $image->get_error_message() ), 400 );
		}

		nocache_headers();
		header( 'Content-Type: image/png' );
		imagepng( $image );
		exit;
	}

	/**
	 * Prints the tab.
	 */
	public static function print_tab(): void {
		$settings = MERAF_Blogger_Settings::all();
		$detected = MERAF_Blogger_SEO::detect();
		$plugins  = [
			'auto' => 'none' === $detected
				? __( 'Find it (none is active now)', 'meraf-automated-blogger' )
				/* translators: %s: an SEO plugin's name */
				: sprintf( __( 'Find it (%s is active)', 'meraf-automated-blogger' ), MERAF_Blogger_SEO::PLUGINS[ $detected ]['name'] ),
			'none' => __( 'None: use the excerpt', 'meraf-automated-blogger' ),
		];
		foreach ( MERAF_Blogger_SEO::PLUGINS as $key => $plugin ) {
			$plugins[ $key ] = $plugin['name'];
		}
		?>
		<div class="mb-card" id="mb-seo">
			<h2><?php esc_html_e( 'SEO plugin', 'meraf-automated-blogger' ); ?></h2>
			<p><?php esc_html_e( 'Each article comes with an SEO title, a meta description and its focus keyword. They go where your SEO plugin reads them. The meta description is always the excerpt too.', 'meraf-automated-blogger' ); ?></p>
			<?php
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'seo',
					'tab'     => 'seo',
					'anchor'  => 'mb-seo',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::select( 'seo_plugin', __( 'Your SEO plugin', 'meraf-automated-blogger' ), (string) $settings['seo_plugin'], $plugins );
			MERAF_Blogger_Admin_UI::radios(
				'print_description',
				__( 'Description tag on articles', 'meraf-automated-blogger' ),
				(string) $settings['print_description'],
				[
					'auto' => [
						'label' => __( 'Only when no SEO plugin is found', 'meraf-automated-blogger' ),
						'help'  => __( 'Search engines show it under the title. A theme that prints its own can turn this off for itself.', 'meraf-automated-blogger' ),
					],
					'on'   => [ 'label' => __( 'Always', 'meraf-automated-blogger' ) ],
					'off'  => [ 'label' => __( 'Never', 'meraf-automated-blogger' ) ],
				]
			);
			MERAF_Blogger_Admin_UI::radios(
				'print_schema',
				__( 'Structured data on articles (BlogPosting)', 'meraf-automated-blogger' ),
				(string) $settings['print_schema'],
				[
					'auto' => [
						'label' => __( 'Only when no SEO plugin is found', 'meraf-automated-blogger' ),
						'help'  => __( 'Tells search engines the headline, dates, author, image and publisher. A theme that prints its own can turn this off for itself.', 'meraf-automated-blogger' ),
					],
					'on'   => [ 'label' => __( 'Always', 'meraf-automated-blogger' ) ],
					'off'  => [ 'label' => __( 'Never', 'meraf-automated-blogger' ) ],
				]
			);
			MERAF_Blogger_Admin_UI::table_close();
			?>
			<h3><?php esc_html_e( 'When an article goes live', 'meraf-automated-blogger' ); ?></h3>
			<?php
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::checkbox( 'purge_cache', __( 'Clear the page cache of the article and the pages that list it', 'meraf-automated-blogger' ), (bool) $settings['purge_cache'], __( 'The home page, the blog page, its categories and tags, so visitors and search engines see the new article at once. Works with WP Fastest Cache, WP Rocket, W3 Total Cache, LiteSpeed Cache and WP Super Cache.', 'meraf-automated-blogger' ), __( 'Page cache', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'indexnow', __( 'Tell search engines through IndexNow', 'meraf-automated-blogger' ), (bool) $settings['indexnow'], __( 'A minute after each article goes live, its address goes to api.indexnow.org, which tells Bing, Yandex, Seznam, Naver and Yep. Google doesn’t take part: it finds new articles through your sitemap. Only when Settings → Reading lets search engines index the website.', 'meraf-automated-blogger' ) . ( $settings['indexnow'] ? ' ' . sprintf( /* translators: %s: an address */ __( 'Search engines check your key at %s.', 'meraf-automated-blogger' ), MERAF_Blogger_Indexing::key_url() ) : '' ), __( 'IndexNow', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::table_close();
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );

			$sitemap = MERAF_Blogger_Indexing::sitemap();
			?>
			<h3><?php esc_html_e( 'Your sitemap', 'meraf-automated-blogger' ); ?></h3>
			<?php if ( '' === $sitemap['url'] ) : ?>
				<p><?php esc_html_e( 'No sitemap was found: WordPress’s own is turned off on this website, perhaps by a theme or plugin that makes its own. Search engines find new articles fastest through one.', 'meraf-automated-blogger' ); ?></p>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: who makes the sitemap, e.g. WordPress */
							__( 'Made by %s. New articles appear in it, with their dates, as soon as they go live. Submit it once in Google Search Console and Bing Webmaster Tools; they read it again by themselves.', 'meraf-automated-blogger' ),
							$sitemap['by']
						)
					);
					?>
				</p>
				<?php MERAF_Blogger_Admin_UI::copy_box( 'mb-sitemap-url', $sitemap['url'] ); ?>
				<p>
					<?php MERAF_Blogger_Admin_UI::external_link( 'https://search.google.com/search-console/sitemaps', __( 'Open Search Console’s sitemaps', 'meraf-automated-blogger' ), 'button' ); ?>
					<?php MERAF_Blogger_Admin_UI::external_link( 'https://www.bing.com/webmasters/sitemaps', __( 'Open Bing Webmaster Tools', 'meraf-automated-blogger' ), 'button' ); ?>
				</p>
			<?php endif; ?>
		</div>

		<div class="mb-card" id="mb-images">
			<h2><?php esc_html_e( 'Images', 'meraf-automated-blogger' ); ?></h2>
			<?php
			if ( ! MERAF_Blogger_Title_Card::available() ) {
				MERAF_Blogger_Admin_UI::notice( __( 'This server’s PHP has no GD image library with FreeType, so title cards can’t be drawn. Ask your host to enable it.', 'meraf-automated-blogger' ), 'warning' );
			}
			/**
			 * Prints an extension's notices at the top of the Images card
			 * (no AI provider that makes pictures).
			 *
			 * @param array<string, mixed> $settings The settings.
			 */
			do_action( 'meraf_blogger_images_notices', $settings );
			MERAF_Blogger_Admin_UI::open_form(
				'meraf_blogger_save',
				[
					'section' => 'images',
					'tab'     => 'seo',
					'anchor'  => 'mb-images',
				]
			);
			MERAF_Blogger_Admin_UI::table_open();
			$choices = [
				'none'       => [ 'label' => __( 'No images', 'meraf-automated-blogger' ) ],
				'media'      => [
					'label' => __( 'From the Media Library', 'meraf-automated-blogger' ),
					'help'  => __( 'Claude searches your images by title, caption and description and chooses one, and may place images in the text. Give your images good titles and descriptions, and alt text. When none fits an article, it gets a title card.', 'meraf-automated-blogger' ),
				],
				'title_card' => [
					'label' => __( 'A title card in your colours', 'meraf-automated-blogger' ),
					'help'  => __( 'Made on this website from the title, 1200 × 630 pixels (the size link previews use), with no outside service.', 'meraf-automated-blogger' ),
				],
			];
			/**
			 * Filters the image options on the SEO and images tab, in order:
			 * an extension adds its own (label and help), and may change the
			 * help of Free's.
			 *
			 * @param array<string, array{label: string, help?: string}> $choices Mode => choice.
			 */
			$choices = apply_filters( 'meraf_blogger_image_mode_choices', $choices );
			$chosen  = (string) $settings['image_mode'];
			if ( '' !== $chosen && ! isset( $choices[ $chosen ] ) ) {
				$choices[ $chosen ] = [ 'label' => self::image_mode_choices( $chosen )[ $chosen ] ];
			}
			MERAF_Blogger_Admin_UI::radios( 'image_mode', __( 'Each article’s featured image', 'meraf-automated-blogger' ), $chosen, is_array( $choices ) ? $choices : [], __( 'A plan can choose differently.', 'meraf-automated-blogger' ) );
			/**
			 * Prints an extension's rows under the image options, in the same
			 * table and form (what happens when no picture fits).
			 *
			 * @param array<string, mixed> $settings The settings.
			 */
			do_action( 'meraf_blogger_images_choices', $settings );
			MERAF_Blogger_Admin_UI::table_close();
			?>
			<h3><?php esc_html_e( 'Title card', 'meraf-automated-blogger' ); ?></h3>
			<?php
			$ratio = MERAF_Blogger_Title_Card::contrast( (string) $settings['card_background'], (string) $settings['card_text'] );
			MERAF_Blogger_Admin_UI::notice(
				sprintf(
					/* translators: %s: a contrast ratio such as 7.2 */
					$ratio >= 4.5 ? __( 'The text and background contrast %s:1: easy to read.', 'meraf-automated-blogger' ) : __( 'The text and background contrast only %s:1. Choose colours of at least 4.5:1, or many people won’t read the title.', 'meraf-automated-blogger' ),
					number_format_i18n( $ratio, 1 )
				),
				$ratio >= 4.5 ? 'info' : 'warning'
			);
			MERAF_Blogger_Admin_UI::table_open();
			MERAF_Blogger_Admin_UI::text( 'card_background', __( 'Background', 'meraf-automated-blogger' ), (string) $settings['card_background'], '', [ 'type' => 'color', 'class' => 'mb-colour' ] );
			MERAF_Blogger_Admin_UI::text( 'card_text', __( 'Text', 'meraf-automated-blogger' ), (string) $settings['card_text'], '', [ 'type' => 'color', 'class' => 'mb-colour' ] );
			MERAF_Blogger_Admin_UI::text( 'card_accent', __( 'Accent bar', 'meraf-automated-blogger' ), (string) $settings['card_accent'], '', [ 'type' => 'color', 'class' => 'mb-colour' ] );
			MERAF_Blogger_Admin_UI::checkbox( 'card_site_name', __( 'Show the website’s name', 'meraf-automated-blogger' ), (bool) $settings['card_site_name'], '', __( 'Website name', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::checkbox( 'card_icon', __( 'Show the Site Icon (Settings → General)', 'meraf-automated-blogger' ), (bool) $settings['card_icon'], '', __( 'Site Icon', 'meraf-automated-blogger' ) );
			MERAF_Blogger_Admin_UI::table_close();
			// The card's preview under its own settings, before the pictures'
			// (all one form: the images section saves every field together).
			self::print_card_preview();
			/**
			 * Prints an extension's part of the images form, after the title
			 * card (pictures made by AI): its fields save with the images
			 * section (MERAF_Blogger_Settings::sections()).
			 *
			 * @param array<string, mixed> $settings The settings.
			 */
			do_action( 'meraf_blogger_images_form', $settings );
			MERAF_Blogger_Admin_UI::close_form( __( 'Save', 'meraf-automated-blogger' ) );
			?>
		</div>
		<?php
	}

	/**
	 * The title card's preview, drawn with the colours saved.
	 */
	private static function print_card_preview(): void {
		if ( ! MERAF_Blogger_Title_Card::available() ) {
			return;
		}

		$preview = add_query_arg(
			[
				'action'   => 'meraf_blogger_card_preview',
				'_wpnonce' => wp_create_nonce( 'meraf_blogger_card_preview' ),
			],
			admin_url( 'admin-post.php' )
		);
		?>
		<h4><?php esc_html_e( 'Preview', 'meraf-automated-blogger' ); ?></h4>
		<p class="description"><?php esc_html_e( 'With the colours saved. Change them and save to see the new card.', 'meraf-automated-blogger' ); ?></p>
		<img class="mb-card-preview" src="<?php echo esc_url( $preview ); ?>" width="600" height="315" alt="<?php esc_attr_e( 'A sample title card', 'meraf-automated-blogger' ); ?>">
		<?php
	}
}

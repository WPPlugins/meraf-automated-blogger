<?php
/**
 * "View details" on the Plugins screen, until WordPress.org lists the plugin
 * (owner, 21 Nov 2026).
 *
 * WordPress shows "View details" (its plugin information window: the
 * banner, then Description, Installation, FAQ, Screenshots and Changelog)
 * only for a plugin WordPress.org lists, from WordPress.org. Until this one
 * is listed, the link is added here and the window is filled from the
 * plugin's own readme.txt and pictures (assets/details/): no outside
 * request, and no install or update button (no download link is given).
 * Once WordPress.org lists the plugin, which WordPress's own update data
 * says, both step aside and WordPress.org's page shows instead. Until
 * then, the plugin's icon is also handed to Easy Updates Manager's plugin
 * list, through that plugin's own filter.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin information window, from readme.txt.
 */
final class MERAF_Blogger_Details {

	/**
	 * The plugin's slug: its folder, and its WordPress.org address to be.
	 */
	public const SLUG = 'meraf-automated-blogger';

	/**
	 * Where the window's pictures are, in the plugin: the banners and the
	 * screenshots, smaller copies of WordPress.org's (docs/wordpress-org/),
	 * and the icon.
	 */
	public const PICTURES = 'assets/details/';

	/**
	 * The readme's sections WordPress's window has a tab for, by the
	 * readme's heading. Any other section ("External services") follows the
	 * description, under its own heading, as WordPress.org shows it.
	 */
	private const SECTIONS = [
		'description'                => 'description',
		'installation'               => 'installation',
		'frequently asked questions' => 'faq',
		'screenshots'                => 'screenshots',
		'changelog'                  => 'changelog',
	];

	/**
	 * Hooks in, in wp-admin.
	 */
	public static function init(): void {
		add_filter( 'plugin_row_meta', [ self::class, 'row_meta' ], 10, 3 );
		add_filter( 'plugins_api', [ self::class, 'information' ], 10, 3 );
		add_filter( 'eum_plugins_list_table_prepare_items', [ self::class, 'eum_icons' ] );
	}

	/**
	 * Whether WordPress.org lists the plugin: WordPress's last update check
	 * names it, as WordPress itself decides whether to show "View details".
	 * Read only: nothing here changes how WordPress updates anything.
	 */
	public static function listed(): bool {
		$checked = get_site_transient( 'update_plugins' );
		$file    = plugin_basename( MERAF_BLOGGER_FILE );

		return is_object( $checked ) && ( isset( $checked->response[ $file ] ) || isset( $checked->no_update[ $file ] ) );
	}

	/**
	 * Adds "View details" to the plugin's row, where WordPress puts its own,
	 * for the people WordPress shows it to.
	 *
	 * @param array<int, string>   $meta The row's links.
	 * @param string               $file The plugin's file, relative.
	 * @param array<string, mixed> $data The plugin's data; a slug when WordPress.org lists it.
	 * @return array<int, string>
	 */
	public static function row_meta( $meta, $file, $data ): array {
		$meta = (array) $meta;
		if ( plugin_basename( MERAF_BLOGGER_FILE ) !== $file || isset( $data['slug'] ) || ! current_user_can( 'install_plugins' ) ) {
			return $meta; // Another plugin, WordPress's own link, or someone it isn't shown to.
		}

		$name   = 'MERAF Automated Blogger';
		$meta[] = sprintf(
			'<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s" data-title="%s">%s</a>',
			esc_url( network_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . self::SLUG . '&TB_iframe=true&width=600&height=550' ) ),
			/* translators: %s: the plugin's name. */
			esc_attr( sprintf( __( 'More information about %s', 'meraf-automated-blogger' ), $name ) ),
			esc_attr( $name ),
			esc_html__( 'View details', 'meraf-automated-blogger' )
		);

		return $meta;
	}

	/**
	 * Gives Easy Updates Manager's plugin list (Dashboard → Updates Options)
	 * the plugin's icon (owner, 21 Nov 2026). That list shows an icon only
	 * from WordPress's update data, which WordPress.org fills for the
	 * plugins it lists, so this plugin's row had a grey plug. This goes
	 * through Easy Updates Manager's own filter, for its own list: WordPress's
	 * update data is never touched (a plugin that changes it is an updater,
	 * which WordPress.org forbids). Steps aside once WordPress.org lists the
	 * plugin and its icon comes from there.
	 *
	 * @param mixed $plugins The list's plugins, by view ("all", "update_enabled"…), each by file.
	 * @return mixed
	 */
	public static function eum_icons( $plugins ) {
		if ( ! is_array( $plugins ) || self::listed() ) {
			return $plugins;
		}
		$icons = self::icons();
		$file  = plugin_basename( MERAF_BLOGGER_FILE );
		foreach ( $plugins as $view => $list ) {
			if ( [] !== $icons && is_array( $list ) && isset( $list[ $file ] ) && is_array( $list[ $file ] ) && empty( $list[ $file ]['icons'] ) ) {
				$plugins[ $view ][ $file ]['icons'] = $icons;
			}
		}

		return $plugins;
	}

	/**
	 * The plugin's icon, in the shape of WordPress.org's update data
	 * ("svg", "1x", "2x"): the files in assets/details/ the plugin ships.
	 *
	 * @return array<string, string>
	 */
	public static function icons(): array {
		$icons = [];
		$files = [
			'svg' => 'icon.svg',
			'1x'  => 'icon-128x128.png',
			'2x'  => 'icon-256x256.png',
		];
		foreach ( $files as $size => $name ) {
			if ( is_readable( MERAF_BLOGGER_DIR . self::PICTURES . $name ) ) {
				$icons[ $size ] = plugins_url( self::PICTURES . $name, MERAF_BLOGGER_FILE );
			}
		}

		return $icons;
	}

	/**
	 * Answers WordPress's plugin information window for this plugin, while
	 * WordPress.org doesn't list it; leaves every other answer alone.
	 *
	 * @param false|object|array $result What WordPress would answer.
	 * @param string             $action What it's asked for.
	 * @param object|array       $args   Its arguments: the slug.
	 * @return false|object|array
	 */
	public static function information( $result, $action, $args ) {
		$slug = is_object( $args ) ? ( $args->slug ?? '' ) : ( is_array( $args ) ? ( $args['slug'] ?? '' ) : '' );
		if ( 'plugin_information' !== $action || self::SLUG !== $slug || self::listed() ) {
			return $result;
		}
		$readme = self::read();

		return null === $readme ? $result : self::details( $readme );
	}

	/**
	 * The readme, read with WordPress's direct filesystem class, or null.
	 */
	public static function read(): ?string {
		$files = MERAF_Blogger_Presets::filesystem();
		$text  = $files ? $files->get_contents( MERAF_BLOGGER_DIR . 'readme.txt' ) : false;

		return is_string( $text ) && '' !== $text ? $text : null;
	}

	/**
	 * What WordPress's window shows, from the readme's text.
	 *
	 * @param string $readme The readme.
	 */
	public static function details( string $readme ): object {
		$parsed   = self::parse( $readme );
		$header   = $parsed['header'];
		$sections = [];
		$extra    = '';
		foreach ( $parsed['sections'] as $title => $body ) {
			$key = self::SECTIONS[ strtolower( $title ) ] ?? '';
			if ( '' === $key ) {
				$extra .= '<h3>' . esc_html( $title ) . '</h3>' . self::html( $body );
				continue;
			}
			$sections[ $key ] = match ( $key ) {
				'faq'         => self::html( $body, 'h4' ),
				'screenshots' => self::screenshots( $body ),
				default       => self::html( $body ),
			};
		}
		if ( '' !== $extra ) {
			$sections['description'] = ( $sections['description'] ?? '' ) . $extra;
		}
		// The window's tabs in WordPress.org's order, whatever the readme's.
		$ordered = [];
		foreach ( [ 'description', 'installation', 'faq', 'screenshots', 'changelog' ] as $key ) {
			if ( isset( $sections[ $key ] ) && '' !== $sections[ $key ] ) {
				$ordered[ $key ] = $sections[ $key ];
			}
		}

		$plugin  = get_file_data(
			MERAF_BLOGGER_FILE,
			[
				'author'     => 'Author',
				'author_uri' => 'Author URI',
			]
		);
		$banners = [];
		$names   = [
			'low'  => 'banner-772x250',
			'high' => 'banner-1544x500',
		];
		foreach ( $names as $size => $file ) {
			$url = self::picture( $file );
			if ( '' !== $url ) {
				$banners[ $size ] = $url;
			}
		}

		return (object) [
			'name'         => $parsed['name'],
			'slug'         => self::SLUG,
			'version'      => MERAF_BLOGGER_VERSION,
			'author'       => '' !== $plugin['author_uri'] ? sprintf( '<a href="%s">%s</a>', esc_url( $plugin['author_uri'] ), esc_html( $plugin['author'] ) ) : esc_html( $plugin['author'] ),
			'requires'     => $header['requires at least'] ?? '',
			'tested'       => self::tested( $header['tested up to'] ?? '', (string) get_bloginfo( 'version' ) ),
			'requires_php' => $header['requires php'] ?? '',
			'sections'     => $ordered,
			'banners'      => $banners,
			// Not on WordPress.org yet: no link to a page there that doesn't exist.
			'external'     => true,
		];
	}

	/**
	 * The readme in parts: its name, its header's fields (lower-case names)
	 * and its sections' raw text, by heading.
	 *
	 * @param string $readme The readme.
	 * @return array{name: string, header: array<string, string>, sections: array<string, string>}
	 */
	public static function parse( string $readme ): array {
		$lines    = preg_split( '/\r\n|\r|\n/', $readme );
		$name     = '';
		$header   = [];
		$sections = [];
		$current  = null;
		$in_head  = true;
		foreach ( $lines as $line ) {
			if ( 1 === preg_match( '/^===\s*(.+?)\s*===\s*$/', $line, $m ) ) {
				$name = $m[1];
				continue;
			}
			if ( 1 === preg_match( '/^==\s*(.+?)\s*==\s*$/', $line, $m ) ) {
				$current              = $m[1];
				$sections[ $current ] = '';
				continue;
			}
			if ( null === $current ) {
				// The fields, up to the first blank line; then the short
				// description (which may hold a colon), not a field.
				if ( '' === trim( $line ) ) {
					$in_head = $in_head && [] === $header;
				} elseif ( $in_head && 1 === preg_match( '/^([A-Za-z][A-Za-z ]+):\s*(.*)$/', $line, $m ) ) {
					$header[ strtolower( trim( $m[1] ) ) ] = trim( $m[2] );
				}
				continue;
			}
			$sections[ $current ] .= $line . "\n";
		}

		return [
			'name'     => $name,
			'header'   => $header,
			'sections' => array_map( 'trim', $sections ),
		];
	}

	/**
	 * A section's text as HTML: paragraphs, "= Heading =" lines, "* " and
	 * "1. " lists, and in the text **bold**, `code`, [links](https://…) and
	 * bare addresses. Every word is escaped; WordPress's window cleans the
	 * result again with its own list of tags.
	 *
	 * @param string $text    The section's text.
	 * @param string $heading The tag for "= Heading =" lines.
	 */
	public static function html( string $text, string $heading = 'h4' ): string {
		$html   = '';
		$blocks = preg_split( '/\n\s*\n/', trim( $text ) );
		foreach ( $blocks as $block ) {
			$lines = array_values( array_filter( array_map( 'rtrim', explode( "\n", $block ) ), static fn( string $line ): bool => '' !== trim( $line ) ) );
			while ( [] !== $lines && 1 === preg_match( '/^=\s*(.+?)\s*=$/', trim( $lines[0] ), $m ) ) {
				$html .= '<' . $heading . '>' . self::inline( $m[1] ) . '</' . $heading . '>';
				array_shift( $lines );
			}
			if ( [] === $lines ) {
				continue;
			}
			$bullet  = 1 === preg_match( '/^\s*[*-]\s+/', $lines[0] );
			$ordered = 1 === preg_match( '/^\s*\d+\.\s+/', $lines[0] );
			if ( $bullet || $ordered ) {
				$items = [];
				foreach ( $lines as $line ) {
					if ( 1 === preg_match( $bullet ? '/^\s*[*-]\s+(.*)$/' : '/^\s*\d+\.\s+(.*)$/', $line, $m ) ) {
						$items[] = $m[1];
					} elseif ( [] !== $items ) {
						$items[ count( $items ) - 1 ] .= ' ' . trim( $line ); // A line that carries on the item above.
					}
				}
				$tag  = $bullet ? 'ul' : 'ol';
				$open = '<' . $tag . '>';
				// A list split by blank lines ("1. …", a blank line, "2. …") is one
				// list, or its numbers would start at 1 again (the window allows
				// no "start").
				if ( str_ends_with( $html, '</' . $tag . '>' ) ) {
					$html = substr( $html, 0, -strlen( '</' . $tag . '>' ) );
					$open = '';
				}
				$html .= $open . implode( '', array_map( static fn( string $item ): string => '<li>' . self::inline( $item ) . '</li>', $items ) ) . '</' . $tag . '>';
				continue;
			}
			$html .= '<p>' . self::inline( implode( ' ', array_map( 'trim', $lines ) ) ) . '</p>';
		}

		return $html;
	}

	/**
	 * One line's text, escaped, with its few kinds of markup.
	 *
	 * @param string $text The text.
	 */
	private static function inline( string $text ): string {
		$links = [];
		// [words](address) first, kept aside so the bare-address rule leaves them be.
		$text = preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/',
			static function ( array $m ) use ( &$links ): string {
				$links[] = sprintf( '<a href="%s">%s</a>', esc_url( $m[2] ), esc_html( $m[1] ) );
				return "\x01" . ( count( $links ) - 1 ) . "\x01";
			},
			$text
		);
		$html = esc_html( (string) $text );
		$html = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html );
		$html = preg_replace( '/`([^`]+)`/', '<code>$1</code>', (string) $html );
		$html = preg_replace_callback(
			'/(?<![="\/\w])(https?:\/\/[^\s<]+?)(?=[.,;:)]?(?:\s|$|<))/',
			static fn( array $m ): string => sprintf( '<a href="%1$s">%2$s</a>', esc_url( html_entity_decode( $m[1], ENT_QUOTES ) ), $m[1] ),
			(string) $html
		);

		return (string) preg_replace_callback( '/\x01(\d+)\x01/', static fn( array $m ): string => $links[ (int) $m[1] ] ?? '', (string) $html );
	}

	/**
	 * The screenshots' captions ("1. Caption") with the pictures shipped
	 * for them, as WordPress.org lists them; a caption without its picture
	 * is left out.
	 *
	 * @param string $text The section's text.
	 */
	public static function screenshots( string $text ): string {
		$items = '';
		foreach ( explode( "\n", $text ) as $line ) {
			if ( 1 !== preg_match( '/^\s*(\d+)\.\s+(.+)$/', $line, $m ) ) {
				continue;
			}
			$url = self::picture( 'screenshot-' . $m[1] );
			if ( '' === $url ) {
				continue;
			}
			$caption = trim( $m[2] );
			$items  .= sprintf(
				'<li><a href="%1$s"><img src="%1$s" class="screenshot" alt="%2$s"></a><p>%3$s</p></li>',
				esc_url( $url ),
				esc_attr( wp_strip_all_tags( self::inline( $caption ) ) ),
				self::inline( $caption )
			);
		}

		return '' === $items ? '' : '<ol>' . $items . '</ol>';
	}

	/**
	 * A picture's address in assets/details/, by its name without the
	 * extension, or '' if the plugin doesn't ship it.
	 *
	 * @param string $name The name, such as banner-772x250 or screenshot-1.
	 */
	public static function picture( string $name ): string {
		foreach ( [ 'webp', 'png', 'jpg' ] as $extension ) {
			$file = self::PICTURES . $name . '.' . $extension;
			if ( is_readable( MERAF_BLOGGER_DIR . $file ) ) {
				return plugins_url( $file, MERAF_BLOGGER_FILE );
			}
		}

		return '';
	}

	/**
	 * "Compatible up to": a readme names a branch (7.1), and WordPress's
	 * window compares the whole version, so 7.1.5 would read as "not tested"
	 * with 7.1. Within the branch it's the site's own version, as
	 * WordPress.org answers with the branch's newest release.
	 *
	 * @param string $tested  The readme's "Tested up to".
	 * @param string $version The site's WordPress version.
	 */
	public static function tested( string $tested, string $version ): string {
		$release = (string) preg_replace( '/-.*$/', '', $version ); // 7.1.5-RC1 is 7.1.5's.
		if ( '' !== $tested && ( $release === $tested || str_starts_with( $release, $tested . '.' ) ) ) {
			return $release;
		}

		return $tested;
	}
}

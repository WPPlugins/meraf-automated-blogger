<?php
/**
 * Title cards: an article's featured image, drawn on the website in the
 * brand's colours with the title in Nunito ExtraBold (SIL Open Font
 * License, bundled), 1200 × 630 pixels, the size link previews use. No
 * outside service.
 *
 * A title in a script the font doesn't have (Greek, Arabic, CJK…) gets no
 * card rather than boxes: the meraf_blogger_title_card_font filter can hand
 * GD another TrueType font for those websites.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Draws and stores title cards.
 */
final class MERAF_Blogger_Title_Card {

	/**
	 * The card's size.
	 */
	public const WIDTH  = 1200;
	public const HEIGHT = 630;

	/**
	 * Margins around everything.
	 */
	private const MARGIN = 90;

	/**
	 * The bundled font's characters, read once.
	 *
	 * @var list<array{0: int, 1: int}>|null
	 */
	private static ?array $coverage = null;

	/**
	 * Whether this server can draw cards: GD with FreeType.
	 */
	public static function available(): bool {
		return function_exists( 'imagettftext' ) && function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' );
	}

	/**
	 * The TrueType font the cards use.
	 */
	public static function font(): string {
		$bundled = MERAF_BLOGGER_DIR . 'assets/fonts/nunito/Nunito-ExtraBold.ttf';

		/**
		 * Filters the TrueType font file MERAF Automated Blogger's title cards use.
		 *
		 * @param string $font The font's path.
		 */
		$font = apply_filters( 'meraf_blogger_title_card_font', $bundled );

		return is_string( $font ) && is_readable( $font ) ? $font : $bundled;
	}

	/**
	 * Whether the font has every character of a text. A font given through
	 * the filter is trusted to.
	 *
	 * @param string $text Text.
	 */
	public static function supports( string $text ): bool {
		if ( self::font() !== MERAF_BLOGGER_DIR . 'assets/fonts/nunito/Nunito-ExtraBold.ttf' ) {
			return true;
		}

		if ( null === self::$coverage ) {
			self::$coverage = require MERAF_BLOGGER_DIR . 'includes/font-coverage.php';
		}

		foreach ( self::code_points( $text ) as $code ) {
			if ( $code < 0x20 ) {
				continue;
			}
			$found = false;
			foreach ( self::$coverage as $range ) {
				if ( $code >= $range[0] && $code <= $range[1] ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A text's Unicode code points, decoded from UTF-8 here: mb_ord() is
	 * WordPress's own only from 7.1 (Plugin Check, 16 Nov 2026), and PHP's
	 * needs the mbstring extension. The article checks use it too
	 * (MERAF_Blogger_Article::is_odd()): their mb_ord() was Plugin Check's
	 * error again on 21 Nov 2026.
	 *
	 * @param string $text UTF-8 text.
	 * @return list<int>
	 */
	public static function code_points( string $text ): array {
		preg_match_all( '/./us', $text, $chars );

		$points = [];
		foreach ( $chars[0] as $char ) {
			$bytes = array_values( (array) unpack( 'C*', $char ) );
			switch ( count( $bytes ) ) {
				case 1:
					$points[] = (int) $bytes[0];
					break;
				case 2:
					$points[] = ( ( $bytes[0] & 0x1F ) << 6 ) | ( $bytes[1] & 0x3F );
					break;
				case 3:
					$points[] = ( ( $bytes[0] & 0x0F ) << 12 ) | ( ( $bytes[1] & 0x3F ) << 6 ) | ( $bytes[2] & 0x3F );
					break;
				default:
					$points[] = ( ( $bytes[0] & 0x07 ) << 18 ) | ( ( $bytes[1] & 0x3F ) << 12 ) | ( ( $bytes[2] & 0x3F ) << 6 ) | ( $bytes[3] & 0x3F );
			}
		}

		return $points;
	}

	/**
	 * Draws a card.
	 *
	 * @param string               $title   The title.
	 * @param array<string, mixed> $options background, text, accent, site_name, icon (bools for the last two).
	 * @return GdImage|WP_Error
	 */
	public static function draw( string $title, array $options = [] ) {
		if ( ! self::available() ) {
			return new WP_Error( 'meraf_blogger_no_gd', __( 'This server’s PHP has no GD image library with FreeType, so title cards can’t be drawn. Ask your host to enable it, or choose another image option.', 'meraf-automated-blogger' ) );
		}

		$options = array_merge( self::options(), $options );
		$title   = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $title ) ) );
		if ( '' === $title ) {
			return new WP_Error( 'meraf_blogger_no_title', __( 'A title card needs a title.', 'meraf-automated-blogger' ) );
		}
		if ( ! self::supports( $title ) ) {
			return new WP_Error( 'meraf_blogger_font_lacks', __( 'The title card’s font has no letters for this title’s language, so no card was made.', 'meraf-automated-blogger' ) );
		}

		$image = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		if ( false === $image ) {
			return new WP_Error( 'meraf_blogger_gd_failed', __( 'The image couldn’t be created.', 'meraf-automated-blogger' ) );
		}
		imagealphablending( $image, true );
		imageantialias( $image, true );

		$background = self::color( $image, (string) $options['background'] );
		$text       = self::color( $image, (string) $options['text'] );
		$accent     = self::color( $image, (string) $options['accent'] );
		$font       = self::font();

		imagefilledrectangle( $image, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $background );
		imagefilledrectangle( $image, self::MARGIN, self::MARGIN, self::MARGIN + 96, self::MARGIN + 11, $accent );

		// The footer: the site's icon and name, when wanted.
		$footer_top = self::HEIGHT - self::MARGIN - 56;
		$name_x     = self::MARGIN;
		if ( ! empty( $options['icon'] ) ) {
			$icon = self::site_icon();
			if ( null !== $icon ) {
				imagecopyresampled( $image, $icon, self::MARGIN, $footer_top, 0, 0, 56, 56, imagesx( $icon ), imagesy( $icon ) );
				$name_x = self::MARGIN + 56 + 20;
			}
		}
		if ( ! empty( $options['site_name'] ) ) {
			$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			if ( '' !== $name && self::supports( $name ) ) {
				$name = self::fit_line( $name, 28, $font, self::WIDTH - self::MARGIN - $name_x );
				imagettftext( $image, 28, 0, $name_x, $footer_top + 40, $text, $font, $name );
			}
		}
		$has_footer = ! empty( $options['icon'] ) || ! empty( $options['site_name'] );

		// The title: the largest size from 68 to 40 points that fits four
		// lines in the space between the bar and the footer.
		$top    = self::MARGIN + 11 + 48;
		$bottom = $has_footer ? $footer_top - 36 : self::HEIGHT - self::MARGIN;
		$width  = self::WIDTH - 2 * self::MARGIN;
		$lines  = [];
		$size   = 68;
		for ( ; $size >= 40; $size -= 2 ) {
			$lines = self::wrap( $title, $size, $font, $width );
			if ( count( $lines ) <= 4 && count( $lines ) * $size * 1.3 <= $bottom - $top ) {
				break;
			}
		}
		if ( $size < 40 ) {
			$size  = 40;
			$lines = array_slice( self::wrap( $title, $size, $font, $width ), 0, 4 );
			$last  = count( $lines ) - 1;
			if ( $last >= 0 ) {
				$lines[ $last ] = self::fit_line( $lines[ $last ] . ' …', $size, $font, $width );
			}
		}

		$line_height = (int) round( $size * 1.3 );
		$y           = $top + $size;
		foreach ( $lines as $line ) {
			imagettftext( $image, $size, 0, self::MARGIN, $y, $text, $font, $line );
			$y += $line_height;
		}

		return $image;
	}

	/**
	 * Makes a post's title card and sets it as the featured image, replacing
	 * a card made for it before.
	 *
	 * @param int    $post_id The post.
	 * @param string $title   The title on the card.
	 * @param string $alt     Its alt text.
	 * @return int|WP_Error The attachment.
	 */
	public static function create( int $post_id, string $title, string $alt ) {
		$image = self::draw( $title );
		if ( is_wp_error( $image ) ) {
			return $image;
		}

		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'meraf_blogger_uploads', (string) $uploads['error'] );
		}

		$post = get_post( $post_id );
		$name = sanitize_file_name( ( $post instanceof WP_Post && '' !== $post->post_name ? $post->post_name : sanitize_title( $title ) ) . '-title-card.png' );
		$file = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], $name );

		// GD writes the file itself, as WordPress's own GD image editor does.
		$saved = imagepng( $image, $file, 6 );
		if ( ! $saved ) {
			return new WP_Error( 'meraf_blogger_card_unsaved', __( 'The title card couldn’t be saved in the uploads folder.', 'meraf-automated-blogger' ) );
		}

		$id = wp_insert_attachment(
			[
				'post_mime_type' => 'image/png',
				'post_title'     => $title,
				'post_status'    => 'inherit',
			],
			$file,
			$post_id,
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			return $id;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		update_post_meta( $id, '_meraf_blogger_card', 1 );

		$old = (int) get_post_meta( $post_id, '_meraf_blogger_card_id', true );
		set_post_thumbnail( $post_id, $id );
		update_post_meta( $post_id, '_meraf_blogger_card_id', $id );
		if ( $old > 0 && $old !== $id && '1' === (string) get_post_meta( $old, '_meraf_blogger_card', true ) ) {
			wp_delete_attachment( $old, true );
		}

		return (int) $id;
	}

	/**
	 * The card's colours and parts from the settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function options(): array {
		return [
			'background' => (string) MERAF_Blogger_Settings::get( 'card_background' ),
			'text'       => (string) MERAF_Blogger_Settings::get( 'card_text' ),
			'accent'     => (string) MERAF_Blogger_Settings::get( 'card_accent' ),
			'site_name'  => (bool) MERAF_Blogger_Settings::get( 'card_site_name' ),
			'icon'       => (bool) MERAF_Blogger_Settings::get( 'card_icon' ),
		];
	}

	/**
	 * The contrast ratio of two colours (WCAG 2), from 1 to 21.
	 *
	 * @param string $first  A #rrggbb colour.
	 * @param string $second Another.
	 */
	public static function contrast( string $first, string $second ): float {
		$light = [ self::luminance( $first ), self::luminance( $second ) ];
		rsort( $light );

		return ( $light[0] + 0.05 ) / ( $light[1] + 0.05 );
	}

	/**
	 * A colour's relative luminance.
	 *
	 * @param string $hex A #rrggbb colour.
	 */
	private static function luminance( string $hex ): float {
		$rgb = sscanf( ltrim( $hex, '#' ), '%02x%02x%02x' );
		$sum = 0.0;
		foreach ( [ 0.2126, 0.7152, 0.0722 ] as $i => $weight ) {
			$channel = ( (int) ( $rgb[ $i ] ?? 0 ) ) / 255;
			$linear  = $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
			$sum    += $weight * $linear;
		}

		return $sum;
	}

	/**
	 * A GD colour from #rrggbb.
	 *
	 * @param GdImage $image The image.
	 * @param string  $hex   A colour.
	 */
	private static function color( $image, string $hex ): int {
		$rgb = sscanf( ltrim( $hex, '#' ), '%02x%02x%02x' );

		return (int) imagecolorallocate( $image, (int) ( $rgb[0] ?? 0 ), (int) ( $rgb[1] ?? 0 ), (int) ( $rgb[2] ?? 0 ) );
	}

	/**
	 * Words in lines no wider than a width.
	 *
	 * @param string $text  Text.
	 * @param int    $size  Font size in points.
	 * @param string $font  The font.
	 * @param int    $width The most pixels.
	 * @return list<string>
	 */
	private static function wrap( string $text, int $size, string $font, int $width ): array {
		$lines   = [];
		$current = '';
		foreach ( explode( ' ', $text ) as $word ) {
			$try = '' === $current ? $word : $current . ' ' . $word;
			if ( '' === $current || self::text_width( $try, $size, $font ) <= $width ) {
				$current = $try;
				continue;
			}
			$lines[] = $current;
			$current = $word;
		}
		if ( '' !== $current ) {
			$lines[] = $current;
		}

		// A single word wider than the card is cut to fit.
		return array_map( static fn( $line ) => self::fit_line( $line, $size, $font, $width ), $lines );
	}

	/**
	 * A line cut with an ellipsis until it fits a width.
	 *
	 * @param string $line  Text.
	 * @param int    $size  Font size in points.
	 * @param string $font  The font.
	 * @param int    $width The most pixels.
	 */
	private static function fit_line( string $line, int $size, string $font, int $width ): string {
		if ( self::text_width( $line, $size, $font ) <= $width ) {
			return $line;
		}

		$chars = (array) preg_split( '//u', rtrim( $line, ' …' ), -1, PREG_SPLIT_NO_EMPTY );
		while ( count( $chars ) > 1 ) {
			array_pop( $chars );
			$try = rtrim( implode( '', $chars ) ) . '…';
			if ( self::text_width( $try, $size, $font ) <= $width ) {
				return $try;
			}
		}

		return $line;
	}

	/**
	 * How wide a text is drawn.
	 *
	 * @param string $text Text.
	 * @param int    $size Font size in points.
	 * @param string $font The font.
	 */
	private static function text_width( string $text, int $size, string $font ): int {
		$box = imagettfbbox( $size, 0, $font, $text );

		return is_array( $box ) ? (int) ( max( $box[2], $box[4] ) - min( $box[0], $box[6] ) ) : PHP_INT_MAX;
	}

	/**
	 * The website's icon (Settings → General → Site Icon) as a GD image.
	 *
	 * @return GdImage|null
	 */
	private static function site_icon() {
		$id   = (int) get_option( 'site_icon' );
		$file = $id > 0 ? get_attached_file( $id ) : false;
		if ( ! is_string( $file ) || ! is_readable( $file ) ) {
			return null;
		}

		$files = MERAF_Blogger_Presets::filesystem();
		$data  = $files ? $files->get_contents( $file ) : false;
		$icon  = is_string( $data ) ? imagecreatefromstring( $data ) : false;

		return false === $icon ? null : $icon;
	}
}

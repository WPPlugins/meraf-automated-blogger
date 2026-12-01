<?php
/**
 * The website's settings: one option, `meraf_blogger_settings`, saved a
 * section at a time from the plugin's tabs.
 *
 * What the owner writes here always wins over what Claude proposes (the
 * voice guide and audience profile live in MERAF_Blogger_Profile and only
 * replace these fields in the brief once accepted).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, cleans and saves the settings.
 */
final class MERAF_Blogger_Settings {

	/**
	 * The option's name.
	 */
	public const OPTION = 'meraf_blogger_settings';

	/**
	 * Review modes, from most to least hands-off.
	 */
	public const REVIEW_MODES = [ 'publish', 'notify', 'approve', 'draft' ];

	/**
	 * Free's image modes. An extension adds its own through image_modes()
	 * (pictures made by AI: `made`).
	 */
	public const IMAGE_MODES = [ 'none', 'media', 'title_card' ];

	/**
	 * Which keys each section of the screens saves. A form posts one section,
	 * so saving it never touches another tab's values.
	 */
	public const SECTIONS = [
		'website'    => [ 'site_type', 'about', 'readers', 'region', 'language' ],
		'voice'      => [ 'tone', 'point_of_view', 'reading_level', 'spelling' ],
		'words'      => [ 'words_prefer', 'words_never', 'machine_phrases', 'facts', 'claims_never', 'cautions' ],
		'links'      => [ 'link_pages', 'cta_text', 'cta_url', 'cta_mode', 'competitors', 'name_competitors', 'instructions' ],
		'publishing' => [ 'review_mode', 'author_id', 'author_is', 'ai_line', 'ai_line_text', 'comments', 'max_per_run' ],
		'images'     => [ 'image_mode', 'card_background', 'card_text', 'card_accent', 'card_site_name', 'card_icon' ],
		'seo'        => [ 'seo_plugin', 'print_description', 'print_schema', 'purge_cache', 'indexnow' ],
		'emails'     => [ 'email_to', 'email_scheduled', 'email_published', 'email_empty_slot', 'email_problems', 'email_digest' ],
		'access'     => [ 'only_claude', 'remove_data' ],
		'ai'         => [ 'ai_provider' ],
		'ai_setup'   => [ 'ai_model', 'ai_month_limit' ],
	];

	/**
	 * Which keys each section saves: SECTIONS, and those an extension adds.
	 *
	 * @return array<string, list<string>>
	 */
	public static function sections(): array {
		/**
		 * Filters which settings each section of the screens saves.
		 *
		 * An extension adds its own keys to a section, or a section of its
		 * own, and cleans them through `meraf_blogger_clean_setting`.
		 *
		 * @param array<string, list<string>> $sections Section => keys.
		 */
		$sections = apply_filters( 'meraf_blogger_setting_sections', self::SECTIONS );

		return is_array( $sections ) ? $sections : self::SECTIONS;
	}

	/**
	 * The image modes a plan may use: Free's own, and an extension's.
	 *
	 * @return list<string>
	 */
	public static function image_modes(): array {
		/**
		 * Filters the image modes a plan may choose.
		 *
		 * @param list<string> $modes Free's own: none, media, title_card.
		 */
		$modes = apply_filters( 'meraf_blogger_image_modes', self::IMAGE_MODES );

		return is_array( $modes ) ? array_values( array_unique( array_map( 'strval', $modes ) ) ) : self::IMAGE_MODES;
	}

	/**
	 * The settings as stored, merged over the defaults, for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Every setting with its default.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		/**
		 * Filters the settings and their defaults: an extension adds its own.
		 *
		 * Free's own keys can't be removed or changed here.
		 *
		 * @param array<string, mixed> $defaults Setting => default.
		 */
		$defaults = apply_filters( 'meraf_blogger_setting_defaults', self::own() );

		return array_merge( is_array( $defaults ) ? $defaults : [], self::own() );
	}

	/**
	 * The settings Free owns, with their defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function own(): array {
		return [
			// The website.
			'site_type'            => '',
			'about'                => '',
			'readers'              => '',
			'region'               => '',
			'language'             => '',
			// Voice.
			'tone'                 => '',
			'point_of_view'        => 'we_you',
			'reading_level'        => 'plain',
			'spelling'             => 'auto',
			// Words and facts.
			'words_prefer'         => '',
			'words_never'          => '',
			'machine_phrases'      => implode( "\n", self::default_machine_phrases() ),
			'facts'                => '',
			'claims_never'         => '',
			'cautions'             => '',
			// Links and the call to action.
			'link_pages'           => '',
			'cta_text'             => '',
			'cta_url'              => '',
			'cta_mode'             => 'end',
			'competitors'          => '',
			'name_competitors'     => false,
			'instructions'         => '',
			// Publishing.
			'review_mode'          => 'approve',
			'author_id'            => 0,
			'author_is'            => 'person',
			'ai_line'              => false,
			'ai_line_text'         => '',
			'comments'             => 'default',
			'max_per_run'          => 1,
			// Images.
			'image_mode'           => 'none',
			'card_background'      => '#1d2327',
			'card_text'            => '#ffffff',
			'card_accent'          => '#72aee6',
			'card_site_name'       => true,
			'card_icon'            => true,
			// Pictures made by AI add their own (MERAF_Blogger_Pictures::SETTINGS).
			// SEO.
			'seo_plugin'           => 'auto',
			'print_description'    => 'auto',
			'print_schema'         => 'auto',
			'purge_cache'          => true,
			'indexnow'             => false,
			// Emails.
			'email_to'             => '',
			'email_scheduled'      => true,
			'email_published'      => false,
			'email_empty_slot'     => true,
			'email_problems'       => true,
			'email_digest'         => false,
			// Access and removal.
			'only_claude'          => false,
			'remove_data'          => false,
			// Who writes (1.5.0): Claude in the owner's Claude account, or the
			// website itself with an AI provider's key (MERAF_Blogger_Providers),
			// its model ("provider|model"; '' for the provider's first that
			// writes), and the articles it may write a month (0: no limit).
			'ai_provider'          => 'claude',
			'ai_model'             => '',
			'ai_month_limit'       => 30,
			// Research again on a schedule (MERAF_Blogger_Refresh::SETTINGS)
			// and skills add their own.
		];
	}

	/**
	 * Phrases readers now recognise as machine-written (§4.9 of the plan).
	 * English: a website in another language replaces the list with its own.
	 * Each is a phrase, never a lone common word, so ordinary writing rarely
	 * trips it.
	 *
	 * @return list<string>
	 */
	public static function default_machine_phrases(): array {
		return [
			'delve',
			'delving into',
			'in today’s fast-paced world',
			'in today’s digital age',
			'in the ever-evolving',
			'ever-evolving landscape',
			'it’s important to note',
			'it is important to note',
			'it’s worth noting that',
			'unlock the power',
			'unlock the potential',
			'unleash',
			'game-changer',
			'navigate the complexities',
			'navigating the landscape',
			'a testament to',
			'rich tapestry',
			'in conclusion',
			'look no further',
			'whether you’re a seasoned',
			'embark on a journey',
			'let’s dive in',
			'dive deep into',
			'elevate your',
			'seamlessly integrate',
		];
	}

	/**
	 * All settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, [] );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : [] );
		}

		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key The setting's key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();

		return $all[ $key ] ?? ( self::defaults()[ $key ] ?? null );
	}

	/**
	 * A text setting as a list of its non-empty lines.
	 *
	 * @param string $key The setting's key.
	 * @return list<string>
	 */
	public static function lines( string $key ): array {
		return self::split_lines( (string) self::get( $key ) );
	}

	/**
	 * Non-empty, trimmed lines of a text.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	public static function split_lines( string $text ): array {
		$lines = preg_split( '/\R/u', $text );

		return array_values( array_filter( array_map( 'trim', is_array( $lines ) ? $lines : [] ), 'strlen' ) );
	}

	/**
	 * Saves one section from a form's post, cleaned.
	 *
	 * @param string               $section A key of SECTIONS.
	 * @param array<string, mixed> $posted  The form's values, unslashed.
	 * @return array<string, mixed> The settings after saving.
	 */
	public static function save_section( string $section, array $posted ): array {
		$sections = self::sections();
		if ( ! isset( $sections[ $section ] ) ) {
			return self::all();
		}

		$settings = self::all();
		foreach ( $sections[ $section ] as $key ) {
			$settings[ $key ] = self::clean( $key, $posted[ $key ] ?? null );
		}

		return self::replace( $settings );
	}

	/**
	 * Saves several settings at once (a preset, the tests), cleaned.
	 *
	 * @param array<string, mixed> $values Settings to change.
	 * @return array<string, mixed> The settings after saving.
	 */
	public static function update( array $values ): array {
		$settings = self::all();
		foreach ( $values as $key => $value ) {
			if ( array_key_exists( $key, self::defaults() ) ) {
				$settings[ $key ] = self::clean( $key, $value );
			}
		}

		return self::replace( $settings );
	}

	/**
	 * Stores the settings and forgets this request's copy.
	 *
	 * @param array<string, mixed> $settings Every setting.
	 * @return array<string, mixed>
	 */
	private static function replace( array $settings ): array {
		// A setting no part of this request knows (an extension's, while it
		// is deactivated) is kept as stored: saving any tab used to drop it.
		$known    = self::defaults();
		$stored   = get_option( self::OPTION, [] );
		$settings = array_intersect_key( $settings, $known ) + ( is_array( $stored ) ? array_diff_key( $stored, $known ) : [] );
		update_option( self::OPTION, $settings );
		self::$cache = null;

		return self::all();
	}

	/**
	 * Forgets this request's copy (after another process saved).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Cleans one value by its key.
	 *
	 * @param string $key   The setting's key.
	 * @param mixed  $value The value posted.
	 * @return mixed
	 */
	public static function clean( string $key, $value ) {
		$defaults = self::defaults();

		switch ( $key ) {
			case 'site_type':
				$value = sanitize_key( (string) $value );
				return '' === $value || MERAF_Blogger_Presets::exists( $value ) ? $value : '';

			case 'language':
				return self::clean_locale( (string) $value );

			case 'region':
			case 'cta_text':
			case 'ai_line_text':
				return self::text( $value, 300 );

			case 'cta_url':
				return MERAF_Blogger_Links::stored( (string) $value );

			case 'about':
			case 'readers':
			case 'tone':
			case 'instructions':
				return self::textarea( $value, 4000 );

			case 'facts':
				// Not through textarea(): sanitize_textarea_field() strips the
				// %-encoded characters a source's address keeps, as for
				// link_pages. Each line's text and its sources are cleaned
				// apart (fact_line()).
				$value = is_scalar( $value ) ? mb_substr( wp_strip_all_tags( (string) $value ), 0, 20000 ) : '';
				return implode( "\n", array_slice( array_values( array_filter( array_map( [ self::class, 'fact_line' ], self::split_lines( $value ) ), 'strlen' ) ), 0, 200 ) );

			case 'words_prefer':
			case 'words_never':
			case 'machine_phrases':
			case 'claims_never':
			case 'cautions':
			case 'competitors':
				return implode( "\n", array_slice( array_map( static fn( $line ) => self::text( $line, 300 ), self::split_lines( self::textarea( $value, 20000 ) ) ), 0, 200 ) );

			case 'link_pages':
				// Not through textarea(): sanitize_textarea_field() strips the
				// %-encoded characters addresses keep. Each address and label
				// is cleaned on its own by parse_pages().
				$value = is_scalar( $value ) ? mb_substr( wp_strip_all_tags( (string) $value ), 0, 20000 ) : '';
				return implode( "\n", array_map( [ self::class, 'link_line' ], MERAF_Blogger_Links::parse_pages( $value ) ) );

			case 'point_of_view':
				return self::one_of( $value, [ 'we_you', 'i_you', 'neutral' ], $defaults[ $key ] );

			case 'reading_level':
				return self::one_of( $value, [ 'plain', 'general', 'expert' ], $defaults[ $key ] );

			case 'spelling':
				return self::one_of( $value, [ 'auto', 'us', 'uk', 'oxford' ], $defaults[ $key ] );

			case 'cta_mode':
				return self::one_of( $value, [ 'end', 'none' ], $defaults[ $key ] );

			case 'review_mode':
				return self::one_of( $value, self::REVIEW_MODES, $defaults[ $key ] );

			case 'comments':
				return self::one_of( $value, [ 'default', 'open', 'closed' ], $defaults[ $key ] );

			case 'image_mode':
				// The mode stored stays when it's posted again, even one no part
				// of this request offers (an extension's, while it's off).
				if ( is_string( $value ) && '' !== $value && self::get( 'image_mode' ) === $value ) {
					return sanitize_key( $value );
				}
				return self::one_of( $value, self::image_modes(), $defaults[ $key ] );

			case 'ai_provider':
				return self::one_of( $value, MERAF_Blogger_Providers::CHOICES, $defaults[ $key ] );

			case 'ai_month_limit':
				return is_numeric( $value ) ? max( 0, min( 1000, (int) $value ) ) : $defaults[ $key ];

			case 'ai_model':
				return self::model_id( $value );

			case 'seo_plugin':
				return self::one_of( $value, array_merge( [ 'auto', 'none' ], array_keys( MERAF_Blogger_SEO::PLUGINS ) ), $defaults[ $key ] );

			case 'print_description':
			case 'print_schema':
				return self::one_of( $value, [ 'auto', 'on', 'off' ], $defaults[ $key ] );

			case 'author_is':
				return self::one_of( $value, [ 'person', 'organization' ], $defaults[ $key ] );

			case 'author_id':
				$user = get_userdata( max( 0, (int) $value ) );
				return $user && user_can( $user, 'edit_posts' ) ? (int) $user->ID : 0;

			case 'max_per_run':
				return max( 1, min( 10, (int) $value ) );

			case 'card_background':
			case 'card_text':
			case 'card_accent':
				$color = sanitize_hex_color( (string) $value );
				return is_string( $color ) && 7 === strlen( $color ) ? strtolower( $color ) : $defaults[ $key ];

			case 'email_to':
				$emails = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) $value ) ) ), 'is_email' );
				return implode( ', ', array_slice( array_values( $emails ), 0, 5 ) );

			default:
				if ( is_bool( $defaults[ $key ] ?? null ) ) {
					$clean = ! empty( $value ) && '0' !== $value;
				} elseif ( is_int( $defaults[ $key ] ?? null ) ) {
					$clean = is_numeric( $value ) ? (int) $value : $defaults[ $key ];
				} else {
					$clean = self::text( $value, 300 );
				}
				if ( array_key_exists( $key, self::own() ) ) {
					return $clean;
				}
				/**
				 * Filters an extension's setting as it's saved.
				 *
				 * Called only for keys Free doesn't own, after Free's own
				 * cleaning by the default's type (a checkbox, a number or a
				 * line of text).
				 *
				 * @param mixed  $clean    The value, cleaned by its default's type.
				 * @param string $key      The setting.
				 * @param mixed  $value    The value as it was given.
				 * @param mixed  $fallback The setting's default.
				 */
				return apply_filters( 'meraf_blogger_clean_setting', $clean, $key, $value, $defaults[ $key ] ?? null );
		}
	}

	/**
	 * A model's id as stored: "provider|model", as MERAF_Blogger_AI::models()
	 * (and an extension's picture models) list them.
	 *
	 * @param mixed $value A model id as given.
	 */
	public static function model_id( $value ): string {
		return mb_substr( (string) preg_replace( '/[^A-Za-z0-9._:\/|-]/', '', is_scalar( $value ) ? (string) $value : '' ), 0, 200 );
	}

	/**
	 * The review mode that applies to a plan: its own, else the website's.
	 * Presets for health, money or law lock it to a person approving each
	 * article (draft stays allowed: that's stricter still).
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	public static function review_mode( array $plan ): string {
		$mode = (string) ( $plan['review_mode'] ?? '' );
		if ( ! in_array( $mode, self::REVIEW_MODES, true ) ) {
			$mode = (string) self::get( 'review_mode' );
		}

		if ( MERAF_Blogger_Presets::review_locked() && in_array( $mode, [ 'publish', 'notify' ], true ) ) {
			return 'approve';
		}

		return in_array( $mode, self::REVIEW_MODES, true ) ? $mode : 'approve';
	}

	/**
	 * The image mode that applies to a plan.
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	public static function image_mode( array $plan ): string {
		$mode = (string) ( $plan['image_mode'] ?? '' );

		// The plan's own mode wins, even one no part of this request knows
		// (an extension's, while it's off): effective_image_mode() says what
		// it does now, and the stored choice comes back with the extension.
		return '' !== $mode ? $mode : (string) self::get( 'image_mode' );
	}

	/**
	 * What a plan's articles get now: its image mode, or a title card for a
	 * mode no part of this request can serve (an extension's, while it's
	 * off, or pictures made by AI with no provider set up).
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	public static function effective_image_mode( array $plan ): string {
		$mode      = self::image_mode( $plan );
		$effective = in_array( $mode, self::IMAGE_MODES, true ) ? $mode : 'title_card';

		/**
		 * Filters the image mode a plan's articles get now.
		 *
		 * @param string               $effective Free's answer: the mode, or `title_card` for one it doesn't know.
		 * @param string               $mode      The mode chosen (the plan's, else the website's).
		 * @param array<string, mixed> $plan      The plan.
		 */
		$effective = apply_filters( 'meraf_blogger_image_mode', $effective, $mode, $plan );

		return is_string( $effective ) && in_array( $effective, self::image_modes(), true ) ? $effective : 'title_card';
	}

	/**
	 * The author of a plan's articles: the plan's, else the website's, else
	 * the first administrator. Always a real account (the plan, §8).
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	public static function author_id( array $plan ): int {
		foreach ( [ (int) ( $plan['author_id'] ?? 0 ), (int) self::get( 'author_id' ) ] as $id ) {
			$user = $id > 0 ? get_userdata( $id ) : false;
			if ( $user && user_can( $user, 'edit_posts' ) ) {
				return (int) $user->ID;
			}
		}

		$admins = get_users(
			[
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			]
		);

		return isset( $admins[0] ) ? (int) $admins[0] : 0;
	}

	/**
	 * The article language for a plan: its own, else the website's setting,
	 * else WordPress's.
	 *
	 * @param array<string, mixed> $plan A plan.
	 */
	public static function language( array $plan ): string {
		foreach ( [ (string) ( $plan['language'] ?? '' ), (string) self::get( 'language' ) ] as $locale ) {
			if ( '' !== $locale ) {
				return $locale;
			}
		}

		return get_locale();
	}

	/**
	 * Where emails go.
	 *
	 * @return list<string>
	 */
	public static function email_recipients(): array {
		$to = array_filter( array_map( 'trim', explode( ',', (string) self::get( 'email_to' ) ) ), 'is_email' );
		if ( [] === $to ) {
			$admin = (string) get_option( 'admin_email' );
			$to    = is_email( $admin ) ? [ $admin ] : [];
		}

		return array_values( $to );
	}

	/**
	 * One line of plain text, with a length limit.
	 *
	 * @param mixed $value A value.
	 * @param int   $max   The most characters kept.
	 */
	public static function text( $value, int $max ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return mb_substr( trim( sanitize_text_field( $value ) ), 0, $max );
	}

	/**
	 * Several lines of plain text, with a length limit.
	 *
	 * @param mixed $value A value.
	 * @param int   $max   The most characters kept.
	 */
	public static function textarea( $value, int $max ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return mb_substr( trim( sanitize_textarea_field( $value ) ), 0, $max );
	}

	/**
	 * A value from a list, or the default.
	 *
	 * @param mixed        $value   A value.
	 * @param list<string> $allowed What it may be.
	 * @param string       $default What it is otherwise.
	 */
	public static function one_of( $value, array $allowed, string $default ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * A locale such as en_US or pt_BR, or ''.
	 *
	 * @param string $locale A locale.
	 */
	public static function clean_locale( string $locale ): string {
		$locale = trim( $locale );

		return 1 === preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?$/', $locale ) ? $locale : '';
	}

	/**
	 * One line of the facts list, cleaned: its text as plain text, and the
	 * pages in brackets at its end, if any, each kept as an address
	 * (MERAF_Blogger_Links::sources()), its %-encoded characters with it.
	 * A bracket that isn't addresses ("(free plan)") is the text's.
	 *
	 * @param string $line A line, tags stripped.
	 */
	private static function fact_line( string $line ): string {
		$sources = [];
		if ( 1 === preg_match( MERAF_Blogger_Links::SOURCES_AT_END, $line, $match, PREG_OFFSET_CAPTURE ) ) {
			$sources = MERAF_Blogger_Links::sources( $match[1][0] );
			$line    = substr( $line, 0, $match[0][1] );
		}

		// The text's 300 characters are the text's own: counted with its
		// sources, a long fact lost its page when the owner accepted it.
		$text = self::text( $line, 300 );
		if ( '' === $text ) {
			return '';
		}

		return [] === $sources ? $text : $text . ' (' . implode( ', ', $sources ) . ')';
	}

	/**
	 * One "address | what it is" line, as stored.
	 *
	 * @param array{url: string, label: string} $page A page.
	 */
	private static function link_line( array $page ): string {
		$url = MERAF_Blogger_Links::stored( $page['url'] );

		return '' === $page['label'] ? $url : $url . ' | ' . $page['label'];
	}

	/**
	 * The call to action's page as a full address, or ''.
	 */
	public static function cta_url(): string {
		return MERAF_Blogger_Links::absolute( (string) self::get( 'cta_url' ) );
	}
}

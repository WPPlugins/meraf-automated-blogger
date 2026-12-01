<?php
/**
 * Website types (presets) and article types.
 *
 * A preset is one JSON file in `presets/`, checked by the suite
 * (tests/test-indexing.php, "Presets"); a new one is just a file. Choosing
 * one fills in the voice, the cautions and new plans' article mix, and
 * everything stays editable. Its name shows translated when it's one of the
 * plugin's own; its text is guidance for Claude and is written in English,
 * which Claude reads whatever language the articles are in.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Presets and article types.
 */
final class MERAF_Blogger_Presets {

	/**
	 * The fields a preset file must have.
	 */
	public const FIELDS = [ 'name', 'description', 'tone', 'point_of_view', 'reading_level', 'article_types', 'words', 'links', 'sources_min', 'review_mode', 'review_locked', 'ai_line', 'cautions', 'ideas' ];

	/**
	 * The presets read this request.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $presets = null;

	/**
	 * Every preset, by key, in the order the files sort ("other" last).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$presets ) {
			return self::$presets;
		}

		self::$presets = [];
		$files         = glob( MERAF_BLOGGER_DIR . 'presets/*.json' );
		foreach ( is_array( $files ) ? $files : [] as $file ) {
			$key    = sanitize_key( basename( $file, '.json' ) );
			$preset = self::read( $file );
			if ( '' !== $key && null !== $preset ) {
				self::$presets[ $key ] = $preset;
			}
		}

		uksort(
			self::$presets,
			static function ( $a, $b ) {
				return ( 'other' === $a ) <=> ( 'other' === $b ) ?: strcmp( $a, $b );
			}
		);

		return self::$presets;
	}

	/**
	 * Reads one preset file, or null if it isn't complete. Read with
	 * WP_Filesystem's direct class, as the house rule asks for files.
	 *
	 * @param string $file The file's path.
	 * @return array<string, mixed>|null
	 */
	public static function read( string $file ): ?array {
		$files = self::filesystem();
		$json  = $files ? $files->get_contents( $file ) : false;
		$data  = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) ) {
			return null;
		}

		foreach ( self::FIELDS as $field ) {
			if ( ! array_key_exists( $field, $data ) ) {
				return null;
			}
		}

		return $data;
	}

	/**
	 * Whether a preset exists.
	 *
	 * @param string $key A preset's key.
	 */
	public static function exists( string $key ): bool {
		return isset( self::all()[ $key ] );
	}

	/**
	 * One preset.
	 *
	 * @param string $key A preset's key.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $key ): ?array {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * The website's own preset, if one is chosen.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function current(): ?array {
		return self::get( (string) MERAF_Blogger_Settings::get( 'site_type' ) );
	}

	/**
	 * Whether the website's preset requires a person to approve each article
	 * (health, money or law).
	 */
	public static function review_locked(): bool {
		$preset = self::current();

		return null !== $preset && ! empty( $preset['review_locked'] );
	}

	/**
	 * A preset's name, translated when it's one of the plugin's own.
	 *
	 * @param string $key A preset's key.
	 */
	public static function label( string $key ): string {
		$labels = [
			'software'  => __( 'Software, app or SaaS', 'meraf-automated-blogger' ),
			'store'     => __( 'Online store', 'meraf-automated-blogger' ),
			'local'     => __( 'Local business', 'meraf-automated-blogger' ),
			'agency'    => __( 'Agency, consultancy or B2B', 'meraf-automated-blogger' ),
			'events'    => __( 'Events and venues', 'meraf-automated-blogger' ),
			'blog'      => __( 'Blog or magazine', 'meraf-automated-blogger' ),
			'news'      => __( 'News', 'meraf-automated-blogger' ),
			'education' => __( 'Education and courses', 'meraf-automated-blogger' ),
			'lifestyle' => __( 'Travel, food and lifestyle', 'meraf-automated-blogger' ),
			'nonprofit' => __( 'Nonprofit or community', 'meraf-automated-blogger' ),
			'ymyl'      => __( 'Health, money or law', 'meraf-automated-blogger' ),
			'other'     => __( 'Other', 'meraf-automated-blogger' ),
		];

		if ( isset( $labels[ $key ] ) ) {
			return $labels[ $key ];
		}

		$preset = self::get( $key );

		return null !== $preset ? (string) $preset['name'] : $key;
	}

	/**
	 * Fills in the website's voice and cautions from a preset, and makes it
	 * the website's type. Plans keep their own choices; new plans start from
	 * the preset (MERAF_Blogger_Plans::defaults()).
	 *
	 * @param string $key A preset's key.
	 */
	public static function apply( string $key ): void {
		$preset = self::get( $key );
		if ( null === $preset ) {
			return;
		}

		MERAF_Blogger_Settings::update(
			[
				'site_type'     => $key,
				'tone'          => (string) $preset['tone'],
				'point_of_view' => (string) $preset['point_of_view'],
				'reading_level' => (string) $preset['reading_level'],
				'cautions'      => implode( "\n", array_map( 'strval', (array) $preset['cautions'] ) ),
				'review_mode'   => (string) $preset['review_mode'],
				'ai_line'       => ! empty( $preset['ai_line'] ),
			]
		);
	}

	/**
	 * The article types a plan rotates, with their labels.
	 *
	 * @return array<string, string>
	 */
	public static function article_types(): array {
		return [
			'how_to'      => __( 'How-to', 'meraf-automated-blogger' ),
			'list'        => __( 'List', 'meraf-automated-blogger' ),
			'guide'       => __( 'Complete guide', 'meraf-automated-blogger' ),
			'glossary'    => __( 'Glossary', 'meraf-automated-blogger' ),
			'faq'         => __( 'Questions and answers', 'meraf-automated-blogger' ),
			'comparison'  => __( 'Comparison', 'meraf-automated-blogger' ),
			'alternatives' => __( 'Alternatives', 'meraf-automated-blogger' ),
			'checklist'   => __( 'Checklist or template', 'meraf-automated-blogger' ),
			'news'        => __( 'News round-up', 'meraf-automated-blogger' ),
			'local'       => __( 'Local guide', 'meraf-automated-blogger' ),
			'products'    => __( 'Product round-up', 'meraf-automated-blogger' ),
			'case_study'  => __( 'Case study (from your facts)', 'meraf-automated-blogger' ),
			'opinion'     => __( 'Opinion (from your views)', 'meraf-automated-blogger' ),
		];
	}

	/**
	 * What each article type is, for Claude. English: guidance, not text a
	 * reader sees.
	 *
	 * @return array<string, string>
	 */
	public static function article_type_guidance(): array {
		return [
			'how_to'       => 'A how-to: what the reader needs first, then numbered steps in order, the mistakes people make, and what done looks like.',
			'list'         => 'A list: a short opening, then each item under its own heading with why it matters and how to use it. Every item earns its place; no padding to reach a round number.',
			'guide'        => 'A complete guide: the whole topic for someone starting out, from the basics to the decisions, organised so a reader can jump to the part they need.',
			'glossary'     => 'A glossary: the terms the reader meets, each defined plainly with an example, grouped or alphabetical.',
			'faq'          => 'Questions and answers: the real questions people ask about the topic, each answered directly in its first sentence, then explained.',
			'comparison'   => 'A comparison: options side by side against the criteria that matter to the reader, with a table, and when each is the right choice. Fair to every option; facts from sources.',
			'alternatives' => 'Alternatives: why people look beyond one option, then the alternatives, each with who it suits. Fair, sourced, and never disparaging.',
			'checklist'    => 'A checklist or template: a short reason to use it, then the list or template itself, ready to copy, with notes on the items people miss.',
			'news'         => 'A news round-up: what happened, when, and why it matters to this website\'s readers, each item with its source. Only events your sources confirm.',
			'local'        => 'A local guide: the place-specific facts a local reader needs (where, when, costs, rules), checked against sources and current.',
			'products'     => 'A product round-up: only this website\'s own products or services, each with who it suits and what it does, from the facts provided.',
			'case_study'   => 'A case study: only from the facts the brief provides about a real customer or project. If the brief has none for this topic, choose another article type.',
			'opinion'      => 'An opinion piece: the website\'s own view, only as the brief states it, argued with reasons and sources. If the brief states no view on the topic, choose another article type.',
		];
	}

	/**
	 * Reader stages, with their labels.
	 *
	 * @return array<string, string>
	 */
	public static function stages(): array {
		return [
			'learning'  => __( 'Just learning', 'meraf-automated-blogger' ),
			'comparing' => __( 'Comparing options', 'meraf-automated-blogger' ),
			'ready'     => __( 'Ready to choose', 'meraf-automated-blogger' ),
		];
	}

	/**
	 * WordPress's direct filesystem class, as the house rule asks for reading
	 * files (never WP_Filesystem(), which writes a test file on every call).
	 */
	public static function filesystem(): ?WP_Filesystem_Direct {
		static $files = null;

		if ( null === $files ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$files = new WP_Filesystem_Direct( null );
		}

		return $files;
	}
}

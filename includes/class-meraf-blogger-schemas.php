<?php
/**
 * JSON schemas the AI providers answer to (1.5.0), made from the same
 * schemas Claude's tools take, so an article or a proposal from OpenAI or
 * Gemini goes through exactly the code Claude's does.
 *
 * Each provider takes a different part of JSON Schema, read in their
 * plugins (AI Provider for OpenAI 1.3.0, for Google 1.3.0, for Anthropic
 * 1.0.5, 18 Nov 2026):
 * - OpenAI asks in strict mode: every property required, and
 *   additionalProperties false on every object;
 * - Google's plugin sends the older responseSchema, without
 *   additionalProperties, and an enum there is for strings only;
 * - Anthropic's structured outputs take no length or number limits.
 * So a portable schema has every property required, closed objects, enums
 * of strings only, and no minimum, maximum or length: those move into the
 * description, and the website's own cleaning enforces them anyway. A field
 * the model doesn't use comes back empty ("", [], 0, false), and prune()
 * takes it out before the answer reaches the plugin's handlers.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schemas for the AI providers.
 */
final class MERAF_Blogger_Schemas {

	/**
	 * Keys whose empty values mean something: a table's cells, which must
	 * keep their places.
	 */
	private const KEEP_EMPTY = [ 'rows', 'header' ];

	/**
	 * Numbers that mean "none" at 0.
	 */
	private const ZERO_IS_NONE = [ 'media_id', 'volume', 'difficulty', 'priority', 'index' ];

	/**
	 * A schema every provider takes.
	 *
	 * @param array<string, mixed> $schema A JSON schema.
	 * @return array<string, mixed>
	 */
	public static function portable( array $schema ): array {
		$type = $schema['type'] ?? 'string';
		$type = is_array( $type ) ? (string) reset( $type ) : (string) $type;
		$out  = [ 'type' => $type ];
		$says = [];
		if ( isset( $schema['description'] ) && '' !== (string) $schema['description'] ) {
			$says[] = rtrim( (string) $schema['description'] );
		}

		switch ( $type ) {
			case 'object':
				$properties = [];
				foreach ( (array) ( $schema['properties'] ?? [] ) as $name => $property ) {
					$properties[ (string) $name ] = self::portable( (array) $property );
				}
				// An array, never an object: Google's plugin takes
				// additionalProperties out only where properties is an
				// array, and Gemini refuses the key. (An empty object would
				// encode as [], but no schema here has one.)
				$out['properties']           = $properties;
				$out['required']             = array_keys( $properties );
				$out['additionalProperties'] = false;
				break;

			case 'array':
				$out['items'] = self::portable( (array) ( $schema['items'] ?? [ 'type' => 'string' ] ) );
				// Written for the model, so in English.
				if ( isset( $schema['minItems'] ) && (int) $schema['minItems'] > 0 ) {
					$says[] = sprintf( 'At least %d.', (int) $schema['minItems'] );
				}
				if ( isset( $schema['maxItems'] ) ) {
					$says[] = sprintf( 'At most %d.', (int) $schema['maxItems'] );
				}
				break;

			case 'string':
				if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && [] !== $schema['enum'] ) {
					$out['enum'] = array_values( array_map( 'strval', $schema['enum'] ) );
				}
				if ( isset( $schema['maxLength'] ) ) {
					$says[] = sprintf( 'At most %d characters.', (int) $schema['maxLength'] );
				}
				break;

			case 'integer':
			case 'number':
				if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) ) {
					$says[] = 'One of: ' . implode( ', ', array_map( 'strval', $schema['enum'] ) ) . '.';
				} elseif ( isset( $schema['minimum'], $schema['maximum'] ) ) {
					$says[] = sprintf( 'From %1$s to %2$s.', (string) $schema['minimum'], (string) $schema['maximum'] );
				} elseif ( isset( $schema['minimum'] ) ) {
					$says[] = sprintf( 'At least %s.', (string) $schema['minimum'] );
				}
				break;
		}

		if ( [] !== $says ) {
			$out['description'] = implode( ' ', $says );
		}

		return $out;
	}

	/**
	 * Takes out what the model left empty because the schema made it give
	 * every field: "", [], null, and 0 for the numbers where 0 means none.
	 * A table's cells keep their places.
	 *
	 * @param mixed  $value A decoded answer.
	 * @param string $key   Its key in the parent.
	 * @return mixed
	 */
	public static function prune( $value, string $key = '' ) {
		if ( ! is_array( $value ) || in_array( $key, self::KEEP_EMPTY, true ) ) {
			return $value;
		}

		$list = array_is_list( $value );
		$out  = [];
		foreach ( $value as $name => $item ) {
			$item = self::prune( $item, is_string( $name ) ? $name : $key );
			if ( null === $item || '' === $item || [] === $item ) {
				continue;
			}
			if ( is_string( $name ) && 0 === $item && in_array( $name, self::ZERO_IS_NONE, true ) ) {
				continue;
			}
			$out[ $name ] = $item;
		}

		return $list ? array_values( $out ) : $out;
	}

	/**
	 * The article, as submit-post takes it (MERAF_Blogger_Article's
	 * fields).
	 *
	 * @return array<string, mixed>
	 */
	public static function article(): array {
		$fields = MERAF_Blogger_Article::field_schemas();
		// The slot and keyword are the website's to give, never the model's.
		unset( $fields['slot'], $fields['focus_keyword'] );

		return self::portable(
			[
				'type'       => 'object',
				'properties' => $fields,
			]
		);
	}

	/**
	 * The focus keywords proposed for one slot, best first.
	 *
	 * @param array<string, mixed> $slot The slot as the brief describes it.
	 * @return array<string, mixed>
	 */
	public static function choice( array $slot ): array {
		$types  = array_values( array_column( (array) ( $slot['article_type']['allowed'] ?? [] ), 'key' ) );
		$groups = array_values( array_column( MERAF_Blogger_Profile::groups(), 'key' ) );

		return self::portable(
			[
				'type'       => 'object',
				'properties' => [
					'candidates'   => [
						'type'        => 'array',
						'description' => 'Three focus keywords for this slot, best first.',
						'minItems'    => 1,
						'maxItems'    => 3,
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'focus_keyword' => [
									'type'        => 'string',
									'description' => 'The one search the article targets, in the article\'s language.',
									'maxLength'   => 200,
								],
								'topic'         => [
									'type'        => 'string',
									'description' => 'The article\'s angle in one sentence.',
									'maxLength'   => 255,
								],
							],
						],
					],
					'reader_group' => [ 'type' => 'string' ] + ( [] !== $groups ? [ 'enum' => $groups ] : [] ),
					'stage'        => [
						'type' => 'string',
						'enum' => array_keys( MERAF_Blogger_Presets::stages() ),
					],
					'article_type' => [ 'type' => 'string' ] + ( [] !== $types ? [ 'enum' => $types ] : [] ),
				],
			]
		);
	}

	/**
	 * A proposal, as its tool takes it (save-voice-guide, save-audience-
	 * profile, save-words-facts, save-keyword-ideas).
	 *
	 * @param string $kind voice, readers, words or keywords.
	 * @return array<string, mixed>
	 */
	public static function proposal( string $kind ): array {
		$tool = [
			'voice'    => 'save-voice-guide',
			'readers'  => 'save-audience-profile',
			'words'    => 'save-words-facts',
			'keywords' => 'save-keyword-ideas',
		][ $kind ] ?? 'save-voice-guide';

		return self::portable( MERAF_Blogger_Abilities::definitions()[ $tool ]['input'] );
	}
}

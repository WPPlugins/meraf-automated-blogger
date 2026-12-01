<?php
/**
 * The voice guide and the audience profile (the plan, §4.9).
 *
 * Claude proposes them after studying the website and its readers; each
 * waits in the Writing tab until the owner accepts it, because it shapes
 * every article. Until then the brief uses the owner's own fields. What the
 * owner writes or changes always wins: an accepted profile is the owner's
 * text from then on, and a new proposal never replaces it by itself.
 *
 * Research again on a schedule (1.6.0, MERAF_Blogger_Refresh) may accept a
 * proposal for the owner, when they chose "Save automatically": only where
 * the accepted text came from a proposal (`from`), never one they wrote,
 * changed, emptied or restored (edited()). What it replaced is kept for
 * "Restore the previous version" (`previous`).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Proposals and accepted profiles.
 */
final class MERAF_Blogger_Profile {

	/**
	 * The option's name (not autoloaded: read by the brief and one tab).
	 */
	public const OPTION = 'meraf_blogger_profile';

	/**
	 * The most reader groups.
	 */
	public const MAX_GROUPS = 5;

	/**
	 * The whole profile.
	 *
	 * @return array{voice: array{proposed: ?array, accepted: ?array, previous: ?array}, audience: array{proposed: ?array, accepted: ?array, previous: ?array}, words: array{proposed: ?array}}
	 */
	public static function all(): array {
		$stored = self::stored();

		return [
			'voice'    => [
				'proposed' => self::part( $stored, 'voice', 'proposed' ),
				'accepted' => self::part( $stored, 'voice', 'accepted' ),
				'previous' => self::part( $stored, 'voice', 'previous' ),
			],
			'audience' => [
				'proposed' => self::part( $stored, 'audience', 'proposed' ),
				'accepted' => self::part( $stored, 'audience', 'accepted' ),
				'previous' => self::part( $stored, 'audience', 'previous' ),
			],
			// Accepted words and facts are the owner's own settings fields.
			'words'    => [
				'proposed' => self::part( $stored, 'words', 'proposed' ),
			],
		];
	}

	/**
	 * The words and facts fields a proposal fills, with the settings key of
	 * each.
	 */
	public const WORD_FIELDS = [
		'words_to_use' => 'words_prefer',
		'words_never'  => 'words_never',
		'facts'        => 'facts',
		'claims_never' => 'claims_never',
		'cautions'     => 'cautions',
	];

	/**
	 * What a save tool answers once its proposal is stored: an extension
	 * may save it by itself and say so (research again on a schedule).
	 *
	 * @param array<string, mixed> $response The tool's answer.
	 * @param string               $kind     keywords, words, readers or voice.
	 * @return array<string, mixed>
	 */
	public static function saved( array $response, string $kind ): array {
		/**
		 * Filters a save tool's answer once its proposal is stored (the
		 * voice guide, readers, words and facts, keyword ideas). Without an
		 * extension, a proposal waits for the owner to accept it.
		 *
		 * @param array<string, mixed> $response The answer.
		 * @param string               $kind     keywords, words, readers or voice.
		 */
		$filtered = apply_filters( 'meraf_blogger_proposal_saved', $response, $kind );

		return is_array( $filtered ) ? $filtered : $response;
	}

	/**
	 * The `save-words-facts` ability: stores Claude's proposal.
	 *
	 * @param mixed $input words_to_use, words_never, facts ({fact, source}), claims_never, cautions, summary.
	 * @return array<string, mixed>
	 */
	public static function propose_words( $input ): array {
		$input    = is_array( $input ) ? $input : [];
		$proposal = [];
		foreach ( array_keys( self::WORD_FIELDS ) as $field ) {
			if ( 'facts' === $field ) {
				$facts = [];
				foreach ( array_slice( (array) ( $input['facts'] ?? [] ), 0, 40 ) as $fact ) {
					$text = MERAF_Blogger_Settings::text( is_array( $fact ) ? ( $fact['fact'] ?? '' ) : $fact, 300 );
					// Each address the source names, nothing else in it: read
					// as one address, two pages or a note lost their spaces
					// (MERAF_Blogger_Links::sources()).
					$sources = is_array( $fact ) ? MERAF_Blogger_Links::sources( (string) ( $fact['source'] ?? '' ) ) : [];
					if ( '' !== $text ) {
						$facts[] = [] !== $sources ? $text . ' (' . implode( ', ', $sources ) . ')' : $text;
					}
				}
				$proposal['facts'] = $facts;
				continue;
			}
			$proposal[ $field ] = self::items( $input[ $field ] ?? [], 40, 300 );
		}
		$proposal['summary'] = MERAF_Blogger_Settings::textarea( $input['summary'] ?? '', 3000 );

		self::store( 'words', 'proposed', $proposal + self::stamp() );
		MERAF_Blogger_Log::add( 'tool_save_words_facts', [ 'facts' => count( $proposal['facts'] ) ], 0, MERAF_Blogger_Auth::grant_key() );

		return MERAF_Blogger_Profile::saved(
			[
				'saved'   => true,
				'status'  => 'waiting_for_owner',
				'message' => 'Saved as a proposal in the plugin\'s Writing tab, where the owner reads it and replaces their own lists with it, adds it to them, or discards it. Tell the person you are talking to where to find it.',
				'review'  => MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ) . '#mb-words',
			],
			'words'
		);
	}

	/**
	 * Uses the words and facts proposal: replacing the owner's lists, or
	 * adding the lines they don't have yet.
	 *
	 * Every line a proposal brought is remembered (a hash of it), so that
	 * scheduled research saving by itself ($auto) never adds back a line the
	 * owner had and removed.
	 *
	 * @param string $mode replace or add.
	 * @param bool   $auto Saved by scheduled research, not by the owner.
	 * @return int The lines added (add), or the lines the lists now hold (replace).
	 */
	public static function accept_words( string $mode, bool $auto = false ): int {
		$proposal = self::all()['words']['proposed'];
		if ( ! is_array( $proposal ) ) {
			return 0;
		}
		if ( ! empty( $proposal['new_only'] ) ) {
			// Scheduled research brings only the lines the lists lack:
			// replacing with them would empty the lists of everything else.
			$mode = 'add';
		}

		$seen   = array_flip( self::known_lines() );
		$values = [];
		$count  = 0;
		foreach ( self::WORD_FIELDS as $field => $setting ) {
			// One line per meaning, however it's punctuated (line_key()):
			// research done again must not pile up the same line reworded.
			$lines = [];
			foreach ( array_map( 'strval', (array) ( $proposal[ $field ] ?? [] ) ) as $line ) {
				$lines[ self::line_key( $line ) ] ??= $line;
			}
			$new = $lines;
			if ( 'add' === $mode ) {
				$mine  = MERAF_Blogger_Settings::lines( $setting );
				$known = array_flip( array_map( [ self::class, 'line_key' ], $mine ) );
				foreach ( $lines as $key => $line ) {
					if ( isset( $known[ $key ] ) || ( $auto && isset( $seen[ md5( $key ) ] ) ) ) {
						continue; // Theirs already, or theirs once and removed.
					}
					$mine[]        = $line;
					$known[ $key ] = true;
					++$count;
				}
				$lines = $mine;
			} elseif ( [] === $lines ) {
				continue; // Replacing never empties a list Claude left empty.
			} else {
				$count += count( $lines );
			}
			$values[ $setting ] = implode( "\n", $lines );
			foreach ( array_keys( $new ) as $key ) {
				$seen[ md5( (string) $key ) ] = true;
			}
		}

		MERAF_Blogger_Settings::update( $values );
		self::store( 'words', 'proposed', null );
		// The newest 3,000: enough for years of proposals of 200 lines.
		self::store( 'words', 'known', array_slice( array_keys( $seen ), -3000 ) );
		MERAF_Blogger_Log::add( 'profile_accepted', [ 'part' => 'words', 'mode' => $mode ] + ( $auto ? [ 'auto' => true ] : [] ) );

		return $count;
	}

	/**
	 * Marks the words and facts proposal as new lines only (scheduled
	 * research, 1.6.0): it is added to the owner's lists, never put in
	 * their place.
	 */
	public static function mark_words_new_only(): void {
		$proposal = self::all()['words']['proposed'];
		if ( is_array( $proposal ) ) {
			$proposal['new_only'] = true;
			self::store( 'words', 'proposed', $proposal );
		}
	}

	/**
	 * Whether a part's waiting proposal brings nothing the website hasn't
	 * got: no line the lists lack (however it's punctuated), the voice guide
	 * as it is, or the reader groups as they are.
	 *
	 * @param string $part voice, audience or words.
	 */
	public static function nothing_new( string $part ): bool {
		$all      = self::all();
		$proposal = $all[ $part ]['proposed'] ?? null;
		if ( ! is_array( $proposal ) ) {
			return false;
		}

		if ( 'words' === $part ) {
			foreach ( self::WORD_FIELDS as $field => $setting ) {
				$have = array_flip( array_map( [ self::class, 'line_key' ], MERAF_Blogger_Settings::lines( $setting ) ) );
				foreach ( (array) ( $proposal[ $field ] ?? [] ) as $line ) {
					if ( ! isset( $have[ self::line_key( (string) $line ) ] ) ) {
						return false;
					}
				}
			}
			return true;
		}
		if ( 'voice' === $part ) {
			return trim( (string) ( $proposal['text'] ?? '' ) ) === trim( self::voice_text() );
		}

		$same = static fn( array $groups ) => array_map( static fn( $group ) => [ (string) ( $group['key'] ?? '' ), (string) ( $group['name'] ?? '' ), (string) ( $group['text'] ?? '' ) ], array_values( $groups ) );

		return $same( (array) ( $proposal['groups'] ?? [] ) ) === $same( self::groups() );
	}

	/**
	 * A line reduced for comparing: lower case, no punctuation, one space
	 * between words, and a source page at its end left out, so "Example has
	 * 12 add-ons." and "example has 12 add-ons (/pricing/)" are one line, and
	 * so is "(/pricing/, https://example.org/)". Only pages or addresses in
	 * brackets go: "(free plan)" and "(Pro plan)" still differ.
	 *
	 * @param string $line A line.
	 */
	public static function line_key( string $line ): string {
		$line = (string) preg_replace( MERAF_Blogger_Links::SOURCES_AT_END, '', $line );
		$line = mb_strtolower( $line );
		$line = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $line );

		return trim( $line );
	}

	/**
	 * Hashes of every line a words and facts proposal brought.
	 *
	 * @return list<string>
	 */
	private static function known_lines(): array {
		$known = self::stored()['words']['known'] ?? [];

		return is_array( $known ) ? array_values( array_map( 'strval', $known ) ) : [];
	}

	/**
	 * The accepted voice guide's text, or ''.
	 */
	public static function voice_text(): string {
		$accepted = self::all()['voice']['accepted'];

		return is_array( $accepted ) ? (string) ( $accepted['text'] ?? '' ) : '';
	}

	/**
	 * The reader groups the brief uses: the accepted profile's, else one
	 * group made from the owner's "who it's for".
	 *
	 * @return list<array{key: string, name: string, text: string}>
	 */
	public static function groups(): array {
		$accepted = self::all()['audience']['accepted'];
		if ( is_array( $accepted ) && ! empty( $accepted['groups'] ) ) {
			return array_values( $accepted['groups'] );
		}

		$readers = (string) MERAF_Blogger_Settings::get( 'readers' );

		return [
			[
				'key'  => 'readers',
				'name' => __( 'Readers', 'meraf-automated-blogger' ),
				'text' => $readers,
			],
		];
	}

	/**
	 * The `save-voice-guide` ability: stores Claude's proposal.
	 *
	 * @param array<string, mixed> $input summary, traits, sentences, words_we_use, words_we_avoid, examples.
	 * @return array<string, mixed>
	 */
	public static function propose_voice( $input ): array {
		$input = is_array( $input ) ? $input : [];
		$text  = self::voice_from( $input );

		self::store( 'voice', 'proposed', [ 'text' => $text ] + self::stamp() );
		MERAF_Blogger_Log::add( 'tool_save_voice_guide', [ 'characters' => mb_strlen( $text ) ], 0, MERAF_Blogger_Auth::grant_key() );

		return MERAF_Blogger_Profile::saved(
			[
				'saved'   => true,
				'status'  => 'waiting_for_owner',
				'message' => 'Saved as a proposal. It waits in the plugin\'s Writing tab until the website\'s owner reads and accepts it; until then articles use the owner\'s own voice settings. Tell the person you are talking to where to find it.',
				'review'  => MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ) . '#mb-voice',
			],
			'voice'
		);
	}

	/**
	 * The `save-audience-profile` ability: stores Claude's proposal.
	 *
	 * @param array<string, mixed> $input groups: name, who, wants, worries, questions, words, knows.
	 * @return array<string, mixed>
	 */
	public static function propose_audience( $input ): array {
		$input  = is_array( $input ) ? $input : [];
		$groups = self::groups_from( (array) ( $input['groups'] ?? [] ) );

		self::store( 'audience', 'proposed', [ 'groups' => $groups ] + self::stamp() );
		MERAF_Blogger_Log::add( 'tool_save_audience_profile', [ 'groups' => count( $groups ) ], 0, MERAF_Blogger_Auth::grant_key() );

		return MERAF_Blogger_Profile::saved(
			[
				'saved'   => true,
				'status'  => 'waiting_for_owner',
				'groups'  => array_column( $groups, 'name' ),
				'message' => 'Saved as a proposal. It waits in the plugin\'s Writing tab until the website\'s owner reads and accepts it. Tell the person you are talking to where to find it.',
				'review'  => MERAF_Blogger::screen_url( [ 'tab' => 'writing' ] ) . '#mb-audience',
			],
			'readers'
		);
	}

	/**
	 * Accepts a proposal: it becomes the accepted text, and the proposal is
	 * cleared. What it replaces is kept, for "Restore the previous version".
	 *
	 * @param string $part voice or audience.
	 * @param bool   $auto Accepted by scheduled research, not by the owner.
	 */
	public static function accept( string $part, bool $auto = false ): void {
		$all = self::all();
		if ( ! in_array( $part, [ 'voice', 'audience' ], true ) || ! is_array( $all[ $part ]['proposed'] ) ) {
			return;
		}

		$accepted = $all[ $part ]['proposed'];
		unset( $accepted['by'] );
		$accepted['at']   = time();
		$accepted['from'] = 'proposal';
		if ( $auto ) {
			$accepted['auto'] = true;
		}

		self::store( $part, 'previous', $all[ $part ]['accepted'] );
		self::store( $part, 'accepted', $accepted );
		self::store( $part, 'proposed', null );
		self::store( $part, 'edited', null );
		MERAF_Blogger_Log::add( 'profile_accepted', [ 'part' => $part ] + ( $auto ? [ 'auto' => true ] : [] ) );
	}

	/**
	 * Puts back what the last accepted proposal replaced. The owner chose
	 * it, so it counts as theirs: scheduled research never replaces it by
	 * itself.
	 *
	 * @param string $part voice or audience.
	 * @return bool Whether there was one to restore.
	 */
	public static function restore( string $part ): bool {
		$all = self::all();
		if ( ! in_array( $part, [ 'voice', 'audience' ], true ) || ! is_array( $all[ $part ]['previous'] ) ) {
			return false;
		}

		self::store( $part, 'accepted', $all[ $part ]['previous'] );
		self::store( $part, 'previous', null );
		self::store( $part, 'edited', [ 'at' => time() ] );
		MERAF_Blogger_Log::add( 'profile_restored', [ 'part' => $part ] );

		return true;
	}

	/**
	 * Whether the voice guide or the reader groups are the owner's own:
	 * written or changed by hand, emptied, or restored. An accepted text
	 * from before 1.6.0 has no `from` and counts as theirs.
	 *
	 * @param string $part voice or audience.
	 */
	public static function edited( string $part ): bool {
		$stored   = self::stored();
		$accepted = self::part( $stored, $part, 'accepted' );

		return null !== self::part( $stored, $part, 'edited' ) || ( null !== $accepted && 'proposal' !== ( $accepted['from'] ?? '' ) );
	}

	/**
	 * A waiting proposal's fingerprint, '' when none waits. The owner's
	 * Accept, Add, Replace and Discard forms carry it, and change nothing
	 * if the proposal changed since the page was printed: a run's newer
	 * proposal was accepted in its place, unread (review, 27 Nov 2026).
	 *
	 * @param string $part voice, audience or words.
	 */
	public static function seal( string $part ): string {
		$proposal = in_array( $part, [ 'voice', 'audience', 'words' ], true ) ? self::part( self::stored(), $part, 'proposed' ) : null;

		return is_array( $proposal ) ? md5( (string) wp_json_encode( $proposal ) ) : '';
	}

	/**
	 * Throws a proposal away.
	 *
	 * @param string $part voice or audience.
	 */
	public static function discard( string $part ): void {
		if ( in_array( $part, [ 'voice', 'audience', 'words' ], true ) ) {
			self::store( $part, 'proposed', null );
		}
	}

	/**
	 * Saves the owner's own edit of the accepted voice guide.
	 *
	 * @param string $text The guide.
	 */
	public static function save_voice( string $text ): void {
		$text = MERAF_Blogger_Settings::textarea( $text, 8000 );
		if ( self::voice_text() === $text ) {
			return; // Saved unchanged: what was accepted stays as it was.
		}
		self::store( 'voice', 'accepted', '' === $text ? null : [ 'text' => $text, 'at' => time() ] );
		self::store( 'voice', 'edited', [ 'at' => time() ] );
	}

	/**
	 * Saves the owner's own edit of the reader groups.
	 *
	 * @param list<array{name?: string, text?: string, key?: string}> $groups Groups.
	 */
	public static function save_groups( array $groups ): void {
		$clean = [];
		$keys  = [];
		foreach ( $groups as $group ) {
			$name = MERAF_Blogger_Settings::text( $group['name'] ?? '', 80 );
			$text = MERAF_Blogger_Settings::textarea( $group['text'] ?? '', 3000 );
			if ( '' === $name ) {
				continue;
			}
			$key     = self::unique_key( sanitize_key( (string) ( $group['key'] ?? '' ) ) ?: sanitize_title( $name ), $keys );
			$keys[]  = $key;
			$clean[] = [
				'key'  => $key,
				'name' => $name,
				'text' => $text,
			];
			if ( count( $clean ) >= self::MAX_GROUPS ) {
				break;
			}
		}

		$accepted = self::all()['audience']['accepted'];
		$current  = is_array( $accepted ) ? array_values( (array) ( $accepted['groups'] ?? [] ) ) : [];
		$compare  = static fn( array $groups ) => array_map( static fn( $group ) => [ (string) ( $group['key'] ?? '' ), (string) ( $group['name'] ?? '' ), (string) ( $group['text'] ?? '' ) ], $groups );
		if ( $compare( $clean ) === $compare( $current ) ) {
			return; // Saved unchanged: what was accepted stays as it was.
		}

		self::store( 'audience', 'accepted', [] === $clean ? null : [ 'groups' => $clean, 'at' => time() ] );
		self::store( 'audience', 'edited', [ 'at' => time() ] );
	}

	/**
	 * The voice guide as text, from Claude's structured proposal. Plain text
	 * the owner can edit; the brief sends it as it is.
	 *
	 * @param array<string, mixed> $input The proposal.
	 */
	public static function voice_from( array $input ): string {
		$lines   = [];
		$summary = MERAF_Blogger_Settings::textarea( $input['summary'] ?? '', 1500 );
		if ( '' !== $summary ) {
			$lines[] = $summary;
		}

		$lists = [
			'traits'         => __( 'How it sounds', 'meraf-automated-blogger' ),
			'sentences'      => __( 'Sentences and paragraphs', 'meraf-automated-blogger' ),
			'words_we_use'   => __( 'Words and phrases it uses', 'meraf-automated-blogger' ),
			'words_we_avoid' => __( 'Words and phrases it avoids', 'meraf-automated-blogger' ),
			'examples'       => __( 'Examples in this voice', 'meraf-automated-blogger' ),
		];
		foreach ( $lists as $field => $heading ) {
			$items = self::items( $input[ $field ] ?? [], 12, 400 );
			if ( [] === $items ) {
				continue;
			}
			$lines[] = '';
			$lines[] = $heading . ':';
			foreach ( $items as $item ) {
				$lines[] = '- ' . $item;
			}
		}

		return MERAF_Blogger_Settings::textarea( implode( "\n", $lines ), 8000 );
	}

	/**
	 * Reader groups from Claude's structured proposal, each as a name and a
	 * text the owner can edit.
	 *
	 * @param array<int, mixed> $input Groups.
	 * @return list<array{key: string, name: string, text: string}>
	 */
	public static function groups_from( array $input ): array {
		$fields = [
			'who'       => __( 'Who they are', 'meraf-automated-blogger' ),
			'wants'     => __( 'What they want', 'meraf-automated-blogger' ),
			'worries'   => __( 'What worries them', 'meraf-automated-blogger' ),
			'questions' => __( 'Questions they ask', 'meraf-automated-blogger' ),
			'words'     => __( 'Words they use', 'meraf-automated-blogger' ),
			'knows'     => __( 'What they already know', 'meraf-automated-blogger' ),
		];

		// A group given the key of one the website has keeps it (1.6.0):
		// plans choose reader groups by key, and the rotation counts by key,
		// so research done again must not unhook them by a new name.
		$current = array_column( self::groups(), 'key' );
		$found   = [];
		foreach ( array_slice( array_values( $input ), 0, self::MAX_GROUPS ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$name = MERAF_Blogger_Settings::text( $group['name'] ?? '', 80 );
			if ( '' === $name ) {
				continue;
			}

			$lines = [];
			foreach ( $fields as $field => $heading ) {
				$value = $group[ $field ] ?? '';
				if ( is_array( $value ) ) {
					$items = self::items( $value, 10, 300 );
					if ( [] !== $items ) {
						$lines[] = $heading . ': ' . implode( '; ', $items );
					}
				} else {
					$text = MERAF_Blogger_Settings::text( $value, 600 );
					if ( '' !== $text ) {
						$lines[] = $heading . ': ' . $text;
					}
				}
			}

			$found[] = [
				'given' => sanitize_key( (string) ( $group['key'] ?? '' ) ),
				'name'  => $name,
				'text'  => implode( "\n", $lines ),
			];
		}

		// Kept keys first, so a new group's name can't take one of them.
		$keys = [];
		foreach ( $found as $index => $group ) {
			if ( '' !== $group['given'] && in_array( $group['given'], $current, true ) && ! in_array( $group['given'], $keys, true ) ) {
				$found[ $index ]['key'] = $group['given'];
				$keys[]                 = $group['given'];
			}
		}

		$groups = [];
		foreach ( $found as $group ) {
			if ( ! isset( $group['key'] ) ) {
				$group['key'] = self::unique_key( sanitize_title( $group['name'] ), $keys );
				$keys[]       = $group['key'];
			}
			$groups[] = [
				'key'  => $group['key'],
				'name' => $group['name'],
				'text' => $group['text'],
			];
		}

		return $groups;
	}

	/**
	 * Cleaned list items.
	 *
	 * @param mixed $value A list.
	 * @param int   $max   The most items.
	 * @param int   $chars The most characters each.
	 * @return list<string>
	 */
	private static function items( $value, int $max, int $chars ): array {
		$items = [];
		foreach ( is_array( $value ) ? $value : [] as $item ) {
			$item = MERAF_Blogger_Settings::text( $item, $chars );
			if ( '' !== $item ) {
				$items[] = $item;
			}
		}

		return array_slice( $items, 0, $max );
	}

	/**
	 * A key not yet taken.
	 *
	 * @param string       $key   A key.
	 * @param list<string> $taken Keys taken.
	 */
	private static function unique_key( string $key, array $taken ): string {
		$key  = '' === $key ? 'group' : substr( $key, 0, 50 );
		$base = $key;
		$n    = 2;
		while ( in_array( $key, $taken, true ) ) {
			$key = $base . '-' . $n++;
		}

		return $key;
	}

	/**
	 * When, and through which app, a proposal came.
	 *
	 * @return array{at: int, by: string}
	 */
	private static function stamp(): array {
		return [
			'at' => time(),
			'by' => MERAF_Blogger_Auth::client_name(),
		];
	}

	/**
	 * The stored option.
	 *
	 * @return array<string, mixed>
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION, [] );

		return is_array( $stored ) ? $stored : [];
	}

	/**
	 * One part of the stored profile.
	 *
	 * @param array<string, mixed> $stored The option.
	 * @param string               $part   voice or audience.
	 * @param string               $which  proposed or accepted.
	 * @return array<string, mixed>|null
	 */
	private static function part( array $stored, string $part, string $which ): ?array {
		$value = $stored[ $part ][ $which ] ?? null;

		return is_array( $value ) ? $value : null;
	}

	/**
	 * Stores one part.
	 *
	 * @param string            $part  voice, audience or words.
	 * @param string            $which proposed, accepted, previous, edited (voice and audience) or known (words).
	 * @param array<mixed>|null $value The value, or null to clear it.
	 */
	private static function store( string $part, string $which, ?array $value ): void {
		$stored = self::stored();

		$stored[ $part ][ $which ] = $value;
		update_option( self::OPTION, $stored, false );
	}
}

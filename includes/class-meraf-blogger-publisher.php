<?php
/**
 * Turns an article into a post and files it by its review mode, and keeps
 * the plugin's posts moving: approval, a missed schedule, going live.
 *
 * A post is made as soon as Claude sends an article, even one with
 * problems: it waits as a draft marked "needs changes" until revise-post
 * fixes it, so Claude sends only what changes, not the whole article again.
 * Nothing with a problem is ever scheduled.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Posts.
 */
final class MERAF_Blogger_Publisher {

	/**
	 * In "Schedule and email me", the least time the owner gets between the
	 * email and the article going live.
	 */
	public const NOTICE = 30 * MINUTE_IN_SECONDS;

	/**
	 * Hooks going live, and the approval handler.
	 */
	public static function init(): void {
		add_action( 'transition_post_status', [ self::class, 'transition' ], 10, 3 );
		add_action( 'admin_post_meraf_blogger_approve', [ self::class, 'approve_handler' ] );
	}

	/**
	 * The `submit-post` ability.
	 *
	 * @param mixed $input The article, with its slot and focus keyword.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function submit( $input ) {
		$input      = is_array( $input ) ? $input : [];
		$key        = (string) ( $input['slot'] ?? '' );
		$connection = MERAF_Blogger_Auth::connection_key();
		$row        = MERAF_Blogger_Slots::row( $key );

		if ( null === $row || 'skipped' === $row['slot_state'] ) {
			return new WP_Error( 'meraf_blogger_not_reserved', 'That slot isn\'t reserved. Call reserve-slot with it and the focus keyword first.' );
		}
		if ( 'filled' === $row['slot_state'] ) {
			return new WP_Error(
				'meraf_blogger_slot_filled',
				$row['grant_key'] === $connection
					? sprintf( 'This slot already has your article (post_id %d). To change it, call revise-post with that post_id and only the fields that change.', (int) $row['post_id'] )
					: 'That slot already has an article. Call get-brief for the open slots.'
			);
		}
		if ( $row['grant_key'] !== $connection ) {
			return new WP_Error( 'meraf_blogger_slot_held', 'Another run holds that slot. Reserve an open slot with reserve-slot first.' );
		}

		$plan = MERAF_Blogger_Plans::get( (int) $row['plan_id'] );
		if ( null === $plan || empty( $plan['enabled'] ) ) {
			return new WP_Error( 'meraf_blogger_plan_off', 'This slot\'s plan was turned off or deleted since you reserved it. Nothing was saved; call get-brief.' );
		}

		$given = (string) ( $input['focus_keyword'] ?? '' );
		if ( '' !== $given && MERAF_Blogger_Keywords::normalise( $given ) !== (string) $row['keyword_norm'] ) {
			return new WP_Error( 'meraf_blogger_other_keyword', sprintf( 'You reserved this slot for the focus keyword "%1$s", not "%2$s". Write for the reserved keyword, or reserve again with the new one.', (string) $row['keyword'], $given ) );
		}

		$input['focus_keyword'] = (string) $row['keyword'];
		foreach ( [ 'reader_group', 'stage', 'article_type' ] as $field ) {
			if ( empty( $input[ $field ] ) ) {
				$input[ $field ] = (string) $row[ $field ];
			}
		}

		$cleaned = MERAF_Blogger_Article::clean( $input );
		$article = $cleaned['article'];
		$author  = MERAF_Blogger_Settings::author_id( $plan );
		if ( $author <= 0 ) {
			return new WP_Error( 'meraf_blogger_no_author', 'The website has no author for articles. Ask the owner to choose one in the plugin\'s settings.' );
		}

		// The post first, as a plain draft: the slot is filled only by a post
		// that exists, under the guard that it's still this run's hold.
		$post_id = wp_insert_post(
			wp_slash(
				[
					'post_type'    => (string) $plan['post_type'],
					'post_status'  => 'draft',
					'post_title'   => '' !== $article['title'] ? $article['title'] : (string) $row['keyword'],
					'post_author'  => $author,
					'post_content' => '',
				]
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return new WP_Error( 'meraf_blogger_post_failed', 'The website couldn\'t create the post (' . $post_id->get_error_message() . '). Try again in a minute.' );
		}

		if ( ! MERAF_Blogger_Slots::fill( $key, (int) $post_id, $connection ) ) {
			wp_delete_post( (int) $post_id, true );
			return new WP_Error( 'meraf_blogger_slot_lost', 'Your hold on this slot ran out and another run took it, so nothing was saved. Call get-brief and reserve an open slot.' );
		}

		update_post_meta( $post_id, '_meraf_blogger_slot', $key );
		update_post_meta( $post_id, '_meraf_blogger_plan', (int) $plan['id'] );
		// update_post_meta() unslashes what it stores: every text goes in slashed.
		update_post_meta( $post_id, '_meraf_blogger_keyword', wp_slash( (string) $row['keyword'] ) );
		update_post_meta( $post_id, '_meraf_blogger_keyword_norm', wp_slash( (string) $row['keyword_norm'] ) );
		update_post_meta( $post_id, '_meraf_blogger_grant', $connection );
		update_post_meta( $post_id, '_meraf_blogger_client', wp_slash( MERAF_Blogger_Auth::client_name() ) );
		update_post_meta( $post_id, '_meraf_blogger_submitted_at', time() );
		update_post_meta( $post_id, '_meraf_blogger_publish_at', strtotime( $row['slot_at'] . ' UTC' ) + 60 * MERAF_Blogger_Schedule::jitter( $key, (int) $plan['jitter'] ) );

		$result = self::apply( (int) $post_id, $article, $plan, $cleaned['problems'] );

		MERAF_Blogger_Log::add(
			'tool_submit_post',
			[
				'slot'     => $key,
				'state'    => $result['status'],
				'problems' => count( $result['problems'] ),
				'words'    => $result['words'],
			],
			(int) $post_id,
			MERAF_Blogger_Auth::grant_key()
		);

		return $result;
	}

	/**
	 * The `revise-post` ability: changes an article of this plugin's that
	 * isn't published yet, and nobody has edited by hand.
	 *
	 * @param mixed $input post_id, and the fields that change.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function revise( $input ) {
		$input   = is_array( $input ) ? $input : [];
		$post_id = max( 0, (int) ( $input['post_id'] ?? 0 ) );
		$post    = get_post( $post_id );
		$key     = $post instanceof WP_Post ? (string) get_post_meta( $post_id, '_meraf_blogger_slot', true ) : '';

		if ( ! $post instanceof WP_Post || '' === $key ) {
			return new WP_Error( 'meraf_blogger_not_ours', 'There is no article of this plugin\'s with that post_id.' );
		}
		if ( ! in_array( $post->post_status, [ 'draft', 'pending', 'future' ], true ) ) {
			return new WP_Error( 'meraf_blogger_not_editable', 'That article is ' . $post->post_status . ': only articles that aren\'t published yet can be changed.' );
		}
		if ( md5( (string) $post->post_content ) !== (string) get_post_meta( $post_id, '_meraf_blogger_content_hash', true ) ) {
			return new WP_Error( 'meraf_blogger_edited', 'Someone has edited this article on the website since you sent it, so it is theirs now: it can\'t be changed through revise-post.' );
		}

		$plan = MERAF_Blogger_Plans::get( (int) get_post_meta( $post_id, '_meraf_blogger_plan', true ) );
		if ( null === $plan ) {
			return new WP_Error( 'meraf_blogger_plan_off', 'This article\'s plan was deleted, so it can\'t be changed through the plugin.' );
		}

		$stored = get_post_meta( $post_id, '_meraf_blogger_article', true );
		if ( ! is_array( $stored ) ) {
			return new WP_Error( 'meraf_blogger_no_source', 'The website has no stored copy of this article to change.' );
		}

		unset( $input['focus_keyword'], $input['slot'] );
		$merged                              = MERAF_Blogger_Article::merge( $stored, $input );
		$merged['article']['focus_keyword']  = (string) get_post_meta( $post_id, '_meraf_blogger_keyword', true );
		$merged['article']['reader_group']   = $stored['reader_group'] ?? '';
		$merged['article']['stage']          = $stored['stage'] ?? '';
		$merged['article']['article_type']   = $stored['article_type'] ?? '';

		$result = self::apply( $post_id, $merged['article'], $plan, $merged['problems'] );

		MERAF_Blogger_Log::add(
			'tool_revise_post',
			[
				'state'    => $result['status'],
				'problems' => count( $result['problems'] ),
			],
			$post_id,
			MERAF_Blogger_Auth::grant_key()
		);

		return $result;
	}

	/**
	 * The `skip-slot` ability.
	 *
	 * @param mixed $input slot, reason.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function skip( $input ) {
		$input  = is_array( $input ) ? $input : [];
		$key    = (string) ( $input['slot'] ?? '' );
		$reason = MERAF_Blogger_Settings::textarea( $input['reason'] ?? '', 1000 );
		if ( '' === $reason ) {
			return new WP_Error( 'meraf_blogger_no_reason', 'Say why the slot can\'t be filled well: the owner reads it.' );
		}

		$row = MERAF_Blogger_Slots::skip( $key, $reason, MERAF_Blogger_Auth::connection_key() );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		MERAF_Blogger_Log::add(
			'tool_skip_slot',
			[
				'slot'   => $key,
				'reason' => mb_substr( $reason, 0, 300 ),
			],
			0,
			MERAF_Blogger_Auth::grant_key()
		);
		MERAF_Blogger_Notify::skipped( $row );

		return [
			'skipped' => true,
			'slot'    => $key,
			'message' => 'Skipped, and the owner is told why. Go on with the next slot the brief lists, if any.',
		];
	}

	/**
	 * Builds, checks and saves an article into its post, then files it.
	 *
	 * @param int                  $post_id  The post.
	 * @param array<string, mixed> $article  A cleaned article.
	 * @param array<string, mixed> $plan     Its plan.
	 * @param list<string>         $problems Problems found while cleaning.
	 * @return array<string, mixed>
	 */
	private static function apply( int $post_id, array $article, array $plan, array $problems ): array {
		$built      = MERAF_Blogger_Article::build( $article, $plan );
		$checked    = MERAF_Blogger_Article::check( $article, $built, $plan, $post_id );
		$categories = MERAF_Blogger_Article::categories( $article, $plan );
		$tags       = MERAF_Blogger_Article::tags( $article, $plan );

		$problems = array_values( array_unique( array_merge( $problems, $checked['problems'], $categories['problems'] ) ) );
		$warnings = array_values( array_unique( array_merge( $checked['warnings'], $tags['warnings'] ) ) );

		$slug = '' !== $article['slug'] ? $article['slug'] : self::short_slug( '' !== $article['focus_keyword'] ? $article['focus_keyword'] : $article['title'] );
		$post = get_post( $post_id );
		$was  = $post instanceof WP_Post ? $post->post_status : 'draft';

		$comments = (string) MERAF_Blogger_Settings::get( 'comments' );
		$postarr  = [
			'ID'             => $post_id,
			'post_title'     => $article['title'],
			'post_name'      => $slug,
			'post_content'   => $built['content'],
			'post_excerpt'   => $article['meta_description'],
			'comment_status' => 'default' === $comments ? get_default_comment_status( (string) $plan['post_type'] ) : $comments,
			'meta_input'     => MERAF_Blogger_SEO::meta_input( $article ) + [
				'_meraf_blogger_keywords'     => $article['keywords'],
				'_meraf_blogger_sources'      => $article['sources'],
				'_meraf_blogger_reader_group' => $article['reader_group'],
				'_meraf_blogger_stage'        => $article['stage'],
				'_meraf_blogger_article_type' => $article['article_type'],
				'_meraf_blogger_note'         => $article['note_for_owner'],
				'_meraf_blogger_problems'     => $problems,
				'_meraf_blogger_warnings'     => $warnings,
				'_meraf_blogger_words'        => $built['words'],
			],
		];
		if ( [] !== $categories['ids'] ) {
			$postarr['post_category'] = $categories['ids'];
		}

		// A problem, new or brought in by a revision, keeps the article out of
		// the schedule until it's fixed.
		if ( [] !== $problems ) {
			$postarr['post_status'] = 'draft';
		}

		$updated = wp_update_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $updated ) ) {
			$problems[] = 'The website couldn\'t save the article: ' . $updated->get_error_message();
		}

		if ( is_object_in_taxonomy( (string) $plan['post_type'], 'post_tag' ) ) {
			wp_set_post_tags( $post_id, $tags['names'], false );
		}

		// Stored as cleaned, so revise-post can change single fields later;
		// the content's hash tells later whether a person edited the post.
		update_post_meta( $post_id, '_meraf_blogger_article', wp_slash( $article ) );
		$saved = get_post( $post_id );
		update_post_meta( $post_id, '_meraf_blogger_content_hash', md5( $saved instanceof WP_Post ? (string) $saved->post_content : '' ) );

		MERAF_Blogger_SEO::after_save( $post_id, $article );

		if ( [] !== $problems ) {
			update_post_meta( $post_id, '_meraf_blogger_state', 'needs_changes' );
			return self::answer( $post_id, 'needs_changes', $problems, $warnings, $built['words'] );
		}

		self::featured_image( $post_id, $article, $plan, $warnings );

		$filed_before = 'filed' === get_post_meta( $post_id, '_meraf_blogger_state', true ) && 'draft' !== $was;
		update_post_meta( $post_id, '_meraf_blogger_state', 'filed' );
		$status = $filed_before ? self::status_name( $was ) : self::file( $post_id, $plan );

		return self::answer( $post_id, $status, [], $warnings, $built['words'] );
	}

	/**
	 * Files a checked article by its plan's review mode, and emails the owner
	 * as the mode and settings ask.
	 *
	 * @param int                  $post_id The post.
	 * @param array<string, mixed> $plan    Its plan.
	 * @return string The status, in the tools' words.
	 */
	public static function file( int $post_id, array $plan ): string {
		$mode       = MERAF_Blogger_Settings::review_mode( $plan );
		$publish_at = (int) get_post_meta( $post_id, '_meraf_blogger_publish_at', true );
		$now        = time();

		if ( 'notify' === $mode ) {
			$publish_at = max( $publish_at, $now + self::NOTICE );
		}

		$status = [
			'publish' => 'future',
			'notify'  => 'future',
			'approve' => 'pending',
			'draft'   => 'draft',
		][ $mode ];
		if ( 'future' === $status && $publish_at <= $now + MINUTE_IN_SECONDS ) {
			$status     = 'publish';
			$publish_at = $now;
		}

		update_post_meta( $post_id, '_meraf_blogger_publish_at', $publish_at );
		wp_update_post(
			[
				'ID'            => $post_id,
				'post_status'   => $status,
				'post_date'     => wp_date( 'Y-m-d H:i:s', $publish_at ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $publish_at ),
				'edit_date'     => true,
			]
		);

		MERAF_Blogger_Notify::filed( $post_id, $mode );

		return self::status_name( $status );
	}

	/**
	 * Approves an article waiting for approval: scheduled for its slot, or
	 * for the plan's next open slot if that time has passed (or live now if
	 * the plan has none).
	 *
	 * @param int $post_id The post.
	 * @return string|WP_Error The status, in the tools' words.
	 */
	public static function approve( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'pending' !== $post->post_status || '' === (string) get_post_meta( $post_id, '_meraf_blogger_slot', true ) ) {
			return new WP_Error( 'meraf_blogger_not_waiting', __( 'That article isn’t waiting for approval any more.', 'meraf-automated-blogger' ) );
		}

		$publish_at = (int) get_post_meta( $post_id, '_meraf_blogger_publish_at', true );
		$plan       = MERAF_Blogger_Plans::get( (int) get_post_meta( $post_id, '_meraf_blogger_plan', true ) );
		$now        = time();

		if ( $publish_at <= $now + MINUTE_IN_SECONDS && null !== $plan ) {
			$moved = self::move_to_next_slot( $post_id, $plan );
			if ( null !== $moved ) {
				$publish_at = $moved;
			}
		}

		$status = $publish_at > $now + MINUTE_IN_SECONDS ? 'future' : 'publish';
		$publish_at = 'publish' === $status ? $now : $publish_at;
		update_post_meta( $post_id, '_meraf_blogger_publish_at', $publish_at );

		wp_update_post(
			[
				'ID'            => $post_id,
				'post_status'   => $status,
				'post_date'     => wp_date( 'Y-m-d H:i:s', $publish_at ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $publish_at ),
				'edit_date'     => true,
			]
		);
		MERAF_Blogger_Log::add( 'approved', [ 'status' => $status ], $post_id );

		return self::status_name( $status );
	}

	/**
	 * The Dashboard's Approve button.
	 */
	public static function approve_handler(): void {
		check_admin_referer( 'meraf_blogger_approve' );
		$post_id = isset( $_POST['post'] ) ? max( 0, (int) $_POST['post'] ) : 0;
		if ( ! current_user_can( MERAF_Blogger::capability() ) || ! current_user_can( 'publish_post', $post_id ) ) {
			wp_die( esc_html__( 'You can’t approve articles.', 'meraf-automated-blogger' ), 403 );
		}

		$result = self::approve( $post_id );
		wp_safe_redirect( MERAF_Blogger::screen_url( [ 'done' => is_wp_error( $result ) ? 'not_approved' : 'approved' ] ) );
		exit;
	}

	/**
	 * Publishes this plugin's scheduled articles WP-Cron missed (a website
	 * with few visits runs WP-Cron late). Run by the watch.
	 *
	 * @return int How many were published.
	 */
	public static function publish_missed(): int {
		$late = get_posts(
			[
				'post_type'      => array_values( array_keys( MERAF_Blogger_Plans::post_types() ) ),
				'post_status'    => 'future',
				'posts_per_page' => 20,
				'meta_key'       => '_meraf_blogger_slot', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the plugin's own articles only.
				'date_query'     => [
					[
						'column' => 'post_date_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS ),
					],
				],
				'fields'         => 'ids',
			]
		);

		foreach ( $late as $post_id ) {
			check_and_publish_future_post( (int) $post_id );
			MERAF_Blogger_Log::add( 'published_late', [], (int) $post_id );
		}

		return count( $late );
	}

	/**
	 * transition_post_status: logs and emails when one of the plugin's
	 * articles goes live.
	 *
	 * @param string  $new_status The new status.
	 * @param string  $old_status The old one.
	 * @param WP_Post $post       The post.
	 */
	public static function transition( $new_status, $old_status, $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post || '' === (string) get_post_meta( $post->ID, '_meraf_blogger_slot', true ) ) {
			return;
		}

		MERAF_Blogger_Log::add( 'published', [], (int) $post->ID );
		MERAF_Blogger_Notify::published( (int) $post->ID );
		MERAF_Blogger_Indexing::published( (int) $post->ID );
	}

	/**
	 * Sets the featured image the plan asks for.
	 *
	 * From the Media Library, an article Claude found no picture for gets a
	 * title card, as in the title card option, rather than no featured image
	 * (owner, 17 Nov 2026): a blog's lists and link previews show a gap
	 * otherwise. Since 1.2.0 (owner, 18 Nov 2026), a picture made by the AI
	 * provider can take the card's place: always, or when no picture in the
	 * Media Library fits. It's made in the background
	 * (MERAF_Blogger_Pictures), so the card stands in until it's ready.
	 *
	 * @param int                  $post_id  The post.
	 * @param array<string, mixed> $article  A cleaned article.
	 * @param array<string, mixed> $plan     Its plan.
	 * @param list<string>         $warnings Warnings (added to).
	 */
	private static function featured_image( int $post_id, array $article, array $plan, array &$warnings ): void {
		$mode = MERAF_Blogger_Settings::effective_image_mode( $plan );

		if ( 'media' === $mode && null !== $article['image'] && wp_attachment_is_image( (int) $article['image']['media_id'] ) ) {
			$media_id = (int) $article['image']['media_id'];
			set_post_thumbnail( $post_id, $media_id );
			if ( '' !== $article['image']['alt'] && '' === (string) get_post_meta( $media_id, '_wp_attachment_image_alt', true ) ) {
				update_post_meta( $media_id, '_wp_attachment_image_alt', wp_slash( $article['image']['alt'] ) );
			}
			self::drop_card( $post_id );
			/**
			 * Fires once a picture from the Media Library is an article's
			 * featured image: an extension stops a picture it was making.
			 *
			 * @param int $post_id The article.
			 */
			do_action( 'meraf_blogger_media_image_set', $post_id );
			return;
		}

		if ( 'none' === $mode ) {
			return;
		}

		$current = (int) get_post_thumbnail_id( $post_id );
		if ( 'title_card' !== $mode && $current > 0 && ! self::is_own_picture( $current ) ) {
			// A featured image that isn't the plugin's own stays: Claude chose
			// it in an earlier version of the article, or a person did.
			return;
		}

		/**
		 * Fires before the website sets its own featured image: an extension
		 * has one made (pictures made by AI queue theirs here).
		 *
		 * @param int                  $post_id The article.
		 * @param array<string, mixed> $article The cleaned article.
		 * @param array<string, mixed> $plan    Its plan.
		 * @param string               $mode    The image mode it gets now.
		 */
		do_action( 'meraf_blogger_featured_image', $post_id, $article, $plan, $mode );
		if ( $current > 0 && self::is_made_picture( $current ) ) {
			// The made picture stays until a new one, if asked for, is ready.
			return;
		}

		$card = (int) get_post_meta( $post_id, '_meraf_blogger_card_id', true );
		if ( $card > 0 && get_post_meta( $post_id, '_meraf_blogger_card_title', true ) === $article['title'] && get_post( $card ) instanceof WP_Post ) {
			return; // The card already shows this title.
		}

		$made = MERAF_Blogger_Title_Card::create( $post_id, $article['title'], $article['title'] );
		if ( is_wp_error( $made ) ) {
			$warnings[] = 'No title card: ' . $made->get_error_message();
			update_post_meta( $post_id, '_meraf_blogger_warnings', wp_slash( $warnings ) );
			MERAF_Blogger_Log::add( 'title_card_error', [ 'message' => $made->get_error_message() ], $post_id );
			return;
		}
		update_post_meta( $post_id, '_meraf_blogger_card_title', wp_slash( $article['title'] ) );
	}

	/**
	 * Whether an attachment is the plugin's own picture: a title card, or a
	 * picture made by AI. Read from what each stores, so a picture made
	 * before is recognised whatever is active now.
	 *
	 * @param int $attachment_id The attachment.
	 */
	public static function is_own_picture( int $attachment_id ): bool {
		return '1' === (string) get_post_meta( $attachment_id, '_meraf_blogger_card', true ) || self::is_made_picture( $attachment_id );
	}

	/**
	 * Whether an attachment is a picture made by AI (its record,
	 * `_meraf_blogger_made`): one is never replaced by a title card.
	 *
	 * @param int $attachment_id The attachment.
	 */
	public static function is_made_picture( int $attachment_id ): bool {
		return is_array( get_post_meta( $attachment_id, '_meraf_blogger_made', true ) );
	}

	/**
	 * Deletes a post's title card once a picture has taken its place (from
	 * the Media Library, or made by the AI provider): the card is the
	 * plugin's own file, made for that post alone, and would stay in the
	 * Media Library unused.
	 *
	 * @param int $post_id The post.
	 */
	public static function drop_card( int $post_id ): void {
		$card = (int) get_post_meta( $post_id, '_meraf_blogger_card_id', true );
		if ( $card <= 0 ) {
			return;
		}

		delete_post_meta( $post_id, '_meraf_blogger_card_id' );
		delete_post_meta( $post_id, '_meraf_blogger_card_title' );
		if ( $card !== (int) get_post_thumbnail_id( $post_id ) && '1' === (string) get_post_meta( $card, '_meraf_blogger_card', true ) ) {
			wp_delete_attachment( $card, true );
		}
	}

	/**
	 * When a waiting article's time has passed, moves it to the plan's next
	 * slot that nothing holds, taking that slot's row.
	 *
	 * @param int                  $post_id The post.
	 * @param array<string, mixed> $plan    Its plan.
	 * @return int|null The new publish time, or null if no slot is free.
	 */
	private static function move_to_next_slot( int $post_id, array $plan ): ?int {
		global $wpdb;

		$row = MERAF_Blogger_Slots::by_post( $post_id );
		if ( null === $row ) {
			return null;
		}

		$from  = time() + MERAF_Blogger_Schedule::MIN_LEAD;
		$slots = MERAF_Blogger_Schedule::slots( $plan, $from, $from + 60 * DAY_IN_SECONDS, 60 );
		$rows  = MERAF_Blogger_Slots::rows( array_column( $slots, 'key' ) );
		foreach ( $slots as $slot ) {
			if ( 'open' !== MERAF_Blogger_Slots::state( $rows[ $slot['key'] ] ?? null ) ) {
				continue;
			}
			// An expired hold's row would block the move's unique key.
			if ( isset( $rows[ $slot['key'] ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table: an expired hold is let go.
				$wpdb->delete( MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ), [ 'id' => (int) $rows[ $slot['key'] ]['id'] ] );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own slots table: the article's row moves with it.
			$wpdb->update(
				MERAF_Blogger_Installer::table( 'meraf_blogger_slots' ),
				[
					'slot_key'   => $slot['key'],
					'slot_at'    => gmdate( 'Y-m-d H:i:s', $slot['at'] ),
					'updated_at' => current_time( 'mysql', true ),
				],
				[ 'id' => (int) $row['id'] ]
			);
			update_post_meta( $post_id, '_meraf_blogger_slot', $slot['key'] );

			return (int) $slot['publish_at'];
		}

		return null;
	}

	/**
	 * What submit-post and revise-post answer.
	 *
	 * @param int          $post_id  The post.
	 * @param string       $status   Its status, in the tools' words.
	 * @param list<string> $problems Problems.
	 * @param list<string> $warnings Warnings.
	 * @param int          $words    Its length.
	 * @return array<string, mixed>
	 */
	private static function answer( int $post_id, string $status, array $problems, array $warnings, int $words ): array {
		$post       = get_post( $post_id );
		$publish_at = (int) get_post_meta( $post_id, '_meraf_blogger_publish_at', true );

		$next = [
			'needs_changes'        => 'The article is saved as a draft but can\'t be scheduled until these problems are fixed. Call revise-post with this post_id and only the fields that change (for one section, replace_sections). Never pad to reach a length.',
			'scheduled'            => 'Done: the article is scheduled for its slot. Go on with the next reserved slot, or end the run with a short summary.',
			'waiting_for_approval' => 'Done: the article waits for the owner\'s approval, which schedules it for its slot. Go on with the next reserved slot, or end the run with a short summary.',
			'draft'                => 'Done: the article is saved as a draft for the owner to publish. Go on with the next reserved slot, or end the run with a short summary.',
			'published'            => 'Done: the article is live. Go on with the next reserved slot, or end the run with a short summary.',
		][ $status ] ?? '';

		return [
			'post_id'    => $post_id,
			'status'     => $status,
			'title'      => $post instanceof WP_Post ? wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) : '',
			'publish_at' => $publish_at > 0 ? wp_date( 'c', $publish_at ) : '',
			'words'      => $words,
			'preview'    => $post instanceof WP_Post ? (string) get_preview_post_link( $post ) : '',
			'problems'   => $problems,
			'warnings'   => $warnings,
			'next'       => $next,
		];
	}

	/**
	 * A WordPress status in the tools' words.
	 *
	 * @param string $status A post status.
	 */
	private static function status_name( string $status ): string {
		return [
			'future'  => 'scheduled',
			'pending' => 'waiting_for_approval',
			'publish' => 'published',
		][ $status ] ?? 'draft';
	}

	/**
	 * A slug of at most 60 characters, cut at a word.
	 *
	 * @param string $text A keyword or title.
	 */
	private static function short_slug( string $text ): string {
		$slug = sanitize_title( $text );
		if ( strlen( $slug ) <= 60 ) {
			return $slug;
		}

		$cut = substr( $slug, 0, 61 );

		return rtrim( substr( $cut, 0, (int) strrpos( $cut, '-' ) ), '-' );
	}
}

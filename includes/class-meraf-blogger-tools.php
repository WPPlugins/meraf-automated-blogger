<?php
/**
 * The tools that aren't another class's: reserving a slot, and the owner's
 * keyword ideas.
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tool handlers.
 */
final class MERAF_Blogger_Tools {

	/**
	 * The `reserve-slot` ability.
	 *
	 * @param mixed $input slot, focus_keyword, topic, reader_group, stage, article_type.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function reserve_slot( $input ) {
		$input = is_array( $input ) ? $input : [];
		$key   = (string) ( $input['slot'] ?? '' );
		$slot  = MERAF_Blogger_Schedule::from_key( $key );
		$plan  = null !== $slot ? MERAF_Blogger_Plans::get( $slot['plan_id'] ) : null;

		$choice = [
			'keyword'      => MERAF_Blogger_Settings::text( $input['focus_keyword'] ?? '', 200 ),
			'topic'        => MERAF_Blogger_Settings::text( $input['topic'] ?? '', 255 ),
			'reader_group' => sanitize_key( (string) ( $input['reader_group'] ?? '' ) ),
			'stage'        => sanitize_key( (string) ( $input['stage'] ?? '' ) ),
			'article_type' => sanitize_key( (string) ( $input['article_type'] ?? '' ) ),
		];

		if ( null !== $plan ) {
			if ( '' !== $choice['article_type'] && ! in_array( $choice['article_type'], $plan['article_types'], true ) ) {
				return new WP_Error( 'meraf_blogger_article_type', sprintf( 'This plan doesn\'t write "%1$s" articles. Choose one of: %2$s.', $choice['article_type'], implode( ', ', $plan['article_types'] ) ) );
			}
			if ( '' !== $choice['stage'] && ! in_array( $choice['stage'], $plan['stages'], true ) ) {
				return new WP_Error( 'meraf_blogger_stage', sprintf( 'Choose a stage this plan writes for: %s.', implode( ', ', $plan['stages'] ) ) );
			}
			$groups = array_column( MERAF_Blogger_Profile::groups(), 'key' );
			if ( '' !== $choice['reader_group'] && ! in_array( $choice['reader_group'], $groups, true ) ) {
				return new WP_Error( 'meraf_blogger_reader_group', sprintf( 'Choose a reader group the brief lists: %s.', implode( ', ', $groups ) ) );
			}
		}

		$row = MERAF_Blogger_Slots::reserve( $key, $choice, MERAF_Blogger_Auth::connection_key() );

		MERAF_Blogger_Log::add(
			is_wp_error( $row ) ? 'tool_reserve_refused' : 'tool_reserve_slot',
			[
				'slot'    => $key,
				'keyword' => $choice['keyword'],
				'reason'  => is_wp_error( $row ) ? $row->get_error_code() : '',
			],
			0,
			MERAF_Blogger_Auth::grant_key()
		);

		if ( is_wp_error( $row ) ) {
			return $row;
		}

		return [
			'reserved'      => true,
			'slot'          => (string) $row['slot_key'],
			'focus_keyword' => (string) $row['keyword'],
			'hold_ends'     => wp_date( 'c', (int) strtotime( $row['expires_at'] . ' UTC' ) ),
			'publishes_at'  => null !== $slot ? wp_date( 'c', (int) $slot['publish_at'] ) : '',
			'next'          => 'Research and write the article, then call submit-post with this slot. The hold lasts six hours.',
		];
	}

	/**
	 * The `get-keyword-ideas` ability.
	 *
	 * @param mixed $input limit, plan_id, search.
	 * @return array<string, mixed>
	 */
	public static function keyword_ideas( $input ): array {
		$input = is_array( $input ) ? $input : [];
		$ideas = MERAF_Blogger_Keywords::ideas(
			max( 1, min( 100, (int) ( $input['limit'] ?? 30 ) ) ),
			max( 0, (int) ( $input['plan_id'] ?? 0 ) ),
			(string) ( $input['search'] ?? '' )
		);

		MERAF_Blogger_Log::add( 'tool_get_keyword_ideas', [ 'ideas' => count( $ideas ) ], 0, MERAF_Blogger_Auth::grant_key() );

		return [
			'ideas' => $ideas,
			'note'  => [] === $ideas
				? 'The owner\'s keyword list has nothing unused. Use Search Console\'s searches and your own research.'
				: 'Unused keywords from the owner\'s list, highest priority first. volume is monthly searches and difficulty 0 to 100, as the owner\'s tool reported them.',
		];
	}
}

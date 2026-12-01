<?php
/**
 * Search Console's numbers, through Site Kit by Google when it's connected:
 * the searches the website already appears for, and the pages that appear.
 *
 * Read in-process through Site Kit's own REST route, as the signed-in
 * user, so Site Kit's permissions and Google sign-in apply and this plugin
 * never holds a Google credential. Totals only: Search Console has nothing
 * about a person. Asked again after twelve hours, to spare Site Kit's quota.
 *
 * Site Kit answers only a signed-in user, and it reads that user once, at
 * init: no plugin can switch it later (it switches its own, privately, for
 * its own background work). The website's own writer runs in WP-Cron with
 * nobody signed in (1.5.0), so it uses the numbers last read for someone
 * who was: Claude's connection, "Write now" and the plugin's screens read
 * them again (19 Nov 2026).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site Kit's Search Console data.
 */
final class MERAF_Blogger_Search_Console {

	/**
	 * Site Kit's route for Search Console's search analytics.
	 */
	public const ROUTE = '/google-site-kit/v1/modules/search-console/data/searchanalytics';

	/**
	 * How long numbers are used before Site Kit is asked again.
	 */
	public const KEEP = 12 * HOUR_IN_SECONDS;

	/**
	 * How long numbers last read still serve when they can't be read again:
	 * with nobody signed in, or Site Kit refusing the user asking. Search
	 * Console's own figures cover 28 or 90 days and move slowly.
	 */
	public const SERVE = 14 * DAY_IN_SECONDS;

	/**
	 * The option the numbers are kept in, not autoloaded: per "days_dimension"
	 * the rows and when they were read, and when the screens last asked.
	 */
	public const OPTION = 'meraf_blogger_search_console';

	/**
	 * Whether Site Kit is active.
	 */
	public static function available(): bool {
		return defined( 'GOOGLESITEKIT_VERSION' );
	}

	/**
	 * The `get-search-performance` ability.
	 *
	 * @param mixed $input days (28 or 90), dimension (query or page), limit.
	 * @return array<string, mixed>
	 */
	public static function performance( $input ): array {
		$input     = is_array( $input ) ? $input : [];
		$days      = 90 === (int) ( $input['days'] ?? 28 ) ? 90 : 28;
		$dimension = 'page' === ( $input['dimension'] ?? 'query' ) ? 'page' : 'query';
		$limit     = max( 1, min( 250, (int) ( $input['limit'] ?? 100 ) ) );

		$rows = self::rows( $days, $dimension );
		MERAF_Blogger_Log::add(
			'tool_get_search_performance',
			[
				'days'      => $days,
				'dimension' => $dimension,
				'rows'      => is_wp_error( $rows ) ? 0 : count( $rows ),
			],
			0,
			MERAF_Blogger_Auth::grant_key()
		);

		if ( is_wp_error( $rows ) ) {
			return [
				'available' => false,
				'message'   => $rows->get_error_message() . ' Choose keywords from the owner\'s list and your own research instead.',
			];
		}

		$named = static fn( array $list ) => array_map( static fn( $row ) => [ $dimension => $row['key'] ] + array_diff_key( $row, [ 'key' => true ] ), $list );

		return [
			'available'    => true,
			'period_days'  => $days,
			'read_on'      => wp_date( 'Y-m-d', self::read_at( $days, $dimension ) ),
			'dimension'    => $dimension,
			'rows'         => $named( array_slice( $rows, 0, $limit ) ),
			'almost_there' => 'query' === $dimension ? $named( self::almost_there( $rows, 25 ) ) : [],
			'note'         => 'Positions are averages (1 is the top). "almost_there" lists searches the website already shows for on pages 1 to 3 below the top places: the best bets for a new, better article, if no existing post already targets them.',
		];
	}

	/**
	 * Searches between positions 8 and 30 with some impressions, most seen
	 * first: where a better article has the best chance.
	 *
	 * @param list<array<string, mixed>> $rows  Rows by query.
	 * @param int                        $limit The most returned.
	 * @return list<array<string, mixed>>
	 */
	public static function almost_there( array $rows, int $limit = 10 ): array {
		$picked = array_values(
			array_filter(
				$rows,
				static fn( $row ) => $row['position'] >= 8 && $row['position'] <= 30 && $row['impressions'] >= 10
			)
		);
		usort( $picked, static fn( $a, $b ) => $b['impressions'] <=> $a['impressions'] );

		return array_slice( $picked, 0, $limit );
	}

	/**
	 * The highlights the brief carries: the "almost there" searches, from
	 * what's kept (asking Site Kit at most once per twelve hours).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function highlights(): array {
		if ( ! self::available() ) {
			return [];
		}

		$rows = self::rows( 28, 'query' );
		if ( is_wp_error( $rows ) ) {
			return [];
		}

		return array_map( static fn( $row ) => [ 'query' => $row['key'] ] + array_diff_key( $row, [ 'key' => true ] ), self::almost_there( $rows, 10 ) );
	}

	/**
	 * Rows from Site Kit: read again after twelve hours by a signed-in user;
	 * otherwise the last read, for fourteen days.
	 *
	 * @param int    $days      28 or 90.
	 * @param string $dimension query or page.
	 * @return list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>|WP_Error
	 */
	public static function rows( int $days, string $dimension ) {
		if ( ! self::available() ) {
			return new WP_Error( 'meraf_blogger_no_site_kit', 'Search Console isn\'t connected: Site Kit by Google isn\'t active on this website.' );
		}

		$name = $days . '_' . $dimension;
		$kept = self::kept()[ $name ] ?? null;
		$age  = is_array( $kept ) && is_array( $kept['rows'] ?? null ) ? time() - (int) ( $kept['read'] ?? 0 ) : PHP_INT_MAX;
		if ( $age < self::KEEP ) {
			return $kept['rows'];
		}

		// Site Kit refuses a request with nobody signed in (WP-Cron): not asked.
		$rows = is_user_logged_in()
			? self::ask( $days, $dimension )
			: new WP_Error( 'meraf_blogger_site_kit_no_user', 'Site Kit gives Search Console\'s numbers only to a signed-in user, and this runs in the background.' );

		if ( ! is_wp_error( $rows ) ) {
			$all          = self::kept();
			$all[ $name ] = [
				'rows' => $rows,
				'read' => time(),
			];
			update_option( self::OPTION, $all, false );
			return $rows;
		}

		if ( $age < self::SERVE ) {
			return $kept['rows'];
		}

		return 'meraf_blogger_site_kit_no_user' === $rows->get_error_code()
			? new WP_Error( 'meraf_blogger_site_kit_no_user', $rows->get_error_message() . ' None were read in the last 14 days: they\'re read when Claude connects, or when the owner opens Posts → Automated Blogger.' )
			: $rows;
	}

	/**
	 * When the numbers were last read (0 if never, or too long ago to serve).
	 *
	 * @param int    $days      28 or 90.
	 * @param string $dimension query or page.
	 */
	public static function read_at( int $days = 28, string $dimension = 'query' ): int {
		$read = (int) ( self::kept()[ $days . '_' . $dimension ]['read'] ?? 0 );

		return time() - $read < self::SERVE ? $read : 0;
	}

	/**
	 * Reads the numbers the website's writer uses again, while someone is
	 * signed in: the plugin's screens (load-{page}) and "Write now". At most
	 * once an hour when Site Kit refuses, so a screen isn't slowed each time.
	 */
	public static function refresh(): void {
		if ( ! self::available() || ! is_user_logged_in() ) {
			return;
		}
		$all  = self::kept();
		$read = (int) ( $all['28_query']['read'] ?? 0 );
		if ( time() - $read < self::KEEP || time() - (int) ( $all['asked'] ?? 0 ) < HOUR_IN_SECONDS ) {
			return;
		}

		$all['asked'] = time();
		update_option( self::OPTION, $all, false );
		self::rows( 28, 'query' );
	}

	/**
	 * What is kept.
	 *
	 * @return array<string, mixed>
	 */
	private static function kept(): array {
		$kept = get_option( self::OPTION, [] );

		return is_array( $kept ) ? $kept : [];
	}

	/**
	 * Asks Site Kit, as the signed-in user.
	 *
	 * @param int    $days      28 or 90.
	 * @param string $dimension query or page.
	 * @return list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>|WP_Error
	 */
	private static function ask( int $days, string $dimension ) {
		// Search Console's numbers arrive about two days late.
		$end     = wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS );
		$start   = wp_date( 'Y-m-d', time() - ( $days + 1 ) * DAY_IN_SECONDS );
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params(
			[
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => $dimension,
				'limit'      => 1000,
			]
		);

		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$error = $response->as_error();
			return new WP_Error( 'meraf_blogger_site_kit_error', 'Site Kit couldn\'t give Search Console\'s numbers (' . wp_strip_all_tags( $error->get_error_message() ) . ').' );
		}

		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		$rows = [];
		foreach ( is_array( $data ) ? $data : [] as $row ) {
			if ( ! is_array( $row ) || empty( $row['keys'][0] ) ) {
				continue;
			}
			$rows[] = [
				'key'         => (string) $row['keys'][0],
				'clicks'      => (int) ( $row['clicks'] ?? 0 ),
				'impressions' => (int) ( $row['impressions'] ?? 0 ),
				'ctr'         => round( (float) ( $row['ctr'] ?? 0 ), 4 ),
				'position'    => round( (float) ( $row['position'] ?? 0 ), 1 ),
			];
		}

		return $rows;
	}
}

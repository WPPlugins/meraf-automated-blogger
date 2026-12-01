<?php
/**
 * Rate limits for the sign-in endpoints.
 *
 * Copied in spirit from QRSVP's QRSVP_Throttle, and for its lessons: an IPv6
 * address counts by its /64, because one connection holds a whole /64 and a
 * limit per address is beaten by changing address (security audit F2,
 * 9 Nov 2026); and a limit takes its place before the work it guards and is
 * given back if that work fails (A6, 13 Nov 2026).
 *
 * @package MERAF_Automated_Blogger
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sliding-window counters kept in transients.
 */
final class MERAF_Blogger_Throttle {

	/**
	 * The visitor's address, as the web server reports it.
	 */
	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';

		/**
		 * Filters the address MERAF Automated Blogger counts a visitor by, for
		 * sites behind a proxy the web server doesn't already unwrap.
		 *
		 * @param string $ip The visitor's address.
		 */
		return (string) apply_filters( 'meraf_blogger_client_ip', $ip );
	}

	/**
	 * What a limit counts: the address, or an IPv6 address's /64.
	 */
	public static function bucket(): string {
		$ip = self::ip();
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $ip;
		}

		$bin = inet_pton( $ip );
		if ( false === $bin || 16 !== strlen( $bin ) ) {
			return $ip;
		}

		// ::ffff:203.0.113.7 is IPv4 written as IPv6: its own address.
		if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
			return (string) inet_ntop( substr( $bin, 12 ) );
		}

		return inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}

	/**
	 * Takes one place in a limit, if there is one.
	 *
	 * @param string $action What is limited, e.g. 'register'.
	 * @param int    $limit  How many in the window.
	 * @param int    $window The window, in seconds.
	 * @param string $who    Whom it counts; the visitor's bucket by default, 'all' for everyone together.
	 * @return bool Whether the place was taken.
	 */
	public static function take( string $action, int $limit, int $window, string $who = '' ): bool {
		$key  = self::key( $action, $who );
		$hits = self::hits( $key, $window );
		if ( count( $hits ) >= max( 1, $limit ) ) {
			return false;
		}

		$hits[] = time();
		set_transient( $key, $hits, $window );
		return true;
	}

	/**
	 * Gives back the last place taken, when the work it guarded failed.
	 *
	 * @param string $action What is limited.
	 * @param int    $window The window, in seconds.
	 * @param string $who    As given to take().
	 */
	public static function give_back( string $action, int $window, string $who = '' ): void {
		$key  = self::key( $action, $who );
		$hits = self::hits( $key, $window );
		array_pop( $hits );
		if ( [] === $hits ) {
			delete_transient( $key );
			return;
		}
		set_transient( $key, $hits, $window );
	}

	/**
	 * The transient's name: keyed, so the stored name says nothing about
	 * the address.
	 *
	 * @param string $action What is limited.
	 * @param string $who    Whom it counts.
	 */
	private static function key( string $action, string $who ): string {
		$who = '' === $who ? self::bucket() : $who;
		return 'meraf_blogger_rl_' . substr( wp_hash( $action . '|' . $who, 'nonce', 'sha256' ), 0, 32 );
	}

	/**
	 * The hits still inside the window.
	 *
	 * @param string $key    The transient.
	 * @param int    $window The window, in seconds.
	 * @return list<int>
	 */
	private static function hits( string $key, int $window ): array {
		$hits  = get_transient( $key );
		$floor = time() - $window;

		return array_values( array_filter( is_array( $hits ) ? $hits : [], static fn ( $t ): bool => (int) $t > $floor ) );
	}
}

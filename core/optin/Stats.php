<?php namespace UltimatePushNotifications\optin;

/**
 * How well the opt-in works, and why people leave.
 *
 * Funnel: the soft-ask was shown → Allow clicked → the browser granted (or
 * blocked) → dismissed with "Not now". Counted per day and device kind
 * (desktop / mobile), each at most once per browser per day — the client
 * guards that — so a refresh does not inflate it and a busy site does not
 * write an option on every page view.
 *
 * Reasons: the one-tap answer to "why are you turning notifications off?".
 *
 * Counts only, never who. The endpoints are public (anonymous visitors
 * subscribe too); the worst an abuser can do is inflate a counter.
 *
 * @package OptIn
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Stats {

	const OPTION = 'upn_optin_stats';

	/** Days kept. */
	const DAYS = 90;

	const EVENTS  = array( 'shown', 'allow', 'granted', 'denied', 'dismissed' );
	const REASONS = array( 'too_many', 'not_relevant', 'temporary', 'other' );
	const DEVICES = array( 'desktop', 'mobile' );

	/**
	 * @return array date => [ event|reason => [ device => count ] ]
	 */
	public static function all() {
		$d = \get_option( self::OPTION );
		return \is_array( $d ) ? $d : array();
	}

	/**
	 * @param string $what   an event or a reason
	 * @param string $device desktop|mobile
	 * @param int    $time
	 * @return bool counted
	 */
	public static function add( $what, $device = 'desktop', $time = 0 ) {
		$what = \sanitize_key( (string) $what );
		if ( ! \in_array( $what, self::EVENTS, true ) && ! \in_array( $what, self::reason_keys(), true ) ) {
			return false;
		}
		$device = \in_array( $device, self::DEVICES, true ) ? $device : 'desktop';
		$day    = \gmdate( 'Y-m-d', $time ? (int) $time : \time() );
		$data   = self::all();
		if ( ! isset( $data[ $day ][ $what ][ $device ] ) ) {
			$data[ $day ][ $what ][ $device ] = 0;
		}
		++$data[ $day ][ $what ][ $device ];

		// Drop days past the window.
		$cutoff = \gmdate( 'Y-m-d', \time() - self::DAYS * DAY_IN_SECONDS );
		foreach ( \array_keys( $data ) as $k ) {
			if ( $k < $cutoff ) {
				unset( $data[ $k ] );
			}
		}
		\ksort( $data );
		\update_option( self::OPTION, $data, false );
		return true;
	}

	/**
	 * @return string[] reason_too_many…
	 */
	private static function reason_keys() {
		return \array_map( function ( $r ) { return 'reason_' . $r; }, self::REASONS );
	}

	/**
	 * Totals over the last N days.
	 *
	 * @param int $days
	 * @return array{events:array,reasons:array,devices:array,rate:float|null,grant_rate:float|null}
	 */
	public static function summary( $days = 30 ) {
		$cutoff  = \gmdate( 'Y-m-d', \time() - ( \max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
		$events  = \array_fill_keys( self::EVENTS, 0 );
		$reasons = \array_fill_keys( self::REASONS, 0 );
		$devices = array();
		foreach ( self::DEVICES as $dev ) {
			$devices[ $dev ] = \array_fill_keys( self::EVENTS, 0 );
		}
		foreach ( self::all() as $day => $row ) {
			if ( $day < $cutoff || ! \is_array( $row ) ) {
				continue;
			}
			foreach ( $row as $what => $by_device ) {
				$n = \array_sum( \array_map( 'intval', (array) $by_device ) );
				if ( isset( $events[ $what ] ) ) {
					$events[ $what ] += $n;
					foreach ( (array) $by_device as $dev => $c ) {
						if ( isset( $devices[ $dev ][ $what ] ) ) {
							$devices[ $dev ][ $what ] += (int) $c;
						}
					}
				} elseif ( 0 === \strpos( $what, 'reason_' ) && isset( $reasons[ \substr( $what, 7 ) ] ) ) {
					$reasons[ \substr( $what, 7 ) ] += $n;
				}
			}
		}
		return array(
			'events'     => $events,
			'reasons'    => $reasons,
			'devices'    => $devices,
			// Of those who saw the ask, how many ended up subscribed.
			'rate'       => $events['shown'] > 0 ? \round( 100 * $events['granted'] / $events['shown'], 1 ) : null,
			// Of those who clicked Allow, how many the browser let through.
			'grant_rate' => $events['allow'] > 0 ? \round( 100 * $events['granted'] / $events['allow'], 1 ) : null,
		);
	}

	/* ---- the public AJAX handlers (allow-listed as "public") ------------------------ */

	/**
	 * optin\Stats@track — event, device.
	 *
	 * @param array $user_input
	 * @return string JSON
	 */
	public function track( $user_input ) {
		$ok = self::add( isset( $user_input['event'] ) ? (string) $user_input['event'] : '', isset( $user_input['device'] ) ? (string) $user_input['device'] : '' );
		return \wp_json_encode( array( 'status' => $ok ) );
	}

	/**
	 * optin\Stats@reason — reason, device.
	 *
	 * @param array $user_input
	 * @return string JSON
	 */
	public function reason( $user_input ) {
		$reason = isset( $user_input['reason'] ) ? \sanitize_key( (string) $user_input['reason'] ) : '';
		$ok     = \in_array( $reason, self::REASONS, true ) && self::add( 'reason_' . $reason, isset( $user_input['device'] ) ? (string) $user_input['device'] : '' );
		return \wp_json_encode( array( 'status' => $ok ) );
	}

}

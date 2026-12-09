<?php namespace UltimatePushNotifications\messaging;

use UltimatePushNotifications\settings\General;

/**
 * UTM tags on the links notifications open, so analytics (Google Analytics,
 * Matomo, Plausible…) can tell a visit from push from any other.
 *
 * Only this site's own links are tagged — tagging someone else's site would
 * pollute their analytics — and a link that already carries a utm_ parameter
 * is left exactly as it is.
 *
 * @package Messaging
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Tracking {

	/**
	 * @param string $url
	 * @param string $type send type (broadcast, automation, autopush…)
	 * @return string
	 */
	public static function tag( $url, $type = 'broadcast' ) {
		$url = (string) $url;
		$s   = General::settings();
		if ( ! $s['utm_enabled'] || '' === $url || ! self::is_own( $url ) || \preg_match( '/[?&]utm_[a-z]+=/i', $url ) ) {
			return $url;
		}
		$campaign = \str_replace(
			array( '{type}', '{date}' ),
			array( \sanitize_key( (string) $type ), \gmdate( 'Y-m-d' ) ),
			$s['utm_campaign']
		);
		$params = array(
			'utm_source'   => $s['utm_source'],
			'utm_medium'   => $s['utm_medium'],
			'utm_campaign' => '' !== $campaign ? $campaign : 'push',
		);
		/**
		 * The UTM parameters added to a notification's link.
		 *
		 * @param array  $params
		 * @param string $url
		 * @param string $type
		 */
		$params = (array) \apply_filters( 'upn_utm_params', $params, $url, $type );

		$hash = '';
		if ( false !== ( $p = \strpos( $url, '#' ) ) ) {
			$hash = \substr( $url, $p );
			$url  = \substr( $url, 0, $p );
		}
		$pairs = array();
		foreach ( $params as $k => $v ) {
			if ( '' !== (string) $v ) {
				$pairs[] = \rawurlencode( (string) $k ) . '=' . \rawurlencode( (string) $v );
			}
		}
		if ( ! $pairs ) {
			return $url . $hash;
		}
		return $url . ( false === \strpos( $url, '?' ) ? '?' : '&' ) . \implode( '&', $pairs ) . $hash;
	}

	/**
	 * Tag the main link and the action buttons of a built payload.
	 *
	 * @param array  $payload
	 * @param string $type
	 * @return array
	 */
	public static function tag_payload( array $payload, $type ) {
		if ( isset( $payload['click_action'] ) ) {
			$payload['click_action'] = self::tag( $payload['click_action'], $type );
		}
		if ( ! empty( $payload['actions'] ) && \is_array( $payload['actions'] ) ) {
			foreach ( $payload['actions'] as $i => $a ) {
				if ( isset( $a['url'] ) ) {
					$payload['actions'][ $i ]['url'] = self::tag( $a['url'], $type );
				}
			}
		}
		return $payload;
	}

	/**
	 * Same host as the site (www. ignored).
	 *
	 * @param string $url
	 * @return bool
	 */
	public static function is_own( $url ) {
		$a    = \wp_parse_url( (string) $url );
		$b    = \wp_parse_url( \home_url( '/' ) );
		$host = \strtolower( \is_array( $a ) && isset( $a['host'] ) ? (string) $a['host'] : '' );
		$home = \strtolower( \is_array( $b ) && isset( $b['host'] ) ? (string) $b['host'] : '' );
		$trim = function ( $h ) {
			return 0 === \strpos( $h, 'www.' ) ? \substr( $h, 4 ) : $h;
		};
		return '' !== $host && $trim( $host ) === $trim( $home );
	}

}

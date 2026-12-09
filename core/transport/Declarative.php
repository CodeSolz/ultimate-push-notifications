<?php namespace UltimatePushNotifications\transport;

use UltimatePushNotifications\settings\General;

/**
 * Declarative Web Push (Safari 18.5+, macOS 15.5 / iOS 18.5).
 *
 * Apple's push service can show a notification straight from the message,
 * without waking the service worker: less battery, and nothing lost when a
 * worker fails to show one in time — which is what gets a subscription
 * revoked on Apple devices. The message stays "mutable", so where the worker
 * runs it still builds the notification itself (click tracking, buttons);
 * the declarative part is the fallback. Browsers that do not know the
 * format read the classic fields, which are all still there.
 *
 * @see https://webkit.org/blog/16535/meet-declarative-web-push/
 * @package Transport
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Declarative {

	/** The magic number that marks a declarative message (RFC 8030). */
	const MAGIC = 8030;

	/** Push services take about 4 KB; stay well under it once encrypted. */
	const MAX_JSON = 3600;

	/**
	 * Is this endpoint Apple's push service?
	 *
	 * @param string $endpoint
	 * @return bool
	 */
	public static function is_apple( $endpoint ) {
		$parts = \wp_parse_url( (string) $endpoint );
		$host  = \strtolower( \is_array( $parts ) && isset( $parts['host'] ) ? (string) $parts['host'] : '' );
		$suffix = '.push.apple.com';
		return '' !== $host && ( 'push.apple.com' === $host || \substr( $host, -\strlen( $suffix ) ) === $suffix );
	}

	/**
	 * Should this send carry the declarative form?
	 *
	 * @param string $endpoint
	 * @return bool
	 */
	public static function applies( $endpoint ) {
		return (bool) General::get( 'declarative' ) && self::is_apple( $endpoint );
	}

	/**
	 * The payload with the declarative members added; unchanged if it would grow too large.
	 *
	 * @param array $payload
	 * @return array
	 */
	public static function wrap( array $payload ) {
		$url          = isset( $payload['click_action'] ) ? (string) $payload['click_action'] : \home_url( '/' );
		$notification = array(
			'title'    => isset( $payload['title'] ) && '' !== $payload['title'] ? (string) $payload['title'] : (string) \get_bloginfo( 'name' ),
			'navigate' => $url,
			'data'     => array( 'url' => $url, 'logId' => isset( $payload['log_id'] ) ? (int) $payload['log_id'] : 0 ),
		);
		if ( ! empty( $payload['body'] ) ) {
			$notification['body'] = (string) $payload['body'];
		}
		foreach ( array( 'icon', 'image', 'badge', 'tag' ) as $k ) {
			if ( ! empty( $payload[ $k ] ) ) {
				$notification[ $k ] = (string) $payload[ $k ];
			}
		}
		if ( ! empty( $payload['actions'] ) && \is_array( $payload['actions'] ) ) {
			$notification['actions'] = array();
			foreach ( $payload['actions'] as $a ) {
				if ( ! empty( $a['action'] ) && ! empty( $a['title'] ) && ! empty( $a['url'] ) ) {
					$notification['actions'][] = array( 'action' => (string) $a['action'], 'title' => (string) $a['title'], 'navigate' => (string) $a['url'] );
				}
			}
		}

		$wrapped = $payload + array(
			'web_push'     => self::MAGIC,
			'notification' => $notification,
			// Let the service worker build it when it can (tracking, buttons); the above is the fallback.
			'mutable'      => true,
		);

		$json = \wp_json_encode( $wrapped );
		return false !== $json && \strlen( $json ) <= self::MAX_JSON ? $wrapped : $payload;
	}

}

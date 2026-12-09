<?php namespace UltimatePushNotifications\inbox;

use UltimatePushNotifications\settings\General;

/**
 * "What you missed": the recent notifications, on the site itself.
 *
 * The bell opens it for a subscribed visitor (an unread count on the bell),
 * and [upn_inbox] shows it anywhere. Only notifications that went to
 * everyone are kept — a broadcast, push on publish, a scheduled send, a
 * digest — never one meant for a role, a segment, a customer or a device,
 * so the inbox can never show anyone something that was not theirs.
 *
 * @package Inbox
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Inbox {

	const OPTION = 'upn_inbox';

	/** Items kept. */
	const KEEP = 30;

	/** Days an item stays (a pinned one stays until unpinned). */
	const DAYS = 30;

	/** Items pinned to the top at most (Pro, `inbox.pin`). */
	const MAX_PINNED = 3;

	/** Kinds of send that can be public. */
	const TYPES = array( 'broadcast', 'autopush', 'scheduled', 'digest', 'post_digest', 'rss' );

	/** Audience keys that narrow it to some people: any of these set makes a send private. */
	const PRIVATE_KEYS = array( 'roles', 'user_ids', 'subscription_ids', 'segment', 'countries', 'exclude_user_ids', 'browser', 'os', 'device', 'locale', 'seen_within_days' );

	/**
	 * @return void
	 */
	public static function boot() {
		\add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		\add_shortcode( 'upn_inbox', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * @return bool
	 */
	public static function enabled() {
		return (bool) General::get( 'inbox_enabled' );
	}

	/**
	 * Did this send go to everyone?
	 *
	 * @param array  $audience
	 * @param string $type
	 * @return bool
	 */
	public static function is_public( array $audience, $type ) {
		if ( ! \in_array( (string) $type, self::TYPES, true ) ) {
			return false;
		}
		$who = isset( $audience['who'] ) ? (string) $audience['who'] : 'any';
		if ( 'any' !== $who && '' !== $who ) {
			return false;
		}
		foreach ( self::PRIVATE_KEYS as $k ) {
			if ( ! empty( $audience[ $k ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Keep a public send.
	 *
	 * @param array  $payload  built payload (title, body, click_action, icon, image)
	 * @param array  $audience
	 * @param string $type
	 * @param int    $log_id
	 * @param array  $extra    the send's extra fields (an extension's category, …)
	 * @return bool kept
	 */
	public static function record( array $payload, array $audience, $type, $log_id = 0, array $extra = array() ) {
		if ( ! self::enabled() || ! self::is_public( $audience, $type ) || empty( $payload['title'] ) ) {
			return false;
		}
		$item = array(
			'id'       => (int) $log_id > 0 ? (int) $log_id : (int) ( \microtime( true ) * 1000 ) % 2147483647,
			'title'    => (string) $payload['title'],
			'body'     => isset( $payload['body'] ) ? (string) $payload['body'] : '',
			'url'      => isset( $payload['click_action'] ) ? (string) $payload['click_action'] : '',
			'icon'     => isset( $payload['icon'] ) ? (string) $payload['icon'] : '',
			'image'    => isset( $payload['image'] ) ? (string) $payload['image'] : '',
			'time'     => \time(),
			'category' => '',
		);
		/**
		 * The inbox entry for a send; return null to keep it out. An
		 * extension may name its category (a label shown on the item).
		 *
		 * @param array|null $item
		 * @param array      $payload
		 * @param string     $type
		 * @param array      $extra
		 */
		$item = \apply_filters( 'upn_inbox_item', $item, $payload, $type, $extra );
		if ( ! \is_array( $item ) ) {
			return false;
		}
		$items = self::items( 0 );
		// The same notification replaced in place (same tag, e.g. a post re-announced) is one entry; a pin carries over.
		$kept = array();
		foreach ( $items as $i ) {
			if ( $i['title'] === $item['title'] && $i['url'] === $item['url'] ) {
				$item['pinned'] = ! empty( $i['pinned'] ) || ! empty( $item['pinned'] );
				continue;
			}
			$kept[] = $i;
		}
		\array_unshift( $kept, $item );
		self::save( $kept );
		return true;
	}

	/**
	 * Store, keeping every pinned item and the newest of the rest up to KEEP.
	 *
	 * @param array[] $items newest first
	 * @return void
	 */
	private static function save( array $items ) {
		$pinned = \count( \array_filter( $items, function ( $i ) { return ! empty( $i['pinned'] ); } ) );
		$room   = \max( 0, self::KEEP - $pinned );
		$out    = array();
		foreach ( $items as $i ) {
			if ( ! empty( $i['pinned'] ) ) {
				$out[] = $i;
			} elseif ( $room > 0 ) {
				$out[] = $i;
				--$room;
			}
		}
		\update_option( self::OPTION, $out, false );
	}

	/**
	 * Pinned first, then the newest, within the last DAYS (a pinned item does not age out).
	 *
	 * @param int $limit 0 = all kept
	 * @return array[]
	 */
	public static function items( $limit = 10 ) {
		$all    = \get_option( self::OPTION );
		$all    = \is_array( $all ) ? $all : array();
		$cutoff = \time() - self::DAYS * DAY_IN_SECONDS;
		$pinned = array();
		$rest   = array();
		foreach ( $all as $i ) {
			if ( ! \is_array( $i ) || ! isset( $i['title'], $i['time'] ) ) {
				continue;
			}
			if ( ! empty( $i['pinned'] ) ) {
				$pinned[] = $i;
			} elseif ( (int) $i['time'] >= $cutoff ) {
				$rest[] = $i;
			}
		}
		$out = \array_merge( $pinned, $rest );
		return $limit > 0 ? \array_slice( $out, 0, (int) $limit ) : $out;
	}

	/**
	 * @param int $id
	 * @return bool
	 */
	public static function remove( $id ) {
		$items = self::items( 0 );
		$kept  = \array_values( \array_filter( $items, function ( $i ) use ( $id ) { return (int) $i['id'] !== (int) $id; } ) );
		\update_option( self::OPTION, $kept, false );
		return \count( $kept ) < \count( $items );
	}

	/**
	 * May items be pinned here? (Pro)
	 *
	 * @return bool
	 */
	public static function can_pin() {
		return \UltimatePushNotifications\pro\Entitlements::can( 'inbox.pin' );
	}

	/**
	 * Pin an item to the top (it stays until unpinned), or unpin it.
	 *
	 * @param int  $id
	 * @param bool $on
	 * @return bool|\WP_Error changed
	 */
	public static function pin( $id, $on = true ) {
		if ( $on && ! self::can_pin() ) {
			return new \WP_Error( 'upn_inbox_pin', \__( 'Pinning comes with Pro.', 'ultimate-push-notifications' ) );
		}
		$items  = self::items( 0 );
		$pinned = \count( \array_filter( $items, function ( $i ) { return ! empty( $i['pinned'] ); } ) );
		$found  = false;
		foreach ( $items as $k => $i ) {
			if ( (int) $i['id'] !== (int) $id ) {
				continue;
			}
			$found = true;
			if ( (bool) $on === ! empty( $i['pinned'] ) ) {
				return false;
			}
			if ( $on && $pinned >= self::MAX_PINNED ) {
				/* translators: %d: how many items may be pinned */
				return new \WP_Error( 'upn_inbox_pin', \sprintf( \__( 'At most %d notifications can be pinned. Unpin one first.', 'ultimate-push-notifications' ), self::MAX_PINNED ) );
			}
			$items[ $k ]['pinned'] = (bool) $on;
		}
		if ( ! $found ) {
			return false;
		}
		// Keep the stored order newest first; items() puts the pinned ones on top.
		\usort( $items, function ( $a, $b ) { return (int) $b['time'] <=> (int) $a['time']; } );
		self::save( $items );
		return true;
	}

	/**
	 * GET /wp-json/upn/v1/inbox — public, read-only, cacheable.
	 *
	 * @return void
	 */
	public static function routes() {
		\register_rest_route( 'upn/v1', '/inbox', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'feed' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * @return array|\WP_REST_Response
	 */
	public static function feed() {
		$data = array( 'items' => self::enabled() ? self::public_items( (int) General::get( 'inbox_count' ) ) : array() );
		if ( \class_exists( '\WP_REST_Response' ) ) {
			$r = new \WP_REST_Response( $data );
			$r->header( 'Cache-Control', 'public, max-age=60' );
			return $r;
		}
		return $data;
	}

	/**
	 * Items as the browser gets them: plain text, safe links.
	 *
	 * @param int $limit
	 * @return array[]
	 */
	public static function public_items( $limit ) {
		$out = array();
		foreach ( self::items( $limit ) as $i ) {
			$out[] = array(
				'id'    => (int) $i['id'],
				'title' => \wp_strip_all_tags( (string) $i['title'] ),
				'body'  => \wp_strip_all_tags( (string) $i['body'] ),
				'url'   => \preg_match( '#^https?://#i', (string) $i['url'] ) ? \esc_url_raw( (string) $i['url'] ) : \home_url( '/' ),
				'image' => \preg_match( '#^https?://#i', (string) $i['image'] ) ? \esc_url_raw( (string) $i['image'] ) : '',
				'time'  => (int) $i['time'],
				'pinned'   => ! empty( $i['pinned'] ),
				'category' => isset( $i['category'] ) ? \mb_substr( \wp_strip_all_tags( (string) $i['category'] ), 0, 40 ) : '',
			);
		}
		return $out;
	}

	/**
	 * [upn_inbox count="10"] — the list, rendered on the server.
	 *
	 * @param array $atts
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts  = \shortcode_atts( array( 'count' => (int) General::get( 'inbox_count' ) ), $atts, 'upn_inbox' );
		$items = self::enabled() ? self::public_items( \max( 1, \min( 30, (int) $atts['count'] ) ) ) : array();
		if ( ! $items ) {
			return '<div class="upn-inbox upn-inbox--inline"><p class="upn-inbox__empty">' . \esc_html__( 'No notifications yet.', 'ultimate-push-notifications' ) . '</p></div>';
		}
		$html = '<div class="upn-inbox upn-inbox--inline"><ul class="upn-inbox__list">';
		foreach ( $items as $i ) {
			$html .= '<li class="upn-inbox__item' . ( $i['pinned'] ? ' upn-inbox__item--pinned' : '' ) . '"><a href="' . \esc_url( $i['url'] ) . '">'
				. ( '' !== $i['image'] ? '<img class="upn-inbox__img" src="' . \esc_url( $i['image'] ) . '" alt="" loading="lazy" />' : '' )
				. '<span class="upn-inbox__title">' . ( '' !== $i['category'] ? '<span class="upn-inbox__cat">' . \esc_html( $i['category'] ) . '</span>' : '' ) . ( $i['pinned'] ? '📌 ' : '' ) . \esc_html( $i['title'] ) . '</span>'
				. ( '' !== $i['body'] ? '<span class="upn-inbox__body">' . \esc_html( $i['body'] ) . '</span>' : '' )
				. '<span class="upn-inbox__time">' . \esc_html( \sprintf( \__( '%s ago', 'ultimate-push-notifications' ), \human_time_diff( $i['time'] ) ) ) . '</span>'
				. '</a></li>';
		}
		return $html . '</ul></div>';
	}

	/**
	 * What the client needs.
	 *
	 * @return array
	 */
	public static function client_config() {
		return array(
			'enabled' => self::enabled(),
			'feed'    => \rest_url( 'upn/v1/inbox' ),
			'i18n'    => array(
				'title'   => \__( 'Notifications', 'ultimate-push-notifications' ),
				'empty'   => \__( 'Nothing yet — new notifications will show up here.', 'ultimate-push-notifications' ),
				'off'     => \__( 'Turn off notifications', 'ultimate-push-notifications' ),
				'prefs'   => \__( 'Preferences', 'ultimate-push-notifications' ),
				'close'   => \__( 'Close', 'ultimate-push-notifications' ),
				'all'     => \__( 'All', 'ultimate-push-notifications' ),
				'pinned'  => \__( 'Pinned', 'ultimate-push-notifications' ),
				'justNow' => \__( 'just now', 'ultimate-push-notifications' ),
				'min'     => \__( '%d min ago', 'ultimate-push-notifications' ),
				'hour'    => \__( '%d h ago', 'ultimate-push-notifications' ),
				'day'     => \__( '%d d ago', 'ultimate-push-notifications' ),
			),
		);
	}

}

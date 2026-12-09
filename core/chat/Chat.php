<?php namespace UltimatePushNotifications\chat;

/**
 * Click-to-chat: a floating button that opens WhatsApp, Telegram,
 * Messenger, a phone call, an SMS or an email — one channel straight away,
 * several from a small panel. Office hours (in the site's time zone, worked
 * out in the browser so a cached page stays right), mobile / desktop only,
 * pages to leave out, and clicks counted per channel.
 *
 * Works whether or not push is set up: it is its own script and stylesheet,
 * loaded only on pages where the button shows.
 *
 * @package Chat
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Chat {

	const OPTION = 'upn_chat';
	const CLICKS = 'upn_chat_clicks';

	/** Channels shown at most. */
	const MAX = 6;

	/** Days of click counts kept. */
	const DAYS = 90;

	const TYPES = array( 'whatsapp', 'telegram', 'messenger', 'phone', 'sms', 'email', 'link' );

	/**
	 * @return void
	 */
	public static function boot() {
		\add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
	}

	/**
	 * @return array<string,string> type => label
	 */
	public static function type_labels() {
		return array(
			'whatsapp'  => 'WhatsApp',
			'telegram'  => 'Telegram',
			'messenger' => 'Messenger',
			'phone'     => \__( 'Phone call', 'ultimate-push-notifications' ),
			'sms'       => 'SMS',
			'email'     => \__( 'Email', 'ultimate-push-notifications' ),
			'link'      => \__( 'Link (contact page, Viber, Line…)', 'ultimate-push-notifications' ),
		);
	}

	/**
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'      => false,
			'channels'     => array(),
			'greeting'     => \__( 'Questions? Chat with us', 'ultimate-push-notifications' ),
			'message'      => '',
			'position'     => 'bottom-right',
			'color'        => '#25d366',
			'show_on'      => 'all',
			'exclude'      => '',
			'hours'        => false,
			'days'         => array( 1, 2, 3, 4, 5 ),
			'from'         => '09:00',
			'to'           => '17:00',
			'offline'      => 'note',
			'offline_text' => \__( 'We are away right now — leave a message and we will reply when we are back.', 'ultimate-push-notifications' ),
		);
	}

	/**
	 * @return array
	 */
	public static function settings() {
		$saved = \get_option( self::OPTION );
		return self::sanitize( \is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param mixed $input
	 * @return array
	 */
	public static function sanitize( $input ) {
		$d     = self::defaults();
		$input = \is_array( $input ) ? $input : array();
		$text  = function ( $key, $max ) use ( $input, $d ) {
			$v = isset( $input[ $key ] ) ? \wp_strip_all_tags( \trim( (string) $input[ $key ] ) ) : $d[ $key ];
			return \mb_substr( $v, 0, $max );
		};
		$time = function ( $key ) use ( $input, $d ) {
			$v = isset( $input[ $key ] ) ? (string) $input[ $key ] : $d[ $key ];
			return \preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : $d[ $key ];
		};

		$channels = array();
		foreach ( isset( $input['channels'] ) && \is_array( $input['channels'] ) ? $input['channels'] : array() as $c ) {
			$c = self::sanitize_channel( $c );
			if ( $c && \count( $channels ) < self::MAX ) {
				$channels[] = $c;
			}
		}

		$days = array();
		foreach ( isset( $input['days'] ) ? (array) $input['days'] : $d['days'] as $day ) {
			if ( \is_numeric( $day ) && (int) $day >= 0 && (int) $day <= 6 && ! \in_array( (int) $day, $days, true ) ) {
				$days[] = (int) $day;
			}
		}
		\sort( $days );

		return array(
			'enabled'      => ! empty( $input['enabled'] ),
			'channels'     => $channels,
			'greeting'     => $text( 'greeting', 80 ),
			'message'      => $text( 'message', 200 ),
			'position'     => isset( $input['position'] ) && \in_array( $input['position'], array( 'bottom-right', 'bottom-left' ), true ) ? $input['position'] : $d['position'],
			'color'        => isset( $input['color'] ) && \preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $input['color'] ) ? \strtolower( $input['color'] ) : $d['color'],
			'show_on'      => isset( $input['show_on'] ) && \in_array( $input['show_on'], array( 'all', 'mobile', 'desktop' ), true ) ? $input['show_on'] : $d['show_on'],
			'exclude'      => isset( $input['exclude'] ) ? \implode( "\n", \array_slice( \array_filter( \array_map( function ( $l ) { return \mb_substr( \preg_replace( '/[^A-Za-z0-9\/\-_.*?=&%]/', '', \trim( $l ) ), 0, 120 ); }, \preg_split( '/\r?\n/', (string) $input['exclude'] ) ) ), 0, 30 ) ) : $d['exclude'],
			'hours'        => ! empty( $input['hours'] ),
			'days'         => $days,
			'from'         => $time( 'from' ),
			'to'           => $time( 'to' ),
			'offline'      => isset( $input['offline'] ) && \in_array( $input['offline'], array( 'note', 'hide' ), true ) ? $input['offline'] : $d['offline'],
			'offline_text' => $text( 'offline_text', 200 ),
		);
	}

	/**
	 * One channel, or null when it cannot work.
	 *
	 * @param mixed $c
	 * @return array|null type, value, label
	 */
	public static function sanitize_channel( $c ) {
		if ( ! \is_array( $c ) || ! isset( $c['type'], $c['value'] ) || ! \in_array( $c['type'], self::TYPES, true ) ) {
			return null;
		}
		$raw = \trim( (string) $c['value'] );
		switch ( $c['type'] ) {
			case 'whatsapp':
			case 'phone':
			case 'sms':
				// International format: the + is optional, everything else but digits goes.
				$digits = \preg_replace( '/\D/', '', $raw );
				$value  = \strlen( $digits ) >= 7 && \strlen( $digits ) <= 15 ? $digits : '';
				break;
			case 'telegram':
			case 'messenger':
				// A username or page name, or its t.me / m.me link.
				$value = \preg_replace( '#^(https?://)?(www\.)?(t\.me|telegram\.me|m\.me|messenger\.com/t)/#i', '', $raw );
				$value = \preg_match( '/^[A-Za-z0-9_.]{3,64}$/', \ltrim( $value, '@' ) ) ? \ltrim( $value, '@' ) : '';
				break;
			case 'email':
				$value = \is_email( $raw ) ? $raw : '';
				break;
			default:
				$value = \preg_match( '#^https?://#i', $raw ) ? \esc_url_raw( $raw ) : '';
		}
		if ( '' === $value ) {
			return null;
		}
		$label = isset( $c['label'] ) ? \mb_substr( \wp_strip_all_tags( \trim( (string) $c['label'] ) ), 0, 40 ) : '';
		return array( 'type' => $c['type'], 'value' => $value, 'label' => '' !== $label ? $label : self::type_labels()[ $c['type'] ] );
	}

	/**
	 * Where a channel opens.
	 *
	 * @param array  $c
	 * @param string $message prefilled text, where the app takes one
	 * @return string
	 */
	public static function href( array $c, $message = '' ) {
		$m = \rawurlencode( (string) $message );
		switch ( $c['type'] ) {
			case 'whatsapp':
				return 'https://wa.me/' . $c['value'] . ( '' !== $m ? '?text=' . $m : '' );
			case 'telegram':
				return 'https://t.me/' . $c['value'];
			case 'messenger':
				return 'https://m.me/' . $c['value'];
			case 'phone':
				return 'tel:+' . $c['value'];
			case 'sms':
				return 'sms:+' . $c['value'] . ( '' !== $m ? '?body=' . $m : '' );
			case 'email':
				return 'mailto:' . $c['value'] . ( '' !== $m ? '?body=' . $m : '' );
			default:
				return $c['value'];
		}
	}

	/**
	 * Is this request's path left out?
	 *
	 * @param string $exclude one path per line, * matches anything
	 * @param string $path
	 * @return bool
	 */
	public static function excluded( $exclude, $path ) {
		$path = '/' . \ltrim( (string) \strtok( (string) $path, '#' ), '/' );
		foreach ( \preg_split( '/\r?\n/', (string) $exclude ) as $rule ) {
			$rule = \trim( $rule );
			if ( '' === $rule ) {
				continue;
			}
			$rule = '/' . \ltrim( $rule, '/' );
			$re   = '#^' . \str_replace( '\*', '.*', \preg_quote( $rule, '#' ) ) . '$#i';
			if ( \preg_match( $re, $path ) || \preg_match( $re, (string) \strtok( $path, '?' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Will the button show on this request at all (before the browser applies hours and device)?
	 *
	 * @param array  $s
	 * @param string $path
	 * @return bool
	 */
	public static function visible( array $s, $path ) {
		return $s['enabled'] && $s['channels'] && ! self::excluded( $s['exclude'], $path );
	}

	/**
	 * What the script needs.
	 *
	 * @param array $s
	 * @return array
	 */
	public static function client_config( array $s ) {
		$tz = \function_exists( 'wp_timezone_string' ) ? \wp_timezone_string() : 'UTC';
		return array(
			'greeting'    => $s['greeting'],
			'position'    => $s['position'],
			'color'       => $s['color'],
			'showOn'      => $s['show_on'],
			'channels'    => \array_map( function ( $c ) use ( $s ) {
				return array( 'type' => $c['type'], 'label' => $c['label'], 'href' => self::href( $c, $s['message'] ) );
			}, $s['channels'] ),
			// A zone name (Europe/Berlin) or an offset (+02:00): the browser handles both.
			'hours'       => $s['hours'] ? array( 'tz' => $tz, 'days' => $s['days'], 'from' => $s['from'], 'to' => $s['to'], 'offline' => $s['offline'], 'text' => $s['offline_text'] ) : null,
			'ajaxUrl'     => \admin_url( 'admin-ajax.php' ),
			'nonce'       => \wp_create_nonce( SECURE_AUTH_SALT ),
			'track'       => 'chat\Chat@click',
			'i18n'        => array(
				'open'  => \__( 'Open chat options', 'ultimate-push-notifications' ),
				'close' => \__( 'Close', 'ultimate-push-notifications' ),
			),
		);
	}

	/**
	 * @return void
	 */
	public static function enqueue() {
		$s    = self::settings();
		$path = isset( $_SERVER['REQUEST_URI'] ) ? \wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only
		if ( \is_admin() || ! self::visible( $s, $path ) ) {
			return;
		}
		\wp_enqueue_style( 'upn-chat', CS_UPN_PLUGIN_ASSET_URI . 'css/upn-chat.css', array(), CS_UPN_VERSION );
		\wp_enqueue_script( 'upn-chat', CS_UPN_PLUGIN_ASSET_URI . 'js/upn-chat.js', array(), CS_UPN_VERSION, true );
		\wp_localize_script( 'upn-chat', 'UPN_Chat', self::client_config( $s ) );
	}

	/* ---- clicks ---------------------------------------------------------------------- */

	/**
	 * @param string $type
	 * @param int    $time
	 * @return bool counted
	 */
	public static function count_click( $type, $time = 0 ) {
		$type = \sanitize_key( (string) $type );
		if ( ! \in_array( $type, self::TYPES, true ) ) {
			return false;
		}
		$day  = \gmdate( 'Y-m-d', $time ? (int) $time : \time() );
		$data = \get_option( self::CLICKS );
		$data = \is_array( $data ) ? $data : array();
		$data[ $day ][ $type ] = isset( $data[ $day ][ $type ] ) ? (int) $data[ $day ][ $type ] + 1 : 1;
		$cutoff = \gmdate( 'Y-m-d', \time() - self::DAYS * DAY_IN_SECONDS );
		foreach ( \array_keys( $data ) as $k ) {
			if ( $k < $cutoff ) {
				unset( $data[ $k ] );
			}
		}
		\ksort( $data );
		\update_option( self::CLICKS, $data, false );
		return true;
	}

	/**
	 * Clicks per channel over the last N days.
	 *
	 * @param int $days
	 * @return array<string,int>
	 */
	public static function clicks( $days = 30 ) {
		$cutoff = \gmdate( 'Y-m-d', \time() - ( \max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
		$out    = \array_fill_keys( self::TYPES, 0 );
		$data   = \get_option( self::CLICKS );
		foreach ( \is_array( $data ) ? $data : array() as $day => $row ) {
			if ( $day >= $cutoff && \is_array( $row ) ) {
				foreach ( $row as $type => $n ) {
					if ( isset( $out[ $type ] ) ) {
						$out[ $type ] += (int) $n;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * chat\Chat@click — type. Allow-listed as "public".
	 *
	 * @param array $user_input
	 * @return string JSON
	 */
	public function click( $user_input ) {
		return \wp_json_encode( array( 'status' => self::count_click( isset( $user_input['type'] ) ? (string) $user_input['type'] : '' ) ) );
	}

}

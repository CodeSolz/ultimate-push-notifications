<?php namespace UltimatePushNotifications\settings;

/**
 * Site-wide delivery and tracking settings (Settings → General).
 *
 * @package Settings
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class General {

	const OPTION = 'upn_general';

	/**
	 * @return array
	 */
	public static function defaults() {
		return array(
			'utm_enabled'      => true,
			'utm_source'       => 'push',
			'utm_medium'       => 'web-push',
			'utm_campaign'     => '{type}',
			'declarative'      => true,
			'badge'            => true,
			'unsub_feedback'   => true,
			'dashboard_widget' => true,
			'comment_optin'    => true,
			'migrate'          => false,
			'inbox_enabled'    => true,
			'inbox_count'      => 10,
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
	 * @param string $key
	 * @return mixed
	 */
	public static function get( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/**
	 * An unticked box arrives as the hidden "0"; an absent key keeps its default.
	 *
	 * @param mixed $input
	 * @return array
	 */
	public static function sanitize( $input ) {
		$d     = self::defaults();
		$input = \is_array( $input ) ? $input : array();
		$bool  = function ( $k ) use ( $input, $d ) {
			return isset( $input[ $k ] ) ? ! empty( $input[ $k ] ) : $d[ $k ];
		};
		$token = function ( $k ) use ( $input, $d ) {
			$v = isset( $input[ $k ] ) ? \trim( (string) $input[ $k ] ) : $d[ $k ];
			// Letters, digits, - _ . and the {type} / {date} placeholders.
			$v = \preg_replace( '/[^A-Za-z0-9_\-\.\{\}]/', '', $v );
			return '' === $v ? $d[ $k ] : \substr( $v, 0, 60 );
		};
		return array(
			'utm_enabled'      => $bool( 'utm_enabled' ),
			'utm_source'       => $token( 'utm_source' ),
			'utm_medium'       => $token( 'utm_medium' ),
			'utm_campaign'     => $token( 'utm_campaign' ),
			'declarative'      => $bool( 'declarative' ),
			'badge'            => $bool( 'badge' ),
			'unsub_feedback'   => $bool( 'unsub_feedback' ),
			'dashboard_widget' => $bool( 'dashboard_widget' ),
			'comment_optin'    => $bool( 'comment_optin' ),
			'migrate'          => $bool( 'migrate' ),
			'inbox_enabled'    => $bool( 'inbox_enabled' ),
			'inbox_count'      => isset( $input['inbox_count'] ) ? \max( 3, \min( 30, (int) $input['inbox_count'] ) ) : $d['inbox_count'],
		);
	}

}

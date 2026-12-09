<?php namespace UltimatePushNotifications\optin;

use UltimatePushNotifications\settings\General;

/**
 * Switching from another push service without losing its subscribers.
 *
 * A browser that already allowed notifications for this site keeps that
 * permission whichever service sent them. With the switch on, the client
 * finds the old service's worker on the visitor's next page view, removes
 * its subscription and worker, and subscribes to this site's own keys — no
 * prompt, because the permission is already granted. Nothing is copied from
 * the old service (its keys never leave it); each browser moves itself.
 *
 * The old plugin must be off first, or its script re-installs its worker on
 * every page and the two take turns.
 *
 * @package OptIn
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Migration {

	/**
	 * Services we recognise, by their service worker's file name.
	 *
	 * @return array<string,array{label:string,worker:string,plugins:string[]}>
	 */
	public static function providers() {
		$list = array(
			'onesignal'  => array( 'label' => 'OneSignal', 'worker' => 'OneSignalSDK|onesignal', 'plugins' => array( 'onesignal-free-web-push-notifications/onesignal.php' ) ),
			'pushengage' => array( 'label' => 'PushEngage', 'worker' => 'pushengage|service-worker-pe', 'plugins' => array( 'pushengage/main.php' ) ),
			'webpushr'   => array( 'label' => 'Webpushr', 'worker' => 'webpushr', 'plugins' => array( 'webpushr-web-push-notifications/push.php' ) ),
			'izooto'     => array( 'label' => 'iZooto', 'worker' => 'izooto|service-worker\\.js\\?.*izooto', 'plugins' => array( 'izooto-web-push/izooto.php' ) ),
			'pushalert'  => array( 'label' => 'PushAlert', 'worker' => 'pushalert', 'plugins' => array( 'pushalert-web-push-notifications/pushalert.php' ) ),
			'perfecty'   => array( 'label' => 'Perfecty Push', 'worker' => 'perfecty', 'plugins' => array( 'perfecty-push-notifications/perfecty-push.php' ) ),
			'gravitec'   => array( 'label' => 'Gravitec', 'worker' => 'gravitec|push-worker', 'plugins' => array( 'gravitec-net-web-push-notifications/gravitecnet.php' ) ),
			'firebase'   => array( 'label' => 'Firebase', 'worker' => 'firebase-messaging-sw', 'plugins' => array() ),
		);
		/**
		 * Recognise another push service's worker.
		 *
		 * @param array $list key => label, worker (a regex over the worker URL), plugins (basenames)
		 */
		return (array) \apply_filters( 'upn_migration_providers', $list );
	}

	/**
	 * A provider key the client sent, if it is one we know (or "other").
	 *
	 * @param string $key
	 * @return string
	 */
	public static function provider_key( $key ) {
		$key = \sanitize_key( (string) $key );
		if ( '' === $key ) {
			return '';
		}
		return isset( self::providers()[ $key ] ) ? $key : 'other';
	}

	/**
	 * @param string $key
	 * @return string
	 */
	public static function label( $key ) {
		$p = self::providers();
		return isset( $p[ $key ] ) ? $p[ $key ]['label'] : \__( 'another service', 'ultimate-push-notifications' );
	}

	/**
	 * @return bool
	 */
	public static function enabled() {
		return (bool) General::get( 'migrate' );
	}

	/**
	 * Other push plugins still active on this site.
	 *
	 * @return array<string,string> basename => label
	 */
	public static function active_competitors() {
		if ( ! \function_exists( 'is_plugin_active' ) && \defined( 'ABSPATH' ) && \is_file( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( self::providers() as $p ) {
			foreach ( $p['plugins'] as $basename ) {
				if ( \function_exists( 'is_plugin_active' ) && \is_plugin_active( $basename ) ) {
					$out[ $basename ] = $p['label'];
				}
			}
		}
		return $out;
	}

	/**
	 * What the client needs: on/off and the worker patterns.
	 *
	 * @return array
	 */
	public static function client_config() {
		$workers = array();
		foreach ( self::providers() as $key => $p ) {
			$workers[ $key ] = (string) $p['worker'];
		}
		return array(
			'enabled' => self::enabled(),
			'workers' => $workers,
		);
	}

}

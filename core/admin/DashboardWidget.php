<?php namespace UltimatePushNotifications\admin;

use UltimatePushNotifications\admin\functions\Compose;
use UltimatePushNotifications\optin\Stats;
use UltimatePushNotifications\settings\General;
use UltimatePushNotifications\transport\DeliveryLog;
use UltimatePushNotifications\transport\SubscriptionStore;

/**
 * Push at a glance on the WordPress dashboard: subscribers, the last week's
 * sends and clicks, the opt-in rate, and a way to Compose.
 *
 * @package Admin
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class DashboardWidget {

	const ID = 'upn_dashboard_widget';

	/**
	 * @return void
	 */
	public static function boot() {
		\add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
	}

	/**
	 * @return void
	 */
	public static function register() {
		if ( ! General::get( 'dashboard_widget' ) || ! \current_user_can( Compose::capability() ) ) {
			return;
		}
		\wp_add_dashboard_widget( self::ID, \__( 'Push Notifications', 'ultimate-push-notifications' ), array( __CLASS__, 'render' ) );
	}

	/**
	 * The figures the widget shows, for the last 7 days.
	 *
	 * @return array
	 */
	public static function figures() {
		$stats  = DeliveryLog::stats( 7 );
		$optin  = Stats::summary( 7 );
		$sent   = isset( $stats['success'] ) ? (int) $stats['success'] : 0;
		$clicks = isset( $stats['clicks'] ) ? (int) $stats['clicks'] : 0;
		return array(
			'subscribers' => (int) SubscriptionStore::count( 'webpush' ),
			'new'         => (int) SubscriptionStore::count_since_days( 7 ),
			'sends'       => isset( $stats['sends'] ) ? (int) $stats['sends'] : 0,
			'delivered'   => $sent,
			'clicks'      => $clicks,
			'ctr'         => $sent > 0 ? \round( 100 * $clicks / $sent, 1 ) : null,
			'optin_rate'  => $optin['rate'],
			'last_send'   => isset( $stats['last_send'] ) ? $stats['last_send'] : null,
		);
	}

	/**
	 * @return void
	 */
	public static function render() {
		$f    = self::figures();
		$tile = function ( $label, $value, $sub = '' ) {
			echo '<div style="flex:1 1 30%;min-width:90px;padding:8px 10px;background:#f6f7f7;border-radius:4px">'
				. '<div style="font-size:11px;color:#646970;text-transform:uppercase;letter-spacing:.03em">' . \esc_html( $label ) . '</div>'
				. '<div style="font-size:20px;font-weight:600;line-height:1.3">' . \esc_html( $value ) . '</div>'
				. ( '' !== $sub ? '<div style="font-size:11px;color:#646970">' . \esc_html( $sub ) . '</div>' : '' )
				. '</div>';
		};
		echo '<div style="display:flex;flex-wrap:wrap;gap:8px">';
		/* translators: %s: number */
		$tile( \__( 'Subscribers', 'ultimate-push-notifications' ), \number_format_i18n( $f['subscribers'] ), \sprintf( \__( '+%s this week', 'ultimate-push-notifications' ), \number_format_i18n( $f['new'] ) ) );
		$tile( \__( 'Delivered (7 days)', 'ultimate-push-notifications' ), \number_format_i18n( $f['delivered'] ), \sprintf( \_n( '%s send', '%s sends', $f['sends'], 'ultimate-push-notifications' ), \number_format_i18n( $f['sends'] ) ) );
		$tile( \__( 'Click-through', 'ultimate-push-notifications' ), null === $f['ctr'] ? '—' : \number_format_i18n( $f['ctr'], 1 ) . '%', \sprintf( \_n( '%s click', '%s clicks', $f['clicks'], 'ultimate-push-notifications' ), \number_format_i18n( $f['clicks'] ) ) );
		echo '</div>';
		if ( null !== $f['optin_rate'] ) {
			echo '<p style="margin:10px 0 0">' . \esc_html( \sprintf( \__( 'Opt-in rate this week: %s%% of visitors asked subscribed.', 'ultimate-push-notifications' ), \number_format_i18n( $f['optin_rate'], 1 ) ) ) . '</p>';
		}
		echo '<p style="margin:12px 0 0;display:flex;gap:8px;flex-wrap:wrap">'
			. '<a class="button button-primary" href="' . \esc_url( \admin_url( 'admin.php?page=cs-upn-compose' ) ) . '">' . \esc_html__( 'Compose', 'ultimate-push-notifications' ) . '</a>'
			. '<a class="button" href="' . \esc_url( \admin_url( 'admin.php?page=cs-upn-health' ) ) . '">' . \esc_html__( 'Health', 'ultimate-push-notifications' ) . '</a>'
			. '<a class="button" href="' . \esc_url( \admin_url( 'admin.php?page=cs-upn-optin' ) ) . '">' . \esc_html__( 'Subscribe prompt', 'ultimate-push-notifications' ) . '</a>'
			. '</p>';
	}

}

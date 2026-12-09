<?php namespace UltimatePushNotifications\actions;

/**
 * Boots the 1.7 additions: the editor push panel, the dashboard widget,
 * comment-reply opt-in, opt-in funnel and unsubscribe-reason endpoints, and
 * the Settings → General screen.
 *
 * @package Action
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	die();
}

use UltimatePushNotifications\admin\DashboardWidget;
use UltimatePushNotifications\admin\EditorPanel;
use UltimatePushNotifications\admin\builders\Screens;
use UltimatePushNotifications\admin\options\pages\GeneralPage;
use UltimatePushNotifications\admin\options\pages\ChatPage;
use UltimatePushNotifications\automation\CommentReplies;

class Upn_Growth {

	function __construct() {
		EditorPanel::boot();
		DashboardWidget::boot();
		CommentReplies::boot();
		\UltimatePushNotifications\inbox\Inbox::boot();
		\UltimatePushNotifications\transport\Geo::boot();
		\UltimatePushNotifications\chat\Chat::boot();
		add_filter( 'upn_ajax_handlers', array( __CLASS__, 'handlers' ) );
		add_action( 'admin_init', array( GeneralPage::class, 'register' ) );
		add_action( 'admin_init', array( ChatPage::class, 'register' ) );
		add_action( 'admin_post_upn_inbox_remove', array( GeneralPage::class, 'remove_inbox_item' ) );
		add_action( 'admin_post_upn_inbox_pin', array( GeneralPage::class, 'pin_inbox_item' ) );
		// Before Screens::emit() (50).
		add_action( 'admin_menu', array( __CLASS__, 'screens' ), 20 );
	}

	/**
	 * @param array $handlers
	 * @return array
	 */
	public static function handlers( $handlers ) {
		$handlers = (array) $handlers;
		// Opt-in funnel and unsubscribe reasons: counted for anonymous visitors too.
		$handlers['optin\Stats@track']  = 'public';
		$handlers['optin\Stats@reason'] = 'public';
		// "Send now" in the editor panel; the handler re-checks compose + edit_post.
		$handlers['admin\functions\EditorPush@send'] = 'read';
		// Chat button clicks, counted per channel.
		$handlers['chat\Chat@click'] = 'public';
		return $handlers;
	}

	/**
	 * @return void
	 */
	public static function screens() {
		Screens::register( GeneralPage::PAGE, \__( 'General', 'ultimate-push-notifications' ), 'manage_options', array( GeneralPage::class, 'render' ), 'settings', \__( 'General Settings', 'ultimate-push-notifications' ), 15 );
		Screens::register( ChatPage::PAGE, \__( 'Chat Button', 'ultimate-push-notifications' ), 'manage_options', array( ChatPage::class, 'render' ), 'optin', \__( 'Chat Button', 'ultimate-push-notifications' ), 30 );
	}

}

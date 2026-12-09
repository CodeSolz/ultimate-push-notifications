<?php namespace UltimatePushNotifications\automation;

use UltimatePushNotifications\settings\General;
use UltimatePushNotifications\transport\SubscriptionStore;
use UltimatePushNotifications\transport\Vapid;

/**
 * "Notify me of replies by push" on the comment form.
 *
 * Ticking it subscribes the browser (the tick is the gesture — never a cold
 * prompt) and sends its endpoint with the comment; the comment remembers the
 * device, and the "Reply to a comment" automation reaches it — account or not.
 *
 * Shown only when a live automation listens for replies, so the box never
 * promises something nothing will send.
 *
 * @package Automation
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class CommentReplies {

	/** Comment meta: subscription ids to tell about replies. */
	const META = '_upn_reply_sub';

	/**
	 * @return void
	 */
	public static function boot() {
		\add_action( 'comment_form_after_fields', array( __CLASS__, 'field' ) );
		\add_action( 'comment_form_logged_in_after', array( __CLASS__, 'field' ) );
		\add_action( 'comment_post', array( __CLASS__, 'remember' ), 5, 1 );
	}

	/**
	 * @return bool
	 */
	public static function enabled() {
		if ( ! General::get( 'comment_optin' ) || ! Vapid::has_keys() ) {
			return false;
		}
		foreach ( Rules::live() as $rule ) {
			if ( isset( $rule['trigger'] ) && 'wp.comment_reply' === $rule['trigger'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return void
	 */
	public static function field() {
		static $done = false;
		if ( $done || ! self::enabled() ) {
			return;
		}
		$done = true;
		echo '<p class="comment-form-upn-reply"><label class="upn-reply-optin"><input type="checkbox" name="upn_reply_notify" value="1" data-upn-reply /> '
			. \esc_html__( 'Notify me of replies by push notification', 'ultimate-push-notifications' )
			. '</label><span class="upn-reply-hint" aria-live="polite"></span><input type="hidden" name="upn_reply_endpoint" value="" /></p>';
	}

	/**
	 * comment_post: remember the device the commenter asked to be told on.
	 *
	 * @param int $comment_id
	 * @return int subscription id stored, 0 when none
	 */
	public static function remember( $comment_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core verified the comment form; this only links the commenter's own device
		if ( empty( $_POST['upn_reply_notify'] ) || empty( $_POST['upn_reply_endpoint'] ) ) {
			return 0;
		}
		$endpoint     = \esc_url_raw( \wp_unslash( $_POST['upn_reply_endpoint'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$subscription = '' !== $endpoint ? SubscriptionStore::find_by_endpoint( $endpoint ) : null;
		if ( ! $subscription || empty( $subscription->id ) ) {
			return 0;
		}
		\add_comment_meta( (int) $comment_id, self::META, (int) $subscription->id );
		return (int) $subscription->id;
	}

}

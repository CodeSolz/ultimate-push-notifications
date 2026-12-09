<?php namespace UltimatePushNotifications\admin\functions;

use UltimatePushNotifications\automation\AutoPush;

/**
 * "Send now" in the post editor's push panel.
 *
 * @package Functions
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class EditorPush {

	/**
	 * Announce a published post now, whatever push-on-publish says (the editor asked).
	 *
	 * @param array $user_input post_id
	 * @return string JSON
	 */
	public function send( $user_input ) {
		$post_id = isset( $user_input['post_id'] ) ? (int) $user_input['post_id'] : 0;
		$post    = $post_id > 0 ? \get_post( $post_id ) : null;

		if ( ! $post || ! \current_user_can( Compose::capability() ) || ! \current_user_can( 'edit_post', $post_id ) ) {
			return self::respond( false, \__( 'Access Denied', 'ultimate-push-notifications' ), \__( 'You cannot send notifications about this post.', 'ultimate-push-notifications' ) );
		}
		if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return self::respond( false, \__( 'Not sent', 'ultimate-push-notifications' ), \__( 'Only a published, public post can be announced.', 'ultimate-push-notifications' ) );
		}

		$result = AutoPush::send_for_post( $post );
		if ( \is_wp_error( $result ) ) {
			return self::respond( false, \__( 'Not sent', 'ultimate-push-notifications' ), $result->get_error_message() );
		}
		$n = isset( $result['recipients'] ) ? (int) $result['recipients'] : 0;
		return self::respond(
			true,
			\__( 'Sent', 'ultimate-push-notifications' ),
			/* translators: %d: devices */
			\sprintf( \_n( 'On its way to %d device.', 'On its way to %d devices.', $n, 'ultimate-push-notifications' ), $n ),
			array( 'sent_at' => \wp_date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ) ) )
		);
	}

	/**
	 * @param bool   $status
	 * @param string $title
	 * @param string $text
	 * @param array  $extra
	 * @return string JSON
	 */
	private static function respond( $status, $title, $text, array $extra = array() ) {
		return (string) \wp_json_encode( \array_merge( array( 'status' => (bool) $status, 'title' => $title, 'text' => $text ), $extra ) );
	}

}

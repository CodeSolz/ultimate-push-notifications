<?php namespace UltimatePushNotifications\admin\options\pages;

use UltimatePushNotifications\settings\General;

/**
 * Settings → General: link tracking, delivery to Apple devices, the app
 * badge, the unsubscribe question, the dashboard widget, comment replies.
 *
 * @package Options
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	die();
}

class GeneralPage {

	const PAGE  = 'cs-upn-general';
	const GROUP = 'upn_general_group';

	/**
	 * @return void
	 */
	public static function register() {
		\register_setting(
			self::GROUP,
			General::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( General::class, 'sanitize' ),
				'default'           => General::defaults(),
			)
		);
	}

	/**
	 * A checkbox with its hidden "0", so unticking saves.
	 *
	 * @param string $key
	 * @param bool   $on
	 * @param string $label
	 * @return void
	 */
	private static function toggle( $key, $on, $label ) {
		$name = General::OPTION . '[' . $key . ']';
		echo '<input type="hidden" name="' . \esc_attr( $name ) . '" value="0" /><label><input type="checkbox" name="' . \esc_attr( $name ) . '" value="1" ' . \checked( $on, true, false ) . ' /> ' . \esc_html( $label ) . '</label>';
	}

	/**
	 * @return void
	 */
	public static function render() {
		$s = General::settings();
		$n = General::OPTION;
		\UltimatePushNotifications\admin\builders\Layout::open( \__( 'General', 'ultimate-push-notifications' ), \__( 'Link tracking, delivery to Apple devices, and the small things around every send.', 'ultimate-push-notifications' ), '', 'upn-general' );
		\settings_errors( self::GROUP );
		if ( isset( $_GET['upn_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only
			echo '<div class="notice notice-warning inline"><p>' . \esc_html( \sanitize_text_field( \wp_unslash( $_GET['upn_notice'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		?>
		<form method="post" action="options.php">
			<?php \settings_fields( self::GROUP ); ?>

			<div class="section-title"><?php \esc_html_e( 'Link tracking', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'UTM tags', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'utm_enabled', $s['utm_enabled'], \__( 'Add UTM tags to this site\'s links in notifications', 'ultimate-push-notifications' ) ); ?>
						<p class="description"><?php \esc_html_e( 'So Google Analytics, Matomo or Plausible show visits from push as their own source. Links to other sites and links that already have UTM tags are left alone.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
				<div class="form-group">
					<div class="label"><label for="upn-g-src"><?php \esc_html_e( 'Values', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<label>utm_source <input type="text" id="upn-g-src" class="regular-text" style="width:10em" name="<?php echo \esc_attr( $n ); ?>[utm_source]" value="<?php echo \esc_attr( $s['utm_source'] ); ?>" /></label>&nbsp;
						<label>utm_medium <input type="text" class="regular-text" style="width:10em" name="<?php echo \esc_attr( $n ); ?>[utm_medium]" value="<?php echo \esc_attr( $s['utm_medium'] ); ?>" /></label>&nbsp;
						<label>utm_campaign <input type="text" class="regular-text" style="width:10em" name="<?php echo \esc_attr( $n ); ?>[utm_campaign]" value="<?php echo \esc_attr( $s['utm_campaign'] ); ?>" /></label>
						<p class="description"><?php \esc_html_e( '{type} becomes the kind of send (broadcast, automation, autopush, scheduled…), {date} the day it went out.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
			</div>

			<div class="section-title"><?php \esc_html_e( 'Delivery', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Apple devices', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'declarative', $s['declarative'], \__( 'Send Declarative Web Push to Safari (macOS 15.5+, iOS 18.5+)', 'ultimate-push-notifications' ) ); ?>
						<p class="description"><?php \esc_html_e( 'The notification travels in a form Safari can show by itself, so it still appears if the background script does not wake in time — the most common reason Apple drops a subscription. Other browsers are unaffected.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'App badge', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'badge', $s['badge'], \__( 'Show the number of unread notifications on the icon of the installed app', 'ultimate-push-notifications' ) ); ?>
						<p class="description"><?php \esc_html_e( 'For visitors who added the site to their Home Screen or installed it as an app (where the browser supports badges).', 'ultimate-push-notifications' ); ?></p></div>
				</div>
			</div>

			<div class="section-title"><?php \esc_html_e( 'Subscribers', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Unsubscribe question', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'unsub_feedback', $s['unsub_feedback'], \__( 'Ask "why?" with one tap when someone turns notifications off', 'ultimate-push-notifications' ) ); ?>
						<p class="description"><?php \esc_html_e( 'Too many, not relevant, just for now, something else — counted on the Health page, never linked to a person.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Comment replies', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'comment_optin', $s['comment_optin'], \__( 'Offer "Notify me of replies by push" on the comment form', 'ultimate-push-notifications' ) ); ?>
						<p class="description"><?php \esc_html_e( 'Shown while an automation with the "Reply to a comment" trigger is active. Works for commenters without an account.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Dashboard', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'dashboard_widget', $s['dashboard_widget'], \__( 'Show the Push Notifications widget on the WordPress dashboard', 'ultimate-push-notifications' ) ); ?></div>
				</div>
			</div>

			<div class="section-title"><?php \esc_html_e( 'Inbox', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'What you missed', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'inbox_enabled', $s['inbox_enabled'], \__( 'The bell opens the recent notifications for subscribers, with an unread count', 'ultimate-push-notifications' ) ); ?>
						<p class="description"><?php \esc_html_e( 'Only notifications sent to everyone are kept (a broadcast, push on publish, a scheduled send) — never one for a role, a segment or a customer. Also anywhere with [upn_inbox].', 'ultimate-push-notifications' ); ?></p></div>
				</div>
				<div class="form-group">
					<div class="label"><label for="upn-g-inbox-count"><?php \esc_html_e( 'Show', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><input type="number" id="upn-g-inbox-count" min="3" max="30" class="small-text" name="<?php echo \esc_attr( $n ); ?>[inbox_count]" value="<?php echo (int) $s['inbox_count']; ?>" /> <?php \esc_html_e( 'latest notifications (from the last 30 days)', 'ultimate-push-notifications' ); ?></div>
				</div>
			</div>

			<div class="section-title"><?php \esc_html_e( 'Switching from another push service', 'ultimate-push-notifications' ); ?></div>
			<?php
			$competitors = \UltimatePushNotifications\optin\Migration::active_competitors();
			$moved       = \UltimatePushNotifications\transport\SubscriptionStore::count_migrated();
			?>
			<p class="section-description"><?php \esc_html_e( 'Coming from OneSignal, PushEngage, Webpushr, iZooto, PushAlert, Perfecty, Gravitec or Firebase? Visitors who already allowed notifications keep that permission. With this on, each of their browsers moves itself to this plugin on its next visit — the old subscription removed, a new one made, no prompt. Deactivate the old plugin first, or it puts its worker back on every page.', 'ultimate-push-notifications' ); ?></p>
			<?php if ( $competitors ) : ?>
				<div class="notice notice-warning inline"><p><strong><?php echo \esc_html( \sprintf( \__( 'Still active: %s. Deactivate it before switching on, or the two services will take turns.', 'ultimate-push-notifications' ), \implode( ', ', $competitors ) ) ); ?></strong></p></div>
			<?php endif; ?>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Move subscribers', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><?php self::toggle( 'migrate', $s['migrate'], \__( 'Move browsers that already allowed notifications to this plugin', 'ultimate-push-notifications' ) ); ?>
						<?php if ( $moved ) : ?>
							<p class="description"><strong><?php
							$parts = array();
							foreach ( $moved as $key => $count ) {
								$parts[] = \sprintf( '%s: %s', \UltimatePushNotifications\optin\Migration::label( $key ), \number_format_i18n( $count ) );
							}
							echo \esc_html( \sprintf( \__( 'Moved so far — %s.', 'ultimate-push-notifications' ), \implode( ', ', $parts ) ) );
							?></strong></p>
						<?php endif; ?>
						<p class="description"><?php \esc_html_e( 'Each browser moves on its next visit to the site, so the count grows over a few weeks. Someone who never comes back cannot be moved; the old service cannot hand its subscribers over.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
			</div>

			<?php echo \UltimatePushNotifications\admin\builders\Layout::submit_bar( \get_submit_button() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?>
		</form>

		<?php $items = \UltimatePushNotifications\inbox\Inbox::items( 0 ); ?>
		<?php if ( $items ) : ?>
			<div class="section-title"><?php \esc_html_e( 'In the inbox now', 'ultimate-push-notifications' ); ?></div>
			<table class="widefat striped" style="max-width:820px">
				<tbody>
				<?php $can_pin = \UltimatePushNotifications\inbox\Inbox::can_pin(); ?>
				<?php foreach ( $items as $item ) : ?>
					<?php $pinned = ! empty( $item['pinned'] ); ?>
					<tr>
						<td><strong><?php echo ( $pinned ? '📌 ' : '' ) . \esc_html( $item['title'] ); ?></strong><?php if ( ! empty( $item['category'] ) ) : ?> <span class="description">· <?php echo \esc_html( $item['category'] ); ?></span><?php endif; ?><br/><span class="description"><?php echo \esc_html( $item['body'] ); ?></span></td>
						<td style="white-space:nowrap"><?php echo \esc_html( \sprintf( \__( '%s ago', 'ultimate-push-notifications' ), \human_time_diff( (int) $item['time'] ) ) ); ?></td>
						<td style="width:1%;white-space:nowrap">
							<?php if ( $can_pin || $pinned ) : ?>
								<form method="post" action="<?php echo \esc_url( \admin_url( 'admin-post.php' ) ); ?>"><?php \wp_nonce_field( 'upn_inbox_pin' ); ?><input type="hidden" name="action" value="upn_inbox_pin" /><input type="hidden" name="item" value="<?php echo (int) $item['id']; ?>" /><input type="hidden" name="on" value="<?php echo $pinned ? '0' : '1'; ?>" /><button type="submit" class="button-link"><?php echo $pinned ? \esc_html__( 'Unpin', 'ultimate-push-notifications' ) : \esc_html__( 'Pin to top', 'ultimate-push-notifications' ); ?></button></form>
							<?php else : ?>
								<span class="description" title="<?php \esc_attr_e( 'Keep an announcement at the top of the inbox until you unpin it.', 'ultimate-push-notifications' ); ?>"><?php \esc_html_e( 'Pin (Pro)', 'ultimate-push-notifications' ); ?></span>
							<?php endif; ?>
						</td>
						<td style="width:1%"><form method="post" action="<?php echo \esc_url( \admin_url( 'admin-post.php' ) ); ?>"><?php \wp_nonce_field( 'upn_inbox_remove' ); ?><input type="hidden" name="action" value="upn_inbox_remove" /><input type="hidden" name="item" value="<?php echo (int) $item['id']; ?>" /><button type="submit" class="button-link"><?php \esc_html_e( 'Remove', 'ultimate-push-notifications' ); ?></button></form></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
		\UltimatePushNotifications\admin\builders\Layout::close();
	}

	/**
	 * admin-post: take one notification out of the inbox.
	 *
	 * @return void
	 */
	public static function remove_inbox_item() {
		if ( ! \current_user_can( 'manage_options' ) || ! \check_admin_referer( 'upn_inbox_remove' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to do that.', 'ultimate-push-notifications' ) );
		}
		\UltimatePushNotifications\inbox\Inbox::remove( isset( $_POST['item'] ) ? (int) $_POST['item'] : 0 );
		\wp_safe_redirect( \admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * admin-post: pin a notification to the top of the inbox, or unpin it.
	 *
	 * @return void
	 */
	public static function pin_inbox_item() {
		if ( ! \current_user_can( 'manage_options' ) || ! \check_admin_referer( 'upn_inbox_pin' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to do that.', 'ultimate-push-notifications' ) );
		}
		$r    = \UltimatePushNotifications\inbox\Inbox::pin( isset( $_POST['item'] ) ? (int) $_POST['item'] : 0, ! empty( $_POST['on'] ) );
		$args = array( 'page' => self::PAGE );
		if ( \is_wp_error( $r ) ) {
			$args['upn_notice'] = \rawurlencode( $r->get_error_message() );
		}
		\wp_safe_redirect( \add_query_arg( $args, \admin_url( 'admin.php' ) ) );
		exit;
	}

}

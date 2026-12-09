<?php namespace UltimatePushNotifications\admin\options\pages;

use UltimatePushNotifications\chat\Chat;

/**
 * Subscribe Prompt → Chat button: the click-to-chat widget's channels,
 * look, office hours and where it shows, with the last 30 days of clicks.
 *
 * @package Options
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	die();
}

class ChatPage {

	const PAGE  = 'cs-upn-chat';
	const GROUP = 'upn_chat_group';

	/**
	 * @return void
	 */
	public static function register() {
		\register_setting(
			self::GROUP,
			Chat::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Chat::class, 'sanitize' ),
				'default'           => Chat::defaults(),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function render() {
		$s      = Chat::settings();
		$n      = Chat::OPTION;
		$labels = Chat::type_labels();
		$clicks = Chat::clicks( 30 );
		$rows   = $s['channels'];
		while ( \count( $rows ) < Chat::MAX ) {
			$rows[] = array( 'type' => '', 'value' => '', 'label' => '' );
		}
		$days = array( 1 => \__( 'Mon', 'ultimate-push-notifications' ), 2 => \__( 'Tue', 'ultimate-push-notifications' ), 3 => \__( 'Wed', 'ultimate-push-notifications' ), 4 => \__( 'Thu', 'ultimate-push-notifications' ), 5 => \__( 'Fri', 'ultimate-push-notifications' ), 6 => \__( 'Sat', 'ultimate-push-notifications' ), 0 => \__( 'Sun', 'ultimate-push-notifications' ) );
		\UltimatePushNotifications\admin\builders\Layout::open( \__( 'Chat button', 'ultimate-push-notifications' ), \__( 'A floating button that opens WhatsApp, Telegram, Messenger, a call or an email — visitors reach you in one tap.', 'ultimate-push-notifications' ), '', 'upn-chat-settings' );
		\settings_errors( self::GROUP );
		?>
		<form method="post" action="options.php">
			<?php \settings_fields( self::GROUP ); ?>

			<div class="section-title"><?php \esc_html_e( 'Channels', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Status', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><input type="hidden" name="<?php echo \esc_attr( $n ); ?>[enabled]" value="0" /><label><input type="checkbox" name="<?php echo \esc_attr( $n ); ?>[enabled]" value="1" <?php \checked( $s['enabled'] ); ?> /> <?php \esc_html_e( 'Show the chat button', 'ultimate-push-notifications' ); ?></label>
						<p class="description"><?php \esc_html_e( 'Works whether or not push notifications are set up. One channel: the button opens it. More: a small list.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Where to reach you', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<?php foreach ( $rows as $i => $c ) : ?>
							<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px">
								<select name="<?php echo \esc_attr( $n . '[channels][' . $i . '][type]' ); ?>">
									<option value=""><?php \esc_html_e( '— none —', 'ultimate-push-notifications' ); ?></option>
									<?php foreach ( $labels as $type => $label ) : ?>
										<option value="<?php echo \esc_attr( $type ); ?>" <?php \selected( $type, $c['type'] ); ?>><?php echo \esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<input type="text" class="regular-text" style="width:16em" name="<?php echo \esc_attr( $n . '[channels][' . $i . '][value]' ); ?>" value="<?php echo \esc_attr( \in_array( $c['type'], array( 'whatsapp', 'phone', 'sms' ), true ) && '' !== $c['value'] ? '+' . $c['value'] : $c['value'] ); ?>" placeholder="<?php \esc_attr_e( '+15551234567, username, email or URL', 'ultimate-push-notifications' ); ?>" />
								<input type="text" class="regular-text" style="width:12em" name="<?php echo \esc_attr( $n . '[channels][' . $i . '][label]' ); ?>" value="<?php echo \esc_attr( $c['label'] ); ?>" placeholder="<?php \esc_attr_e( 'Label (optional)', 'ultimate-push-notifications' ); ?>" />
								<?php if ( '' !== $c['type'] ) : ?><span class="description" style="align-self:center"><?php echo \esc_html( \sprintf( \_n( '%d click in 30 days', '%d clicks in 30 days', (int) $clicks[ $c['type'] ], 'ultimate-push-notifications' ), (int) $clicks[ $c['type'] ] ) ); ?></span><?php endif; ?>
							</div>
						<?php endforeach; ?>
						<p class="description"><?php \esc_html_e( 'WhatsApp, phone and SMS: the number in international format (+ country code). Telegram: your username or bot (t.me/…). Messenger: your page name (m.me/…). A row that cannot work is dropped on save.', 'ultimate-push-notifications' ); ?></p>
					</div>
				</div>
				<div class="form-group">
					<div class="label"><label for="upn-chat-greet"><?php \esc_html_e( 'Wording', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<input type="text" id="upn-chat-greet" class="regular-text" name="<?php echo \esc_attr( $n ); ?>[greeting]" value="<?php echo \esc_attr( $s['greeting'] ); ?>" />
						<p class="description"><?php \esc_html_e( 'Shown beside the button once per visit, and as the list\'s heading.', 'ultimate-push-notifications' ); ?></p>
						<input type="text" class="large-text" name="<?php echo \esc_attr( $n ); ?>[message]" value="<?php echo \esc_attr( $s['message'] ); ?>" placeholder="<?php \esc_attr_e( 'Hi! I have a question about…', 'ultimate-push-notifications' ); ?>" />
						<p class="description"><?php \esc_html_e( 'Optional first message, filled in for WhatsApp, SMS and email.', 'ultimate-push-notifications' ); ?></p>
					</div>
				</div>
			</div>

			<div class="section-title"><?php \esc_html_e( 'Look and placement', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Position and colour', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<label><input type="radio" name="<?php echo \esc_attr( $n ); ?>[position]" value="bottom-right" <?php \checked( 'bottom-right', $s['position'] ); ?> /> <?php \esc_html_e( 'Bottom right', 'ultimate-push-notifications' ); ?></label>&nbsp;&nbsp;
						<label><input type="radio" name="<?php echo \esc_attr( $n ); ?>[position]" value="bottom-left" <?php \checked( 'bottom-left', $s['position'] ); ?> /> <?php \esc_html_e( 'Bottom left', 'ultimate-push-notifications' ); ?></label>&nbsp;&nbsp;
						<input type="color" name="<?php echo \esc_attr( $n ); ?>[color]" value="<?php echo \esc_attr( $s['color'] ); ?>" />
						<p class="description"><?php \esc_html_e( 'When the push bell is in the same corner, the chat button sits above it.', 'ultimate-push-notifications' ); ?></p>
					</div>
				</div>
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Devices', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<select name="<?php echo \esc_attr( $n ); ?>[show_on]">
							<option value="all" <?php \selected( 'all', $s['show_on'] ); ?>><?php \esc_html_e( 'Phones and computers', 'ultimate-push-notifications' ); ?></option>
							<option value="mobile" <?php \selected( 'mobile', $s['show_on'] ); ?>><?php \esc_html_e( 'Phones and tablets only', 'ultimate-push-notifications' ); ?></option>
							<option value="desktop" <?php \selected( 'desktop', $s['show_on'] ); ?>><?php \esc_html_e( 'Computers only', 'ultimate-push-notifications' ); ?></option>
						</select>
					</div>
				</div>
				<div class="form-group">
					<div class="label"><label for="upn-chat-ex"><?php \esc_html_e( 'Not on these pages', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group"><textarea id="upn-chat-ex" class="large-text" rows="3" name="<?php echo \esc_attr( $n ); ?>[exclude]" placeholder="/checkout/*&#10;/my-account/*"><?php echo \esc_textarea( $s['exclude'] ); ?></textarea>
						<p class="description"><?php \esc_html_e( 'One path per line; * matches anything.', 'ultimate-push-notifications' ); ?></p></div>
				</div>
			</div>

			<div class="section-title"><?php \esc_html_e( 'Office hours', 'ultimate-push-notifications' ); ?></div>
			<div class="upn-form">
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Hours', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<input type="hidden" name="<?php echo \esc_attr( $n ); ?>[hours]" value="0" /><label><input type="checkbox" name="<?php echo \esc_attr( $n ); ?>[hours]" value="1" <?php \checked( $s['hours'] ); ?> /> <?php \esc_html_e( 'Only during office hours', 'ultimate-push-notifications' ); ?></label><br/>
						<input type="hidden" name="<?php echo \esc_attr( $n ); ?>[days][]" value="-1" />
						<?php foreach ( $days as $num => $label ) : ?>
							<label style="margin-right:8px"><input type="checkbox" name="<?php echo \esc_attr( $n ); ?>[days][]" value="<?php echo (int) $num; ?>" <?php \checked( \in_array( $num, $s['days'], true ) ); ?> /> <?php echo \esc_html( $label ); ?></label>
						<?php endforeach; ?>
						<br/><input type="time" name="<?php echo \esc_attr( $n ); ?>[from]" value="<?php echo \esc_attr( $s['from'] ); ?>" /> – <input type="time" name="<?php echo \esc_attr( $n ); ?>[to]" value="<?php echo \esc_attr( $s['to'] ); ?>" />
						<?php /* translators: %s: the site's time zone */ ?>
						<p class="description"><?php echo \esc_html( \sprintf( \__( 'In the site\'s time zone (%s). A window past midnight, like 22:00 – 02:00, works.', 'ultimate-push-notifications' ), \function_exists( 'wp_timezone_string' ) ? \wp_timezone_string() : 'UTC' ) ); ?></p>
					</div>
				</div>
				<div class="form-group">
					<div class="label"><label><?php \esc_html_e( 'Outside hours', 'ultimate-push-notifications' ); ?></label></div>
					<div class="input-group">
						<select name="<?php echo \esc_attr( $n ); ?>[offline]">
							<option value="note" <?php \selected( 'note', $s['offline'] ); ?>><?php \esc_html_e( 'Keep the button, with a note', 'ultimate-push-notifications' ); ?></option>
							<option value="hide" <?php \selected( 'hide', $s['offline'] ); ?>><?php \esc_html_e( 'Hide the button', 'ultimate-push-notifications' ); ?></option>
						</select><br/>
						<input type="text" class="large-text" name="<?php echo \esc_attr( $n ); ?>[offline_text]" value="<?php echo \esc_attr( $s['offline_text'] ); ?>" />
					</div>
				</div>
			</div>

			<?php \submit_button(); ?>
		</form>
		<?php
		\UltimatePushNotifications\admin\builders\Layout::close();
	}

}

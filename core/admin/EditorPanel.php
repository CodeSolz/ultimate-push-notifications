<?php namespace UltimatePushNotifications\admin;

use UltimatePushNotifications\admin\functions\Compose;
use UltimatePushNotifications\automation\AutoPush;
use UltimatePushNotifications\transport\Vapid;

/**
 * "Push notification" in the post editor — the block editor's sidebar and a
 * classic-editor box — for every public post type.
 *
 * Per post: follow the push-on-publish setting, send on publish even where
 * it is off, or never; a custom title and message; and "Send now" for a post
 * that is already published. Shown to people who may compose.
 *
 * @package Admin
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class EditorPanel {

	const NONCE = 'upn_editor_push';

	/**
	 * @return void
	 */
	public static function boot() {
		\add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		\add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_editor' ) );
		\add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		\add_action( 'save_post', array( __CLASS__, 'save_classic' ), 5, 2 );
	}

	/**
	 * @return string[]
	 */
	public static function post_types() {
		$types = \array_values( \array_diff( \array_keys( (array) \get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) ) );
		/**
		 * Post types that get the push panel.
		 *
		 * @param string[] $types
		 */
		return (array) \apply_filters( 'upn_editor_post_types', $types );
	}

	/**
	 * May this user use the panel on this post?
	 *
	 * @param int $post_id
	 * @return bool
	 */
	public static function can( $post_id = 0 ) {
		return \current_user_can( Compose::capability() ) && ( ! $post_id || \current_user_can( 'edit_post', (int) $post_id ) );
	}

	/**
	 * The three meta keys, in the REST API so the block editor saves them with the post.
	 *
	 * @return void
	 */
	public static function register_meta() {
		$auth = function ( $allowed, $meta_key, $post_id ) {
			return self::can( (int) $post_id );
		};
		foreach ( self::post_types() as $type ) {
			\register_post_meta( $type, AutoPush::META_MODE, array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'default'           => '',
				'auth_callback'     => $auth,
				'sanitize_callback' => function ( $v ) { return \in_array( $v, array( 'send', 'skip' ), true ) ? $v : ''; },
			) );
			foreach ( array( AutoPush::META_TITLE => 120, AutoPush::META_BODY => 240 ) as $key => $max ) {
				\register_post_meta( $type, $key, array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'default'           => '',
					'auth_callback'     => $auth,
					'sanitize_callback' => function ( $v ) use ( $max ) { return \mb_substr( \wp_strip_all_tags( (string) $v ), 0, $max ); },
				) );
			}
		}
	}

	/**
	 * What the panel needs to know about this site and post.
	 *
	 * @param \WP_Post|null $post
	 * @return array
	 */
	public static function config( $post = null ) {
		$s    = AutoPush::settings();
		$sent = $post ? (int) \get_post_meta( $post->ID, AutoPush::META_SENT, true ) : 0;
		return array(
			'ajaxUrl'     => \admin_url( 'admin-ajax.php' ),
			'nonce'       => \wp_create_nonce( SECURE_AUTH_SALT ),
			'sendMethod'  => 'admin\functions\EditorPush@send',
			'ready'       => Vapid::has_keys(),
			'autoOn'      => $s['enabled'] && $post && \in_array( $post->post_type, $s['post_types'], true ),
			'titleTpl'    => $s['title'],
			'bodyTpl'     => $s['body'],
			'sentAt'      => $sent ? \wp_date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $sent ) : '',
			'settingsUrl' => \admin_url( 'admin.php?page=cs-upn-automations' ),
			'i18n'        => array(
				'panel'      => \__( 'Push notification', 'ultimate-push-notifications' ),
				'mode'       => \__( 'When published', 'ultimate-push-notifications' ),
				'follow'     => \__( 'Follow the push-on-publish setting', 'ultimate-push-notifications' ),
				'followOn'   => \__( 'Follow the setting (on for this type)', 'ultimate-push-notifications' ),
				'followOff'  => \__( 'Follow the setting (off for this type)', 'ultimate-push-notifications' ),
				'send'       => \__( 'Send a notification', 'ultimate-push-notifications' ),
				'skip'       => \__( 'Do not send', 'ultimate-push-notifications' ),
				'title'      => \__( 'Title', 'ultimate-push-notifications' ),
				'body'       => \__( 'Message', 'ultimate-push-notifications' ),
				'tplHint'    => \__( 'Empty = the setting\'s template. Merge tags like {post_title} work.', 'ultimate-push-notifications' ),
				'sendNow'    => \__( 'Send now', 'ultimate-push-notifications' ),
				'sendAgain'  => \__( 'Send again', 'ultimate-push-notifications' ),
				'confirm'    => \__( 'Send a push notification about this post to your subscribers now?', 'ultimate-push-notifications' ),
				'confirmAgain' => \__( 'This post was already announced. Send it again?', 'ultimate-push-notifications' ),
				'sentAt'     => \__( 'Sent', 'ultimate-push-notifications' ),
				'saveFirst'  => \__( 'Save your changes first: the notification uses the saved title and message.', 'ultimate-push-notifications' ),
				'notReady'   => \__( 'Web Push is not set up yet — generate a key pair under Settings → App Config.', 'ultimate-push-notifications' ),
			),
		);
	}

	/**
	 * The block editor: a document settings panel, built inline (no build step).
	 *
	 * @return void
	 */
	public static function block_editor() {
		$screen = \function_exists( 'get_current_screen' ) ? \get_current_screen() : null;
		$type   = $screen && isset( $screen->post_type ) ? (string) $screen->post_type : '';
		if ( '' === $type || ! \in_array( $type, self::post_types(), true ) || ! self::can() ) {
			return;
		}
		global $post;
		\wp_register_script( 'upn-editor-panel', false, array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n' ), CS_UPN_VERSION, true );
		\wp_enqueue_script( 'upn-editor-panel' );
		\wp_add_inline_script( 'upn-editor-panel', 'window.UPN_Editor = ' . \wp_json_encode( self::config( $post instanceof \WP_Post ? $post : null ) ) . ';', 'before' );
		\wp_add_inline_script( 'upn-editor-panel', self::script() );
	}

	/**
	 * @return string JavaScript
	 */
	public static function script() {
		return <<<'JS'
( function ( wp, cfg ) {
	if ( ! wp || ! wp.plugins || ! cfg ) { return; }
	var el = wp.element.createElement, useState = wp.element.useState;
	var C = wp.components, data = wp.data, t = cfg.i18n;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) { return; }

	function sendNow( postId, again ) {
		if ( ! window.confirm( again ? t.confirmAgain : t.confirm ) ) { return Promise.resolve( null ); }
		var body = new FormData();
		body.append( 'action', 'upn_ajax' ); body.append( 'cs_token', cfg.nonce );
		body.append( 'method', cfg.sendMethod ); body.append( 'post_id', postId );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } );
	}

	function UpnPanel() {
		var editor = data.select( 'core/editor' );
		var meta = data.useSelect( function ( s ) { return s( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}; }, [] );
		var status = data.useSelect( function ( s ) { return s( 'core/editor' ).getEditedPostAttribute( 'status' ); }, [] );
		var dirty = data.useSelect( function ( s ) { return s( 'core/editor' ).isEditedPostDirty(); }, [] );
		var state = useState( { busy: false, msg: '', ok: true, sentAt: cfg.sentAt } ), st = state[0], set = state[1];
		function setMeta( k, v ) { var m = {}; m[ k ] = v; data.dispatch( 'core/editor' ).editPost( { meta: m } ); }

		if ( ! cfg.ready ) { return el( Panel, { name: 'upn-push', title: t.panel }, el( 'p', {}, t.notReady ) ); }

		var children = [
			el( C.SelectControl, {
				key: 'mode', __next40pxDefaultSize: true, __nextHasNoMarginBottom: true, label: t.mode, value: meta._upn_push_mode || '',
				options: [
					{ value: '', label: cfg.autoOn ? t.followOn : t.followOff },
					{ value: 'send', label: t.send },
					{ value: 'skip', label: t.skip }
				],
				onChange: function ( v ) { setMeta( '_upn_push_mode', v ); }
			} ),
			el( C.TextControl, { key: 'title', __next40pxDefaultSize: true, __nextHasNoMarginBottom: true, label: t.title, value: meta._upn_push_title || '', placeholder: cfg.titleTpl, maxLength: 120, onChange: function ( v ) { setMeta( '_upn_push_title', v ); } } ),
			el( C.TextareaControl, { key: 'body', __nextHasNoMarginBottom: true, label: t.body, value: meta._upn_push_body || '', placeholder: cfg.bodyTpl, rows: 3, maxLength: 240, help: t.tplHint, onChange: function ( v ) { setMeta( '_upn_push_body', v ); } } )
		];

		if ( status === 'publish' ) {
			children.push( el( 'div', { key: 'send', style: { marginTop: '8px' } },
				st.sentAt ? el( 'p', { style: { margin: '0 0 6px', color: '#646970' } }, t.sentAt + ': ' + st.sentAt ) : null,
				dirty ? el( 'p', { style: { margin: '0 0 6px' } }, t.saveFirst ) : null,
				el( C.Button, {
					variant: 'secondary', isBusy: st.busy, disabled: st.busy || dirty,
					onClick: function () {
						set( { busy: true, msg: '', ok: true, sentAt: st.sentAt } );
						sendNow( editor.getCurrentPostId(), !! st.sentAt ).then( function ( j ) {
							if ( ! j ) { set( { busy: false, msg: '', ok: true, sentAt: st.sentAt } ); return; }
							set( { busy: false, msg: ( j.title ? j.title + ' — ' : '' ) + ( j.text || '' ), ok: !! j.status, sentAt: j.status && j.sent_at ? j.sent_at : st.sentAt } );
						} ).catch( function () { set( { busy: false, msg: '', ok: false, sentAt: st.sentAt } ); } );
					}
				}, st.sentAt ? t.sendAgain : t.sendNow ),
				st.msg ? el( 'p', { style: { margin: '6px 0 0', color: st.ok ? '#00a32a' : '#d63638' } }, st.msg ) : null
			) );
		}
		return el( Panel, { name: 'upn-push', title: t.panel, icon: 'bell' }, children );
	}

	wp.plugins.registerPlugin( 'upn-push-panel', { render: UpnPanel, icon: 'bell' } );
} )( window.wp, window.UPN_Editor );
JS;
	}

	/**
	 * The classic editor box (the block editor uses the panel instead).
	 *
	 * @return void
	 */
	public static function meta_box() {
		if ( ! self::can() ) {
			return;
		}
		foreach ( self::post_types() as $type ) {
			\add_meta_box( 'upn-push', \__( 'Push notification', 'ultimate-push-notifications' ), array( __CLASS__, 'render_box' ), $type, 'side', 'default', array( '__back_compat_meta_box' => true ) );
		}
	}

	/**
	 * @param \WP_Post $post
	 * @return void
	 */
	public static function render_box( $post ) {
		$c    = self::config( $post );
		$t    = $c['i18n'];
		$mode = AutoPush::mode( $post );
		\wp_nonce_field( self::NONCE, 'upn_editor_push_nonce' );
		if ( ! $c['ready'] ) {
			echo '<p>' . \esc_html( $t['notReady'] ) . '</p>';
			return;
		}
		?>
		<p><label for="upn-push-mode"><strong><?php echo \esc_html( $t['mode'] ); ?></strong></label><br/>
			<select id="upn-push-mode" name="upn_push[mode]" style="width:100%">
				<option value="" <?php \selected( '', $mode ); ?>><?php echo \esc_html( $c['autoOn'] ? $t['followOn'] : $t['followOff'] ); ?></option>
				<option value="send" <?php \selected( 'send', $mode ); ?>><?php echo \esc_html( $t['send'] ); ?></option>
				<option value="skip" <?php \selected( 'skip', $mode ); ?>><?php echo \esc_html( $t['skip'] ); ?></option>
			</select></p>
		<p><label for="upn-push-title"><?php echo \esc_html( $t['title'] ); ?></label><br/>
			<input type="text" id="upn-push-title" name="upn_push[title]" value="<?php echo \esc_attr( (string) \get_post_meta( $post->ID, AutoPush::META_TITLE, true ) ); ?>" placeholder="<?php echo \esc_attr( $c['titleTpl'] ); ?>" maxlength="120" style="width:100%" /></p>
		<p><label for="upn-push-body"><?php echo \esc_html( $t['body'] ); ?></label><br/>
			<textarea id="upn-push-body" name="upn_push[body]" rows="3" maxlength="240" style="width:100%" placeholder="<?php echo \esc_attr( $c['bodyTpl'] ); ?>"><?php echo \esc_textarea( (string) \get_post_meta( $post->ID, AutoPush::META_BODY, true ) ); ?></textarea>
			<span class="description"><?php echo \esc_html( $t['tplHint'] ); ?></span></p>
		<?php if ( 'publish' === $post->post_status ) : ?>
			<p><?php if ( '' !== $c['sentAt'] ) : ?><span class="description"><?php echo \esc_html( $t['sentAt'] . ': ' . $c['sentAt'] ); ?></span><br/><?php endif; ?>
				<button type="button" class="button" id="upn-push-send"><?php echo \esc_html( '' !== $c['sentAt'] ? $t['sendAgain'] : $t['sendNow'] ); ?></button>
				<span id="upn-push-msg"></span></p>
			<script>
			( function () {
				var cfg = <?php echo \wp_json_encode( array( 'ajaxUrl' => $c['ajaxUrl'], 'nonce' => $c['nonce'], 'method' => $c['sendMethod'], 'post' => (int) $post->ID, 'again' => '' !== $c['sentAt'], 'confirm' => $t['confirm'], 'confirmAgain' => $t['confirmAgain'] ) ); ?>;
				var b = document.getElementById( 'upn-push-send' ), m = document.getElementById( 'upn-push-msg' );
				b.addEventListener( 'click', function () {
					if ( ! window.confirm( cfg.again ? cfg.confirmAgain : cfg.confirm ) ) { return; }
					b.disabled = true;
					var d = new FormData(); d.append( 'action', 'upn_ajax' ); d.append( 'cs_token', cfg.nonce ); d.append( 'method', cfg.method ); d.append( 'post_id', cfg.post );
					fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: d } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
						b.disabled = false; m.textContent = ' ' + ( j.text || j.title || '' ); m.style.color = j.status ? '#00a32a' : '#d63638';
					} ).catch( function () { b.disabled = false; } );
				} );
			} )();
			</script>
		<?php endif; ?>
		<?php
	}

	/**
	 * save_post from the classic editor (the block editor saves the meta over REST).
	 *
	 * @param int      $post_id
	 * @param \WP_Post $post
	 * @return bool saved
	 */
	public static function save_classic( $post_id, $post = null ) {
		if ( empty( $_POST['upn_editor_push_nonce'] ) || ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['upn_editor_push_nonce'] ) ), self::NONCE ) ) {
			return false;
		}
		if ( ( \defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || \wp_is_post_revision( $post_id ) || ! self::can( $post_id ) ) {
			return false;
		}
		$in   = isset( $_POST['upn_push'] ) && \is_array( $_POST['upn_push'] ) ? \wp_unslash( $_POST['upn_push'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitised below
		$mode = isset( $in['mode'] ) && \in_array( $in['mode'], array( 'send', 'skip' ), true ) ? $in['mode'] : '';
		\update_post_meta( $post_id, AutoPush::META_MODE, $mode );
		\update_post_meta( $post_id, AutoPush::META_TITLE, isset( $in['title'] ) ? \mb_substr( \wp_strip_all_tags( (string) $in['title'] ), 0, 120 ) : '' );
		\update_post_meta( $post_id, AutoPush::META_BODY, isset( $in['body'] ) ? \mb_substr( \wp_strip_all_tags( (string) $in['body'] ), 0, 240 ) : '' );
		return true;
	}

}

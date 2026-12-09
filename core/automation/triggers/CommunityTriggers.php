<?php namespace UltimatePushNotifications\automation\triggers;

use UltimatePushNotifications\automation\Event;

/**
 * Digital shops, donations, forums, job boards and CRMs: Easy Digital
 * Downloads, GiveWP, bbPress, WP Job Manager and FluentCRM.
 *
 * Each trigger appears only while its plugin is active.
 *
 * @package UltimatePushNotifications
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class CommunityTriggers {

	/**
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			self::edd_purchase(),
			self::give_donation(),
			self::bbp_topic_reply(),
			self::bbp_new_topic(),
			self::job_published(),
			self::fluentcrm_tagged(),
		);
	}

	/* ---- Easy Digital Downloads ------------------------------------------------------- */

	/**
	 * @return array
	 */
	private static function edd_purchase() {
		$d = 'ultimate-push-notifications';
		return array(
			'key'         => 'edd.purchase_complete',
			'label'       => \__( 'Purchase completed (Easy Digital Downloads)', $d ),
			'group'       => 'Easy Digital Downloads',
			'description' => \__( 'A payment is completed.', $d ),
			'available'   => function () { return \function_exists( 'edd_get_payment_amount' ); },
			'hooks'       => array( 'edd_complete_purchase' => 1 ),
			'params'      => array(),
			'people'      => array( 'buyer' => \__( 'The buyer', $d ), 'download_authors' => \__( 'The downloads\' authors (vendors)', $d ) ),
			'tags'        => array(
				'payment_id'     => \__( 'Payment number', $d ),
				'payment_total'  => \__( 'Total', $d ),
				'customer_name'  => \__( 'Customer name', $d ),
				'download_names' => \__( 'What was bought', $d ),
				'payment_url'    => \__( 'Payment in the admin', $d ),
			),
			'defaults'    => array(
				'audience' => 'roles',
				'roles'    => array( 'administrator' ),
				'title'    => \__( 'New sale #{payment_id} — {payment_total}', $d ),
				'body'     => '{customer_name}: {download_names}',
				'url'      => '{payment_url}',
			),
			'build'       => function ( $args ) {
				$id = isset( $args[0] ) ? (int) $args[0] : 0;
				if ( $id <= 0 || ! \function_exists( 'edd_get_payment_amount' ) ) {
					return null;
				}
				$user    = \function_exists( 'edd_get_payment_user_id' ) ? (int) \edd_get_payment_user_id( $id ) : 0;
				$items   = \function_exists( 'edd_get_payment_meta_cart_details' ) ? (array) \edd_get_payment_meta_cart_details( $id ) : array();
				$names   = array();
				$authors = array();
				foreach ( $items as $item ) {
					if ( ! empty( $item['name'] ) ) {
						$names[] = (string) $item['name'];
					}
					$post = ! empty( $item['id'] ) ? \get_post( (int) $item['id'] ) : null;
					if ( $post ) {
						$authors[] = (int) $post->post_author;
					}
				}
				$amount = (float) \edd_get_payment_amount( $id );
				$total  = \function_exists( 'edd_currency_filter' ) && \function_exists( 'edd_format_amount' ) ? \html_entity_decode( \wp_strip_all_tags( \edd_currency_filter( \edd_format_amount( $amount ) ) ), ENT_QUOTES, 'UTF-8' ) : (string) $amount;
				$event  = new Event( 'edd.purchase_complete', array(
					'key'     => 'edd_purchase:' . $id,
					'actor'   => Helpers::actor(),
					'people'  => array( 'buyer' => $user > 0 ? array( $user ) : array(), 'download_authors' => \array_values( \array_unique( $authors ) ) ),
					'context' => array( 'user' => Helpers::user( $user ) ),
					'url'     => \admin_url( 'edit.php?post_type=download&page=edd-payment-history&view=view-order-details&id=' . $id ),
				) );
				$event->extra( 'payment_id', (string) $id );
				$event->extra( 'payment_total', $total );
				$event->extra( 'customer_name', $user > 0 ? Helpers::user_name( $user ) : '' );
				$event->extra( 'download_names', \implode( ', ', $names ) );
				$event->extra( 'payment_url', $event->url );
				return $event;
			},
		);
	}

	/* ---- GiveWP ----------------------------------------------------------------------- */

	/**
	 * @return array
	 */
	private static function give_donation() {
		$d = 'ultimate-push-notifications';
		return array(
			'key'         => 'give.donation_completed',
			'label'       => \__( 'Donation received (GiveWP)', $d ),
			'group'       => 'GiveWP',
			'description' => \__( 'A donation is completed.', $d ),
			'available'   => function () { return \function_exists( 'give_get_meta' ); },
			'hooks'       => array( 'give_complete_donation' => 1 ),
			'params'      => array(),
			'people'      => array( 'donor' => \__( 'The donor (if they have an account)', $d ) ),
			'tags'        => array(
				'donation_amount' => \__( 'Amount', $d ),
				'donor_name'      => \__( 'Donor name', $d ),
				'form_title'      => \__( 'Campaign / form', $d ),
				'donation_url'    => \__( 'Donation in the admin', $d ),
			),
			'defaults'    => array(
				'audience' => 'roles',
				'roles'    => array( 'administrator' ),
				'title'    => \__( 'New donation: {donation_amount}', $d ),
				'body'     => \__( '{donor_name} gave to {form_title}. Thank you!', $d ),
				'url'      => '{donation_url}',
			),
			'build'       => function ( $args ) {
				$id = isset( $args[0] ) ? (int) $args[0] : 0;
				if ( $id <= 0 || ! \function_exists( 'give_get_meta' ) ) {
					return null;
				}
				$user   = (int) \give_get_meta( $id, '_give_payment_user_id', true );
				$amount = (float) \give_get_meta( $id, '_give_payment_total', true );
				$cur    = (string) \give_get_meta( $id, '_give_payment_currency', true );
				$name   = \trim( \give_get_meta( $id, '_give_donor_billing_first_name', true ) . ' ' . \give_get_meta( $id, '_give_donor_billing_last_name', true ) );
				$form   = (string) \give_get_meta( $id, '_give_payment_form_title', true );
				$fmt    = \function_exists( 'give_currency_filter' ) && \function_exists( 'give_format_amount' ) ? \html_entity_decode( \wp_strip_all_tags( \give_currency_filter( \give_format_amount( $amount ), array( 'currency_code' => $cur ) ) ), ENT_QUOTES, 'UTF-8' ) : \trim( $amount . ' ' . $cur );
				$event  = new Event( 'give.donation_completed', array(
					'key'     => 'give_donation:' . $id,
					'actor'   => Helpers::actor(),
					'people'  => array( 'donor' => $user > 0 ? array( $user ) : array() ),
					'context' => array( 'user' => Helpers::user( $user ) ),
					'url'     => \admin_url( 'edit.php?post_type=give_forms&page=give-payment-history&view=view-payment-details&id=' . $id ),
				) );
				$event->extra( 'donation_amount', $fmt );
				$event->extra( 'donor_name', '' !== $name ? $name : \__( 'Someone', 'ultimate-push-notifications' ) );
				$event->extra( 'form_title', $form );
				$event->extra( 'donation_url', $event->url );
				return $event;
			},
		);
	}

	/* ---- bbPress ------------------------------------------------------------------------ */

	/**
	 * @return bool
	 */
	public static function bbp_available() {
		return \function_exists( 'bbp_get_topic_author_id' );
	}

	/**
	 * @return array
	 */
	private static function bbp_topic_reply() {
		$d = 'ultimate-push-notifications';
		return array(
			'key'         => 'bbp.topic_reply',
			'label'       => \__( 'Reply to a topic (bbPress)', $d ),
			'group'       => 'bbPress',
			'description' => \__( 'Someone replies in a forum topic.', $d ),
			'available'   => array( __CLASS__, 'bbp_available' ),
			'hooks'       => array( 'bbp_new_reply' => 5 ),
			'params'      => array(),
			'people'      => array( 'topic_author' => \__( 'The topic\'s author', $d ), 'topic_subscribers' => \__( 'The topic\'s subscribers', $d ) ),
			'tags'        => array(
				'reply_author'  => \__( 'Who replied', $d ),
				'reply_excerpt' => \__( 'Reply excerpt', $d ),
				'reply_url'     => \__( 'Reply link', $d ),
				'topic_title'   => \__( 'Topic', $d ),
				'forum_title'   => \__( 'Forum', $d ),
			),
			'defaults'    => array(
				'audience' => 'topic_author',
				'title'    => \__( '{reply_author} replied to "{topic_title}"', $d ),
				'body'     => '{reply_excerpt}',
				'url'      => '{reply_url}',
			),
			'build'       => function ( $args ) {
				list( $reply_id, $topic_id, $forum_id, , $author ) = \array_pad( $args, 5, 0 );
				$reply_id = (int) $reply_id;
				$topic_id = (int) $topic_id;
				if ( $reply_id <= 0 || $topic_id <= 0 || ! \function_exists( 'bbp_get_topic_author_id' ) ) {
					return null;
				}
				$reply = \get_post( $reply_id );
				$subs  = \function_exists( 'bbp_get_subscribers' ) ? \array_map( 'intval', (array) \bbp_get_subscribers( $topic_id ) ) : array();
				$event = new Event( 'bbp.topic_reply', array(
					'key'     => 'bbp_reply:' . $reply_id,
					'actor'   => (int) $author,
					'people'  => array( 'topic_author' => array( (int) \bbp_get_topic_author_id( $topic_id ) ), 'topic_subscribers' => $subs ),
					'context' => array( 'user' => Helpers::user( (int) $author ) ),
					'url'     => \function_exists( 'bbp_get_reply_url' ) ? (string) \bbp_get_reply_url( $reply_id ) : (string) \get_permalink( $topic_id ),
				) );
				$event->extra( 'reply_author', (int) $author > 0 ? Helpers::user_name( (int) $author ) : \__( 'A guest', 'ultimate-push-notifications' ) );
				$event->extra( 'reply_excerpt', $reply ? Helpers::excerpt( $reply->post_content ) : '' );
				$event->extra( 'reply_url', $event->url );
				$event->extra( 'topic_title', \wp_strip_all_tags( \get_the_title( $topic_id ) ) );
				$event->extra( 'forum_title', \wp_strip_all_tags( \get_the_title( (int) $forum_id ) ) );
				return $event;
			},
		);
	}

	/**
	 * @return array
	 */
	private static function bbp_new_topic() {
		$d = 'ultimate-push-notifications';
		return array(
			'key'         => 'bbp.new_topic',
			'label'       => \__( 'New topic in a forum (bbPress)', $d ),
			'group'       => 'bbPress',
			'description' => \__( 'Someone starts a topic.', $d ),
			'available'   => array( __CLASS__, 'bbp_available' ),
			'hooks'       => array( 'bbp_new_topic' => 4 ),
			'params'      => array(),
			'people'      => array( 'forum_subscribers' => \__( 'The forum\'s subscribers', $d ) ),
			'tags'        => array(
				'topic_author'  => \__( 'Who started it', $d ),
				'topic_title'   => \__( 'Topic', $d ),
				'topic_excerpt' => \__( 'Topic excerpt', $d ),
				'topic_url'     => \__( 'Topic link', $d ),
				'forum_title'   => \__( 'Forum', $d ),
			),
			'defaults'    => array(
				'audience' => 'forum_subscribers',
				'title'    => \__( 'New in {forum_title}: {topic_title}', $d ),
				'body'     => '{topic_excerpt}',
				'url'      => '{topic_url}',
			),
			'build'       => function ( $args ) {
				list( $topic_id, $forum_id, , $author ) = \array_pad( $args, 4, 0 );
				$topic = \get_post( (int) $topic_id );
				if ( ! $topic ) {
					return null;
				}
				$subs  = \function_exists( 'bbp_get_subscribers' ) ? \array_map( 'intval', (array) \bbp_get_subscribers( (int) $forum_id ) ) : array();
				$event = new Event( 'bbp.new_topic', array(
					'key'     => 'bbp_topic:' . (int) $topic_id,
					'actor'   => (int) $author,
					'people'  => array( 'forum_subscribers' => $subs ),
					'context' => array( 'user' => Helpers::user( (int) $author ) ),
					'url'     => (string) \get_permalink( $topic ),
				) );
				$event->extra( 'topic_author', (int) $author > 0 ? Helpers::user_name( (int) $author ) : \__( 'A guest', 'ultimate-push-notifications' ) );
				$event->extra( 'topic_title', \wp_strip_all_tags( \get_the_title( $topic ) ) );
				$event->extra( 'topic_excerpt', Helpers::excerpt( $topic->post_content ) );
				$event->extra( 'topic_url', $event->url );
				$event->extra( 'forum_title', \wp_strip_all_tags( \get_the_title( (int) $forum_id ) ) );
				return $event;
			},
		);
	}

	/* ---- WP Job Manager ---------------------------------------------------------------- */

	/**
	 * @return array
	 */
	private static function job_published() {
		$d = 'ultimate-push-notifications';
		return array(
			'key'         => 'jobs.job_published',
			'label'       => \__( 'Job published (WP Job Manager)', $d ),
			'group'       => 'WP Job Manager',
			'description' => \__( 'A job listing goes live (approved or published).', $d ),
			'available'   => function () { return \class_exists( 'WP_Job_Manager' ); },
			'hooks'       => array( 'transition_post_status' => 3 ),
			'params'      => array(
				'job_type' => array( 'label' => \__( 'Job type', $d ), 'options' => function () {
					$out   = array();
					$terms = \taxonomy_exists( 'job_listing_type' ) ? \get_terms( array( 'taxonomy' => 'job_listing_type', 'hide_empty' => false ) ) : array();
					foreach ( \is_array( $terms ) ? $terms : array() as $t ) {
						$out[ $t->slug ] = $t->name;
					}
					return $out;
				} ),
			),
			'people'      => array( 'employer' => \__( 'The employer who posted it', $d ) ),
			'tags'        => array(
				'job_title'    => \__( 'Job title', $d ),
				'company_name' => \__( 'Company', $d ),
				'job_location' => \__( 'Location', $d ),
				'job_url'      => \__( 'Job link', $d ),
			),
			'defaults'    => array(
				'audience' => 'everyone',
				'title'    => \__( 'New job: {job_title}', $d ),
				'body'     => '{company_name} · {job_location}',
				'url'      => '{job_url}',
			),
			'build'       => function ( $args ) {
				list( $new, $old, $post ) = \array_pad( $args, 3, null );
				if ( 'publish' !== $new || 'publish' === $old || ! \is_object( $post ) || 'job_listing' !== $post->post_type ) {
					return null;
				}
				$types = \taxonomy_exists( 'job_listing_type' ) ? \wp_get_post_terms( $post->ID, 'job_listing_type', array( 'fields' => 'slugs' ) ) : array();
				$event = new Event( 'jobs.job_published', array(
					'key'     => 'job:' . (int) $post->ID,
					'actor'   => Helpers::actor(),
					'params'  => array( 'job_type' => \is_array( $types ) && $types ? (string) $types[0] : '' ),
					'people'  => array( 'employer' => array( (int) $post->post_author ) ),
					'context' => array( 'post' => $post ),
					'url'     => (string) \get_permalink( $post ),
				) );
				$event->extra( 'job_title', \wp_strip_all_tags( \get_the_title( $post ) ) );
				$event->extra( 'company_name', (string) \get_post_meta( $post->ID, '_company_name', true ) );
				$event->extra( 'job_location', (string) \get_post_meta( $post->ID, '_job_location', true ) );
				$event->extra( 'job_url', $event->url );
				return $event;
			},
		);
	}

	/* ---- FluentCRM ------------------------------------------------------------------------ */

	/**
	 * @return array
	 */
	private static function fluentcrm_tagged() {
		$d = 'ultimate-push-notifications';
		return array(
			'key'         => 'fluentcrm.contact_tagged',
			'label'       => \__( 'Contact tagged (FluentCRM)', $d ),
			'group'       => 'FluentCRM',
			'description' => \__( 'A contact gets one or more tags — from a form, a funnel, a purchase.', $d ),
			'available'   => function () { return \defined( 'FLUENTCRM' ); },
			'hooks'       => array( 'fluentcrm_contact_added_to_tags' => 2 ),
			'params'      => array(
				'tag' => array( 'label' => \__( 'Tag', $d ), 'options' => function () {
					$out = array();
					if ( \class_exists( '\FluentCrm\App\Models\Tag' ) ) {
						foreach ( \FluentCrm\App\Models\Tag::orderBy( 'title' )->get() as $t ) {
							$out[ (string) $t->id ] = (string) $t->title;
						}
					}
					return $out;
				} ),
			),
			'people'      => array( 'contact' => \__( 'The contact (if they have an account)', $d ) ),
			'tags'        => array(
				'contact_name'  => \__( 'Contact name', $d ),
				'contact_email' => \__( 'Contact email', $d ),
				'tag_names'     => \__( 'Tags added', $d ),
			),
			'defaults'    => array(
				'audience' => 'contact',
				'title'    => \__( 'Hi {contact_name}', $d ),
				'body'     => '',
			),
			'build'       => function ( $args ) {
				list( $tag_ids, $contact ) = \array_pad( $args, 2, null );
				if ( ! \is_object( $contact ) ) {
					return null;
				}
				$tag_ids = \array_map( 'intval', (array) $tag_ids );
				$user    = isset( $contact->user_id ) ? (int) $contact->user_id : 0;
				$names   = array();
				if ( $tag_ids && \class_exists( '\FluentCrm\App\Models\Tag' ) ) {
					foreach ( \FluentCrm\App\Models\Tag::whereIn( 'id', $tag_ids )->get() as $t ) {
						$names[] = (string) $t->title;
					}
				}
				// One event for the batch: a rule's tag filter matches the first tag added (FluentCRM usually adds one at a time).
				$event = new Event( 'fluentcrm.contact_tagged', array(
					'key'     => 'fcrm_tag:' . ( isset( $contact->id ) ? (int) $contact->id : 0 ) . ':' . \implode( '-', $tag_ids ),
					'actor'   => Helpers::actor(),
					'params'  => array( 'tag' => $tag_ids ? (string) $tag_ids[0] : '' ),
					'people'  => array( 'contact' => $user > 0 ? array( $user ) : array() ),
					'context' => array( 'user' => Helpers::user( $user ) ),
					'url'     => \home_url( '/' ),
				) );
				$event->extra( 'contact_name', \trim( ( isset( $contact->first_name ) ? $contact->first_name : '' ) . ' ' . ( isset( $contact->last_name ) ? $contact->last_name : '' ) ) );
				$event->extra( 'contact_email', isset( $contact->email ) ? (string) $contact->email : '' );
				$event->extra( 'tag_names', \implode( ', ', $names ) );
				return $event;
			},
		);
	}

}

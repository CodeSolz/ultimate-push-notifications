<?php namespace UltimatePushNotifications\automation\triggers;

use UltimatePushNotifications\automation\Event;

/**
 * Form plugins beyond Contact Form 7: WPForms, Gravity Forms, Fluent Forms,
 * Formidable Forms, Ninja Forms and Elementor Pro forms.
 *
 * Each turns a submission into the same event as Contact Form 7 does —
 * every field a merge tag ({field_email} for a field labelled "Email"), a
 * one-line-per-field summary, the form's name — so one rule editor and one
 * set of habits serve all of them. Each trigger shows only while its plugin
 * is active.
 *
 * @package Automation
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class FormsTriggers {

	/**
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			self::define( 'wpforms', 'WPForms', array( 'wpforms_process_complete' => 4 ), function () { return \function_exists( 'wpforms' ); }, array( __CLASS__, 'wpforms_forms' ), array( __CLASS__, 'from_wpforms' ) ),
			self::define( 'gravityforms', 'Gravity Forms', array( 'gform_after_submission' => 2 ), function () { return \class_exists( 'GFForms' ); }, array( __CLASS__, 'gravity_forms' ), array( __CLASS__, 'from_gravity' ) ),
			self::define( 'fluentforms', 'Fluent Forms', array( 'fluentform/submission_inserted' => 3, 'fluentform_submission_inserted' => 3 ), function () { return \defined( 'FLUENTFORM' ) || \function_exists( 'wpFluentForm' ); }, array( __CLASS__, 'fluent_forms' ), array( __CLASS__, 'from_fluent' ) ),
			self::define( 'formidable', 'Formidable Forms', array( 'frm_after_create_entry' => 2 ), function () { return \class_exists( 'FrmEntry' ); }, array( __CLASS__, 'formidable_forms' ), array( __CLASS__, 'from_formidable' ) ),
			self::define( 'ninjaforms', 'Ninja Forms', array( 'ninja_forms_after_submission' => 1 ), function () { return \function_exists( 'Ninja_Forms' ); }, array( __CLASS__, 'ninja_forms' ), array( __CLASS__, 'from_ninja' ) ),
			self::define( 'elementor', 'Elementor Forms', array( 'elementor_pro/forms/new_record' => 2 ), function () { return \defined( 'ELEMENTOR_PRO_VERSION' ); }, null, array( __CLASS__, 'from_elementor' ) ),
		);
	}

	/**
	 * One trigger definition, the shape every form plugin shares.
	 *
	 * @param string        $slug     key prefix
	 * @param string        $group    plugin name
	 * @param array         $hooks
	 * @param callable      $available
	 * @param callable|null $forms    form id => title, for the rule param
	 * @param callable      $extract  hook args → array{form_id:string,title:string,fields:array,url:string}|null
	 * @return array
	 */
	private static function define( $slug, $group, array $hooks, $available, $forms, $extract ) {
		$key = 'elementor' === $slug ? 'elementor.form_submission' : $slug . '.submission';
		return array(
			'key'         => $key,
			'label'       => \__( 'Form submitted', 'ultimate-push-notifications' ),
			'group'       => $group,
			/* translators: %s: form plugin name */
			'description' => \sprintf( \__( 'A %s form is submitted.', 'ultimate-push-notifications' ), $group ),
			'available'   => $available,
			'hooks'       => $hooks,
			'params'      => array(
				'form_id' => array( 'label' => \__( 'Form', 'ultimate-push-notifications' ), 'options' => $forms ? $forms : array() ),
			),
			'people'      => array( 'submitter' => \__( 'The submitter (if logged in)', 'ultimate-push-notifications' ) ),
			'tags'        => array(
				'form_title'   => \__( 'Form name', 'ultimate-push-notifications' ),
				'form_summary' => \__( 'All fields, one per line', 'ultimate-push-notifications' ),
				'field_xxx'    => \__( 'Any field by its label, e.g. {field_email}', 'ultimate-push-notifications' ),
				'form_url'     => \__( 'Page the form was on', 'ultimate-push-notifications' ),
			),
			'defaults'    => array(
				'audience' => 'roles',
				'roles'    => array( 'administrator' ),
				'title'    => \__( '{form_title}: new submission', 'ultimate-push-notifications' ),
				'body'     => '{form_summary}',
				'url'      => '{form_url}',
			),
			'build'       => function ( $args ) use ( $key, $extract ) {
				$found = \call_user_func( $extract, (array) $args );
				return \is_array( $found ) ? self::event( $key, $found ) : null;
			},
		);
	}

	/**
	 * The event every form plugin's submission becomes.
	 *
	 * @param string $key
	 * @param array  $found form_id, title, fields (label => value), url
	 * @return Event
	 */
	public static function event( $key, array $found ) {
		$actor   = Helpers::actor();
		$form_id = isset( $found['form_id'] ) ? (string) $found['form_id'] : '';
		$fields  = isset( $found['fields'] ) && \is_array( $found['fields'] ) ? $found['fields'] : array();
		$url     = isset( $found['url'] ) && \preg_match( '#^https?://#i', (string) $found['url'] ) ? (string) $found['url'] : \home_url( '/' );

		// The plugin's own entry id makes the occurrence: a plugin firing both its new and its legacy hook still notifies once.
		$occurrence = ! empty( $found['entry'] ) ? 'e' . (string) $found['entry'] : \md5( \serialize( $fields ) . \microtime( true ) );

		$event = new Event( $key, array(
			'key'     => $key . ':' . $form_id . ':' . $occurrence,
			'actor'   => $actor,
			'params'  => array( 'form_id' => $form_id ),
			'people'  => array( 'submitter' => $actor > 0 ? array( $actor ) : array() ),
			'context' => array( 'user' => Helpers::user( $actor ) ),
			'url'     => $url,
		) );

		$lines = array();
		foreach ( $fields as $label => $value ) {
			$flat = ContactForm7Triggers::flatten( $value );
			if ( '' === (string) $label ) {
				continue;
			}
			$event->extra( ContactForm7Triggers::tag_for( $label ), $flat );
			if ( '' !== $flat ) {
				$lines[] = $label . ': ' . $flat;
			}
		}
		$event->extra( 'form_title', isset( $found['title'] ) ? (string) $found['title'] : '' );
		$event->extra( 'form_summary', \implode( "\n", $lines ) );
		$event->extra( 'form_url', $url );
		return $event;
	}

	/**
	 * The page a submission came from, as the browser said.
	 *
	 * @return string
	 */
	private static function referer() {
		return isset( $_SERVER['HTTP_REFERER'] ) ? \esc_url_raw( \wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
	}

	/* ---- WPForms: wpforms_process_complete( $fields, $entry, $form_data, $entry_id ) ---- */

	/**
	 * @param array $args
	 * @return array|null
	 */
	public static function from_wpforms( array $args ) {
		$fields    = isset( $args[0] ) && \is_array( $args[0] ) ? $args[0] : array();
		$form_data = isset( $args[2] ) && \is_array( $args[2] ) ? $args[2] : array();
		if ( empty( $form_data['id'] ) ) {
			return null;
		}
		$out = array();
		foreach ( $fields as $f ) {
			if ( \is_array( $f ) && isset( $f['name'] ) ) {
				$out[ (string) $f['name'] ] = isset( $f['value'] ) ? $f['value'] : '';
			}
		}
		return array(
			'entry'   => isset( $args[3] ) ? (int) $args[3] : 0,
			'form_id' => (string) $form_data['id'],
			'title'   => isset( $form_data['settings']['form_title'] ) ? (string) $form_data['settings']['form_title'] : '',
			'fields'  => $out,
			'url'     => self::referer(),
		);
	}

	/**
	 * @return array
	 */
	public static function wpforms_forms() {
		$out = array();
		if ( \function_exists( 'wpforms' ) && isset( \wpforms()->form ) && \is_callable( array( \wpforms()->form, 'get' ) ) ) {
			foreach ( (array) \wpforms()->form->get( '', array( 'posts_per_page' => 100 ) ) as $p ) {
				if ( \is_object( $p ) && isset( $p->ID ) ) {
					$out[ (string) $p->ID ] = (string) $p->post_title;
				}
			}
		}
		return $out;
	}

	/* ---- Gravity Forms: gform_after_submission( $entry, $form ) ---- */

	/**
	 * @param array $args
	 * @return array|null
	 */
	public static function from_gravity( array $args ) {
		$entry = isset( $args[0] ) && \is_array( $args[0] ) ? $args[0] : array();
		$form  = isset( $args[1] ) && \is_array( $args[1] ) ? $args[1] : array();
		if ( empty( $form['id'] ) ) {
			return null;
		}
		$out = array();
		foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $field ) {
			$field = (object) $field;
			if ( ! isset( $field->id, $field->label ) || '' === (string) $field->label ) {
				continue;
			}
			if ( ! empty( $field->inputs ) && \is_array( $field->inputs ) ) {
				// Name, address, checkboxes: one entry key per sub-input.
				$parts = array();
				foreach ( $field->inputs as $input ) {
					$input = (array) $input;
					$k     = isset( $input['id'] ) ? (string) $input['id'] : '';
					if ( '' !== $k && isset( $entry[ $k ] ) && '' !== (string) $entry[ $k ] ) {
						$parts[] = (string) $entry[ $k ];
					}
				}
				$out[ (string) $field->label ] = \implode( ' ', $parts );
			} else {
				$k                             = (string) $field->id;
				$out[ (string) $field->label ] = isset( $entry[ $k ] ) ? $entry[ $k ] : '';
			}
		}
		return array(
			'entry'   => isset( $entry['id'] ) ? (int) $entry['id'] : 0,
			'form_id' => (string) $form['id'],
			'title'   => isset( $form['title'] ) ? (string) $form['title'] : '',
			'fields'  => $out,
			'url'     => isset( $entry['source_url'] ) ? (string) $entry['source_url'] : self::referer(),
		);
	}

	/**
	 * @return array
	 */
	public static function gravity_forms() {
		$out = array();
		if ( \class_exists( 'GFAPI' ) && \is_callable( array( 'GFAPI', 'get_forms' ) ) ) {
			foreach ( (array) \GFAPI::get_forms() as $f ) {
				if ( isset( $f['id'] ) ) {
					$out[ (string) $f['id'] ] = isset( $f['title'] ) ? (string) $f['title'] : (string) $f['id'];
				}
			}
		}
		return $out;
	}

	/* ---- Fluent Forms: fluentform/submission_inserted( $entry_id, $form_data, $form ) ---- */

	/**
	 * @param array $args
	 * @return array|null
	 */
	public static function from_fluent( array $args ) {
		$data = isset( $args[1] ) && \is_array( $args[1] ) ? $args[1] : array();
		$form = isset( $args[2] ) ? (object) $args[2] : null;
		if ( ! $form || empty( $form->id ) ) {
			return null;
		}
		$out = array();
		foreach ( $data as $name => $value ) {
			if ( 0 === \strpos( (string) $name, '_' ) ) {
				continue; // nonce, referer and other internals
			}
			$out[ (string) $name ] = $value;
		}
		return array(
			'entry'   => isset( $args[0] ) ? (int) $args[0] : 0,
			'form_id' => (string) $form->id,
			'title'   => isset( $form->title ) ? (string) $form->title : '',
			'fields'  => $out,
			'url'     => isset( $data['_wp_http_referer'] ) ? \home_url( (string) $data['_wp_http_referer'] ) : self::referer(),
		);
	}

	/**
	 * @return array
	 */
	public static function fluent_forms() {
		global $wpdb;
		if ( ! ( \defined( 'FLUENTFORM' ) || \function_exists( 'wpFluentForm' ) ) || ! isset( $wpdb ) ) {
			return array();
		}
		$table = $wpdb->prefix . 'fluentform_forms';
		$rows  = $wpdb->get_results( "SELECT id, title FROM `{$table}` ORDER BY title ASC LIMIT 100" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out   = array();
		foreach ( \is_array( $rows ) ? $rows : array() as $r ) {
			$out[ (string) $r->id ] = (string) $r->title;
		}
		return $out;
	}

	/* ---- Formidable: frm_after_create_entry( $entry_id, $form_id ) ---- */

	/**
	 * @param array $args
	 * @return array|null
	 */
	public static function from_formidable( array $args ) {
		$entry_id = isset( $args[0] ) ? (int) $args[0] : 0;
		$form_id  = isset( $args[1] ) ? (int) $args[1] : 0;
		if ( $entry_id <= 0 || ! \class_exists( 'FrmEntry' ) ) {
			return null;
		}
		$entry = \FrmEntry::getOne( $entry_id, true );
		$metas = $entry && isset( $entry->metas ) ? (array) $entry->metas : array();
		$names = array();
		if ( \class_exists( 'FrmField' ) ) {
			foreach ( (array) \FrmField::get_all_for_form( $form_id ) as $f ) {
				if ( isset( $f->id, $f->name ) ) {
					$names[ (int) $f->id ] = (string) $f->name;
				}
			}
		}
		$out = array();
		foreach ( $metas as $field_id => $value ) {
			$out[ isset( $names[ (int) $field_id ] ) ? $names[ (int) $field_id ] : 'field ' . (int) $field_id ] = $value;
		}
		$form = \class_exists( 'FrmForm' ) ? \FrmForm::getOne( $form_id ) : null;
		return array(
			'entry'   => $entry_id,
			'form_id' => (string) $form_id,
			'title'   => $form && isset( $form->name ) ? (string) $form->name : '',
			'fields'  => $out,
			'url'     => self::referer(),
		);
	}

	/**
	 * @return array
	 */
	public static function formidable_forms() {
		$out = array();
		if ( \class_exists( 'FrmForm' ) && \is_callable( array( 'FrmForm', 'getAll' ) ) ) {
			foreach ( (array) \FrmForm::getAll( array( 'is_template' => 0, 'status' => 'published' ) ) as $f ) {
				if ( isset( $f->id ) ) {
					$out[ (string) $f->id ] = isset( $f->name ) ? (string) $f->name : (string) $f->id;
				}
			}
		}
		return $out;
	}

	/* ---- Ninja Forms: ninja_forms_after_submission( $form_data ) ---- */

	/**
	 * @param array $args
	 * @return array|null
	 */
	public static function from_ninja( array $args ) {
		$data = isset( $args[0] ) && \is_array( $args[0] ) ? $args[0] : array();
		if ( empty( $data['form_id'] ) ) {
			return null;
		}
		$out = array();
		foreach ( isset( $data['fields'] ) ? (array) $data['fields'] : array() as $f ) {
			$f = (array) $f;
			if ( isset( $f['type'] ) && \in_array( $f['type'], array( 'submit', 'html', 'hr' ), true ) ) {
				continue;
			}
			$label = isset( $f['label'] ) && '' !== (string) $f['label'] ? (string) $f['label'] : ( isset( $f['key'] ) ? (string) $f['key'] : '' );
			if ( '' !== $label ) {
				$out[ $label ] = isset( $f['value'] ) ? $f['value'] : '';
			}
		}
		return array(
			'form_id' => (string) $data['form_id'],
			'title'   => isset( $data['settings']['title'] ) ? (string) $data['settings']['title'] : '',
			'fields'  => $out,
			'url'     => self::referer(),
		);
	}

	/**
	 * @return array
	 */
	public static function ninja_forms() {
		$out = array();
		if ( \function_exists( 'Ninja_Forms' ) ) {
			$nf = \Ninja_Forms();
			if ( \is_callable( array( $nf, 'form' ) ) ) {
				foreach ( (array) $nf->form()->get_forms() as $f ) {
					if ( \is_object( $f ) && \is_callable( array( $f, 'get_id' ) ) ) {
						$out[ (string) $f->get_id() ] = (string) $f->get_setting( 'title' );
					}
				}
			}
		}
		return $out;
	}

	/* ---- Elementor Pro: elementor_pro/forms/new_record( $record, $handler ) ---- */

	/**
	 * @param array $args
	 * @return array|null
	 */
	public static function from_elementor( array $args ) {
		$record = isset( $args[0] ) ? $args[0] : null;
		if ( ! \is_object( $record ) || ! \is_callable( array( $record, 'get' ) ) ) {
			return null;
		}
		$out = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$f     = (array) $f;
			$label = isset( $f['title'] ) && '' !== (string) $f['title'] ? (string) $f['title'] : (string) $id;
			$out[ $label ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		$settings = \is_callable( array( $record, 'get_form_settings' ) ) ? $record : null;
		$meta     = (array) $record->get( 'meta' );
		return array(
			'form_id' => $settings ? (string) $settings->get_form_settings( 'id' ) : '',
			'title'   => $settings ? (string) $settings->get_form_settings( 'form_name' ) : '',
			'fields'  => $out,
			'url'     => isset( $meta['page_url']['value'] ) ? (string) $meta['page_url']['value'] : self::referer(),
		);
	}

}

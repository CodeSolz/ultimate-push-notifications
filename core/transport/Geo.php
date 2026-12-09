<?php namespace UltimatePushNotifications\transport;

/**
 * The visitor's country, from what the host or CDN already says.
 *
 * Cloudflare, Amazon CloudFront, Google App Engine, Vercel, Fastly setups
 * and many hosts add the country of the request as a header. No database is
 * bundled and nothing is looked up elsewhere: without such a header the
 * country is simply unknown.
 *
 * @package Transport
 * @since 1.7.0
 */

if ( ! defined( 'CS_UPN_VERSION' ) ) {
	exit;
}

class Geo {

	/** Server variables that carry a two-letter country, most common first. */
	const HEADERS = array(
		'HTTP_CF_IPCOUNTRY',                // Cloudflare
		'HTTP_CLOUDFRONT_VIEWER_COUNTRY',   // Amazon CloudFront
		'HTTP_X_APPENGINE_COUNTRY',         // Google App Engine / Cloud Run
		'HTTP_X_VERCEL_IP_COUNTRY',         // Vercel
		'HTTP_X_COUNTRY_CODE',              // Fastly / custom
		'HTTP_X_GEO_COUNTRY',
		'GEOIP_COUNTRY_CODE',               // Apache / nginx GeoIP module
		'HTTP_GEOIP_COUNTRY_CODE',
	);

	/** Placeholder codes some CDNs send for "unknown" or "Tor". */
	const UNKNOWN = array( 'XX', 'T1', 'ZZ', 'A1', 'A2', 'O1' );

	/**
	 * @return void
	 */
	public static function boot() {
		\add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * GET /wp-json/upn/v1/country — the asking browser's country. Pages are
	 * cached, so the prompt asks here instead of reading it from the page;
	 * never cached itself, since every visitor gets their own answer.
	 *
	 * @return void
	 */
	public static function routes() {
		\register_rest_route( 'upn/v1', '/country', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'endpoint' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * @return array|\WP_REST_Response
	 */
	public static function endpoint() {
		$data = array( 'country' => self::country() );
		if ( \class_exists( '\WP_REST_Response' ) ) {
			$r = new \WP_REST_Response( $data );
			$r->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$r->header( 'Vary', '*' );
			return $r;
		}
		return $data;
	}

	/**
	 * A list of country codes from a form or a setting: upper case, two letters, no repeats.
	 *
	 * @param string|array $raw
	 * @return string[]
	 */
	public static function codes( $raw ) {
		$parts = \is_array( $raw ) ? $raw : \preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $parts as $c ) {
			$c = \strtoupper( \trim( (string) $c ) );
			if ( \preg_match( '/^[A-Z]{2}$/', $c ) && ! \in_array( $c, $out, true ) ) {
				$out[] = $c;
			}
		}
		return \array_slice( $out, 0, 250 );
	}

	/**
	 * @param array|null $server defaults to $_SERVER
	 * @return string ISO 3166-1 alpha-2, upper case, or '' when unknown
	 */
	public static function country( $server = null ) {
		$server  = \is_array( $server ) ? $server : $_SERVER; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated below
		$country = '';
		foreach ( self::HEADERS as $key ) {
			if ( ! empty( $server[ $key ] ) ) {
				$country = \strtoupper( \substr( \trim( (string) $server[ $key ] ), 0, 2 ) );
				break;
			}
		}
		/**
		 * The visitor's country, for a host that says it some other way.
		 *
		 * @param string $country two letters, or ''
		 */
		$country = \strtoupper( (string) \apply_filters( 'upn_visitor_country', $country ) );
		return \preg_match( '/^[A-Z]{2}$/', $country ) && ! \in_array( $country, self::UNKNOWN, true ) ? $country : '';
	}

}

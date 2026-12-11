<?php
/**
 * Storefront lookup endpoint: GET /wp-json/geoto-pc/v1/address.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Proxies lookups from the checkout to Geoto. The API key stays on the server;
 * a per-visitor rate limit stops anyone from draining the shop's credits.
 */
class Geoto_PC_Rest {

	const NAMESPACE_V1 = 'geoto-pc/v1';

	/** Lookups allowed per visitor per window. */
	const RATE_LIMIT = 60;

	/** Rate limit window in seconds. */
	const RATE_WINDOW = 600;

	/**
	 * Register the route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/address',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'lookup' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'postcode'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'huisnummer' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'toevoeging' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Handle a lookup.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function lookup( WP_REST_Request $request ) {
		if ( ! Geoto_PC_Settings::active() ) {
			return self::respond( array( 'status' => Geoto_PC_Api::UNAVAILABLE ), 503 );
		}

		$postcode   = Geoto_PC_Api::normalise_postcode( $request->get_param( 'postcode' ) );
		$huisnummer = (string) $request->get_param( 'huisnummer' );
		$toevoeging = trim( (string) $request->get_param( 'toevoeging' ) );

		if ( ! Geoto_PC_Api::is_valid_postcode( $postcode ) || ! Geoto_PC_Address::is_valid_number( $huisnummer ) || strlen( $toevoeging ) > 10 ) {
			return self::respond( array( 'status' => 'invalid' ), 422 );
		}

		if ( self::rate_limited() ) {
			return self::respond( array( 'status' => Geoto_PC_Api::UNAVAILABLE ), 429 );
		}

		$result = Geoto_PC_Settings::api()->lookup( $postcode, (int) $huisnummer, '' === $toevoeging ? null : $toevoeging );

		if ( Geoto_PC_Api::FOUND === $result['status'] ) {
			$address = $result['address'];

			return self::respond(
				array(
					'status'  => Geoto_PC_Api::FOUND,
					'address' => array(
						'address_1'  => Geoto_PC_Address::street_line( $address ),
						'city'       => isset( $address['woonplaats'] ) ? (string) $address['woonplaats'] : '',
						'postcode'   => isset( $address['postcode'] ) ? substr( $address['postcode'], 0, 4 ) . ' ' . substr( $address['postcode'], 4 ) : $postcode,
						'straat'     => isset( $address['straat'] ) ? (string) $address['straat'] : '',
						'huisnummer' => isset( $address['huisnummer'] ) ? (int) $address['huisnummer'] : (int) $huisnummer,
						'toevoeging' => isset( $address['toevoeging'] ) ? $address['toevoeging'] : null,
					),
				)
			);
		}

		if ( Geoto_PC_Api::NOT_FOUND === $result['status'] ) {
			return self::respond( array( 'status' => Geoto_PC_Api::NOT_FOUND ) );
		}

		// Never tell the visitor why (credits, key): the checkout just falls back to manual entry.
		return self::respond( array( 'status' => Geoto_PC_Api::UNAVAILABLE ) );
	}

	/**
	 * Count this request against the visitor's budget.
	 *
	 * @return bool True when the visitor is over the limit.
	 */
	private static function rate_limited() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'geoto_pc_rl_' . md5( $ip . '|' . (int) floor( time() / self::RATE_WINDOW ) );

		/**
		 * Filters how many lookups one visitor may do per 10 minutes.
		 *
		 * @param int $limit Default 60.
		 */
		$limit = (int) apply_filters( 'geoto_pc_rate_limit', self::RATE_LIMIT );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return true;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return false;
	}

	/**
	 * JSON response that proxies and browsers will not cache.
	 *
	 * @param array<string, mixed> $data   Body.
	 * @param int                  $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function respond( array $data, $status = 200 ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}

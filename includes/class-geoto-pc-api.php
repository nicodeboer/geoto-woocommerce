<?php
/**
 * Minimal Geoto API client: address lookup with caching.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the Geoto API from the shop's server, so the API key never reaches the browser.
 */
class Geoto_PC_Api {

	const BASE_URL = 'https://geoto.nl/api/v1';

	/** Lookup outcome: the address exists. */
	const FOUND = 'found';

	/** Lookup outcome: the address does not exist in the BAG. */
	const NOT_FOUND = 'not_found';

	/** Lookup outcome: Geoto could not answer (no key, credits, rate limit, network). */
	const UNAVAILABLE = 'unavailable';

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Whether lookups count against the visitor and shop limits.
	 *
	 * @var bool
	 */
	private $rate_limited;

	/**
	 * Constructor.
	 *
	 * @param string $key          Geoto API key.
	 * @param bool   $rate_limited Count lookups against the limits (off only for the shop manager's key check).
	 */
	public function __construct( $key, $rate_limited = true ) {
		$this->key          = (string) $key;
		$this->rate_limited = (bool) $rate_limited;
	}

	/**
	 * Normalise a Dutch postcode: "1012 nx" becomes "1012NX".
	 *
	 * @param string $postcode Postcode as typed.
	 * @return string
	 */
	public static function normalise_postcode( $postcode ) {
		return strtoupper( (string) preg_replace( '/\s+/', '', (string) $postcode ) );
	}

	/**
	 * Whether a value looks like a Dutch postcode (1234AB).
	 *
	 * @param string $postcode Postcode, normalised or not.
	 * @return bool
	 */
	public static function is_valid_postcode( $postcode ) {
		return (bool) preg_match( '/^[1-9][0-9]{3}[A-Z]{2}$/', self::normalise_postcode( $postcode ) );
	}

	/**
	 * Look up an address.
	 *
	 * @param string      $postcode   Postcode.
	 * @param int         $huisnummer House number.
	 * @param string|null $toevoeging House number addition (letter or suffix).
	 * @return array{status: string, address?: array<string, mixed>, error?: string}
	 */
	public function lookup( $postcode, $huisnummer, $toevoeging = null ) {
		$postcode   = self::normalise_postcode( $postcode );
		$huisnummer = (int) $huisnummer;
		$toevoeging = null === $toevoeging ? '' : trim( (string) $toevoeging );

		if ( '' === $this->key ) {
			return array(
				'status' => self::UNAVAILABLE,
				'error'  => 'missing_api_key',
			);
		}

		$cache_key = 'geoto_pc_' . md5( strtolower( $postcode . '|' . $huisnummer . '|' . $toevoeging ) . '|' . substr( hash( 'sha256', $this->key ), 0, 12 ) );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( $this->rate_limited && ! Geoto_PC_Rate_Limiter::allow() ) {
			return array(
				'status' => self::UNAVAILABLE,
				'error'  => 'rate_limited',
			);
		}

		$query = array(
			'postcode'   => $postcode,
			'huisnummer' => $huisnummer,
		);

		if ( '' !== $toevoeging ) {
			$query['toevoeging'] = $toevoeging;
		}

		/**
		 * Filters the Geoto API base URL (for testing against a sandbox or proxy).
		 *
		 * @param string $base_url Base URL without trailing slash.
		 */
		$base_url = untrailingslashit( (string) apply_filters( 'geoto_pc_api_base_url', self::BASE_URL ) );

		$response = wp_remote_get(
			add_query_arg( $query, $base_url . '/address' ),
			array(
				'timeout'    => 5,
				'user-agent' => 'geoto-woocommerce/' . GEOTO_PC_VERSION . '; ' . home_url(),
				'headers'    => array(
					'Authorization' => 'Bearer ' . $this->key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status' => self::UNAVAILABLE,
				'error'  => 'network_error',
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 === $code && isset( $body['data'] ) && is_array( $body['data'] ) ) {
			$result = array(
				'status'  => self::FOUND,
				'address' => $body['data'],
			);
			// The BAG changes monthly; a day keeps results fresh and saves credits on repeat lookups.
			set_transient( $cache_key, $result, (int) apply_filters( 'geoto_pc_cache_ttl', DAY_IN_SECONDS ) );

			return $result;
		}

		if ( 404 === $code ) {
			$result = array( 'status' => self::NOT_FOUND );
			set_transient( $cache_key, $result, HOUR_IN_SECONDS );

			return $result;
		}

		return array(
			'status' => self::UNAVAILABLE,
			'error'  => is_array( $body ) && isset( $body['error'] ) ? (string) $body['error'] : 'http_' . $code,
		);
	}
}

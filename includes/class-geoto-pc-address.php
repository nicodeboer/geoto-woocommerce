<?php
/**
 * Shared address logic for both checkouts.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formats Dutch addresses and validates them against Geoto.
 */
class Geoto_PC_Address {

	/**
	 * House number with addition as written in the Netherlands: 12, 12A, 12-2, 12-bis.
	 *
	 * @param int|string  $huisnummer House number.
	 * @param string|null $toevoeging Addition.
	 * @return string
	 */
	public static function number( $huisnummer, $toevoeging = null ) {
		$toevoeging = null === $toevoeging ? '' : trim( (string) $toevoeging );

		if ( '' === $toevoeging ) {
			return (string) (int) $huisnummer;
		}

		// A house letter is written straight after the number (12A); other additions get a hyphen (12-2, 12-bis).
		if ( 1 === strlen( $toevoeging ) && ctype_alpha( $toevoeging ) ) {
			return (int) $huisnummer . strtoupper( $toevoeging );
		}

		return (int) $huisnummer . '-' . $toevoeging;
	}

	/**
	 * Street line for address_1: "Kalverstraat 12A".
	 *
	 * @param array<string, mixed> $address Geoto address object.
	 * @return string
	 */
	public static function street_line( array $address ) {
		return trim( ( isset( $address['straat'] ) ? $address['straat'] : '' ) . ' ' . self::number( isset( $address['huisnummer'] ) ? $address['huisnummer'] : 0, isset( $address['toevoeging'] ) ? $address['toevoeging'] : null ) );
	}

	/**
	 * Whether a value is a usable house number.
	 *
	 * @param mixed $value Raw input.
	 * @return bool
	 */
	public static function is_valid_number( $value ) {
		return is_scalar( $value ) && (bool) preg_match( '/^\s*[1-9][0-9]{0,4}\s*$/', (string) $value );
	}

	/**
	 * Check a Dutch address. Returns the Geoto address when found, a WP_Error when the
	 * address does not exist, and null when nothing can be said (other country, check
	 * disabled, incomplete input, or Geoto unavailable: the order is never blocked then).
	 *
	 * @param string $country    Country code.
	 * @param string $postcode   Postcode.
	 * @param mixed  $huisnummer House number.
	 * @param mixed  $toevoeging Addition.
	 * @param string $label      "billing" or "shipping", for the error message.
	 * @return array<string, mixed>|WP_Error|null
	 */
	public static function check( $country, $postcode, $huisnummer, $toevoeging, $label ) {
		if ( 'NL' !== $country || ! Geoto_PC_Settings::active() ) {
			return null;
		}

		if ( ! Geoto_PC_Api::is_valid_postcode( $postcode ) || ! self::is_valid_number( $huisnummer ) ) {
			return null;
		}

		$result = Geoto_PC_Settings::api()->lookup( $postcode, (int) $huisnummer, is_scalar( $toevoeging ) ? (string) $toevoeging : null );

		if ( Geoto_PC_Api::FOUND === $result['status'] ) {
			return $result['address'];
		}

		if ( Geoto_PC_Api::NOT_FOUND === $result['status'] && 'yes' === Geoto_PC_Settings::get( 'block_invalid' ) ) {
			return new WP_Error(
				'geoto_address_not_found',
				'shipping' === $label
					? __( 'The shipping address does not exist. Please check the postcode, house number and addition.', 'geoto-postcode-check-for-woocommerce' )
					: __( 'The billing address does not exist. Please check the postcode, house number and addition.', 'geoto-postcode-check-for-woocommerce' )
			);
		}

		return null;
	}
}

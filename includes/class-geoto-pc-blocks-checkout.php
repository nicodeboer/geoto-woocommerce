<?php
/**
 * Cart & Checkout blocks.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers house number fields with the Additional Checkout Fields API (shown and
 * required only for the Netherlands), fills street and city in the browser and checks
 * the address again when the order is placed.
 */
class Geoto_PC_Blocks_Checkout {

	const NUMBER = 'geoto/house-number';
	const SUFFIX = 'geoto/house-number-suffix';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'woocommerce_init', array( __CLASS__, 'register_fields' ) );
		add_action( 'woocommerce_blocks_validate_location_address_fields', array( __CLASS__, 'validate' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'apply_lookup' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * JSON-schema rule: "the address being edited is in the Netherlands" (or the opposite).
	 *
	 * @param bool $is_nl True for NL, false for any other country.
	 * @return array<string, mixed>
	 */
	private static function country_rule( $is_nl ) {
		$country = $is_nl ? array( 'const' => 'NL' ) : array( 'not' => array( 'const' => 'NL' ) );

		return array(
			'type'       => 'object',
			'properties' => array(
				'customer' => array(
					'properties' => array(
						'address' => array(
							'properties' => array(
								'country' => $country,
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Register the fields.
	 */
	public static function register_fields() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! Geoto_PC_Settings::active() ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => self::NUMBER,
				'label'             => __( 'House number', 'geoto-postcode-check-for-woocommerce' ),
				'location'          => 'address',
				'type'              => 'text',
				'required'          => self::country_rule( true ),
				'hidden'            => self::country_rule( false ),
				'attributes'        => array(
					'autocomplete' => 'off',
					'inputmode'    => 'numeric',
					'maxLength'    => 5,
				),
				'sanitize_callback' => static function ( $value ) {
					return trim( (string) $value );
				},
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => self::SUFFIX,
				'label'             => __( 'Addition', 'geoto-postcode-check-for-woocommerce' ),
				'location'          => 'address',
				'type'              => 'text',
				'required'          => false,
				'hidden'            => self::country_rule( false ),
				'attributes'        => array(
					'autocomplete' => 'off',
					'maxLength'    => 10,
				),
				'sanitize_callback' => static function ( $value ) {
					return trim( (string) $value );
				},
			)
		);
	}

	/**
	 * Server-side check of the address (runs on every address update and on place order).
	 *
	 * @param WP_Error             $errors Errors to add to.
	 * @param array<string, mixed> $fields Address field values.
	 * @param string               $group  billing or shipping.
	 */
	public static function validate( $errors, $fields, $group ) {
		if ( ! isset( $fields['country'], $fields['postcode'], $fields[ self::NUMBER ] ) ) {
			return;
		}

		if ( '' !== (string) $fields[ self::NUMBER ] && 'NL' === $fields['country'] && ! Geoto_PC_Address::is_valid_number( $fields[ self::NUMBER ] ) ) {
			$errors->add( 'geoto_invalid_house_number', __( 'Please enter a valid house number.', 'geoto-postcode-check-for-woocommerce' ) );

			return;
		}

		$result = Geoto_PC_Address::check(
			(string) $fields['country'],
			(string) $fields['postcode'],
			$fields[ self::NUMBER ],
			isset( $fields[ self::SUFFIX ] ) ? $fields[ self::SUFFIX ] : '',
			$group
		);

		if ( is_wp_error( $result ) ) {
			$errors->add( $result->get_error_code(), $result->get_error_message() );
		}
	}

	/**
	 * Store the official BAG spelling of street, city and postcode on the order.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Checkout request.
	 */
	public static function apply_lookup( $order, $request ) {
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$address = $request[ $type . '_address' ];

			if ( ! is_array( $address ) || ! isset( $address['country'], $address['postcode'], $address[ self::NUMBER ] ) ) {
				continue;
			}

			$result = Geoto_PC_Address::check(
				(string) $address['country'],
				(string) $address['postcode'],
				$address[ self::NUMBER ],
				isset( $address[ self::SUFFIX ] ) ? $address[ self::SUFFIX ] : '',
				$type
			);

			if ( ! is_array( $result ) ) {
				continue;
			}

			$order->{"set_{$type}_address_1"}( Geoto_PC_Address::street_line( $result ) );
			$order->{"set_{$type}_city"}( (string) $result['woonplaats'] );
			$order->{"set_{$type}_postcode"}( substr( $result['postcode'], 0, 4 ) . ' ' . substr( $result['postcode'], 4 ) );
		}
	}

	/**
	 * Load the lookup script on block checkout pages.
	 */
	public static function enqueue() {
		if ( ! Geoto_PC_Settings::active() || ! function_exists( 'is_checkout' ) || ! is_checkout() || ! has_block( 'woocommerce/checkout' ) ) {
			return;
		}

		wp_enqueue_style( 'geoto-pc', GEOTO_PC_URL . 'assets/css/checkout.css', array(), GEOTO_PC_VERSION );
		wp_enqueue_script( 'geoto-pc-blocks', GEOTO_PC_URL . 'assets/js/blocks-checkout.js', array( 'wp-data', 'wp-api-fetch', 'wc-blocks-checkout' ), GEOTO_PC_VERSION, true );
		wp_localize_script( 'geoto-pc-blocks', 'geotoPostcodeCheck', Geoto_PC_Plugin::script_data() );
	}
}

<?php
/**
 * Classic (shortcode) checkout and My Account address forms.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds house number fields for Dutch addresses, fills street and city from Geoto in the
 * browser, and checks the address again on the server when the order is placed.
 */
class Geoto_PC_Classic_Checkout {

	const NUMBER = 'geoto_house_number';
	const SUFFIX = 'geoto_house_number_suffix';

	/**
	 * Errors found while reading the posted checkout data, reported during validation.
	 *
	 * @var array<string, WP_Error>
	 */
	private static $errors = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'default_fields' ) );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'country_locale' ) );
		add_filter( 'woocommerce_country_locale_field_selectors', array( __CLASS__, 'field_selectors' ) );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'prefill' ), 10, 2 );
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'apply_lookup' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * The two fields, hidden unless the country locale shows them.
	 *
	 * @param array<string, array<string, mixed>> $fields Default address fields.
	 * @return array<string, array<string, mixed>>
	 */
	public static function default_fields( $fields ) {
		$fields[ self::NUMBER ] = array(
			'label'        => __( 'House number', 'geoto-postcode-check-for-woocommerce' ),
			'type'         => 'text',
			'required'     => false,
			'hidden'       => true,
			'class'        => array( 'form-row-first', 'geoto-pc-field' ),
			'priority'     => 46,
			'custom_attributes' => array( 'inputmode' => 'numeric' ),
		);

		$fields[ self::SUFFIX ] = array(
			'label'        => __( 'Addition', 'geoto-postcode-check-for-woocommerce' ),
			'type'         => 'text',
			'required'     => false,
			'hidden'       => true,
			'class'        => array( 'form-row-last', 'geoto-pc-field' ),
			'priority'     => 47,
		);

		return $fields;
	}

	/**
	 * Show the fields for the Netherlands and put postcode + house number first.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $locale Country locales.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function country_locale( $locale ) {
		if ( ! Geoto_PC_Settings::active() ) {
			return $locale;
		}

		$nl = isset( $locale['NL'] ) ? $locale['NL'] : array();

		// Postcode, house number and addition come first, then the street they fill in. The same
		// priorities work for the classic form (country 40, address_1 50) and the blocks (company 30,
		// address_1 40), which read the priority from this locale as their field index.
		$nl_fields = array(
			'postcode'                        => array(
				'priority' => 41,
				'class'    => array( 'form-row-wide' ),
			),
			Geoto_PC_Blocks_Checkout::NUMBER => array( 'priority' => 42 ),
			Geoto_PC_Blocks_Checkout::SUFFIX => array( 'priority' => 43 ),
			'address_1'                       => array( 'priority' => 44 ),
		);

		// The Store API (block checkout) validates every required locale field against the order, so the
		// classic fields must only be switched on outside it; the blocks have their own fields.
		if ( ! WC()->is_store_api_request() ) {
			$nl_fields[ self::NUMBER ] = array(
				'hidden'   => false,
				'required' => true,
				'priority' => 42,
			);
			$nl_fields[ self::SUFFIX ] = array(
				'hidden'   => false,
				'required' => false,
				'priority' => 43,
			);
		}

		$locale['NL'] = array_replace_recursive( $nl, $nl_fields );

		return $locale;
	}

	/**
	 * Let WooCommerce's address-i18n script show and hide the fields when the country changes.
	 *
	 * @param array<string, string> $selectors Field selectors.
	 * @return array<string, string>
	 */
	public static function field_selectors( $selectors ) {
		$selectors[ self::NUMBER ] = '#billing_' . self::NUMBER . '_field, #shipping_' . self::NUMBER . '_field';
		$selectors[ self::SUFFIX ] = '#billing_' . self::SUFFIX . '_field, #shipping_' . self::SUFFIX . '_field';

		return $selectors;
	}

	/**
	 * Returning customers have a saved street line but no house number yet: take it from there.
	 *
	 * @param mixed  $value Current value.
	 * @param string $input Field name.
	 * @return mixed
	 */
	public static function prefill( $value, $input ) {
		if ( null !== $value || ! preg_match( '/^(billing|shipping)_(' . self::NUMBER . '|' . self::SUFFIX . ')$/', $input, $m ) ) {
			return $value;
		}

		$customer = WC()->customer;

		if ( ! $customer ) {
			return $value;
		}

		$getter = 'get_' . $m[1] . '_address_1';
		$parts  = self::split_street_line( (string) $customer->$getter() );

		if ( null === $parts ) {
			return $value;
		}

		return self::NUMBER === $m[2] ? $parts['number'] : $parts['suffix'];
	}

	/**
	 * "Kalverstraat 12-bis" → number 12, suffix "bis".
	 *
	 * @param string $line Street line.
	 * @return array{number: string, suffix: string}|null
	 */
	public static function split_street_line( $line ) {
		if ( ! preg_match( '/\s([1-9][0-9]{0,4})(?:\s*-?\s*([A-Za-z0-9]{1,6}))?\s*$/', $line, $m ) ) {
			return null;
		}

		return array(
			'number' => $m[1],
			'suffix' => isset( $m[2] ) ? $m[2] : '',
		);
	}

	/**
	 * Overwrite street, city and postcode with the official BAG spelling before the order is created.
	 *
	 * @param array<string, mixed> $data Posted checkout data.
	 * @return array<string, mixed>
	 */
	public static function apply_lookup( $data ) {
		self::$errors = array();

		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( 'shipping' === $type && empty( $data['ship_to_different_address'] ) ) {
				continue;
			}

			$country = isset( $data[ $type . '_country' ] ) ? (string) $data[ $type . '_country' ] : '';

			$result = Geoto_PC_Address::check(
				$country,
				isset( $data[ $type . '_postcode' ] ) ? (string) $data[ $type . '_postcode' ] : '',
				isset( $data[ $type . '_' . self::NUMBER ] ) ? $data[ $type . '_' . self::NUMBER ] : '',
				isset( $data[ $type . '_' . self::SUFFIX ] ) ? $data[ $type . '_' . self::SUFFIX ] : '',
				$type
			);

			if ( is_wp_error( $result ) ) {
				self::$errors[ $type ] = $result;
				continue;
			}

			if ( is_array( $result ) ) {
				$data[ $type . '_address_1' ] = Geoto_PC_Address::street_line( $result );
				$data[ $type . '_city' ]      = (string) $result['woonplaats'];
				$data[ $type . '_postcode' ]  = substr( $result['postcode'], 0, 4 ) . ' ' . substr( $result['postcode'], 4 );
			}
		}

		return $data;
	}

	/**
	 * Report addresses that do not exist.
	 *
	 * @param array<string, mixed> $data   Posted data.
	 * @param WP_Error             $errors Checkout errors.
	 */
	public static function validate( $data, $errors ) {
		foreach ( self::$errors as $type => $error ) {
			$errors->add( $type . '_' . self::NUMBER . '_not_found', $error->get_error_message(), array( 'id' => $type . '_' . self::NUMBER ) );
		}
	}

	/**
	 * Load the lookup script on the checkout and the edit-address page.
	 */
	public static function enqueue() {
		if ( ! Geoto_PC_Settings::active() ) {
			return;
		}

		$is_checkout = function_exists( 'is_checkout' ) && is_checkout() && ! has_block( 'woocommerce/checkout' );
		$is_account  = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' );

		if ( ! $is_checkout && ! $is_account ) {
			return;
		}

		wp_enqueue_style( 'geoto-pc', GEOTO_PC_URL . 'assets/css/checkout.css', array(), GEOTO_PC_VERSION );
		wp_enqueue_script( 'geoto-pc-classic', GEOTO_PC_URL . 'assets/js/classic-checkout.js', array( 'jquery' ), GEOTO_PC_VERSION, true );
		wp_localize_script( 'geoto-pc-classic', 'geotoPostcodeCheck', Geoto_PC_Plugin::script_data() );
	}
}

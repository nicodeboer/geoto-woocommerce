<?php
/**
 * Settings page under WooCommerce > Settings > Integration.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration holding the plugin settings.
 */
class Geoto_PC_Integration extends WC_Integration {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'geoto_postcode_check';
		$this->method_title       = __( 'Geoto Postcode Check', 'geoto-postcode-check-for-woocommerce' );
		$this->method_description = sprintf(
			/* translators: %s: link to geoto.nl */
			__( 'Fill in Dutch street and city from postcode and house number, using the official BAG register. Get a free API key at %s.', 'geoto-postcode-check-for-woocommerce' ),
			'<a href="https://geoto.nl/register" target="_blank" rel="noopener">geoto.nl</a>'
		);

		$this->init_form_fields();
		$this->init_settings();

		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$key_from_config = defined( 'GEOTO_API_KEY' ) && '' !== GEOTO_API_KEY;

		$this->form_fields = array(
			'enabled'       => array(
				'title'   => __( 'Enable', 'geoto-postcode-check-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Look up Dutch addresses at checkout', 'geoto-postcode-check-for-woocommerce' ),
				'default' => 'yes',
			),
			'api_key'       => array(
				'title'       => __( 'API key', 'geoto-postcode-check-for-woocommerce' ),
				'type'        => 'password',
				'description' => $key_from_config
					? __( 'The key is set with the GEOTO_API_KEY constant in wp-config.php and overrides this field.', 'geoto-postcode-check-for-woocommerce' )
					: __( 'Your Geoto API key (starts with geo_live_ or geo_test_). It stays on your server and is never sent to the browser.', 'geoto-postcode-check-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => false,
			),
			'lock_fields'   => array(
				'title'       => __( 'Lock street and city', 'geoto-postcode-check-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Make street and city read-only once the address is found', 'geoto-postcode-check-for-woocommerce' ),
				'description' => __( 'Customers can still unlock them with an "Edit address manually" link.', 'geoto-postcode-check-for-woocommerce' ),
				'default'     => 'no',
			),
			'block_invalid' => array(
				'title'       => __( 'Block unknown addresses', 'geoto-postcode-check-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Refuse orders with a Dutch address that does not exist', 'geoto-postcode-check-for-woocommerce' ),
				'description' => __( 'When Geoto cannot be reached or your credits run out, orders are always accepted.', 'geoto-postcode-check-for-woocommerce' ),
				'default'     => 'yes',
			),
		);
	}

	/**
	 * Check the key against Geoto when it is saved.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();
		$key   = Geoto_PC_Settings::api_key();

		if ( '' === $key ) {
			return $saved;
		}

		// A known address; the sandbox answers any postcode, so this works for test keys too.
		$result = ( new Geoto_PC_Api( $key ) )->lookup( '1012JS', 1 );

		if ( Geoto_PC_Api::UNAVAILABLE === $result['status'] ) {
			WC_Admin_Settings::add_error(
				sprintf(
					/* translators: %s: error code from the Geoto API */
					__( 'Geoto did not accept the request (%s). Check the API key and your credits.', 'geoto-postcode-check-for-woocommerce' ),
					isset( $result['error'] ) ? $result['error'] : 'unknown'
				)
			);
		}

		return $saved;
	}
}

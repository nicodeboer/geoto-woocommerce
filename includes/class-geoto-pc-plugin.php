<?php
/**
 * Bootstrap.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires everything up once WooCommerce is loaded.
 */
class Geoto_PC_Plugin {

	/**
	 * Start the plugin.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-integration.php';

		// Bundled translations; translate.wordpress.org language packs take precedence once available.
		load_plugin_textdomain( 'geoto-postcode-check-for-woocommerce', false, dirname( plugin_basename( GEOTO_PC_FILE ) ) . '/languages' );

		add_filter( 'woocommerce_integrations', array( __CLASS__, 'add_integration' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GEOTO_PC_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'rest_api_init', array( 'Geoto_PC_Rest', 'register_routes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'missing_key_notice' ) );

		Geoto_PC_Classic_Checkout::init();
		Geoto_PC_Blocks_Checkout::init();
	}

	/**
	 * Register the settings page.
	 *
	 * @param string[] $integrations Integration class names.
	 * @return string[]
	 */
	public static function add_integration( $integrations ) {
		$integrations[] = 'Geoto_PC_Integration';

		return $integrations;
	}

	/**
	 * URL of the settings page.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'admin.php?page=wc-settings&tab=integration&section=geoto_postcode_check' );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'geoto-postcode-check-for-woocommerce' ) . '</a>' );

		return $links;
	}

	/**
	 * Remind the shop manager to enter an API key.
	 */
	public static function missing_key_notice() {
		if ( '' !== Geoto_PC_Settings::api_key() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'woocommerce_page_wc-settings' === $screen->id ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Geoto Postcode Check is almost ready: add your free Geoto API key to start filling in Dutch addresses automatically.', 'geoto-postcode-check-for-woocommerce' ),
			esc_url( self::settings_url() ),
			esc_html__( 'Add API key', 'geoto-postcode-check-for-woocommerce' )
		);
	}

	/**
	 * Data for the front-end scripts.
	 *
	 * @return array<string, mixed>
	 */
	public static function script_data() {
		return array(
			'endpoint'   => esc_url_raw( rest_url( Geoto_PC_Rest::NAMESPACE_V1 . '/address' ) ),
			'lockFields' => 'yes' === Geoto_PC_Settings::get( 'lock_fields' ),
			'i18n'       => array(
				'searching'   => __( 'Looking up address…', 'geoto-postcode-check-for-woocommerce' ),
				'notFound'    => __( 'We could not find this address. Please check the postcode and house number.', 'geoto-postcode-check-for-woocommerce' ),
				'unavailable' => __( 'The address could not be checked right now. Please fill in street and city yourself.', 'geoto-postcode-check-for-woocommerce' ),
				'edit'        => __( 'Edit address manually', 'geoto-postcode-check-for-woocommerce' ),
			),
		);
	}
}

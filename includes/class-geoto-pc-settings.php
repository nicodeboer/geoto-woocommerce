<?php
/**
 * Plugin settings: WooCommerce > Settings > Integration > Geoto.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the plugin settings stored by the WooCommerce integration.
 */
class Geoto_PC_Settings {

	const OPTION = 'woocommerce_geoto_postcode_check_settings';

	/**
	 * All settings with defaults applied.
	 *
	 * @return array<string, string>
	 */
	public static function all() {
		$settings = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $settings ) ? $settings : array(),
			array(
				'api_key'        => '',
				'enabled'        => 'yes',
				'lock_fields'    => 'no',
				'block_invalid'  => 'yes',
			)
		);
	}

	/**
	 * A single setting.
	 *
	 * @param string $key Setting name.
	 * @return string
	 */
	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? (string) $all[ $key ] : '';
	}

	/**
	 * Whether the postcode check is active (enabled and a key is set).
	 *
	 * @return bool
	 */
	public static function active() {
		return 'yes' === self::get( 'enabled' ) && '' !== self::api_key();
	}

	/**
	 * The API key: the GEOTO_API_KEY constant (wp-config.php) wins over the stored setting.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'GEOTO_API_KEY' ) && is_string( GEOTO_API_KEY ) && '' !== GEOTO_API_KEY ) {
			return GEOTO_API_KEY;
		}

		return trim( self::get( 'api_key' ) );
	}

	/**
	 * API client with the configured key.
	 *
	 * @return Geoto_PC_Api
	 */
	public static function api() {
		return new Geoto_PC_Api( self::api_key() );
	}
}

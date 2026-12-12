<?php
/**
 * Plugin Name:       Geoto Postcode Check for WooCommerce
 * Plugin URI:        https://github.com/nicodeboer/geoto-woocommerce
 * Description:       Dutch address autocomplete for the WooCommerce checkout: customers enter postcode and house number, Geoto fills in street and city from the official BAG register.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Geoto
 * Author URI:        https://geoto.nl
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       geoto-postcode-check
 * WC requires at least: 9.9
 * WC tested up to:   11.3
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

define( 'GEOTO_PC_VERSION', '1.0.0' );
define( 'GEOTO_PC_FILE', __FILE__ );
define( 'GEOTO_PC_DIR', plugin_dir_path( __FILE__ ) );
define( 'GEOTO_PC_URL', plugin_dir_url( __FILE__ ) );

require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-rate-limiter.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-api.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-settings.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-address.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-rest.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-classic-checkout.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-blocks-checkout.php';
require_once GEOTO_PC_DIR . 'includes/class-geoto-pc-plugin.php';

// Declare compatibility with High-Performance Order Storage and the Cart/Checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'Geoto_PC_Plugin', 'init' ) );

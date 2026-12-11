<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_geoto_postcode_check_settings' );

global $wpdb;

// Cached lookups and rate-limit counters.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_geoto_pc_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_geoto_pc_' ) . '%'
	)
);

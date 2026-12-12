<?php
/**
 * Limits how many Geoto lookups the shop makes, so visitors cannot use up its credits.
 *
 * @package Geoto\PostcodeCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts every request to the Geoto API (cached answers are free and not counted),
 * per visitor and for the whole shop. Every path that reaches Geoto goes through it:
 * the storefront REST endpoint, the Store API (block checkout) and the classic checkout.
 */
class Geoto_PC_Rate_Limiter {

	/** Lookups per visitor per window. */
	const VISITOR_LIMIT = 60;

	/** Visitor window in seconds. */
	const VISITOR_WINDOW = 600;

	/** Lookups for the whole shop per window. */
	const SITE_LIMIT = 1000;

	/** Shop window in seconds. */
	const SITE_WINDOW = 3600;

	/**
	 * Take one lookup from both budgets.
	 *
	 * @return bool False when the visitor or the shop is over its limit; nothing is counted then.
	 */
	public static function allow() {
		/**
		 * Filters how many Geoto lookups one visitor (IP address) may cause per 10 minutes.
		 *
		 * @param int $limit Default 60.
		 */
		$visitor_limit = (int) apply_filters( 'geoto_pc_rate_limit', self::VISITOR_LIMIT );

		/**
		 * Filters how many Geoto lookups the whole shop may make per hour.
		 *
		 * @param int $limit Default 1000.
		 */
		$site_limit = (int) apply_filters( 'geoto_pc_site_rate_limit', self::SITE_LIMIT );

		$visitor_key = 'geoto_pc_rl_' . md5( self::client_ip() . '|' . (int) floor( time() / self::VISITOR_WINDOW ) );
		$site_key    = 'geoto_pc_rls_' . (int) floor( time() / self::SITE_WINDOW );

		$visitor_count = (int) get_transient( $visitor_key );
		$site_count    = (int) get_transient( $site_key );

		if ( $visitor_count >= $visitor_limit || $site_count >= $site_limit ) {
			return false;
		}

		set_transient( $visitor_key, $visitor_count + 1, self::VISITOR_WINDOW );
		set_transient( $site_key, $site_count + 1, self::SITE_WINDOW );

		return true;
	}

	/**
	 * The visitor's IP address. Behind a reverse proxy or CDN every visitor may share one
	 * address; the geoto_pc_client_ip filter lets the shop supply the real one.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';

		/**
		 * Filters the IP address used to rate-limit a visitor.
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		return (string) apply_filters( 'geoto_pc_client_ip', $ip );
	}
}

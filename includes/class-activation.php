<?php
/**
 * Keep the activation confirmation responsive when the directory is slow.
 *
 * @package CouponScope
 */

namespace CouponScope;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress has already checked WooCommerce before it calls the activation hook.
 * A cold Plugins page may nevertheless repeat its optional directory lookup.
 */
final class Activation {
	/**
	 * Tie the next confirmation to this activation, site and administrator.
	 */
	public static function remember() {
		if ( is_admin() && 'plugins.php' === $GLOBALS['pagenow'] && get_current_user_id() ) {
			set_transient( 'couponscope_activated_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Limit just the confirmation request. Never populate or alter the core cache.
	 */
	public static function confirmation() {
		// This only identifies the core success screen. The activation hook sets the user-specific marker.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['activate'] ) && ! isset( $_GET['activate-multi'] ) ) {
			return;
		}
		$key = 'couponscope_activated_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			delete_transient( $key );
			add_filter( 'http_request_args', array( self::class, 'directory_timeout' ), 10, 2 );
		}
	}

	/**
	 * Bound the HTTPS lookup and HTTP fallback without increasing shorter limits.
	 *
	 * @param array  $args HTTP request arguments.
	 * @param string $url Destination URL.
	 * @return array
	 */
	public static function directory_timeout( $args, $url ) {
		$parts = wp_parse_url( $url );
		if ( 'GET' !== ( $args['method'] ?? '' ) || 'api.wordpress.org' !== ( $parts['host'] ?? '' )
			|| '/plugins/info/1.2/' !== ( $parts['path'] ?? '' ) || empty( $parts['query'] ) ) {
			return $args;
		}
		parse_str( $parts['query'], $query );
		if ( 'plugin_information' === ( $query['action'] ?? '' ) && 'woocommerce' === ( $query['request']['slug'] ?? '' )
			&& isset( $query['request']['fields']['short_description'], $query['request']['fields']['icons'] )
			&& isset( $args['timeout'] ) && $args['timeout'] > 2 ) {
			$args['timeout'] = 2;
		}
		return $args;
	}
}

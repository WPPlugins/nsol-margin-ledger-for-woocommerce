<?php
/**
 * NSOL Margin Ledger for WooCommerce - Cache Manager
 *
 * Wrapper around WordPress transients and object cache for analytics data.
 *
 * @package   NSOL\MarginLedger\Analytics
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Analytics;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class CacheManager
 *
 * Manages caching for analytics data with consistent key prefixes and TTLs.
 *
 * @package NSOL\MarginLedger\Analytics
 * @since   1.0.0
 */
class CacheManager {

	/**
	 * Cache key prefix.
	 *
     * @var string
	 */
	const CACHE_PREFIX = 'nsolml_analytics_';

	/**
	 * Default TTL for dashboard KPIs (1 hour).
	 *
     * @var int
	 */
	const TTL_SHORT = 3600;

	/**
	 * Default TTL for reports and charts (24 hours).
	 *
     * @var int
	 */
	const TTL_LONG = 86400;

	/**
	 * Get a cached value.
	 *
     * @param string $key Cache key suffix.
     * @return mixed|null Cached value or null if not found.
	 */
	public function get( string $key ): mixed {
		$cache_key = self::CACHE_PREFIX . $key;
		$value = get_transient( $cache_key );

		if ( false === $value ) {
			// Try object cache as fallback.
			$value = wp_cache_get( $cache_key, 'nsolml_analytics' );
		}

		return $value;
	}

	/**
	 * Set a cached value.
	 *
     * @param string $key   Cache key suffix.
     * @param mixed  $value Value to cache.
     * @param int    $ttl   Time to live in seconds.
     * @return bool
	 */
	public function set( string $key, mixed $value, int $ttl = self::TTL_SHORT ): bool {
		$cache_key = self::CACHE_PREFIX . $key;
		$result = set_transient( $cache_key, $value, $ttl );

		// Also set in object cache for persistence.
		wp_cache_set( $cache_key, $value, 'nsolml_analytics', $ttl );

		return $result !== false;
	}

	/**
	 * Delete a cached value.
	 *
     * @param string $key Cache key suffix.
     * @return bool
	 */
	public function delete( string $key ): bool {
		$cache_key = self::CACHE_PREFIX . $key;
		delete_transient( $cache_key );
		wp_cache_delete( $cache_key, 'nsolml_analytics' );
		return true;
	}

	/**
	 * Delete all plugin analytics cache entries.
	 *
     * @return void
	 */
	public function flush_all(): void {
		global $wpdb;

		// Transients live in wp_options as `_transient_{name}` / `_transient_timeout_{name}`.
		$like  = $wpdb->esc_like( '_transient_' . self::CACHE_PREFIX ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lists this plugin's own transients so they can be cleared.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );

		foreach ( $names as $option_name ) {
			delete_transient( substr( $option_name, strlen( '_transient_' ) ) );
		}

		if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'nsolml_analytics' );
		}
	}

}

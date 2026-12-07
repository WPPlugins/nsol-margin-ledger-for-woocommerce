<?php
/**
 * NSOL Margin Ledger for WooCommerce - Migrations
 *
 * Versioned database migrations for schema evolution.
 *
 * @package   NSOL\MarginLedger\Database
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;


/**
 * Class Migrations
 *
 * Manages database schema versions and applies pending migrations.
 *
 * @package NSOL\MarginLedger\Database
 * @since   1.0.0
 */
class Migrations {

	/**
	 * Option name for tracking the current schema version.
	 *
     * @var string
     */
	const VERSION_OPTION = 'nsolml_db_version';

	/**
	 * Migration definitions: version => description.
	 *
     * @var array<string, string>
     */
	private const MIGRATIONS = [
		'1.0.0' => 'Initial schema: all plugin custom tables',
		'1.1.0' => 'Add indexes for performance optimization',
		'1.2.0' => 'Add data retention and cleanup tables',
		'1.3.0' => 'Per-order analytics ledger; rebuild corrupted daily/product aggregates',
		'1.4.0' => 'Customer analytics keyed by hashed customer key (guests supported); rebuild from ledger',
	];

	/**
	 * Get the current database schema version.
	 *
     * @return string
     */
	public static function get_current_version(): string {
		return get_option( self::VERSION_OPTION, '0.0.0' );
	}

	/**
	 * Set the database schema version.
	 *
     * @param string $version Version string.
     * @return bool
     */
	public static function set_version( string $version ): bool {
		return update_option( self::VERSION_OPTION, $version );
	}

	/**
	 * Get all available migrations sorted by version.
	 *
     * @return array<string, string>
     */
	public static function get_available(): array {
		$migrations = self::MIGRATIONS;
		ksort( $migrations );
		return $migrations;
	}

	/**
	 * Get migrations that need to be applied (version > current).
	 *
     * @return array<string, string>
     */
	public static function get_pending(): array {
		$current = self::get_current_version();
		$all     = self::get_available();
		$pending = [];

		foreach ( $all as $version => $description ) {
			if ( version_compare( $version, $current, '>' ) ) {
				$pending[ $version ] = $description;
			}
		}

		return $pending;
	}

	/**
	 * Check if there are pending migrations.
	 *
     * @return bool
     */
	public static function has_pending(): bool {
		return ! empty( self::get_pending() );
	}

	/**
	 * Apply all pending migrations.
	 *
     * @return bool True if all migrations applied successfully, false otherwise.
     */
	public static function apply_pending(): bool {
		$pending = self::get_pending();

		if ( empty( $pending ) ) {
			return true;
		}

		foreach ( $pending as $version => $description ) {
			$success = self::apply_migration( $version );

			if ( ! $success ) {
				return false;
			}

			self::set_version( $version );
		}

		return true;
	}

	/**
	 * Apply a single migration version.
	 *
     * @param string $version Version to apply.
     * @return bool
     */
	private static function apply_migration( string $version ): bool {
		switch ( $version ) {
			case '1.0.0':
				return self::migration_1_0_0();
			case '1.1.0':
				return self::migration_1_1_0();
			case '1.2.0':
				return self::migration_1_2_0();
			case '1.3.0':
				return self::migration_1_3_0();
			case '1.4.0':
				return self::migration_1_4_0();
			default:
				// Unknown migration, skip.
				return true;
		}
	}

	/**
	 * Migration 1.0.0: Create initial schema.
	 *
     * @return bool
     */
	private static function migration_1_0_0(): bool {
		return Installer::create_tables();
	}

	/**
	 * Migration 1.1.0: Add additional indexes for performance.
	 *
     * @return bool
     */
	private static function migration_1_1_0(): bool {
		// MySQL (unlike MariaDB) has no CREATE INDEX IF NOT EXISTS, so check first.
		$indexes = [
			[ 'nsolml_analytics_daily', 'idx_analytics_date_revenue', [ 'date', 'net_revenue' ] ],
			[ 'nsolml_product_analytics', 'idx_product_analytics_date_range', [ 'date', 'product_id' ] ],
			[ 'nsolml_customer_analytics', 'idx_customer_analytics_segment_date', [ 'segment', 'last_order_date' ] ],
		];

		foreach ( $indexes as [ $table, $index, $columns ] ) {
			if ( ! self::add_index_if_missing( $table, $index, $columns ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Add a two-column index unless it already exists.
	 *
	 * Every identifier goes through a %i placeholder, so the query is fully prepared.
	 *
	 * @param string   $table   Table name without prefix.
	 * @param string   $index   Index name.
	 * @param string[] $columns Exactly two column names.
	 * @return bool
	 */
	private static function add_index_if_missing( string $table, string $index, array $columns ): bool {
		global $wpdb;

		if ( 2 !== count( $columns ) ) {
			return false;
		}

		$full = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time schema check during a migration.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ) !== $full ) {
			return true; // Table not present (yet); nothing to index.
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time schema check during a migration.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $full, $index ) );
		if ( $exists ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- adds an index to the plugin's own table during a migration.
		return false !== $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX %i (%i, %i)', $full, $index, $columns[0], $columns[1] ) );
	}

	/**
	 * Migration 1.2.0: Add data retention settings.
	 *
     * @return bool
     */
	private static function migration_1_2_0(): bool {
		// Add default retention setting if not exists.
		add_option( 'nsolml_data_retention_days', 365 );
		return true;
	}

	/**
	 * 1.3.0: add the per-order ledger tables and widened columns, then discard
	 * daily/product aggregates written by the old incremental aggregator (they
	 * were double counted) and rebuild everything from orders in the background.
	 *
	 * @return bool
	 */
	private static function migration_1_3_0(): bool {
		global $wpdb;

		if ( ! Installer::create_tables() ) {
			return false;
		}

		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}nsolml_analytics_daily" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}nsolml_product_analytics" );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			\NSOL\MarginLedger\Sync\BackfillJob::schedule_start();
		}

		return true;
	}

	/**
	 * 1.4.0: customer analytics were keyed by a UNIQUE customer_id, so every
	 * guest collided on customer_id = 0, and rows were built from HPOS-unsafe
	 * queries. Re-key by customer_key and rebuild from the order ledger.
	 *
	 * @return bool
	 */
	private static function migration_1_4_0(): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'nsolml_customer_analytics';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time schema check during a migration.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'uk_customer_id' ) ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time migration of the plugin's own table.
				$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX uk_customer_id', $table ) );
			}
		}

		if ( ! Installer::create_tables() ) {
			return false;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			\NSOL\MarginLedger\Customers\CLVCalculator::schedule_rebuild();
		}

		return true;
	}
}

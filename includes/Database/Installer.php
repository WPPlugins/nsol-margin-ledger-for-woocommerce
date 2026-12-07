<?php
/**
 * NSOL Margin Ledger for WooCommerce - Database Installer
 *
 * Handles database schema creation on plugin activation.
 *
 * @package   NSOL\MarginLedger\Database
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;


/**
 * Class Installer
 *
 * Creates all plugin custom database tables on activation.
 *
 * @package NSOL\MarginLedger\Database
 * @since   1.0.0
 */
class Installer {

	/**
	 * Install all database tables.
	 *
     * @return bool True on success, false on failure.
     */
	public static function install(): bool {
		$ok = self::create_tables();

		self::create_default_expense_categories();

		// Applies every migration newer than the stored version (all of them on
		// a fresh install). Migrations are idempotent.
		$ok = Migrations::apply_pending() && $ok;

		do_action( 'nsolml_database_installed' );

		return $ok;
	}

	/**
	 * Create or update all plugin tables with dbDelta (idempotent).
	 *
	 * @return bool
	 */
	public static function create_tables(): bool {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$errors = [];
		foreach ( Schema::get_tables() as $table_name => $create_sql ) {
			$wpdb->last_error = '';
			dbDelta( $create_sql );
			if ( '' !== $wpdb->last_error ) {
				$errors[ $table_name ] = $wpdb->last_error;
			}
		}

		if ( ! empty( $errors ) ) {
			\NSOL\MarginLedger\Core\Log::error( 'Database install errors: ' . wp_json_encode( $errors ) );
			return false;
		}

		return true;
	}

	/**
	 * Create default expense categories.
	 *
     * @return void
     */
	private static function create_default_expense_categories(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'nsolml_expense_categories';

		$default_categories = [
			[ 'Advertising', 'advertising', 1 ],
			[ 'Packaging', 'packaging', 1 ],
			[ 'Warehouse', 'warehouse', 1 ],
			[ 'Salaries', 'salaries', 1 ],
			[ 'Rent', 'rent', 1 ],
			[ 'Utilities', 'utilities', 1 ],
			[ 'Shipping', 'shipping', 0 ],
			[ 'Software Subscriptions', 'software-subscriptions', 1 ],
			[ 'Payment Processing', 'payment-processing', 1 ],
			[ 'Other Expenses', 'other-expenses', 0 ],
		];

		foreach ( $default_categories as $category ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- seeds the plugin's own table on activation.
			$exists = $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE slug = %s', $table, $category[1] ) );

			if ( $exists == 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- seeds the plugin's own table on activation.
				$wpdb->insert(
					$table,
					[
						'name'             => $category[0],
						'slug'             => $category[1],
						'is_tax_deductible'=> $category[2],
						'created_at'       => current_time( 'mysql' ),
					],
					[ '%s', '%s', '%d', '%s' ]
				);
			}
		}
	}

}

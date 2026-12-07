<?php
/**
 * NSOL Margin Ledger for WooCommerce - Database Schema
 *
 * Defines all custom database table schemas used by the plugin.
 *
 * @package   NSOL\MarginLedger\Database
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Core\Constants;

/**
 * Class Schema
 *
 * Provides table definitions and SQL for creating plugin custom tables.
 *
 * @package NSOL\MarginLedger\Database
 * @since   1.0.0
 */
class Schema {

	/**
	 * Get all table definitions.
	 *
     * @return array<string, string> Array of table name => CREATE TABLE SQL.
     */
	public static function get_tables(): array {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		return [
			$wpdb->prefix . 'nsolml_product_costs' => "
				CREATE TABLE {$wpdb->prefix}nsolml_product_costs (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					product_id BIGINT UNSIGNED NOT NULL,
					variation_id BIGINT UNSIGNED NULL DEFAULT NULL,
					cost_type VARCHAR(20) NOT NULL DEFAULT 'fixed',
					cost_amount DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					currency CHAR(3) NOT NULL DEFAULT 'USD',
					effective_from DATE NOT NULL,
					effective_to DATE NULL DEFAULT NULL,
					source VARCHAR(50) NOT NULL DEFAULT 'manual',
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					UNIQUE KEY uk_product_variation_date (product_id, variation_id, effective_from),
					KEY idx_product_id (product_id),
					KEY idx_effective_dates (effective_from, effective_to)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_cost_history' => "
				CREATE TABLE {$wpdb->prefix}nsolml_cost_history (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					product_id BIGINT UNSIGNED NOT NULL,
					variation_id BIGINT UNSIGNED NULL DEFAULT NULL,
					old_cost DECIMAL(15,4) NULL DEFAULT NULL,
					new_cost DECIMAL(15,4) NULL DEFAULT NULL,
					changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					changed_by BIGINT UNSIGNED NULL DEFAULT NULL,
					reason VARCHAR(255) NULL DEFAULT NULL,
					PRIMARY KEY  (id),
					KEY idx_product_changed (product_id, changed_at),
					KEY idx_changed_by (changed_by)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_expenses' => "
				CREATE TABLE {$wpdb->prefix}nsolml_expenses (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					amount DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					currency CHAR(3) NOT NULL DEFAULT 'USD',
					category VARCHAR(50) NOT NULL,
					description TEXT NULL DEFAULT NULL,
					expense_date DATE NOT NULL,
					order_id BIGINT UNSIGNED NULL DEFAULT NULL,
					is_recurring TINYINT(1) NOT NULL DEFAULT 0,
					recurrence_pattern VARCHAR(50) NULL DEFAULT NULL,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					created_by BIGINT UNSIGNED NULL DEFAULT NULL,
					PRIMARY KEY  (id),
					KEY idx_expense_date (expense_date),
					KEY idx_category (category),
					KEY idx_order_id (order_id)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_expense_categories' => "
				CREATE TABLE {$wpdb->prefix}nsolml_expense_categories (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					name VARCHAR(100) NOT NULL,
					slug VARCHAR(100) NOT NULL,
					is_tax_deductible TINYINT(1) NOT NULL DEFAULT 0,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					UNIQUE KEY uk_name (name),
					UNIQUE KEY uk_slug (slug)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_analytics_daily' => "
				CREATE TABLE {$wpdb->prefix}nsolml_analytics_daily (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					date DATE NOT NULL,
					gross_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					net_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					total_orders INT UNSIGNED NOT NULL DEFAULT 0,
					total_products_sold INT UNSIGNED NOT NULL DEFAULT 0,
					total_cogs DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					gross_profit DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					operating_expenses DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					net_profit DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					profit_margin DECIMAL(9,2) NOT NULL DEFAULT 0.00,
					tax_collected DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					shipping_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					shipping_cost DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					payment_fees DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					refunds DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					discounts DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					order_expenses DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					incomplete_cost_orders INT UNSIGNED NOT NULL DEFAULT 0,
					foreign_currency_orders INT UNSIGNED NOT NULL DEFAULT 0,
					new_customers INT UNSIGNED NOT NULL DEFAULT 0,
					returning_customers INT UNSIGNED NOT NULL DEFAULT 0,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					data_source VARCHAR(20) NOT NULL DEFAULT 'woocommerce',
					PRIMARY KEY  (id),
					UNIQUE KEY uk_date (date),
					KEY idx_updated_at (updated_at)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_product_analytics' => "
				CREATE TABLE {$wpdb->prefix}nsolml_product_analytics (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					product_id BIGINT UNSIGNED NOT NULL,
					variation_id BIGINT UNSIGNED NULL DEFAULT NULL,
					date DATE NOT NULL,
					units_sold INT UNSIGNED NOT NULL DEFAULT 0,
					revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					cogs DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					gross_profit DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					profit_margin DECIMAL(9,2) NOT NULL DEFAULT 0.00,
					refunds DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					units_refunded INT UNSIGNED NOT NULL DEFAULT 0,
					units_missing_cost INT UNSIGNED NOT NULL DEFAULT 0,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					UNIQUE KEY uk_product_date (product_id, variation_id, date),
					KEY idx_date (date),
					KEY idx_product_id (product_id)
				) {$charset_collate};
			",

			// Per-order ledger: one row per counted order, replaced (never added to)
			// on every sync. Daily totals are rebuilt from it, so re-syncing an
			// order can never double count. Stores no customer PII (hashed key only).
			$wpdb->prefix . 'nsolml_order_analytics' => "
				CREATE TABLE {$wpdb->prefix}nsolml_order_analytics (
					order_id BIGINT UNSIGNED NOT NULL,
					report_date DATE NOT NULL,
					order_status VARCHAR(30) NOT NULL DEFAULT '',
					currency CHAR(3) NOT NULL DEFAULT '',
					is_base_currency TINYINT(1) NOT NULL DEFAULT 1,
					customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
					customer_key CHAR(64) NOT NULL DEFAULT '',
					is_returning TINYINT(1) NOT NULL DEFAULT 0,
					payment_method VARCHAR(100) NOT NULL DEFAULT '',
					items_sold INT NOT NULL DEFAULT 0,
					product_sales DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					discounts DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					shipping_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					fee_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					gross_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					refunds DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					net_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					tax_collected DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					cogs DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					gross_profit DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					shipping_cost DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					payment_fees DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					order_expenses DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					operating_expenses DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					net_profit DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					cost_complete TINYINT(1) NOT NULL DEFAULT 1,
					fees_estimated TINYINT(1) NOT NULL DEFAULT 0,
					synced_at DATETIME NOT NULL,
					PRIMARY KEY  (order_id),
					KEY idx_report_date (report_date),
					KEY idx_customer_key (customer_key)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_order_item_analytics' => "
				CREATE TABLE {$wpdb->prefix}nsolml_order_item_analytics (
					order_item_id BIGINT UNSIGNED NOT NULL,
					order_id BIGINT UNSIGNED NOT NULL,
					report_date DATE NOT NULL,
					product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
					variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
					quantity INT NOT NULL DEFAULT 0,
					quantity_refunded INT NOT NULL DEFAULT 0,
					revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					refunds DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					unit_cost DECIMAL(15,4) NULL DEFAULT NULL,
					cogs DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					PRIMARY KEY  (order_item_id),
					KEY idx_order_id (order_id),
					KEY idx_report_date (report_date),
					KEY idx_product (product_id, variation_id)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_customer_analytics' => "
				CREATE TABLE {$wpdb->prefix}nsolml_customer_analytics (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					customer_key CHAR(64) NOT NULL DEFAULT '',
					customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
					guest_email_hash CHAR(64) NULL DEFAULT NULL,
					total_orders INT UNSIGNED NOT NULL DEFAULT 0,
					total_revenue DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					total_profit DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					average_order_value DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					first_order_date DATE NULL DEFAULT NULL,
					last_order_date DATE NULL DEFAULT NULL,
					days_between_orders DECIMAL(9,2) NULL DEFAULT NULL,
					clv_historical DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					clv_estimated DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					segment VARCHAR(30) NOT NULL DEFAULT 'new',
					profit_complete TINYINT(1) NOT NULL DEFAULT 1,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					UNIQUE KEY uk_customer_key (customer_key),
					KEY idx_customer_id (customer_id),
					KEY idx_guest_email_hash (guest_email_hash),
					KEY idx_segment (segment),
					KEY idx_last_order_date (last_order_date)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_inventory_forecasts' => "
				CREATE TABLE {$wpdb->prefix}nsolml_inventory_forecasts (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					product_id BIGINT UNSIGNED NOT NULL,
					variation_id BIGINT UNSIGNED NULL DEFAULT NULL,
					forecast_date DATE NOT NULL,
					current_stock INT UNSIGNED NOT NULL DEFAULT 0,
					reserved_stock INT UNSIGNED NOT NULL DEFAULT 0,
					available_stock INT UNSIGNED NOT NULL DEFAULT 0,
					avg_daily_sales DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
					days_remaining DECIMAL(10,2) NULL DEFAULT NULL,
					reorder_point INT UNSIGNED NOT NULL DEFAULT 0,
					suggested_reorder_qty INT UNSIGNED NOT NULL DEFAULT 0,
					stockout_date DATE NULL DEFAULT NULL,
					lead_time_days INT UNSIGNED NOT NULL DEFAULT 0,
					safety_stock INT UNSIGNED NOT NULL DEFAULT 0,
					data_quality VARCHAR(20) NOT NULL DEFAULT 'insufficient',
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					UNIQUE KEY uk_product_forecast (product_id, variation_id, forecast_date),
					KEY idx_forecast_date (forecast_date),
					KEY idx_stockout_date (stockout_date)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_forecast_history' => "
				CREATE TABLE {$wpdb->prefix}nsolml_forecast_history (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					forecast_type VARCHAR(30) NOT NULL,
					forecast_date DATE NOT NULL,
					target_date DATE NOT NULL,
					predicted_value DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
					actual_value DECIMAL(15,4) NULL DEFAULT NULL,
					confidence_low DECIMAL(15,4) NULL DEFAULT NULL,
					confidence_high DECIMAL(15,4) NULL DEFAULT NULL,
					model_used VARCHAR(50) NOT NULL DEFAULT 'unknown',
					data_coverage_days INT UNSIGNED NOT NULL DEFAULT 0,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					KEY idx_type_date (forecast_type, forecast_date),
					KEY idx_target_date (target_date)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_business_insights' => "
				CREATE TABLE {$wpdb->prefix}nsolml_business_insights (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					category VARCHAR(30) NOT NULL,
					title VARCHAR(255) NOT NULL,
					description TEXT NOT NULL,
					recommended_action TEXT NULL DEFAULT NULL,
					severity VARCHAR(20) NOT NULL DEFAULT 'info',
					confidence DECIMAL(3,2) NULL DEFAULT NULL,
					data_period_start DATE NOT NULL,
					data_period_end DATE NOT NULL,
					supporting_metrics LONGTEXT NULL DEFAULT NULL,
					is_dismissed TINYINT(1) NOT NULL DEFAULT 0,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					KEY idx_category_created (category, created_at),
					KEY idx_is_dismissed (is_dismissed)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_notification_logs' => "
				CREATE TABLE {$wpdb->prefix}nsolml_notification_logs (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					channel VARCHAR(20) NOT NULL,
					recipient VARCHAR(255) NULL DEFAULT NULL,
					type VARCHAR(50) NOT NULL,
					subject VARCHAR(255) NULL DEFAULT NULL,
					message LONGTEXT NULL DEFAULT NULL,
					status VARCHAR(20) NOT NULL DEFAULT 'pending',
					provider_message_id VARCHAR(255) NULL DEFAULT NULL,
					error_code VARCHAR(50) NULL DEFAULT NULL,
					error_message TEXT NULL DEFAULT NULL,
					sent_at DATETIME NULL DEFAULT NULL,
					delivered_at DATETIME NULL DEFAULT NULL,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					KEY idx_channel_status (channel, status),
					KEY idx_created_at (created_at),
					KEY idx_type (type)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_whatsapp_settings' => "
				CREATE TABLE {$wpdb->prefix}nsolml_whatsapp_settings (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					phone_number_id VARCHAR(100) NULL DEFAULT NULL,
					business_account_id VARCHAR(100) NULL DEFAULT NULL,
					access_token_encrypted LONGTEXT NULL DEFAULT NULL,
					recipient_phone VARCHAR(50) NULL DEFAULT NULL,
					reporting_time TIME NULL DEFAULT NULL,
					timezone VARCHAR(50) NOT NULL DEFAULT 'UTC',
					daily_reports_enabled TINYINT(1) NOT NULL DEFAULT 0,
					weekly_reports_enabled TINYINT(1) NOT NULL DEFAULT 0,
					monthly_reports_enabled TINYINT(1) NOT NULL DEFAULT 0,
					low_stock_alerts TINYINT(1) NOT NULL DEFAULT 1,
					out_of_stock_alerts TINYINT(1) NOT NULL DEFAULT 1,
					sales_drop_alerts TINYINT(1) NOT NULL DEFAULT 1,
					high_refund_alerts TINYINT(1) NOT NULL DEFAULT 1,
					last_connected DATETIME NULL DEFAULT NULL,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY  (id)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_report_schedules' => "
				CREATE TABLE {$wpdb->prefix}nsolml_report_schedules (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					report_type VARCHAR(50) NOT NULL,
					frequency VARCHAR(20) NOT NULL DEFAULT 'weekly',
					recipients LONGTEXT NOT NULL,
					format VARCHAR(10) NOT NULL DEFAULT 'pdf',
					date_range_preset VARCHAR(30) NOT NULL DEFAULT 'last_7_days',
					is_enabled TINYINT(1) NOT NULL DEFAULT 1,
					last_sent DATETIME NULL DEFAULT NULL,
					next_send DATETIME NULL DEFAULT NULL,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					KEY idx_next_send (next_send),
					KEY idx_is_enabled (is_enabled)
				) {$charset_collate};
			",

			$wpdb->prefix . 'nsolml_activity_logs' => "
				CREATE TABLE {$wpdb->prefix}nsolml_activity_logs (
					id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					user_id BIGINT UNSIGNED NULL DEFAULT NULL,
					action VARCHAR(100) NOT NULL,
					object_type VARCHAR(50) NULL DEFAULT NULL,
					object_id BIGINT UNSIGNED NULL DEFAULT NULL,
					details LONGTEXT NULL DEFAULT NULL,
					ip_address VARCHAR(45) NULL DEFAULT NULL,
					user_agent TEXT NULL DEFAULT NULL,
					created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
					PRIMARY KEY  (id),
					KEY idx_user_created (user_id, created_at),
					KEY idx_action_created (action, created_at)
				) {$charset_collate};
			",
		];
	}

	/**
	 * Get the list of table names in dependency order.
	 *
     * @return string[]
     */
	public static function get_table_names(): array {
		return array_keys( self::get_tables() );
	}

}

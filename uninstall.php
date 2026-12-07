<?php
/**
 * Uninstall: runs when the plugin is deleted from the Plugins screen.
 *
 * Always removes scheduled jobs and capabilities. Plugin tables, options and
 * user meta are removed only if "Delete all data when the plugin is deleted"
 * was turned on in Settings, so reinstalling never loses costs or expenses by
 * accident.
 *
 * @package NSOLMarginLedger
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Scheduled jobs.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', [], 'nsolml-sync' );
}

// Capabilities (includes ones from earlier versions).
foreach ( array_keys( wp_roles()->roles ) as $nsolml_role_name ) {
	$nsolml_role = get_role( $nsolml_role_name );
	if ( ! $nsolml_role ) {
		continue;
	}
	foreach ( array_keys( $nsolml_role->capabilities ) as $nsolml_cap ) {
		if ( str_starts_with( (string) $nsolml_cap, 'nsolml_' ) ) {
			$nsolml_role->remove_cap( $nsolml_cap );
		}
	}
}

if ( ! get_option( 'nsolml_delete_data_on_uninstall' ) ) {
	return;
}

// Plugin tables.
$nsolml_tables = [
	'nsolml_product_costs',
	'nsolml_cost_history',
	'nsolml_expenses',
	'nsolml_expense_categories',
	'nsolml_analytics_daily',
	'nsolml_product_analytics',
	'nsolml_order_analytics',
	'nsolml_order_item_analytics',
	'nsolml_customer_analytics',
	'nsolml_inventory_forecasts',
	'nsolml_forecast_history',
	'nsolml_business_insights',
	'nsolml_notification_logs',
	'nsolml_whatsapp_settings',
	'nsolml_report_schedules',
	'nsolml_activity_logs',
];
foreach ( $nsolml_tables as $nsolml_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $nsolml_table ) );
}

// Options, transients and user meta.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup on uninstall.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'nsolml_' ) . '%', $wpdb->esc_like( '_transient_nsolml_' ) . '%', $wpdb->esc_like( '_transient_timeout_nsolml_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( 'nsolml_' ) . '%' ) );
// phpcs:enable

wp_cache_flush();

<?php
/**
 * Plugin Name:       NSOL Margin Ledger for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/nsol-margin-ledger-for-woocommerce/
 * Description:       See real profit, not just revenue: product costs, expenses, payment fees and refunds turned into a clear profit & loss, product margins, customer value and stock insights.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Nauman Anwar
 * Author URI:        https://profiles.wordpress.org/naumananwar/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nsol-margin-ledger-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package NSOLMarginLedger
 */

defined( 'ABSPATH' ) || exit;

// Path constants derived from THIS file (Constants.php must not recompute them).
define( 'NSOLML_PLUGIN_FILE', __FILE__ );
define( 'NSOLML_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

// Constants + autoloader. Neither depends on WooCommerce, so this is safe even
// though WordPress loads this plugin before WooCommerce (alphabetical order).
require_once NSOLML_PLUGIN_DIR . 'includes/Core/Bootstrap.php';
\NSOL\MarginLedger\Core\Bootstrap::init();

/**
 * Get the plugin instance.
 *
 * @return \NSOL\MarginLedger\Core\Plugin
 */
function nsolml(): \NSOL\MarginLedger\Core\Plugin {
	return \NSOL\MarginLedger\Core\Plugin::instance();
}

/**
 * Whether WooCommerce is loaded. Only meaningful from `plugins_loaded` onward.
 *
 * @return bool
 */
function nsolml_woocommerce_active(): bool {
	return class_exists( '\WooCommerce' ) && function_exists( 'wc_get_orders' );
}

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 * All order access goes through wc_get_orders()/wc_get_order() (CRUD API).
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', NSOLML_PLUGIN_FILE, true );
		}
	}
);

/**
 * Boot once every plugin is loaded, so the WooCommerce check is reliable.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! nsolml_woocommerce_active() ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' .
						esc_html__( 'NSOL Margin Ledger for WooCommerce requires WooCommerce to be installed and activated.', 'nsol-margin-ledger-for-woocommerce' ) .
						'</p></div>';
				}
			);
			return;
		}

		if ( ! \NSOL\MarginLedger\Core\Bootstrap::requirements_met() ) {
			return;
		}

		nsolml_init();
		$GLOBALS['nsolml_plugin'] = \NSOL\MarginLedger\Core\Plugin::instance();
	},
	20
);

/**
 * Initialize the plugin.
 *
 * @return void
 */
function nsolml_init(): void {
	\NSOL\MarginLedger\Core\Plugin::instance()->run();
}

/**
 * Plugin activation: create tables, register capabilities, schedule jobs.
 *
 * @return void
 */
function nsolml_activate(): void {
	\NSOL\MarginLedger\Database\Installer::install();
	\NSOL\MarginLedger\Core\Capabilities::register();

	nsolml_schedule_recurring_jobs();

	// Historical backfill runs in the background, in chunks.
	if ( function_exists( 'as_schedule_single_action' ) && ! get_option( 'nsolml_backfill_completed_at' ) ) {
		\NSOL\MarginLedger\Sync\BackfillJob::schedule_start();
	}

	if ( ! get_option( 'nsolml_activated_at' ) ) {
		update_option( 'nsolml_activated_at', current_time( 'mysql' ) );
	}

	do_action( 'nsolml_activated' );
}

/**
 * Schedule recurring Action Scheduler jobs once (no duplicates on re-activation).
 *
 * @return void
 */
function nsolml_schedule_recurring_jobs(): void {
	if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
		return;
	}

	$jobs = [
		'nsolml_sync_daily_analytics' => DAY_IN_SECONDS,
		'nsolml_generate_insights'    => DAY_IN_SECONDS,
		'nsolml_cleanup_old_data'     => WEEK_IN_SECONDS,
	];

	// Jobs removed in this version.
	as_unschedule_all_actions( 'nsolml_generate_forecasts', [], 'nsolml-sync' );

	foreach ( $jobs as $hook => $interval ) {
		if ( ! as_has_scheduled_action( $hook, [], 'nsolml-sync' ) ) {
			as_schedule_recurring_action( time() + 300, $interval, $hook, [], 'nsolml-sync' );
		}
	}
}

/**
 * Plugin deactivation: remove scheduled jobs, keep data.
 *
 * @return void
 */
function nsolml_deactivate(): void {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		foreach ( [ 'nsolml_sync_daily_analytics', 'nsolml_generate_forecasts', 'nsolml_generate_insights', 'nsolml_cleanup_old_data', 'nsolml_backfill_historical', 'nsolml_sync_order', 'nsolml_sync_product', 'nsolml_recalculate_product_orders', 'nsolml_rebuild_customer_analytics', 'nsolml_send_whatsapp_report', 'nsolml_whatsapp_stock_alert', 'nsolml_generate_forecasts' ] as $hook ) {
			as_unschedule_all_actions( $hook, null, 'nsolml-sync' );
		}
	}

	do_action( 'nsolml_deactivated' );
}

// Uninstall is handled by uninstall.php (WordPress prefers it over register_uninstall_hook).
register_activation_hook( __FILE__, 'nsolml_activate' );
register_deactivation_hook( __FILE__, 'nsolml_deactivate' );

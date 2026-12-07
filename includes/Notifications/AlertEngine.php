<?php
/**
 * NSOL Margin Ledger for WooCommerce - Alert Engine
 *
 * Rule-based alert generation for business insights and notifications.
 *
 * @package   NSOL\MarginLedger\Notifications
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Notifications;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Finance\ProfitEngine;
use NSOL\MarginLedger\Inventory\StockAnalytics;

/**
 * Class AlertEngine
 *
 * Generates business alerts based on configurable thresholds.
 *
 * @package NSOL\MarginLedger\Notifications
 * @since   1.0.0
 */
class AlertEngine {

	/**
	 * Global $wpdb instance.
	 *
     * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Profit engine.
	 *
     * @var ProfitEngine
	 */
	private ProfitEngine $profit_engine;

	/**
	 * Stock analytics.
	 *
     * @var StockAnalytics
	 */
	private StockAnalytics $stock_analytics;

	/**
	 * Alert thresholds.
	 *
     * @var array
	 */
	private array $thresholds = [
		'daily_revenue_drop_percent'   => 20,
		'unusual_revenue_increase_percent'=> 50,
		'negative_profitability'        => true,
		'low_product_margin_percent'    => 15,
		'low_stock_threshold'           => 10,
		'rising_refund_rate_percent'    => 10,
		'declining_returning_customer_percent'=> 10,
		'high_payment_fees_percent'     => 5,
		'forecasted_stockout_days'      => 7,
	];

	/**
	 * AlertEngine constructor.
	 *
     * @param ProfitEngine   $profit_engine   Profit engine.
     * @param StockAnalytics $stock_analytics Stock analytics.
	 */
	public function __construct( ProfitEngine $profit_engine, StockAnalytics $stock_analytics ) {
		global $wpdb;
		$this->db             = $wpdb;
		$this->profit_engine  = $profit_engine;
		$this->stock_analytics = $stock_analytics;

		// Thresholds saved on the Alerts page override the defaults.
		$saved = get_option( 'nsolml_alert_thresholds', [] );
		if ( is_array( $saved ) ) {
			foreach ( $saved as $key => $value ) {
				if ( array_key_exists( $key, $this->thresholds ) && is_numeric( $value ) ) {
					$this->thresholds[ $key ] = $value + 0;
				}
			}
		}
	}

	/**
	 * Generate insights and alerts for all categories.
	 *
     * @return array{insights: array, alerts: array}
	 */
	public function generate_insights(): array {
		$insights = [];
		$alerts = [];

		// Revenue insights.
		$revenue_insight = $this->check_revenue_insight();
		if ( $revenue_insight ) {
			$insights[] = $revenue_insight;
		}

		// Profit insights.
		$profit_insight = $this->check_profit_insight();
		if ( $profit_insight ) {
			$insights[] = $profit_insight;
		}

		// Product insights.
		$product_insights = $this->check_product_insights();
		$insights = array_merge( $insights, $product_insights );

		// Customer insights.
		$customer_insight = $this->check_customer_insight();
		if ( $customer_insight ) {
			$insights[] = $customer_insight;
		}

		// Inventory insights.
		$inventory_insights = $this->check_inventory_insights();
		$insights = array_merge( $insights, $inventory_insights );

		// Operational insights.
		$operational_insight = $this->check_operational_insight();
		if ( $operational_insight ) {
			$insights[] = $operational_insight;
		}

		// Store insights in database.
		$this->store_insights( $insights );

		return [ 'insights' => $insights, 'alerts' => $alerts ];
	}

	/**
	 * Check revenue insight (revenue change vs previous period).
	 *
     * @return array|null
	 */
	private function check_revenue_insight(): ?array {
		global $wpdb;

		$today = wp_date( 'Y-m-d' );
		$yesterday = wp_date( 'Y-m-d', strtotime( '-1 day' ) );
		$seven_days_ago = wp_date( 'Y-m-d', strtotime( '-7 days' ) );
		$fourteen_days_ago = wp_date( 'Y-m-d', strtotime( '-14 days' ) );

		$analytics_table = $wpdb->prefix . 'nsolml_analytics_daily';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$today_revenue = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT net_revenue FROM %i WHERE date = %s
		', $analytics_table, $today ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$yesterday_revenue = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT net_revenue FROM %i WHERE date = %s
		', $analytics_table, $yesterday ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$current_week = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT SUM(net_revenue) FROM %i
			WHERE date >= %s AND date <= %s
		', $analytics_table, $seven_days_ago, $today ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$previous_week = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT SUM(net_revenue) FROM %i
			WHERE date >= %s AND date <= %s
		', $analytics_table, $fourteen_days_ago, $yesterday ) );

		if ( $previous_week > 0 ) {
			$pct_change = (($current_week - $previous_week) / $previous_week) * 100;

			if ( abs( $pct_change ) >= $this->thresholds['daily_revenue_drop_percent'] ) {
				return [
					'category'         => 'revenue',
					'title'            => $pct_change < 0 ? 'Revenue Decline Alert' : 'Revenue Growth Alert',
					'description'      => $pct_change < 0
						? 'Revenue is down ' . round( abs( $pct_change ), 1 ) . '% compared with the previous 7-day period.'
						: 'Revenue is up ' . round( $pct_change, 1 ) . '% compared with the previous 7-day period.',
					'recommended_action'=> $pct_change < 0
						? 'Review recent marketing campaigns, pricing changes, and product availability.'
						: 'Capitalize on momentum by increasing inventory for top-selling products.',
					'severity'         => $pct_change < 0 ? 'warning' : 'info',
					'confidence'       => 0.85,
					'data_period_start'=> $seven_days_ago,
					'data_period_end'  => $today,
					'supporting_metrics'=> json_encode( [
						'current_week_revenue' => $current_week,
						'previous_week_revenue'=> $previous_week,
						'percent_change'       => round( $pct_change, 1 ),
					] ),
				];
			}
		}

		return null;
	}

	/**
	 * Check profit insight (negative profitability).
	 *
     * @return array|null
	 */
	private function check_profit_insight(): ?array {
		global $wpdb;

		$today = wp_date( 'Y-m-d' );
		$analytics_table = $wpdb->prefix . 'nsolml_analytics_daily';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$today_profit = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT net_profit FROM %i WHERE date = %s
		', $analytics_table, $today ) );

		if ( $today_profit < 0 ) {
			return [
				'category'         => 'profit',
				'title'            => 'Negative Profitability Alert',
				'description'      => 'Today\'s net profit is negative. Your store is operating at a loss.',
				'recommended_action'=> 'Review product costs, shipping expenses, and payment processing fees.',
				'severity'         => 'critical',
				'confidence'       => 1.0,
				'data_period_start'=> $today,
				'data_period_end'  => $today,
				'supporting_metrics'=> json_encode( [
					'today_net_profit' => $today_profit,
				] ),
			];
		}

		return null;
	}

	/**
	 * Check product insights (low margin products, loss makers).
	 *
     * @return array
	 */
	private function check_product_insights(): array {
		global $wpdb;

		$insights = [];
		$today = wp_date( 'Y-m-d' );
		$thirty_days_ago = wp_date( 'Y-m-d', strtotime( '-30 days' ) );

		$product_analytics_table = $wpdb->prefix . 'nsolml_product_analytics';
		$cost_table = $wpdb->prefix . 'nsolml_product_costs';

		// Find products with low margins or negative profit.
		// Margin = total gross profit / total net revenue over the window (not an
		// average of daily margins). Products with uncosted units are skipped:
		// their margin would be overstated.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$low_margin_products = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, COALESCE(variation_id, 0) AS variation_id,
					SUM(gross_profit) AS total_profit,
					SUM(gross_profit) * 100 / NULLIF(SUM(revenue - refunds), 0) AS avg_margin
				FROM %i
				WHERE date >= %s AND date <= %s
				GROUP BY product_id, COALESCE(variation_id, 0)
				HAVING SUM(units_missing_cost) = 0 AND ( avg_margin < %f OR total_profit < 0 )
				ORDER BY total_profit ASC
				LIMIT 10',
				$product_analytics_table,
				$thirty_days_ago,
				$today,
				$this->thresholds['low_product_margin_percent']
			)
		);
		foreach ( (array) $low_margin_products as $row ) {
			$product           = wc_get_product( (int) ( $row->variation_id ?: $row->product_id ) );
			$row->product_name = $product ? $product->get_name() : '#' . $row->product_id;
		}

		if ( is_array( $low_margin_products ) && ! empty( $low_margin_products ) ) {
			$loss_makers = [];
			$low_margin = [];

			foreach ( $low_margin_products as $p ) {
				if ( (float) $p->total_profit < 0 ) {
					$loss_makers[] = $p->product_name;
				} elseif ( (float) $p->avg_margin < $this->thresholds['low_product_margin_percent'] ) {
					$low_margin[] = $p->product_name . ' (' . round( (float) $p->avg_margin, 1 ) . '%)';
				}
			}

			if ( ! empty( $loss_makers ) ) {
				$insights[] = [
					'category'         => 'product',
					'title'            => 'Loss-Making Products Detected',
					'description'      => 'The following products have negative profitability: ' . implode( ', ', $loss_makers ),
					'recommended_action'=> 'Review pricing or discontinue these products to prevent further losses.',
					'severity'         => 'critical',
					'confidence'       => 0.9,
					'data_period_start'=> $thirty_days_ago,
					'data_period_end'  => $today,
					'supporting_metrics'=> json_encode( [
						'loss_makers' => $loss_makers,
					] ),
				];
			}

			if ( ! empty( $low_margin ) ) {
				$insights[] = [
					'category'         => 'product',
					'title'            => 'Low Margin Products',
					'description'      => 'The following products have profit margins below ' . $this->thresholds['low_product_margin_percent'] . '%: ' . implode( ', ', $low_margin ),
					'recommended_action'=> 'Consider adjusting prices or negotiating better supplier costs.',
					'severity'         => 'warning',
					'confidence'       => 0.85,
					'data_period_start'=> $thirty_days_ago,
					'data_period_end'  => $today,
					'supporting_metrics'=> json_encode( [
						'low_margin_products' => $low_margin,
					] ),
				];
			}
		}

		return $insights;
	}

	/**
	 * Check customer insight (declining returning customer rate).
	 *
     * @return array|null
	 */
	private function check_customer_insight(): ?array {
		global $wpdb;

		$today = wp_date( 'Y-m-d' );
		$thirty_days_ago = wp_date( 'Y-m-d', strtotime( '-30 days' ) );
		$sixty_days_ago = wp_date( 'Y-m-d', strtotime( '-60 days' ) );

		$customer_analytics_table = $wpdb->prefix . 'nsolml_customer_analytics';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$recent_returning = (int) $wpdb->get_var( $wpdb->prepare( '
			SELECT COUNT(*) FROM %i
			WHERE last_order_date >= %s AND last_order_date <= %s AND total_orders > 1
		', $customer_analytics_table, $thirty_days_ago, $today ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$previous_returning = (int) $wpdb->get_var( $wpdb->prepare( '
			SELECT COUNT(*) FROM %i
			WHERE last_order_date >= %s AND last_order_date <= %s AND total_orders > 1
		', $customer_analytics_table, $sixty_days_ago, $thirty_days_ago ) );

		if ( $previous_returning > 0 ) {
			$pct_change = (($recent_returning - $previous_returning) / $previous_returning) * 100;

			if ( $pct_change <= -$this->thresholds['declining_returning_customer_percent'] ) {
				return [
					'category'         => 'customer',
					'title'            => 'Declining Returning Customer Rate',
					'description'      => 'Returning customers are down ' . round( abs( $pct_change ), 1 ) . '% compared with the previous period.',
					'recommended_action'=> 'Launch a win-back email campaign or loyalty program to re-engage customers.',
					'severity'         => 'warning',
					'confidence'       => 0.75,
					'data_period_start'=> $thirty_days_ago,
					'data_period_end'  => $today,
					'supporting_metrics'=> json_encode( [
						'recent_returning'  => $recent_returning,
						'previous_returning'=> $previous_returning,
						'percent_change'    => round( $pct_change, 1 ),
					] ),
				];
			}
		}

		return null;
	}

	/**
	 * Check inventory insights (low stock, forecasted stockouts).
	 *
     * @return array
	 */
	private function check_inventory_insights(): array {
		$insights = [];

		// Check low stock products.
		$low_stock = $this->stock_analytics->get_low_stock_products( $this->thresholds['low_stock_threshold'] );

		if ( is_array( $low_stock ) && ! empty( $low_stock ) ) {
			$product_names = array_map( fn( $p ) => $p->product_name, array_slice( $low_stock, 0, 5 ) );
			$insights[] = [
				'category'         => 'inventory',
				'title'            => 'Low Stock Alert',
				'description'      => count( $low_stock ) . ' product(s) are running low on stock.',
				'recommended_action'=> 'Restock low inventory items to avoid lost sales.',
				'severity'         => 'warning',
				'confidence'       => 0.95,
				'data_period_start'=> wp_date( 'Y-m-d' ),
				'data_period_end'  => wp_date( 'Y-m-d' ),
				'supporting_metrics'=> json_encode( [
					'low_stock_count' => count( $low_stock ),
					'products'        => $product_names,
				] ),
			];
		}

		// Check out of stock products.
		$out_of_stock = $this->stock_analytics->get_out_of_stock_products();

		if ( is_array( $out_of_stock ) && ! empty( $out_of_stock ) ) {
			$product_names = array_map( fn( $p ) => $p->product_name, array_slice( $out_of_stock, 0, 5 ) );
			$insights[] = [
				'category'         => 'inventory',
				'title'            => 'Out of Stock Products',
				'description'      => count( $out_of_stock ) . ' product(s) are currently out of stock.',
				'recommended_action'=> 'Restock immediately to prevent lost revenue.',
				'severity'         => 'critical',
				'confidence'       => 1.0,
				'data_period_start'=> wp_date( 'Y-m-d' ),
				'data_period_end'  => wp_date( 'Y-m-d' ),
				'supporting_metrics'=> json_encode( [
					'out_of_stock_count' => count( $out_of_stock ),
					'products'           => $product_names,
				] ),
			];
		}

		return $insights;
	}

	/**
	 * Check operational insight (payment fees, refund rate).
	 *
     * @return array|null
	 */
	private function check_operational_insight(): ?array {
		global $wpdb;

		$today = wp_date( 'Y-m-d' );
		$thirty_days_ago = wp_date( 'Y-m-d', strtotime( '-30 days' ) );
		$sixty_days_ago = wp_date( 'Y-m-d', strtotime( '-60 days' ) );

		$analytics_table = $wpdb->prefix . 'nsolml_analytics_daily';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$current_fees = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT SUM(payment_fees) FROM %i
			WHERE date >= %s AND date <= %s
		', $analytics_table, $thirty_days_ago, $today ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$previous_fees = (float) $wpdb->get_var( $wpdb->prepare( '
			SELECT SUM(payment_fees) FROM %i
			WHERE date >= %s AND date <= %s
		', $analytics_table, $sixty_days_ago, $thirty_days_ago ) );

		if ( $previous_fees > 0 ) {
			$pct_change = (($current_fees - $previous_fees) / $previous_fees) * 100;

			if ( $pct_change >= $this->thresholds['high_payment_fees_percent'] ) {
				return [
					'category'         => 'operational',
					'title'            => 'Rising Payment Processing Fees',
					'description'      => 'Payment processing fees increased by ' . round( $pct_change, 1 ) . '% this month.',
					'recommended_action'=> 'Review payment gateway rates or consider alternative providers.',
					'severity'         => 'info',
					'confidence'       => 0.8,
					'data_period_start'=> $thirty_days_ago,
					'data_period_end'  => $today,
					'supporting_metrics'=> json_encode( [
						'current_fees'  => $current_fees,
						'previous_fees' => $previous_fees,
						'percent_change'=> round( $pct_change, 1 ),
					] ),
				];
			}
		}

		return null;
	}

	/**
	 * Store insights in database.
	 *
     * @param array $insights Array of insight data.
     * @return void
	 */
	private function store_insights( array $insights ): void {
		$table = $this->db->prefix . 'nsolml_business_insights';

		foreach ( $insights as $insight ) {
			$this->db->insert(
				$table,
				[
					'category'             => $insight['category'],
					'title'                => $insight['title'],
					'description'          => $insight['description'],
					'recommended_action'   => $insight['recommended_action'],
					'severity'             => $insight['severity'],
					'confidence'           => $insight['confidence'],
					'data_period_start'    => $insight['data_period_start'],
					'data_period_end'      => $insight['data_period_end'],
					'supporting_metrics'   => $insight['supporting_metrics'],
					'is_dismissed'         => 0,
					'created_at'           => current_time( 'mysql' ),
				],
				[ '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%d', '%s' ]
			);
		}
	}

	/**
	 * Dismiss an insight.
	 *
     * @param int $insight_id Insight ID.
     * @return bool
	 */
	public function dismiss_insight( int $insight_id ): bool {
		$table = $this->db->prefix . 'nsolml_business_insights';

		$result = $this->db->update(
			$table,
			[ 'is_dismissed' => 1 ],
			[ 'id' => $insight_id ],
			[ '%d' ]
		);

		return $result !== false;
	}

	/**
	 * Get alert threshold.
	 *
     * @param string $threshold Threshold key.
     * @return mixed
	 */
	public function get_threshold( string $threshold ) {
		return $this->thresholds[ $threshold ] ?? null;
	}

	/**
	 * Get all thresholds.
	 *
     * @return array
	 */
	public function get_thresholds(): array {
		return $this->thresholds;
	}
}

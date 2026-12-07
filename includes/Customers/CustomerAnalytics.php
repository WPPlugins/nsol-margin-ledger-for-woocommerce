<?php
/**
 * NSOL Margin Ledger for WooCommerce - Customer Analytics
 *
 * Customer purchasing behavior metrics and analytics.
 *
 * @package   NSOL\MarginLedger\Customers
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Customers;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\CustomerRepository;
use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class CustomerAnalytics
 *
 * Calculates customer-level metrics including order counts, revenue,
 * average order value, and purchase frequency.
 *
 * @package NSOL\MarginLedger\Customers
 * @since   1.0.0
 */
class CustomerAnalytics {

	/**
	 * Global $wpdb instance.
	 *
     * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Customer repository.
	 *
     * @var CustomerRepository
	 */
	private CustomerRepository $customer_repository;

	/**
	 * Profit engine.
	 *
     * @var ProfitEngine
	 */
	private ProfitEngine $profit_engine;

	/**
	 * CustomerAnalytics constructor.
	 *
     * @param CustomerRepository $customer_repository Customer repository.
     * @param ProfitEngine      $profit_engine      Profit engine.
	 */
	public function __construct( CustomerRepository $customer_repository, ProfitEngine $profit_engine ) {
		global $wpdb;
		$this->db                 = $wpdb;
		$this->customer_repository = $customer_repository;
		$this->profit_engine      = $profit_engine;
	}

	/**
	 * Customer metrics for a local date range, from the order ledger
	 * (base-currency counted orders; works with HPOS and legacy storage).
	 *
	 *   new_customers        = distinct customers whose order in the range was their first
	 *   returning_customers  = distinct customers with an order in the range after an earlier one
	 *   repeat_purchase_rate = active customers with 2+ lifetime orders ÷ active customers
	 *   returning_revenue_share = net revenue from returning-customer orders ÷ net revenue
	 * Orders without any customer identity (guest with no email) count toward
	 * orders and revenue but not toward customer counts.
	 *
	 * @param string $start_date Y-m-d.
	 * @param string $end_date   Y-m-d.
	 * @return array
	 */
	public function get_customer_metrics( string $start_date, string $end_date ): array {
		$ledger    = $this->db->prefix . 'nsolml_order_analytics';
		$customers = $this->db->prefix . 'nsolml_customer_analytics';

		$m = $this->db->get_row(
			$this->db->prepare(
				"SELECT
					COUNT(*) AS total_orders,
					COALESCE(SUM(net_revenue), 0) AS total_revenue,
					COALESCE(SUM(net_profit), 0) AS total_profit,
					COALESCE(SUM(CASE WHEN is_returning = 1 THEN net_revenue END), 0) AS returning_revenue,
					COUNT(DISTINCT NULLIF(customer_key, '')) AS total_customers,
					COUNT(DISTINCT CASE WHEN is_returning = 0 AND customer_key <> '' THEN customer_key END) AS new_customers,
					COUNT(DISTINCT CASE WHEN is_returning = 1 AND customer_key <> '' THEN customer_key END) AS returning_customers,
					MIN(cost_complete) AS cost_complete
				FROM {$ledger}
				WHERE is_base_currency = 1 AND report_date >= %s AND report_date <= %s",
				$start_date,
				$end_date
			)
		);

		$clv = $this->db->get_row(
			$this->db->prepare(
				"SELECT AVG(ca.clv_historical) AS avg_clv_historical, AVG(ca.clv_estimated) AS avg_clv_estimated,
					SUM(ca.total_orders > 1) AS repeat_customers
				FROM {$customers} ca
				WHERE ca.customer_key IN (
					SELECT DISTINCT customer_key FROM {$ledger}
					WHERE is_base_currency = 1 AND customer_key <> '' AND report_date >= %s AND report_date <= %s
				)",
				$start_date,
				$end_date
			)
		);

		$total_orders    = (int) ( $m->total_orders ?? 0 );
		$total_revenue   = (float) ( $m->total_revenue ?? 0 );
		$total_customers = (int) ( $m->total_customers ?? 0 );

		return [
			'total_customers'         => $total_customers,
			'new_customers'           => (int) ( $m->new_customers ?? 0 ),
			'returning_customers'     => (int) ( $m->returning_customers ?? 0 ),
			'total_orders'            => $total_orders,
			'total_revenue'           => round( $total_revenue, 4 ),
			'total_profit'            => round( (float) ( $m->total_profit ?? 0 ), 4 ),
			'profit_complete'         => null === ( $m->cost_complete ?? null ) || 1 === (int) $m->cost_complete,
			'average_order_value'     => $total_orders > 0 ? round( $total_revenue / $total_orders, 4 ) : 0.0,
			'avg_clv_historical'      => round( (float) ( $clv->avg_clv_historical ?? 0 ), 4 ),
			'avg_clv_estimated'       => round( (float) ( $clv->avg_clv_estimated ?? 0 ), 4 ),
			'repeat_purchase_rate'    => $total_customers > 0 ? round( (int) ( $clv->repeat_customers ?? 0 ) / $total_customers * 100, 2 ) : 0.0,
			'returning_revenue_share' => $total_revenue > 0 ? round( (float) $m->returning_revenue / $total_revenue * 100, 2 ) : 0.0,
		];
	}

}

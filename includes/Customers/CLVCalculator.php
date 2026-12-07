<?php
/**
 * NSOL Margin Ledger for WooCommerce - CLV Calculator
 *
 * Customer Lifetime Value from the per-order ledger (nsolml_order_analytics), so
 * it works identically with HPOS and legacy order storage and uses the same
 * counted statuses, refunds and currency rules as every other report.
 *
 * ── Methodology (base-currency orders only) ────────────────────────────────
 *   Historical customer value = Σ net_revenue of the customer's counted orders
 *                               (after refunds and discounts, excluding tax).
 *   Customer profitability    = Σ order net_profit (contribution after COGS,
 *                               shipping cost, payment fees, order-linked
 *                               expenses). Incomplete when any order lacks
 *                               product costs (profit_complete = 0).
 *   Estimated CLV (next N days, N = observation period)
 *                             = AOV × (orders ÷ observed_days) × N
 *       AOV           = historical value ÷ orders
 *       observed_days = days from first order to today, minimum 30
 *     Only produced for customers with ≥ 2 orders; otherwise 0 (insufficient
 *     history) rather than an extrapolation from a single purchase.
 *
 * Customers are identified by a SHA-256 key (registered: user ID; guests:
 * normalised billing email). No email address is stored.
 *
 * @package   NSOL\MarginLedger\Customers
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Customers;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\CustomerRepository;
use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class CLVCalculator
 */
class CLVCalculator {

	const REBUILD_HOOK = 'nsolml_rebuild_customer_analytics';
	const GROUP        = 'nsolml-sync';
	const MIN_OBSERVED_DAYS = 30;

	/**
	 * Database.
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
	 * Forecast horizon for estimated CLV, in days.
	 *
	 * @var int
	 */
	private int $observation_period = 365;

	/**
	 * Constructor.
	 *
	 * @param CustomerRepository $customer_repository Customers.
	 * @param ProfitEngine       $profit_engine       Profit engine.
	 * @param int                $observation_period  Estimated CLV horizon in days.
	 */
	public function __construct( CustomerRepository $customer_repository, ProfitEngine $profit_engine, int $observation_period = 365 ) {
		global $wpdb;
		$this->db                  = $wpdb;
		$this->customer_repository = $customer_repository;
		$this->profit_engine       = $profit_engine;
		$this->observation_period  = max( 1, $observation_period );
	}

	/**
	 * Ledger key for a registered customer.
	 *
	 * @param int $customer_id User ID.
	 * @return string
	 */
	public static function key_for_customer( int $customer_id ): string {
		return hash( 'sha256', 'user:' . $customer_id );
	}

	/**
	 * Ledger key for a guest email.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function key_for_email( string $email ): string {
		return hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * Raw ledger totals for one customer key.
	 *
	 * @param string $key Customer key.
	 * @return array|null Null when the customer has no counted orders.
	 */
	public function get_ledger_totals( string $key ): ?array {
		if ( '' === $key ) {
			return null;
		}

		$row = $this->db->get_row(
			$this->db->prepare(
				"SELECT COUNT(*) AS orders, SUM(net_revenue) AS revenue, SUM(net_profit) AS profit,
					MIN(report_date) AS first_date, MAX(report_date) AS last_date,
					MIN(cost_complete) AS cost_complete, MAX(customer_id) AS customer_id
				FROM {$this->db->prefix}nsolml_order_analytics
				WHERE customer_key = %s AND is_base_currency = 1",
				$key
			)
		);

		if ( ! $row || 0 === (int) $row->orders ) {
			return null;
		}

		return [
			'orders'        => (int) $row->orders,
			'revenue'       => round( (float) $row->revenue, 4 ),
			'profit'        => round( (float) $row->profit, 4 ),
			'first_date'    => (string) $row->first_date,
			'last_date'     => (string) $row->last_date,
			'cost_complete' => 1 === (int) $row->cost_complete,
			'customer_id'   => (int) $row->customer_id,
		];
	}

	/**
	 * Calculate all CLV figures for a customer key (no storage).
	 *
	 * @param string $key Customer key.
	 * @return array|null
	 */
	public function calculate_for_key( string $key ): ?array {
		$t = $this->get_ledger_totals( $key );
		if ( null === $t ) {
			return null;
		}

		$aov          = $t['revenue'] / $t['orders'];
		$today        = new \DateTimeImmutable( current_time( 'Y-m-d' ) );
		$first        = new \DateTimeImmutable( $t['first_date'] );
		$last         = new \DateTimeImmutable( $t['last_date'] );
		$observed     = max( self::MIN_OBSERVED_DAYS, (int) $first->diff( $today )->days );
		$estimated    = $t['orders'] >= 2 ? $aov * ( $t['orders'] / $observed ) * $this->observation_period : 0.0;
		$days_between = $t['orders'] >= 2 ? round( $first->diff( $last )->days / ( $t['orders'] - 1 ), 2 ) : null;

		return [
			'customer_key'        => $key,
			'customer_id'         => $t['customer_id'],
			'total_orders'        => $t['orders'],
			'total_revenue'       => $t['revenue'],
			'total_profit'        => $t['profit'],
			'profit_complete'     => $t['cost_complete'],
			'average_order_value' => round( $aov, 4 ),
			'first_order_date'    => $t['first_date'],
			'last_order_date'     => $t['last_date'],
			'days_between_orders' => $days_between,
			'clv_historical'      => $t['revenue'],
			'clv_estimated'       => round( max( 0.0, $estimated ), 2 ),
			'segment'             => $this->segment_customer( $t['revenue'], $t['orders'], $t['last_date'] ),
		];
	}

	/**
	 * Recalculate and store (or delete, when no counted orders remain) the
	 * analytics row for a customer key.
	 *
	 * @param string $key Customer key.
	 * @return array|null
	 */
	public function calculate_and_store_for_key( string $key ): ?array {
		$table = $this->db->prefix . 'nsolml_customer_analytics';
		$r     = $this->calculate_for_key( $key );

		if ( null === $r ) {
			$this->db->delete( $table, [ 'customer_key' => $key ], [ '%s' ] );
			return null;
		}

		$row = [
			'customer_key'        => $key,
			'customer_id'         => $r['customer_id'],
			'guest_email_hash'    => $r['customer_id'] > 0 ? null : $key,
			'total_orders'        => $r['total_orders'],
			'total_revenue'       => $r['total_revenue'],
			'total_profit'        => $r['total_profit'],
			'average_order_value' => $r['average_order_value'],
			'first_order_date'    => $r['first_order_date'],
			'last_order_date'     => $r['last_order_date'],
			'days_between_orders' => $r['days_between_orders'],
			'clv_historical'      => $r['clv_historical'],
			'clv_estimated'       => $r['clv_estimated'],
			'segment'             => $r['segment'],
			'profit_complete'     => $r['profit_complete'] ? 1 : 0,
			'updated_at'          => current_time( 'mysql' ),
		];

		$id = $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE customer_key = %s', $table, $key ) );

		if ( $id ) {
			$this->db->update( $table, $row, [ 'id' => (int) $id ] );
		} else {
			$this->db->insert( $table, $row );
		}

		return $r;
	}

	/**
	 * Recalculate a set of customer keys (called after orders are synced).
	 *
	 * @param string[] $keys Customer keys.
	 * @return void
	 */
	public function refresh_keys( array $keys ): void {
		foreach ( array_unique( array_filter( $keys ) ) as $key ) {
			$this->calculate_and_store_for_key( (string) $key );
		}
	}

	/**
	 * Rebuild one chunk of customers from the ledger.
	 *
	 * @param string $after_key Resume after this key.
	 * @param int    $limit     Customers per chunk.
	 * @return string Next resume key, or '' when finished.
	 */
	public function rebuild_chunk( string $after_key = '', int $limit = 500 ): string {
		$keys = (array) $this->db->get_col(
			$this->db->prepare(
				"SELECT DISTINCT customer_key FROM {$this->db->prefix}nsolml_order_analytics
				WHERE customer_key > %s ORDER BY customer_key ASC LIMIT %d",
				$after_key,
				$limit
			)
		);

		$this->refresh_keys( $keys );

		return count( $keys ) < $limit ? '' : (string) end( $keys );
	}

	/**
	 * Schedule a full rebuild of customer analytics in the background.
	 *
	 * @return void
	 */
	public static function schedule_rebuild(): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::REBUILD_HOOK, null, self::GROUP );
		}
		as_schedule_single_action( time() + 15, self::REBUILD_HOOK, [ '' ], self::GROUP );
	}

	/**
	 * Segment a customer based on CLV and behavior.
	 *
     * Segments:
	 *   VIP: Top 5% by CLV
	 *   High-Value: Top 5-20% by CLV
	 *   Loyal: ≥5 orders, ordered within last 30 days
	 *   New: First order within last 30 days
	 *   At-Risk: Last order >30 days ago, but <90 days
	 *   Inactive: Last order >90 days ago
	 *   One-Time Purchaser: Exactly 1 order
	 *
     * @param float $clv_historical Historical CLV.
     * @param int   $total_orders   Total order count.
     * @param string|null $last_order_date Last order date (Y-m-d).
     * @return string Segment key.
	 */
	public function segment_customer( float $clv_historical, int $total_orders, ?string $last_order_date = null ): string {
		// One-time purchaser.
		if ( $total_orders === 1 ) {
			return 'one_time';
		}

		// Inactive: no order in last 90 days.
		if ( $last_order_date ) {
			$last_ts = strtotime( $last_order_date );
			$now_ts = current_time( 'timestamp' );
			$days_since = ($now_ts - $last_ts) / 86400;

			if ( $days_since > 90 ) {
				return 'inactive';
			}

			if ( $days_since > 30 && $days_since <= 90 ) {
				return 'at_risk';
			}

			if ( $days_since <= 30 && $total_orders >= 5 ) {
				return 'loyal';
			}
		}

		// New customer: first order within last 30 days.
		if ( $last_order_date && $total_orders > 1 ) {
			$last_ts = strtotime( $last_order_date );
			$now_ts = current_time( 'timestamp' );
			$days_since = ($now_ts - $last_ts) / 86400;

			if ( $days_since <= 30 ) {
				return 'new';
			}
		}

		// VIP / High-Value based on CLV.
		if ( $clv_historical >= 1000 ) {
			return 'vip';
		} elseif ( $clv_historical >= 300 ) {
			return 'high_value';
		}

		return 'new';
	}

	/**
	 * Get segment labels for display.
	 *
     * @return array
	 */
	public static function get_segment_labels(): array {
		return [
			'vip'         => __( 'VIP Customers', 'nsol-margin-ledger-for-woocommerce' ),
			'high_value'  => __( 'High-Value Customers', 'nsol-margin-ledger-for-woocommerce' ),
			'loyal'       => __( 'Loyal Customers', 'nsol-margin-ledger-for-woocommerce' ),
			'new'         => __( 'New Customers', 'nsol-margin-ledger-for-woocommerce' ),
			'at_risk'     => __( 'At-Risk Customers', 'nsol-margin-ledger-for-woocommerce' ),
			'inactive'    => __( 'Inactive Customers', 'nsol-margin-ledger-for-woocommerce' ),
			'one_time'    => __( 'One-Time Purchasers', 'nsol-margin-ledger-for-woocommerce' ),
		];
	}

}

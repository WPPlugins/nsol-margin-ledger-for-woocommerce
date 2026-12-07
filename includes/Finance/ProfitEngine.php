<?php
/**
 * NSOL Margin Ledger for WooCommerce - Profit Engine
 *
 * Deterministic, auditable per-order and per-range financial calculations.
 *
 * ── Formulas (all amounts exclude tax unless tax_treatment = include) ─────────
 *
 *   product_sales     = Σ line subtotal (before coupons)
 *   discounts         = Σ (line subtotal − line total) + |negative fee lines|
 *   shipping_revenue  = shipping charged            (0 when shipping is pass-through)
 *   fee_revenue       = Σ positive fee lines
 *   gross_revenue     = product_sales + shipping_revenue + fee_revenue (+ tax when included)
 *   refunds           = Σ refunds (tax-exclusive; refunded shipping removed when pass-through)
 *   net_revenue       = gross_revenue − refunds − discounts   (discounts kept out of this
 *                       line and charged as an expense when discount_treatment = expense)
 *   cogs              = Σ unit_cost × (qty − refunded qty)     (refunded qty kept when
 *                       refund_cogs_treatment = keep, i.e. goods not returned to stock)
 *   gross_profit      = net_revenue − cogs
 *   operating_exp.    = shipping_cost + payment_fees + order-linked recorded expenses
 *                       (+ discounts when discount_treatment = expense)
 *   net_profit        = gross_profit − operating_expenses      (per order: contribution)
 *   range net profit  = Σ order net_profit − overhead expenses (recorded, not order-linked)
 *   profit_margin     = net_profit / net_revenue × 100         (null when net_revenue ≤ 0)
 *
 * Tax collected is reported separately and never counted as revenue by default.
 * A line with no recorded unit cost marks the order cost_complete = false; its
 * profit is then an upper bound and must be shown as incomplete.
 * Orders in a currency other than the store base currency are never summed with
 * base-currency orders (no conversion source is configured).
 *
 * @package   NSOL\MarginLedger\Finance
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Finance;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\ProductRepository;

/**
 * Class ProfitEngine
 */
class ProfitEngine {

	/**
	 * Option holding financial settings.
	 */
	const OPTION = 'nsolml_financial_settings';

	/**
	 * Default financial settings.
	 */
	const DEFAULTS = [
		'accounting_model'      => 'order_based',      // order_based (date created) | cash (date paid).
		'tax_treatment'         => 'exclude',          // exclude (liability) | include (counted as revenue).
		'shipping_treatment'    => 'revenue',          // revenue | pass_through (shipping charged and costs excluded).
		'discount_treatment'    => 'revenue_reduction', // revenue_reduction | expense.
		'refund_cogs_treatment' => 'reverse',          // reverse (refunded goods restocked) | keep.
		'payment_fee_source'    => 'gateway',          // gateway (order meta + estimate rules) | none.
		'payment_fee_rules'     => [],                 // gateway_id => [ 'percent' => float, 'fixed' => float ].
		'counted_statuses'      => [ 'completed', 'processing', 'on-hold', 'refunded' ],
	];

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Product repository.
	 *
	 * @var ProductRepository
	 */
	private ProductRepository $product_repository;

	/**
	 * Effective settings.
	 *
	 * @var array
	 */
	private array $settings;

	/**
	 * Per-request unit cost cache.
	 *
	 * @var array<string, float|null>
	 */
	private array $cost_cache = [];

	/**
	 * Constructor.
	 *
	 * @param ProductRepository $product_repository Product repository.
	 * @param array             $settings           Financial settings (merged over defaults).
	 */
	public function __construct( ProductRepository $product_repository, array $settings = [] ) {
		global $wpdb;
		$this->db                 = $wpdb;
		$this->product_repository = $product_repository;
		$this->settings           = self::normalize_settings( $settings );
	}

	/**
	 * Load settings from the database.
	 *
	 * @return array
	 */
	public static function load_settings(): array {
		$stored = get_option( self::OPTION, [] );
		return self::normalize_settings( is_array( $stored ) ? $stored : [] );
	}

	/**
	 * Merge settings over defaults and map legacy values.
	 *
	 * @param array $settings Raw settings.
	 * @return array
	 */
	public static function normalize_settings( array $settings ): array {
		$s = array_merge( self::DEFAULTS, $settings );

		// Legacy values from the earlier settings shape.
		if ( 'include' === $s['shipping_treatment'] ) {
			$s['shipping_treatment'] = 'revenue';
		} elseif ( 'exclude' === $s['shipping_treatment'] ) {
			$s['shipping_treatment'] = 'pass_through';
		}

		$s['counted_statuses'] = array_values(
			array_filter(
				array_map(
					static fn( $status ) => preg_replace( '/^wc-/', '', (string) $status ),
					(array) $s['counted_statuses']
				)
			)
		);
		$s['payment_fee_rules'] = is_array( $s['payment_fee_rules'] ) ? $s['payment_fee_rules'] : [];

		return $s;
	}

	/**
	 * Effective settings.
	 *
	 * @return array
	 */
	public function get_settings(): array {
		return $this->settings;
	}

	/**
	 * Statuses (without wc- prefix) whose orders count toward analytics.
	 *
	 * @return string[]
	 */
	public function get_counted_statuses(): array {
		return $this->settings['counted_statuses'];
	}

	/**
	 * Whether an order counts toward analytics.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public function is_counted( \WC_Order $order ): bool {
		return in_array( $order->get_status(), $this->settings['counted_statuses'], true )
			&& null !== $this->get_report_date( $order );
	}

	/**
	 * The local (site timezone) date an order is reported on, or null when it
	 * has no date under the active accounting model (e.g. unpaid in cash mode).
	 *
	 * Refunds are attributed to the order's report date, not the refund date.
	 *
	 * @param \WC_Order $order Order.
	 * @return string|null Y-m-d.
	 */
	public function get_report_date( \WC_Order $order ): ?string {
		if ( 'cash' === $this->settings['accounting_model'] ) {
			$date = $order->get_date_paid() ?: $order->get_date_completed();
		} else {
			$date = $order->get_date_created();
		}

		return $date ? $date->date( 'Y-m-d' ) : null; // WC_DateTime::date() uses the site timezone.
	}

	/**
	 * Calculate the full financial breakdown of one order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public function calculate_order_financials( \WC_Order $order ): array {
		$s                 = $this->settings;
		$include_tax       = 'include' === $s['tax_treatment'];
		$shipping_revenue_ = 'revenue' === $s['shipping_treatment'];
		$cost_date         = $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$base_currency     = get_woocommerce_currency();
		$currency          = $order->get_currency() ?: $base_currency;

		// ── Line items ──────────────────────────────────────────────────────
		$items         = [];
		$product_sales = 0.0;
		$discounts     = 0.0;
		$items_sold    = 0;
		$cogs          = 0.0;
		$cost_complete = true;

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$qty          = (int) $item->get_quantity();
			$qty_refunded = (int) abs( (float) $order->get_qty_refunded_for_item( $item_id ) );
			$subtotal     = (float) $item->get_subtotal();
			$total        = (float) $item->get_total();
			$line_refund  = (float) abs( (float) $order->get_total_refunded_for_item( $item_id ) );

			if ( $include_tax ) {
				$subtotal    += (float) $item->get_subtotal_tax();
				$total       += (float) $item->get_total_tax();
				$line_refund += (float) abs( (float) $this->get_tax_refunded_for_item( $order, (int) $item_id ) );
			}

			$product_id   = (int) $item->get_product_id();
			$variation_id = (int) $item->get_variation_id();
			$unit_cost    = $product_id ? $this->get_unit_cost( $product_id, $variation_id, $cost_date ) : null;

			$cost_qty = 'reverse' === $s['refund_cogs_treatment'] ? max( 0, $qty - $qty_refunded ) : $qty;
			$line_cogs = null === $unit_cost ? 0.0 : $unit_cost * $cost_qty;

			if ( null === $unit_cost && $cost_qty > 0 ) {
				$cost_complete = false;
			}

			$product_sales += $subtotal;
			$discounts     += $subtotal - $total;
			$items_sold    += max( 0, $qty - $qty_refunded );
			$cogs          += $line_cogs;

			$items[] = [
				'order_item_id'     => (int) $item_id,
				'product_id'        => $product_id,
				'variation_id'      => $variation_id,
				'quantity'          => $qty,
				'quantity_refunded' => $qty_refunded,
				'revenue'           => round( $total, 4 ),
				'refunds'           => round( $line_refund, 4 ),
				'unit_cost'         => null === $unit_cost ? null : round( $unit_cost, 4 ),
				'cogs'              => round( $line_cogs, 4 ),
			];
		}

		// ── Fees (positive = revenue, negative = discount) ──────────────────
		$fee_revenue = 0.0;
		foreach ( $order->get_items( 'fee' ) as $fee ) {
			$amount = (float) $fee->get_total() + ( $include_tax ? (float) $fee->get_total_tax() : 0.0 );
			if ( $amount >= 0 ) {
				$fee_revenue += $amount;
			} else {
				$discounts += abs( $amount );
			}
		}

		// ── Shipping, tax, refunds ──────────────────────────────────────────
		$shipping_charged = (float) $order->get_shipping_total() + ( $include_tax ? (float) $order->get_shipping_tax() : 0.0 );
		$shipping_revenue = $shipping_revenue_ ? $shipping_charged : 0.0;

		$tax_total      = (float) $order->get_total_tax();
		$tax_refunded   = (float) abs( (float) $order->get_total_tax_refunded() );
		$tax_collected  = max( 0.0, $tax_total - $tax_refunded );

		$refunds_gross = 0.0;
		$refunds_tax   = 0.0;
		foreach ( $order->get_refunds() as $refund ) {
			$refunds_gross += abs( (float) $refund->get_total() );
			$refunds_tax   += abs( (float) $refund->get_total_tax() );
		}
		$refunds = $include_tax ? $refunds_gross : $refunds_gross - $refunds_tax;

		if ( ! $shipping_revenue_ ) {
			// Shipping is not revenue, so refunded shipping is not a revenue deduction.
			$refunds -= (float) abs( (float) $order->get_total_shipping_refunded() );
		}
		$refunds = max( 0.0, $refunds );

		$gross_revenue = $product_sales + $shipping_revenue + $fee_revenue;
		$net_revenue   = $gross_revenue - $refunds;
		if ( 'revenue_reduction' === $s['discount_treatment'] ) {
			$net_revenue -= $discounts;
		}

		// ── Costs ───────────────────────────────────────────────────────────
		$shipping_cost  = $shipping_revenue_ ? $this->get_order_shipping_cost( $order ) : 0.0;
		[ $payment_fees, $fees_estimated ] = $this->get_order_payment_fees( $order, $currency );
		$order_expenses = $this->get_order_linked_expenses( (int) $order->get_id(), $currency );

		$gross_profit       = $net_revenue - $cogs;
		$operating_expenses = $shipping_cost + $payment_fees + $order_expenses;
		if ( 'expense' === $s['discount_treatment'] ) {
			$operating_expenses += $discounts;
		}
		$net_profit = $gross_profit - $operating_expenses;

		return [
			// Keys kept for existing consumers.
			'gross_revenue'       => round( $gross_revenue, 4 ),
			'net_revenue'         => round( $net_revenue, 4 ),
			'total_products_sold' => $items_sold,
			'total_cogs'          => round( $cogs, 4 ),
			'gross_profit'        => round( $gross_profit, 4 ),
			'operating_expenses'  => round( $operating_expenses, 4 ),
			'net_profit'          => round( $net_profit, 4 ),
			'tax_collected'       => round( $tax_collected, 4 ),
			'shipping_revenue'    => round( $shipping_revenue, 4 ),
			'shipping_cost'       => round( $shipping_cost, 4 ),
			'payment_fees'        => round( $payment_fees, 4 ),
			'refunds'             => round( $refunds, 4 ),
			// Added detail.
			'product_sales'       => round( $product_sales, 4 ),
			'discounts'           => round( $discounts, 4 ),
			'fee_revenue'         => round( $fee_revenue, 4 ),
			'order_expenses'      => round( $order_expenses, 4 ),
			'profit_margin'       => $this->calculate_margin( $net_profit, $net_revenue ),
			'cost_complete'       => $cost_complete,
			'fees_estimated'      => $fees_estimated,
			'currency'            => $currency,
			'is_base_currency'    => strtoupper( $currency ) === strtoupper( $base_currency ),
			'items'               => $items,
		];
	}

	/**
	 * Aggregate financials for a local date range (inclusive), base currency only.
	 *
	 * @param string $start_date Y-m-d.
	 * @param string $end_date   Y-m-d.
	 * @return array
	 */
	public function calculate_range_financials( string $start_date, string $end_date ): array {
		$table = $this->db->prefix . 'nsolml_analytics_daily';

		$row = $this->db->get_row(
			$this->db->prepare(
				'SELECT
					SUM(gross_revenue) AS gross_revenue, SUM(net_revenue) AS net_revenue,
					SUM(total_orders) AS total_orders, SUM(total_products_sold) AS total_products_sold,
					SUM(total_cogs) AS total_cogs, SUM(gross_profit) AS gross_profit,
					SUM(operating_expenses) AS operating_expenses, SUM(net_profit) AS net_profit,
					SUM(tax_collected) AS tax_collected, SUM(shipping_revenue) AS shipping_revenue,
					SUM(shipping_cost) AS shipping_cost, SUM(payment_fees) AS payment_fees,
					SUM(refunds) AS refunds, SUM(discounts) AS discounts, SUM(order_expenses) AS order_expenses,
					SUM(incomplete_cost_orders) AS incomplete_cost_orders,
					SUM(foreign_currency_orders) AS foreign_currency_orders
				FROM %i
				WHERE date >= %s AND date <= %s', $table, $start_date, $end_date )
		);

		$overhead = $this->get_overhead_expenses( $start_date, $end_date );

		if ( ! $row || null === $row->total_orders ) {
			$result                       = $this->empty_range_financials();
			$result['overhead_expenses']  = $overhead;
			$result['operating_expenses'] = $overhead;
			$result['net_profit']         = -$overhead;
			$result['profit_margin']      = null;
			return $result;
		}

		$net_revenue        = (float) $row->net_revenue;
		$operating_expenses = (float) $row->operating_expenses + $overhead;
		$net_profit         = (float) $row->net_profit - $overhead;
		$incomplete         = (int) $row->incomplete_cost_orders;

		return [
			'gross_revenue'           => round( (float) $row->gross_revenue, 4 ),
			'net_revenue'             => round( $net_revenue, 4 ),
			'total_orders'            => (int) $row->total_orders,
			'total_products_sold'     => (int) $row->total_products_sold,
			'total_cogs'              => round( (float) $row->total_cogs, 4 ),
			'gross_profit'            => round( (float) $row->gross_profit, 4 ),
			'operating_expenses'      => round( $operating_expenses, 4 ),
			'net_profit'              => round( $net_profit, 4 ),
			'profit_margin'           => $this->calculate_margin( $net_profit, $net_revenue ),
			'tax_collected'           => round( (float) $row->tax_collected, 4 ),
			'shipping_revenue'        => round( (float) $row->shipping_revenue, 4 ),
			'shipping_cost'           => round( (float) $row->shipping_cost, 4 ),
			'payment_fees'            => round( (float) $row->payment_fees, 4 ),
			'refunds'                 => round( (float) $row->refunds, 4 ),
			'discounts'               => round( (float) $row->discounts, 4 ),
			'order_expenses'          => round( (float) $row->order_expenses, 4 ),
			'overhead_expenses'       => round( $overhead, 4 ),
			'incomplete_cost_orders'  => $incomplete,
			'foreign_currency_orders' => (int) $row->foreign_currency_orders,
			'profit_complete'         => 0 === $incomplete,
			'currency'                => get_woocommerce_currency(),
		];
	}

	/**
	 * Profit margin as a percentage, or null when revenue is not positive.
	 *
	 * @param float $profit  Profit.
	 * @param float $revenue Revenue.
	 * @return float|null
	 */
	public function calculate_margin( float $profit, float $revenue ): ?float {
		if ( $revenue <= 0 ) {
			return null;
		}
		return round( ( $profit / $revenue ) * 100, 2 );
	}

	/**
	 * Unit cost effective on a date; variations fall back to the parent's cost.
	 * Returns null when no cost has been recorded (0 is a valid recorded cost).
	 *
	 * @param int    $product_id   Parent product ID.
	 * @param int    $variation_id Variation ID or 0.
	 * @param string $date         Y-m-d.
	 * @return float|null
	 */
	public function get_unit_cost( int $product_id, int $variation_id, string $date ): ?float {
		$key = "{$product_id}:{$variation_id}:{$date}";
		if ( array_key_exists( $key, $this->cost_cache ) ) {
			return $this->cost_cache[ $key ];
		}

		$cost = null;
		if ( $variation_id > 0 ) {
			$cost = $this->lookup_cost( $product_id, $variation_id, $date );
		}
		if ( null === $cost ) {
			$cost = $this->lookup_cost( $product_id, 0, $date );
		}

		$this->cost_cache[ $key ] = $cost;
		return $cost;
	}

	/**
	 * Clear the per-request cost cache (after costs change).
	 *
	 * @return void
	 */
	public function flush_cost_cache(): void {
		$this->cost_cache = [];
	}

	/**
	 * Raw cost lookup for one product/variation row.
	 *
	 * @param int    $product_id   Product ID.
	 * @param int    $variation_id Variation ID (0 = product-level cost).
	 * @param string $date         Y-m-d.
	 * @return float|null
	 */
	private function lookup_cost( int $product_id, int $variation_id, string $date ): ?float {
		$table = $this->db->prefix . 'nsolml_product_costs';

		$cost = $this->db->get_var(
			$this->db->prepare(
				'SELECT cost_amount FROM %i
				WHERE product_id = %d
				AND IFNULL(variation_id, 0) = %d
				AND effective_from <= %s
				AND (effective_to IS NULL OR effective_to >= %s)
				ORDER BY effective_from DESC
				LIMIT 1', $table, $product_id, $variation_id, $date, $date )
		);

		return null === $cost ? null : (float) $cost;
	}

	/**
	 * Tax refunded for one line item.
	 *
	 * @param \WC_Order $order   Order.
	 * @param int       $item_id Item ID.
	 * @return float
	 */
	private function get_tax_refunded_for_item( \WC_Order $order, int $item_id ): float {
		$total = 0.0;
		foreach ( $order->get_taxes() as $tax_item ) {
			$total += (float) $order->get_tax_refunded_for_item( $item_id, $tax_item->get_rate_id() );
		}
		return $total;
	}

	/**
	 * Store-paid shipping cost recorded on the order (0 when not recorded).
	 *
	 * @param \WC_Order $order Order.
	 * @return float
	 */
	private function get_order_shipping_cost( \WC_Order $order ): float {
		$cost = $order->get_meta( '_nsolml_shipping_cost', true );
		if ( '' === $cost || null === $cost ) {
			$cost = $order->get_meta( '_shipping_cost', true ); // Legacy key.
		}

		return (float) apply_filters( 'nsolml_order_shipping_cost', max( 0.0, (float) $cost ), $order );
	}

	/**
	 * Payment processing fees in the order currency.
	 *
	 * Order: explicit _nsolml_payment_fee → gateway-recorded fee → configured
	 * estimate rule (flagged as estimated) → 0.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $currency Order currency.
	 * @return array{0: float, 1: bool} [fee, is_estimated]
	 */
	private function get_order_payment_fees( \WC_Order $order, string $currency ): array {
		if ( 'gateway' !== $this->settings['payment_fee_source'] ) {
			return [ 0.0, false ];
		}

		$fee = $this->get_recorded_gateway_fee( $order, $currency );
		$fee = apply_filters( 'nsolml_order_payment_fee', $fee, $order );

		if ( null !== $fee ) {
			return [ max( 0.0, (float) $fee ), false ];
		}

		$rules = $this->settings['payment_fee_rules'][ $order->get_payment_method() ] ?? null;
		if ( is_array( $rules ) && (float) $order->get_total() > 0 ) {
			$estimate = (float) $order->get_total() * ( (float) ( $rules['percent'] ?? 0 ) / 100 ) + (float) ( $rules['fixed'] ?? 0 );
			return [ round( max( 0.0, $estimate ), 4 ), true ];
		}

		return [ 0.0, false ];
	}

	/**
	 * Fee recorded by a known gateway integration, in the order currency.
	 * Returns null when nothing usable is recorded.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $currency Order currency.
	 * @return float|null
	 */
	private function get_recorded_gateway_fee( \WC_Order $order, string $currency ): ?float {
		$explicit = $order->get_meta( '_nsolml_payment_fee', true );
		if ( '' !== $explicit && null !== $explicit ) {
			return (float) $explicit;
		}

		// WooCommerce Stripe Gateway (fee is in the Stripe balance currency).
		$stripe_fee = $order->get_meta( '_stripe_fee', true );
		if ( '' !== $stripe_fee && null !== $stripe_fee ) {
			$stripe_currency = (string) $order->get_meta( '_stripe_currency', true );
			if ( '' === $stripe_currency || strtoupper( $stripe_currency ) === strtoupper( $currency ) ) {
				return (float) $stripe_fee;
			}
		}

		// WooCommerce PayPal Payments.
		$ppcp = $order->get_meta( '_ppcp_paypal_fees', true );
		if ( is_array( $ppcp ) && isset( $ppcp['paypal_fee']['value'] ) ) {
			$fee_currency = (string) ( $ppcp['paypal_fee']['currency_code'] ?? '' );
			if ( '' === $fee_currency || strtoupper( $fee_currency ) === strtoupper( $currency ) ) {
				return (float) $ppcp['paypal_fee']['value'];
			}
		}

		// Legacy PayPal Standard.
		$paypal_std = $order->get_meta( 'PayPal Transaction Fee', true );
		if ( '' !== $paypal_std && null !== $paypal_std ) {
			return (float) $paypal_std;
		}

		return null;
	}

	/**
	 * Recorded expenses explicitly linked to this order, in the order currency.
	 * (Order-linked expenses are excluded from overhead, so they count once.)
	 *
	 * @param int    $order_id Order ID.
	 * @param string $currency Order currency.
	 * @return float
	 */
	private function get_order_linked_expenses( int $order_id, string $currency ): float {
		if ( $order_id <= 0 ) {
			return 0.0;
		}

		return (float) $this->db->get_var(
			$this->db->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$this->db->prefix}nsolml_expenses WHERE order_id = %d AND currency = %s",
				$order_id,
				$currency
			)
		);
	}

	/**
	 * Recorded overhead (not order-linked) expenses in the base currency.
	 *
	 * @param string $start_date Y-m-d.
	 * @param string $end_date   Y-m-d.
	 * @return float
	 */
	public function get_overhead_expenses( string $start_date, string $end_date ): float {
		return round(
			(float) $this->db->get_var(
				$this->db->prepare(
					"SELECT COALESCE(SUM(amount), 0) FROM {$this->db->prefix}nsolml_expenses
					WHERE (order_id IS NULL OR order_id = 0) AND currency = %s AND expense_date >= %s AND expense_date <= %s",
					get_woocommerce_currency(),
					$start_date,
					$end_date
				)
			),
			4
		);
	}

	/**
	 * Zeroed range result.
	 *
	 * @return array
	 */
	private function empty_range_financials(): array {
		return [
			'gross_revenue'           => 0.0,
			'net_revenue'             => 0.0,
			'total_orders'            => 0,
			'total_products_sold'     => 0,
			'total_cogs'              => 0.0,
			'gross_profit'            => 0.0,
			'operating_expenses'      => 0.0,
			'net_profit'              => 0.0,
			'profit_margin'           => null,
			'tax_collected'           => 0.0,
			'shipping_revenue'        => 0.0,
			'shipping_cost'           => 0.0,
			'payment_fees'            => 0.0,
			'refunds'                 => 0.0,
			'discounts'               => 0.0,
			'order_expenses'          => 0.0,
			'overhead_expenses'       => 0.0,
			'incomplete_cost_orders'  => 0,
			'foreign_currency_orders' => 0,
			'profit_complete'         => true,
			'currency'                => get_woocommerce_currency(),
		];
	}

}

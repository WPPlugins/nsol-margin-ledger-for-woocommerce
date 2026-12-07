<?php
/**
 * NSOL Margin Ledger for WooCommerce - Aggregator
 *
 * Keeps derived analytics in step with WooCommerce orders.
 *
 * Design (idempotent, incremental):
 *   1. sync_order() recalculates ONE order and REPLACES its row in the
 *      per-order ledger (nsolml_order_analytics + nsolml_order_item_analytics).
 *      Uncounted, trashed or deleted orders are removed from the ledger.
 *   2. Every local date the order touched (old and new report date) is marked
 *      dirty, and rebuild_day() recomputes that day's totals from the ledger.
 *
 * Re-syncing an order any number of times therefore yields the same totals,
 * and a new order/refund only rebuilds one or two days, never all history.
 *
 * @package   NSOL\MarginLedger\Analytics
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Analytics;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\OrderRepository;
use NSOL\MarginLedger\Database\ProductRepository;
use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class Aggregator
 */
class Aggregator {

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Order repository.
	 *
	 * @var OrderRepository
	 */
	private OrderRepository $order_repository;

	/**
	 * Product repository.
	 *
	 * @var ProductRepository
	 */
	private ProductRepository $product_repository;

	/**
	 * Profit engine.
	 *
	 * @var ProfitEngine
	 */
	private ProfitEngine $profit_engine;

	/**
	 * Cache.
	 *
	 * @var CacheManager
	 */
	private CacheManager $cache;

	/**
	 * Nesting depth of deferred-rebuild batches.
	 *
	 * @var int
	 */
	private int $defer_depth = 0;

	/**
	 * Dates whose totals must be rebuilt.
	 *
	 * @var array<string, bool>
	 */
	private array $dirty_dates = [];

	/**
	 * Customer keys whose customer analytics must be refreshed.
	 *
	 * @var array<string, bool>
	 */
	private array $dirty_customers = [];

	/**
	 * Constructor.
	 *
	 * @param OrderRepository   $order_repository   Orders.
	 * @param ProductRepository $product_repository Products.
	 * @param ProfitEngine      $profit_engine      Profit engine.
	 * @param CacheManager      $cache              Cache.
	 */
	public function __construct(
		OrderRepository $order_repository,
		ProductRepository $product_repository,
		ProfitEngine $profit_engine,
		CacheManager $cache
	) {
		global $wpdb;
		$this->db                 = $wpdb;
		$this->order_repository   = $order_repository;
		$this->product_repository = $product_repository;
		$this->profit_engine      = $profit_engine;
		$this->cache              = $cache;
	}

	// ─────────────────────────────────────────────────────────────────────
	// Order sync
	// ─────────────────────────────────────────────────────────────────────

	/**
	 * Sync one order by ID (removes it from analytics if it no longer exists).
	 *
	 * @param int $order_id Order ID.
	 * @return bool True when the order is counted after the sync.
	 */
	public function sync_order_id( int $order_id ): bool {
		$order = $this->order_repository->get_order( $order_id );

		if ( null === $order ) {
			$this->remove_order( $order_id );
			return false;
		}

		return $this->aggregate_order( $order );
	}

	/**
	 * Recalculate one order and replace its ledger rows.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool True when the order is counted.
	 */
	public function aggregate_order( \WC_Order $order ): bool {
		$order_id = (int) $order->get_id();
		$old_date = $this->get_ledger_date( $order_id );
		$this->mark_customer_dirty( $this->get_ledger_customer_key( $order_id ) );

		if ( ! $this->profit_engine->is_counted( $order ) ) {
			$this->delete_ledger_rows( $order_id );
			$this->mark_dirty( $old_date );
			$this->maybe_flush();
			return false;
		}

		$date       = (string) $this->profit_engine->get_report_date( $order );
		$financials = $this->profit_engine->calculate_order_financials( $order );
		$customer   = $this->get_customer_identity( $order );

		$this->db->replace(
			$this->db->prefix . 'nsolml_order_analytics',
			[
				'order_id'           => $order_id,
				'report_date'        => $date,
				'order_status'       => $order->get_status(),
				'currency'           => $financials['currency'],
				'is_base_currency'   => $financials['is_base_currency'] ? 1 : 0,
				'customer_id'        => $customer['customer_id'],
				'customer_key'       => $customer['key'],
				'is_returning'       => $customer['key'] && $this->is_returning_customer( $order, $customer ) ? 1 : 0,
				'payment_method'     => substr( (string) $order->get_payment_method(), 0, 100 ),
				'items_sold'         => $financials['total_products_sold'],
				'product_sales'      => $financials['product_sales'],
				'discounts'          => $financials['discounts'],
				'shipping_revenue'   => $financials['shipping_revenue'],
				'fee_revenue'        => $financials['fee_revenue'],
				'gross_revenue'      => $financials['gross_revenue'],
				'refunds'            => $financials['refunds'],
				'net_revenue'        => $financials['net_revenue'],
				'tax_collected'      => $financials['tax_collected'],
				'cogs'               => $financials['total_cogs'],
				'gross_profit'       => $financials['gross_profit'],
				'shipping_cost'      => $financials['shipping_cost'],
				'payment_fees'       => $financials['payment_fees'],
				'order_expenses'     => $financials['order_expenses'],
				'operating_expenses' => $financials['operating_expenses'],
				'net_profit'         => $financials['net_profit'],
				'cost_complete'      => $financials['cost_complete'] ? 1 : 0,
				'fees_estimated'     => $financials['fees_estimated'] ? 1 : 0,
				'synced_at'          => current_time( 'mysql', true ),
			],
			[ '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%d', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%d', '%d', '%s' ]
		);

		$items_table = $this->db->prefix . 'nsolml_order_item_analytics';
		$this->db->delete( $items_table, [ 'order_id' => $order_id ], [ '%d' ] );

		foreach ( $financials['items'] as $item ) {
			$row = [
				'order_item_id'     => $item['order_item_id'],
				'order_id'          => $order_id,
				'report_date'       => $date,
				'product_id'        => $item['product_id'],
				'variation_id'      => $item['variation_id'],
				'quantity'          => $item['quantity'],
				'quantity_refunded' => $item['quantity_refunded'],
				'revenue'           => $item['revenue'],
				'refunds'           => $item['refunds'],
				'cogs'              => $item['cogs'],
			];
			$formats = [ '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%f', '%f', '%f' ];

			if ( null !== $item['unit_cost'] ) {
				$row['unit_cost'] = $item['unit_cost'];
				$formats[]        = '%f';
			}

			$this->db->replace( $items_table, $row, $formats );
		}

		$this->mark_dirty( $old_date );
		$this->mark_dirty( $date );
		$this->mark_customer_dirty( $customer['key'] );
		$this->maybe_flush();

		do_action( 'nsolml_order_aggregated', $order_id, $date, $financials );

		return true;
	}

	/**
	 * Remove an order from analytics.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function remove_order( int $order_id ): void {
		$old_date = $this->get_ledger_date( $order_id );
		$this->mark_customer_dirty( $this->get_ledger_customer_key( $order_id ) );
		$this->delete_ledger_rows( $order_id );
		$this->mark_dirty( $old_date );
		$this->maybe_flush();
	}

	/**
	 * Product data changed. Historical analytics depend only on orders and
	 * recorded costs, so only the cached (live inventory) reads go stale.
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public function aggregate_product( \WC_Product $product ): bool {
		$this->cache->flush_all();
		return true;
	}

	/**
	 * Re-sync a chunk of ledger orders containing a product or variation
	 * (after its cost changed).
	 *
	 * @param int $product_id Product or variation ID.
	 * @param int $after_id   Resume after this order ID.
	 * @param int $limit      Orders per chunk.
	 * @return int Next resume order ID, or 0 when finished.
	 */
	public function resync_product_orders( int $product_id, int $after_id = 0, int $limit = 200 ): int {
		$this->profit_engine->flush_cost_cache();

		$order_ids = array_map(
			'intval',
			(array) $this->db->get_col(
				$this->db->prepare(
					"SELECT DISTINCT order_id FROM {$this->db->prefix}nsolml_order_item_analytics
					WHERE (product_id = %d OR variation_id = %d) AND order_id > %d
					ORDER BY order_id ASC LIMIT %d",
					$product_id,
					$product_id,
					$after_id,
					$limit
				)
			)
		);

		if ( empty( $order_ids ) ) {
			return 0;
		}

		$this->sync_order_ids( $order_ids );

		return count( $order_ids ) < $limit ? 0 : (int) end( $order_ids );
	}

	/**
	 * Sync many orders, rebuilding each affected day once at the end.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return array{processed:int, errors:int}
	 */
	public function sync_order_ids( array $order_ids ): array {
		$processed = 0;
		$errors    = 0;

		$this->begin_batch();
		try {
			foreach ( $order_ids as $order_id ) {
				try {
					$this->sync_order_id( (int) $order_id );
					++$processed;
				} catch ( \Throwable $e ) {
					++$errors;
					\NSOL\MarginLedger\Core\Log::error( sprintf( 'Failed to sync order %d: %s', (int) $order_id, $e->getMessage() ) );
				}
			}
		} finally {
			$this->end_batch();
		}

		return [ 'processed' => $processed, 'errors' => $errors ];
	}

	/**
	 * Re-sync orders modified in the last N days (missed-hook safety net).
	 *
	 * @param int $days Look-back window in days.
	 * @return array{processed:int, errors:int}
	 */
	public function reconcile_recent( int $days = 2 ): array {
		$since  = time() - max( 1, $days ) * DAY_IN_SECONDS;
		$totals = [ 'processed' => 0, 'errors' => 0 ];
		$page   = 1;

		do {
			$ids = wc_get_orders(
				[
					'type'          => 'shop_order',
					'status'        => array_keys( wc_get_order_statuses() ),
					'date_modified' => '>=' . $since,
					'limit'         => 200,
					'page'          => $page,
					'orderby'       => 'ID',
					'order'         => 'ASC',
					'return'        => 'ids',
				]
			);
			$ids = is_array( $ids ) ? $ids : [];

			$result               = $this->sync_order_ids( $ids );
			$totals['processed'] += $result['processed'];
			$totals['errors']    += $result['errors'];
			++$page;
		} while ( count( $ids ) === 200 );

		return $totals;
	}

	// ─────────────────────────────────────────────────────────────────────
	// Day rebuild
	// ─────────────────────────────────────────────────────────────────────

	/**
	 * Recompute nsolml_analytics_daily and nsolml_product_analytics for one date
	 * from the ledger. Only base-currency orders are summed; others are counted
	 * in foreign_currency_orders.
	 *
	 * @param string $date Y-m-d.
	 * @return void
	 */
	public function rebuild_day( string $date ): void {
		$p      = $this->db->prefix;
		$ledger = "{$p}nsolml_order_analytics";
		$items  = "{$p}nsolml_order_item_analytics";

		$this->db->delete( "{$p}nsolml_analytics_daily", [ 'date' => $date ], [ '%s' ] );
		$this->db->delete( "{$p}nsolml_product_analytics", [ 'date' => $date ], [ '%s' ] );

		$this->db->query(
			$this->db->prepare(
				"INSERT INTO {$p}nsolml_analytics_daily
					(date, gross_revenue, net_revenue, total_orders, total_products_sold, total_cogs, gross_profit,
					 operating_expenses, net_profit, profit_margin, tax_collected, shipping_revenue, shipping_cost,
					 payment_fees, refunds, discounts, order_expenses, incomplete_cost_orders, foreign_currency_orders,
					 new_customers, returning_customers, updated_at, data_source)
				SELECT
					%s,
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN gross_revenue END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN net_revenue END), 0),
					SUM(is_base_currency = 1),
					GREATEST(0, COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN items_sold END), 0)),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN cogs END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN gross_profit END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN operating_expenses END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN net_profit END), 0),
					CASE WHEN SUM(CASE WHEN is_base_currency = 1 THEN net_revenue END) > 0
						THEN LEAST(9999999, GREATEST(-9999999, ROUND(
							SUM(CASE WHEN is_base_currency = 1 THEN net_profit END) * 100
							/ SUM(CASE WHEN is_base_currency = 1 THEN net_revenue END), 2)))
						ELSE 0 END,
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN tax_collected END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN shipping_revenue END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN shipping_cost END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN payment_fees END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN refunds END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN discounts END), 0),
					COALESCE(SUM(CASE WHEN is_base_currency = 1 THEN order_expenses END), 0),
					SUM(is_base_currency = 1 AND cost_complete = 0),
					SUM(is_base_currency = 0),
					COUNT(DISTINCT CASE WHEN is_base_currency = 1 AND is_returning = 0 AND customer_key <> '' THEN customer_key END),
					COUNT(DISTINCT CASE WHEN is_base_currency = 1 AND is_returning = 1 AND customer_key <> '' THEN customer_key END),
					%s,
					'woocommerce'
				FROM {$ledger}
				WHERE report_date = %s
				HAVING COUNT(*) > 0",
				$date,
				current_time( 'mysql' ),
				$date
			)
		);

		$reverse = 'reverse' === ( $this->profit_engine->get_settings()['refund_cogs_treatment'] ?? 'reverse' );
		$costed_qty = $reverse ? 'GREATEST(0, i.quantity - i.quantity_refunded)' : 'i.quantity';

		$this->db->query(
			$this->db->prepare(
				"INSERT INTO {$p}nsolml_product_analytics
					(product_id, variation_id, date, units_sold, revenue, cogs, gross_profit, profit_margin,
					 refunds, units_refunded, units_missing_cost, updated_at)
				SELECT
					i.product_id,
					NULLIF(i.variation_id, 0),
					%s,
					GREATEST(0, SUM(i.quantity - i.quantity_refunded)),
					SUM(i.revenue),
					SUM(i.cogs),
					SUM(i.revenue - i.refunds - i.cogs),
					CASE WHEN SUM(i.revenue - i.refunds) > 0
						THEN LEAST(9999999, GREATEST(-9999999, ROUND(SUM(i.revenue - i.refunds - i.cogs) * 100 / SUM(i.revenue - i.refunds), 2)))
						ELSE 0 END,
					SUM(i.refunds),
					GREATEST(0, SUM(i.quantity_refunded)),
					GREATEST(0, SUM(CASE WHEN i.unit_cost IS NULL THEN {$costed_qty} ELSE 0 END)),
					%s
				FROM {$items} i
				INNER JOIN {$ledger} o ON o.order_id = i.order_id AND o.is_base_currency = 1
				WHERE i.report_date = %s AND i.product_id > 0
				GROUP BY i.product_id, i.variation_id",
				$date,
				current_time( 'mysql' ),
				$date
			)
		);
	}

	// ─────────────────────────────────────────────────────────────────────
	// Batching
	// ─────────────────────────────────────────────────────────────────────

	/**
	 * Start deferring day rebuilds.
	 *
	 * @return void
	 */
	public function begin_batch(): void {
		++$this->defer_depth;
	}

	/**
	 * Stop deferring and rebuild dirty days.
	 *
	 * @return void
	 */
	public function end_batch(): void {
		$this->defer_depth = max( 0, $this->defer_depth - 1 );
		$this->maybe_flush();
	}

	/**
	 * Mark a date dirty.
	 *
	 * @param string|null $date Y-m-d.
	 * @return void
	 */
	private function mark_dirty( ?string $date ): void {
		if ( $date ) {
			$this->dirty_dates[ $date ] = true;
		}
	}

	/**
	 * Rebuild dirty days unless a batch is open.
	 *
	 * @return void
	 */
	private function maybe_flush(): void {
		if ( $this->defer_depth > 0 ) {
			return;
		}

		if ( ! empty( $this->dirty_dates ) ) {
			$dates             = array_keys( $this->dirty_dates );
			$this->dirty_dates = [];

			foreach ( $dates as $date ) {
				$this->rebuild_day( $date );
			}

			$this->cache->flush_all();
			do_action( 'nsolml_days_rebuilt', $dates );
		}

		if ( ! empty( $this->dirty_customers ) ) {
			$keys                  = array_keys( $this->dirty_customers );
			$this->dirty_customers = [];

			/**
			 * Customer keys whose orders changed; customer analytics listen here.
			 *
			 * @param string[] $keys Customer keys.
			 */
			do_action( 'nsolml_customers_changed', $keys );
		}
	}

	/**
	 * Mark a customer key dirty.
	 *
	 * @param string|null $key Customer key.
	 * @return void
	 */
	private function mark_customer_dirty( ?string $key ): void {
		if ( $key ) {
			$this->dirty_customers[ $key ] = true;
		}
	}

	/**
	 * Current ledger customer key for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return string|null
	 */
	private function get_ledger_customer_key( int $order_id ): ?string {
		$key = $this->db->get_var(
			$this->db->prepare( "SELECT customer_key FROM {$this->db->prefix}nsolml_order_analytics WHERE order_id = %d", $order_id )
		);
		return $key ? (string) $key : null;
	}

	// ─────────────────────────────────────────────────────────────────────
	// Helpers
	// ─────────────────────────────────────────────────────────────────────

	/**
	 * Current ledger report date for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return string|null
	 */
	private function get_ledger_date( int $order_id ): ?string {
		$date = $this->db->get_var(
			$this->db->prepare( "SELECT report_date FROM {$this->db->prefix}nsolml_order_analytics WHERE order_id = %d", $order_id )
		);
		return $date ? (string) $date : null;
	}

	/**
	 * Delete an order's ledger rows.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function delete_ledger_rows( int $order_id ): void {
		$this->db->delete( $this->db->prefix . 'nsolml_order_analytics', [ 'order_id' => $order_id ], [ '%d' ] );
		$this->db->delete( $this->db->prefix . 'nsolml_order_item_analytics', [ 'order_id' => $order_id ], [ '%d' ] );
	}

	/**
	 * Pseudonymous customer identity: registered customers by user ID, guests
	 * by normalised billing email. Only a SHA-256 hash is stored.
	 *
	 * @param \WC_Order $order Order.
	 * @return array{customer_id:int, email:string, key:string}
	 */
	private function get_customer_identity( \WC_Order $order ): array {
		$customer_id = (int) $order->get_customer_id();
		$email       = strtolower( trim( (string) $order->get_billing_email() ) );

		if ( $customer_id > 0 ) {
			$key = hash( 'sha256', 'user:' . $customer_id );
		} elseif ( '' !== $email ) {
			$key = hash( 'sha256', $email );
		} else {
			$key = '';
		}

		return [ 'customer_id' => $customer_id, 'email' => $email, 'key' => $key ];
	}

	/**
	 * Whether the customer has an earlier counted order (via the CRUD API, so
	 * it works with both HPOS and legacy storage).
	 *
	 * @param \WC_Order $order    Order.
	 * @param array     $customer Identity from get_customer_identity().
	 * @return bool
	 */
	private function is_returning_customer( \WC_Order $order, array $customer ): bool {
		$created = $order->get_date_created();
		if ( ! $created ) {
			return false;
		}

		$args = [
			'type'         => 'shop_order',
			'status'       => array_map( static fn( $s ) => 'wc-' . $s, $this->profit_engine->get_counted_statuses() ),
			'date_created' => '<' . $created->getTimestamp(),
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- excludes a single order (the current one) from a customer's order lookup.
			'exclude'      => [ $order->get_id() ],
			'limit'        => 1,
			'return'       => 'ids',
		];

		if ( $customer['customer_id'] > 0 ) {
			$args['customer_id'] = $customer['customer_id'];
		} else {
			$args['billing_email'] = $customer['email'];
		}

		$found = wc_get_orders( $args );

		return ! empty( $found );
	}

	/**
	 * Most recent daily rollup time.
	 *
	 * @return string|null
	 */
	public function get_last_updated(): ?string {
		return $this->db->get_var( "SELECT MAX(updated_at) FROM {$this->db->prefix}nsolml_analytics_daily" );
	}

	/**
	 * Sync status for diagnostics.
	 *
	 * @return array
	 */
	public function get_sync_status(): array {
		$last_updated = $this->get_last_updated();

		return [
			'synced'             => null !== $last_updated,
			'last_updated'       => $last_updated,
			'total_days'         => (int) $this->db->get_var( "SELECT COUNT(*) FROM {$this->db->prefix}nsolml_analytics_daily" ),
			'orders_in_ledger'   => (int) $this->db->get_var( "SELECT COUNT(*) FROM {$this->db->prefix}nsolml_order_analytics" ),
			'backfill_completed' => get_option( 'nsolml_backfill_completed_at' ) ?: null,
			'backfill_progress'  => \NSOL\MarginLedger\Sync\BackfillJob::get_progress(),
		];
	}
}

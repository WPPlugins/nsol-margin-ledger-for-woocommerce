<?php
/**
 * NSOL Margin Ledger for WooCommerce - Stock Analytics
 *
 * Stock velocity, days remaining, and inventory valuation calculations.
 *
 * @package   NSOL\MarginLedger\Inventory
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Inventory;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\ProductRepository;
use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class StockAnalytics
 *
 * Calculates stock velocity, days remaining, and inventory metrics.
 *
 * @package NSOL\MarginLedger\Inventory
 * @since   1.0.0
 */
class StockAnalytics {

	/**
	 * Global $wpdb instance.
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
	 * Profit engine.
	 *
     * @var ProfitEngine
	 */
	private ProfitEngine $profit_engine;

	/**
	 * StockAnalytics constructor.
	 *
     * @param ProductRepository $product_repository Product repository.
     * @param ProfitEngine      $profit_engine      Profit engine.
	 */
	public function __construct( ProductRepository $product_repository, ProfitEngine $profit_engine ) {
		global $wpdb;
		$this->db                 = $wpdb;
		$this->product_repository = $product_repository;
		$this->profit_engine      = $profit_engine;
	}

	/**
	 * Get stock analytics for a product.
	 *
     * @param int   $product_id   Product ID.
     * @param int|null $variation_id Variation ID.
     * @param string $period_days  Historical period in days (default: 30).
     * @return array
	 */
	public function get_product_stock_analytics( int $product_id, ?int $variation_id = null, string $period_days = '30' ): array {
		$analytics_table = $this->db->prefix . 'nsolml_product_analytics';
		$forecast_table = $this->db->prefix . 'nsolml_inventory_forecasts';

		$period = (int) $period_days;
		$end_date = wp_date( 'Y-m-d' );
		$start_date = wp_date( 'Y-m-d', strtotime( "-{$period} days" ) );

		// Get sales velocity from product analytics.
		$sales_data = $this->db->get_row( $this->db->prepare( '
			SELECT
				SUM(units_sold) as total_units_sold,
				COUNT(*) as days_with_sales,
				SUM(revenue) as total_revenue
			FROM %i
			WHERE product_id = %d
			AND IFNULL(variation_id, 0) = IFNULL(%d, 0)
			AND date >= %s AND date <= %s
		', $analytics_table, $product_id, $variation_id ?? 0, $start_date, $end_date ) );

		$total_units_sold = (float) ($sales_data->total_units_sold ?? 0.0);
		$days_with_sales = (int) ($sales_data->days_with_sales ?? 0);

		// Calculate average daily sales.
		// Exclude stockout days from the denominator (zero sales during stockout ≠ zero demand).
		$effective_days = max( $days_with_sales, 1 );
		$avg_daily_sales = $effective_days > 0 ? $total_units_sold / $effective_days : 0.0;

		// Get current stock.
		$product = $this->product_repository->get_product( $product_id );
		$current_stock = $product ? (int) $product->get_stock_quantity() : 0;

		// Calculate days remaining.
		$days_remaining = null;
		$stockout_date = null;
		$data_quality = 'insufficient';

		if ( $avg_daily_sales > 0 ) {
			$days_remaining = round( $current_stock / $avg_daily_sales, 2 );
			$stockout_date = wp_date( 'Y-m-d', strtotime( "+{$days_remaining} days" ) );

			// Determine data quality.
			if ( $period >= 90 && $days_with_sales >= $period * 0.8 ) {
				$data_quality = 'high';
			} elseif ( $period >= 30 && $days_with_sales >= $period * 0.5 ) {
				$data_quality = 'medium';
			} elseif ( $period >= 7 && $days_with_sales >= $period * 0.3 ) {
				$data_quality = 'low';
			} else {
				$data_quality = 'insufficient';
			}
		} elseif ( $total_units_sold === 0 ) {
			$data_quality = 'insufficient';
		}

		return [
			'product_id'         => $product_id,
			'variation_id'       => $variation_id,
			'current_stock'      => $current_stock,
			'avg_daily_sales'    => round( $avg_daily_sales, 4 ),
			'total_units_sold'   => (int) $total_units_sold,
			'days_remaining'     => $days_remaining,
			'stockout_date'      => $stockout_date,
			'data_quality'       => $data_quality,
			'days_with_sales'    => $days_with_sales,
			'period_days'        => $period,
			'total_revenue'      => round( (float) ($sales_data->total_revenue ?? 0.0), 2 ),
		];
	}

	/**
	 * Stock-managed products and variations (published), via the WooCommerce
	 * product CRUD API, in pages to bound memory.
	 *
	 * @param callable $callback Receives each \WC_Product.
	 * @return void
	 */
	private function each_stock_managed_product( callable $callback ): void {
		$page = 1;
		do {
			$products = wc_get_products(
				[
					'type'         => [ 'simple', 'variation' ],
					'status'       => 'publish',
					'manage_stock' => true,
					'limit'        => 200,
					'page'         => $page,
					'orderby'      => 'ID',
					'order'        => 'ASC',
				]
			);
			$products = is_array( $products ) ? $products : [];
			foreach ( $products as $product ) {
				$callback( $product );
			}
			++$page;
		} while ( count( $products ) === 200 );
	}

	/**
	 * Get low-stock products (stock at or below threshold, but above zero).
	 *
	 * @param int $threshold Stock threshold.
	 * @return array<int, object{product_id:int, product_name:string, stock_quantity:int}>
	 */
	public function get_low_stock_products( int $threshold = 10 ): array {
		$results = [];

		$this->each_stock_managed_product(
			static function ( \WC_Product $product ) use ( &$results, $threshold ) {
				$stock = (int) $product->get_stock_quantity();
				if ( $stock > 0 && $stock <= $threshold ) {
					$results[] = (object) [
						'product_id'     => $product->get_id(),
						'product_name'   => $product->get_name(),
						'stock_quantity' => $stock,
					];
				}
			}
		);

		usort( $results, static fn( $x, $y ) => $x->stock_quantity <=> $y->stock_quantity );

		return $results;
	}

	/**
	 * Get out-of-stock products (any product type, by stock status).
	 *
	 * @return array<int, object{product_id:int, product_name:string}>
	 */
	public function get_out_of_stock_products(): array {
		$results = [];
		$page    = 1;

		do {
			$products = wc_get_products(
				[
					'type'         => [ 'simple', 'variation', 'variable' ],
					'status'       => 'publish',
					'stock_status' => 'outofstock',
					'limit'        => 200,
					'page'         => $page,
				]
			);
			$products = is_array( $products ) ? $products : [];
			foreach ( $products as $product ) {
				$results[] = (object) [
					'product_id'   => $product->get_id(),
					'product_name' => $product->get_name(),
				];
			}
			++$page;
		} while ( count( $products ) === 200 );

		return $results;
	}

	/**
	 * Inventory valuation at current unit cost (variations fall back to the
	 * parent's cost). Units without a recorded cost are counted separately and
	 * excluded from total_value rather than valued at zero.
	 *
	 * @param string $period_days Unused; kept for signature compatibility.
	 * @return array{total_value: float, total_units: int, products: int, products_missing_cost: int, units_missing_cost: int}
	 */
	public function get_inventory_valuation( string $period_days = '30' ): array {
		$today          = current_time( 'Y-m-d' );
		$total_value    = 0.0;
		$total_units    = 0;
		$product_count  = 0;
		$missing_count  = 0;
		$missing_units  = 0;

		$this->each_stock_managed_product(
			function ( \WC_Product $product ) use ( $today, &$total_value, &$total_units, &$product_count, &$missing_count, &$missing_units ) {
				$stock = (int) $product->get_stock_quantity();
				if ( $stock <= 0 ) {
					return;
				}

				$is_variation = $product->is_type( 'variation' );
				$parent_id    = $is_variation ? (int) $product->get_parent_id() : (int) $product->get_id();
				$variation_id = $is_variation ? (int) $product->get_id() : 0;
				$unit_cost    = $this->profit_engine->get_unit_cost( $parent_id, $variation_id, $today );

				++$product_count;
				$total_units += $stock;

				if ( null === $unit_cost ) {
					++$missing_count;
					$missing_units += $stock;
					return;
				}

				$total_value += $stock * $unit_cost;
			}
		);

		return [
			'total_value'           => round( $total_value, 2 ),
			'total_units'           => $total_units,
			'products'              => $product_count,
			'products_missing_cost' => $missing_count,
			'units_missing_cost'    => $missing_units,
		];
	}
}

<?php
/**
 * NSOL Margin Ledger for WooCommerce - Product Cost Manager
 *
 * CRUD operations for product costs with historical tracking and
 * support for simple, variable, and variation products.
 *
 * @package   NSOL\MarginLedger\Profit
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Profit;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\ProductRepository;

/**
 * Class ProductCostManager
 *
 * Manages product cost records including historical cost tracking.
 *
 * @package NSOL\MarginLedger\Profit
 * @since   1.0.0
 */
class ProductCostManager {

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
	 * ProductCostManager constructor.
	 *
     * @param ProductRepository $product_repository Product repository.
	 */
	public function __construct( ProductRepository $product_repository ) {
		global $wpdb;
		$this->db                 = $wpdb;
		$this->product_repository = $product_repository;
	}

	/**
	 * Get the table name for product costs.
	 *
     * @return string
	 */
	private function get_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsolml_product_costs';
	}

	/**
	 * Get the table name for cost history.
	 *
     * @return string
	 */
	private function get_history_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsolml_cost_history';
	}

	/**
	 * Set or update the cost for a product/variation.
	 *
     * @param int   $product_id   Product ID.
     * @param float $cost         Cost amount.
     * @param string $currency    Currency code (default: store currency).
     * @param string $effective_from Effective start date (Y-m-d).
     * @param string|null $effective_to Effective end date (Y-m-d).
     * @param string $source      Source of the cost (manual, import, api).
     * @param int|null $variation_id Variation ID (nullable for simple products).
     * @param string $cost_type   Cost type (fixed, weighted_average, per_unit).
     * @param int|null $user_id   User making the change.
     * @param string|null $reason Reason for the change.
     * @return int|false New cost record ID, or false on failure.
	 */
	public function set_cost(
		int $product_id,
		float $cost,
		string $currency = 'USD',
		string $effective_from = '',
		?string $effective_to = null,
		string $source = 'manual',
		?int $variation_id = null,
		string $cost_type = 'fixed',
		?int $user_id = null,
		?string $reason = null
	) {
		$table = $this->get_table();
		$history_table = $this->get_history_table();

		if ( empty( $effective_from ) ) {
			$effective_from = wp_date( 'Y-m-d' );
		}

		// Validate product exists.
		if ( ! $this->product_repository->product_exists( $product_id ) ) {
			return false;
		}

		// If variation specified, validate it belongs to the product.
		if ( $variation_id !== null ) {
			$variation_ids = $this->product_repository->get_variation_ids( $product_id );
			if ( ! in_array( $variation_id, $variation_ids, true ) ) {
				return false;
			}
		}

		global $wpdb;

		// Get existing cost for audit trail.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$existing = $wpdb->get_row( $wpdb->prepare( '
			SELECT cost_amount FROM %i
			WHERE product_id = %d
			AND IFNULL(variation_id, 0) = IFNULL(%d, 0)
			AND effective_from = %s
			AND (effective_to IS NULL OR effective_to >= %s)
			ORDER BY effective_from DESC
			LIMIT 1
		', $table, $product_id, $variation_id ?? 0, $effective_from, $effective_from ) );

		$old_cost = $existing ? (float) $existing->cost_amount : null;

		// Close any overlapping existing cost records.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$wpdb->query( $wpdb->prepare( '
			UPDATE %i
			SET effective_to = %s
			WHERE product_id = %d
			AND IFNULL(variation_id, 0) = IFNULL(%d, 0)
			AND effective_from < %s
			AND (effective_to IS NULL OR effective_to >= %s)
		', $table, $effective_from, $product_id, $variation_id ?? 0, $effective_from, $effective_from ) );

		// Insert or update the cost record.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$existing_id = $wpdb->get_var( $wpdb->prepare( '
			SELECT id FROM %i
			WHERE product_id = %d
			AND IFNULL(variation_id, 0) = IFNULL(%d, 0)
			AND effective_from = %s
		', $table, $product_id, $variation_id ?? 0, $effective_from ) );

		$now = current_time( 'mysql' );

		if ( $existing_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->update(
				$table,
				[
					'cost_amount'  => $cost,
					'currency'     => $currency,
					'effective_to' => $effective_to,
					'source'       => $source,
					'cost_type'    => $cost_type,
					'updated_at'   => $now,
				],
				[ 'id' => $existing_id ],
				[ '%f', '%s', '%s', '%s', '%s', '%s' ]
			);
			$cost_id = (int) $existing_id;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->insert(
				$table,
				[
					'product_id'   => $product_id,
					'variation_id' => $variation_id,
					'cost_type'    => $cost_type,
					'cost_amount'  => $cost,
					'currency'     => $currency,
					'effective_from'=> $effective_from,
					'effective_to' => $effective_to,
					'source'       => $source,
					'created_at'   => $now,
					'updated_at'   => $now,
				],
				[ '%d', '%d', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%s' ]
			);
			$cost_id = (int) $wpdb->insert_id;
		}

		// Record cost history for audit trail.
		if ( $old_cost !== null && $old_cost !== $cost ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->insert(
				$history_table,
				[
					'product_id'  => $product_id,
					'variation_id'=> $variation_id,
					'old_cost'    => $old_cost,
					'new_cost'    => $cost,
					'changed_at'  => $now,
					'changed_by'  => $user_id,
					'reason'      => $reason,
				],
				[ '%d', '%d', '%f', '%f', '%s', '%d', '%s' ]
			);
		} elseif ( $old_cost === null ) {
			// New cost record - log creation.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->insert(
				$history_table,
				[
					'product_id'  => $product_id,
					'variation_id'=> $variation_id,
					'old_cost'    => null,
					'new_cost'    => $cost,
					'changed_at'  => $now,
					'changed_by'  => $user_id,
					'reason'      => $reason ?: 'Initial cost set',
				],
				[ '%d', '%d', '%f', '%f', '%s', '%d', '%s' ]
			);
		}

		// Log activity.
		do_action( 'nsolml_product_cost_set', $product_id, $variation_id, $cost, $old_cost );

		return $cost_id;
	}

	/**
	 * Get the cost for a product/variation effective on a specific date.
	 *
     * @param int   $product_id      Product ID.
     * @param int|null $variation_id Variation ID (nullable).
     * @param string $effective_date Date to get cost for (Y-m-d).
     * @return float|null Cost amount, or null if no cost found.
	 */
	public function get_cost( int $product_id, ?int $variation_id = null, string $effective_date = '' ): ?float {
		if ( empty( $effective_date ) ) {
			$effective_date = wp_date( 'Y-m-d' );
		}

		$table = $this->get_table();

		$cost = $this->db->get_var( $this->db->prepare( '
			SELECT cost_amount FROM %i
			WHERE product_id = %d
			AND IFNULL(variation_id, 0) = IFNULL(%d, 0)
			AND effective_from <= %s
			AND (effective_to IS NULL OR effective_to >= %s)
			ORDER BY effective_from DESC
			LIMIT 1
		', $table, $product_id, $variation_id ?? 0, $effective_date, $effective_date ) );

		return $cost !== null ? (float) $cost : null;
	}

	/**
	 * Check if cost data exists for a product.
	 *
     * @param int   $product_id   Product ID.
     * @param int|null $variation_id Variation ID (nullable).
     * @return bool
	 */
	public function has_cost( int $product_id, ?int $variation_id = null ): bool {
		return $this->get_cost( $product_id, $variation_id ) !== null;
	}

}

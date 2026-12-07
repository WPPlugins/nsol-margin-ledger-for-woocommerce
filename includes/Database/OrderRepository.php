<?php
/**
 * NSOL Margin Ledger for WooCommerce - Order Repository
 *
 * Abstracts WooCommerce order data access, supporting both traditional
 * order storage and High-Performance Order Storage (HPOS).
 *
 * @package   NSOL\MarginLedger\Database
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class OrderRepository
 *
 * Provides a consistent interface for querying WooCommerce orders regardless
 * of whether HPOS is enabled.
 *
 * @package NSOL\MarginLedger\Database
 * @since   1.0.0
 */
class OrderRepository {

	/**
	 * Whether HPOS is enabled.
	 *
     * @var bool|null
     */
	private ?bool $hpos = null;

	/**
	 * Get orders within a date range.
	 *
     * @param string $start_date Start date (Y-m-d).
     * @param string $end_date   End date (Y-m-d).
     * @param int    $limit      Maximum number of orders.
     * @param int    $offset     Offset for pagination.
     * @return \WC_Order[]|array
     */
	public function get_orders_by_date( string $start_date, string $end_date, int $limit = 100, int $offset = 0 ): array {
		$orders = wc_get_orders( [
			'type'         => 'shop_order',
			'date_created' => "$start_date...$end_date",
			'limit'        => $limit,
			'offset'       => $offset,
			'status'       => [ 'wc-completed', 'wc-processing', 'wc-on-hold', 'wc-refunded', 'wc-failed', 'wc-cancelled' ],
			'return'       => 'objects',
		] );

		return is_array( $orders ) ? $orders : [];
	}

	/**
	 * Get a single order by ID.
	 *
     * @param int $order_id Order ID.
     * @return \WC_Order|null
     */
	public function get_order( int $order_id ): ?\WC_Order {
		$order = wc_get_order( $order_id );
		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * Get orders created since a specific timestamp (for incremental sync).
	 *
     * @param string $created_after Created after (Y-m-d H:i:s).
     * @param int    $limit         Maximum number of orders.
     * @param int    $offset        Offset for pagination.
     * @return \WC_Order[]|array
     */
	public function get_orders_created_since( string $created_after, int $limit = 100, int $offset = 0 ): array {
		$orders = wc_get_orders( [
			'type'         => 'shop_order',
			'date_created' => "$created_after...",
			'limit'        => $limit,
			'offset'       => $offset,
			'return'       => 'objects',
		] );

		return is_array( $orders ) ? $orders : [];
	}

}

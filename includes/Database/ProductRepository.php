<?php
/**
 * NSOL Margin Ledger for WooCommerce - Product Repository
 *
 * Abstracts WooCommerce product data access, supporting both traditional
 * product storage and HPOS.
 *
 * @package   NSOL\MarginLedger\Database
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class ProductRepository
 *
 * Provides a consistent interface for querying WooCommerce products.
 *
 * @package NSOL\MarginLedger\Database
 * @since   1.0.0
 */
class ProductRepository {

	/**
	 * Get a single product by ID.
	 *
     * @param int $product_id Product ID.
     * @return \WC_Product|null
     */
	public function get_product( int $product_id ): ?\WC_Product {
		$product = wc_get_product( $product_id );
		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Get products updated since a specific timestamp (for incremental sync).
	 *
     * @param string $modified_after Modified after (Y-m-d H:i:s).
     * @param int    $limit          Maximum number of products.
     * @param int    $offset         Offset for pagination.
     * @return \WC_Product[]|array
     */
	public function get_products_modified_since( string $modified_after, int $limit = 100, int $offset = 0 ): array {
		$products = wc_get_products( [
			'date_modified' => "$modified_after...",
			'limit'         => $limit,
			'offset'        => $offset,
			'status'        => [ 'publish', 'draft', 'private' ],
			'return'        => 'objects',
		] );

		return is_array( $products ) ? $products : [];
	}

	/**
	 * Check if product exists.
	 *
     * @param int $product_id Product ID.
     * @return bool
     */
	public function product_exists( int $product_id ): bool {
		return wc_get_product( $product_id ) instanceof \WC_Product;
	}

	/**
	 * Get variation IDs for a variable product.
	 *
     * @param int $parent_id Parent product ID.
     * @return int[]
     */
	public function get_variation_ids( int $parent_id ): array {
		$product = $this->get_product( $parent_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return [];
		}

		return $product->get_children();
	}
}

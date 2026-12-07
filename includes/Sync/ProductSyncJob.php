<?php
/**
 * NSOL Margin Ledger for WooCommerce - Product Sync Job
 *
 * Background job for synchronizing WooCommerce product data into plugin analytics tables.
 *
 * @package   NSOL\MarginLedger\Sync
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Sync;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\ProductRepository;
use NSOL\MarginLedger\Analytics\Aggregator;

/**
 * Class ProductSyncJob
 *
 * Processes product synchronization asynchronously via Action Scheduler.
 *
 * @package NSOL\MarginLedger\Sync
 * @since   1.0.0
 */
class ProductSyncJob {

	/**
	 * Product repository instance.
	 *
     * @var ProductRepository
	 */
	private ProductRepository $product_repository;

	/**
	 * Aggregator instance.
	 *
     * @var Aggregator
	 */
	private Aggregator $aggregator;

	/**
	 * ProductSyncJob constructor.
	 *
     * @param ProductRepository $product_repository Product repository.
     * @param Aggregator        $aggregator         Analytics aggregator.
     */
	public function __construct( ProductRepository $product_repository, Aggregator $aggregator ) {
		$this->product_repository = $product_repository;
		$this->aggregator         = $aggregator;
	}

	/**
	 * Run the sync job for a single product.
	 *
     * @param int $product_id Product ID.
     * @return bool True on success, false on failure.
     */
	public function run( int $product_id ): bool {
		$product = $this->product_repository->get_product( $product_id );

		if ( null === $product ) {
						return false;
		}

		try {
			// Aggregate product analytics (sales data will be pulled from orders).
			$this->aggregator->aggregate_product( $product );

			// Handle variations.
			if ( $product->is_type( 'variable' ) ) {
				$variation_ids = $product->get_children();
				foreach ( $variation_ids as $variation_id ) {
					$variation = $this->product_repository->get_product( $variation_id );
					if ( $variation ) {
						$this->aggregator->aggregate_product( $variation );
					}
				}
			}

			do_action( 'nsolml_product_synced', $product_id, $product );

			return true;
		} catch ( \Throwable $e ) {
			\NSOL\MarginLedger\Core\Log::error( sprintf(
				'ProductSyncJob: Failed to sync product %d: %s',
				$product_id,
				$e->getMessage()
			) );

			do_action( 'nsolml_product_sync_failed', $product_id, $e->getMessage() );

			return false;
		}
	}

}

<?php
/**
 * NSOL Margin Ledger for WooCommerce - Order Sync Job
 *
 * Background job for synchronizing WooCommerce order data into plugin analytics tables.
 *
 * @package   NSOL\MarginLedger\Sync
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Sync;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\OrderRepository;
use NSOL\MarginLedger\Analytics\Aggregator;

/**
 * Class OrderSyncJob
 *
 * Processes individual order synchronization asynchronously via Action Scheduler.
 *
 * @package NSOL\MarginLedger\Sync
 * @since   1.0.0
 */
class OrderSyncJob {

	/**
	 * Order repository instance.
	 *
     * @var OrderRepository
	 */
	private OrderRepository $order_repository;

	/**
	 * Aggregator instance.
	 *
     * @var Aggregator
	 */
	private Aggregator $aggregator;

	/**
	 * OrderSyncJob constructor.
	 *
     * @param OrderRepository $order_repository Order repository.
     * @param Aggregator      $aggregator       Analytics aggregator.
     */
	public function __construct( OrderRepository $order_repository, Aggregator $aggregator ) {
		$this->order_repository = $order_repository;
		$this->aggregator       = $aggregator;
	}

	/**
	 * Run the sync job for a single order.
	 *
     * @param int $order_id Order ID.
     * @return bool True on success, false on failure.
     */
	public function run( int $order_id ): bool {
		if ( $order_id <= 0 ) {
			return false;
		}

		try {
			// Idempotent: replaces this order's ledger rows (or removes them when
			// the order was deleted/trashed/is no longer counted).
			$this->aggregator->sync_order_id( $order_id );

			do_action( 'nsolml_order_synced', $order_id );

			return true;
		} catch ( \Throwable $e ) {
			\NSOL\MarginLedger\Core\Log::error( sprintf(
				'OrderSyncJob: Failed to sync order %d: %s',
				$order_id,
				$e->getMessage()
			) );

			do_action( 'nsolml_order_sync_failed', $order_id, $e->getMessage() );

			return false;
		}
	}

}

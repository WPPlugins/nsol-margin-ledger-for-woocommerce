<?php
/**
 * NSOL Margin Ledger for WooCommerce - Historical Backfill Job
 *
 * Imports all historical orders into the analytics ledger in chunks, using
 * the WooCommerce CRUD API (works with HPOS and legacy post storage).
 *
 * Keyset pagination by order ID ("after_id") means orders created during the
 * backfill never shift the cursor, and every chunk is resumable. Because
 * order sync is idempotent, re-running a chunk after an interruption is safe.
 *
 * @package   NSOL\MarginLedger\Sync
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Sync;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Analytics\Aggregator;
use NSOL\MarginLedger\Database\OrderRepository;

/**
 * Class BackfillJob
 */
class BackfillJob {

	const HOOK            = 'nsolml_backfill_historical';
	const GROUP           = 'nsolml-sync';
	const PROGRESS_OPTION = 'nsolml_backfill_progress';

	/**
	 * Order repository.
	 *
	 * @var OrderRepository
	 */
	private OrderRepository $order_repository;

	/**
	 * Aggregator.
	 *
	 * @var Aggregator
	 */
	private Aggregator $aggregator;

	/**
	 * Orders per chunk.
	 *
	 * @var int
	 */
	private int $chunk_size;

	/**
	 * Constructor.
	 *
	 * @param OrderRepository $order_repository Orders.
	 * @param Aggregator      $aggregator       Aggregator.
	 * @param int             $chunk_size       Orders per chunk.
	 */
	public function __construct( OrderRepository $order_repository, Aggregator $aggregator, int $chunk_size = 200 ) {
		$this->order_repository = $order_repository;
		$this->aggregator       = $aggregator;
		$this->chunk_size       = max( 1, $chunk_size );
	}

	/**
	 * (Re)start the backfill from the first order.
	 *
	 * @return void
	 */
	public static function schedule_start(): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, null, self::GROUP );
		}

		delete_option( 'nsolml_backfill_completed_at' );
		update_option(
			self::PROGRESS_OPTION,
			[
				'processed'  => 0,
				'errors'     => 0,
				'total'      => null,
				'last_id'    => 0,
				'started_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			],
			false
		);

		as_schedule_single_action( time() + 10, self::HOOK, [ 0 ], self::GROUP );
	}

	/**
	 * Process one chunk and schedule the next one when more remain.
	 *
	 * @param int $after_id Resume after this order ID.
	 * @return void
	 */
	public function run_and_reschedule( int $after_id = 0 ): void {
		$next = $this->run( $after_id );

		if ( $next > 0 && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 1, self::HOOK, [ $next ], self::GROUP );
		}
	}

	/**
	 * Process one chunk of orders with ID > $after_id.
	 *
	 * @param int $after_id Resume after this order ID.
	 * @return int Last order ID processed when more may remain, 0 when finished.
	 */
	public function run( int $after_id = 0 ): int {
		global $wpdb;

		$order_ids = $this->get_order_ids_after( $after_id );

		$progress = get_option( self::PROGRESS_OPTION, [] );
		$progress = is_array( $progress ) ? $progress : [];
		if ( ! isset( $progress['total'] ) || null === $progress['total'] ) {
			$progress['total'] = $this->count_orders();
		}

		if ( empty( $order_ids ) ) {
			return $this->complete( $progress );
		}

		$result = $this->aggregator->sync_order_ids( $order_ids );
		$last   = (int) end( $order_ids );

		$progress['processed']  = (int) ( $progress['processed'] ?? 0 ) + $result['processed'];
		$progress['errors']     = (int) ( $progress['errors'] ?? 0 ) + $result['errors'];
		$progress['last_id']    = $last;
		$progress['updated_at'] = current_time( 'mysql' );
		$progress['percentage'] = $progress['total'] > 0 ? min( 100, round( $progress['processed'] / $progress['total'] * 100, 1 ) ) : 100;
		update_option( self::PROGRESS_OPTION, $progress, false );

		do_action( 'nsolml_backfill_progress', $progress['processed'], $progress['total'], $progress['percentage'], $result['processed'], $result['errors'] );

		if ( count( $order_ids ) < $this->chunk_size ) {
			return $this->complete( $progress );
		}

		return $last;
	}

	/**
	 * Order IDs (all statuses; the aggregator decides what counts) after a cursor.
	 *
	 * @param int $after_id Cursor.
	 * @return int[]
	 */
	private function get_order_ids_after( int $after_id ): array {
		$ids = wc_get_orders(
			[
				'type'    => 'shop_order',
				'status'  => array_keys( wc_get_order_statuses() ),
				'limit'   => $this->chunk_size,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'ids',
				// Keyset cursor; supported by both the HPOS and CPT order queries
				// through the 'id' / 'ID' range filter below.
				'nsolml_after_id' => $after_id,
			]
		);

		$ids = array_map( 'intval', is_array( $ids ) ? $ids : [] );

		// Guarantee the cursor even if the data store ignored the custom arg.
		return array_values( array_filter( $ids, static fn( $id ) => $id > $after_id ) );
	}

	/**
	 * Total orders to process (for progress display only).
	 *
	 * @return int
	 */
	private function count_orders(): int {
		$result = wc_get_orders(
			[
				'type'     => 'shop_order',
				'status'   => array_keys( wc_get_order_statuses() ),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			]
		);

		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * Mark the backfill finished.
	 *
	 * @param array $progress Progress data.
	 * @return int Always 0.
	 */
	private function complete( array $progress ): int {
		$progress['percentage']  = 100;
		$progress['finished_at'] = current_time( 'mysql' );
		update_option( self::PROGRESS_OPTION, $progress, false );
		update_option( 'nsolml_backfill_completed_at', current_time( 'mysql' ) );

		do_action( 'nsolml_backfill_completed', (int) ( $progress['processed'] ?? 0 ), (int) ( $progress['total'] ?? 0 ), (int) ( $progress['processed'] ?? 0 ), (int) ( $progress['errors'] ?? 0 ) );

		return 0;
	}

	/**
	 * Backfill progress, or null when it has never run.
	 *
	 * @return array|null
	 */
	public static function get_progress(): ?array {
		$progress = get_option( self::PROGRESS_OPTION, null );
		return is_array( $progress ) ? $progress : null;
	}

	/**
	 * Whether a backfill is in progress.
	 *
	 * @return bool
	 */
	public static function is_running(): bool {
		return null !== self::get_progress() && ! get_option( 'nsolml_backfill_completed_at' );
	}

	/**
	 * Translate the 'nsolml_after_id' query arg into an ID range for both order
	 * data stores. Registered once from the plugin bootstrap.
	 *
	 * @return void
	 */
	public static function register_query_filters(): void {
		// HPOS (OrdersTableQuery): add a WHERE clause on the orders table.
		add_filter(
			'woocommerce_orders_table_query_clauses',
			static function ( $clauses, $query, $args ) {
				if ( ! empty( $args['nsolml_after_id'] ) && is_object( $query ) && method_exists( $query, 'get_table_name' ) ) {
					global $wpdb;
					$table             = $query->get_table_name( 'orders' );
					$clauses['where'] .= $wpdb->prepare( ' AND %i.id > %d', $table, (int) $args['nsolml_after_id'] );
				}
				return $clauses;
			},
			10,
			3
		);

		// Legacy posts storage: wc_get_orders() → WP_Query args.
		add_filter(
			'woocommerce_order_data_store_cpt_get_orders_query',
			static function ( $wp_query_args, $query_vars ) {
				if ( ! empty( $query_vars['nsolml_after_id'] ) ) {
					$wp_query_args['nsolml_after_id'] = (int) $query_vars['nsolml_after_id'];
				}
				return $wp_query_args;
			},
			10,
			2
		);

		add_filter(
			'posts_where',
			static function ( $where, $wp_query ) {
				$after = (int) $wp_query->get( 'nsolml_after_id' );
				if ( $after > 0 ) {
					global $wpdb;
					$where .= $wpdb->prepare( ' AND %i.ID > %d', $wpdb->posts, $after );
				}
				return $where;
			},
			10,
			2
		);
	}
}

<?php
/**
 * NSOL Margin Ledger for WooCommerce - Hooks Registry
 *
 * Central registration point for all WordPress hooks used by the plugin.
 *
 * Order/product hooks never do analytics work inline: they only queue a
 * debounced Action Scheduler job, so checkout and admin saves stay fast.
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Core;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Database\Migrations;

/**
 * Class Hooks
 */
class Hooks {

	/**
	 * Action Scheduler group for all plugin jobs.
	 */
	const GROUP = 'nsolml-sync';

	/**
	 * Seconds to wait before syncing a changed order, so several saves of the
	 * same order in one request collapse into one job.
	 */
	const SYNC_DELAY = 30;

	/**
	 * Container instance.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	/**
	 * Order IDs already queued during this request.
	 *
	 * @var array<int, bool>
	 */
	private array $queued_orders = [];

	/**
	 * Constructor.
	 *
	 * @param Container $container DI container.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Register all plugin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( $this->registered ) {
			return;
		}

		// Core lifecycle.
		add_action( 'admin_init', [ $this, 'on_admin_init' ] );
		add_action( 'admin_menu', [ $this, 'on_admin_menu' ] );
		( new \NSOL\MarginLedger\Admin\Actions() )->register();
		add_action( 'admin_enqueue_scripts', [ $this, 'on_admin_enqueue_scripts' ] );

		// Orders (all fire for both HPOS and legacy post storage).
		add_action( 'woocommerce_new_order', [ $this, 'queue_order_sync' ], 10, 1 );
		add_action( 'woocommerce_update_order', [ $this, 'queue_order_sync' ], 10, 1 );
		add_action( 'woocommerce_order_status_changed', [ $this, 'queue_order_sync' ], 10, 1 );
		add_action( 'woocommerce_order_refunded', [ $this, 'queue_order_sync' ], 10, 1 );
		add_action( 'woocommerce_refund_deleted', [ $this, 'on_refund_deleted' ], 10, 2 );
		add_action( 'woocommerce_trash_order', [ $this, 'queue_order_sync' ], 10, 1 );
		add_action( 'woocommerce_untrash_order', [ $this, 'queue_order_sync' ], 10, 1 );
		add_action( 'woocommerce_delete_order', [ $this, 'on_order_deleted' ], 10, 1 );

		// Products: stock/product changes only affect live inventory reads.
		add_action( 'woocommerce_product_set_stock', [ $this, 'on_product_changed' ], 10, 1 );
		add_action( 'woocommerce_variation_set_stock', [ $this, 'on_product_changed' ], 10, 1 );
		add_action( 'woocommerce_update_product', [ $this, 'on_product_changed' ], 10, 1 );
		add_action( 'woocommerce_update_product_variation', [ $this, 'on_product_changed' ], 10, 1 );

		// A product cost change requires re-costing that product's orders.
		add_action( 'nsolml_product_cost_set', [ $this, 'on_product_cost_set' ], 10, 2 );

		// REST API.

		// Background jobs.
		add_action( 'nsolml_sync_daily_analytics', [ $this, 'on_sync_daily_analytics' ] );
		add_action( 'nsolml_generate_insights', [ $this, 'on_generate_insights' ] );
		add_action( 'nsolml_send_whatsapp_report', [ $this, 'on_send_whatsapp_report' ] );
		add_action( 'nsolml_whatsapp_stock_alert', [ $this, 'on_whatsapp_stock_alert' ], 10, 2 );
		add_action( 'woocommerce_low_stock', static fn( $product ) => \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::queue_stock_alert( $product, 'low' ) );
		add_action( 'woocommerce_no_stock', static fn( $product ) => \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::queue_stock_alert( $product, 'out' ) );
		add_action( 'nsolml_cleanup_old_data', [ $this, 'on_cleanup_old_data' ] );
		add_action( 'nsolml_sync_order', [ $this, 'on_sync_order_job' ], 10, 1 );
		add_action( 'nsolml_sync_product', [ $this, 'on_sync_product_job' ], 10, 1 );
		add_action( 'nsolml_backfill_historical', [ $this, 'on_backfill_historical' ], 10, 1 );
		add_action( 'nsolml_recalculate_product_orders', [ $this, 'on_recalculate_product_orders' ], 10, 2 );
		add_action( 'nsolml_customers_changed', [ $this, 'on_customers_changed' ], 10, 1 );
		add_action( \NSOL\MarginLedger\Customers\CLVCalculator::REBUILD_HOOK, [ $this, 'on_rebuild_customer_analytics' ], 10, 1 );

		// Keyset pagination support for the historical backfill.
		\NSOL\MarginLedger\Sync\BackfillJob::register_query_filters();

		// Privacy (these are filters).
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'on_privacy_exporters' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'on_privacy_erasers' ] );

		$this->registered = true;
	}

	/**
	 * On admin_init: capabilities and DB migrations.
	 *
	 * @return void
	 */
	public function on_admin_init(): void {
		if ( get_option( 'nsolml_caps_version' ) !== NSOLML_VERSION ) {
			Capabilities::register();
			update_option( 'nsolml_caps_version', NSOLML_VERSION );
		}

		if ( current_user_can( 'manage_options' ) && Migrations::has_pending() ) {
			Migrations::apply_pending();
		}
	}

	/**
	 * Register admin pages.
	 *
	 * @return void
	 */
	public function on_admin_menu(): void {
		$this->container->get( \NSOL\MarginLedger\Admin\AdminMenu::class )->register();
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public function on_admin_enqueue_scripts( $hook ): void {
		$this->container->get( \NSOL\MarginLedger\Admin\Assets::class )->enqueue( (string) $hook );
	}

	/**
	 * Queue a debounced sync for an order (or a refund's parent order).
	 *
	 * Accepts mixed input because WooCommerce passes IDs or objects
	 * depending on the hook.
	 *
	 * @param mixed $order Order ID or order object.
	 * @return void
	 */
	public function queue_order_sync( $order ): void {
		$order_id = $this->resolve_order_id( $order );
		if ( $order_id <= 0 || isset( $this->queued_orders[ $order_id ] ) ) {
			return;
		}
		$this->queued_orders[ $order_id ] = true;

		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			// No Action Scheduler: sync at the end of the request instead.
			add_action( 'shutdown', fn() => $this->on_sync_order_job( $order_id ) );
			return;
		}

		// as_next_scheduled_action(): int = pending, true = running, false = none.
		// Only skip when a *pending* job exists; a running job may have read stale data.
		$next = as_next_scheduled_action( 'nsolml_sync_order', [ $order_id ], self::GROUP );
		if ( is_int( $next ) ) {
			return;
		}

		as_schedule_single_action( time() + self::SYNC_DELAY, 'nsolml_sync_order', [ $order_id ], self::GROUP );
	}

	/**
	 * A refund was deleted: re-sync its parent order.
	 *
	 * @param mixed $refund_id Refund ID.
	 * @param mixed $order_id  Parent order ID.
	 * @return void
	 */
	public function on_refund_deleted( $refund_id, $order_id = 0 ): void {
		$this->queue_order_sync( (int) $order_id );
	}

	/**
	 * An order was permanently deleted: remove it from analytics now (the order
	 * can no longer be loaded by a later job).
	 *
	 * @param mixed $order_id Order ID.
	 * @return void
	 */
	public function on_order_deleted( $order_id ): void {
		$order_id = (int) $order_id;
		if ( $order_id > 0 ) {
			$this->container->get( \NSOL\MarginLedger\Analytics\Aggregator::class )->remove_order( $order_id );
		}
	}

	/**
	 * Product or stock changed.
	 *
	 * @param mixed $product Product ID or object.
	 * @return void
	 */
	public function on_product_changed( $product ): void {
		$product_id = $product instanceof \WC_Product ? $product->get_id() : (int) $product;
		if ( $product_id <= 0 || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		if ( ! is_int( as_next_scheduled_action( 'nsolml_sync_product', [ $product_id ], self::GROUP ) ) ) {
			as_schedule_single_action( time() + self::SYNC_DELAY, 'nsolml_sync_product', [ $product_id ], self::GROUP );
		}
	}

	/**
	 * Product cost changed: re-cost every synced order containing it.
	 *
	 * @param mixed $product_id   Product ID.
	 * @param mixed $variation_id Variation ID.
	 * @return void
	 */
	public function on_product_cost_set( $product_id, $variation_id = null ): void {
		$id = (int) ( $variation_id ?: $product_id );
		if ( $id <= 0 || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		if ( ! is_int( as_next_scheduled_action( 'nsolml_recalculate_product_orders', [ $id, 0 ], self::GROUP ) ) ) {
			as_schedule_single_action( time() + self::SYNC_DELAY, 'nsolml_recalculate_product_orders', [ $id, 0 ], self::GROUP );
		}
	}

	/**
	 * Daily reconciliation: re-sync orders modified in the last 2 days, in
	 * case a hook was missed. Idempotent, so it never double counts.
	 *
	 * @return void
	 */
	public function on_sync_daily_analytics(): void {
		$this->container->get( \NSOL\MarginLedger\Analytics\Aggregator::class )->reconcile_recent( 2 );

		// Segments depend on "days since last order", which changes daily
		// without any order changing, so refresh all customers once a day.
		\NSOL\MarginLedger\Customers\CLVCalculator::schedule_rebuild();
	}

	/**
	 * Business insights generation.
	 *
	 * @return void
	 */
	public function on_generate_insights(): void {
		$this->container->get( \NSOL\MarginLedger\Notifications\AlertEngine::class )->generate_insights();
	}

	/**
	 * WhatsApp report sending.
	 *
	 * @return void
	 */
	public function on_send_whatsapp_report(): void {
		$this->container->get( \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::class )->send_daily_report();
	}

	/**
	 * Send a queued WhatsApp stock alert.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $type       low|out.
	 * @return void
	 */
	public function on_whatsapp_stock_alert( $product_id, $type = 'low' ): void {
		$this->container->get( \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::class )->send_stock_alert( (int) $product_id, (string) $type );
	}

	/**
	 * Delete old log rows past the retention window.
	 *
	 * @return void
	 */
	public function on_cleanup_old_data(): void {
		global $wpdb;

		$retention_days = max( 30, (int) get_option( 'nsolml_data_retention_days', 365 ) );
		$cutoff         = gmdate( 'Y-m-d H:i:s', time() - $retention_days * DAY_IN_SECONDS );

		// $wpdb->delete() only supports equality, so use explicit prepared queries.
		foreach ( [ 'nsolml_notification_logs', 'nsolml_activity_logs' ] as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $wpdb->prefix . $table, $cutoff ) );
		}
	}

	/**
	 * Order sync job.
	 *
	 * @param mixed $order_id Order ID.
	 * @return void
	 */
	public function on_sync_order_job( $order_id ): void {
		$this->container->get( \NSOL\MarginLedger\Sync\OrderSyncJob::class )->run( (int) $order_id );
	}

	/**
	 * Product sync job.
	 *
	 * @param mixed $product_id Product ID.
	 * @return void
	 */
	public function on_sync_product_job( $product_id ): void {
		$this->container->get( \NSOL\MarginLedger\Sync\ProductSyncJob::class )->run( (int) $product_id );
	}

	/**
	 * Historical backfill: process one chunk, then schedule the next one.
	 *
	 * @param mixed $after_id Last order ID processed by the previous chunk.
	 * @return void
	 */
	public function on_backfill_historical( $after_id = 0 ): void {
		$this->container->get( \NSOL\MarginLedger\Sync\BackfillJob::class )->run_and_reschedule( (int) $after_id );
	}

	/**
	 * Re-cost orders containing a product, one chunk at a time.
	 *
	 * @param mixed $product_id Product or variation ID.
	 * @param mixed $after_id   Last order ID processed.
	 * @return void
	 */
	public function on_recalculate_product_orders( $product_id, $after_id = 0 ): void {
		$next = $this->container->get( \NSOL\MarginLedger\Analytics\Aggregator::class )->resync_product_orders( (int) $product_id, (int) $after_id, 200 );

		if ( $next > 0 && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 5, 'nsolml_recalculate_product_orders', [ (int) $product_id, $next ], self::GROUP );
		}
	}

	/**
	 * Refresh customer analytics for customers whose orders changed.
	 *
	 * @param mixed $keys Customer keys.
	 * @return void
	 */
	public function on_customers_changed( $keys ): void {
		$this->container->get( \NSOL\MarginLedger\Customers\CLVCalculator::class )->refresh_keys( (array) $keys );
	}

	/**
	 * Rebuild customer analytics one chunk at a time.
	 *
	 * @param mixed $after_key Resume after this customer key.
	 * @return void
	 */
	public function on_rebuild_customer_analytics( $after_key = '' ): void {
		$next = $this->container->get( \NSOL\MarginLedger\Customers\CLVCalculator::class )->rebuild_chunk( (string) $after_key );

		if ( '' !== $next && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 1, \NSOL\MarginLedger\Customers\CLVCalculator::REBUILD_HOOK, [ $next ], \NSOL\MarginLedger\Customers\CLVCalculator::GROUP );
		}
	}

	/**
	 * Resolve an order ID from a hook argument; refunds map to their parent.
	 *
	 * @param mixed $order Order ID or object.
	 * @return int
	 */
	private function resolve_order_id( $order ): int {
		if ( is_object( $order ) && method_exists( $order, 'get_id' ) ) {
			$object = $order;
		} else {
			$id = (int) $order;
			if ( $id <= 0 ) {
				return 0;
			}
			$object = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
			if ( ! $object ) {
				return $id; // Possibly deleted/trashed: the job will remove it.
			}
		}

		if ( $object instanceof \WC_Order_Refund ) {
			return (int) $object->get_parent_id();
		}

		return (int) $object->get_id();
	}

	/**
	 * Register privacy data exporters.
	 *
	 * @param array $exporters Existing exporters.
	 * @return array
	 */
	public function on_privacy_exporters( $exporters ): array {
		$exporters = (array) $exporters;
		$exporters['nsol-margin-ledger-for-woocommerce'] = [
			'exporter_friendly_name' => __( 'NSOL Margin Ledger for WooCommerce', 'nsol-margin-ledger-for-woocommerce' ),
			'callback'               => [ $this, 'export_personal_data' ],
		];
		return $exporters;
	}

	/**
	 * Register privacy data erasers.
	 *
	 * @param array $erasers Existing erasers.
	 * @return array
	 */
	public function on_privacy_erasers( $erasers ): array {
		$erasers = (array) $erasers;
		$erasers['nsol-margin-ledger-for-woocommerce'] = [
			'eraser_friendly_name' => __( 'NSOL Margin Ledger for WooCommerce', 'nsol-margin-ledger-for-woocommerce' ),
			'callback'             => [ $this, 'erase_personal_data' ],
		];
		return $erasers;
	}

	/**
	 * Hashed email key and user ID (0 for guests) for a privacy request.
	 *
	 * @param string $email Email address.
	 * @return array{0: string, 1: int}
	 */
	private function person_keys( string $email ): array {
		$user = get_user_by( 'email', $email );
		return [ hash( 'sha256', strtolower( trim( $email ) ) ), $user ? (int) $user->ID : 0 ];
	}

	/**
	 * Export personal data held in plugin tables.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array
	 */
	public function export_personal_data( $email, $page = 1 ): array {
		global $wpdb;

		$per_page = 50;
		$offset   = ( max( 1, (int) $page ) - 1 ) * $per_page;

		[ $hash, $user_id ] = $this->person_keys( (string) $email );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, privacy export must read live data.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE guest_email_hash = %s OR ( %d > 0 AND customer_id = %d ) ORDER BY id LIMIT %d OFFSET %d',
				$wpdb->prefix . 'nsolml_customer_analytics',
				$hash,
				$user_id,
				$user_id,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		$items = [];
		foreach ( (array) $rows as $row ) {
			$data = [];
			foreach ( $row as $name => $value ) {
				if ( 'guest_email_hash' === $name ) {
					continue; // A hash is not meaningful to the data subject.
				}
				$data[] = [ 'name' => (string) $name, 'value' => (string) $value ];
			}

			$items[] = [
				'group_id'    => 'nsolml-customer-analytics',
				'group_label' => __( 'Customer Analytics', 'nsol-margin-ledger-for-woocommerce' ),
				'item_id'     => 'nsolml-customer-analytics-' . $row['id'],
				'data'        => $data,
			];
		}

		return [
			'data' => $items,
			'done' => count( (array) $rows ) < $per_page,
		];
	}

	/**
	 * Erase personal data held in plugin tables.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array
	 */
	public function erase_personal_data( $email, $page = 1 ): array {
		global $wpdb;

		[ $hash, $user_id ] = $this->person_keys( (string) $email );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin tables, erasure must hit live data.
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE guest_email_hash = %s OR ( %d > 0 AND customer_id = %d )',
				$wpdb->prefix . 'nsolml_customer_analytics',
				$hash,
				$user_id,
				$user_id
			)
		);

		// The order ledger keeps only a hashed customer key; clear it for this person.
		$deleted += (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET customer_key = '', customer_id = 0 WHERE customer_key = %s OR ( %d > 0 AND customer_key = %s )",
				$wpdb->prefix . 'nsolml_order_analytics',
				$hash,
				$user_id,
				hash( 'sha256', 'user:' . $user_id )
			)
		);
		// phpcs:enable

		return [
			'items_removed'  => $deleted > 0,
			'items_retained' => false,
			'messages'       => [],
			'done'           => true,
		];
	}
}

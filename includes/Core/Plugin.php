<?php
/**
 * NSOL Margin Ledger for WooCommerce - Plugin
 *
 * Main plugin class managing lifecycle, dependency injection container,
 * and module initialization.
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Core;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 *
 * Singleton-style plugin class that manages the full plugin lifecycle:
 * bootstrap, dependency injection, module registration, and shutdown.
 *
 * @package NSOL\MarginLedger\Core
 * @since   1.0.0
 */
class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?self $instance = null;

	/**
	 * DI container.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Hooks registry.
	 *
	 * @var Hooks|null
	 */
	private ?Hooks $hooks = null;

	/**
	 * Whether the plugin is fully initialized.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Get the plugin instance.
	 *
     * @return Plugin
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Plugin constructor is private to enforce singleton.
	 *
     * @return void
     */
	private function __construct() {
		$this->container = new Container();
	}

	/**
	 * Run the plugin lifecycle.
	 *
     * @return void
     */
	public function run(): void {
		// Early bootstrap (runs on every request).
		Bootstrap::init();

		// Register the container with itself for self-resolution.
		$this->container->register( Container::class, $this->container, true );

		// Register core services.
		$this->register_core_services();

		// Initialize hooks.
		$this->hooks = new Hooks( $this->container );
		$this->hooks->register();

		$this->initialized = true;
	}

	/**
	 * Get the DI container.
	 *
     * @return Container
     */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Get the hooks registry.
	 *
     * @return Hooks|null
     */
	public function hooks(): ?Hooks {
		return $this->hooks;
	}

	/**
	 * Register core services in the DI container.
	 *
     * @return void
     */
	private function register_core_services(): void {
		$container = $this->container;

		// Admin services (no constructor dependencies).
		$container->singleton( \NSOL\MarginLedger\Admin\AdminMenu::class, fn() => new \NSOL\MarginLedger\Admin\AdminMenu() );
		$container->singleton( \NSOL\MarginLedger\Admin\Assets::class, fn() => new \NSOL\MarginLedger\Admin\Assets() );

		// Core services.
		$container->singleton( Capabilities::class, fn() => new Capabilities() );
		$container->singleton( Branding::class, fn() => new Branding() );

		// Database repositories.
		$container->singleton( \NSOL\MarginLedger\Database\OrderRepository::class, fn() => new \NSOL\MarginLedger\Database\OrderRepository() );
		$container->singleton( \NSOL\MarginLedger\Database\ProductRepository::class, fn() => new \NSOL\MarginLedger\Database\ProductRepository() );
		$container->singleton( \NSOL\MarginLedger\Database\CustomerRepository::class, fn() => new \NSOL\MarginLedger\Database\CustomerRepository() );

		// Analytics services.
		$container->singleton( \NSOL\MarginLedger\Analytics\CacheManager::class, fn() => new \NSOL\MarginLedger\Analytics\CacheManager() );
		$container->singleton( \NSOL\MarginLedger\Finance\ProfitEngine::class, fn( $c ) => new \NSOL\MarginLedger\Finance\ProfitEngine(
			$c->get( \NSOL\MarginLedger\Database\ProductRepository::class ),
			\NSOL\MarginLedger\Finance\ProfitEngine::load_settings()
		) );
		$container->singleton( \NSOL\MarginLedger\Analytics\Aggregator::class, fn( $c ) => new \NSOL\MarginLedger\Analytics\Aggregator(
			$c->get( \NSOL\MarginLedger\Database\OrderRepository::class ),
			$c->get( \NSOL\MarginLedger\Database\ProductRepository::class ),
			$c->get( \NSOL\MarginLedger\Finance\ProfitEngine::class ),
			$c->get( \NSOL\MarginLedger\Analytics\CacheManager::class )
		) );

		// Profit services.
		$container->singleton( \NSOL\MarginLedger\Profit\ProductCostManager::class, fn( $c ) => new \NSOL\MarginLedger\Profit\ProductCostManager(
			$c->get( \NSOL\MarginLedger\Database\ProductRepository::class )
		) );
		$container->singleton( \NSOL\MarginLedger\Profit\ExpenseManager::class, fn() => new \NSOL\MarginLedger\Profit\ExpenseManager() );

		// Sync services.
		$container->singleton( \NSOL\MarginLedger\Sync\OrderSyncJob::class, fn( $c ) => new \NSOL\MarginLedger\Sync\OrderSyncJob(
			$c->get( \NSOL\MarginLedger\Database\OrderRepository::class ),
			$c->get( \NSOL\MarginLedger\Analytics\Aggregator::class )
		) );
		$container->singleton( \NSOL\MarginLedger\Sync\ProductSyncJob::class, fn( $c ) => new \NSOL\MarginLedger\Sync\ProductSyncJob(
			$c->get( \NSOL\MarginLedger\Database\ProductRepository::class ),
			$c->get( \NSOL\MarginLedger\Analytics\Aggregator::class )
		) );
		$container->singleton( \NSOL\MarginLedger\Sync\BackfillJob::class, fn( $c ) => new \NSOL\MarginLedger\Sync\BackfillJob(
			$c->get( \NSOL\MarginLedger\Database\OrderRepository::class ),
			$c->get( \NSOL\MarginLedger\Analytics\Aggregator::class )
		) );

		// Register aliases for easier access.
		$container->singleton( 'nsolml.capabilities', fn( $c ) => $c->get( Capabilities::class ) );
		$container->singleton( 'nsolml.branding', fn( $c ) => $c->get( Branding::class ) );
		$container->singleton( 'nsolml.profit_engine', fn( $c ) => $c->get( \NSOL\MarginLedger\Finance\ProfitEngine::class ) );
		$container->singleton( 'nsolml.aggregator', fn( $c ) => $c->get( \NSOL\MarginLedger\Analytics\Aggregator::class ) );
		$container->singleton( 'nsolml.product_cost_manager', fn( $c ) => $c->get( \NSOL\MarginLedger\Profit\ProductCostManager::class ) );
		$container->singleton( 'nsolml.expense_manager', fn( $c ) => $c->get( \NSOL\MarginLedger\Profit\ExpenseManager::class ) );

		// Customer services.
		$container->singleton( \NSOL\MarginLedger\Customers\CustomerAnalytics::class, fn( $c ) => new \NSOL\MarginLedger\Customers\CustomerAnalytics(
			$c->get( \NSOL\MarginLedger\Database\CustomerRepository::class ),
			$c->get( \NSOL\MarginLedger\Finance\ProfitEngine::class )
		) );
		$container->singleton( \NSOL\MarginLedger\Customers\CLVCalculator::class, fn( $c ) => new \NSOL\MarginLedger\Customers\CLVCalculator(
			$c->get( \NSOL\MarginLedger\Database\CustomerRepository::class ),
			$c->get( \NSOL\MarginLedger\Finance\ProfitEngine::class )
		) );

		// Customer service aliases.
		$container->singleton( 'nsolml.customer_analytics', fn( $c ) => $c->get( \NSOL\MarginLedger\Customers\CustomerAnalytics::class ) );
		$container->singleton( 'nsolml.clv_calculator', fn( $c ) => $c->get( \NSOL\MarginLedger\Customers\CLVCalculator::class ) );

		// Inventory services.
		$container->singleton( \NSOL\MarginLedger\Inventory\StockAnalytics::class, fn( $c ) => new \NSOL\MarginLedger\Inventory\StockAnalytics(
			$c->get( \NSOL\MarginLedger\Database\ProductRepository::class ),
			$c->get( \NSOL\MarginLedger\Finance\ProfitEngine::class )
		) );

		// Inventory service aliases.
		$container->singleton( 'nsolml.stock_analytics', fn( $c ) => $c->get( \NSOL\MarginLedger\Inventory\StockAnalytics::class ) );

		// Notification services.
		$container->singleton( \NSOL\MarginLedger\Notifications\NotificationLog::class, fn() => new \NSOL\MarginLedger\Notifications\NotificationLog() );
		$container->singleton( \NSOL\MarginLedger\Notifications\AlertEngine::class, fn( $c ) => new \NSOL\MarginLedger\Notifications\AlertEngine(
			$c->get( \NSOL\MarginLedger\Finance\ProfitEngine::class ),
			$c->get( \NSOL\MarginLedger\Inventory\StockAnalytics::class )
		) );

		// Notification service aliases.
		$container->singleton( 'nsolml.notification_log', fn( $c ) => $c->get( \NSOL\MarginLedger\Notifications\NotificationLog::class ) );
		$container->singleton( 'nsolml.alert_engine', fn( $c ) => $c->get( \NSOL\MarginLedger\Notifications\AlertEngine::class ) );

		// WhatsApp integration.
		$container->singleton( \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::class, fn( $c ) => new \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient(
			$c->get( \NSOL\MarginLedger\Notifications\NotificationLog::class )
		) );

		// WhatsApp service alias.
		$container->singleton( 'nsolml.whatsapp_client', fn( $c ) => $c->get( \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::class ) );

		// Insights services.
		$container->singleton( \NSOL\MarginLedger\Insights\BusinessInsights::class, fn( $c ) => new \NSOL\MarginLedger\Insights\BusinessInsights(
			$c->get( \NSOL\MarginLedger\Notifications\AlertEngine::class )
		) );

		// Insights service alias.
		$container->singleton( 'nsolml.business_insights', fn( $c ) => $c->get( \NSOL\MarginLedger\Insights\BusinessInsights::class ) );
	}

	/**
	 * Check if the plugin is initialized.
	 *
     * @return bool
     */
	public function is_initialized(): bool {
		return $this->initialized;
	}

	/**
	 * Freeze the container (no more service registrations after this point).
	 *
     * @return void
     */
	public function freeze_container(): void {
		$this->container->freeze();
	}
}

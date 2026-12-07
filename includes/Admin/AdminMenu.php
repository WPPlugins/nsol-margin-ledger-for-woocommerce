<?php
/**
 * NSOL Margin Ledger for WooCommerce - Admin Menu
 *
 * Registers the WordPress admin menu structure for the plugin.
 *
 * @package   NSOL\MarginLedger\Admin
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Admin;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Core\Branding;
use NSOL\MarginLedger\Core\Capabilities;

/**
 * Class AdminMenu
 *
 * Registers admin menu pages and submenu items.
 *
 * @package NSOL\MarginLedger\Admin
 * @since   1.0.0
 */
class AdminMenu {

	/**
	 * Menu page hooks.
	 *
	 * @var array<string, string>
	 */
	private array $page_hooks = [];

	/**
	 * Register the admin menu.
	 *
     * @return void
     */
	public function register(): void {
		$plugin_name = Branding::get_short_name();

		$hook = add_menu_page(
			__( 'Overview', 'nsol-margin-ledger-for-woocommerce' ),
			$plugin_name,
			'nsolml_view_dashboard',
			'nsolml-overview',
			[ $this, 'render_page' ],
			'dashicons-chart-area',
			26
		);

		$this->page_hooks['overview'] = $hook;
		add_action( 'load-' . $hook, [ $this, 'add_help_tabs' ] );

		// First submenu item repeats the parent; label it "Overview".
		add_submenu_page( 'nsolml-overview', __( 'Overview', 'nsol-margin-ledger-for-woocommerce' ), __( 'Overview', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_dashboard', 'nsolml-overview', [ $this, 'render_page' ] );

		// Submenu pages.
		$this->add_submenu( 'nsolml-overview', __( 'Profit & Loss', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_reports', 'nsolml-profit-loss' );
		$this->add_submenu( 'nsolml-overview', __( 'Products', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_dashboard', 'nsolml-products' );
		$this->add_submenu( 'nsolml-overview', __( 'Customers', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_dashboard', 'nsolml-customers' );
		$this->add_submenu( 'nsolml-overview', __( 'Inventory', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_dashboard', 'nsolml-inventory' );
		$this->add_submenu( 'nsolml-overview', __( 'Sales Analytics', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_reports', 'nsolml-sales-analytics' );
		$this->add_submenu( 'nsolml-overview', __( 'Forecasting', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_reports', 'nsolml-forecasting' );
		$this->add_submenu( 'nsolml-overview', __( 'Business Insights', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_insights', 'nsolml-insights' );
		$this->add_submenu( 'nsolml-overview', __( 'Product Costs', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_manage_costs', 'nsolml-costs' );
		$this->add_submenu( 'nsolml-overview', __( 'Expenses', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_manage_expenses', 'nsolml-expenses' );
		$this->add_submenu( 'nsolml-overview', __( 'Reports', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_view_reports', 'nsolml-reports' );
		$this->add_submenu( 'nsolml-overview', __( 'WhatsApp Reports', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_manage_whatsapp', 'nsolml-whatsapp' );
		$this->add_submenu( 'nsolml-overview', __( 'Alerts', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_manage_alerts', 'nsolml-alerts' );
		$this->add_submenu( 'nsolml-overview', __( 'Settings', 'nsol-margin-ledger-for-woocommerce' ), 'nsolml_manage_settings', 'nsolml-settings' );

	}

	/**
	 * Add a submenu page.
	 *
     * @param string $parent Parent menu slug.
     * @param string $title Page title.
     * @param string $capability Required capability.
     * @param string $slug Menu slug.
     * @return void
     */
	private function add_submenu( string $parent, string $title, string $capability, string $slug ): void {
		$hook = add_submenu_page(
			$parent,
			$title,
			$title,
			$capability,
			$slug,
			[ $this, 'render_page' ]
		);

		$this->page_hooks[ $slug ] = $hook;
		if ( $hook ) {
			add_action( 'load-' . $hook, [ $this, 'add_help_tabs' ] );
		}
	}

	/**
	 * Contextual help (the "Help" tab at the top right of each page).
	 *
	 * @return void
	 */
	public function add_help_tabs(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$screen->add_help_tab(
			[
				'id'      => 'nsolml-help-profit',
				'title'   => __( 'How profit is calculated', 'nsol-margin-ledger-for-woocommerce' ),
				'content' => '<p>' . esc_html__( 'Net revenue = order totals − refunds, excluding tax (and shipping, if set to pass-through). Discounts are already deducted unless you treat them as an expense.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>'
					. '<p>' . esc_html__( 'Gross profit = net revenue − cost of goods sold. Net profit = gross profit − shipping costs − payment fees − order-linked expenses − overhead expenses.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>'
					. '<p>' . esc_html__( 'Margin = profit ÷ net revenue. Only orders in the statuses you count (Settings) are included.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>',
			]
		);
		$screen->add_help_tab(
			[
				'id'      => 'nsolml-help-quality',
				'title'   => __( 'Missing costs and currencies', 'nsol-margin-ledger-for-woocommerce' ),
				'content' => '<p>' . esc_html__( 'An asterisk (*) means profit is incomplete: some products sold have no cost entered, so profit is overstated. Add costs on the Product Costs page; past orders are recalculated automatically.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>'
					. '<p>' . esc_html__( 'Orders in a currency other than your store currency are counted separately and never added to totals.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>',
			]
		);
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'Shortcuts', 'nsol-margin-ledger-for-woocommerce' ) . '</strong></p>'
			. '<p><a href="' . esc_url( admin_url( 'admin.php?page=nsolml-costs' ) ) . '">' . esc_html__( 'Product costs', 'nsol-margin-ledger-for-woocommerce' ) . '</a></p>'
			. '<p><a href="' . esc_url( admin_url( 'admin.php?page=nsolml-settings' ) ) . '">' . esc_html__( 'Profit settings', 'nsol-margin-ledger-for-woocommerce' ) . '</a></p>'
		);
	}

	/**
	 * Render an admin page.
	 *
     * @return void
     */
	public function render_page(): void {
		$current_slug = $this->get_current_slug();

		// Require appropriate capabilities based on page.
		$this->require_page_capability( $current_slug );

		if ( ! ( new Pages() )->render( $current_slug ) ) {
			$this->render_placeholder_page( $current_slug );
		}
	}

	/**
	 * Get the current menu slug from the request.
	 *
     * @return string
     */
	private function get_current_slug(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the admin page slug only.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'nsolml-overview';
	}

	/**
	 * Require the appropriate capability for a page.
	 *
     * @param string $slug Menu slug.
     * @return void
     */
	private function require_page_capability( string $slug ): void {
		$capability_map = [
			'nsolml-overview'       => 'nsolml_view_dashboard',
			'nsolml-profit-loss'    => 'nsolml_view_reports',
			'nsolml-products'       => 'nsolml_view_dashboard',
			'nsolml-customers'      => 'nsolml_view_dashboard',
			'nsolml-inventory'      => 'nsolml_view_dashboard',
			'nsolml-sales-analytics'=> 'nsolml_view_reports',
			'nsolml-forecasting'    => 'nsolml_view_reports',
			'nsolml-insights'       => 'nsolml_view_insights',
			'nsolml-costs'          => 'nsolml_manage_costs',
			'nsolml-expenses'       => 'nsolml_manage_expenses',
			'nsolml-reports'        => 'nsolml_view_reports',
			'nsolml-whatsapp'       => 'nsolml_manage_whatsapp',
			'nsolml-alerts'         => 'nsolml_manage_alerts',
			'nsolml-settings'       => 'nsolml_manage_settings',
		];

		$capability = $capability_map[ $slug ] ?? 'nsolml_view_dashboard';
		Capabilities::require_cap( $capability );
	}

	/**
	 * Fallback for an unknown page slug.
	 *
	 * @param string $slug Menu slug.
	 * @return void
	 */
	private function render_placeholder_page( string $slug ): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Page not found', 'nsol-margin-ledger-for-woocommerce' ) . '</h1><p>' . esc_html( sprintf( /* translators: %s page slug */ __( 'There is no page called "%s".', 'nsol-margin-ledger-for-woocommerce' ), $slug ) ) . '</p></div>';
	}

	/**
	 * Get all registered page hooks.
	 *
     * @return array<string, string>
     */
	public function get_page_hooks(): array {
		return $this->page_hooks;
	}
}

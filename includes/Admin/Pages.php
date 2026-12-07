<?php
/**
 * Admin page renderers. Server-rendered, no build step; every number comes
 * from ReportData (the order ledger) so pages agree with each other.
 *
 * @package NSOL\MarginLedger\Admin
 */

namespace NSOL\MarginLedger\Admin;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class Pages
 */
class Pages {

	/**
	 * Data access.
	 *
	 * @var ReportData
	 */
	private ReportData $data;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->data = new ReportData();
	}

	/**
	 * Render a page by menu slug.
	 *
	 * @param string $slug Slug.
	 * @return bool False if the slug has no renderer.
	 */
	public function render( string $slug ): bool {
		$map = [
			'nsolml-overview'        => 'overview',
			'nsolml-profit-loss'     => 'profit_loss',
			'nsolml-products'        => 'products',
			'nsolml-customers'       => 'customers',
			'nsolml-inventory'       => 'inventory',
			'nsolml-sales-analytics' => 'sales',
			'nsolml-forecasting'     => 'forecasting',
			'nsolml-insights'        => 'insights',
			'nsolml-costs'           => 'costs',
			'nsolml-expenses'        => 'expenses',
			'nsolml-reports'         => 'reports',
			'nsolml-whatsapp'        => 'whatsapp',
			'nsolml-alerts'          => 'alerts',
			'nsolml-settings'        => 'settings',
		];
		if ( ! isset( $map[ $slug ] ) ) {
			return false;
		}
		$this->{$map[ $slug ]}();
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Shared pieces
	 * ------------------------------------------------------------------- */

	/**
	 * Data-quality banners for a summary (incomplete costs, other currencies,
	 * estimated fees, sync still running).
	 *
	 * @param array $s Summary.
	 * @return void
	 */
	private function quality_banners( array $s ): void {
		if ( \NSOL\MarginLedger\Sync\BackfillJob::is_running() ) {
			$p = \NSOL\MarginLedger\Sync\BackfillJob::get_progress();
			View::banner(
				'info',
				sprintf(
					/* translators: %d: orders processed */
					__( 'Historical orders are still being imported (%d processed so far). Totals will grow until it finishes.', 'nsol-margin-ledger-for-woocommerce' ),
					(int) ( $p['processed'] ?? 0 )
				)
			);
		}
		if ( $s['incomplete_cost_orders'] > 0 ) {
			View::banner(
				'warning',
				sprintf(
					/* translators: %d: number of orders */
					_n( 'Profit is incomplete: %d order contains products with no cost entered, so its COGS is understated and profit is overstated.', 'Profit is incomplete: %d orders contain products with no cost entered, so their COGS is understated and profit is overstated.', $s['incomplete_cost_orders'], 'nsol-margin-ledger-for-woocommerce' ),
					$s['incomplete_cost_orders']
				),
				View::url( 'nsolml-costs', [ 'filter' => 'missing' ] ),
				__( 'Add missing costs', 'nsol-margin-ledger-for-woocommerce' )
			);
		}
		if ( $s['foreign_currency_orders'] > 0 ) {
			View::banner(
				'info',
				sprintf(
					/* translators: 1: number of orders, 2: currency */
					_n( '%1$d order in another currency is not included in these totals (amounts in different currencies are never added together). Totals are in %2$s.', '%1$d orders in other currencies are not included in these totals (amounts in different currencies are never added together). Totals are in %2$s.', $s['foreign_currency_orders'], 'nsol-margin-ledger-for-woocommerce' ),
					$s['foreign_currency_orders'],
					get_woocommerce_currency()
				)
			);
		}
		if ( ! empty( $s['fees_estimated_orders'] ) ) {
			View::banner(
				'info',
				sprintf(
					/* translators: %d: number of orders */
					_n( 'Payment fees for %d order are estimated from your fee rules because the gateway did not record the actual fee.', 'Payment fees for %d orders are estimated from your fee rules because the gateway did not record the actual fee.', $s['fees_estimated_orders'], 'nsol-margin-ledger-for-woocommerce' ),
					$s['fees_estimated_orders']
				)
			);
		}
	}

	/**
	 * Profit display: flags incomplete profit instead of presenting it as final.
	 *
	 * @param float $profit   Profit.
	 * @param bool  $complete Whether all costs are known.
	 * @return string
	 */
	private function profit_text( float $profit, bool $complete ): string {
		return View::money( $profit ) . ( $complete ? '' : ' *' );
	}

	/**
	 * Order status label.
	 *
	 * @param string $status Status without prefix.
	 * @return string
	 */
	private function status_label( string $status ): string {
		$all = wc_get_order_statuses();
		return $all[ 'wc-' . $status ] ?? ucfirst( $status );
	}

	/**
	 * Getting-started checklist, shown on Overview until setup is done or the
	 * user hides it.
	 *
	 * @return void
	 */
	private function setup_checklist(): void {
		if ( get_user_meta( get_current_user_id(), 'nsolml_hide_setup', true ) ) {
			return;
		}
		$st    = $this->data->setup_status();
		$steps = [
			[
				'done'  => $st['costs_missing'] === 0 && $st['sellable'] > 0,
				'title' => __( 'Enter your product costs', 'nsol-margin-ledger-for-woocommerce' ),
				'text'  => $st['sellable'] > 0
					/* translators: 1: products with a cost, 2: all products */
					? sprintf( __( '%1$d of %2$d products have a cost. Profit is only accurate once every product has one.', 'nsol-margin-ledger-for-woocommerce' ), $st['sellable'] - $st['costs_missing'], $st['sellable'] )
					: __( 'Add products in WooCommerce, then enter what each one costs you.', 'nsol-margin-ledger-for-woocommerce' ),
				'url'   => View::url( 'nsolml-costs', [ 'filter' => 'missing' ] ),
				'cta'   => __( 'Add costs', 'nsol-margin-ledger-for-woocommerce' ),
			],
			[
				'done'  => $st['rules_saved'],
				'title' => __( 'Check how profit is calculated', 'nsol-margin-ledger-for-woocommerce' ),
				'text'  => __( 'Tax, shipping, discounts, refunds and payment fees: confirm the defaults match how you do your books.', 'nsol-margin-ledger-for-woocommerce' ),
				'url'   => View::url( 'nsolml-settings' ),
				'cta'   => __( 'Review settings', 'nsol-margin-ledger-for-woocommerce' ),
			],
			[
				'done'  => $st['has_expenses'],
				'title' => __( 'Add your running costs', 'nsol-margin-ledger-for-woocommerce' ),
				'text'  => __( 'Rent, ads, software, salaries: add them so net profit reflects what you actually keep.', 'nsol-margin-ledger-for-woocommerce' ),
				'url'   => View::url( 'nsolml-expenses' ),
				'cta'   => __( 'Add expenses', 'nsol-margin-ledger-for-woocommerce' ),
			],
		];
		$done = count( array_filter( array_column( $steps, 'done' ) ) );
		if ( count( $steps ) === $done ) {
			return;
		}

		echo '<section class="nsolml-card nsolml-setup"><div class="nsolml-card-head"><h2>' . esc_html__( 'Get accurate profit in 3 steps', 'nsol-margin-ledger-for-woocommerce' ) . '</h2>';
		echo '<span class="nsolml-setup-progress">' . esc_html( sprintf( /* translators: 1: done, 2: total */ __( '%1$d of %2$d done', 'nsol-margin-ledger-for-woocommerce' ), $done, count( $steps ) ) ) . '</span></div>';
		echo '<div class="nsolml-progress"><span style="width:' . esc_attr( (string) round( $done / count( $steps ) * 100 ) ) . '%"></span></div><ol class="nsolml-steps">';
		foreach ( $steps as $step ) {
			echo '<li class="' . ( $step['done'] ? 'is-done' : '' ) . '">' . View::icon( $step['done'] ? 'check' : 'circle' ) . '<div><strong>' . esc_html( $step['title'] ) . '</strong><p>' . esc_html( $step['text'] ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			if ( ! $step['done'] ) {
				echo '<a class="button" href="' . esc_url( $step['url'] ) . '">' . esc_html( $step['cta'] ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ol><div class="nsolml-setup-foot">';
		View::form_open( 'hide_setup', 'nsolml-inline-form' );
		echo '<button class="button-link">' . esc_html__( 'Hide this checklist', 'nsol-margin-ledger-for-woocommerce' ) . '</button></form></div></section>';
	}

	/* ---------------------------------------------------------------------
	 * Overview
	 * ------------------------------------------------------------------- */

	/**
	 * Overview dashboard.
	 *
	 * @return void
	 */
	private function overview(): void {
		$r    = ReportData::range_from_request();
		$s    = $this->data->summary( $r['start'], $r['end'] );
		$p    = $this->data->summary( $r['prev_start'], $r['prev_end'] );
		$done = $s['profit_complete'];

		$daily = $this->data->daily_series( $r['start'], $r['end'] );

		View::open( __( 'Overview', 'nsol-margin-ledger-for-woocommerce' ), __( 'Revenue, profit and what needs attention in your store.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );
		$this->setup_checklist();
		$this->quality_banners( $s );

		View::kpis(
			[
				[ 'icon' => 'revenue', 'label' => __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $s['net_revenue'] ), 'change' => View::change( $s['net_revenue'], $p['net_revenue'] ), 'spark' => array_column( $daily, 'net_revenue' ), 'note' => __( 'After refunds and discounts, excluding tax', 'nsol-margin-ledger-for-woocommerce' ) ],
				[ 'icon' => 'profit', 'label' => __( 'Net profit', 'nsol-margin-ledger-for-woocommerce' ), 'value' => $this->profit_text( $s['net_profit'], $done ), 'change' => View::change( $s['net_profit'], $p['net_profit'] ), 'spark' => array_column( $daily, 'net_profit' ), 'tone' => $s['net_profit'] < 0 ? 'bad' : ( $done ? 'good' : 'warn' ), 'note' => $done ? __( 'After COGS, shipping, fees and expenses', 'nsol-margin-ledger-for-woocommerce' ) : __( '* Incomplete: some product costs are missing', 'nsol-margin-ledger-for-woocommerce' ) ],
				[ 'icon' => 'margin', 'label' => __( 'Net margin', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::pct( $s['profit_margin'] ) . ( $done ? '' : ' *' ), 'note' => __( 'Net profit ÷ net revenue', 'nsol-margin-ledger-for-woocommerce' ) ],
				[ 'icon' => 'orders', 'label' => __( 'Orders', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( $s['total_orders'] ), 'change' => View::change( $s['total_orders'], $p['total_orders'] ), 'spark' => array_column( $daily, 'orders' ) ],
				[ 'icon' => 'aov', 'label' => __( 'Average order value', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $s['average_order_value'] ), 'change' => View::change( $s['average_order_value'], $p['average_order_value'] ) ],
				[ 'icon' => 'refund', 'label' => __( 'Refunds', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $s['refunds'] ), 'change' => View::change( $s['refunds'], $p['refunds'] ), 'invert' => true ],
			]
		);

		View::card_open( __( 'Revenue and profit by day', 'nsol-margin-ledger-for-woocommerce' ) );
		View::chart( $daily, 'net_revenue', 'net_profit', __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), __( 'Net profit', 'nsol-margin-ledger-for-woocommerce' ) );
		View::card_close();

		echo '<div class="nsolml-grid-2">';
		View::card_open( __( 'Most profitable products', 'nsol-margin-ledger-for-woocommerce' ), View::link( View::url( 'nsolml-products', [ 'range' => $r['preset'], 'orderby' => 'profit' ] ), __( 'All products', 'nsol-margin-ledger-for-woocommerce' ) ) );
		$items = [];
		foreach ( $this->data->products( $r['start'], $r['end'], 'profit', 6 ) as $prod ) {
			$items[] = [ 'label' => $prod['name'], 'value' => $prod['gross_profit'], 'display' => View::money( $prod['gross_profit'] ) . ( $prod['units_missing_cost'] ? ' *' : '' ) ];
		}
		View::bar_list( $items );
		echo '<p class="nsolml-help">' . esc_html__( 'Gross profit per product: revenue − refunds − cost of goods.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		View::card_close();

		View::card_open( __( 'Needs attention', 'nsol-margin-ledger-for-woocommerce' ), View::link( View::url( 'nsolml-insights' ), __( 'All insights', 'nsol-margin-ledger-for-woocommerce' ) ) );
		$stock    = nsolml()->container()->get( \NSOL\MarginLedger\Inventory\StockAnalytics::class );
		$low      = count( $stock->get_low_stock_products( (int) get_option( 'nsolml_low_stock_threshold', 10 ) ) );
		$out      = count( $stock->get_out_of_stock_products() );
		$missing  = $this->data->incomplete_orders_total();
		echo '<ul class="nsolml-attn">';
		echo '<li>' . View::badge( (string) $out, $out ? 'bad' : 'good' ) . ' ' . View::link( View::url( 'nsolml-inventory' ), __( 'Products out of stock', 'nsol-margin-ledger-for-woocommerce' ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helpers escape.
		echo '<li>' . View::badge( (string) $low, $low ? 'warn' : 'good' ) . ' ' . View::link( View::url( 'nsolml-inventory' ), __( 'Products low on stock', 'nsol-margin-ledger-for-woocommerce' ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<li>' . View::badge( (string) $missing, $missing ? 'warn' : 'good' ) . ' ' . View::link( View::url( 'nsolml-costs', [ 'filter' => 'missing' ] ), __( 'Orders with missing product costs (all time)', 'nsol-margin-ledger-for-woocommerce' ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</ul>';
		foreach ( array_slice( $this->data->insights( 3 ), 0, 3 ) as $in ) {
			echo '<div class="nsolml-insight-mini">' . View::badge( \NSOL\MarginLedger\Insights\BusinessInsights::get_severity_label( $in->severity ), $this->severity_tone( $in->severity ) ) . ' ' . esc_html( $in->title ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		View::card_close();
		echo '</div>';

		View::card_open( __( 'Latest orders', 'nsol-margin-ledger-for-woocommerce' ) );
		$rows = [];
		foreach ( $this->data->recent_orders( $r['start'], $r['end'], 8 ) as $o ) {
			$order  = wc_get_order( (int) $o->order_id );
			$rows[] = [
				'order'   => View::link( $order ? $order->get_edit_order_url() : '', '#' . $o->order_id ),
				'date'    => View::date( $o->report_date ),
				'status'  => $this->status_label( $o->order_status ),
				'revenue__sort' => (float) $o->net_revenue,
				'profit__sort'  => (float) $o->net_profit,
				'order__sort'   => (int) $o->order_id,
				'date__sort'    => $o->report_date,
				'revenue' => View::money( (float) $o->net_revenue, $o->currency ),
				'profit'  => $o->is_base_currency ? View::money( (float) $o->net_profit, $o->currency ) . ( $o->cost_complete ? '' : ' *' ) : View::money( (float) $o->net_profit, $o->currency ) . ' ' . __( '(not in totals)', 'nsol-margin-ledger-for-woocommerce' ),
			];
		}
		View::table(
			[
				'order'   => [ 'label' => __( 'Order', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
				'date'    => __( 'Date', 'nsol-margin-ledger-for-woocommerce' ),
				'status'  => __( 'Status', 'nsol-margin-ledger-for-woocommerce' ),
				'revenue' => [ 'icon' => 'revenue', 'label' => __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'profit'  => [ 'label' => __( 'Order profit', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
			],
			$rows,
			__( 'No orders in this period.', 'nsol-margin-ledger-for-woocommerce' )
		);
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Profit & Loss
	 * ------------------------------------------------------------------- */

	/**
	 * Profit and loss statement, current vs previous period.
	 *
	 * @return void
	 */
	private function profit_loss(): void {
		$r = ReportData::range_from_request( 'this_month' );
		$s = $this->data->summary( $r['start'], $r['end'] );
		$p = $this->data->summary( $r['prev_start'], $r['prev_end'] );
		$settings = ProfitEngine::load_settings();

		View::open( __( 'Profit & Loss', 'nsol-margin-ledger-for-woocommerce' ), __( 'Where revenue goes, line by line, compared with the previous period of the same length.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );
		$this->quality_banners( $s );

		$lines = [
			[ 'gross_revenue', __( 'Gross revenue', 'nsol-margin-ledger-for-woocommerce' ), 1, false ],
			[ 'refunds', __( 'Refunds', 'nsol-margin-ledger-for-woocommerce' ), -1, false ],
			[ 'net_revenue', __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), 1, true ],
			[ 'total_cogs', __( 'Cost of goods sold', 'nsol-margin-ledger-for-woocommerce' ), -1, false ],
			[ 'gross_profit', __( 'Gross profit', 'nsol-margin-ledger-for-woocommerce' ), 1, true ],
			[ 'shipping_cost', __( 'Shipping costs', 'nsol-margin-ledger-for-woocommerce' ), -1, false ],
			[ 'payment_fees', __( 'Payment fees', 'nsol-margin-ledger-for-woocommerce' ), -1, false ],
			[ 'order_expenses', __( 'Order-linked expenses', 'nsol-margin-ledger-for-woocommerce' ), -1, false ],
			[ 'overhead_expenses', __( 'Overhead expenses', 'nsol-margin-ledger-for-woocommerce' ), -1, false ],
			[ 'net_profit', __( 'Net profit', 'nsol-margin-ledger-for-woocommerce' ), 1, true ],
		];
		if ( 'expense' === $settings['discount_treatment'] ) {
			array_splice( $lines, 5, 0, [ [ 'discounts', __( 'Discounts (treated as an expense)', 'nsol-margin-ledger-for-woocommerce' ), -1, false ] ] );
		}

		View::card_open( __( 'Statement', 'nsol-margin-ledger-for-woocommerce' ) );
		echo '<div class="nsolml-table-scroll"><table class="nsolml-table nsolml-pl"><thead><tr><th></th><th class="num">' . esc_html( View::date( $r['start'] ) . ' – ' . View::date( $r['end'] ) ) . '</th><th class="num">' . esc_html__( 'Previous period', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Change', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th class="num">' . esc_html__( '% of net revenue', 'nsol-margin-ledger-for-woocommerce' ) . '</th></tr></thead><tbody>';
		foreach ( $lines as [ $key, $label, $sign, $total ] ) {
			$cur  = (float) $s[ $key ];
			$prev = (float) $p[ $key ];
			$ch   = View::change( $cur, $prev );
			$show = fn( float $v ) => ( $sign < 0 && $v > 0 ? '− ' : '' ) . View::money( $v );
			$flag = 'net_profit' === $key || 'gross_profit' === $key ? ( $s['profit_complete'] ? '' : ' *' ) : '';
			$row_class = $total ? 'is-total' . ( 'net_profit' === $key ? ' is-final' : '' ) : ( $sign < 0 ? 'is-indent' : '' );
			echo '<tr class="' . esc_attr( $row_class ) . '"><th scope="row">' . esc_html( $label ) . '</th>';
			echo '<td class="num">' . esc_html( $show( $cur ) . $flag ) . '</td><td class="num">' . esc_html( $show( $prev ) ) . '</td>';
			echo '<td class="num">' . esc_html( null === $ch ? '—' : ( $ch >= 0 ? '+' : '' ) . number_format_i18n( $ch, 1 ) . '%' ) . '</td>';
			echo '<td class="num">' . esc_html( $s['net_revenue'] > 0 ? number_format_i18n( $cur / $s['net_revenue'] * 100, 1 ) . '%' : '—' ) . '</td></tr>';
		}
		echo '<tr class="is-total"><th scope="row">' . esc_html__( 'Net margin', 'nsol-margin-ledger-for-woocommerce' ) . '</th><td class="num">' . esc_html( View::pct( $s['profit_margin'] ) ) . '</td><td class="num">' . esc_html( View::pct( $p['profit_margin'] ) ) . '</td><td></td><td></td></tr>';
		echo '</tbody></table></div>';

		echo '<p class="nsolml-help">';
		echo esc_html(
			sprintf(
				/* translators: 1: tax amount, 2: discounts, 3: shipping charged */
				__( 'Not shown as revenue: tax collected %1$s (a liability). Discounts given: %2$s (already deducted from gross revenue). Shipping charged to customers: %3$s.', 'nsol-margin-ledger-for-woocommerce' ),
				View::money( $s['tax_collected'] ),
				View::money( $s['discounts'] ),
				View::money( $s['shipping_revenue'] )
			)
		);
		echo ' ' . View::link( View::url( 'nsolml-settings' ), __( 'Change how profit is calculated', 'nsol-margin-ledger-for-woocommerce' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! $s['profit_complete'] ) {
			echo '<p class="nsolml-help">' . esc_html__( '* Profit is overstated because some products have no cost entered.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		}
		View::card_close();

		echo '<div class="nsolml-grid-2">';
		View::card_open( __( 'Expenses by category', 'nsol-margin-ledger-for-woocommerce' ), View::link( View::url( 'nsolml-expenses' ), __( 'Manage expenses', 'nsol-margin-ledger-for-woocommerce' ) ) );
		$cats  = $this->data->expense_categories();
		$items = [];
		foreach ( $this->data->expense_summary( $r['start'], $r['end'] ) as $e ) {
			$items[] = [ 'label' => ( $cats[ $e->category ] ?? $e->category ) . ( get_woocommerce_currency() !== $e->currency ? ' (' . $e->currency . ')' : '' ), 'value' => (float) $e->total, 'display' => View::money( (float) $e->total, $e->currency ) ];
		}
		View::bar_list( $items );
		View::card_close();

		View::card_open( __( 'Daily profit', 'nsol-margin-ledger-for-woocommerce' ) );
		View::chart( $this->data->daily_series( $r['start'], $r['end'] ), 'gross_profit', 'net_profit', __( 'Gross profit', 'nsol-margin-ledger-for-woocommerce' ), __( 'Net profit', 'nsol-margin-ledger-for-woocommerce' ) );
		View::card_close();
		echo '</div>';
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Products
	 * ------------------------------------------------------------------- */

	/**
	 * Product profitability.
	 *
	 * @return void
	 */
	private function products(): void {
		$r       = ReportData::range_from_request();
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'revenue'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows    = $this->data->products( $r['start'], $r['end'], $orderby );

		View::open( __( 'Products', 'nsol-margin-ledger-for-woocommerce' ), __( 'Which products make money, and which only make revenue.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );

		$missing = array_sum( array_column( $rows, 'units_missing_cost' ) );
		if ( $missing > 0 ) {
			View::banner( 'warning', sprintf( /* translators: %d units */ _n( '%d unit sold has no product cost, so profit for those products is overstated (marked *).', '%d units sold have no product cost, so profit for those products is overstated (marked *).', $missing, 'nsol-margin-ledger-for-woocommerce' ), $missing ), View::url( 'nsolml-costs', [ 'filter' => 'missing' ] ), __( 'Add missing costs', 'nsol-margin-ledger-for-woocommerce' ) );
		}

		$tabs = [
			'revenue' => __( 'Top revenue', 'nsol-margin-ledger-for-woocommerce' ),
			'profit'  => __( 'Top profit', 'nsol-margin-ledger-for-woocommerce' ),
			'margin'  => __( 'Best margin', 'nsol-margin-ledger-for-woocommerce' ),
			'units'   => __( 'Most units', 'nsol-margin-ledger-for-woocommerce' ),
			'loss'    => __( 'Lowest profit', 'nsol-margin-ledger-for-woocommerce' ),
		];
		echo '<nav class="nsolml-tabs-nav">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="' . ( $orderby === $key ? 'is-active' : '' ) . '" href="' . esc_url( View::url( 'nsolml-products', [ 'orderby' => $key, 'range' => $r['preset'], 'start' => $r['start'], 'end' => $r['end'] ] ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		View::card_open( __( 'Product profitability', 'nsol-margin-ledger-for-woocommerce' ) );
		$table = [];
		foreach ( $rows as $p ) {
			$flag = $p['units_missing_cost'] > 0;
			if ( $p['gross_profit'] < 0 ) {
				$status = View::badge( __( 'Loss', 'nsol-margin-ledger-for-woocommerce' ), 'bad' );
			} elseif ( $flag ) {
				$status = View::badge( __( 'Cost missing', 'nsol-margin-ledger-for-woocommerce' ), 'warn' );
			} elseif ( null !== $p['margin'] && $p['margin'] < (float) nsolml()->container()->get( \NSOL\MarginLedger\Notifications\AlertEngine::class )->get_threshold( 'low_product_margin_percent' ) ) {
				$status = View::badge( __( 'Low margin', 'nsol-margin-ledger-for-woocommerce' ), 'warn' );
			} else {
				$status = View::badge( __( 'Healthy', 'nsol-margin-ledger-for-woocommerce' ), 'good' );
			}
			$table[] = [
				'name'    => View::link( (string) $p['edit_url'], $p['name'] ) . ( $p['sku'] ? ' <span class="nsolml-muted">' . esc_html( $p['sku'] ) . '</span>' : '' ),
				'units__sort'   => $p['units'],
				'revenue__sort' => $p['net_revenue'],
				'cogs__sort'    => $p['cogs'],
				'profit__sort'  => $p['gross_profit'],
				'margin__sort'  => $p['margin'] ?? -999999,
				'stock__sort'   => $p['stock'] ?? -1,
				'units'   => number_format_i18n( $p['units'] ) . ( $p['units_refunded'] ? ' (' . sprintf( /* translators: %d refunded units */ __( '%d refunded', 'nsol-margin-ledger-for-woocommerce' ), $p['units_refunded'] ) . ')' : '' ),
				'revenue' => View::money( $p['net_revenue'] ),
				'cogs'    => View::money( $p['cogs'] ),
				'profit'  => View::money( $p['gross_profit'] ) . ( $flag ? ' *' : '' ),
				'margin'  => View::pct( $p['margin'] ) . ( $flag ? ' *' : '' ),
				'stock'   => null === $p['stock'] ? '—' : number_format_i18n( $p['stock'] ),
				'status'  => $status,
			];
		}
		View::table(
			[
				'name'    => [ 'label' => __( 'Product', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
				'units'   => [ 'label' => __( 'Units sold', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'revenue' => [ 'icon' => 'revenue', 'label' => __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'cogs'    => [ 'label' => __( 'COGS', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'profit'  => [ 'label' => __( 'Gross profit', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'margin'  => [ 'label' => __( 'Margin', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'stock'   => [ 'label' => __( 'Stock', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'status'  => [ 'label' => __( 'Status', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
			],
			$table,
			__( 'No product sales in this period.', 'nsol-margin-ledger-for-woocommerce' )
		);
		echo '<p class="nsolml-help">' . esc_html__( 'Net revenue = product line revenue after discounts and refunds, excluding tax. Gross profit = net revenue − cost of goods. Shipping, payment fees and expenses are not split across products; see Profit & Loss for those.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Customers
	 * ------------------------------------------------------------------- */

	/**
	 * Customers and lifetime value.
	 *
	 * @return void
	 */
	private function customers(): void {
		$r        = ReportData::range_from_request();
		$segment  = isset( $_GET['segment'] ) ? sanitize_key( wp_unslash( $_GET['segment'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$metrics  = nsolml()->container()->get( \NSOL\MarginLedger\Customers\CustomerAnalytics::class )->get_customer_metrics( $r['start'], $r['end'] );
		$labels   = \NSOL\MarginLedger\Customers\CLVCalculator::get_segment_labels();
		$counts   = $this->data->segment_counts();

		View::open( __( 'Customers', 'nsol-margin-ledger-for-woocommerce' ), __( 'Who buys, who comes back, and what each customer is worth.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );

		View::kpis(
			[
				[ 'icon' => 'users', 'label' => __( 'Customers who ordered', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( $metrics['total_customers'] ) ],
				[ 'icon' => 'users', 'label' => __( 'New customers', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( $metrics['new_customers'] ) ],
				[ 'icon' => 'refund', 'label' => __( 'Returning customers', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( $metrics['returning_customers'] ) ],
				[ 'icon' => 'revenue', 'label' => __( 'Revenue from returning customers', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::pct( $metrics['returning_revenue_share'] ) ],
				[ 'icon' => 'margin', 'label' => __( 'Repeat purchase rate', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::pct( $metrics['repeat_purchase_rate'] ), 'note' => __( 'Customers in this period with 2+ orders ever', 'nsol-margin-ledger-for-woocommerce' ) ],
				[ 'icon' => 'aov', 'label' => __( 'Average order value', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $metrics['average_order_value'] ) ],
			]
		);

		echo '<nav class="nsolml-tabs-nav">';
		echo '<a class="' . ( '' === $segment ? 'is-active' : '' ) . '" href="' . esc_url( View::url( 'nsolml-customers', [ 'range' => $r['preset'] ] ) ) . '">' . esc_html__( 'All', 'nsol-margin-ledger-for-woocommerce' ) . ' <span class="nsolml-count">' . esc_html( number_format_i18n( array_sum( $counts ) ) ) . '</span></a>';
		foreach ( $labels as $key => $label ) {
			echo '<a class="' . ( $segment === $key ? 'is-active' : '' ) . '" href="' . esc_url( View::url( 'nsolml-customers', [ 'segment' => $key, 'range' => $r['preset'] ] ) ) . '">' . esc_html( $label ) . ' <span class="nsolml-count">' . esc_html( number_format_i18n( $counts[ $key ] ?? 0 ) ) . '</span></a>';
		}
		echo '</nav>';

		View::card_open( __( 'Customers by lifetime revenue', 'nsol-margin-ledger-for-woocommerce' ) );
		$rows = [];
		foreach ( $this->data->customers( $segment, 50 ) as $c ) {
			$who    = $this->data->customer_label( $c );
			$rows[] = [
				'name'    => View::link( $who['url'], $who['name'] ),
				'orders__sort'  => (int) $c->total_orders,
				'revenue__sort' => (float) $c->total_revenue,
				'profit__sort'  => (float) $c->total_profit,
				'aov__sort'     => (float) $c->average_order_value,
				'last__sort'    => (string) $c->last_order_date,
				'clv__sort'     => (float) $c->clv_estimated,
				'orders'  => number_format_i18n( (int) $c->total_orders ),
				'revenue' => View::money( (float) $c->total_revenue ),
				'profit'  => View::money( (float) $c->total_profit ) . ( $c->profit_complete ? '' : ' *' ),
				'aov'     => View::money( (float) $c->average_order_value ),
				'last'    => $c->last_order_date ? View::date( $c->last_order_date ) : '—',
				'clv'     => (float) $c->clv_estimated > 0 ? View::money( (float) $c->clv_estimated ) : '—',
				'segment' => View::badge( $labels[ $c->segment ] ?? $c->segment, in_array( $c->segment, [ 'at_risk', 'inactive' ], true ) ? 'warn' : ( 'vip' === $c->segment ? 'good' : 'muted' ) ),
			];
		}
		View::table(
			[
				'name'    => [ 'label' => __( 'Customer', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
				'orders'  => [ 'icon' => 'orders', 'label' => __( 'Orders', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'revenue' => [ 'label' => __( 'Revenue', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'profit'  => [ 'label' => __( 'Profit', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'aov'     => [ 'label' => __( 'Avg order', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'last'    => __( 'Last order', 'nsol-margin-ledger-for-woocommerce' ),
				'clv'     => [ 'label' => __( 'Est. yearly value', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'segment' => [ 'label' => __( 'Segment', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
			],
			$rows,
			__( 'No customers yet.', 'nsol-margin-ledger-for-woocommerce' )
		);
		echo '<p class="nsolml-help">' . esc_html__( 'Lifetime figures cover all counted orders, not just the selected period. Estimated yearly value = average order value × orders per year so far, shown only for customers with 2 or more orders. Guests are identified by a hash of their email; the plugin does not store email addresses.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Inventory
	 * ------------------------------------------------------------------- */

	/**
	 * Inventory status.
	 *
	 * @return void
	 */
	private function inventory(): void {
		$stock     = nsolml()->container()->get( \NSOL\MarginLedger\Inventory\StockAnalytics::class );
		$threshold = (int) get_option( 'nsolml_low_stock_threshold', 10 );
		$val       = $stock->get_inventory_valuation();
		$low       = $stock->get_low_stock_products( $threshold );
		$out       = $stock->get_out_of_stock_products();

		View::open( __( 'Inventory', 'nsol-margin-ledger-for-woocommerce' ), __( 'Stock value, what is running low, and how long it will last.', 'nsol-margin-ledger-for-woocommerce' ) );
		if ( $val['products_missing_cost'] > 0 ) {
			View::banner( 'warning', sprintf( /* translators: 1: products, 2: units */ __( 'Stock value is understated: %1$d products (%2$d units in stock) have no cost entered and are not valued.', 'nsol-margin-ledger-for-woocommerce' ), $val['products_missing_cost'], $val['units_missing_cost'] ), View::url( 'nsolml-costs', [ 'filter' => 'missing' ] ), __( 'Add missing costs', 'nsol-margin-ledger-for-woocommerce' ) );
		}

		View::kpis(
			[
				[ 'icon' => 'revenue', 'label' => __( 'Stock value at cost', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( (float) $val['total_value'] ) . ( $val['products_missing_cost'] ? ' *' : '' ) ],
				[ 'icon' => 'box', 'label' => __( 'Units in stock', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( (int) $val['total_units'] ) ],
				[ 'icon' => 'box', 'label' => __( 'Stock-tracked products', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( (int) $val['products'] ) ],
				[ 'icon' => 'alert', 'label' => __( 'Low on stock', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( count( $low ) ), 'tone' => $low ? 'warn' : '' , 'note' => sprintf( /* translators: %d threshold */ __( 'At or below %d units', 'nsol-margin-ledger-for-woocommerce' ), $threshold ) ],
				[ 'icon' => 'alert', 'label' => __( 'Out of stock', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( count( $out ) ), 'tone' => $out ? 'bad' : '' ],
			]
		);

		// Sales velocity from the last 30 days.
		$today = current_time( 'Y-m-d' );
		$from  = gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) );
		$sold  = [];
		foreach ( $this->data->products( $from, $today ) as $p ) {
			$sold[ $p['variation_id'] ?: $p['product_id'] ] = $p['units'];
		}

		View::card_open( __( 'Low stock', 'nsol-margin-ledger-for-woocommerce' ) );
		$rows = [];
		foreach ( $low as $item ) {
			$per_day = ( $sold[ $item->product_id ] ?? 0 ) / 30;
			$rows[]  = [
				'name'  => View::link( (string) get_edit_post_link( wp_get_post_parent_id( $item->product_id ) ?: $item->product_id, 'raw' ), $item->product_name ),
				'stock__sort' => (int) $item->stock_quantity,
				'rate__sort'  => $per_day,
				'days__sort'  => $per_day > 0 ? floor( $item->stock_quantity / $per_day ) : PHP_INT_MAX,
				'stock' => number_format_i18n( $item->stock_quantity ),
				'rate'  => $per_day > 0 ? number_format_i18n( $per_day, 1 ) : '0',
				'days'  => $per_day > 0 ? number_format_i18n( floor( $item->stock_quantity / $per_day ) ) : __( 'No recent sales', 'nsol-margin-ledger-for-woocommerce' ),
			];
		}
		View::table(
			[
				'name'  => [ 'label' => __( 'Product', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
				'stock' => [ 'label' => __( 'In stock', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'rate'  => [ 'label' => __( 'Sold per day (30d)', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
				'days'  => [ 'label' => __( 'Days left', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
			],
			$rows,
			__( 'Nothing is low on stock.', 'nsol-margin-ledger-for-woocommerce' )
		);
		View::card_close();

		View::card_open( __( 'Out of stock', 'nsol-margin-ledger-for-woocommerce' ) );
		$rows = [];
		foreach ( $out as $item ) {
			$id     = (int) ( is_object( $item ) ? $item->product_id : ( $item['product_id'] ?? 0 ) );
			$name   = is_object( $item ) ? $item->product_name : ( $item['product_name'] ?? '' );
			$rows[] = [
				'name' => View::link( (string) get_edit_post_link( wp_get_post_parent_id( $id ) ?: $id, 'raw' ), (string) $name ),
				'sold__sort' => (int) ( $sold[ $id ] ?? 0 ),
				'sold' => number_format_i18n( $sold[ $id ] ?? 0 ),
			];
		}
		View::table(
			[
				'name' => [ 'label' => __( 'Product', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
				'sold' => [ 'label' => __( 'Units sold (30d)', 'nsol-margin-ledger-for-woocommerce' ), 'num' => true ],
			],
			$rows,
			__( 'Nothing is out of stock.', 'nsol-margin-ledger-for-woocommerce' )
		);
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Sales analytics
	 * ------------------------------------------------------------------- */

	/**
	 * Sales breakdowns.
	 *
	 * @return void
	 */
	private function sales(): void {
		$r = ReportData::range_from_request();
		$s = $this->data->summary( $r['start'], $r['end'] );
		$p = $this->data->summary( $r['prev_start'], $r['prev_end'] );

		View::open( __( 'Sales Analytics', 'nsol-margin-ledger-for-woocommerce' ), __( 'How, when and through which payment methods you sell.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );
		$this->quality_banners( $s );

		View::kpis(
			[
				[ 'icon' => 'revenue', 'label' => __( 'Gross revenue', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $s['gross_revenue'] ), 'change' => View::change( $s['gross_revenue'], $p['gross_revenue'] ) ],
				[ 'icon' => 'revenue', 'label' => __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $s['net_revenue'] ), 'change' => View::change( $s['net_revenue'], $p['net_revenue'] ) ],
				[ 'icon' => 'orders', 'label' => __( 'Orders', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( $s['total_orders'] ), 'change' => View::change( $s['total_orders'], $p['total_orders'] ) ],
				[ 'icon' => 'box', 'label' => __( 'Items sold', 'nsol-margin-ledger-for-woocommerce' ), 'value' => number_format_i18n( $s['total_products_sold'] ), 'change' => View::change( $s['total_products_sold'], $p['total_products_sold'] ) ],
				[ 'icon' => 'margin', 'label' => __( 'Discounts given', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $s['discounts'] ), 'change' => View::change( $s['discounts'], $p['discounts'] ), 'invert' => true ],
				[ 'icon' => 'refund', 'label' => __( 'Refund rate', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::pct( $s['gross_revenue'] > 0 ? $s['refunds'] / $s['gross_revenue'] * 100 : null ), 'note' => __( 'Refunded value ÷ gross revenue', 'nsol-margin-ledger-for-woocommerce' ) ],
			]
		);

		View::card_open( __( 'Orders and revenue by day', 'nsol-margin-ledger-for-woocommerce' ) );
		View::chart( $this->data->daily_series( $r['start'], $r['end'] ), 'net_revenue', 'gross_profit', __( 'Net revenue', 'nsol-margin-ledger-for-woocommerce' ), __( 'Gross profit', 'nsol-margin-ledger-for-woocommerce' ) );
		View::card_close();

		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];
		echo '<div class="nsolml-grid-3">';
		View::card_open( __( 'By payment method', 'nsol-margin-ledger-for-woocommerce' ) );
		$items = [];
		foreach ( $this->data->breakdown( $r['start'], $r['end'], 'payment_method' ) as $b ) {
			$label   = $b->label ? ( isset( $gateways[ $b->label ] ) ? $gateways[ $b->label ]->get_title() : $b->label ) : __( 'None / manual', 'nsol-margin-ledger-for-woocommerce' );
			$items[] = [ 'label' => $label . ' (' . (int) $b->orders . ')', 'value' => (float) $b->net_revenue, 'display' => View::money( (float) $b->net_revenue ) ];
		}
		View::bar_list( $items );
		View::card_close();

		View::card_open( __( 'By order status', 'nsol-margin-ledger-for-woocommerce' ) );
		$items = [];
		foreach ( $this->data->breakdown( $r['start'], $r['end'], 'order_status' ) as $b ) {
			$items[] = [ 'label' => $this->status_label( (string) $b->label ) . ' (' . (int) $b->orders . ')', 'value' => (float) $b->net_revenue, 'display' => View::money( (float) $b->net_revenue ) ];
		}
		View::bar_list( $items );
		View::card_close();

		View::card_open( __( 'By day of week', 'nsol-margin-ledger-for-woocommerce' ) );
		global $wp_locale;
		$by_day = [];
		foreach ( $this->data->breakdown( $r['start'], $r['end'], 'weekday' ) as $b ) {
			$by_day[ (int) $b->label ] = $b;
		}
		$items = [];
		for ( $d = 0; $d < 7; $d++ ) { // MySQL WEEKDAY(): 0 = Monday.
			$b       = $by_day[ $d ] ?? null;
			$items[] = [ 'label' => $wp_locale->get_weekday( ( $d + 1 ) % 7 ) . ' (' . ( $b ? (int) $b->orders : 0 ) . ')', 'value' => $b ? (float) $b->net_revenue : 0.0, 'display' => View::money( $b ? (float) $b->net_revenue : 0.0 ) ];
		}
		View::bar_list( array_sum( array_column( $items, 'value' ) ) ? $items : [] );
		View::card_close();
		echo '</div>';
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Forecasting
	 * ------------------------------------------------------------------- */

	/**
	 * Revenue projection.
	 *
	 * @return void
	 */
	private function forecasting(): void {
		$days = isset( $_GET['days'] ) ? min( 90, max( 7, absint( $_GET['days'] ) ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f    = $this->data->projection( $days );

		View::open( __( 'Forecasting', 'nsol-margin-ledger-for-woocommerce' ), __( 'A simple projection from your recent sales. Treat it as a guide, not a promise.', 'nsol-margin-ledger-for-woocommerce' ) );

		if ( ! $f['ok'] ) {
			View::banner( 'info', sprintf( /* translators: 1: days of history, 2: days needed */ __( 'Not enough history yet: forecasts need %2$d days of sales and the store has %1$d. This page will fill in automatically.', 'nsol-margin-ledger-for-woocommerce' ), $f['history_days'], $f['needed_days'] ) );
			View::close();
			return;
		}

		echo '<form method="get" class="nsolml-inline-form"><input type="hidden" name="page" value="nsolml-forecasting"><label>' . esc_html__( 'Project the next', 'nsol-margin-ledger-for-woocommerce' ) . ' <select name="days" data-nsolml-autosubmit>';
		foreach ( [ 7, 14, 30, 60, 90 ] as $d ) {
			echo '<option value="' . (int) $d . '"' . selected( $days, $d, false ) . '>' . esc_html( sprintf( /* translators: %d days */ _n( '%d day', '%d days', $d, 'nsol-margin-ledger-for-woocommerce' ), $d ) ) . '</option>';
		}
		echo '</select></label></form>';

		View::kpis(
			[
				[ 'icon' => 'chart', 'label' => __( 'Projected net revenue', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $f['revenue'] ), 'note' => sprintf( /* translators: 1: low, 2: high */ __( 'Likely range %1$s – %2$s', 'nsol-margin-ledger-for-woocommerce' ), View::money( $f['revenue_low'] ), View::money( $f['revenue_high'] ) ) ],
				[ 'icon' => 'profit', 'label' => __( 'Projected net profit', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $f['profit'] ) ],
				[ 'icon' => 'calendar', 'label' => __( 'Average per day (last 28 days)', 'nsol-margin-ledger-for-woocommerce' ), 'value' => View::money( $f['avg_revenue'] ) ],
				[ 'icon' => 'profit', 'label' => __( 'Trend across the 4 weeks', 'nsol-margin-ledger-for-woocommerce' ), 'value' => null === $f['trend_pct'] ? '—' : ( $f['trend_pct'] >= 0 ? '+' : '' ) . number_format_i18n( $f['trend_pct'], 1 ) . '%', 'tone' => null === $f['trend_pct'] ? '' : ( $f['trend_pct'] >= 0 ? 'good' : 'warn' ) ],
			]
		);

		View::card_open( __( 'Weekly average revenue per day', 'nsol-margin-ledger-for-woocommerce' ) );
		$items = [];
		foreach ( $f['weekly'] as $i => $v ) {
			$items[] = [ 'label' => sprintf( /* translators: %d week number */ __( 'Week %d', 'nsol-margin-ledger-for-woocommerce' ), $i + 1 ), 'value' => $v, 'display' => View::money( $v ) ];
		}
		View::bar_list( $items );
		echo '<p class="nsolml-help">' . esc_html( sprintf( /* translators: 1: start, 2: end */ __( 'Method: average daily net revenue and net profit from %1$s to %2$s, multiplied by the number of days ahead. The range uses the slowest and fastest of those four weeks. It does not model seasonality, promotions or stock-outs.', 'nsol-margin-ledger-for-woocommerce' ), View::date( $f['window_start'] ), View::date( $f['window_end'] ) ) ) . '</p>';
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Insights
	 * ------------------------------------------------------------------- */

	/**
	 * Severity to badge tone.
	 *
	 * @param string $severity Severity.
	 * @return string
	 */
	private function severity_tone( string $severity ): string {
		return [ 'critical' => 'bad', 'warning' => 'warn', 'opportunity' => 'good' ][ $severity ] ?? 'info';
	}

	/**
	 * Business insights.
	 *
	 * @return void
	 */
	private function insights(): void {
		View::open( __( 'Business Insights', 'nsol-margin-ledger-for-woocommerce' ), __( 'Automatic checks on revenue, margins, refunds, fees and stock. Refreshed daily.', 'nsol-margin-ledger-for-woocommerce' ) );

		View::form_open( 'gen_insights', 'nsolml-inline-form' );
		submit_button( __( 'Refresh insights now', 'nsol-margin-ledger-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';

		$list = $this->data->insights();
		if ( empty( $list ) ) {
			View::card_open( __( 'Insights', 'nsol-margin-ledger-for-woocommerce' ) );
			View::empty_state( __( 'All clear. Insights appear here when the daily checks find something worth your attention, such as a sales drop, a loss-making product or rising refunds.', 'nsol-margin-ledger-for-woocommerce' ), View::url( 'nsolml-alerts' ), __( 'Adjust alert thresholds', 'nsol-margin-ledger-for-woocommerce' ) );
			View::card_close();
		}
		foreach ( $list as $in ) {
			echo '<section class="nsolml-card nsolml-insight nsolml-insight--' . esc_attr( $this->severity_tone( $in->severity ) ) . '"><div class="nsolml-card-body">';
			echo '<div class="nsolml-insight-head">' . View::badge( \NSOL\MarginLedger\Insights\BusinessInsights::get_severity_label( $in->severity ), $this->severity_tone( $in->severity ) ) . ' <span class="nsolml-muted">' . esc_html( \NSOL\MarginLedger\Insights\BusinessInsights::get_category_label( $in->category ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( null !== $in->confidence ) {
				echo ' <span class="nsolml-muted">· ' . esc_html( \NSOL\MarginLedger\Insights\BusinessInsights::get_confidence_label( (float) $in->confidence ) ) . '</span>';
			}
			echo '</div><h3>' . esc_html( $in->title ) . '</h3><p>' . esc_html( $in->description ) . '</p>';
			if ( $in->recommended_action ) {
				echo '<p><strong>' . esc_html__( 'Suggested action:', 'nsol-margin-ledger-for-woocommerce' ) . '</strong> ' . esc_html( $in->recommended_action ) . '</p>';
			}
			echo '<p class="nsolml-muted">' . esc_html( View::date( $in->data_period_start ) . ' – ' . View::date( $in->data_period_end ) ) . '</p>';
			View::form_open( 'dismiss_insight', 'nsolml-inline-form' );
			echo '<input type="hidden" name="insight_id" value="' . (int) $in->id . '"><button class="button-link">' . esc_html__( 'Dismiss', 'nsol-margin-ledger-for-woocommerce' ) . '</button></form>';
			echo '</div></section>';
		}
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Product costs
	 * ------------------------------------------------------------------- */

	/**
	 * Product cost editor.
	 *
	 * @return void
	 */
	private function costs(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		$filter = isset( $_GET['filter'] ) && 'missing' === sanitize_key( wp_unslash( $_GET['filter'] ) ) ? 'missing' : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		// phpcs:enable
		$res = $this->data->cost_rows( $search, $filter, $paged );

		View::open( __( 'Product Costs', 'nsol-margin-ledger-for-woocommerce' ), __( 'Enter what each product costs you. Profit cannot be calculated without it.', 'nsol-margin-ledger-for-woocommerce' ) );

		echo '<form method="get" class="nsolml-toolbar"><input type="hidden" name="page" value="nsolml-costs">';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search products', 'nsol-margin-ledger-for-woocommerce' ) . '"> ';
		echo '<select name="filter"><option value="all">' . esc_html__( 'All products', 'nsol-margin-ledger-for-woocommerce' ) . '</option><option value="missing"' . selected( $filter, 'missing', false ) . '>' . esc_html__( 'Missing cost only', 'nsol-margin-ledger-for-woocommerce' ) . '</option></select> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'nsol-margin-ledger-for-woocommerce' ) . '</button></form>';

		View::card_open( sprintf( /* translators: %d products */ _n( '%d product', '%d products', $res['total'], 'nsol-margin-ledger-for-woocommerce' ), $res['total'] ) );
		if ( empty( $res['rows'] ) ) {
			if ( 'missing' === $filter && '' === $search ) {
				View::empty_state( __( 'Every product has a cost. Profit figures are complete.', 'nsol-margin-ledger-for-woocommerce' ), View::url( 'nsolml-costs' ), __( 'Show all products', 'nsol-margin-ledger-for-woocommerce' ) );
			} elseif ( '' !== $search ) {
				View::empty_state( __( 'No products match your search.', 'nsol-margin-ledger-for-woocommerce' ), View::url( 'nsolml-costs' ), __( 'Clear search', 'nsol-margin-ledger-for-woocommerce' ) );
			} else {
				View::empty_state( __( 'No products yet. Add products in WooCommerce, then enter their costs here.', 'nsol-margin-ledger-for-woocommerce' ), admin_url( 'post-new.php?post_type=product' ), __( 'Add a product', 'nsol-margin-ledger-for-woocommerce' ) );
			}
		} else {
			View::form_open( 'save_costs' );
			echo '<input type="hidden" name="s" value="' . esc_attr( $search ) . '"><input type="hidden" name="filter" value="' . esc_attr( $filter ) . '"><input type="hidden" name="paged" value="' . (int) $paged . '">';
			echo '<div class="nsolml-table-scroll"><table class="nsolml-table"><thead><tr><th>' . esc_html__( 'Product', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th>' . esc_html__( 'SKU', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Price', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th class="num">' . esc_html( sprintf( /* translators: %s currency */ __( 'Unit cost (%s)', 'nsol-margin-ledger-for-woocommerce' ), get_woocommerce_currency() ) ) . '</th><th class="num">' . esc_html__( 'Margin at this price', 'nsol-margin-ledger-for-woocommerce' ) . '</th></tr></thead><tbody>';
			foreach ( $res['rows'] as $row ) {
				$key    = $row['product_id'] . ':' . $row['variation_id'];
				$val    = null === $row['cost'] ? '' : wc_format_localized_decimal( (string) round( $row['cost'], 4 ) );
				$margin = null !== $row['cost'] && $row['price'] > 0 ? ( $row['price'] - $row['cost'] ) / $row['price'] * 100 : null;
				echo '<tr><td>' . View::link( (string) get_edit_post_link( $row['product_id'], 'raw' ), $row['name'] ) . ( null === $row['cost'] ? ' ' . View::badge( __( 'No cost', 'nsol-margin-ledger-for-woocommerce' ), 'warn' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td>' . esc_html( $row['sku'] ) . '</td><td class="num">' . esc_html( View::money( $row['price'] ) ) . '</td>';
				echo '<td class="num"><input type="text" inputmode="decimal" class="nsolml-cost-input" name="cost[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '" placeholder="—"><input type="hidden" name="original[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '"></td>';
				echo '<td class="num">' . esc_html( View::pct( $margin ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<p class="nsolml-help">' . esc_html__( 'A product\'s first cost applies to all of its past orders. Changing an existing cost applies from today, so past profit is kept. Variations without their own cost use the parent product\'s cost.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
			submit_button( __( 'Save costs', 'nsol-margin-ledger-for-woocommerce' ) );
			echo '</form>';

			if ( $res['pages'] > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( [ 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $res['pages'] ] ) ) . '</div></div>';
			}
		}
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Expenses
	 * ------------------------------------------------------------------- */

	/**
	 * Expenses.
	 *
	 * @return void
	 */
	private function expenses(): void {
		$r    = ReportData::range_from_request( 'this_month' );
		$cats = $this->data->expense_categories();

		View::open( __( 'Expenses', 'nsol-margin-ledger-for-woocommerce' ), __( 'Costs that are not product costs: rent, ads, salaries, software, packaging.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );

		echo '<div class="nsolml-grid-2 nsolml-grid-2--wide-right">';
		View::card_open( __( 'Add an expense', 'nsol-margin-ledger-for-woocommerce' ) );
		View::form_open( 'add_expense', 'nsolml-form' );
		echo '<p><label>' . esc_html( sprintf( /* translators: %s currency */ __( 'Amount (%s)', 'nsol-margin-ledger-for-woocommerce' ), get_woocommerce_currency() ) ) . '<input type="text" inputmode="decimal" name="amount" required></label></p>';
		echo '<p><label>' . esc_html__( 'Category', 'nsol-margin-ledger-for-woocommerce' ) . '<select name="category" required>';
		foreach ( $cats as $slug => $name ) {
			echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $name ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Date', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="date" name="expense_date" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '" required></label></p>';
		echo '<p><label>' . esc_html__( 'Description', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="text" name="description" maxlength="500"></label></p>';
		echo '<p><label>' . esc_html__( 'Order number (optional)', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="number" min="1" name="order_id"></label><span class="nsolml-help">' . esc_html__( 'Link it to an order to count it in that order\'s profit (for example, a courier charge). Leave empty for overhead. An order expense is recorded in the order\'s currency.', 'nsol-margin-ledger-for-woocommerce' ) . '</span></p>';
		echo '<p><label class="nsolml-check"><input type="checkbox" name="is_recurring" value="1"> ' . esc_html__( 'Recurring (for your reference; it is not repeated automatically)', 'nsol-margin-ledger-for-woocommerce' ) . '</label></p>';
		submit_button( __( 'Add expense', 'nsol-margin-ledger-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form>';
		View::card_close();

		View::card_open( __( 'Totals for this period', 'nsol-margin-ledger-for-woocommerce' ) );
		$sum   = $this->data->expense_summary( $r['start'], $r['end'] );
		$items = [];
		foreach ( $sum as $e ) {
			$items[] = [ 'label' => ( $cats[ $e->category ] ?? $e->category ) . ' (' . (int) $e->n . ')', 'value' => (float) $e->total, 'display' => View::money( (float) $e->total, $e->currency ) ];
		}
		View::bar_list( $items );
		$by_cur = [];
		foreach ( $sum as $e ) {
			$by_cur[ $e->currency ] = ( $by_cur[ $e->currency ] ?? 0 ) + (float) $e->total;
		}
		foreach ( $by_cur as $cur => $total ) {
			echo '<p class="nsolml-total-line">' . esc_html( sprintf( /* translators: %s total */ __( 'Total: %s', 'nsol-margin-ledger-for-woocommerce' ), View::money( $total, $cur ) ) ) . '</p>';
		}
		View::card_close();
		echo '</div>';

		View::card_open( __( 'Expenses', 'nsol-margin-ledger-for-woocommerce' ) );
		$list = $this->data->expenses( $r['start'], $r['end'] );
		if ( empty( $list ) ) {
			View::empty_state( __( 'No expenses in this period.', 'nsol-margin-ledger-for-woocommerce' ) );
		} else {
			echo '<div class="nsolml-table-scroll"><table class="nsolml-table"><thead><tr><th>' . esc_html__( 'Date', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th>' . esc_html__( 'Category', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th>' . esc_html__( 'Description', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th>' . esc_html__( 'Applies to', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th class="num">' . esc_html__( 'Amount', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $list as $e ) {
				$order = $e->order_id ? wc_get_order( (int) $e->order_id ) : null;
				echo '<tr><td>' . esc_html( View::date( $e->expense_date ) ) . '</td><td>' . esc_html( $cats[ $e->category ] ?? $e->category ) . ( $e->is_recurring ? ' ' . View::badge( __( 'Recurring', 'nsol-margin-ledger-for-woocommerce' ), 'info' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td>' . esc_html( (string) $e->description ) . '</td>';
				echo '<td>' . ( $e->order_id ? View::link( $order ? $order->get_edit_order_url() : '', '#' . $e->order_id ) : esc_html__( 'Overhead', 'nsol-margin-ledger-for-woocommerce' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td class="num">' . esc_html( View::money( (float) $e->amount, $e->currency ) ) . '</td><td class="num">';
				View::form_open( 'delete_expense', 'nsolml-inline-form' );
				echo '<input type="hidden" name="expense_id" value="' . (int) $e->id . '"><button class="button-link nsolml-danger" data-nsolml-confirm="' . esc_attr( __( 'Delete this expense?', 'nsol-margin-ledger-for-woocommerce' ) ) . '">' . esc_html__( 'Delete', 'nsol-margin-ledger-for-woocommerce' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Reports (CSV export)
	 * ------------------------------------------------------------------- */

	/**
	 * CSV exports.
	 *
	 * @return void
	 */
	private function reports(): void {
		$r = ReportData::range_from_request( 'last_month' );
		View::open( __( 'Reports', 'nsol-margin-ledger-for-woocommerce' ), __( 'Download your data as CSV for spreadsheets or your accountant.', 'nsol-margin-ledger-for-woocommerce' ), true, $r );

		$reports = [
			'daily'     => [ __( 'Daily profit & loss', 'nsol-margin-ledger-for-woocommerce' ), __( 'One row per day: orders, net revenue, gross profit, net profit after overhead.', 'nsol-margin-ledger-for-woocommerce' ) ],
			'orders'    => [ __( 'Order profit', 'nsol-margin-ledger-for-woocommerce' ), __( 'One row per order with revenue, refunds, COGS, fees, expenses and profit. Includes orders in other currencies (each in its own currency).', 'nsol-margin-ledger-for-woocommerce' ) ],
			'products'  => [ __( 'Product profitability', 'nsol-margin-ledger-for-woocommerce' ), __( 'Units, revenue, refunds, COGS, gross profit and margin per product.', 'nsol-margin-ledger-for-woocommerce' ) ],
			'expenses'  => [ __( 'Expenses', 'nsol-margin-ledger-for-woocommerce' ), __( 'Every expense entered for the period.', 'nsol-margin-ledger-for-woocommerce' ) ],
			'customers' => [ __( 'Customer value', 'nsol-margin-ledger-for-woocommerce' ), __( 'Lifetime orders, revenue, profit and segment per customer. No names or contact details (all time, not limited to the dates above).', 'nsol-margin-ledger-for-woocommerce' ) ],
		];
		echo '<div class="nsolml-grid-3">';
		foreach ( $reports as $key => [ $title, $desc ] ) {
			View::card_open( $title, '', 'nsolml-report-card' );
			echo '<p>' . esc_html( $desc ) . '</p>';
			View::form_open( 'export_csv' );
			echo '<input type="hidden" name="report" value="' . esc_attr( $key ) . '"><input type="hidden" name="start" value="' . esc_attr( $r['start'] ) . '"><input type="hidden" name="end" value="' . esc_attr( $r['end'] ) . '">';
			submit_button( __( 'Download CSV', 'nsol-margin-ledger-for-woocommerce' ), 'secondary', 'submit', false );
			echo '</form>';
			View::card_close();
		}
		echo '</div>';
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * WhatsApp
	 * ------------------------------------------------------------------- */

	/**
	 * WhatsApp Cloud API settings.
	 *
	 * @return void
	 */
	private function whatsapp(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$s = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id LIMIT 1', $wpdb->prefix . 'nsolml_whatsapp_settings' ) );
		$has_token = ! empty( $s['access_token_encrypted'] );

		View::open( __( 'WhatsApp Reports', 'nsol-margin-ledger-for-woocommerce' ), __( 'Send a daily summary and stock alerts through the official WhatsApp Business Cloud API (Meta).', 'nsol-margin-ledger-for-woocommerce' ) );
		if ( ! \NSOL\MarginLedger\Security\Encryption::is_available() ) {
			View::banner( 'error', __( 'Your server is missing OpenSSL AES-256-GCM, so the access token cannot be stored securely. WhatsApp sending is disabled.', 'nsol-margin-ledger-for-woocommerce' ) );
		}

		echo '<div class="nsolml-grid-2">';
		View::card_open( __( 'Connection', 'nsol-margin-ledger-for-woocommerce' ) );
		View::form_open( 'save_whatsapp', 'nsolml-form' );
		echo '<p><label>' . esc_html__( 'Phone number ID', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="text" name="phone_number_id" value="' . esc_attr( $s['phone_number_id'] ?? '' ) . '" autocomplete="off"></label></p>';
		echo '<p><label>' . esc_html__( 'WhatsApp Business account ID', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="text" name="business_account_id" value="' . esc_attr( $s['business_account_id'] ?? '' ) . '" autocomplete="off"></label></p>';
		echo '<p><label>' . esc_html__( 'Permanent access token', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="password" name="access_token" value="" autocomplete="new-password" placeholder="' . esc_attr( $has_token ? __( 'Saved — leave empty to keep it', 'nsol-margin-ledger-for-woocommerce' ) : '' ) . '"></label><span class="nsolml-help">' . esc_html__( 'Stored encrypted. It is never shown again or sent to the browser.', 'nsol-margin-ledger-for-woocommerce' ) . '</span></p>';
		if ( $has_token ) {
			echo '<p><label class="nsolml-check"><input type="checkbox" name="clear_token" value="1"> ' . esc_html__( 'Remove the saved token', 'nsol-margin-ledger-for-woocommerce' ) . '</label></p>';
		}
		echo '<p><label>' . esc_html__( 'Send reports to (with country code)', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="tel" name="recipient_phone" value="' . esc_attr( $s['recipient_phone'] ?? '' ) . '" placeholder="+93700000000"></label></p>';
		echo '<p><label>' . esc_html__( 'Daily report time (site timezone)', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="time" name="reporting_time" value="' . esc_attr( isset( $s['reporting_time'] ) ? substr( (string) $s['reporting_time'], 0, 5 ) : '09:00' ) . '"></label></p>';
		foreach ( [ 'daily_reports_enabled' => __( 'Send the daily report', 'nsol-margin-ledger-for-woocommerce' ), 'low_stock_alerts' => __( 'Low-stock alerts', 'nsol-margin-ledger-for-woocommerce' ), 'out_of_stock_alerts' => __( 'Out-of-stock alerts', 'nsol-margin-ledger-for-woocommerce' ) ] as $key => $label ) {
			echo '<p><label class="nsolml-check"><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
		submit_button( __( 'Save', 'nsol-margin-ledger-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form>';
		View::card_close();

		View::card_open( __( 'Test and requirements', 'nsol-margin-ledger-for-woocommerce' ) );
		echo '<p>' . esc_html__( 'You need a Meta WhatsApp Business account, a registered phone number, and approved message templates named "daily_report", "test_report", "low_stock_alert" and "out_of_stock_alert". Messages are sent only from your server to Meta\'s Graph API.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		View::form_open( 'whatsapp_test', 'nsolml-inline-form' );
		submit_button( __( 'Send test message', 'nsol-margin-ledger-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<h3>' . esc_html__( 'Delivery log', 'nsol-margin-ledger-for-woocommerce' ) . '</h3>';
		$rows = [];
		foreach ( $this->data->notification_logs( 20 ) as $l ) {
			if ( 'whatsapp' !== $l->channel ) {
				continue;
			}
			$rows[] = [
				'when'   => mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $l->created_at ),
				'type'   => $l->type,
				'status' => View::badge( $l->status, 'failed' === $l->status ? 'bad' : ( 'pending' === $l->status ? 'muted' : 'good' ) ),
				'error'  => (string) $l->error_message,
			];
		}
		View::table(
			[
				'when'   => __( 'When', 'nsol-margin-ledger-for-woocommerce' ),
				'type'   => __( 'Message', 'nsol-margin-ledger-for-woocommerce' ),
				'status' => [ 'label' => __( 'Status', 'nsol-margin-ledger-for-woocommerce' ), 'html' => true ],
				'error'  => __( 'Error', 'nsol-margin-ledger-for-woocommerce' ),
			],
			$rows,
			__( 'Nothing sent yet.', 'nsol-margin-ledger-for-woocommerce' )
		);
		View::card_close();
		echo '</div>';
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Alerts
	 * ------------------------------------------------------------------- */

	/**
	 * Alert thresholds.
	 *
	 * @return void
	 */
	private function alerts(): void {
		$engine = nsolml()->container()->get( \NSOL\MarginLedger\Notifications\AlertEngine::class );
		$t      = $engine->get_thresholds();

		View::open( __( 'Alerts', 'nsol-margin-ledger-for-woocommerce' ), __( 'Decide when the daily checks should raise an insight.', 'nsol-margin-ledger-for-woocommerce' ) );
		View::card_open( __( 'Thresholds', 'nsol-margin-ledger-for-woocommerce' ) );
		View::form_open( 'save_alerts', 'nsolml-form nsolml-form--grid' );
		$fields = [
			'daily_revenue_drop_percent'           => [ __( 'Revenue drop vs previous period', 'nsol-margin-ledger-for-woocommerce' ), '%' ],
			'unusual_revenue_increase_percent'     => [ __( 'Unusual revenue increase', 'nsol-margin-ledger-for-woocommerce' ), '%' ],
			'low_product_margin_percent'           => [ __( 'Low product margin below', 'nsol-margin-ledger-for-woocommerce' ), '%' ],
			'low_stock_threshold'                  => [ __( 'Low stock at or below', 'nsol-margin-ledger-for-woocommerce' ), __( 'units', 'nsol-margin-ledger-for-woocommerce' ) ],
			'rising_refund_rate_percent'           => [ __( 'Refund rate above', 'nsol-margin-ledger-for-woocommerce' ), '%' ],
			'declining_returning_customer_percent' => [ __( 'Returning customers down by', 'nsol-margin-ledger-for-woocommerce' ), '%' ],
			'high_payment_fees_percent'            => [ __( 'Payment fees above (of revenue)', 'nsol-margin-ledger-for-woocommerce' ), '%' ],
			'forecasted_stockout_days'             => [ __( 'Warn when stock runs out within', 'nsol-margin-ledger-for-woocommerce' ), __( 'days', 'nsol-margin-ledger-for-woocommerce' ) ],
		];
		foreach ( $fields as $key => [ $label, $unit ] ) {
			echo '<p><label>' . esc_html( $label ) . '<span class="nsolml-unit-input"><input type="number" step="any" min="0" name="thresholds[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $t[ $key ] ) . '"> ' . esc_html( $unit ) . '</span></label></p>';
		}
		submit_button( __( 'Save thresholds', 'nsol-margin-ledger-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form>';
		echo '<p class="nsolml-help">' . esc_html__( 'Results appear on the Business Insights page. WhatsApp stock alerts use these thresholds too when enabled on the WhatsApp page.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		View::card_close();
		View::close();
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * Settings (profit rules, branding, data).
	 *
	 * @return void
	 */
	private function settings(): void {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'profit'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = [
			'profit'   => __( 'Profit rules', 'nsol-margin-ledger-for-woocommerce' ),
			'branding' => __( 'Branding', 'nsol-margin-ledger-for-woocommerce' ),
			'data'     => __( 'Data & sync', 'nsol-margin-ledger-for-woocommerce' ),
		];
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'profit';

		View::open( __( 'Settings', 'nsol-margin-ledger-for-woocommerce' ) );
		echo '<nav class="nsolml-tabs-nav">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="' . ( $tab === $key ? 'is-active' : '' ) . '" href="' . esc_url( View::url( 'nsolml-settings', [ 'tab' => $key ] ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		if ( 'branding' === $tab ) {
			$b = \NSOL\MarginLedger\Core\Branding::get_settings();
			View::card_open( __( 'Branding', 'nsol-margin-ledger-for-woocommerce' ) );
			View::form_open( 'save_branding', 'nsolml-form' );
			echo '<p><label>' . esc_html__( 'Plugin name', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="text" name="name" value="' . esc_attr( $b['name'] ) . '"></label></p>';
			echo '<p><label>' . esc_html__( 'Menu name', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="text" name="short_name" value="' . esc_attr( $b['short_name'] ) . '" maxlength="30"></label></p>';
			echo '<p><label>' . esc_html__( 'Footer credit', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="text" name="footer_credit" value="' . esc_attr( $b['footer_credit'] ) . '"></label></p>';
			echo '<p><label>' . esc_html__( 'Accent colour', 'nsol-margin-ledger-for-woocommerce' ) . '<input type="color" name="accent_color" value="' . esc_attr( $b['accent_color'] ?: '#1e3a8a' ) . '"></label></p>';
			submit_button( __( 'Save', 'nsol-margin-ledger-for-woocommerce' ), 'primary', 'submit', false );
			echo '</form>';
			View::card_close();
			View::close();
			return;
		}

		if ( 'data' === $tab ) {
			global $wpdb;
			$status = nsolml()->container()->get( \NSOL\MarginLedger\Analytics\Aggregator::class )->get_sync_status();
			$prog   = \NSOL\MarginLedger\Sync\BackfillJob::get_progress();
			View::card_open( __( 'Data & sync', 'nsol-margin-ledger-for-woocommerce' ) );
			$rows = [
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
				[ 'k' => __( 'Orders in the profit ledger', 'nsol-margin-ledger-for-woocommerce' ), 'v' => number_format_i18n( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'nsolml_order_analytics' ) ) ) ],
				[ 'k' => __( 'Customers analysed', 'nsol-margin-ledger-for-woocommerce' ), 'v' => number_format_i18n( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'nsolml_customer_analytics' ) ) ) ],
				[ 'k' => __( 'Historical import', 'nsol-margin-ledger-for-woocommerce' ), 'v' => \NSOL\MarginLedger\Sync\BackfillJob::is_running() ? sprintf( /* translators: %d orders */ __( 'Running — %d orders processed', 'nsol-margin-ledger-for-woocommerce' ), (int) ( $prog['processed'] ?? 0 ) ) : ( get_option( 'nsolml_backfill_completed_at' ) ? sprintf( /* translators: %s date */ __( 'Finished %s', 'nsol-margin-ledger-for-woocommerce' ), mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) get_option( 'nsolml_backfill_completed_at' ) ) ) : __( 'Not run yet', 'nsol-margin-ledger-for-woocommerce' ) ) ],
				[ 'k' => __( 'Last update', 'nsol-margin-ledger-for-woocommerce' ), 'v' => ! empty( $status['last_updated'] ) ? (string) $status['last_updated'] : '—' ],
				[ 'k' => __( 'Database version', 'nsol-margin-ledger-for-woocommerce' ), 'v' => (string) get_option( 'nsolml_db_version', '—' ) ],
			];
			View::table( [ 'k' => '', 'v' => '' ], $rows );
			echo '<p>' . esc_html__( 'Orders are recorded automatically when they are created, paid, changed or refunded. Use recalculation only if numbers look out of date, for example after importing orders directly into the database.', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
			View::card_close();

			View::card_open( __( 'When the plugin is deleted', 'nsol-margin-ledger-for-woocommerce' ) );
			View::form_open( 'save_data_prefs', 'nsolml-form' );
			echo '<p><label class="nsolml-check"><input type="checkbox" name="delete_data" value="1"' . checked( (bool) get_option( 'nsolml_delete_data_on_uninstall' ), true, false ) . '> ' . esc_html__( 'Delete all data when the plugin is deleted', 'nsol-margin-ledger-for-woocommerce' ) . '</label><span class="nsolml-help">' . esc_html__( 'Removes product costs, expenses, reports and settings permanently when you delete the plugin from the Plugins screen. Deactivating never deletes data.', 'nsol-margin-ledger-for-woocommerce' ) . '</span></p>';
			submit_button( __( 'Save', 'nsol-margin-ledger-for-woocommerce' ), 'secondary', 'submit', false );
			echo '</form>';
			View::card_close();

			View::card_open( __( 'Recalculate', 'nsol-margin-ledger-for-woocommerce' ) );
			View::form_open( 'rebuild', 'nsolml-inline-form' );
			echo '<button class="button" data-nsolml-confirm="' . esc_attr( __( 'Recalculate every order? It runs in the background and can take a while on large stores.', 'nsol-margin-ledger-for-woocommerce' ) ) . '">' . esc_html__( 'Recalculate all orders', 'nsol-margin-ledger-for-woocommerce' ) . '</button></form>';
			View::card_close();
			View::close();
			return;
		}

		$s        = ProfitEngine::load_settings();
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];
		$radio    = function ( string $name, array $options ) use ( $s ) {
			foreach ( $options as $value => [ $label, $help ] ) {
				echo '<label class="nsolml-radio"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $s[ $name ], $value, false ) . '> <strong>' . esc_html( $label ) . '</strong> <span class="nsolml-muted">' . esc_html( $help ) . '</span></label>';
			}
		};

		View::card_open( __( 'How profit is calculated', 'nsol-margin-ledger-for-woocommerce' ) );
		View::banner( 'info', __( 'Changing these rules recalculates every past order in the background.', 'nsol-margin-ledger-for-woocommerce' ) );
		View::form_open( 'save_financial', 'nsolml-form nsolml-settings-form' );

		echo '<fieldset><legend>' . esc_html__( 'When is a sale counted?', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		$radio( 'accounting_model', [ 'order_based' => [ __( 'Order date', 'nsol-margin-ledger-for-woocommerce' ), __( 'Counted on the day the order was placed.', 'nsol-margin-ledger-for-woocommerce' ) ], 'cash' => [ __( 'Payment date', 'nsol-margin-ledger-for-woocommerce' ), __( 'Counted on the day it was paid (or completed).', 'nsol-margin-ledger-for-woocommerce' ) ] ] );
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Order statuses to count', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$key = substr( $key, 3 );
			if ( in_array( $key, [ 'checkout-draft' ], true ) ) {
				continue;
			}
			echo '<label class="nsolml-check nsolml-check--inline"><input type="checkbox" name="counted_statuses[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $s['counted_statuses'], true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Tax', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- 'exclude' here is a settings value, not a query argument.
		$radio( 'tax_treatment', [ 'exclude' => [ __( 'Exclude from revenue', 'nsol-margin-ledger-for-woocommerce' ), __( 'Recommended. Tax is owed to the government, not income.', 'nsol-margin-ledger-for-woocommerce' ) ], 'include' => [ __( 'Include in revenue', 'nsol-margin-ledger-for-woocommerce' ), __( 'Only if you are not registered for tax.', 'nsol-margin-ledger-for-woocommerce' ) ] ] );
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Shipping', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		$radio( 'shipping_treatment', [ 'revenue' => [ __( 'Shipping charged is revenue', 'nsol-margin-ledger-for-woocommerce' ), __( 'Shipping you pay is a cost (set it per order with the nsolml_order_shipping_cost filter or as an order expense).', 'nsol-margin-ledger-for-woocommerce' ) ], 'pass_through' => [ __( 'Pass-through', 'nsol-margin-ledger-for-woocommerce' ), __( 'Shipping charged and shipping costs both left out.', 'nsol-margin-ledger-for-woocommerce' ) ] ] );
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Discounts', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		$radio( 'discount_treatment', [ 'revenue_reduction' => [ __( 'Reduce revenue', 'nsol-margin-ledger-for-woocommerce' ), __( 'Revenue is what the customer actually paid.', 'nsol-margin-ledger-for-woocommerce' ) ], 'expense' => [ __( 'Marketing expense', 'nsol-margin-ledger-for-woocommerce' ), __( 'Revenue at full price; discounts shown as a cost line.', 'nsol-margin-ledger-for-woocommerce' ) ] ] );
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Refunded products', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		$radio( 'refund_cogs_treatment', [ 'reverse' => [ __( 'Returned to stock', 'nsol-margin-ledger-for-woocommerce' ), __( 'Their cost is removed from COGS.', 'nsol-margin-ledger-for-woocommerce' ) ], 'keep' => [ __( 'Written off', 'nsol-margin-ledger-for-woocommerce' ), __( 'Their cost stays in COGS (damaged or not returned).', 'nsol-margin-ledger-for-woocommerce' ) ] ] );
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Payment fees', 'nsol-margin-ledger-for-woocommerce' ) . '</legend>';
		$radio( 'payment_fee_source', [ 'gateway' => [ __( 'Use gateway fees', 'nsol-margin-ledger-for-woocommerce' ), __( 'Actual fee from Stripe or PayPal when recorded, otherwise the estimate below.', 'nsol-margin-ledger-for-woocommerce' ) ], 'none' => [ __( 'Ignore fees', 'nsol-margin-ledger-for-woocommerce' ), '' ] ] );
		if ( $gateways ) {
			echo '<table class="nsolml-fee-table"><thead><tr><th>' . esc_html__( 'Gateway', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th>' . esc_html__( 'Fee %', 'nsol-margin-ledger-for-woocommerce' ) . '</th><th>' . esc_html( sprintf( /* translators: %s currency */ __( 'Fixed fee (%s)', 'nsol-margin-ledger-for-woocommerce' ), get_woocommerce_currency() ) ) . '</th></tr></thead><tbody>';
			foreach ( $gateways as $id => $gw ) {
				$rule = $s['payment_fee_rules'][ $id ] ?? [];
				echo '<tr><td>' . esc_html( wp_strip_all_tags( $gw->get_method_title() ?: $gw->get_title() ) ) . ( 'yes' === $gw->enabled ? '' : ' <span class="nsolml-muted">(' . esc_html__( 'disabled', 'nsol-margin-ledger-for-woocommerce' ) . ')</span>' ) . '</td>';
				echo '<td><input type="number" step="0.01" min="0" max="100" name="fee_rules[' . esc_attr( $id ) . '][percent]" value="' . esc_attr( isset( $rule['percent'] ) ? (string) $rule['percent'] : '' ) . '"></td>';
				echo '<td><input type="number" step="0.01" min="0" name="fee_rules[' . esc_attr( $id ) . '][fixed]" value="' . esc_attr( isset( $rule['fixed'] ) ? (string) $rule['fixed'] : '' ) . '"></td></tr>';
			}
			echo '</tbody></table><p class="nsolml-help">' . esc_html__( 'Estimated fees are marked as estimates in reports. Leave empty for gateways with no fee (e.g. cash on delivery).', 'nsol-margin-ledger-for-woocommerce' ) . '</p>';
		}
		echo '</fieldset>';

		echo '<fieldset><legend>' . esc_html__( 'Inventory', 'nsol-margin-ledger-for-woocommerce' ) . '</legend><label>' . esc_html__( 'Low stock at or below', 'nsol-margin-ledger-for-woocommerce' ) . ' <input type="number" min="0" name="low_stock_threshold" value="' . esc_attr( (string) get_option( 'nsolml_low_stock_threshold', 10 ) ) . '" class="small-text"> ' . esc_html__( 'units', 'nsol-margin-ledger-for-woocommerce' ) . '</label></fieldset>';

		submit_button( __( 'Save settings', 'nsol-margin-ledger-for-woocommerce' ) );
		echo '</form>';
		View::card_close();
		View::close();
	}

}

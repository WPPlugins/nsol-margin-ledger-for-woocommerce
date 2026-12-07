<?php
/**
 * Read-only data access for the admin pages.
 *
 * Every figure comes from the per-order ledger (nsolml_order_analytics /
 * nsolml_order_item_analytics) or the tables rebuilt from it, so the pages show
 * the same numbers as the profit engine. Only base-currency orders are summed;
 * other currencies are counted and flagged, never added.
 *
 * @package NSOL\MarginLedger\Admin
 */

namespace NSOL\MarginLedger\Admin;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class ReportData
 */
class ReportData {

	/**
	 * Date presets shown in the filter.
	 *
	 * @return array<string, string>
	 */
	public static function presets(): array {
		return [
			'today'      => __( 'Today', 'nsol-margin-ledger-for-woocommerce' ),
			'yesterday'  => __( 'Yesterday', 'nsol-margin-ledger-for-woocommerce' ),
			'7d'         => __( 'Last 7 days', 'nsol-margin-ledger-for-woocommerce' ),
			'30d'        => __( 'Last 30 days', 'nsol-margin-ledger-for-woocommerce' ),
			'this_month' => __( 'This month', 'nsol-margin-ledger-for-woocommerce' ),
			'last_month' => __( 'Last month', 'nsol-margin-ledger-for-woocommerce' ),
			'90d'        => __( 'Last 90 days', 'nsol-margin-ledger-for-woocommerce' ),
			'this_year'  => __( 'This year', 'nsol-margin-ledger-for-woocommerce' ),
			'custom'     => __( 'Custom', 'nsol-margin-ledger-for-woocommerce' ),
		];
	}

	/**
	 * Resolve the date range from the request (site timezone).
	 *
	 * @param string $default Default preset.
	 * @return array{preset: string, start: string, end: string, prev_start: string, prev_end: string, days: int}
	 */
	public static function range_from_request( string $default = '30d' ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$preset = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
		if ( ! isset( self::presets()[ $preset ] ) ) {
			$preset = $default;
		}

		$tz    = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $tz );

		switch ( $preset ) {
			case 'today':
				$start = $end = $today;
				break;
			case 'yesterday':
				$start = $end = $today->modify( '-1 day' );
				break;
			case '7d':
				$start = $today->modify( '-6 days' );
				$end   = $today;
				break;
			case 'this_month':
				$start = $today->modify( 'first day of this month' );
				$end   = $today;
				break;
			case 'last_month':
				$start = $today->modify( 'first day of last month' );
				$end   = $today->modify( 'last day of last month' );
				break;
			case '90d':
				$start = $today->modify( '-89 days' );
				$end   = $today;
				break;
			case 'this_year':
				$start = $today->setDate( (int) $today->format( 'Y' ), 1, 1 );
				$end   = $today;
				break;
			case 'custom':
				$start = self::parse_date( isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : '' ) ?? $today->modify( '-29 days' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
				$end   = self::parse_date( isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : '' ) ?? $today; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter; nothing is changed.
				if ( $start > $end ) {
					[ $start, $end ] = [ $end, $start ];
				}
				break;
			default:
				$start = $today->modify( '-29 days' );
				$end   = $today;
		}
		// phpcs:enable

		$days       = (int) $start->diff( $end )->days + 1;
		$prev_end   = $start->modify( '-1 day' );
		$prev_start = $prev_end->modify( '-' . ( $days - 1 ) . ' days' );

		return [
			'preset'     => $preset,
			'start'      => $start->format( 'Y-m-d' ),
			'end'        => $end->format( 'Y-m-d' ),
			'prev_start' => $prev_start->format( 'Y-m-d' ),
			'prev_end'   => $prev_end->format( 'Y-m-d' ),
			'days'       => $days,
		];
	}

	/**
	 * Parse a Y-m-d request value.
	 *
	 * @param string $value Sanitized value.
	 * @return \DateTimeImmutable|null
	 */
	private static function parse_date( string $value ): ?\DateTimeImmutable {
		$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		return $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
	}

	/**
	 * Profit & loss totals for a range (from the profit engine).
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array
	 */
	public function summary( string $start, string $end ): array {
		$engine = nsolml()->container()->get( ProfitEngine::class );
		$data   = $engine->calculate_range_financials( $start, $end );

		$data['average_order_value'] = $data['total_orders'] > 0 ? $data['net_revenue'] / $data['total_orders'] : 0.0;
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$data['fees_estimated_orders'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE report_date BETWEEN %s AND %s AND is_base_currency = 1 AND fees_estimated = 1',
				$wpdb->prefix . 'nsolml_order_analytics',
				$start,
				$end
			)
		);
		return $data;
	}

	/**
	 * Daily series with missing days filled with zeros.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array<string, array{net_revenue: float, net_profit: float, orders: int, gross_profit: float}>
	 */
	public function daily_series( string $start, string $end ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT date, net_revenue, net_profit, gross_profit, total_orders FROM %i WHERE date BETWEEN %s AND %s',
				$wpdb->prefix . 'nsolml_analytics_daily',
				$start,
				$end
			),
			OBJECT_K
		);

		$overhead = $this->overhead_by_day( $start, $end );
		$series   = [];
		$cursor   = new \DateTimeImmutable( $start );
		$last     = new \DateTimeImmutable( $end );
		while ( $cursor <= $last ) {
			$d   = $cursor->format( 'Y-m-d' );
			$row = $rows[ $d ] ?? null;
			$series[ $d ] = [
				'net_revenue'  => $row ? (float) $row->net_revenue : 0.0,
				'gross_profit' => $row ? (float) $row->gross_profit : 0.0,
				'net_profit'   => ( $row ? (float) $row->net_profit : 0.0 ) - ( $overhead[ $d ] ?? 0.0 ),
				'orders'       => $row ? (int) $row->total_orders : 0,
			];
			$cursor = $cursor->modify( '+1 day' );
		}
		return $series;
	}

	/**
	 * Overhead (non-order) expenses per day in the store currency.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array<string, float>
	 */
	private function overhead_by_day( string $start, string $end ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT expense_date AS d, SUM(amount) AS total FROM %i
				WHERE expense_date BETWEEN %s AND %s AND (order_id IS NULL OR order_id = 0) AND currency = %s
				GROUP BY expense_date',
				$wpdb->prefix . 'nsolml_expenses',
				$start,
				$end,
				get_woocommerce_currency()
			)
		);
		$out = [];
		foreach ( (array) $rows as $r ) {
			$out[ $r->d ] = (float) $r->total;
		}
		return $out;
	}

	/**
	 * Product performance for a range.
	 *
	 * Revenue is product line revenue (after discounts, before tax), minus refunds.
	 * Profit here is gross profit: revenue − refunds − COGS. It does not include
	 * shipping, payment fees or expenses, which are not allocated to products.
	 *
	 * @param string $start   Y-m-d.
	 * @param string $end     Y-m-d.
	 * @param string $orderby revenue|profit|units|margin.
	 * @param int    $limit   Max rows (0 = all).
	 * @return array<int, array>
	 */
	public function products( string $start, string $end, string $orderby = 'revenue', int $limit = 0 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, COALESCE(variation_id, 0) AS variation_id,
					SUM(units_sold) AS units, SUM(units_refunded) AS units_refunded,
					SUM(revenue) AS revenue, SUM(refunds) AS refunds, SUM(revenue - refunds) AS net_revenue,
					SUM(cogs) AS cogs, SUM(gross_profit) AS gross_profit, SUM(units_missing_cost) AS units_missing_cost,
					CASE WHEN SUM(revenue - refunds) > 0 THEN SUM(gross_profit) * 100 / SUM(revenue - refunds) END AS margin
				FROM %i WHERE date BETWEEN %s AND %s
				GROUP BY product_id, COALESCE(variation_id, 0)',
				$wpdb->prefix . 'nsolml_product_analytics',
				$start,
				$end
			)
		);

		$key = [ 'revenue' => 'net_revenue', 'profit' => 'gross_profit', 'units' => 'units', 'margin' => 'margin', 'loss' => 'gross_profit' ][ $orderby ] ?? 'net_revenue';
		$asc = 'loss' === $orderby;
		usort(
			$rows,
			static function ( $x, $y ) use ( $key, $asc ) {
				// Rows without a margin (no revenue) sort last.
				if ( null === $x->$key || null === $y->$key ) {
					return ( null === $x->$key ) <=> ( null === $y->$key );
				}
				return $asc ? (float) $x->$key <=> (float) $y->$key : (float) $y->$key <=> (float) $x->$key;
			}
		);
		if ( $limit > 0 ) {
			$rows = array_slice( $rows, 0, $limit );
		}

		$out = [];
		foreach ( $rows as $r ) {
			$id      = (int) ( $r->variation_id ?: $r->product_id );
			$product = wc_get_product( $id );
			$out[]   = [
				'product_id'         => (int) $r->product_id,
				'variation_id'       => (int) $r->variation_id,
				'name'               => $product ? $product->get_name() : sprintf( /* translators: %d product id */ __( 'Deleted product #%d', 'nsol-margin-ledger-for-woocommerce' ), $id ),
				'sku'                => $product ? $product->get_sku() : '',
				'stock'              => $product && $product->managing_stock() ? (int) $product->get_stock_quantity() : null,
				'units'              => (int) $r->units,
				'units_refunded'     => (int) $r->units_refunded,
				'revenue'            => (float) $r->revenue,
				'refunds'            => (float) $r->refunds,
				'net_revenue'        => (float) $r->net_revenue,
				'cogs'               => (float) $r->cogs,
				'gross_profit'       => (float) $r->gross_profit,
				'margin'             => null === $r->margin ? null : (float) $r->margin,
				'units_missing_cost' => (int) $r->units_missing_cost,
				'edit_url'           => $product ? get_edit_post_link( $product->get_parent_id() ?: $id, 'raw' ) : '',
			];
		}
		return $out;
	}

	/**
	 * Group ledger orders by a column (payment method, status, weekday).
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @param string $by    payment_method|order_status|weekday.
	 * @return array<int, object{label: string, orders: int, net_revenue: float, net_profit: float}>
	 */
	public function breakdown( string $start, string $end, string $by ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'nsolml_order_analytics';
		switch ( $by ) {
			case 'payment_method':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
				return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT payment_method AS label, COUNT(*) AS orders, SUM(net_revenue) AS net_revenue, SUM(net_profit) AS net_profit FROM %i WHERE report_date BETWEEN %s AND %s AND is_base_currency = 1 GROUP BY payment_method ORDER BY net_revenue DESC', $table, $start, $end ) );
			case 'weekday':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
				return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT WEEKDAY(report_date) AS label, COUNT(*) AS orders, SUM(net_revenue) AS net_revenue, SUM(net_profit) AS net_profit FROM %i WHERE report_date BETWEEN %s AND %s AND is_base_currency = 1 GROUP BY WEEKDAY(report_date) ORDER BY label ASC', $table, $start, $end ) );
			default:
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
				return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT order_status AS label, COUNT(*) AS orders, SUM(net_revenue) AS net_revenue, SUM(net_profit) AS net_profit FROM %i WHERE report_date BETWEEN %s AND %s AND is_base_currency = 1 GROUP BY order_status ORDER BY net_revenue DESC', $table, $start, $end ) );
		}
	}

	/**
	 * Most recent ledger orders.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @param int    $limit Rows.
	 * @return array<int, object>
	 */
	public function recent_orders( string $start, string $end, int $limit = 10 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT order_id, report_date, order_status, currency, is_base_currency, net_revenue, net_profit, cost_complete
				FROM %i WHERE report_date BETWEEN %s AND %s ORDER BY report_date DESC, order_id DESC LIMIT %d',
				$wpdb->prefix . 'nsolml_order_analytics',
				$start,
				$end,
				$limit
			)
		);
	}

	/**
	 * Number of counted base-currency orders (all time) with a product that has no cost.
	 *
	 * @return int
	 */
	public function incomplete_orders_total(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE cost_complete = 0 AND is_base_currency = 1', $wpdb->prefix . 'nsolml_order_analytics' ) );
	}

	/**
	 * Customers ranked by lifetime revenue.
	 *
	 * @param string $segment Optional segment filter.
	 * @param int    $limit   Rows.
	 * @return array<int, object>
	 */
	public function customers( string $segment = '', int $limit = 50 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE ( %s = \'\' OR segment = %s ) ORDER BY total_revenue DESC LIMIT %d',
				$wpdb->prefix . 'nsolml_customer_analytics',
				$segment,
				$segment,
				$limit
			)
		);
	}

	/**
	 * Customer counts by segment.
	 *
	 * @return array<string, int>
	 */
	public function segment_counts(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT segment, COUNT(*) AS n FROM %i GROUP BY segment', $wpdb->prefix . 'nsolml_customer_analytics' ) );
		$out  = [];
		foreach ( (array) $rows as $r ) {
			$out[ $r->segment ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Display label for a customer row. Guests are shown by their latest order's
	 * billing name; the email itself is never stored by the plugin.
	 *
	 * @param object $row Customer analytics row.
	 * @return array{name: string, url: string}
	 */
	public function customer_label( object $row ): array {
		if ( (int) $row->customer_id > 0 ) {
			$user = get_userdata( (int) $row->customer_id );
			if ( $user ) {
				return [
					'name' => $user->display_name ?: $user->user_login,
					'url'  => get_edit_user_link( $user->ID ),
				];
			}
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$order_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT order_id FROM %i WHERE customer_key = %s ORDER BY report_date DESC LIMIT 1',
				$wpdb->prefix . 'nsolml_order_analytics',
				$row->customer_key
			)
		);
		$order = $order_id ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			$name = trim( $order->get_formatted_billing_full_name() );
			return [
				'name' => ( $name ?: __( 'Guest', 'nsol-margin-ledger-for-woocommerce' ) ) . ' ' . __( '(guest)', 'nsol-margin-ledger-for-woocommerce' ),
				'url'  => $order->get_edit_order_url(),
			];
		}
		return [ 'name' => __( 'Guest', 'nsol-margin-ledger-for-woocommerce' ), 'url' => '' ];
	}

	/**
	 * Products and variations for the cost editor, with their current cost.
	 *
	 * @param string $search Search term.
	 * @param string $filter all|missing.
	 * @param int    $page   1-based page.
	 * @param int    $per    Per page.
	 * @return array{rows: array, total: int, pages: int}
	 */
	public function cost_rows( string $search, string $filter, int $page, int $per = 30 ): array {
		$args = [
			'status'   => [ 'publish', 'private', 'draft' ],
			'type'     => [ 'simple', 'variation', 'external', 'subscription', 'subscription_variation' ],
			'limit'    => -1,
			'return'   => 'ids',
			'orderby'  => 'title',
			'order'    => 'ASC',
		];
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$ids = wc_get_products( $args );

		// Searching does not match variations by parent name; add them.
		if ( '' !== $search ) {
			$parents = wc_get_products( [ 's' => $search, 'type' => 'variable', 'limit' => -1, 'return' => 'ids' ] );
			foreach ( $parents as $pid ) {
				$parent = wc_get_product( $pid );
				if ( $parent ) {
					$ids = array_merge( $ids, $parent->get_children() );
				}
			}
			$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		}

		$engine = nsolml()->container()->get( ProfitEngine::class );
		$today  = current_time( 'Y-m-d' );
		$rows   = [];
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$is_var = $product->is_type( 'variation' );
			$pid    = $is_var ? $product->get_parent_id() : $product->get_id();
			$vid    = $is_var ? $product->get_id() : 0;
			$cost   = $engine->get_unit_cost( $pid, $vid, $today );
			if ( 'missing' === $filter && null !== $cost ) {
				continue;
			}
			$rows[] = [
				'product_id'   => $pid,
				'variation_id' => $vid,
				'name'         => $product->get_name(),
				'sku'          => $product->get_sku(),
				'price'        => (float) $product->get_price(),
				'cost'         => $cost,
			];
		}

		$total = count( $rows );
		return [
			'rows'  => array_slice( $rows, ( max( 1, $page ) - 1 ) * $per, $per ),
			'total' => $total,
			'pages' => max( 1, (int) ceil( $total / $per ) ),
		];
	}

	/**
	 * Expense list.
	 *
	 * @param string $start    Y-m-d.
	 * @param string $end      Y-m-d.
	 * @param string $category Category slug or ''.
	 * @return array<int, object>
	 */
	public function expenses( string $start, string $end, string $category = '' ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE expense_date BETWEEN %s AND %s AND ( %s = \'\' OR category = %s ) ORDER BY expense_date DESC, id DESC LIMIT 500',
				$wpdb->prefix . 'nsolml_expenses',
				$start,
				$end,
				$category,
				$category
			)
		);
	}

	/**
	 * Expense totals by category and currency.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array<int, object>
	 */
	public function expense_summary( string $start, string $end ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT category, currency, COUNT(*) AS n, SUM(amount) AS total,
					SUM(CASE WHEN order_id IS NULL OR order_id = 0 THEN amount ELSE 0 END) AS overhead
				FROM %i WHERE expense_date BETWEEN %s AND %s GROUP BY category, currency ORDER BY total DESC',
				$wpdb->prefix . 'nsolml_expenses',
				$start,
				$end
			)
		);
	}

	/**
	 * Expense categories (slug => name).
	 *
	 * @return array<string, string>
	 */
	public function expense_categories(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slug, name FROM %i ORDER BY name', $wpdb->prefix . 'nsolml_expense_categories' ) );
		$out  = [];
		foreach ( (array) $rows as $r ) {
			$out[ $r->slug ] = $r->name;
		}
		return $out;
	}

	/**
	 * Active (not dismissed) insights.
	 *
	 * @param int $limit Rows.
	 * @return array<int, object>
	 */
	public function insights( int $limit = 50 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE is_dismissed = 0
				ORDER BY FIELD(severity, 'critical', 'warning', 'opportunity', 'info'), created_at DESC LIMIT %d",
				$wpdb->prefix . 'nsolml_business_insights',
				$limit
			)
		);
	}

	/**
	 * Notification log rows.
	 *
	 * @param int $limit Rows.
	 * @return array<int, object>
	 */
	public function notification_logs( int $limit = 50 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, channel, recipient, type, status, error_message, created_at, sent_at FROM %i ORDER BY id DESC LIMIT %d',
				$wpdb->prefix . 'nsolml_notification_logs',
				$limit
			)
		);
	}

	/**
	 * Simple, explainable revenue projection.
	 *
	 * Method: average daily net revenue and net profit over the last 28 complete
	 * days, times the number of days ahead. The range is the lowest and highest
	 * of the four weekly averages in that window. Needs 28 days of history.
	 *
	 * @param int $days_ahead Days to project.
	 * @return array{ok: bool, history_days: int, ...}
	 */
	public function projection( int $days_ahead = 30 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'nsolml_analytics_daily';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(report_date) FROM %i WHERE is_base_currency = 1', $wpdb->prefix . 'nsolml_order_analytics' ) );

		$today   = new \DateTimeImmutable( 'today', wp_timezone() );
		$end     = $today->modify( '-1 day' );
		$start   = $end->modify( '-27 days' );
		$history = $first ? max( 0, (int) ( new \DateTimeImmutable( $first, wp_timezone() ) )->diff( $end )->days + 1 ) : 0;

		if ( $history < 28 ) {
			return [ 'ok' => false, 'history_days' => $history, 'needed_days' => 28 ];
		}

		$series = $this->daily_series( $start->format( 'Y-m-d' ), $end->format( 'Y-m-d' ) );
		$values = array_values( $series );
		$weekly = [];
		for ( $w = 0; $w < 4; $w++ ) {
			$slice      = array_slice( $values, $w * 7, 7 );
			$weekly[]   = array_sum( array_column( $slice, 'net_revenue' ) ) / 7;
		}
		$avg_rev    = array_sum( array_column( $values, 'net_revenue' ) ) / 28;
		$avg_profit = array_sum( array_column( $values, 'net_profit' ) ) / 28;

		return [
			'ok'             => true,
			'history_days'   => $history,
			'window_start'   => $start->format( 'Y-m-d' ),
			'window_end'     => $end->format( 'Y-m-d' ),
			'days_ahead'     => $days_ahead,
			'avg_revenue'    => $avg_rev,
			'avg_profit'     => $avg_profit,
			'revenue'        => $avg_rev * $days_ahead,
			'revenue_low'    => min( $weekly ) * $days_ahead,
			'revenue_high'   => max( $weekly ) * $days_ahead,
			'profit'         => $avg_profit * $days_ahead,
			'weekly'         => $weekly,
			'trend_pct'      => $weekly[0] > 0 ? ( $weekly[3] - $weekly[0] ) / $weekly[0] * 100 : null,
		];
	}

	/**
	 * Setup progress for the getting-started checklist.
	 *
	 * @return array{sellable: int, costs_missing: int, rules_saved: bool, has_expenses: bool}
	 */
	public function setup_status(): array {
		global $wpdb;
		$ids = wc_get_products(
			[
				'status' => 'publish',
				'type'   => [ 'simple', 'external', 'variation' ],
				'limit'  => -1,
				'return' => 'ids',
			]
		);

		// Current costs: product-level rows cover all of a product's variations.
		$today = current_time( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DISTINCT product_id, COALESCE(variation_id, 0) AS variation_id FROM %i WHERE effective_from <= %s AND ( effective_to IS NULL OR effective_to >= %s )',
				$wpdb->prefix . 'nsolml_product_costs',
				$today,
				$today
			)
		);
		$costed = [];
		foreach ( $rows as $r ) {
			$costed[ (int) ( $r->variation_id ? $r->variation_id : $r->product_id ) ] = true;
		}

		$missing = 0;
		foreach ( $ids as $id ) {
			$parent = (int) wp_get_post_parent_id( $id );
			if ( ! isset( $costed[ (int) $id ] ) && ! ( $parent && isset( $costed[ $parent ] ) ) ) {
				++$missing;
			}
		}

		return [
			'sellable'      => count( $ids ),
			'costs_missing' => $missing,
			'rules_saved'   => false !== get_option( ProfitEngine::OPTION, false ),
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			'has_expenses'  => (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $wpdb->prefix . 'nsolml_expenses' ) ),
		];
	}
}

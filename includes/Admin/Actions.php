<?php
/**
 * Form handlers for the admin pages (admin-post.php).
 *
 * Every handler checks a nonce and a capability, sanitizes input, and
 * redirects back with a message code.
 *
 * @package NSOL\MarginLedger\Admin
 */

namespace NSOL\MarginLedger\Admin;

defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Finance\ProfitEngine;

/**
 * Class Actions
 */
class Actions {

	/**
	 * Action => [method, capability].
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const ACTIONS = [
		'save_costs'      => [ 'save_costs', 'nsolml_manage_costs' ],
		'add_expense'     => [ 'add_expense', 'nsolml_manage_expenses' ],
		'delete_expense'  => [ 'delete_expense', 'nsolml_manage_expenses' ],
		'save_financial'  => [ 'save_financial', 'nsolml_manage_settings' ],
		'save_branding'   => [ 'save_branding', 'nsolml_manage_settings' ],
		'rebuild'         => [ 'rebuild', 'nsolml_manage_settings' ],
		'save_data_prefs' => [ 'save_data_prefs', 'manage_options' ],
		'save_alerts'     => [ 'save_alerts', 'nsolml_manage_alerts' ],
		'save_whatsapp'   => [ 'save_whatsapp', 'nsolml_manage_whatsapp' ],
		'whatsapp_test'   => [ 'whatsapp_test', 'nsolml_manage_whatsapp' ],
		'gen_insights'    => [ 'gen_insights', 'nsolml_view_insights' ],
		'dismiss_insight' => [ 'dismiss_insight', 'nsolml_view_insights' ],
		'export_csv'      => [ 'export_csv', 'nsolml_view_reports' ],
		'hide_setup'      => [ 'hide_setup', 'nsolml_view_dashboard' ],
	];

	/**
	 * Result messages.
	 *
	 * @return array<string, string>
	 */
	public static function messages(): array {
		return [
			'costs_saved'      => __( 'Costs saved. Past orders are being recalculated in the background.', 'nsol-margin-ledger-for-woocommerce' ),
			'costs_none'       => __( 'No cost changes to save.', 'nsol-margin-ledger-for-woocommerce' ),
			'costs_failed'     => __( 'Some costs could not be saved. Check that the values are numbers of 0 or more.', 'nsol-margin-ledger-for-woocommerce' ),
			'expense_added'    => __( 'Expense added.', 'nsol-margin-ledger-for-woocommerce' ),
			'expense_invalid'  => __( 'Enter an amount greater than 0, a category and a valid date.', 'nsol-margin-ledger-for-woocommerce' ),
			'expense_deleted'  => __( 'Expense deleted.', 'nsol-margin-ledger-for-woocommerce' ),
			'settings_saved'   => __( 'Settings saved.', 'nsol-margin-ledger-for-woocommerce' ),
			'financial_saved'  => __( 'Profit settings saved. All orders are being recalculated in the background with the new rules.', 'nsol-margin-ledger-for-woocommerce' ),
			'rebuild_started'  => __( 'Recalculation started. It runs in the background; refresh this page to see progress.', 'nsol-margin-ledger-for-woocommerce' ),
			'whatsapp_saved'   => __( 'WhatsApp settings saved.', 'nsol-margin-ledger-for-woocommerce' ),
			'whatsapp_sent'    => __( 'Test message sent. Check the recipient phone.', 'nsol-margin-ledger-for-woocommerce' ),
			'whatsapp_failed'  => __( 'The test message failed. See the delivery log below for the error from WhatsApp.', 'nsol-margin-ledger-for-woocommerce' ),
			'whatsapp_noconf'  => __( 'Add the phone number ID, access token and recipient first.', 'nsol-margin-ledger-for-woocommerce' ),
			'insights_done'    => __( 'Insights refreshed.', 'nsol-margin-ledger-for-woocommerce' ),
			'insights_failed'  => __( 'Insights could not be generated. The error was recorded in WooCommerce › Status › Logs (source: nsol-margin-ledger).', 'nsol-margin-ledger-for-woocommerce' ),
			'insight_dismissed' => __( 'Insight dismissed.', 'nsol-margin-ledger-for-woocommerce' ),
		];
	}

	/**
	 * Hook the handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( self::ACTIONS as $action => $def ) {
			add_action(
				'admin_post_nsolml_' . $action,
				function () use ( $action, $def ) {
					check_admin_referer( 'nsolml_' . $action );
					if ( ! current_user_can( $def[1] ) && ! current_user_can( 'manage_options' ) ) {
						wp_die( esc_html__( 'You do not have permission to do this.', 'nsol-margin-ledger-for-woocommerce' ), 403 );
					}
					$this->{$def[0]}();
				}
			);
		}
	}

	/**
	 * Redirect back to a page with a message.
	 *
	 * @param string $page  Page slug.
	 * @param string $msg   Message code.
	 * @param bool   $error Error.
	 * @param array  $args  Extra args.
	 * @return void
	 */
	private function back( string $page, string $msg, bool $error = false, array $args = [] ): void {
		$args = array_merge( $args, [ 'nsolml_msg' => $msg ] );
		if ( $error ) {
			$args['nsolml_err'] = 1;
		}
		wp_safe_redirect( View::url( $page, $args ) );
		exit;
	}

	/**
	 * POST value helper.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed Text-sanitized value (strings, or arrays of strings).
	 */
	private function post( string $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in register().
		return isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ) : $default;
	}

	/**
	 * Save product costs from the cost table.
	 *
	 * A product's first cost applies to all of its past orders (it had no cost
	 * before, so its profit was incomplete). Later changes apply from today so
	 * past profit stays as it was.
	 *
	 * @return void
	 */
	private function save_costs(): void {
		$costs    = (array) $this->post( 'cost', [] );
		$original = (array) $this->post( 'original', [] );
		$manager  = nsolml()->container()->get( \NSOL\MarginLedger\Profit\ProductCostManager::class );
		$engine   = nsolml()->container()->get( ProfitEngine::class );
		$today    = current_time( 'Y-m-d' );
		$saved    = 0;
		$failed   = 0;

		foreach ( $costs as $key => $raw ) {
			$raw = trim( sanitize_text_field( (string) $raw ) );
			if ( '' === $raw || $raw === trim( (string) ( $original[ $key ] ?? '' ) ) ) {
				continue;
			}
			$value = wc_format_decimal( $raw );
			if ( ! preg_match( '/^\d+:\d+$/', (string) $key ) || ! is_numeric( $value ) || (float) $value < 0 ) {
				$failed++;
				continue;
			}
			[ $pid, $vid ] = array_map( 'intval', explode( ':', (string) $key ) );

			$has_cost = null !== $engine->get_unit_cost( $pid, $vid, $today );
			$from     = $has_cost ? $today : '2000-01-01';
			$result   = $manager->set_cost( $pid, (float) $value, get_woocommerce_currency(), $from, null, 'manual', $vid ?: null, 'fixed', get_current_user_id(), $has_cost ? null : 'Initial cost (applies to past orders)' );
			false === $result ? $failed++ : $saved++;
		}

		$args = array_filter(
			[
				's'      => sanitize_text_field( (string) $this->post( 's' ) ),
				'filter' => sanitize_key( (string) $this->post( 'filter' ) ),
				'paged'  => absint( $this->post( 'paged' ) ),
			]
		);
		if ( $failed ) {
			$this->back( 'nsolml-costs', 'costs_failed', true, $args );
		}
		$this->back( 'nsolml-costs', $saved ? 'costs_saved' : 'costs_none', false, $args );
	}

	/**
	 * Add an expense.
	 *
	 * @return void
	 */
	private function add_expense(): void {
		$amount   = (float) wc_format_decimal( sanitize_text_field( (string) $this->post( 'amount' ) ) );
		$category = sanitize_key( (string) $this->post( 'category' ) );
		$date     = sanitize_text_field( (string) $this->post( 'expense_date' ) );
		$order_id = absint( $this->post( 'order_id' ) );
		$valid    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$cats     = ( new ReportData() )->expense_categories();

		if ( $amount <= 0 || ! isset( $cats[ $category ] ) || ! $valid || $valid->format( 'Y-m-d' ) !== $date || ( $order_id && ! wc_get_order( $order_id ) ) ) {
			$this->back( 'nsolml-expenses', 'expense_invalid', true );
		}

		$currency = get_woocommerce_currency();
		if ( $order_id ) {
			$currency = wc_get_order( $order_id )->get_currency();
		}

		nsolml()->container()->get( \NSOL\MarginLedger\Profit\ExpenseManager::class )->create_expense(
			$amount,
			$category,
			sanitize_textarea_field( (string) $this->post( 'description' ) ),
			$date,
			$currency,
			$order_id ?: null,
			'1' === $this->post( 'is_recurring' ),
			null,
			get_current_user_id()
		);

		if ( $order_id ) {
			nsolml()->container()->get( \NSOL\MarginLedger\Analytics\Aggregator::class )->sync_order_id( $order_id );
		}
		nsolml()->container()->get( \NSOL\MarginLedger\Analytics\CacheManager::class )->flush_all();
		$this->back( 'nsolml-expenses', 'expense_added' );
	}

	/**
	 * Delete an expense.
	 *
	 * @return void
	 */
	private function delete_expense(): void {
		global $wpdb;
		$id       = absint( $this->post( 'expense_id' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$order_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM %i WHERE id = %d', $wpdb->prefix . 'nsolml_expenses', $id ) );
		nsolml()->container()->get( \NSOL\MarginLedger\Profit\ExpenseManager::class )->delete_expense( $id );
		if ( $order_id ) {
			nsolml()->container()->get( \NSOL\MarginLedger\Analytics\Aggregator::class )->sync_order_id( $order_id );
		}
		nsolml()->container()->get( \NSOL\MarginLedger\Analytics\CacheManager::class )->flush_all();
		$this->back( 'nsolml-expenses', 'expense_deleted' );
	}

	/**
	 * Save profit calculation settings, then recalculate every order.
	 *
	 * @return void
	 */
	private function save_financial(): void {
		$fees  = [];
		$rules = (array) $this->post( 'fee_rules', [] );
		foreach ( $rules as $gateway => $rule ) {
			$gateway = sanitize_key( (string) $gateway );
			$percent = (float) wc_format_decimal( (string) ( $rule['percent'] ?? '' ) );
			$fixed   = (float) wc_format_decimal( (string) ( $rule['fixed'] ?? '' ) );
			if ( $gateway && ( $percent > 0 || $fixed > 0 ) ) {
				$fees[ $gateway ] = [ 'percent' => min( 100, max( 0, $percent ) ), 'fixed' => max( 0, $fixed ) ];
			}
		}

		$statuses = array_map( 'sanitize_key', (array) $this->post( 'counted_statuses', [] ) );
		$settings = ProfitEngine::normalize_settings(
			[
				'accounting_model'      => sanitize_key( (string) $this->post( 'accounting_model' ) ),
				'tax_treatment'         => sanitize_key( (string) $this->post( 'tax_treatment' ) ),
				'shipping_treatment'    => sanitize_key( (string) $this->post( 'shipping_treatment' ) ),
				'discount_treatment'    => sanitize_key( (string) $this->post( 'discount_treatment' ) ),
				'refund_cogs_treatment' => sanitize_key( (string) $this->post( 'refund_cogs_treatment' ) ),
				'payment_fee_source'    => sanitize_key( (string) $this->post( 'payment_fee_source' ) ),
				'payment_fee_rules'     => $fees,
				'counted_statuses'      => $statuses ?: ProfitEngine::DEFAULTS['counted_statuses'],
			]
		);

		$changed = ProfitEngine::load_settings() !== $settings;
		update_option( ProfitEngine::OPTION, $settings );
		update_option( 'nsolml_low_stock_threshold', max( 0, absint( $this->post( 'low_stock_threshold', 10 ) ) ) );

		if ( $changed ) {
			\NSOL\MarginLedger\Sync\BackfillJob::schedule_start();
			nsolml()->container()->get( \NSOL\MarginLedger\Analytics\CacheManager::class )->flush_all();
			$this->back( 'nsolml-settings', 'financial_saved' );
		}
		$this->back( 'nsolml-settings', 'settings_saved' );
	}

	/**
	 * Save branding.
	 *
	 * @return void
	 */
	private function save_branding(): void {
		\NSOL\MarginLedger\Core\Branding::update_settings(
			[
				'name'          => (string) $this->post( 'name' ),
				'short_name'    => (string) $this->post( 'short_name' ),
				'footer_credit' => (string) $this->post( 'footer_credit' ),
				'accent_color'  => (string) $this->post( 'accent_color' ),
			]
		);
		$this->back( 'nsolml-settings', 'settings_saved', false, [ 'tab' => 'branding' ] );
	}

	/**
	 * Save the data-retention preference (administrators only).
	 *
	 * @return void
	 */
	private function save_data_prefs(): void {
		update_option( 'nsolml_delete_data_on_uninstall', '1' === $this->post( 'delete_data' ) ? 1 : 0, false );
		$this->back( 'nsolml-settings', 'settings_saved', false, [ 'tab' => 'data' ] );
	}

	/**
	 * Recalculate every order from scratch.
	 *
	 * @return void
	 */
	private function rebuild(): void {
		\NSOL\MarginLedger\Sync\BackfillJob::schedule_start();
		nsolml()->container()->get( \NSOL\MarginLedger\Analytics\CacheManager::class )->flush_all();
		$this->back( 'nsolml-settings', 'rebuild_started', false, [ 'tab' => 'data' ] );
	}

	/**
	 * Save alert thresholds.
	 *
	 * @return void
	 */
	private function save_alerts(): void {
		$keys   = [ 'daily_revenue_drop_percent', 'unusual_revenue_increase_percent', 'low_product_margin_percent', 'low_stock_threshold', 'rising_refund_rate_percent', 'declining_returning_customer_percent', 'high_payment_fees_percent', 'forecasted_stockout_days' ];
		$values = (array) $this->post( 'thresholds', [] );
		$clean  = [];
		foreach ( $keys as $key ) {
			if ( isset( $values[ $key ] ) && is_numeric( $values[ $key ] ) ) {
				$clean[ $key ] = max( 0, (float) $values[ $key ] );
			}
		}
		update_option( 'nsolml_alert_thresholds', $clean );
		$this->back( 'nsolml-alerts', 'settings_saved' );
	}

	/**
	 * Save WhatsApp Cloud API settings. The token is only replaced when a new
	 * one is entered, and it is stored encrypted; it is never sent back to the
	 * browser.
	 *
	 * @return void
	 */
	private function save_whatsapp(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'nsolml_whatsapp_settings';
		$time  = sanitize_text_field( (string) $this->post( 'reporting_time' ) );

		$data = [
			'phone_number_id'       => preg_replace( '/\D/', '', (string) $this->post( 'phone_number_id' ) ),
			'business_account_id'   => preg_replace( '/\D/', '', (string) $this->post( 'business_account_id' ) ),
			'recipient_phone'       => preg_replace( '/[^\d+]/', '', (string) $this->post( 'recipient_phone' ) ),
			'reporting_time'        => preg_match( '/^\d{2}:\d{2}$/', $time ) ? $time . ':00' : null,
			'timezone'              => wp_timezone_string(),
			'daily_reports_enabled' => '1' === $this->post( 'daily_reports_enabled' ) ? 1 : 0,
			'low_stock_alerts'      => '1' === $this->post( 'low_stock_alerts' ) ? 1 : 0,
			'out_of_stock_alerts'   => '1' === $this->post( 'out_of_stock_alerts' ) ? 1 : 0,
		];

		$token = trim( sanitize_text_field( (string) $this->post( 'access_token' ) ) );
		if ( '' !== $token ) {
			$data['access_token_encrypted'] = \NSOL\MarginLedger\Security\Encryption::encrypt( $token );
		}
		if ( '1' === $this->post( 'clear_token' ) ) {
			$data['access_token_encrypted'] = null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id LIMIT 1', $table ) );
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->update( $table, $data, [ 'id' => $id ] );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
			$wpdb->insert( $table, $data );
		}
		nsolml()->container()->get( \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::class )->reschedule_daily_report();
		$this->back( 'nsolml-whatsapp', 'whatsapp_saved' );
	}

	/**
	 * Send a WhatsApp test message.
	 *
	 * @return void
	 */
	private function whatsapp_test(): void {
		$client = nsolml()->container()->get( \NSOL\MarginLedger\Integrations\WhatsApp\WhatsAppClient::class );
		if ( ! $client->is_configured() ) {
			$this->back( 'nsolml-whatsapp', 'whatsapp_noconf', true );
		}
		$result = $client->send_test_message();
		$this->back( 'nsolml-whatsapp', ! empty( $result['success'] ) ? 'whatsapp_sent' : 'whatsapp_failed', empty( $result['success'] ) );
	}

	/**
	 * Regenerate insights now.
	 *
	 * @return void
	 */
	private function gen_insights(): void {
		try {
			nsolml()->container()->get( \NSOL\MarginLedger\Insights\BusinessInsights::class )->generate();
		} catch ( \Throwable $e ) {
			\NSOL\MarginLedger\Core\Log::error( 'Insights: ' . $e->getMessage() );
			$this->back( 'nsolml-insights', 'insights_failed', true );
		}
		$this->back( 'nsolml-insights', 'insights_done' );
	}

	/**
	 * Dismiss an insight.
	 *
	 * @return void
	 */
	private function dismiss_insight(): void {
		nsolml()->container()->get( \NSOL\MarginLedger\Insights\BusinessInsights::class )->dismiss( absint( $this->post( 'insight_id' ) ) );
		$this->back( 'nsolml-insights', 'insight_dismissed' );
	}

	/**
	 * Hide the getting-started checklist for the current user.
	 *
	 * @return void
	 */
	private function hide_setup(): void {
		update_user_meta( get_current_user_id(), 'nsolml_hide_setup', 1 );
		wp_safe_redirect( View::url( 'nsolml-overview' ) );
		exit;
	}

	/**
	 * Stream a CSV export. Customer exports contain no email addresses or
	 * other contact details.
	 *
	 * @return void
	 */
	private function export_csv(): void {
		$type  = sanitize_key( (string) $this->post( 'report' ) );
		$start = sanitize_text_field( (string) $this->post( 'start' ) );
		$end   = sanitize_text_field( (string) $this->post( 'end' ) );
		foreach ( [ $start, $end ] as $d ) {
			$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $d );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $d ) {
				wp_die( esc_html__( 'Invalid date range.', 'nsol-margin-ledger-for-woocommerce' ), 400 );
			}
		}

		$data = new ReportData();
		$rows = [];
		switch ( $type ) {
			case 'daily':
				$rows[] = [ 'date', 'orders', 'net_revenue', 'gross_profit', 'net_profit_after_overhead' ];
				foreach ( $data->daily_series( $start, $end ) as $d => $r ) {
					$rows[] = [ $d, $r['orders'], round( $r['net_revenue'], 2 ), round( $r['gross_profit'], 2 ), round( $r['net_profit'], 2 ) ];
				}
				break;
			case 'products':
				$rows[] = [ 'product_id', 'variation_id', 'name', 'sku', 'units_sold', 'units_refunded', 'revenue', 'refunds', 'cogs', 'gross_profit', 'margin_percent', 'units_missing_cost' ];
				foreach ( $data->products( $start, $end ) as $p ) {
					$rows[] = [ $p['product_id'], $p['variation_id'], $p['name'], $p['sku'], $p['units'], $p['units_refunded'], round( $p['revenue'], 2 ), round( $p['refunds'], 2 ), round( $p['cogs'], 2 ), round( $p['gross_profit'], 2 ), null === $p['margin'] ? '' : round( $p['margin'], 2 ), $p['units_missing_cost'] ];
				}
				break;
			case 'orders':
				global $wpdb;
				$rows[] = [ 'order_id', 'date', 'status', 'currency', 'gross_revenue', 'refunds', 'net_revenue', 'cogs', 'shipping_cost', 'payment_fees', 'order_expenses', 'net_profit', 'cost_complete', 'fees_estimated' ];
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
				$res    = $wpdb->get_results( $wpdb->prepare( 'SELECT order_id, report_date, order_status, currency, gross_revenue, refunds, net_revenue, cogs, shipping_cost, payment_fees, order_expenses, net_profit, cost_complete, fees_estimated FROM %i WHERE report_date BETWEEN %s AND %s ORDER BY report_date, order_id', $wpdb->prefix . 'nsolml_order_analytics', $start, $end ), ARRAY_N );
				$rows   = array_merge( $rows, (array) $res );
				break;
			case 'expenses':
				$rows[] = [ 'id', 'date', 'category', 'description', 'amount', 'currency', 'order_id', 'recurring' ];
				foreach ( $data->expenses( $start, $end ) as $e ) {
					$rows[] = [ $e->id, $e->expense_date, $e->category, $e->description, $e->amount, $e->currency, $e->order_id, $e->is_recurring ];
				}
				break;
			case 'customers':
				$rows[] = [ 'customer_type', 'orders', 'revenue', 'profit', 'profit_complete', 'average_order_value', 'first_order', 'last_order', 'estimated_annual_value', 'segment' ];
				foreach ( $data->customers( '', 100000 ) as $c ) {
					$rows[] = [ (int) $c->customer_id > 0 ? 'registered' : 'guest', $c->total_orders, $c->total_revenue, $c->total_profit, $c->profit_complete, $c->average_order_value, $c->first_order_date, $c->last_order_date, $c->clv_estimated, $c->segment ];
				}
				break;
			default:
				wp_die( esc_html__( 'Unknown report.', 'nsol-margin-ledger-for-woocommerce' ), 400 );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nsolml-' . $type . '-' . $start . '-to-' . $end . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		foreach ( $rows as $row ) {
			// Neutralise spreadsheet formula injection in text cells.
			$row = array_map( fn( $v ) => is_string( $v ) && preg_match( '/^[=+\-@\t\r]/', $v ) && ! is_numeric( $v ) ? "'" . $v : $v, (array) $row );
			fputcsv( $out, $row, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}

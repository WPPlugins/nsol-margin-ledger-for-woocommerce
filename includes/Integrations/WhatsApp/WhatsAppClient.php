<?php
/**
 * NSOL Margin Ledger for WooCommerce - WhatsApp Client
 *
 * Official WhatsApp Cloud API client for sending business reports.
 * Never stores or exposes access tokens in frontend or logs.
 *
 * @package   NSOL\MarginLedger\Integrations\WhatsApp
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Integrations\WhatsApp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Notifications\NotificationLog;

/**
 * Class WhatsAppClient
 *
 * Client for Meta WhatsApp Cloud API integration.
 *
 * @package NSOL\MarginLedger\Integrations\WhatsApp
 * @since   1.0.0
 */
class WhatsAppClient {

	/**
	 * Graph API base URL.
	 *
     * @var string
	 */
	const API_BASE_URL = 'https://graph.facebook.com';

	/**
	 * API version.
	 *
     * @var string
	 */
	const API_VERSION = 'v23.0';

	/**
	 * Global $wpdb instance.
	 *
     * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * Notification log instance.
	 *
     * @var NotificationLog
	 */
	private NotificationLog $notification_log;

	/**
	 * WhatsAppClient constructor.
	 *
     * @param NotificationLog $notification_log Notification log.
	 */
	public function __construct( NotificationLog $notification_log ) {
		global $wpdb;
		$this->db             = $wpdb;
		$this->notification_log = $notification_log;
	}

	/**
	 * Get WhatsApp settings from database.
	 *
     * @return array|null Settings or null if not configured.
	 */
	private function get_settings(): ?array {
		global $wpdb;

		$table = $wpdb->prefix . 'nsolml_whatsapp_settings';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$settings = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id LIMIT 1', $table ) );

		return $settings ? (array) $settings : null;
	}

	/**
	 * Decrypt access token.
	 *
     * @param string $encrypted Encrypted token.
     * @return string Decrypted token.
	 */
	private function decrypt_token( string $encrypted ): string {
		return \NSOL\MarginLedger\Security\Encryption::decrypt( $encrypted );
	}

	/**
	 * Encrypt access token for storage.
	 *
     * @param string $token Access token.
     * @return string Encrypted token.
	 */
	private function encrypt_token( string $token ): string {
		return \NSOL\MarginLedger\Security\Encryption::encrypt( $token );
	}

	/**
	 * Check if WhatsApp is configured.
	 *
     * @return bool
	 */
	public function is_configured(): bool {
		$settings = $this->get_settings();
		return $settings !== null && ! empty( $settings['access_token_encrypted'] ) && ! empty( $settings['phone_number_id'] );
	}

	/**
	 * Send a WhatsApp message using Cloud API.
	 *
     * @param string $to          Recipient phone number (international format).
     * @param string $template    Message template name.
     * @param array  $parameters  Template parameters.
     * @return array{success: bool, message_id: string|null, error: string|null}
	 */
	public function send_message( string $to, string $template, array $parameters = [] ): array {
		if ( ! $this->is_configured() ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'WhatsApp not configured',
			];
		}

		$settings = $this->get_settings();
		$phone_number_id = $settings['phone_number_id'] ?? '';
		$access_token = $this->decrypt_token( $settings['access_token_encrypted'] ?? '' );

		if ( empty( $phone_number_id ) || empty( $access_token ) ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'Missing WhatsApp credentials',
			];
		}

		$url = self::API_BASE_URL . '/' . apply_filters( 'nsolml_whatsapp_api_version', self::API_VERSION ) . '/' . $phone_number_id . '/messages';

		// Build message payload using approved template.
		$payload = [
			'messaging_product' => 'whatsapp',
			'to'                => $this->format_phone_number( $to ),
			'type'              => 'template',
			'template'          => [
				'name'      => $template,
				'language'  => [
					'code' => 'en_US',
				],
				'components'=> $this->build_template_components( $parameters ),
			],
		];

		$response = wp_remote_post( $url, [
			'method'      => 'POST',
			'timeout'     => 30,
			'redirection' => 5,
			'httpversion' => '1.1',
			'blocking'    => true,
			'headers'     => [
				'Authorization' => 'Bearer ' . $access_token,
				'Content-Type'  => 'application/json',
			],
			'body'        => wp_json_encode( $payload ),
		] );

		// NEVER log the access token.
		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();

			// Log the failure without sensitive data.
			$this->notification_log->log(
				'whatsapp',
				$to,
				$template,
				'WhatsApp Message',
				'Message via template: ' . $template,
				'failed',
				null,
				'api_error',
				$error
			);

			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => $error,
			];
		}

		$body = wp_remote_retrieve_body( $response );
		$code = wp_remote_retrieve_response_code( $response );

		$data = json_decode( $body, true );

		if ( $code >= 200 && $code < 300 && ! empty( $data['messages'][0]['id'] ) ) {
			$message_id = $data['messages'][0]['id'];

			// Log successful send (delivery status will be updated via webhook).
			$this->notification_log->log(
				'whatsapp',
				$to,
				$template,
				'WhatsApp Message',
				'Message via template: ' . $template,
				'sent',
				$message_id
			);

			return [
				'success'   => true,
				'message_id'=> $message_id,
				'error'     => null,
			];
		}

		// API error.
		$error_code = $data['error']['code'] ?? 'unknown';
		$error_message = $data['error']['message'] ?? 'Unknown error';

		// Check for rate limiting.
		$status = 'failed';
		if ( $error_code === 131037 || strpos( $error_message, 'rate' ) !== false ) {
			$status = 'rate_limited';
		}

		$this->notification_log->log(
			'whatsapp',
			$to,
			$template,
			'WhatsApp Message',
			'Message via template: ' . $template,
			$status,
			null,
			$error_code,
			$error_message
		);

		return [
			'success'   => false,
			'message_id'=> null,
			'error'     => $error_message,
		];
	}

	/**
	 * Send daily business report via WhatsApp.
	 *
     * @return array{success: bool, message_id: string|null, error: string|null}
	 */
	public function send_daily_report(): array {
		$settings = $this->get_settings();

		if ( ! $settings || empty( $settings['daily_reports_enabled'] ) ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'Daily reports not enabled',
			];
		}

		$recipient = $settings['recipient_phone'] ?? '';
		if ( empty( $recipient ) ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'No recipient phone number configured',
			];
		}

		$store_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$date = wp_date( 'd M Y' );

		// Build report data from analytics.
		$report_data = $this->build_daily_report_data();

		$parameters = [
			[
				'type' => 'header',
				'parameters' => [
					[
						'type' => 'text',
						'text' => 'Daily Business Report - ' . $date,
					],
				],
			],
			[
				'type' => 'body',
				'parameters' => [
					[
						'type' => 'text',
						'text' => $store_name,
					],
					[
						'type' => 'text',
						'text' => $report_data['net_revenue'],
					],
					[
						'type' => 'text',
						'text' => $report_data['net_profit'],
					],
					[
						'type' => 'text',
						'text' => $report_data['profit_margin'],
					],
					[
						'type' => 'text',
						'text' => $report_data['total_orders'],
					],
					[
						'type' => 'text',
						'text' => $report_data['average_order_value'],
					],
					[
						'type' => 'text',
						'text' => $report_data['products_sold'],
					],
					[
						'type' => 'text',
						'text' => $report_data['new_customers'],
					],
					[
						'type' => 'text',
						'text' => $report_data['returning_customers'],
					],
					[
						'type' => 'text',
						'text' => $report_data['low_stock_alerts'],
					],
					[
						'type' => 'text',
						'text' => $report_data['out_of_stock_alerts'],
					],
					[
						'type' => 'text',
						'text' => $report_data['top_products'],
					],
					[
						'type' => 'text',
						'text' => $report_data['business_insight'],
					],
				],
			],
		];

		return $this->send_message( $recipient, 'daily_business_report', $parameters );
	}

	/**
	 * Send a test WhatsApp message.
	 *
     * @return array{success: bool, message_id: string|null, error: string|null}
	 */
	public function send_test_message(): array {
		$settings = $this->get_settings();

		if ( ! $settings || empty( $settings['recipient_phone'] ) ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'No recipient configured',
			];
		}

		$store_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$parameters = [
			[
				'type' => 'header',
				'parameters' => [
					[
						'type' => 'text',
						'text' => 'Connection Test',
					],
				],
			],
			[
				'type' => 'body',
				'parameters' => [
					[
						'type' => 'text',
						'text' => $store_name,
					],
					[
						'type' => 'text',
						'text' => 'WhatsApp integration is working correctly.',
					],
				],
			],
		];

		return $this->send_message( $settings['recipient_phone'], 'test_report', $parameters );
	}

	/**
	 * Send low stock alert via WhatsApp.
	 *
     * @param string $product_name Product name.
     * @param int    $stock_level  Current stock level.
     * @param int    $days_remaining Days until stockout.
     * @return array{success: bool, message_id: string|null, error: string|null}
	 */
	public function send_low_stock_alert( string $product_name, int $stock_level, int $days_remaining ): array {
		$settings = $this->get_settings();

		if ( ! $settings || empty( $settings['recipient_phone'] ) || empty( $settings['low_stock_alerts'] ) ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'Low stock alerts not enabled',
			];
		}

		$parameters = [
			[
				'type' => 'body',
				'parameters' => [
					[
						'type' => 'text',
						'text' => $product_name,
					],
					[
						'type' => 'text',
						'text' => (string) $stock_level,
					],
					[
						'type' => 'text',
						'text' => (string) $days_remaining,
					],
				],
			],
		];

		return $this->send_message( $settings['recipient_phone'], 'low_stock_alert', $parameters );
	}

	/**
	 * Send out of stock alert via WhatsApp.
	 *
     * @param string $product_name Product name.
     * @return array{success: bool, message_id: string|null, error: string|null}
	 */
	public function send_out_of_stock_alert( string $product_name ): array {
		$settings = $this->get_settings();

		if ( ! $settings || empty( $settings['recipient_phone'] ) || empty( $settings['out_of_stock_alerts'] ) ) {
			return [
				'success'   => false,
				'message_id'=> null,
				'error'     => 'Out of stock alerts not enabled',
			];
		}

		$parameters = [
			[
				'type' => 'body',
				'parameters' => [
					[
						'type' => 'text',
						'text' => $product_name,
					],
				],
			],
		];

		return $this->send_message( $settings['recipient_phone'], 'out_of_stock_alert', $parameters );
	}

	/**
	 * Build daily report data from analytics.
	 *
     * @return array
	 */
	private function build_daily_report_data(): array {
		global $wpdb;

		$today = current_time( 'Y-m-d' ); // Site timezone, matching the daily rollups.
		$analytics_table = $wpdb->prefix . 'nsolml_analytics_daily';

		// Get today's analytics.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$today_data = $wpdb->get_row( $wpdb->prepare( '
			SELECT * FROM %i WHERE date = %s
		', $analytics_table, $today ) );

		// Get yesterday for comparison.
		$yesterday = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$yesterday_data = $wpdb->get_row( $wpdb->prepare( '
			SELECT net_revenue FROM %i WHERE date = %s
		', $analytics_table, $yesterday ) );

		$net_revenue = $today_data ? (float) $today_data->net_revenue : 0.0;
		$net_profit = $today_data ? (float) $today_data->net_profit : 0.0;
		$profit_margin = $today_data ? (float) $today_data->profit_margin : 0.0;
		$total_orders = $today_data ? (int) $today_data->total_orders : 0;
		$products_sold = $today_data ? (int) $today_data->total_products_sold : 0;
		$new_customers = $today_data ? (int) $today_data->new_customers : 0;
		$returning_customers = $today_data ? (int) $today_data->returning_customers : 0;

		// Format currency.
		$currency = get_woocommerce_currency_symbol();
		$net_revenue_str = $currency . number_format( $net_revenue, 2 );
		$net_profit_str = $currency . number_format( $net_profit, 2 );
		$profit_margin_str = $profit_margin . '%';
		$average_order_value = $total_orders > 0 ? $net_revenue / $total_orders : 0;
		$aov_str = $currency . number_format( $average_order_value, 2 );

		// Business insight - compare with yesterday.
		$yesterday_revenue = $yesterday_data ? (float) $yesterday_data->net_revenue : 0.0;
		$insight = '';
		if ( $yesterday_revenue > 0 ) {
			$pct_change = (($net_revenue - $yesterday_revenue) / $yesterday_revenue) * 100;
			if ( $pct_change > 0 ) {
				$insight = 'Revenue increased by ' . round( $pct_change, 1 ) . '% compared with yesterday.';
			} elseif ( $pct_change < 0 ) {
				$insight = 'Revenue decreased by ' . round( abs( $pct_change ), 1 ) . '% compared with yesterday.';
			} else {
				$insight = 'Revenue is unchanged compared with yesterday.';
			}
		} else {
			$insight = 'No previous day data for comparison.';
		}

		// Profit is an upper bound when some orders contain products without a cost.
		$incomplete = $today_data ? (int) $today_data->incomplete_cost_orders : 0;
		if ( $incomplete > 0 ) {
			$insight .= ' Profit is incomplete: ' . $incomplete . ' order(s) contain products with no recorded cost.';
		}

		// Stock counts via the product CRUD API (published, stock-managed, incl. variations).
		$stock_analytics    = nsolml()->container()->get( \NSOL\MarginLedger\Inventory\StockAnalytics::class );
		$low_stock_count    = count( $stock_analytics->get_low_stock_products( 10 ) );
		$out_of_stock_count = count( $stock_analytics->get_out_of_stock_products() );

		// Get top products.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$top_products = $wpdb->get_results( $wpdb->prepare( '
			SELECT p.post_title as name, SUM(pa.revenue) as revenue
			FROM %i pa
			INNER JOIN %i p ON pa.product_id = p.ID
			WHERE pa.date = %s
			GROUP BY pa.product_id
			ORDER BY revenue DESC
			LIMIT 3
		', $wpdb->prefix . 'nsolml_product_analytics', $wpdb->prefix . 'posts', $today ) );

		$top_products_str = '';
		if ( is_array( $top_products ) && ! empty( $top_products ) ) {
			$items = [];
			$rank = 1;
			foreach ( $top_products as $tp ) {
				$items[] = $rank . '. ' . $tp->name . ' — ' . $currency . number_format( (float) $tp->revenue, 2 );
				$rank++;
			}
			$top_products_str = implode( "\n", $items );
		} else {
			$top_products_str = 'No sales data available.';
		}

		return [
			'net_revenue'       => $net_revenue_str,
			'net_profit'        => $net_profit_str,
			'profit_margin'     => $profit_margin_str,
			'total_orders'      => (string) $total_orders,
			'average_order_value'=> $aov_str,
			'products_sold'     => (string) $products_sold,
			'new_customers'     => (string) $new_customers,
			'returning_customers'=> (string) $returning_customers,
			'low_stock_alerts'  => $low_stock_count . ' Products Running Low',
			'out_of_stock_alerts'=> $out_of_stock_count . ' Product Out of Stock',
			'top_products'      => $top_products_str,
			'business_insight'  => $insight,
		];
	}

	/**
	 * Format phone number to international format.
	 *
     * @param string $phone Phone number.
     * @return string Formatted phone number.
	 */
	private function format_phone_number( string $phone ): string {
		// Remove all non-digit characters except +.
		$formatted = preg_replace( '/[^\d+]/', '', $phone );

		// Ensure it starts with +.
		if ( ! str_starts_with( $formatted, '+' ) ) {
			$formatted = '+' . $formatted;
		}

		return $formatted;
	}

	/**
	 * Build template components for WhatsApp message.
	 *
     * @param array $parameters Template parameters.
     * @return array
	 */
	private function build_template_components( array $parameters ): array {
		$components = [];

		foreach ( $parameters as $index => $param ) {
			$components[] = $param;
		}

		return $components;
	}

	/**
	 * Hook name for the scheduled daily report.
	 */
	const REPORT_HOOK = 'nsolml_send_whatsapp_report';

	/**
	 * Hook name for queued stock alerts.
	 */
	const STOCK_HOOK = 'nsolml_whatsapp_stock_alert';

	/**
	 * (Re)schedule the daily report at the saved time in the site timezone,
	 * or remove the schedule when reports are off or not configured.
	 *
	 * @return void
	 */
	public function reschedule_daily_report(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		as_unschedule_all_actions( self::REPORT_HOOK, [], 'nsolml-sync' );

		$settings = $this->get_settings();
		if ( ! $settings || empty( $settings['daily_reports_enabled'] ) || ! $this->is_configured() ) {
			return;
		}

		$time = ! empty( $settings['reporting_time'] ) ? substr( (string) $settings['reporting_time'], 0, 5 ) : '09:00';
		$next = new \DateTimeImmutable( 'today ' . $time, wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next = $next->modify( '+1 day' );
		}
		as_schedule_recurring_action( $next->getTimestamp(), DAY_IN_SECONDS, self::REPORT_HOOK, [], 'nsolml-sync' );
	}

	/**
	 * Queue a stock alert (sent in the background so checkout is never slowed).
	 *
	 * @param \WC_Product|mixed $product Product from woocommerce_low_stock / woocommerce_no_stock.
	 * @param string             $type    low|out.
	 * @return void
	 */
	public static function queue_stock_alert( $product, string $type ): void {
		if ( ! $product instanceof \WC_Product || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		as_enqueue_async_action( self::STOCK_HOOK, [ $product->get_id(), 'out' === $type ? 'out' : 'low' ], 'nsolml-sync' );
	}

	/**
	 * Send a queued stock alert.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $type       low|out.
	 * @return void
	 */
	public function send_stock_alert( int $product_id, string $type ): void {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $this->is_configured() ) {
			return;
		}
		if ( 'out' === $type ) {
			$this->send_out_of_stock_alert( $product->get_name() );
			return;
		}

		// Days of cover from the last 30 days of sales.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; WordPress has no API for it and the data changes with every order.
		$sold = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(units_sold), 0) FROM %i WHERE ( product_id = %d OR variation_id = %d ) AND date >= %s',
				$wpdb->prefix . 'nsolml_product_analytics',
				$product_id,
				$product_id,
				wp_date( 'Y-m-d', strtotime( '-30 days' ) )
			)
		);
		$stock = (int) $product->get_stock_quantity();
		$days  = $sold > 0 ? (int) floor( $stock / ( $sold / 30 ) ) : 0;
		$this->send_low_stock_alert( $product->get_name(), $stock, $days );
	}
}

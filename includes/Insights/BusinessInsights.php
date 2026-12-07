<?php
/**
 * NSOL Margin Ledger for WooCommerce - Business Insights Engine
 *
 * Converts analytics into categorized business recommendations with
 * supporting metrics, confidence levels, and actionable guidance.
 *
 * @package   NSOL\MarginLedger\Insights
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Insights;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use NSOL\MarginLedger\Notifications\AlertEngine;

/**
 * Class BusinessInsights
 *
 * High-level interface for business insights and recommendations.
 *
 * @package NSOL\MarginLedger\Insights
 * @since   1.0.0
 */
class BusinessInsights {

	/**
	 * Alert engine instance.
	 *
     * @var AlertEngine
	 */
	private AlertEngine $alert_engine;

	/**
	 * BusinessInsights constructor.
	 *
     * @param AlertEngine $alert_engine Alert engine.
	 */
	public function __construct( AlertEngine $alert_engine ) {
		$this->alert_engine = $alert_engine;
	}

	/**
	 * Generate all business insights.
	 *
     * @return array{insights: array, alerts: array}
	 */
	public function generate(): array {
		return $this->alert_engine->generate_insights();
	}

	/**
	 * Dismiss an insight.
	 *
     * @param int $insight_id Insight ID.
     * @return bool
	 */
	public function dismiss( int $insight_id ): bool {
		return $this->alert_engine->dismiss_insight( $insight_id );
	}

	/**
	 * Get category label.
	 *
     * @param string $category Category key.
     * @return string
	 */
	public static function get_category_label( string $category ): string {
		$labels = [
			'revenue'     => __( 'Revenue Insights', 'nsol-margin-ledger-for-woocommerce' ),
			'profit'      => __( 'Profit', 'nsol-margin-ledger-for-woocommerce' ),
			'product'     => __( 'Product Insights', 'nsol-margin-ledger-for-woocommerce' ),
			'customer'    => __( 'Customer Insights', 'nsol-margin-ledger-for-woocommerce' ),
			'inventory'   => __( 'Inventory Insights', 'nsol-margin-ledger-for-woocommerce' ),
			'operational' => __( 'Operational Insights', 'nsol-margin-ledger-for-woocommerce' ),
		];

		return $labels[ $category ] ?? $category;
	}

	/**
	 * Get category description.
	 *
     * @param string $category Category key.
     * @return string
	 */
	public static function get_category_description( string $category ): string {
		$descriptions = [
			'revenue'     => __( 'Insights about revenue trends, growth, and performance.', 'nsol-margin-ledger-for-woocommerce' ),
			'profit'      => __( 'Insights about profitability, margins, and cost efficiency.', 'nsol-margin-ledger-for-woocommerce' ),
			'product'     => __( 'Insights about product performance, margins, and categorization.', 'nsol-margin-ledger-for-woocommerce' ),
			'customer'    => __( 'Insights about customer behavior, retention, and lifetime value.', 'nsol-margin-ledger-for-woocommerce' ),
			'inventory'   => __( 'Insights about stock levels, reorder needs, and stockout risks.', 'nsol-margin-ledger-for-woocommerce' ),
			'operational' => __( 'Insights about operational efficiency, fees, and expenses.', 'nsol-margin-ledger-for-woocommerce' ),
		];

		return $descriptions[ $category ] ?? '';
	}

	/**
	 * Get severity label.
	 *
     * @param string $severity Severity key.
     * @return string
	 */
	public static function get_severity_label( string $severity ): string {
		$labels = [
			'critical' => __( 'Critical', 'nsol-margin-ledger-for-woocommerce' ),
			'warning'  => __( 'Warning', 'nsol-margin-ledger-for-woocommerce' ),
			'info'     => __( 'Information', 'nsol-margin-ledger-for-woocommerce' ),
		];

		return $labels[ $severity ] ?? $severity;
	}

	/**
	 * Get severity CSS class.
	 *
     * @param string $severity Severity key.
     * @return string
	 */
	public static function get_severity_css_class( string $severity ): string {
		$classes = [
			'critical' => 'nsolml-badge--error',
			'warning'  => 'nsolml-badge--warning',
			'info'     => 'nsolml-badge--info',
		];

		return $classes[ $severity ] ?? 'nsolml-badge--neutral';
	}

	/**
	 * Get insight confidence level description.
	 *
     * @param float $confidence Confidence score (0.00-1.00).
     * @return string
	 */
	public static function get_confidence_label( float $confidence ): string {
		if ( $confidence >= 0.9 ) {
			return __( 'High', 'nsol-margin-ledger-for-woocommerce' );
		} elseif ( $confidence >= 0.7 ) {
			return __( 'Medium-High', 'nsol-margin-ledger-for-woocommerce' );
		} elseif ( $confidence >= 0.5 ) {
			return __( 'Medium', 'nsol-margin-ledger-for-woocommerce' );
		}
		return __( 'Low', 'nsol-margin-ledger-for-woocommerce' );
	}

}

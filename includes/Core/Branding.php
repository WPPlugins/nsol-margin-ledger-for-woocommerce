<?php
/**
 * NSOL Margin Ledger for WooCommerce - Branding
 *
 * Configurable plugin name and branding. The product name can be changed
 * here without modifying the entire codebase.
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Core;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Branding
 *
 * Manages plugin branding including name, short name, and display strings.
 *
 * @package NSOL\MarginLedger\Core
 * @since   1.0.0
 */
class Branding {

	/**
	 * Default plugin name.
	 *
	 * @var string
	 */
	const DEFAULT_NAME = 'NSOL Margin Ledger for WooCommerce';

	/**
	 * Default short name.
	 *
	 * @var string
	 */
	const DEFAULT_SHORT_NAME = 'Margin Ledger';

	/**
	 * Default footer credit.
	 *
	 * @var string
	 */
	const DEFAULT_FOOTER_CREDIT = '';

	/**
	 * Option name for custom branding.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'nsolml_branding';

	/**
	 * Get the plugin name.
	 *
	 * @return string
	 */
	public static function get_name(): string {
		$branding = self::get_settings();
		return ! empty( $branding['name'] ) ? sanitize_text_field( $branding['name'] ) : self::DEFAULT_NAME;
	}

	/**
	 * Get the short plugin name.
	 *
	 * @return string
	 */
	public static function get_short_name(): string {
		$branding = self::get_settings();
		return ! empty( $branding['short_name'] ) ? sanitize_text_field( $branding['short_name'] ) : self::DEFAULT_SHORT_NAME;
	}

	/**
	 * Get the footer credit string.
	 *
	 * @return string
	 */
	public static function get_footer_credit(): string {
		$branding = self::get_settings();
		return ! empty( $branding['footer_credit'] ) ? sanitize_text_field( $branding['footer_credit'] ) : self::DEFAULT_FOOTER_CREDIT;
	}

	/**
	 * Get all branding settings.
	 *
	 * @return array
	 */
	public static function get_settings(): array {
		$settings = get_option( self::OPTION_NAME, [] );

		return wp_parse_args( $settings, [
			'name'         => self::DEFAULT_NAME,
			'short_name'   => self::DEFAULT_SHORT_NAME,
			'footer_credit'=> self::DEFAULT_FOOTER_CREDIT,
			'accent_color' => '#1e3a8a', // Sophisticated navy
		] );
	}

	/**
	 * Update branding settings.
	 *
	 * @param array $settings Branding settings.
	 *
	 * @return bool
	 */
	public static function update_settings( array $settings ): bool {
		$sanitized = [
			'name'         => isset( $settings['name'] ) ? sanitize_text_field( $settings['name'] ) : self::DEFAULT_NAME,
			'short_name'   => isset( $settings['short_name'] ) ? sanitize_text_field( $settings['short_name'] ) : self::DEFAULT_SHORT_NAME,
			'footer_credit'=> isset( $settings['footer_credit'] ) ? sanitize_text_field( $settings['footer_credit'] ) : self::DEFAULT_FOOTER_CREDIT,
			'accent_color' => isset( $settings['accent_color'] ) ? sanitize_hex_color( $settings['accent_color'] ) : '#1e3a8a',
		];

		return update_option( self::OPTION_NAME, $sanitized );
	}

	/**
	 * Get the admin menu title.
	 *
	 * @return string
	 */
	public static function get_menu_title(): string {
		return self::get_short_name();
	}

	/**
	 * Get the page title prefix.
	 *
	 * @return string
	 */
	public static function get_page_title_prefix(): string {
		return self::get_short_name() . ' — ';
	}
}

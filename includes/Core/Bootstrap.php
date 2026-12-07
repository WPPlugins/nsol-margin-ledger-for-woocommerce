<?php
/**
 * NSOL Margin Ledger for WooCommerce - Bootstrap
 *
 * Early initialization: defines constants, registers the class autoloader,
 * and checks minimum requirements. Must not depend on WooCommerce.
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Bootstrap
 */
class Bootstrap {

	/**
	 * Whether the bootstrap has been run.
	 *
	 * @var bool
	 */
	private static bool $initialized = false;

	/**
	 * Run the bootstrap process.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}

		// Constants.php derives every path from NSOLML_PLUGIN_FILE, so load it by
		// path relative to this file (NSOLML_INCLUDES_DIR is defined inside it).
		require_once __DIR__ . '/Constants.php';

		self::register_autoloader();
		self::check_requirements();

		self::$initialized = true;
	}

	/**
	 * Register the Composer autoloader when present, plus a built-in PSR-4
	 * fallback for `NSOL\MarginLedger\` => includes/ so the plugin works without `vendor/`.
	 *
	 * @return void
	 */
	private static function register_autoloader(): void {
		$composer = NSOLML_PLUGIN_DIR . 'vendor/autoload.php';
		if ( file_exists( $composer ) ) {
			require_once $composer;
		}

		spl_autoload_register(
			static function ( string $class ): void {
				$prefix = 'NSOL\MarginLedger\\';
				if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
					return;
				}

				$relative = substr( $class, strlen( $prefix ) );
				$file     = NSOLML_INCLUDES_DIR . '/' . str_replace( '\\', '/', $relative ) . '.php';

				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		);
	}

	/**
	 * Whether the runtime meets the minimum PHP/WordPress versions.
	 *
	 * @return bool
	 */
	public static function requirements_met(): bool {
		global $wp_version;

		if ( version_compare( PHP_VERSION, NSOLML_MIN_PHP_VERSION, '<' ) ) {
			return false;
		}

		if ( ! empty( $wp_version ) && version_compare( $wp_version, NSOLML_MIN_WP_VERSION, '<' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Show admin notices for unmet requirements.
	 *
	 * @return void
	 */
	private static function check_requirements(): void {
		if ( self::requirements_met() ) {
			return;
		}

		add_action(
			'admin_notices',
			static function () {
				global $wp_version;
				printf(
					'<div class="notice notice-error"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: 1: required PHP version, 2: current PHP version, 3: required WP version, 4: current WP version */
							__( 'NSOL Margin Ledger for WooCommerce requires PHP %1$s+ (you have %2$s) and WordPress %3$s+ (you have %4$s).', 'nsol-margin-ledger-for-woocommerce' ),
							NSOLML_MIN_PHP_VERSION,
							PHP_VERSION,
							NSOLML_MIN_WP_VERSION,
							(string) $wp_version
						)
					)
				);
			}
		);
	}
}

<?php
/**
 * Error logging through the WooCommerce logger (WooCommerce › Status › Logs).
 *
 * @package NSOLMarginLedger
 */

namespace NSOL\MarginLedger\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Log
 */
class Log {

	/**
	 * Log an error. Never logs credentials or customer contact details.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function error( string $message ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $message, [ 'source' => 'nsol-margin-ledger' ] );
		}
	}
}

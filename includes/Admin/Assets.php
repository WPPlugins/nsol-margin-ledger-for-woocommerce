<?php
/**
 * NSOL Margin Ledger for WooCommerce - Admin Assets
 *
 * Enqueues CSS and JavaScript assets for admin pages.
 *
 * @package   NSOL\MarginLedger\Admin
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Admin;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 *
 * Manages asset enqueuing for the WordPress admin.
 *
 * @package NSOL\MarginLedger\Admin
 * @since   1.0.0
 */
class Assets {

	/**
	 * Enqueue assets for a specific admin page hook.
	 *
     * @param string $hook Admin page hook suffix.
     * @return void
     */
	public function enqueue( string $hook ): void {
		// Only enqueue on our plugin pages.
		if ( ! $this->is_nsolml_page( $hook ) ) {
			return;
		}

		// Version + file time, so browsers never keep a stale copy after an update.
		$css_ver = NSOLML_VERSION . '.' . (int) filemtime( NSOLML_PLUGIN_DIR . 'assets/css/pages.css' );
		$js_ver  = NSOLML_VERSION . '.' . (int) filemtime( NSOLML_PLUGIN_DIR . 'assets/js/admin.js' );

		wp_enqueue_style( 'nsolml-pages', NSOLML_CSS_URL . '/pages.css', [], $css_ver );
		$accent = sanitize_hex_color( (string) ( \NSOL\MarginLedger\Core\Branding::get_settings()['accent_color'] ?? '' ) );
		if ( $accent ) {
			wp_add_inline_style( 'nsolml-pages', '.nsolml-app{--nsolml-accent:' . $accent . ';}' );
		}

		wp_enqueue_script( 'nsolml-admin', NSOLML_JS_URL . '/admin.js', [], $js_ver, [ 'in_footer' => true, 'strategy' => 'defer' ] );
	}

	/**
	 * Whether the current screen is one of this plugin's pages.
	 *
	 * Uses the screen IDs WordPress returned when the pages were registered.
	 * Those IDs are derived from the (brandable) menu title, so they must
	 * never be hard-coded.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return bool
	 */
	private function is_nsolml_page( string $hook ): bool {
		$hooks = array_filter( nsolml()->container()->get( AdminMenu::class )->get_page_hooks() );
		return in_array( $hook, $hooks, true );
	}
}

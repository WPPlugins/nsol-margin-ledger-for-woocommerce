<?php
/**
 * NSOL Margin Ledger for WooCommerce - Capabilities
 *
 * Defines and registers custom capabilities for fine-grained access control.
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Core;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Capabilities
 *
 * Manages custom WordPress capabilities for the plugin.
 *
 * @package NSOL\MarginLedger\Core
 * @since   1.0.0
 */
class Capabilities {

	/**
	 * Capability definitions: capability => [label, description, default_roles].
	 *
	 * @var array<string, array{label: string, description: string, roles: string[]}>
	 */
	private const CAPABILITIES = [
		'nsolml_view_dashboard'   => [
			'label'        => 'View Dashboard',
			'description'  => 'View the business intelligence dashboard.',
			'roles'        => [ 'administrator', 'shop_manager' ],
		],
		'nsolml_view_reports'     => [
			'label'        => 'View Reports',
			'description'  => 'View and export business reports.',
			'roles'        => [ 'administrator', 'shop_manager' ],
		],
		'nsolml_manage_costs'     => [
			'label'        => 'Manage Product Costs',
			'description'  => 'Add, edit, and manage product costs for profitability calculations.',
			'roles'        => [ 'administrator', 'shop_manager' ],
		],
		'nsolml_manage_expenses'  => [
			'label'        => 'Manage Expenses',
			'description'  => 'Add, edit, and manage business expenses.',
			'roles'        => [ 'administrator' ],
		],
		'nsolml_manage_whatsapp'  => [
			'label'        => 'Manage WhatsApp Integration',
			'description'  => 'Configure WhatsApp Business API settings and reports.',
			'roles'        => [ 'administrator' ],
		],
		'nsolml_manage_settings'  => [
			'label'        => 'Manage Settings',
			'description'  => 'Configure plugin settings and preferences.',
			'roles'        => [ 'administrator' ],
		],
		'nsolml_view_insights'    => [
			'label'        => 'View Business Insights',
			'description'  => 'View rule-based business insights.',
			'roles'        => [ 'administrator', 'shop_manager' ],
		],
		'nsolml_manage_alerts'    => [
			'label'        => 'Manage Alerts',
			'description'  => 'Configure alert thresholds and notification preferences.',
			'roles'        => [ 'administrator', 'shop_manager' ],
		],
	];

	/**
	 * Register all custom capabilities with WordPress roles.
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( self::CAPABILITIES as $cap => $data ) {
			foreach ( $data['roles'] as $role ) {
				$role_obj = get_role( $role );
				if ( $role_obj && ! $role_obj->has_cap( $cap ) ) {
					$role_obj->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Remove capabilities from every role.
	 *
	 * @param string[] $caps Capabilities.
	 * @return void
	 */
	private static function remove_from_all_roles( array $caps ): void {
		foreach ( array_keys( wp_roles()->roles ) as $role ) {
			$role_obj = get_role( $role );
			foreach ( $caps as $cap ) {
				if ( $role_obj && $role_obj->has_cap( $cap ) ) {
					$role_obj->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Unregister capabilities (remove from roles on uninstall).
	 *
     * @return void
     */
	public static function unregister(): void {
		self::remove_from_all_roles( array_keys( self::CAPABILITIES ) );
	}

	/**
	 * Check if the current user has a specific capability.
	 *
	 * @param string $cap Capability name.
	 *
	 * @return bool
	 */
	public static function user_can( string $cap ): bool {
		return current_user_can( $cap );
	}

	/**
	 * Require a capability, otherwise die with an error message.
	 *
	 * @param string $cap Capability name.
	 *
	 * @return void
	 */
	public static function require_cap( string $cap ): void {
		if ( ! current_user_can( $cap ) ) {
			wp_die(
				esc_html__( 'You do not have permission to perform this action.', 'nsol-margin-ledger-for-woocommerce' ),
				esc_html__( 'Permission Denied', 'nsol-margin-ledger-for-woocommerce' ),
				[ 'response' => 403 ]
			);
		}
	}

	/**
	 * Get all registered capability names.
	 *
	 * @return string[]
	 */
	public static function get_all(): array {
		return array_keys( self::CAPABILITIES );
	}
}

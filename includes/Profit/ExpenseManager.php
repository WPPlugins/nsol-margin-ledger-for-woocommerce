<?php
/**
 * NSOL Margin Ledger for WooCommerce - Expense Manager
 *
 * Manages custom business expenses not captured in WooCommerce orders.
 *
 * @package   NSOL\MarginLedger\Profit
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Profit;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class ExpenseManager
 *
 * Handles CRUD operations for business expenses.
 *
 * @package NSOL\MarginLedger\Profit
 * @since   1.0.0
 */
class ExpenseManager {

	/**
	 * Global $wpdb instance.
	 *
     * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * ExpenseManager constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
	}

	/**
	 * Get the expenses table name.
	 *
     * @return string
	 */
	private function get_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsolml_expenses';
	}

	/**
	 * Get the expense categories table name.
	 *
     * @return string
	 */
	private function get_category_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsolml_expense_categories';
	}

	/**
	 * Create a new expense record.
	 *
     * @param float $amount         Expense amount.
     * @param string $category      Expense category slug.
     * @param string $description   Expense description.
     * @param string $expense_date  Date of expense (Y-m-d).
     * @param string $currency      Currency code.
     * @param int|null $order_id    Associated order ID (nullable).
     * @param bool $is_recurring    Whether expense is recurring.
     * @param string|null $recurrence_pattern Recurrence pattern.
     * @param int|null $created_by  User ID who created the expense.
     * @return int|false New expense ID, or false on failure.
	 */
	public function create_expense(
		float $amount,
		string $category,
		string $description = '',
		string $expense_date = '',
		string $currency = 'USD',
		?int $order_id = null,
		bool $is_recurring = false,
		?string $recurrence_pattern = null,
		?int $created_by = null
	) {
		$table = $this->get_table();

		if ( empty( $expense_date ) ) {
			$expense_date = wp_date( 'Y-m-d' );
		}

		$now = current_time( 'mysql' );

		$id = $this->db->insert(
			$table,
			[
				'amount'             => $amount,
				'currency'           => $currency,
				'category'           => $category,
				'description'        => $description,
				'expense_date'       => $expense_date,
				'order_id'           => $order_id,
				'is_recurring'       => $is_recurring ? 1 : 0,
				'recurrence_pattern' => $recurrence_pattern,
				'created_at'         => $now,
				'created_by'         => $created_by,
			],
			[ '%f', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%d' ]
		);

		if ( $id !== false ) {
			do_action( 'nsolml_expense_created', (int) $id, $amount, $category, $expense_date );
		}

		return $id !== false ? (int) $id : false;
	}

	/**
	 * Delete an expense record.
	 *
     * @param int $expense_id Expense ID.
     * @return bool
	 */
	public function delete_expense( int $expense_id ): bool {
		$table = $this->get_table();

		$result = $this->db->delete(
			$table,
			[ 'id' => $expense_id ],
			[ '%d' ]
		);

		if ( $result !== false ) {
			do_action( 'nsolml_expense_deleted', $expense_id );
		}

		return $result !== false;
	}

}

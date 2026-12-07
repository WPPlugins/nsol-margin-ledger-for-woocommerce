<?php
/**
 * NSOL Margin Ledger for WooCommerce - Notification Log
 *
 * Logs all notification delivery attempts and statuses.
 *
 * @package   NSOL\MarginLedger\Notifications
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Notifications;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class NotificationLog
 *
 * Logs notification delivery attempts across all channels.
 *
 * @package NSOL\MarginLedger\Notifications
 * @since   1.0.0
 */
class NotificationLog {

	/**
	 * Global $wpdb instance.
	 *
     * @var \wpdb
	 */
	private \wpdb $db;

	/**
	 * NotificationLog constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
	}

	/**
	 * Get the notification logs table name.
	 *
     * @return string
	 */
	private function get_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'nsolml_notification_logs';
	}

	/**
	 * Log a notification delivery attempt.
	 *
     * @param string $channel        Channel (dashboard, email, whatsapp).
     * @param string $recipient      Recipient (phone/email, may be hashed).
     * @param string $type           Notification type.
     * @param string $subject        Subject/title.
     * @param string $message        Message body.
     * @param string $status         Status (pending, sent, delivered, failed, rate_limited).
     * @param string|null $provider_message_id External provider message ID.
     * @param string|null $error_code Error code if failed.
     * @param string|null $error_message Error message if failed.
     * @return int|false New log ID, or false on failure.
	 */
	public function log(
		string $channel,
		string $recipient,
		string $type,
		string $subject,
		string $message,
		string $status = 'pending',
		?string $provider_message_id = null,
		?string $error_code = null,
		?string $error_message = null
	) {
		$table = $this->get_table();
		$now = current_time( 'mysql' );

		$id = $this->db->insert(
			$table,
			[
				'channel'             => $channel,
				'recipient'           => $recipient,
				'type'                => $type,
				'subject'             => $subject,
				'message'             => $message,
				'status'              => $status,
				'provider_message_id' => $provider_message_id,
				'error_code'          => $error_code,
				'error_message'       => $error_message,
				'created_at'          => $now,
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		return $id !== false ? (int) $id : false;
	}

}

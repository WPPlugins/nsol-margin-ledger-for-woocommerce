<?php
/**
 * Symmetric encryption for stored credentials (e.g. WhatsApp access tokens).
 *
 * AES-256-GCM via OpenSSL. The key comes from the NSOLML_ENCRYPTION_KEY constant
 * when defined in wp-config.php, otherwise it is derived from the site's
 * AUTH salt. Changing that salt/constant makes stored secrets unreadable, and
 * they must then be re-entered.
 *
 * @package NSOL\MarginLedger\Security
 */

namespace NSOL\MarginLedger\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Encryption
 */
class Encryption {

	const CIPHER = 'aes-256-gcm';
	const PREFIX = 'nsolml1:';

	/**
	 * Whether encryption is available on this server.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true );
	}

	/**
	 * Encrypt a plaintext string.
	 *
	 * @param string $plaintext Plaintext.
	 * @return string Encoded ciphertext ('' for empty input).
	 * @throws \RuntimeException When OpenSSL is unavailable or encryption fails.
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}
		if ( ! self::is_available() ) {
			throw new \RuntimeException( 'OpenSSL AES-256-GCM is not available; refusing to store a secret in plain text.' );
		}

		$iv         = random_bytes( 12 );
		$tag        = '';
		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );

		if ( false === $ciphertext ) {
			throw new \RuntimeException( 'Encryption failed.' );
		}

		return self::PREFIX . base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * Decrypt a value produced by encrypt().
	 *
	 * @param string $encoded Encoded ciphertext.
	 * @return string Plaintext, or '' when the value cannot be decrypted.
	 */
	public static function decrypt( string $encoded ): string {
		if ( '' === $encoded || ! str_starts_with( $encoded, self::PREFIX ) || ! self::is_available() ) {
			return '';
		}

		$raw = base64_decode( substr( $encoded, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}

		$iv         = substr( $raw, 0, 12 );
		$tag        = substr( $raw, 12, 16 );
		$ciphertext = substr( $raw, 28 );
		$plaintext  = openssl_decrypt( $ciphertext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );

		return false === $plaintext ? '' : $plaintext;
	}

	/**
	 * 32-byte key.
	 *
	 * @return string
	 */
	private static function key(): string {
		$material = defined( 'NSOLML_ENCRYPTION_KEY' ) && NSOLML_ENCRYPTION_KEY ? (string) NSOLML_ENCRYPTION_KEY : wp_salt( 'auth' );
		return hash( 'sha256', 'nsolml-credentials|' . $material, true );
	}
}

<?php
/**
 * Secret encryption.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts secrets kept in the database, using a key derived from wp-config.php.
 *
 * A database leak alone does not expose them. Changing the WordPress salts makes
 * stored secrets unreadable, so they must be entered again.
 */
final class Vault {

	/**
	 * Encrypt a value.
	 *
	 * @param string $plain Secret.
	 */
	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return sodium_bin2base64( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ), SODIUM_BASE64_VARIANT_ORIGINAL );
	}

	/**
	 * Decrypt a value, or return an empty string if it cannot be read.
	 *
	 * @param string $sealed Encrypted value.
	 */
	public static function decrypt( string $sealed ): string {
		try {
			$raw = sodium_base642bin( $sealed, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException ) {
			return '';
		}
		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);
		return false === $plain ? '' : $plain;
	}

	/**
	 * Derive the key.
	 */
	private static function key(): string {
		return sodium_crypto_generichash( 'nocturne-vault' . wp_salt( 'secure_auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}

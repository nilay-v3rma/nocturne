<?php
/**
 * Rate limiting.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Support\Db;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Counters must be atomic and uncached.

/**
 * Counts attempts in fixed windows. Identifiers are stored only as keyed hashes.
 */
final class RateLimiter {

	/**
	 * Record an attempt and report whether it is within the limit.
	 *
	 * @param string $action     What is being limited.
	 * @param string $identifier IP address, email or username.
	 * @param int    $limit      Attempts allowed per window.
	 * @param int    $window     Window in seconds.
	 */
	public static function allow( string $action, string $identifier, int $limit, int $window ): bool {
		global $wpdb;
		// "hits" is listed first because MariaDB applies assignments in order.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (bucket, hits, expires_at) VALUES (%s, 1, %s)
				ON DUPLICATE KEY UPDATE hits = IF(expires_at <= %s, 1, hits + 1), expires_at = IF(expires_at <= %s, VALUES(expires_at), expires_at)',
				Db::rate_limits(),
				self::bucket( $action, $identifier ),
				Db::now( $window ),
				Db::now(),
				Db::now()
			)
		);
		return self::hits( $action, $identifier ) <= $limit;
	}

	/**
	 * Attempts recorded in the current window.
	 *
	 * @param string $action     What is being limited.
	 * @param string $identifier IP address, email or username.
	 */
	public static function hits( string $action, string $identifier ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT hits FROM %i WHERE bucket = %s AND expires_at > %s', Db::rate_limits(), self::bucket( $action, $identifier ), Db::now() )
		);
	}

	/**
	 * Forget attempts.
	 *
	 * @param string $action     What is being limited.
	 * @param string $identifier IP address, email or username.
	 */
	public static function clear( string $action, string $identifier ): void {
		global $wpdb;
		$wpdb->delete( Db::rate_limits(), array( 'bucket' => self::bucket( $action, $identifier ) ) );
	}

	/**
	 * Delete expired counters.
	 */
	public static function prune(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at <= %s', Db::rate_limits(), Db::now() ) );
	}

	/**
	 * Hashed key for a counter.
	 *
	 * @param string $action     What is being limited.
	 * @param string $identifier IP address, email or username.
	 */
	private static function bucket( string $action, string $identifier ): string {
		return hash_hmac( 'sha256', $action . '|' . strtolower( $identifier ), wp_salt( 'nonce' ) );
	}

	/**
	 * The visitor's address.
	 *
	 * Forwarded headers are ignored because visitors can forge them. Behind a proxy,
	 * the web server must set REMOTE_ADDR (Apache mod_remoteip, nginx realip).
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPressVIPMinimum.Variables -- Set by the web server; only used on uncached requests.
		if ( str_contains( $ip, ':' ) ) {
			// One household gets a whole /64, so count that as one visitor.
			$packed = inet_pton( $ip );
			$ip     = false === $packed ? $ip : (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );
		}
		return $ip;
	}
}

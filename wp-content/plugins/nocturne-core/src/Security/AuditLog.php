<?php
/**
 * Audit log.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Support\Db;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Log rows are written once and never cached.

/**
 * Records security events. Never pass names, emails or secrets in the detail.
 */
final class AuditLog {

	/**
	 * Record an event.
	 *
	 * @param string   $event   Short event name.
	 * @param string   $detail  Extra detail, without personal data.
	 * @param int|null $user_id User responsible; defaults to the current user.
	 */
	public static function record( string $event, string $detail = '', ?int $user_id = null ): void {
		global $wpdb;
		$ip = RateLimiter::client_ip();
		$wpdb->insert(
			Db::audit_log(),
			array(
				'created_at' => Db::now(),
				'event'      => substr( $event, 0, 40 ),
				'user_id'    => $user_id ?? get_current_user_id(),
				'detail'     => mb_substr( $detail, 0, 255 ),
				// Enough to group events from one source without storing the address.
				'ip_hash'    => '' === $ip ? '' : substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 16 ),
			)
		);
	}

	/**
	 * Latest events.
	 *
	 * @param int $limit How many.
	 * @return list<object>
	 */
	public static function latest( int $limit = 50 ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Db::audit_log(), $limit ) );
	}

	/**
	 * Delete old events.
	 *
	 * @param int $days Age in days.
	 */
	public static function prune( int $days ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Db::audit_log(), Db::now( -$days * DAY_IN_SECONDS ) ) );
	}
}

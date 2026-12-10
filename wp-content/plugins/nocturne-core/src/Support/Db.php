<?php
/**
 * Custom tables.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Names and creates the plugin's tables. All times are stored in UTC.
 */
final class Db {

	/**
	 * Registrations table name.
	 */
	public static function registrations(): string {
		return $GLOBALS['wpdb']->prefix . 'nocturne_registrations';
	}

	/**
	 * CRM outbox table name.
	 */
	public static function outbox(): string {
		return $GLOBALS['wpdb']->prefix . 'nocturne_outbox';
	}

	/**
	 * Rate limit table name.
	 */
	public static function rate_limits(): string {
		return $GLOBALS['wpdb']->prefix . 'nocturne_rate_limits';
	}

	/**
	 * Audit log table name.
	 */
	public static function audit_log(): string {
		return $GLOBALS['wpdb']->prefix . 'nocturne_audit_log';
	}

	/**
	 * Current UTC time, plus an offset, in database format.
	 *
	 * @param int $offset Seconds to add.
	 */
	public static function now( int $offset = 0 ): string {
		return gmdate( 'Y-m-d H:i:s', time() + $offset );
	}

	/**
	 * Create or update the tables.
	 */
	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset       = $GLOBALS['wpdb']->get_charset_collate();
		$registrations = self::registrations();
		$outbox        = self::outbox();
		$limits        = self::rate_limits();
		$audit         = self::audit_log();

		dbDelta(
			array(
				"CREATE TABLE {$registrations} (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					kind varchar(12) NOT NULL,
					screening_id bigint(20) unsigned NOT NULL DEFAULT 0,
					name varchar(120) NOT NULL DEFAULT '',
					email varchar(190) NOT NULL,
					phone varchar(24) NOT NULL DEFAULT '',
					seats tinyint(3) unsigned NOT NULL DEFAULT 0,
					utm varchar(1000) NOT NULL DEFAULT '',
					consent_at datetime NOT NULL,
					policy_version varchar(20) NOT NULL,
					dedupe_key char(64) NOT NULL,
					created_at datetime NOT NULL,
					PRIMARY KEY  (id),
					UNIQUE KEY dedupe_key (dedupe_key),
					KEY screening_id (screening_id),
					KEY email (email),
					KEY created_at (created_at)
				) ENGINE=InnoDB {$charset};",
				"CREATE TABLE {$outbox} (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					registration_id bigint(20) unsigned NOT NULL,
					idempotency_key char(36) NOT NULL,
					status varchar(10) NOT NULL DEFAULT 'pending',
					attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
					next_attempt_at datetime NOT NULL,
					claim char(36) NOT NULL DEFAULT '',
					last_error varchar(255) NOT NULL DEFAULT '',
					sent_at datetime DEFAULT NULL,
					PRIMARY KEY  (id),
					UNIQUE KEY registration_id (registration_id),
					KEY due (status,next_attempt_at)
				) ENGINE=InnoDB {$charset};",
				"CREATE TABLE {$limits} (
					bucket char(64) NOT NULL,
					hits int(10) unsigned NOT NULL,
					expires_at datetime NOT NULL,
					PRIMARY KEY  (bucket),
					KEY expires_at (expires_at)
				) ENGINE=InnoDB {$charset};",
				"CREATE TABLE {$audit} (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					created_at datetime NOT NULL,
					event varchar(40) NOT NULL,
					user_id bigint(20) unsigned NOT NULL DEFAULT 0,
					detail varchar(255) NOT NULL DEFAULT '',
					ip_hash char(16) NOT NULL DEFAULT '',
					PRIMARY KEY  (id),
					KEY created_at (created_at),
					KEY event (event)
				) ENGINE=InnoDB {$charset};",
			)
		);
	}
}

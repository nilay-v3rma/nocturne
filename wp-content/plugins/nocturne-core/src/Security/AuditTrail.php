<?php
/**
 * Audit trail.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Records WordPress security events in the audit log. Features record their own events.
 */
final class AuditTrail implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'wp_login', static fn( $login, $user = null ) => AuditLog::record( 'password_accepted', '', $user instanceof \WP_User ? $user->ID : 0 ), 10, 2 );
		add_action( 'two_factor_user_authenticated', static fn( $user ) => AuditLog::record( 'signed_in_two_factor', '', (int) $user->ID ) );
		add_action( 'wp_logout', static fn( $user_id ) => AuditLog::record( 'signed_out', '', (int) $user_id ) );
		add_action( 'after_password_reset', static fn( $user ) => AuditLog::record( 'password_reset', "account {$user->ID}", (int) $user->ID ) );
		add_action( 'user_register', static fn( $id ) => AuditLog::record( 'user_created', "account {$id}" ) );
		add_action( 'deleted_user', static fn( $id ) => AuditLog::record( 'user_deleted', "account {$id}" ) );
		add_action( 'set_user_role', static fn( $id, $role ) => AuditLog::record( 'role_changed', "account {$id} to {$role}" ), 10, 2 );
		add_action( 'add_user_role', static fn( $id, $role ) => AuditLog::record( 'role_added', "account {$id}: {$role}" ), 10, 2 );
		add_action( 'remove_user_role', static fn( $id, $role ) => AuditLog::record( 'role_removed', "account {$id}: {$role}" ), 10, 2 );
		add_action( 'activated_plugin', static fn( $plugin ) => AuditLog::record( 'plugin_activated', (string) $plugin ) );
		add_action( 'deactivated_plugin', static fn( $plugin ) => AuditLog::record( 'plugin_deactivated', (string) $plugin ) );
		add_action( 'switch_theme', static fn( $name ) => AuditLog::record( 'theme_switched', (string) $name ) );
		add_action( 'upgrader_process_complete', array( $this, 'software_changed' ), 10, 2 );
		// User meta also records changes to two-factor settings.
		add_action( 'updated_user_meta', array( $this, 'two_factor_changed' ), 10, 3 );
		add_action( 'deleted_user_meta', array( $this, 'two_factor_changed' ), 10, 3 );
		add_action( 'added_user_meta', array( $this, 'two_factor_changed' ), 10, 3 );
	}

	/**
	 * Record an install or update.
	 *
	 * @param mixed $upgrader Upgrader.
	 * @param mixed $info     What changed.
	 */
	public function software_changed( $upgrader, $info ): void {
		if ( is_array( $info ) ) {
			AuditLog::record( 'software_changed', sprintf( '%s %s', $info['action'] ?? '', $info['type'] ?? '' ) );
		}
	}

	/**
	 * Record a change to someone's login methods.
	 *
	 * @param mixed $meta_id Row ID.
	 * @param mixed $user_id User ID.
	 * @param mixed $key     Meta key.
	 */
	public function two_factor_changed( $meta_id, $user_id, $key ): void {
		if ( '_two_factor_enabled_providers' === $key ) {
			AuditLog::record( 'two_factor_changed', "account {$user_id}" );
		}
	}
}

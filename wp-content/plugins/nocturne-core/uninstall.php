<?php
/**
 * Clean-up when the plugin is deleted.
 *
 * Content and registrations are kept, in case this was a mistake. To delete the
 * registrations too, define NOCTURNE_DELETE_DATA as true in wp-config.php first.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

remove_role( 'festival_editor' );
delete_option( 'nocturne_version' );
foreach ( array( 'nocturne_dispatch', 'nocturne_cleanup', 'nocturne_send_confirmation' ) as $nocturne_hook ) {
	wp_unschedule_hook( $nocturne_hook );
}

if ( defined( 'NOCTURNE_DELETE_DATA' ) && true === NOCTURNE_DELETE_DATA ) {
	delete_option( 'nocturne_crm' );
	foreach ( array( 'registrations', 'outbox', 'rate_limits', 'audit_log' ) as $nocturne_table ) {
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DROP TABLE IF EXISTS %i', $GLOBALS['wpdb']->prefix . 'nocturne_' . $nocturne_table ) ); // phpcs:ignore WordPress.DB, WordPressVIPMinimum.Functions -- Removing our own tables.
	}
}

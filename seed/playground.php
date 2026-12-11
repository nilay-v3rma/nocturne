<?php
/**
 * Playground demo only. Sets up two-factor login for the demo administrator
 * with a published backup code, so reviewers can sign in.
 *
 * Each Playground site exists only in one visitor's browser, so this code
 * protects nothing. Never run this on a real site.
 *
 * @package Nocturne
 */

defined( 'WP_CLI' ) || exit;

if ( ! class_exists( 'Two_Factor_Core' ) || ! class_exists( 'Two_Factor_Totp' ) || ! class_exists( 'Two_Factor_Backup_Codes' ) ) {
	WP_CLI::error( 'The Two Factor plugin is not active.' );
}

$nocturne_user = get_user_by( 'login', 'admin' );
if ( ! $nocturne_user ) {
	WP_CLI::error( 'No demo administrator.' );
}

// Public demo values, also shown in the README. Two Factor needs a main method,
// so an authenticator key is set too. Each backup code works once, so the same
// code is stored ten times, and it is the method the login page asks for.
Two_Factor_Totp::get_instance()->set_user_totp_key( $nocturne_user->ID, 'NOCTURNEPLAYGROUNDDEMOKEYABCDEFG' );
// Hashed separately, because using a code deletes every identical hash.
update_user_meta( $nocturne_user->ID, Two_Factor_Backup_Codes::BACKUP_CODES_META_KEY, array_map( static fn(): string => wp_hash_password( '12345678' ), range( 1, 10 ) ) );
Two_Factor_Core::enable_provider_for_user( $nocturne_user->ID, 'Two_Factor_Totp' );
Two_Factor_Core::enable_provider_for_user( $nocturne_user->ID, 'Two_Factor_Backup_Codes' );
update_user_meta( $nocturne_user->ID, Two_Factor_Core::PROVIDER_USER_META_KEY, 'Two_Factor_Backup_Codes' );

WP_CLI::success( 'Demo two-factor login is set up.' );

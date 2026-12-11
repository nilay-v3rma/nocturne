<?php
/**
 * Plugin Name: Nocturne Playground fixes
 * Description: Playground demo only. Never install on a real site.
 *
 * Playground stores WordPress in SQLite, whose stand-in for MySQL's GET_LOCK
 * returns the text '1=1' rather than 1, so seat reservations would always
 * fail. A Playground site has one visitor, so a lock that always succeeds is
 * safe here.
 *
 * @package Nocturne
 */

defined( 'ABSPATH' ) || exit;

// Playground signs visitors in automatically, which stops at the two-factor
// screen. Visitors start on the home page and sign in themselves instead.
add_action( 'init', static fn() => remove_action( 'init', 'playground_auto_login', 1 ), 0 );

add_action(
	'muplugins_loaded',
	static function (): void {
		global $wpdb;
		$driver = $wpdb->dbh ?? null;
		if ( ! is_object( $driver ) || ! method_exists( $driver, 'get_connection' ) ) {
			return;
		}
		$pdo = $driver->get_connection()->get_pdo();
		if ( $pdo instanceof \Pdo\Sqlite ) {
			$pdo->createFunction( 'get_lock', static fn(): int => 1, 2 );
			$pdo->createFunction( 'release_lock', static fn(): int => 1, 1 );
		} elseif ( method_exists( $pdo, 'sqliteCreateFunction' ) ) {
			$pdo->sqliteCreateFunction( 'get_lock', static fn(): int => 1, 2 );
			$pdo->sqliteCreateFunction( 'release_lock', static fn(): int => 1, 1 );
		}
	}
);

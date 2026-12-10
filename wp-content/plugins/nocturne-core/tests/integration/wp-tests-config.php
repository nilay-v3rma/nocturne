<?php
/**
 * Settings for the throwaway test database.
 *
 * @package Nocturne\Core
 */

define( 'ABSPATH', '/var/www/html/' );
define( 'DB_NAME', 'tests' );
define( 'DB_USER', 'tests' );
define( 'DB_PASSWORD', 'tests' );
define( 'DB_HOST', 'testdb' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WP_DEBUG', true );
$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Required by the test suite.

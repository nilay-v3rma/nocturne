<?php
/**
 * Integration test bootstrap.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

$nocturne_root = dirname( __DIR__, 5 );
require_once $nocturne_root . '/vendor/autoload.php';
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $nocturne_root . '/vendor/yoast/phpunit-polyfills' );
$nocturne_tests = getenv( 'WP_PHPUNIT__DIR' );

require_once $nocturne_tests . '/includes/functions.php';
tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__, 2 ) . '/nocturne-core.php';
	}
);
require $nocturne_tests . '/includes/bootstrap.php';
require __DIR__ . '/TestCase.php';

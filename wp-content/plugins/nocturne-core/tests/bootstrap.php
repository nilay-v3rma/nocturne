<?php
/**
 * Unit test bootstrap. WordPress itself is not loaded.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );

require_once dirname( __DIR__, 4 ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/src/Autoloader.php';

Nocturne\Core\Autoloader::register();
require_once __DIR__ . '/wp-error-stub.php';

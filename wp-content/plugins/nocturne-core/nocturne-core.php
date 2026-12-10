<?php
/**
 * Plugin Name:       Nocturne Core
 * Description:       Content types, registrations, CRM integration and security for the Nocturne festival site.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      8.2
 * Requires Plugins:  two-factor
 * License:           GPL-2.0-or-later
 * Text Domain:       nocturne-core
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'NOCTURNE_VERSION', '1.0.0' );
define( 'NOCTURNE_FILE', __FILE__ );

require_once __DIR__ . '/src/Autoloader.php';

Nocturne\Core\Autoloader::register();

add_action( 'plugins_loaded', array( Nocturne\Core\Plugin::class, 'boot' ) );

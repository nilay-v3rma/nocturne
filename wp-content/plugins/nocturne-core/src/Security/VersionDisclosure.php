<?php
/**
 * Version disclosure control.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Stops WordPress advertising its version in pages and feeds.
 */
final class VersionDisclosure implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
}

<?php
/**
 * Install and update steps.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core;

use Nocturne\Core\Security\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Runs setup once per plugin version. Works for uploads and Git deploys alike.
 */
final class Upgrade implements Module {

	private const OPTION = 'nocturne_version';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'maybe_run' ), 99 );
	}

	/**
	 * Run setup if the stored version differs from the code.
	 */
	public function maybe_run(): void {
		if ( get_option( self::OPTION ) === NOCTURNE_VERSION ) {
			return;
		}
		Roles::sync();
		// WordPress rebuilds its URL rules when this option is missing.
		delete_option( 'rewrite_rules' );
		update_option( self::OPTION, NOCTURNE_VERSION, true );
	}
}

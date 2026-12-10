<?php
/**
 * Admin menu.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Admin;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Hides menus this site does not use. This is tidying, not access control.
 */
final class Menu implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'tidy' ), 999 );
		add_action( 'admin_bar_menu', array( $this, 'tidy_bar' ), 999 );
	}

	/**
	 * Remove Posts (replaced by Dispatches) and Comments.
	 */
	public function tidy(): void {
		remove_menu_page( 'edit.php' );
		remove_menu_page( 'edit-comments.php' );
		if ( ! current_user_can( 'manage_options' ) ) {
			remove_menu_page( 'tools.php' );
		}
	}

	/**
	 * Remove the same items from the toolbar.
	 *
	 * @param \WP_Admin_Bar $bar Toolbar.
	 */
	public function tidy_bar( \WP_Admin_Bar $bar ): void {
		$bar->remove_node( 'new-post' );
		$bar->remove_node( 'comments' );
	}
}

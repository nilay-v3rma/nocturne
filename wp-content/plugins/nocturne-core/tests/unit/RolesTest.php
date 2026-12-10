<?php
/**
 * Role tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Nocturne\Core\Security\Roles;
use PHPUnit\Framework\TestCase;

final class RolesTest extends TestCase {

	public function test_editor_has_no_dangerous_capability(): void {
		$dangerous = array( 'unfiltered_html', 'manage_options', 'edit_theme_options', 'install_plugins', 'activate_plugins', 'edit_users', 'list_users', 'promote_users', 'edit_files', 'import', 'export' );

		$this->assertSame( array(), array_intersect( $dangerous, array_merge( Roles::content_caps(), Roles::editor_caps() ) ) );
	}
}

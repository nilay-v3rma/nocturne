<?php
/**
 * Roles and capabilities.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Content\ContentTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Defines the least-privilege festival editor role.
 */
final class Roles {

	public const EDITOR            = 'festival_editor';
	public const VIEW_REGISTRATION = 'nocturne_view_registrations';

	/**
	 * Create or update roles. Runs on install and after each plugin update.
	 */
	public static function sync(): void {
		// Recreate the role so capabilities dropped from the code are also revoked.
		remove_role( self::EDITOR );
		add_role( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.custom_role_add_role -- VIP-only helper is unavailable here.
			self::EDITOR,
			__( 'Festival Editor', 'nocturne-core' ),
			array_fill_keys( array_merge( self::content_caps(), self::editor_caps() ), true )
		);

		$admin = get_role( 'administrator' );
		foreach ( $admin ? self::content_caps() : array() as $cap ) {
			$admin->add_cap( $cap );
		}
	}

	/**
	 * Capabilities over festival content, shared by editors and administrators.
	 *
	 * @return list<string>
	 */
	public static function content_caps(): array {
		$caps    = array( ContentTypes::TERMS_CAP, self::VIEW_REGISTRATION );
		$actions = array( 'edit', 'edit_others', 'edit_private', 'edit_published', 'publish', 'read_private', 'delete', 'delete_others', 'delete_private', 'delete_published' );
		foreach ( ContentTypes::TYPES as $type ) {
			foreach ( $actions as $action ) {
				$caps[] = "{$action}_{$type}s";
			}
		}
		return $caps;
	}

	/**
	 * Core capabilities an editor needs. No unfiltered_html, settings, users, plugins or themes.
	 *
	 * @return list<string>
	 */
	public static function editor_caps(): array {
		return array(
			'read',
			'upload_files',
			'edit_pages',
			'edit_others_pages',
			'edit_published_pages',
			'publish_pages',
			// WordPress checks these before allowing edits to image alt text.
			'edit_posts',
			'edit_others_posts',
			'edit_published_posts',
		);
	}
}

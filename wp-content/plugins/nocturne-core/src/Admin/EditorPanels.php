<?php
/**
 * Editor panels.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Admin;

use Nocturne\Core\Content\ContentTypes;
use Nocturne\Core\Content\Fields;
use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the "details" panel to the block editor sidebar.
 */
final class EditorPanels implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Load the panel script on festival content only.
	 */
	public function enqueue(): void {
		$type = get_current_screen()->post_type ?? '';
		if ( ! in_array( $type, ContentTypes::TYPES, true ) ) {
			return;
		}

		wp_enqueue_script(
			'nocturne-editor',
			plugins_url( 'assets/editor.js', NOCTURNE_FILE ),
			array( 'wp-plugins', 'wp-editor', 'wp-core-data', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n', 'wp-html-entities' ),
			NOCTURNE_VERSION,
			true
		);
		wp_set_script_translations( 'nocturne-editor', 'nocturne-core' );
		wp_add_inline_script(
			'nocturne-editor',
			'window.nocturneFields = ' . wp_json_encode( Fields::definitions()[ $type ], JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}
}

<?php
/**
 * Theme setup. Presentation only; logic lives in the nocturne-core plugin.
 *
 * @package Nocturne\Theme
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function (): void {
		add_editor_style( 'style.css' );
	}
);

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
		add_editor_style( 'assets/css/theme.css' );
		// Use our own patterns only, so the inserter stays on brand.
		remove_theme_support( 'core-block-patterns' );
	}
);

add_action(
	'init',
	static function (): void {
		register_block_pattern_category( 'nocturne', array( 'label' => __( 'Nocturne', 'nocturne-theme' ) ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'nocturne-theme', get_theme_file_uri( 'assets/css/theme.css' ), array(), wp_get_theme()->get( 'Version' ) );
		// Small enough to inline, which saves a render-blocking request.
		wp_style_add_data( 'nocturne-theme', 'path', get_theme_file_path( 'assets/css/theme.css' ) );
	}
);

add_action(
	'wp_head',
	static function (): void {
		foreach ( array( 'bodoni-moda', 'instrument-sans' ) as $font ) {
			printf(
				'<link rel="preload" as="font" type="font/woff2" href="%s" crossorigin>' . "\n",
				esc_url( get_theme_file_uri( "assets/fonts/{$font}-latin-wght-normal.woff2" ) )
			);
		}
	},
	1
);

add_filter(
	'nocturne_default_share_image',
	static fn(): array => array(
		'url' => get_theme_file_uri( 'assets/images/share.webp' ),
		'alt' => __( 'A lighthouse at night, its beam crossing the sea like a projector', 'nocturne-theme' ),
	)
);

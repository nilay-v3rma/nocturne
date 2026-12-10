<?php
/**
 * Class autoloader.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Loads Nocturne\Core classes from src/, so production needs no Composer.
 */
final class Autoloader {

	private const PREFIX = 'Nocturne\\Core\\';

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register(
			static function ( string $class_name ): void {
				$path = self::path_for( $class_name );
				if ( null !== $path && is_file( $path ) ) {
					require_once $path; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- Validated by path_for().
				}
			}
		);
	}

	/**
	 * Map a class name to its file, or null when the class is not ours.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function path_for( string $class_name ): ?string {
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return null;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );
		if ( 1 !== preg_match( '/\A\w+(?:\\\\\w+)*\z/', $relative ) ) {
			return null;
		}

		return __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
	}
}

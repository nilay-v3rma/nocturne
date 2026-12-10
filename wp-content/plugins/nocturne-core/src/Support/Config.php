<?php
/**
 * Deployment configuration.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Reads settings that belong to the server rather than the database.
 */
final class Config {

	/**
	 * A wp-config.php constant, then an environment variable, then an empty string.
	 *
	 * @param string $name Name, such as NOCTURNE_CRM_SECRET.
	 */
	public static function get( string $name ): string {
		if ( defined( $name ) ) {
			return (string) constant( $name );
		}
		$value = getenv( $name );
		return false === $value ? '' : $value;
	}
}

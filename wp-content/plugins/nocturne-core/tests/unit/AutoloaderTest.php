<?php
/**
 * Autoloader tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Nocturne\Core\Autoloader;
use PHPUnit\Framework\TestCase;

final class AutoloaderTest extends TestCase {

	public function test_maps_nested_class_to_file(): void {
		$this->assertStringEndsWith(
			'/src/Security/VersionDisclosure.php',
			(string) Autoloader::path_for( 'Nocturne\Core\Security\VersionDisclosure' )
		);
	}

	/**
	 * Names that must never map to a file.
	 *
	 * @dataProvider rejected_names
	 */
	public function test_rejects_foreign_and_unsafe_names( string $name ): void {
		$this->assertNull( Autoloader::path_for( $name ) );
	}

	public static function rejected_names(): array {
		return array(
			'other namespace' => array( 'Other\Thing' ),
			'traversal'       => array( 'Nocturne\Core\../../wp-config' ),
			'null byte'       => array( "Nocturne\Core\Plugin\0" ),
			'empty'           => array( 'Nocturne\Core\\' ),
		);
	}
}

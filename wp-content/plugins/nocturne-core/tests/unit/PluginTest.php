<?php
/**
 * Plugin bootstrap tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Nocturne\Core\Plugin;
use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_boot_registers_modules(): void {
		Actions\expectRemoved( 'wp_head' )->once()->with( 'wp_generator' );
		Monkey\Functions\when( 'get_option' )->justReturn( '' );

		Plugin::boot();

		$this->assertNotFalse( has_filter( 'the_generator', '__return_empty_string' ) );
	}
}

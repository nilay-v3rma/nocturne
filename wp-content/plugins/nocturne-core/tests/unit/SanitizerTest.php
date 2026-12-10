<?php
/**
 * Field sanitising tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Nocturne\Core\Content\Sanitizer;
use PHPUnit\Framework\TestCase;

final class SanitizerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'esc_url_raw' )->alias(
			static fn( string $url ): string => str_starts_with( strtolower( $url ), 'https:' ) ? $url : ''
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Trailer links and whether they are accepted.
	 *
	 * @dataProvider trailers
	 */
	public function test_trailer_allow_list( string $url, bool $accepted ): void {
		$this->assertSame( $accepted ? $url : '', Sanitizer::trailer( $url ) );
	}

	public static function trailers(): array {
		return array(
			'youtube'          => array( 'https://www.youtube.com/watch?v=abc', true ),
			'vimeo'            => array( 'https://vimeo.com/123', true ),
			'upper-case host'  => array( 'https://VIMEO.com/123', true ),
			'plain http'       => array( 'http://vimeo.com/123', false ),
			'script'           => array( 'javascript:alert(1)', false ),
			'lookalike suffix' => array( 'https://vimeo.com.evil.test/1', false ),
			'lookalike prefix' => array( 'https://evilvimeo.com/1', false ),
			'userinfo trick'   => array( 'https://vimeo.com@evil.test/1', false ),
			'credentials'      => array( 'https://user@vimeo.com/1', false ),
			'empty'            => array( '', false ),
		);
	}

	/**
	 * Dates and their cleaned form.
	 *
	 * @dataProvider dates
	 */
	public function test_datetime( string $input, string $expected ): void {
		$this->assertSame( $expected, Sanitizer::datetime( $input ) );
	}

	public static function dates(): array {
		return array(
			'valid'        => array( '2027-02-08T19:30', '2027-02-08T19:30' ),
			'with seconds' => array( '2027-02-08T19:30:00', '2027-02-08T19:30' ),
			'impossible'   => array( '2027-02-31T19:30', '' ),
			'bad hour'     => array( '2027-02-08T25:00', '' ),
			'words'        => array( 'tomorrow', '' ),
			'markup'       => array( '<script>', '' ),
		);
	}

	public function test_number_is_clamped_and_rejects_text(): void {
		$field = array(
			'type' => 'number',
			'max'  => 600,
		);
		$this->assertSame( 90, Sanitizer::clean( '90', $field ) );
		$this->assertSame( 600, Sanitizer::clean( 99999, $field ) );
		$this->assertSame( 0, Sanitizer::clean( -5, $field ) );
		$this->assertSame( 0, Sanitizer::clean( '90; DROP TABLE', $field ) );
		$this->assertSame( 0, Sanitizer::clean( array( 1 ), $field ) );
	}

	public function test_select_falls_back_to_default(): void {
		$field = array(
			'type'    => 'select',
			'options' => array(
				'jury'  => 'Jury',
				'guest' => 'Guest',
			),
			'default' => 'jury',
		);
		$this->assertSame( 'guest', Sanitizer::clean( 'guest', $field ) );
		$this->assertSame( 'jury', Sanitizer::clean( 'admin', $field ) );
	}
}

<?php
/**
 * Trailer embed tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Content\Trailer;
use PHPUnit\Framework\TestCase;

final class TrailerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'esc_url_raw' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Links and their embed addresses.
	 *
	 * @dataProvider links
	 */
	public function test_embed_url( string $url, string $expected ): void {
		$this->assertSame( $expected, Trailer::embed_url( $url ) );
	}

	public static function links(): array {
		$youtube = 'https://www.youtube-nocookie.com/embed/abcdefghijk';
		return array(
			'watch'         => array( 'https://www.youtube.com/watch?v=abcdefghijk', $youtube ),
			'watch, extras' => array( 'https://www.youtube.com/watch?list=x&v=abcdefghijk&t=1', $youtube ),
			'short link'    => array( 'https://youtu.be/abcdefghijk', $youtube ),
			'vimeo'         => array( 'https://vimeo.com/12345', 'https://player.vimeo.com/video/12345?dnt=1' ),
			'channel page'  => array( 'https://www.youtube.com/@someone', '' ),
			'other site'    => array( 'https://evil.test/watch?v=abcdefghijk', '' ),
			'markup in id'  => array( 'https://youtu.be/"><script>', '' ),
		);
	}

	/**
	 * Seat counts and the status they give.
	 *
	 * @dataProvider statuses
	 */
	public function test_status( bool $started, bool $open, int $left, int $capacity, string $expected ): void {
		$this->assertSame( $expected, Screenings::status_for( $started, $open, $left, $capacity ) );
	}

	public static function statuses(): array {
		return array(
			'started wins'    => array( true, true, 50, 100, 'past' ),
			'switched off'    => array( false, false, 50, 100, 'closed' ),
			'none left'       => array( false, true, 0, 100, 'sold_out' ),
			'one in ten left' => array( false, true, 10, 100, 'few' ),
			'just above'      => array( false, true, 11, 100, 'open' ),
			'small room'      => array( false, true, 4, 4, 'few' ),
		);
	}
}

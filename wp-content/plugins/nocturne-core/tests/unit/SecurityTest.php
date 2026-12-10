<?php
/**
 * Security helper tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Nocturne\Core\Security\Headers;
use Nocturne\Core\Security\LoginProtection;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Cookie headers.
	 *
	 * @dataProvider cookies
	 */
	public function test_cookies_gain_missing_attributes( string $in, bool $ssl, string $out ): void {
		$this->assertSame( $out, Headers::secure_cookie( $in, $ssl ) );
	}

	public static function cookies(): array {
		return array(
			'bare'         => array( 'Set-Cookie: a=b', true, 'Set-Cookie: a=b; SameSite=Lax; HttpOnly; Secure' ),
			'complete'     => array( 'Set-Cookie: a=b; secure; HttpOnly; samesite=Strict', true, 'Set-Cookie: a=b; secure; HttpOnly; samesite=Strict' ),
			'plain http'   => array( 'Set-Cookie: a=b', false, 'Set-Cookie: a=b; SameSite=Lax; HttpOnly' ),
			'value decoy'  => array( 'Set-Cookie: secure=httponly', true, 'Set-Cookie: secure=httponly; SameSite=Lax; HttpOnly; Secure' ),
			'admin script' => array( 'Set-Cookie: wp-settings-1=x', true, 'Set-Cookie: wp-settings-1=x; SameSite=Lax; Secure' ),
		);
	}

	/**
	 * Password rules.
	 *
	 * @dataProvider passwords
	 */
	public function test_password_rules( string $password, bool $allowed ): void {
		$problem = LoginProtection::password_problem( $password, 'priya', 'curator@example.com' );
		$this->assertSame( $allowed, '' === $problem );
	}

	public static function passwords(): array {
		return array(
			'short'         => array( 'Tr0ub4dor&3', false ),
			'has username'  => array( 'my-PRIYA-account', false ),
			'has email'     => array( 'the curator 2026', false ),
			'has site name' => array( 'nocturne-forever', false ),
			'repeated'      => array( 'aaaaaaaaaaaaaaaa', false ),
			'passphrase'    => array( 'correct horse battery', true ),
			'unicode'       => array( 'चित्रपट महोत्सव', true ),
		);
	}
}

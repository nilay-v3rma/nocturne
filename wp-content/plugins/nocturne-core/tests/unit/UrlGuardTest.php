<?php
/**
 * SSRF and CSV safety tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Nocturne\Core\Crm\SignedWebhook;
use Nocturne\Core\Crm\UrlGuard;
use Nocturne\Core\Registration\Csv;
use PHPUnit\Framework\TestCase;

final class UrlGuardTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		putenv( 'NOCTURNE_CRM_LOCAL_HOST=mock-crm' );
	}

	protected function tearDown(): void {
		putenv( 'NOCTURNE_CRM_LOCAL_HOST' );
		putenv( 'NOCTURNE_CRM_ALLOWED_HOST' );
		Monkey\tearDown();
		parent::tearDown();
	}

	private function accepts( string $url, array $ips ): bool {
		return is_array( UrlGuard::inspect( $url, static fn(): array => $ips ) );
	}

	public function test_accepts_a_public_https_address(): void {
		$this->assertTrue( $this->accepts( 'https://crm.example.com/leads', array( '93.184.216.34', '2606:2800:220:1::1' ) ) );
	}

	/**
	 * Addresses that must be refused.
	 *
	 * @dataProvider bad_urls
	 */
	public function test_refuses_unsafe_addresses( string $url ): void {
		$this->assertFalse( $this->accepts( $url, array( '93.184.216.34' ) ) );
	}

	public static function bad_urls(): array {
		return array(
			'plain http'     => array( 'http://crm.example.com/' ),
			'other scheme'   => array( 'ftp://crm.example.com/' ),
			'file'           => array( 'file:///etc/passwd' ),
			'credentials'    => array( 'https://user:pass@crm.example.com/' ),
			'odd port'       => array( 'https://crm.example.com:8443/' ),
			'no host'        => array( 'https:///x' ),
			'mock CRM, live' => array( 'http://mock-crm:8080/leads' ),
		);
	}

	/**
	 * IP addresses that must be refused, wherever they appear in the DNS answer.
	 *
	 * @dataProvider private_ips
	 */
	public function test_refuses_private_ips( string $ip ): void {
		$this->assertFalse( $this->accepts( 'https://crm.example.com/', array( $ip ) ) );
		$this->assertFalse( $this->accepts( 'https://crm.example.com/', array( '93.184.216.34', $ip ) ) );
	}

	public static function private_ips(): array {
		$ips = array( '127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '255.255.255.255', '::1', '::', 'fe80::1', 'fc00::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::', 'ff02::1', 'not-an-ip' );
		return array_combine( $ips, array_map( static fn( string $ip ): array => array( $ip ), $ips ) );
	}

	public function test_refuses_unresolvable_host(): void {
		$this->assertFalse( $this->accepts( 'https://crm.example.com/', array() ) );
	}

	public function test_allowed_host_setting_is_enforced(): void {
		putenv( 'NOCTURNE_CRM_ALLOWED_HOST=crm.example.com' );
		$this->assertTrue( $this->accepts( 'https://crm.example.com/', array( '93.184.216.34' ) ) );
		$this->assertFalse( $this->accepts( 'https://other.example.com/', array( '93.184.216.34' ) ) );
	}

	public function test_mock_crm_is_allowed_only_in_local_development(): void {
		Functions\when( 'wp_get_environment_type' )->justReturn( 'local' );
		$this->assertTrue( $this->accepts( 'http://mock-crm:8080/leads', array( '172.18.0.2' ) ) );
		$this->assertFalse( $this->accepts( 'http://other:8080/leads', array( '172.18.0.2' ) ) );
	}

	public function test_signature_depends_on_time_body_and_secret(): void {
		$base = SignedWebhook::sign( '100', '{}', 'secret' );
		$this->assertSame( hash_hmac( 'sha256', '100.{}', 'secret' ), $base );
		$this->assertNotSame( $base, SignedWebhook::sign( '101', '{}', 'secret' ) );
		$this->assertNotSame( $base, SignedWebhook::sign( '100', '{ }', 'secret' ) );
		$this->assertNotSame( $base, SignedWebhook::sign( '100', '{}', 'Secret' ) );
	}

	/**
	 * CSV values and whether they need neutralising.
	 *
	 * @dataProvider cells
	 */
	public function test_csv_formulas_are_neutralised( string $value, bool $dangerous ): void {
		$this->assertSame( $dangerous ? "'" . $value : $value, Csv::cell( $value ) );
	}

	public static function cells(): array {
		return array(
			array( '=HYPERLINK("http://evil.test")', true ),
			array( '+1+1', true ),
			array( '-1+1', true ),
			array( '@SUM(A1)', true ),
			array( '  =1+1', true ),
			array( "\t=1+1", true ),
			array( "\r=1+1", true ),
			array( '|cmd', true ),
			array( '＝1+1', true ),
			array( 'Ada Lovelace', false ),
			array( 'ada@example.com', false ),
			array( '', false ),
		);
	}

	public function test_csv_row_quotes_separators(): void {
		$stream = fopen( 'php://memory', 'r+' );
		Csv::row( $stream, array( 'a,b', 'say "hi"', '=x' ) );
		rewind( $stream );
		$this->assertSame( "\"a,b\",\"say \"\"hi\"\"\",'=x\n", stream_get_contents( $stream ) );
	}
}

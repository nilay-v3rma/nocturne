<?php
/**
 * Security control tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests\Integration;

use Nocturne\Core\Security\AuditLog;
use Nocturne\Core\Security\Headers;
use Nocturne\Core\Security\Health;
use Nocturne\Core\Security\LoginProtection;
use Nocturne\Core\Security\TwoFactor;
use WP_REST_Request;

final class SecurityTest extends TestCase {

	private function attempt( string $password, string $login = 'ada' ) {
		return wp_authenticate( $login, $password );
	}

	private function user(): int {
		return self::factory()->user->create(
			array(
				'user_login' => 'ada',
				'user_email' => 'ada@example.com',
				'user_pass'  => 'a long right one',
				'role'       => 'festival_editor',
			)
		);
	}

	public function test_failures_look_the_same_for_real_and_unknown_accounts(): void {
		$this->user();
		$real    = $this->attempt( 'wrong' );
		$unknown = $this->attempt( 'wrong', 'nobody' );
		$this->assertSame( 'nocturne_login_failed', $real->get_error_code() );
		$this->assertSame( $real->get_error_messages(), $unknown->get_error_messages() );
	}

	public function test_lockout_refuses_the_right_password_by_name_and_email(): void {
		$this->user();
		$this->assertInstanceOf( \WP_User::class, $this->attempt( 'a long right one' ) );
		for ( $i = 0; $i < LoginProtection::PER_ACCOUNT; $i++ ) {
			$this->attempt( 'wrong', $i % 2 ? 'ada' : 'ada@example.com' );
		}
		$this->assertSame( 'nocturne_locked', $this->attempt( 'a long right one' )->get_error_code() );
		$this->assertSame( 'nocturne_locked', $this->attempt( 'a long right one', 'ada@example.com' )->get_error_code() );
	}

	public function test_lockout_does_not_affect_other_addresses(): void {
		$this->user();
		for ( $i = 0; $i < LoginProtection::PER_ACCOUNT; $i++ ) {
			$this->attempt( 'wrong' );
		}
		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$this->assertInstanceOf( \WP_User::class, $this->attempt( 'a long right one' ) );
	}

	public function test_one_address_cannot_try_many_accounts(): void {
		$this->user();
		for ( $i = 0; $i < LoginProtection::PER_IP; $i++ ) {
			$this->attempt( 'wrong', "guess{$i}" );
		}
		$this->assertSame( 'nocturne_locked', $this->attempt( 'a long right one' )->get_error_code() );
	}

	public function test_lockout_counts_and_logs_only_once(): void {
		$this->user();
		for ( $i = 0; $i < 30; $i++ ) {
			$this->attempt( 'wrong' );
		}
		$events = array_count_values( array_column( AuditLog::latest( 100 ), 'event' ) );
		$this->assertSame( LoginProtection::PER_ACCOUNT, $events['login_failed'] );
		$this->assertSame( 1, $events['login_locked'] );
	}

	public function test_failed_login_log_does_not_contain_what_was_typed(): void {
		$this->attempt( 'wrong', 'my-actual-password' );
		$this->assertStringNotContainsString( 'my-actual-password', wp_json_encode( AuditLog::latest() ) );
	}

	public function test_anonymous_api_is_closed(): void {
		wp_set_current_user( 0 );
		$this->assertWPError( apply_filters( 'rest_authentication_errors', null ) );
		wp_set_current_user( $this->user() );
		$this->assertNull( apply_filters( 'rest_authentication_errors', null ) );
	}

	public function test_unused_features_are_off(): void {
		$this->assertFalse( apply_filters( 'xmlrpc_enabled', true ) );
		$this->assertFalse( wp_is_application_passwords_available() );
		$this->assertArrayNotHasKey( 'svg', get_allowed_mime_types() );
		$this->assertArrayNotHasKey( 'zip', get_allowed_mime_types() );
		$this->assertLessThanOrEqual( 5 * MB_IN_BYTES, wp_max_upload_size() );
	}

	public function test_two_factor_is_required_for_people_who_can_edit(): void {
		$this->assertTrue( TwoFactor::required( self::factory()->user->create( array( 'role' => 'administrator' ) ) ) );
		$this->assertTrue( TwoFactor::required( $this->user() ) );
		$this->assertFalse( TwoFactor::required( self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) );
	}

	public function test_weak_passwords_are_refused_by_the_api(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/users' );
		$request->set_body_params(
			array(
				'username' => 'newbie',
				'email'    => 'n@example.com',
				'password' => 'short',
			) 
		);
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	public function test_public_policy_is_strict(): void {
		preg_match( '/script-src ([^;]+)/', Headers::policy( false ), $match );
		$this->assertMatchesRegularExpression( "/^'self' 'nonce-[A-Za-z0-9+\/=]{24}'$/", $match[1] );
		$this->assertStringContainsString( "object-src 'none'", Headers::policy( false ) );
	}

	public function test_versions_are_masked_but_still_change(): void {
		$a = apply_filters( 'style_loader_src', 'https://x.test/a.css?ver=7.2', 'a' );
		$b = apply_filters( 'style_loader_src', 'https://x.test/a.css?ver=7.3', 'a' );
		$this->assertStringNotContainsString( '7.2', $a );
		$this->assertNotSame( $a, $b );
	}

	public function test_role_changes_are_logged(): void {
		$id = $this->user();
		get_userdata( $id )->set_role( 'administrator' );
		$this->assertSame( "account {$id} to administrator", AuditLog::latest( 1 )[0]->detail );
	}

	public function test_health_checks_all_return_a_known_status(): void {
		foreach ( Health::checks() as list( $label, $status, $detail ) ) {
			$this->assertContains( $status, array( 'ok', 'warn', 'bad' ), $label );
			$this->assertNotSame( '', $detail );
		}
	}
}

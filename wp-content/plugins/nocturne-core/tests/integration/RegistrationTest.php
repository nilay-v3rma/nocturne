<?php
/**
 * Registration tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests\Integration;

use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Registration\Admin;
use Nocturne\Core\Registration\Confirmation;
use Nocturne\Core\Registration\FormHandler;
use Nocturne\Core\Registration\Repository;
use Nocturne\Core\Registration\SpamGuard;
use Nocturne\Core\Security\RateLimiter;
use Nocturne\Core\Support\Db;

final class RegistrationTest extends TestCase {

	public function test_valid_registration_is_saved_with_one_delivery(): void {
		$id     = $this->screening();
		$result = FormHandler::process( $this->input( $id ) );

		$this->assertTrue( $result['ok'] );
		$this->assertSame( 1, $this->rows( Db::registrations() ) );
		$this->assertSame( 1, $this->rows( Db::outbox() ) );
		$this->assertSame( 48, Screenings::seats_left( $id ) );
	}

	/**
	 * Input that must be refused, and the field at fault.
	 *
	 * @dataProvider bad_input
	 */
	public function test_bad_input_is_refused( array $over, string $field ): void {
		$result = FormHandler::process( $this->input( $this->screening(), $over ) );

		$this->assertArrayHasKey( $field, $result['errors'] );
		$this->assertSame( 0, $this->rows( Db::registrations() ) );
	}

	public static function bad_input(): array {
		return array(
			'bad nonce'           => array( array( FormHandler::NONCE => 'nope' ), 'form' ),
			'nonce as array'      => array( array( FormHandler::NONCE => array( 'x' ) ), 'form' ),
			'honeypot filled'     => array( array( SpamGuard::HONEYPOT => 'x' ), 'form' ),
			'honeypot missing'    => array( array( SpamGuard::HONEYPOT => null ), 'form' ),
			'time token missing'  => array( array( SpamGuard::TIME_TOKEN => '' ), 'form' ),
			'time token forged'   => array( array( SpamGuard::TIME_TOKEN => '1.abc' ), 'form' ),
			'email missing'       => array( array( 'email' => '' ), 'email' ),
			'email header inject' => array( array( 'email' => "a@example.com\nBcc: b@example.com" ), 'email' ),
			'email as array'      => array( array( 'email' => array( 'a@example.com' ) ), 'email' ),
			'name is only markup' => array( array( 'name' => '<script></script>' ), 'name' ),
			'phone is code'       => array( array( 'phone' => '=cmd()' ), 'phone' ),
			'no seats'            => array( array( 'seats' => '0' ), 'seats' ),
			'too many seats'      => array( array( 'seats' => '5' ), 'seats' ),
			'seats as fraction'   => array( array( 'seats' => '1.5' ), 'seats' ),
			'no such screening'   => array( array( 'screening' => '999999' ), 'screening' ),
			'sql in screening'    => array( array( 'screening' => '1 OR 1=1' ), 'screening' ),
			'no consent'          => array( array( 'consent' => '' ), 'consent' ),
			'consent as array'    => array( array( 'consent' => array( '1' ) ), 'consent' ),
		);
	}

	public function test_instant_and_stale_submissions_are_spam(): void {
		$this->assertTrue( SpamGuard::is_spam( $this->input( 1, array( SpamGuard::TIME_TOKEN => SpamGuard::time_token( time() ) ) ) ) );
		$this->assertTrue( SpamGuard::is_spam( $this->input( 1, array( SpamGuard::TIME_TOKEN => SpamGuard::time_token( time() - 2 * DAY_IN_SECONDS ) ) ) ) );
		$this->assertFalse( SpamGuard::is_spam( $this->input( 1 ) ) );
	}

	public function test_closed_past_and_draft_screenings_are_refused(): void {
		$closed = $this->screening( 50, array( 'nct_registration_open' => false ) );
		$past   = $this->screening( 50, array( 'nct_starts_at' => '2020-01-01T20:00' ) );
		$draft  = $this->screening();
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);
		foreach ( array( $closed, $past, $draft ) as $id ) {
			$this->assertArrayHasKey( 'screening', FormHandler::process( $this->input( $id ) )['errors'] );
		}
	}

	public function test_duplicate_looks_successful_but_is_not_saved(): void {
		$id = $this->screening();
		FormHandler::process( $this->input( $id ) );
		$again = FormHandler::process( $this->input( $id, array( 'email' => 'ADA@example.com' ) ) );

		$this->assertTrue( $again['ok'] );
		$this->assertSame( 1, $this->rows( Db::registrations() ) );
	}

	public function test_room_cannot_be_oversold(): void {
		$id = $this->screening( 3 );
		$this->assertTrue( FormHandler::process( $this->input( $id ) )['ok'] );
		$result = FormHandler::process( $this->input( $id, array( 'email' => 'b@example.com' ) ) );

		$this->assertArrayHasKey( 'seats', $result['errors'] );
		$this->assertSame( 2, Repository::reserved( $id ) );
	}

	public function test_rate_limit_per_email(): void {
		$id = $this->screening();
		for ( $i = 0; $i < 8; $i++ ) {
			FormHandler::process( $this->input( $id ) );
		}
		$this->assertStringContainsString( 'Too many', FormHandler::process( $this->input( $id ) )['errors']['form'] );
	}

	public function test_rate_limit_counts_expires_and_hides_the_identifier(): void {
		$this->assertTrue( RateLimiter::allow( 'x', 'me@example.com', 2, 60 ) );
		$this->assertTrue( RateLimiter::allow( 'x', 'ME@example.com', 2, 60 ) );
		$this->assertFalse( RateLimiter::allow( 'x', 'me@example.com', 2, 60 ) );
		$this->assertTrue( RateLimiter::allow( 'x', 'other@example.com', 2, 60 ) );

		global $wpdb;
		$this->assertStringNotContainsString( 'example', implode( '', $wpdb->get_col( 'SELECT bucket FROM ' . Db::rate_limits() ) ) );
		$wpdb->query( 'UPDATE ' . Db::rate_limits() . " SET expires_at = '2020-01-01'" );
		$this->assertTrue( RateLimiter::allow( 'x', 'me@example.com', 2, 60 ) );
	}

	public function test_forwarded_header_cannot_dodge_the_rate_limit(): void {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
		$this->assertSame( '203.0.113.7', RateLimiter::client_ip() );
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	}

	public function test_confirmation_is_plain_text_to_one_person(): void {
		reset_phpmailer_instance();
		FormHandler::process( $this->input( $this->screening(), array( 'name' => "Ada\r\nBcc: evil@example.com" ) ) );
		$row = Repository::search( array(), 1 )[0][0];
		( new Confirmation() )->send( (int) $row->id );

		$sent = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( array( array( 'ada@example.com', '' ) ), $sent->to );
		$this->assertStringNotContainsString( "\nBcc:", $sent->header );
		$this->assertSame( 'Your seats for Test & Screening', $sent->subject );
		$this->assertStringContainsString( 'text/plain', $sent->header );
		$this->assertStringNotContainsString( '<img', $sent->body );
	}

	public function test_return_address_stays_on_this_site(): void {
		add_filter( 'wp_redirect', static fn( string $to ) => throw new \RuntimeException( $to ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['CONTENT_TYPE']   = 'application/x-www-form-urlencoded';
		$_POST                     = array( 'page' => 'https://evil.test/' );
		try {
			( new FormHandler() )->handle();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $redirect ) {
			$this->assertStringStartsWith( 'http://example.org/', $redirect->getMessage() );
		}
	}

	public function test_export_needs_capability_and_nonce(): void {
		foreach ( array( 'subscriber', 'editor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'nocturne_export' );
			$this->assertDies( fn() => ( new Admin() )->export() );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'festival_editor' ) ) );
		$_REQUEST['_wpnonce'] = 'wrong';
		$this->assertDies( fn() => ( new Admin() )->export() );
	}

	public function test_editor_cannot_delete(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'festival_editor' ) ) );
		$_GET['id']           = '1';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'nocturne_delete_1' );
		$this->assertDies( fn() => ( new Admin() )->delete() );
	}

	private function assertDies( callable $callback ): void {
		try {
			$callback();
		} catch ( \WPDieException ) {
			$this->addToAssertionCount( 1 );
			return;
		}
		$this->fail( 'Expected the request to be refused.' );
	}
}

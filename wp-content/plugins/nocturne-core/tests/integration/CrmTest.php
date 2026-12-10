<?php
/**
 * CRM delivery tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests\Integration;

use Nocturne\Core\Crm\Dispatcher;
use Nocturne\Core\Crm\Settings;
use Nocturne\Core\Crm\SignedWebhook;
use Nocturne\Core\Registration\FormHandler;
use Nocturne\Core\Support\Db;
use Nocturne\Core\Support\Vault;

final class CrmTest extends TestCase {

	private const SECRET = 'a-long-shared-secret';

	/** Requests captured instead of being sent. */
	private array $requests = array();

	public function set_up(): void {
		parent::set_up();
		update_option(
			Settings::OPTION,
			array(
				'enabled' => true,
				'url'     => 'https://1.1.1.1/leads', // A public IP needs no DNS. Nothing is sent.
				'secret'  => Vault::encrypt( self::SECRET ),
			)
		);
	}

	private function respond( int $code ): void {
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ) use ( $code ) {
				unset( $pre );
				$this->requests[] = $args + array( 'url' => $url );
				return 0 === $code ? new \WP_Error( 'http', 'timed out' ) : array(
					'response' => array( 'code' => $code ),
					'body'     => '',
					'headers'  => array(),
				);
			},
			10,
			3
		);
	}

	private function row(): object {
		return $GLOBALS['wpdb']->get_row( 'SELECT * FROM ' . Db::outbox() );
	}

	private function make_due(): void {
		$GLOBALS['wpdb']->query( 'UPDATE ' . Db::outbox() . " SET next_attempt_at = '2020-01-01'" );
	}

	private function register_one( array $over = array() ): void {
		FormHandler::process( $this->input( $this->screening(), $over ) );
	}

	public function test_lead_is_signed_mapped_and_marked_sent(): void {
		$this->respond( 201 );
		$this->register_one( array( 'utm_source' => 'poster' ) );
		( new Dispatcher() )->run();

		$request = $this->requests[0];
		$headers = $request['headers'];
		$this->assertSame(
			'v1=' . hash_hmac( 'sha256', $headers['X-Nocturne-Timestamp'] . '.' . $request['body'], self::SECRET ),
			$headers['X-Nocturne-Signature']
		);
		$this->assertSame( 0, $request['redirection'] );
		$lead = json_decode( $request['body'], true );
		$this->assertSame( array( 'Ada', 'Lovelace', '+91 98765 43210', 'poster', 'Test & Screening' ), array( $lead['first_name'], $lead['last_name'], $lead['mobile'], $lead['utm_source'], $lead['event_name'] ) );
		$this->assertSame( 'sent', $this->row()->status );

		( new Dispatcher() )->run();
		$this->assertCount( 1, $this->requests );
	}

	public function test_failures_back_off_with_the_same_key_then_die(): void {
		$this->register_one();
		$this->respond( 500 );
		$delays = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->make_due();
			( new Dispatcher() )->run();
			$this->assertSame( 'pending', $this->row()->status );
			$delays[] = strtotime( $this->row()->next_attempt_at . ' UTC' ) - time();
		}
		foreach ( array( 60, 300, 1800, 7200, 43200 ) as $i => $expected ) {
			$this->assertEqualsWithDelta( $expected, $delays[ $i ], 3 );
		}
		$this->make_due();
		( new Dispatcher() )->run();
		$this->assertSame( 'dead', $this->row()->status );
		$this->assertCount( 1, array_unique( array_map( static fn( $r ) => $r['headers']['Idempotency-Key'], $this->requests ) ) );

		Dispatcher::retry( (int) $this->row()->registration_id );
		$this->respond( 200 );
		( new Dispatcher() )->run();
		$this->assertSame( 'sent', $this->row()->status );
	}

	/**
	 * Responses and what should happen after one attempt.
	 *
	 * @dataProvider outcomes
	 */
	public function test_outcomes( int $code, string $expected ): void {
		$this->assertSame( $expected, Dispatcher::outcome( $code, 1 ) );
	}

	public static function outcomes(): array {
		return array(
			array( 200, 'sent' ),
			array( 0, 'pending' ),
			array( 408, 'pending' ),
			array( 429, 'pending' ),
			array( 503, 'pending' ),
			array( 302, 'dead' ),
			array( 400, 'dead' ),
			array( 401, 'dead' ),
		);
	}

	public function test_nothing_is_sent_while_disabled_or_claimed(): void {
		$this->respond( 200 );
		$this->register_one();
		update_option( Settings::OPTION, array( 'enabled' => false ) + (array) get_option( Settings::OPTION ) );
		$this->assertSame( 0, ( new Dispatcher() )->run() );

		update_option( Settings::OPTION, array( 'enabled' => true ) + (array) get_option( Settings::OPTION ) );
		$GLOBALS['wpdb']->query( 'UPDATE ' . Db::outbox() . " SET status = 'sending', claim = 'other', next_attempt_at = '2099-01-01'" );
		$this->assertSame( 0, ( new Dispatcher() )->run() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_internal_address_is_never_contacted(): void {
		$this->respond( 200 );
		$this->register_one();
		update_option( Settings::OPTION, array( 'url' => 'https://169.254.169.254/latest/meta-data' ) + (array) get_option( Settings::OPTION ) );
		( new Dispatcher() )->run();

		$this->assertSame( array(), $this->requests );
		$this->assertStringContainsString( 'private network', $this->row()->last_error );
	}

	public function test_connection_is_pinned_to_the_checked_address(): void {
		$this->respond( 200 );
		$hooked = false;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$hooked ) {
				$hooked = has_action( 'http_api_curl' );
				return $pre;
			},
			20
		);
		$this->register_one();
		( new Dispatcher() )->run();

		$this->assertTrue( $hooked );
		$this->assertFalse( has_action( 'http_api_curl' ) );
	}

	public function test_secret_is_encrypted_and_kept_when_left_blank(): void {
		$saved = Settings::sanitize(
			array(
				'url'    => 'https://1.1.1.1/x',
				'secret' => 'another-long-secret-value',
			)
		);
		$this->assertStringNotContainsString( 'another', $saved['secret'] );
		$this->assertSame( 'another-long-secret-value', Vault::decrypt( $saved['secret'] ) );
		$this->assertSame( $saved['secret'], Settings::sanitize( $saved )['secret'], 'WordPress may sanitise twice.' );

		$kept = Settings::sanitize( array( 'secret' => '' ) );
		$this->assertSame( self::SECRET, Vault::decrypt( $kept['secret'] ) );
		$this->assertSame( '', Vault::decrypt( 'tampered' ) );
	}

	public function test_settings_screen_never_shows_the_secret(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		( new \Nocturne\Core\Crm\SettingsPage() )->screen();
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( self::SECRET, $html );
		$this->assertStringNotContainsString( (string) get_option( Settings::OPTION )['secret'], $html );
	}

	public function test_fields_can_be_renamed_or_dropped(): void {
		$map = Settings::sanitize(
			array(
				'map' => array(
					'phone' => 'Phone_No',
					'seats' => '',
					'email' => 'bad name!',
				),
			)
		)['map'];
		update_option( Settings::OPTION, array( 'map' => $map ) + (array) get_option( Settings::OPTION ) );
		$this->assertSame(
			array(
				'email'    => 'a@example.com',
				'Phone_No' => '123',
			),
			Dispatcher::map(
				array(
					'email' => 'a@example.com',
					'phone' => '123',
					'seats' => 2,
				)
			)
		);
	}
}

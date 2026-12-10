<?php
/**
 * Privacy and content access tests.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests\Integration;

use Nocturne\Core\Crm\Settings;
use Nocturne\Core\Privacy\Privacy;
use Nocturne\Core\Registration\FormHandler;
use Nocturne\Core\Support\Db;

final class PrivacyTest extends TestCase {

	private function two_people(): void {
		$id = $this->screening();
		FormHandler::process( $this->input( $id ) );
		FormHandler::process( $this->input( $id, array( 'email' => 'other@example.com' ) ) );
	}

	public function test_export_contains_only_that_person(): void {
		$this->two_people();
		$export = ( new Privacy() )->export( 'ada@example.com' );

		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$json = (string) wp_json_encode( $export );
		$this->assertStringContainsString( 'ada@example.com', $json );
		$this->assertStringNotContainsString( 'other@example.com', $json );
	}

	public function test_erase_removes_only_that_person_and_their_delivery(): void {
		$this->two_people();
		$result = ( new Privacy() )->erase( 'ada@example.com' );

		$this->assertSame( 1, $result['items_removed'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 1, $this->rows( Db::registrations() ) );
		$this->assertSame( 1, $this->rows( Db::outbox() ) );
	}

	public function test_old_registrations_are_deleted(): void {
		$this->two_people();
		global $wpdb;
		$wpdb->query( 'UPDATE ' . Db::registrations() . " SET created_at = '2020-01-01' WHERE email = 'ada@example.com'" );
		( new Privacy() )->cleanup();
		$this->assertSame( array( 'other@example.com' ), $wpdb->get_col( 'SELECT email FROM ' . Db::registrations() ) );

		$wpdb->query( 'UPDATE ' . Db::registrations() . " SET created_at = '2020-01-01'" );
		update_option( Settings::OPTION, array( 'retention' => 0 ) );
		( new Privacy() )->cleanup();
		$this->assertSame( 1, $this->rows( Db::registrations() ) );
	}

	public function test_audit_log_holds_no_personal_data(): void {
		$this->two_people();
		( new Privacy() )->erase( 'ada@example.com' );
		$json = (string) wp_json_encode( $GLOBALS['wpdb']->get_results( 'SELECT * FROM ' . Db::audit_log() ) );
		$this->assertStringContainsString( 'personal_data_erased', $json );
		$this->assertStringNotContainsString( '@', $json );
		$this->assertStringNotContainsString( '203.0.113', $json );
	}

	public function test_meta_is_sanitised_through_the_api(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'festival_editor' ) ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/nct_film' );
		$request->set_body_params(
			array(
				'title'  => 'X',
				'status' => 'draft',
				'meta'   => array(
					'nct_director'    => '<script>alert(1)</script>Ann',
					'nct_trailer_url' => 'javascript:alert(1)',
				),
			)
		);
		$meta = rest_do_request( $request )->get_data()['meta'];
		$this->assertSame( 'Ann', $meta['nct_director'] );
		$this->assertSame( '', $meta['nct_trailer_url'] );
	}

	public function test_core_roles_cannot_edit_festival_content(): void {
		foreach ( array( 'subscriber', 'author', 'editor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$response = rest_do_request( new \WP_REST_Request( 'POST', '/wp/v2/nct_screening' ) );
			$this->assertSame( 403, $response->get_status(), $role );
		}
	}

	public function test_festival_editor_cannot_post_scripts(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'festival_editor' ) ) );
		$id      = wp_insert_post(
			array(
				'post_type'    => 'nct_dispatch',
				'post_title'   => 'X',
				'post_content' => '<p onclick="x()">Hi</p><script>alert(1)</script>',
			)
		);
		$content = get_post( $id )->post_content;
		$this->assertStringNotContainsString( '<script', $content );
		$this->assertStringNotContainsString( 'onclick', $content );
	}
}

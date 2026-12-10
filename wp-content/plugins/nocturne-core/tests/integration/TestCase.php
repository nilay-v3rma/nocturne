<?php
/**
 * Shared test helpers.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Tests\Integration;

use Nocturne\Core\Registration\FormHandler;
use Nocturne\Core\Registration\SpamGuard;
use Nocturne\Core\Support\Db;

abstract class TestCase extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		// Saving commits its own transaction, so clear our tables by hand.
		foreach ( array( Db::registrations(), Db::outbox(), Db::rate_limits(), Db::audit_log() ) as $table ) {
			$wpdb->query( "DELETE FROM {$table}" );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
	}

	protected function screening( int $capacity = 50, array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'  => 'nct_screening',
				'post_title' => 'Test & Screening',
				'meta_input' => $meta + array(
					'nct_starts_at'         => gmdate( 'Y-m-d\TH:i', time() + WEEK_IN_SECONDS ),
					'nct_venue'             => 'Hall',
					'nct_capacity'          => $capacity,
					'nct_registration_open' => true,
				),
			)
		);
	}

	protected function input( int $screening, array $over = array() ): array {
		return $over + array(
			'kind'                => 'seat',
			'screening'           => (string) $screening,
			'seats'               => '2',
			'name'                => 'Ada Lovelace',
			'email'               => 'ada@example.com',
			'phone'               => '+91 98765 43210',
			'consent'             => '1',
			FormHandler::NONCE    => wp_create_nonce( FormHandler::ACTION ),
			SpamGuard::HONEYPOT   => '',
			SpamGuard::TIME_TOKEN => SpamGuard::time_token( time() - 10 ),
		);
	}

	protected function rows( string $table ): int {
		return (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$table}" );
	}
}

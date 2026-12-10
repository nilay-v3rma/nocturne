<?php
/**
 * Privacy tools.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Privacy;

use Nocturne\Core\Crm\Settings;
use Nocturne\Core\Module;
use Nocturne\Core\Registration\Repository;
use Nocturne\Core\Security\AuditLog;
use Nocturne\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Connects registrations to WordPress's export and erase tools, and deletes old data.
 */
final class Privacy implements Module {

	private const HOOK = 'nocturne_cleanup';

	/** Days to keep audit log entries. */
	public const AUDIT_DAYS = 180;

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action( self::HOOK, array( $this, 'cleanup' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Make sure the daily job is scheduled.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Delete data that has passed its retention period.
	 */
	public function cleanup(): void {
		$days = Settings::retention();
		if ( $days > 0 ) {
			$deleted = Repository::delete( Repository::older_than( $days ) );
			if ( $deleted ) {
				AuditLog::record( 'retention_cleanup', "{$deleted} registrations", 0 );
			}
		}
		AuditLog::prune( self::AUDIT_DAYS );
		RateLimiter::prune();
	}

	/**
	 * Add our exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function exporters( array $exporters ): array {
		$exporters['nocturne'] = array(
			'exporter_friendly_name' => __( 'Nocturne registrations', 'nocturne-core' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add our eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function erasers( array $erasers ): array {
		$erasers['nocturne'] = array(
			'eraser_friendly_name' => __( 'Nocturne registrations', 'nocturne-core' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export one person's registrations.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page of results.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		list( $rows, $total ) = Repository::search( array( 'email' => $email ), 100, ( $page - 1 ) * 100 );

		$data = array();
		foreach ( $rows as $row ) {
			$fields = array(
				__( 'Type', 'nocturne-core' )           => $row->kind,
				__( 'Name', 'nocturne-core' )           => $row->name,
				__( 'Email', 'nocturne-core' )          => $row->email,
				__( 'Phone', 'nocturne-core' )          => $row->phone,
				__( 'Screening', 'nocturne-core' )      => $row->screening_id ? get_the_title( (int) $row->screening_id ) : '',
				__( 'Seats', 'nocturne-core' )          => $row->seats,
				__( 'Campaign', 'nocturne-core' )       => $row->utm,
				__( 'Consent given', 'nocturne-core' )  => $row->consent_at . ' UTC',
				__( 'Policy version', 'nocturne-core' ) => $row->policy_version,
				__( 'Sent to CRM', 'nocturne-core' )    => 'sent' === $row->status ? __( 'Yes', 'nocturne-core' ) : __( 'No', 'nocturne-core' ),
			);
			$pairs  = array();
			foreach ( $fields as $name => $value ) {
				$pairs[] = compact( 'name', 'value' );
			}
			$data[] = array(
				'group_id'    => 'nocturne-registrations',
				'group_label' => __( 'Festival registrations', 'nocturne-core' ),
				'item_id'     => "registration-{$row->id}",
				'data'        => $pairs,
			);
		}//end foreach
		return array(
			'data' => $data,
			'done' => $page * 100 >= $total,
		);
	}

	/**
	 * Erase one person's registrations.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: int, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email ): array {
		list( $rows, $total ) = Repository::search( array( 'email' => $email ), 100 );

		$sent    = array_filter( $rows, static fn( object $row ): bool => 'sent' === $row->status );
		$removed = Repository::delete( array_map( static fn( object $row ): int => (int) $row->id, $rows ) );
		if ( $removed ) {
			AuditLog::record( 'personal_data_erased', "{$removed} registrations" );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $sent ? array( __( 'Some of this data was already sent to the CRM. Please erase it there too.', 'nocturne-core' ) ) : array(),
			'done'           => $removed >= $total,
		);
	}
}

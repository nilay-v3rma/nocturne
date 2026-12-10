<?php
/**
 * Registration storage.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Support\Db;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables. Seat counts must be current.

/**
 * Saves and reads registrations.
 */
final class Repository {

	public const SEAT       = 'seat';
	public const NEWSLETTER = 'newsletter';

	public const CREATED   = 'created';
	public const DUPLICATE = 'duplicate';
	public const FULL      = 'full';
	public const FAILED    = 'failed';

	/**
	 * Save a registration together with its CRM delivery.
	 *
	 * @param array<string, mixed> $data     Validated data.
	 * @param int                  $capacity Seats in the room; ignored for the newsletter.
	 * @return array{0: string, 1: int} Outcome and registration ID.
	 */
	public static function save( array $data, int $capacity = 0 ): array {
		global $wpdb;

		$seat = self::SEAT === $data['kind'];
		$lock = 'nocturne_seats_' . $wpdb->prefix . (int) $data['screening_id'];

		// One reservation at a time per screening, so a room cannot be oversold.
		if ( $seat && '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return array( self::FAILED, 0 );
		}

		try {
			$wpdb->query( 'START TRANSACTION' );
			$result = self::insert( $data, $seat ? $capacity : null );
			if ( self::CREATED === $result[0] ) {
				$wpdb->query( 'COMMIT' );
			} else {
				$wpdb->query( 'ROLLBACK' );
			}
			return $result;
		} finally {
			if ( $seat ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
		}
	}

	/**
	 * Insert the rows. Runs inside a transaction.
	 *
	 * @param array<string, mixed> $data     Validated data.
	 * @param int|null             $capacity Seats in the room, or null if unlimited.
	 * @return array{0: string, 1: int}
	 */
	private static function insert( array $data, ?int $capacity ): array {
		global $wpdb;

		$dedupe = self::dedupe_key( $data['kind'], (int) $data['screening_id'], $data['email'] );
		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE dedupe_key = %s', Db::registrations(), $dedupe ) );
		if ( $exists ) {
			return array( self::DUPLICATE, (int) $exists );
		}
		if ( null !== $capacity && self::reserved( (int) $data['screening_id'] ) + (int) $data['seats'] > $capacity ) {
			return array( self::FULL, 0 );
		}

		// IGNORE covers two identical newsletter requests arriving together.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (kind, screening_id, name, email, phone, seats, utm, consent_at, policy_version, dedupe_key, created_at) VALUES (%s, %d, %s, %s, %s, %d, %s, %s, %s, %s, %s)',
				Db::registrations(),
				$data['kind'],
				$data['screening_id'],
				$data['name'],
				$data['email'],
				$data['phone'],
				$data['seats'],
				$data['utm'] ? (string) wp_json_encode( $data['utm'] ) : '',
				Db::now(),
				$data['policy_version'],
				$dedupe,
				Db::now()
			)
		);
		$id       = (int) $wpdb->insert_id;
		if ( 0 === $inserted ) {
			return array( self::DUPLICATE, 0 );
		}
		if ( ! $inserted || ! $id ) {
			return array( self::FAILED, 0 );
		}

		$queued = $wpdb->insert(
			Db::outbox(),
			array(
				'registration_id' => $id,
				'idempotency_key' => wp_generate_uuid4(),
				'next_attempt_at' => Db::now(),
			)
		);
		return $queued ? array( self::CREATED, $id ) : array( self::FAILED, 0 );
	}

	/**
	 * Key that identifies a repeat registration.
	 *
	 * @param string $kind         Registration kind.
	 * @param int    $screening_id Screening ID.
	 * @param string $email        Email address.
	 */
	private static function dedupe_key( string $kind, int $screening_id, string $email ): string {
		return hash_hmac( 'sha256', $kind . '|' . $screening_id . '|' . strtolower( $email ), 'nocturne-dedupe' );
	}

	/**
	 * Seats reserved for a screening.
	 *
	 * @param int $screening_id Screening ID.
	 */
	public static function reserved( int $screening_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COALESCE(SUM(seats), 0) FROM %i WHERE kind = %s AND screening_id = %d', Db::registrations(), self::SEAT, $screening_id )
		);
	}

	/**
	 * Find one registration.
	 *
	 * @param int $id Registration ID.
	 */
	public static function find( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::registrations(), $id ) );
	}

	/**
	 * List registrations with their CRM status, newest first.
	 *
	 * @param array{screening?: int, status?: string, kind?: string, email?: string} $filters Filters.
	 * @param int                                                                    $limit   Rows to return.
	 * @param int                                                                    $offset  Rows to skip.
	 * @return array{0: list<object>, 1: int} Rows and total.
	 */
	public static function search( array $filters, int $limit, int $offset = 0 ): array {
		global $wpdb;

		$where = array( '1 = 1' );
		$args  = array( Db::registrations(), Db::outbox() );
		$map   = array(
			'screening' => 'r.screening_id = %d',
			'status'    => 'o.status = %s',
			'kind'      => 'r.kind = %s',
			'email'     => 'r.email = %s',
		);
		foreach ( $map as $key => $sql ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$where[] = $sql;
				$args[]  = $filters[ $key ];
			}
		}
		$from = 'FROM %i r LEFT JOIN %i o ON o.registration_id = r.id WHERE ' . implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- $from is built only from the literals above.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", $args ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, o.status, o.attempts, o.last_error, o.next_attempt_at {$from} ORDER BY r.id DESC LIMIT %d OFFSET %d",
				array_merge( $args, array( $limit, $offset ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
		return array( (array) $rows, $total );
	}

	/**
	 * Delete registrations and their deliveries.
	 *
	 * @param array $ids Registration IDs.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$deleted = 0;
		foreach ( $ids as $id ) {
			$wpdb->delete( Db::outbox(), array( 'registration_id' => $id ), array( '%d' ) );
			$deleted += (int) $wpdb->delete( Db::registrations(), array( 'id' => $id ), array( '%d' ) );
		}
		return $deleted;
	}

	/**
	 * IDs of registrations older than a number of days.
	 *
	 * @param int $days Age in days.
	 * @return list<int>
	 */
	public static function older_than( int $days ): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %s LIMIT 500', Db::registrations(), Db::now( -$days * DAY_IN_SECONDS ) ) )
		);
	}
}

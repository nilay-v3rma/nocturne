<?php
/**
 * CRM delivery.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Crm;

use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Module;
use Nocturne\Core\Registration\Repository;
use Nocturne\Core\Security\AuditLog;
use Nocturne\Core\Support\Db;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A queue must not be cached.

/**
 * Delivers queued registrations to the CRM, with retries.
 */
final class Dispatcher implements Module {

	public const HOOK = 'nocturne_dispatch';

	public const PENDING = 'pending';
	public const SENDING = 'sending';
	public const SENT    = 'sent';
	public const DEAD    = 'dead';

	/** Seconds to wait after each failure. One failure more than this is final. */
	private const DELAYS = array( 60, 300, 1800, 7200, 43200 );

	private const BATCH = 10;

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval -- Leads should reach the CRM promptly.
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Add a one-minute interval.
	 *
	 * @param array $schedules Intervals.
	 * @return array<string, array{interval: int, display: string}>
	 */
	public function schedules( array $schedules ): array {
		$schedules['nocturne_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute', 'nocturne-core' ),
		);
		return $schedules;
	}

	/**
	 * Make sure the job is scheduled.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), 'nocturne_minute', self::HOOK );
		}
	}

	/**
	 * Send everything that is due.
	 *
	 * @return int Deliveries attempted.
	 */
	public function run(): int {
		if ( ! Settings::enabled() || '' === Settings::url() || '' === Settings::secret() ) {
			return 0; 
			// Deliveries wait until the CRM is set up.
		}
		$rows = $this->claim();
		foreach ( $rows as $row ) {
			$this->deliver( $row );
		}
		return count( $rows );
	}

	/**
	 * Reserve due deliveries, so that two cron runs never send the same one.
	 *
	 * @return list<object>
	 */
	private function claim(): array {
		global $wpdb;
		$claim = wp_generate_uuid4();
		// While sending, next_attempt_at is when a crashed run's claim expires.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, claim = %s, next_attempt_at = %s WHERE status IN (%s, %s) AND next_attempt_at <= %s ORDER BY id LIMIT %d',
				Db::outbox(),
				self::SENDING,
				$claim,
				Db::now( 10 * MINUTE_IN_SECONDS ),
				self::PENDING,
				self::SENDING,
				Db::now(),
				self::BATCH
			)
		);
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE claim = %s AND status = %s', Db::outbox(), $claim, self::SENDING ) );
	}

	/**
	 * Send one delivery and record the outcome.
	 *
	 * @param object $row Outbox row.
	 */
	private function deliver( object $row ): void {
		global $wpdb;

		$registration = Repository::find( (int) $row->registration_id );
		if ( ! $registration ) {
			$wpdb->delete( Db::outbox(), array( 'id' => $row->id ), array( '%d' ) );
			return;
		}

		$response = self::send( self::map( self::lead( $registration ) ), $row->idempotency_key );
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$error    = is_wp_error( $response ) ? $response->get_error_message() : "HTTP {$code}";
		$attempts = (int) $row->attempts + 1;
		$outcome  = self::outcome( $code, $attempts );

		$update = array(
			'status'     => $outcome,
			'attempts'   => $attempts,
			'claim'      => '',
			'last_error' => self::SENT === $outcome ? '' : mb_substr( $error, 0, 255 ),
		);
		if ( self::SENT === $outcome ) {
			$update['sent_at'] = Db::now();
		} elseif ( self::PENDING === $outcome ) {
			$update['next_attempt_at'] = Db::now( self::DELAYS[ $attempts - 1 ] );
		} else {
			AuditLog::record( 'crm_delivery_failed', "registration {$registration->id}: {$error}", 0 );
		}
		$wpdb->update( Db::outbox(), $update, array( 'id' => $row->id ) );
	}

	/**
	 * Decide what happens after an attempt.
	 *
	 * @param int $code     HTTP status, or 0 for a network error.
	 * @param int $attempts Attempts so far.
	 */
	public static function outcome( int $code, int $attempts ): string {
		if ( $code >= 200 && $code < 300 ) {
			return self::SENT;
		}
		$temporary = 0 === $code || 408 === $code || 429 === $code || $code >= 500;
		return $temporary && $attempts <= count( self::DELAYS ) ? self::PENDING : self::DEAD;
	}

	/**
	 * Send a request to the CRM.
	 *
	 * @param array<string, mixed> $fields          Fields, already named for the CRM.
	 * @param string               $idempotency_key Idempotency key.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function send( array $fields, string $idempotency_key ): array|\WP_Error {
		$url    = Settings::url();
		$target = UrlGuard::inspect( $url );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		/**
		 * Filters the CRM adapter.
		 *
		 * @param Adapter $adapter Adapter.
		 */
		$adapter = apply_filters( 'nocturne_crm_adapter', new SignedWebhook( Settings::secret() ) );
		return UrlGuard::post( $url, $target, $adapter->build( $fields, $idempotency_key ) );
	}

	/**
	 * Describe a registration using our own field names.
	 *
	 * @param object $row Registration.
	 * @return array<string, string|int>
	 */
	private static function lead( object $row ): array {
		$utm    = json_decode( $row->utm, true );
		$utm    = is_array( $utm ) ? $utm : array();
		$names  = preg_split( '/\s+/', $row->name, 2 );
		$starts = $row->screening_id ? Screenings::starts_at( (int) $row->screening_id ) : null;
		$utc    = static fn( string $time ): string => str_replace( ' ', 'T', $time ) . 'Z';

		return array(
			'first_name'    => $names[0] ?? '',
			'last_name'     => $names[1] ?? '',
			'email'         => $row->email,
			'phone'         => $row->phone,
			'source'        => 'nocturne-website',
			'campaign'      => $utm['utm_campaign'] ?? '',
			'kind'          => $row->kind,
			'screening'     => $row->screening_id ? html_entity_decode( get_the_title( (int) $row->screening_id ), ENT_QUOTES, 'UTF-8' ) : '',
			'starts_at'     => $starts ? $starts->format( 'c' ) : '',
			'seats'         => (int) $row->seats,
			'consent_at'    => $utc( $row->consent_at ),
			'registered_at' => $utc( $row->created_at ),
		) + $utm;
	}

	/**
	 * Rename fields for the CRM, dropping those that are empty or not wanted.
	 *
	 * @param array<string, string|int> $lead Lead.
	 * @return array<string, string|int>
	 */
	public static function map( array $lead ): array {
		$out = array();
		foreach ( Settings::map() as $ours => $theirs ) {
			if ( '' !== $theirs && isset( $lead[ $ours ] ) && '' !== $lead[ $ours ] ) {
				$out[ $theirs ] = $lead[ $ours ];
			}
		}
		/**
		 * Filters the fields sent to the CRM.
		 *
		 * @param array $out  Fields, named for the CRM.
		 * @param array $lead Lead, using our names.
		 */
		return (array) apply_filters( 'nocturne_crm_fields', $out, $lead );
	}

	/**
	 * Queue failed deliveries again.
	 *
	 * @param int $registration_id Registration ID.
	 */
	public static function retry( int $registration_id ): void {
		global $wpdb;
		$wpdb->update(
			Db::outbox(),
			array(
				'status'          => self::PENDING,
				'attempts'        => 0,
				'next_attempt_at' => Db::now(),
			),
			array(
				'registration_id' => $registration_id,
				'status'          => self::DEAD,
			)
		);
	}

	/**
	 * Count deliveries by status.
	 *
	 * @return array<string, int>
	 */
	public static function counts(): array {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', Db::outbox() ) );
		return array_map( 'intval', array_column( $rows, 'total', 'status' ) );
	}
}

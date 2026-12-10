<?php
/**
 * Screening queries and ticket status.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Reads screenings and works out their ticket status.
 */
final class Screenings {

	public const OPEN     = 'open';
	public const FEW      = 'few';
	public const SOLD_OUT = 'sold_out';
	public const CLOSED   = 'closed';
	public const PAST     = 'past';

	/**
	 * Published screenings that have a date, soonest first.
	 *
	 * @param array{film?: int, upcoming?: bool, limit?: int} $args Filters.
	 * @return list<\WP_Post>
	 */
	public static function find( array $args = array() ): array {
		$meta = array(
			'starts' => array(
				'key'     => 'nct_starts_at',
				'value'   => ! empty( $args['upcoming'] ) ? current_datetime()->format( 'Y-m-d\TH:i' ) : '0',
				'compare' => '>=',
			),
		);
		if ( ! empty( $args['film'] ) ) {
			$meta['film'] = array(
				'key'   => 'nct_film_ids',
				'value' => (string) $args['film'],
			);
		}

		return get_posts(
			array(
				'post_type'        => ContentTypes::SCREENING,
				'numberposts'      => ! empty( $args['limit'] ) ? (int) $args['limit'] : 200,
				'meta_query'       => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery -- A festival has at most a few hundred screenings.
				'orderby'          => array( 'starts' => 'ASC' ),
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * Start time, or null if the screening has no valid date.
	 *
	 * @param int $id Screening ID.
	 */
	public static function starts_at( int $id ): ?\DateTimeImmutable {
		$value = Sanitizer::datetime( (string) get_post_meta( $id, 'nct_starts_at', true ) );
		return '' === $value ? null : new \DateTimeImmutable( $value, wp_timezone() );
	}

	/**
	 * Seats still available.
	 *
	 * @param int $id Screening ID.
	 */
	public static function seats_left( int $id ): int {
		/**
		 * Filters how many seats are already reserved.
		 *
		 * @param int $reserved Seats reserved.
		 * @param int $id       Screening ID.
		 */
		$reserved = (int) apply_filters( 'nocturne_reserved_seats', 0, $id );
		return max( 0, (int) get_post_meta( $id, 'nct_capacity', true ) - $reserved );
	}

	/**
	 * Ticket status of a screening.
	 *
	 * @param int $id Screening ID.
	 */
	public static function status( int $id ): string {
		$starts = self::starts_at( $id );
		return self::status_for(
			null === $starts || $starts <= current_datetime(),
			(bool) get_post_meta( $id, 'nct_registration_open', true ),
			self::seats_left( $id ),
			(int) get_post_meta( $id, 'nct_capacity', true )
		);
	}

	/**
	 * Work out a status. Fewer than one seat in ten, or than six seats, is "few left".
	 *
	 * @param bool $started  Whether the start time has passed.
	 * @param bool $open     Whether registration is switched on.
	 * @param int  $left     Seats left.
	 * @param int  $capacity Total seats.
	 */
	public static function status_for( bool $started, bool $open, int $left, int $capacity ): string {
		return match ( true ) {
			$started                           => self::PAST,
			! $open                            => self::CLOSED,
			$left <= 0                         => self::SOLD_OUT,
			$left <= max( 5, $capacity * 0.1 ) => self::FEW,
			default                            => self::OPEN,
		};
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status.
	 */
	public static function label( string $status ): string {
		return match ( $status ) {
			self::OPEN     => __( 'Open', 'nocturne-core' ),
			self::FEW      => __( 'Few left', 'nocturne-core' ),
			self::SOLD_OUT => __( 'Sold out', 'nocturne-core' ),
			self::PAST     => __( 'Finished', 'nocturne-core' ),
			default        => __( 'Not open yet', 'nocturne-core' ),
		};
	}

	/**
	 * Whether visitors can reserve seats.
	 *
	 * @param int $id Screening ID.
	 */
	public static function is_bookable( int $id ): bool {
		return 'publish' === get_post_status( $id )
			&& ContentTypes::SCREENING === get_post_type( $id )
			&& in_array( self::status( $id ), array( self::OPEN, self::FEW ), true );
	}

	/**
	 * Link to the reservation form for a screening.
	 *
	 * @param int $id Screening ID.
	 */
	public static function register_url( int $id ): string {
		return add_query_arg( 'screening', $id, home_url( '/register/' ) );
	}

	/**
	 * Published films in a screening.
	 *
	 * @param int $id Screening ID.
	 * @return list<\WP_Post>
	 */
	public static function films( int $id ): array {
		$ids = array_filter( array_map( 'absint', get_post_meta( $id, 'nct_film_ids', false ) ) );
		return $ids ? get_posts(
			array(
				'post_type'        => ContentTypes::FILM,
				'post__in'         => $ids,
				'orderby'          => 'post__in',
				'numberposts'      => 50,
				'suppress_filters' => false,
			)
		) : array();
	}
}

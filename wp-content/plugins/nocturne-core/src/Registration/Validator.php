<?php
/**
 * Registration input checks.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Content\Screenings;

defined( 'ABSPATH' ) || exit;

/**
 * Turns untrusted form input into clean data, or a list of errors.
 */
final class Validator {

	public const MAX_SEATS = 4;
	public const UTM       = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );

	/**
	 * Validate unslashed form input.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array{0: array<string, mixed>, 1: array<string, string>} Clean data and errors by field.
	 */
	public static function validate( array $input ): array {
		$text   = static fn( string $key ): string => is_string( $input[ $key ] ?? null ) ? trim( sanitize_text_field( $input[ $key ] ) ) : '';
		$kind   = Repository::NEWSLETTER === $text( 'kind' ) ? Repository::NEWSLETTER : Repository::SEAT;
		$errors = array();

		$data = array(
			'kind'         => $kind,
			'screening_id' => 0,
			'name'         => mb_substr( $text( 'name' ), 0, 120 ),
			'email'        => $text( 'email' ),
			'phone'        => '',
			'seats'        => 0,
			'utm'          => self::utm( $input ),
		);

		if ( strlen( $data['email'] ) > 190 || ! is_email( $data['email'] ) ) {
			$errors['email'] = __( 'Enter an email address, such as name@example.com.', 'nocturne-core' );
		}
		if ( '1' !== ( $input['consent'] ?? '' ) ) {
			$errors['consent'] = __( 'Tick the box so that we can use your details to reply.', 'nocturne-core' );
		}
		if ( Repository::NEWSLETTER === $kind ) {
			return array( $data, $errors );
		}

		if ( '' === $data['name'] ) {
			$errors['name'] = __( 'Enter your name.', 'nocturne-core' );
		}

		$data['phone'] = $text( 'phone' );
		if ( '' !== $data['phone'] && ! preg_match( '/\A\+?[0-9][0-9 ()-]{5,19}\z/', $data['phone'] ) ) {
			$errors['phone'] = __( 'Enter a phone number using digits, or leave this empty.', 'nocturne-core' );
		}

		$seats         = filter_var( $text( 'seats' ), FILTER_VALIDATE_INT );
		$data['seats'] = (int) $seats;
		if ( false === $seats || $seats < 1 || $seats > self::MAX_SEATS ) {
			/* translators: %d: largest number of seats. */
			$errors['seats'] = sprintf( __( 'Choose between 1 and %d seats.', 'nocturne-core' ), self::MAX_SEATS );
		}

		$screening            = filter_var( $text( 'screening' ), FILTER_VALIDATE_INT );
		$data['screening_id'] = (int) $screening;
		if ( ! $screening || $screening < 1 || ! Screenings::is_bookable( $screening ) ) {
			$errors['screening'] = __( 'Choose a screening that is open for reservations.', 'nocturne-core' );
		} elseif ( ! isset( $errors['seats'] ) && $seats > Screenings::seats_left( $screening ) ) {
			$errors['seats'] = self::full_message( Screenings::seats_left( $screening ) );
		}

		return array( $data, $errors );
	}

	/**
	 * Message for a screening without enough seats.
	 *
	 * @param int $left Seats left.
	 */
	public static function full_message( int $left ): string {
		if ( $left < 1 ) {
			return __( 'This screening has just sold out. Please choose another.', 'nocturne-core' );
		}
		/* translators: %d: seats left. */
		return sprintf( _n( 'Only %d seat is left for this screening.', 'Only %d seats are left for this screening.', $left, 'nocturne-core' ), $left );
	}

	/**
	 * Campaign parameters, cleaned.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, string>
	 */
	public static function utm( array $input ): array {
		$utm = array();
		foreach ( self::UTM as $key ) {
			$value = is_string( $input[ $key ] ?? null ) ? mb_substr( sanitize_text_field( $input[ $key ] ), 0, 100 ) : '';
			if ( '' !== $value ) {
				$utm[ $key ] = $value;
			}
		}
		return $utm;
	}
}

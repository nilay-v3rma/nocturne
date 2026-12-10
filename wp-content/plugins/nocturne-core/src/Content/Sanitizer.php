<?php
/**
 * Field sanitising.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Turns untrusted field values into safe ones. Invalid values become empty.
 */
final class Sanitizer {

	private const TRAILER_HOSTS = array(
		'youtube.com',
		'www.youtube.com',
		'www.youtube-nocookie.com',
		'youtu.be',
		'vimeo.com',
		'player.vimeo.com',
	);

	/**
	 * Clean one value.
	 *
	 * @param mixed                $value Raw value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public static function clean( mixed $value, array $field ): string|int|bool {
		if ( 'toggle' === $field['type'] ) {
			return is_scalar( $value ) && (bool) rest_sanitize_boolean( $value );
		}

		$text = is_scalar( $value ) ? (string) $value : '';

		return match ( $field['type'] ) {
			'number'   => self::number( $text, $field['max'] ?? PHP_INT_MAX ),
			'films'    => self::number( $text, PHP_INT_MAX ),
			'select'   => array_key_exists( $text, $field['options'] ) ? $text : (string) $field['default'],
			'datetime' => self::datetime( $text ),
			'trailer'  => self::trailer( $text ),
			'links'    => self::https_url( $text ),
			default    => sanitize_text_field( $text ),
		};
	}

	/**
	 * Accept a whole number from 0 to a maximum.
	 *
	 * @param string $text Raw value.
	 * @param int    $max  Largest value allowed.
	 */
	private static function number( string $text, int $max ): int {
		$number = filter_var( $text, FILTER_VALIDATE_INT );
		return false === $number ? 0 : max( 0, min( $max, $number ) );
	}

	/**
	 * Accept a real local date and time, such as 2027-02-08T19:30.
	 *
	 * @param string $text Raw value.
	 */
	public static function datetime( string $text ): string {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', substr( $text, 0, 16 ) );
		// Round-tripping rejects overflow such as 31 February.
		return $date && $date->format( 'Y-m-d\TH:i' ) === substr( $text, 0, 16 ) ? $date->format( 'Y-m-d\TH:i' ) : '';
	}

	/**
	 * Accept an HTTPS link to an allowed video host.
	 *
	 * @param string $text Raw value.
	 */
	public static function trailer( string $text ): string {
		$url  = self::https_url( $text );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return in_array( $host, self::TRAILER_HOSTS, true ) ? $url : '';
	}

	/**
	 * Accept an HTTPS link without embedded credentials.
	 *
	 * @param string $text Raw value.
	 */
	private static function https_url( string $text ): string {
		$url   = esc_url_raw( trim( $text ), array( 'https' ) );
		$parts = wp_parse_url( $url );
		$valid = is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' ) && ! empty( $parts['host'] ) && ! isset( $parts['user'] );
		return $valid ? $url : '';
	}
}

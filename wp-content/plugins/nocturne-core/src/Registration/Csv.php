<?php
/**
 * CSV output.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

defined( 'ABSPATH' ) || exit;

/**
 * Makes values safe to open in a spreadsheet.
 */
final class Csv {

	/**
	 * Neutralise a value that a spreadsheet would run as a formula.
	 *
	 * @param string|int $value Value.
	 */
	public static function cell( string|int $value ): string {
		$value = str_replace( "\0", '', (string) $value );
		// Leading spaces are included because some programs trim them first.
		// Full-width forms are included because some treat them alike.
		return preg_match( '/\A[\s\x{FEFF}]*[=+\-@|%＝＋－＠]|\A[\t\r\n]/u', $value ) ? "'" . $value : $value;
	}

	/**
	 * Write one row.
	 *
	 * @param resource $stream Output stream.
	 * @param array    $values Values.
	 */
	public static function row( $stream, array $values ): void {
		fputcsv( $stream, array_map( array( self::class, 'cell' ), $values ), ',', '"', '' ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions, WordPress.WP.AlternativeFunctions -- Streams to the browser.
	}
}

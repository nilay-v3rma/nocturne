<?php
/**
 * Minimal WP_Error for unit tests, which run without WordPress.
 *
 * @package Nocturne\Core
 */

/**
 * Stand-in for WP_Error.
 */
class WP_Error {
	/**
	 * Store the error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	public function __construct( public string $code = '', public string $message = '' ) {}
}

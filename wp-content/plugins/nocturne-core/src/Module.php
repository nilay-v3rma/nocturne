<?php
/**
 * Module contract.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core;

defined( 'ABSPATH' ) || exit;

/**
 * A self-contained feature that attaches itself to WordPress hooks.
 */
interface Module {

	/**
	 * Attach hooks. Must not do any other work.
	 */
	public function register(): void;
}

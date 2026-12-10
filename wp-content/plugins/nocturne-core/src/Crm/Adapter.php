<?php
/**
 * CRM payload format.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Crm;

defined( 'ABSPATH' ) || exit;

/**
 * Formats and authenticates a request for one kind of CRM.
 *
 * To support another CRM, implement this and return it from the
 * "nocturne_crm_adapter" filter.
 */
interface Adapter {

	/**
	 * Build a request.
	 *
	 * @param array<string, mixed> $fields          Fields, already named for the CRM.
	 * @param string               $idempotency_key Same value on every retry.
	 * @return array{headers: array<string, string>, body: string}
	 */
	public function build( array $fields, string $idempotency_key ): array;
}

<?php
/**
 * Signed webhook.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Crm;

defined( 'ABSPATH' ) || exit;

/**
 * Sends JSON signed with HMAC-SHA256.
 *
 * The signature covers the timestamp and body, so a captured request cannot be
 * altered, and the receiver can refuse old ones.
 */
final class SignedWebhook implements Adapter {

	/**
	 * Set the shared secret.
	 *
	 * @param string $secret Shared secret.
	 */
	public function __construct( private readonly string $secret ) {}

	/**
	 * Build a request.
	 *
	 * @param array<string, mixed> $fields          Fields, already named for the CRM.
	 * @param string               $idempotency_key Same value on every retry.
	 * @return array{headers: array<string, string>, body: string}
	 */
	public function build( array $fields, string $idempotency_key ): array {
		$body      = (string) wp_json_encode( $fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$timestamp = (string) time();
		return array(
			'headers' => array(
				'Content-Type'         => 'application/json',
				'X-Nocturne-Timestamp' => $timestamp,
				'X-Nocturne-Signature' => 'v1=' . self::sign( $timestamp, $body, $this->secret ),
				'Idempotency-Key'      => $idempotency_key,
			),
			'body'    => $body,
		);
	}

	/**
	 * Sign a request.
	 *
	 * @param string $timestamp Unix time.
	 * @param string $body      Request body.
	 * @param string $secret    Shared secret.
	 */
	public static function sign( string $timestamp, string $body, string $secret ): string {
		return hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
	}
}

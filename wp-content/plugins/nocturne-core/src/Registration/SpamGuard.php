<?php
/**
 * Spam checks.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Security\RateLimiter;
use Nocturne\Core\Support\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Detects automated submissions.
 */
final class SpamGuard {

	public const HONEYPOT   = 'nct_leave_empty';
	public const TIME_TOKEN = 'nct_loaded';

	private const MIN_SECONDS = 2;

	/**
	 * A signed record of when the form was shown.
	 *
	 * @param int|null $time Time to sign; defaults to now.
	 */
	public static function time_token( ?int $time = null ): string {
		$time = $time ?? time();
		return $time . '.' . hash_hmac( 'sha256', "form|{$time}", wp_salt( 'nonce' ) );
	}

	/**
	 * Whether a submission looks automated.
	 *
	 * @param array<string, mixed> $input Unslashed input.
	 */
	public static function is_spam( array $input ): bool {
		if ( '' !== ( $input[ self::HONEYPOT ] ?? null ) ) {
			return true; 
			// Filled in, or missing altogether.
		}

		$token = is_string( $input[ self::TIME_TOKEN ] ?? null ) ? $input[ self::TIME_TOKEN ] : '';
		$time  = (int) strtok( $token, '.' );
		if ( ! hash_equals( self::time_token( $time ), $token ) ) {
			return true;
		}
		$age = time() - $time;
		return $age < self::MIN_SECONDS || $age > DAY_IN_SECONDS;
	}

	/**
	 * Whether the visitor and the email address are within their limits.
	 *
	 * @param string $email Email address.
	 */
	public static function within_limits( string $email ): bool {
		// Generous per address, because offices and campuses share one.
		return RateLimiter::allow( 'register-ip', RateLimiter::client_ip(), 30, HOUR_IN_SECONDS )
			&& RateLimiter::allow( 'register-email', $email, 8, HOUR_IN_SECONDS );
	}

	/**
	 * Public Turnstile key, or an empty string when Turnstile is off.
	 */
	public static function turnstile_key(): string {
		return '' === Config::get( 'NOCTURNE_TURNSTILE_SECRET' ) ? '' : Config::get( 'NOCTURNE_TURNSTILE_SITE_KEY' );
	}

	/**
	 * Check a Turnstile response. Always passes when Turnstile is off.
	 *
	 * @param string $response Response token.
	 */
	public static function passes_turnstile( string $response ): bool {
		if ( '' === self::turnstile_key() ) {
			return true;
		}
		if ( '' === $response ) {
			return false;
		}
		$result = wp_safe_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			array(
				'timeout' => 3,
				'body'    => array(
					'secret'   => Config::get( 'NOCTURNE_TURNSTILE_SECRET' ),
					'response' => $response,
				),
			)
		);
		$body   = json_decode( wp_remote_retrieve_body( $result ), true );
		return is_array( $body ) && true === ( $body['success'] ?? false );
	}
}

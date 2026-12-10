<?php
/**
 * HTTP security headers.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Module;
use Nocturne\Core\Registration\SpamGuard;
use Nocturne\Core\Support\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Sends security headers on every WordPress response.
 *
 * Public pages get a strict Content Security Policy (CSP): scripts need a nonce that
 * changes on each request. The admin gets a looser one because the editor needs inline scripts.
 */
final class Headers implements Module {

	/**
	 * Hosts that may play trailers.
	 */
	private const VIDEO = array( 'https://www.youtube-nocookie.com', 'https://player.vimeo.com' );

	/**
	 * This request's nonce.
	 *
	 * @var string
	 */
	private static string $nonce = '';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'send' ), 0 );
		// WordPress would otherwise replace our policy on admin and login pages with its own short one.
		add_action( 'admin_init', static fn() => remove_action( 'admin_init', 'send_frame_options_header' ), 0 );
		remove_action( 'login_init', 'send_frame_options_header' );
		add_filter( 'wp_script_attributes', array( $this, 'add_nonce' ) );
		add_filter( 'wp_inline_script_attributes', array( $this, 'add_nonce' ) );
	}

	/**
	 * Send the headers.
	 */
	public function send(): void {
		if ( headers_sent() || 'cli' === PHP_SAPI ) {
			return;
		}
		header_remove( 'X-Powered-By' );
		foreach ( self::all() as $name => $value ) {
			header( "{$name}: {$value}" );
		}
		header_register_callback( array( self::class, 'secure_cookies' ) );
	}

	/**
	 * Every header for this request.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$headers = array(
			'X-Content-Type-Options'       => 'nosniff',
			'X-Frame-Options'              => 'SAMEORIGIN',
			'Referrer-Policy'              => 'strict-origin-when-cross-origin',
			'Permissions-Policy'           => 'accelerometer=(), browsing-topics=(), camera=(), display-capture=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()',
			'Cross-Origin-Opener-Policy'   => 'same-origin',
			'Cross-Origin-Resource-Policy' => 'same-origin',
		);

		$hsts = self::hsts();
		if ( '' !== $hsts ) {
			$headers['Strict-Transport-Security'] = $hsts;
		}

		$mode = self::csp_mode();
		if ( 'off' !== $mode ) {
			$name             = 'report-only' === $mode ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
			$headers[ $name ] = self::policy( self::is_backend() );
		}
		return $headers;
	}

	/**
	 * Whether the policy is enforced: "enforce", "report-only" or "off".
	 */
	public static function csp_mode(): string {
		$mode = Config::get( 'NOCTURNE_CSP_MODE' );
		return in_array( $mode, array( 'report-only', 'off' ), true ) ? $mode : 'enforce';
	}

	/**
	 * HSTS value. Off in development, where it would block the self-signed certificate.
	 */
	public static function hsts(): string {
		if ( ! is_ssl() || 'local' === wp_get_environment_type() ) {
			return '';
		}
		// Starts at five minutes because browsers remember it. DEPLOYMENT.md explains when to raise it.
		$value = Config::get( 'NOCTURNE_HSTS' );
		return preg_match( '/^max-age=\d+(; includeSubDomains)?(; preload)?$/', $value ) ? $value : 'max-age=300';
	}

	/**
	 * Build the Content Security Policy.
	 *
	 * @param bool $backend Whether to build the looser admin policy.
	 */
	public static function policy( bool $backend ): string {
		$policy = array(
			'default-src'     => array( "'self'" ),
			'script-src'      => array( "'self'", "'nonce-" . self::nonce() . "'" ),
			// Blocks write style attributes, which cannot carry a nonce.
			'style-src'       => array( "'self'", "'unsafe-inline'" ),
			'img-src'         => array( "'self'", 'data:' ),
			'font-src'        => array( "'self'" ),
			'connect-src'     => array( "'self'" ),
			'frame-src'       => self::VIDEO,
			'object-src'      => array( "'none'" ),
			'base-uri'        => array( "'self'" ),
			'form-action'     => array( "'self'" ),
			'frame-ancestors' => array( "'self'" ),
		);
		if ( $backend ) {
			$policy['script-src'] = array( "'self'", "'unsafe-inline'", 'blob:' );
			$policy['worker-src'] = array( "'self'", 'blob:' );
			array_push( $policy['img-src'], 'blob:', 'https://s.w.org', 'https://ps.w.org' );
			$policy['font-src'][]  = 'data:';
			$policy['media-src']   = array( "'self'", 'blob:' );
			$policy['connect-src'] = array( "'self'", 'blob:', 'data:' );
			$policy['frame-src']   = array( "'self'", 'blob:', ...self::VIDEO );
			if ( is_admin() ) {
				// The media library and theme screens compile their templates with it.
				$policy['script-src'][] = "'unsafe-eval'";
			}
		} elseif ( '' !== SpamGuard::turnstile_key() ) {
			$policy['script-src'][] = 'https://challenges.cloudflare.com';
			$policy['frame-src'][]  = 'https://challenges.cloudflare.com';
		}

		if ( ! $backend && is_user_logged_in() ) {
			// The toolbar's icons.
			$policy['font-src'][] = 'data:';
		}

		/**
		 * Filters the Content Security Policy, for example to allow a page builder.
		 *
		 * @param array<string, list<string>> $policy  Sources by directive.
		 * @param bool                        $backend Whether this is wp-admin or the login page.
		 */
		$policy = apply_filters( 'nocturne_csp', $policy, $backend );

		$parts = array();
		foreach ( $policy as $directive => $sources ) {
			$parts[] = $directive . ' ' . implode( ' ', $sources );
		}
		return implode( '; ', $parts );
	}

	/**
	 * Add the nonce to a script WordPress prints.
	 *
	 * @param array<string, mixed> $attributes Script attributes.
	 * @return array<string, mixed>
	 */
	public function add_nonce( array $attributes ): array {
		if ( ! self::is_backend() ) {
			$attributes['nonce'] = self::nonce();
		}
		return $attributes;
	}

	/**
	 * Add SameSite=Lax, HttpOnly and Secure to cookies that lack them.
	 */
	public static function secure_cookies(): void {
		$cookies = array_filter( headers_list(), static fn( $header ) => 0 === stripos( $header, 'Set-Cookie:' ) );
		if ( ! $cookies ) {
			return;
		}
		header_remove( 'Set-Cookie' );
		foreach ( $cookies as $cookie ) {
			header( self::secure_cookie( $cookie, is_ssl() ), false );
		}
	}

	/**
	 * Add missing attributes to one Set-Cookie header.
	 *
	 * @param string $cookie Header line.
	 * @param bool   $ssl    Whether the page was served over HTTPS.
	 */
	public static function secure_cookie( string $cookie, bool $ssl ): string {
		$wanted = array( 'SameSite' => 'SameSite=Lax' );
		// The admin reads its own settings cookie with JavaScript.
		if ( ! preg_match( '/^Set-Cookie:\s*wp-settings-/i', $cookie ) ) {
			$wanted['HttpOnly'] = 'HttpOnly';
		}
		if ( $ssl ) {
			$wanted['Secure'] = 'Secure';
		}
		foreach ( $wanted as $name => $attribute ) {
			if ( ! preg_match( "/;\s*{$name}\b/i", $cookie ) ) {
				$cookie .= '; ' . $attribute;
			}
		}
		return $cookie;
	}

	/**
	 * Whether this is wp-admin or the login page.
	 */
	private static function is_backend(): bool {
		return is_admin() || is_login();
	}

	/**
	 * This request's nonce.
	 */
	private static function nonce(): string {
		if ( '' === self::$nonce ) {
			self::$nonce = base64_encode( random_bytes( 16 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSP requires base64.
		}
		return self::$nonce;
	}
}

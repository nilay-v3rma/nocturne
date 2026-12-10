<?php
/**
 * Login protection.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Lockouts, neutral error messages, password rules and session length.
 */
final class LoginProtection implements Module {

	public const PER_ACCOUNT = 5;
	public const PER_IP      = 20;
	public const WINDOW      = 15 * 60;

	private const RESETS_PER_HOUR = 5;
	private const SESSION         = 8 * 3600;
	private const MIN_PASSWORD    = 12;

	/**
	 * WordPress errors that reveal whether an account exists.
	 */
	private const REVEALING = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo', 'invalid_application_credentials' );

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		// After WordPress (20) and Two Factor (31) have decided.
		add_filter( 'authenticate', array( $this, 'guard' ), 99, 2 );
		add_action( 'wp_login_failed', array( $this, 'count_failure' ) );
		add_action( 'wp_login', array( $this, 'forget_failures' ) );
		add_action( 'lostpassword_post', array( $this, 'limit_resets' ) );
		add_filter( 'lostpassword_errors', array( $this, 'hide_reset_errors' ), 99, 2 );
		add_filter( 'auth_cookie_expiration', static fn() => self::SESSION, 99 );
		add_action( 'user_profile_update_errors', array( $this, 'check_profile_password' ), 10, 3 );
		add_action( 'validate_password_reset', array( $this, 'check_reset_password' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'check_api_password' ), 10, 3 );
	}

	/**
	 * Refuse locked-out sign-ins and make failures look alike.
	 *
	 * @param mixed $user     User, error or null.
	 * @param mixed $username Username or email entered.
	 * @return mixed
	 */
	public function guard( $user, $username ) {
		if ( '' !== (string) $username && self::locked( (string) $username ) ) {
			// A correct password gets this too, so guessing cannot continue.
			return new \WP_Error( 'nocturne_locked', __( 'Too many attempts. Please wait 15 minutes and try again.', 'nocturne-core' ) );
		}
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), self::REVEALING ) ) {
			return new \WP_Error( 'nocturne_login_failed', __( 'Those details are not right. Check them and try again.', 'nocturne-core' ) );
		}
		return $user;
	}

	/**
	 * Count a failed sign-in.
	 *
	 * @param string $username Username or email entered.
	 */
	public function count_failure( string $username ): void {
		if ( self::locked( $username ) ) {
			// Already refused, so there is nothing new to count or log.
			return;
		}
		$ip = RateLimiter::client_ip();
		RateLimiter::allow( 'login_ip', $ip, self::PER_IP, self::WINDOW );
		RateLimiter::allow( 'login', self::key( $username ), self::PER_ACCOUNT, self::WINDOW );
		// The entered name is not logged: people sometimes type passwords there.
		$user = self::find( $username );
		AuditLog::record( 'login_failed', $user ? "account {$user->ID}" : 'unknown account', 0 );
		if ( self::locked( $username ) ) {
			AuditLog::record( 'login_locked', $user ? "account {$user->ID}" : 'unknown account', 0 );
		}
	}

	/**
	 * Clear the account counter after a correct password.
	 *
	 * @param string $username Username.
	 */
	public function forget_failures( string $username ): void {
		RateLimiter::clear( 'login', self::key( $username ) );
	}

	/**
	 * Whether this account and address are locked.
	 *
	 * Locks apply per address, so an attacker cannot lock a real user out from elsewhere.
	 *
	 * @param string $username Username or email entered.
	 */
	public static function locked( string $username ): bool {
		return RateLimiter::hits( 'login_ip', RateLimiter::client_ip() ) >= self::PER_IP
			|| RateLimiter::hits( 'login', self::key( $username ) ) >= self::PER_ACCOUNT;
	}

	/**
	 * Rate limit key. A username and its email address share one counter.
	 *
	 * @param string $username Username or email entered.
	 */
	private static function key( string $username ): string {
		$user = self::find( $username );
		return RateLimiter::client_ip() . '|' . ( $user ? $user->ID : $username );
	}

	/**
	 * The account being signed in to.
	 *
	 * @param string $username Username or email entered.
	 */
	private static function find( string $username ): ?\WP_User {
		$user = get_user_by( 'login', $username );
		if ( ! $user ) {
			$user = get_user_by( 'email', $username );
		}
		return $user ? $user : null;
	}

	/**
	 * Limit password reset requests.
	 *
	 * @param \WP_Error $errors Errors.
	 */
	public function limit_resets( \WP_Error $errors ): void {
		if ( ! RateLimiter::allow( 'password_reset', RateLimiter::client_ip(), self::RESETS_PER_HOUR, HOUR_IN_SECONDS ) ) {
			$errors->add( 'nocturne_reset_limit', __( 'Too many requests. Please try again in an hour.', 'nocturne-core' ) );
		}
	}

	/**
	 * Show the normal confirmation even when no account matches.
	 *
	 * @param mixed $errors Errors.
	 * @param mixed $user   Matching user, or false.
	 * @return mixed
	 */
	public function hide_reset_errors( $errors, $user ) {
		$codes = is_wp_error( $errors ) ? $errors->get_error_codes() : array();
		if ( ! $user && ! array_diff( $codes, self::REVEALING ) && did_action( 'login_init' ) ) {
			wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
			exit;
		}
		return $errors;
	}

	/**
	 * What is wrong with a password, or an empty string.
	 *
	 * @param string $password Password.
	 * @param string $username Username.
	 * @param string $email    Email address.
	 */
	public static function password_problem( string $password, string $username = '', string $email = '' ): string {
		if ( mb_strlen( $password ) < self::MIN_PASSWORD ) {
			/* translators: %d: number of characters. */
			return sprintf( __( 'Use a password of at least %d characters.', 'nocturne-core' ), self::MIN_PASSWORD );
		}
		foreach ( array( $username, strstr( $email, '@', true ), 'nocturne', 'password' ) as $word ) {
			if ( is_string( $word ) && mb_strlen( $word ) > 3 && false !== mb_stripos( $password, $word ) ) {
				return __( 'Use a password that does not contain your name, "password" or the site name.', 'nocturne-core' );
			}
		}
		if ( count( array_unique( mb_str_split( $password ) ) ) < 5 ) {
			return __( 'Use a password with more variety.', 'nocturne-core' );
		}
		return '';
	}

	/**
	 * Check a password set on a profile screen.
	 *
	 * @param \WP_Error $errors Errors.
	 * @param bool      $update Whether this is an existing user.
	 * @param \stdClass $user   User data.
	 */
	public function check_profile_password( \WP_Error $errors, bool $update, \stdClass $user ): void {
		if ( ! empty( $user->user_pass ) ) {
			$problem = self::password_problem( $user->user_pass, $user->user_login ?? '', $user->user_email ?? '' );
			if ( '' !== $problem ) {
				$errors->add( 'nocturne_password', $problem, array( 'form-field' => 'pass1' ) );
			}
		}
	}

	/**
	 * Check a password set through a reset link.
	 *
	 * @param \WP_Error $errors Errors.
	 * @param mixed     $user   User or error.
	 */
	public function check_reset_password( \WP_Error $errors, $user ): void {
		// WordPress has checked the reset key by now. Passwords must not be altered by sanitising.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password = isset( $_POST['pass1'] ) && is_string( $_POST['pass1'] ) ? wp_unslash( $_POST['pass1'] ) : '';
		if ( '' !== $password && $user instanceof \WP_User ) {
			$problem = self::password_problem( $password, $user->user_login, $user->user_email );
			if ( '' !== $problem ) {
				$errors->add( 'nocturne_password', $problem );
			}
		}
	}

	/**
	 * Check a password set through the REST API.
	 *
	 * @param mixed            $response Earlier response.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function check_api_password( $response, $handler, \WP_REST_Request $request ) {
		if ( ! str_starts_with( $request->get_route(), '/wp/v2/users' ) || ! is_string( $request['password'] ) ) {
			return $response;
		}
		$problem = self::password_problem( $request['password'], (string) $request['username'], (string) $request['email'] );
		return '' === $problem ? $response : new \WP_Error( 'nocturne_password', $problem, array( 'status' => 400 ) );
	}
}

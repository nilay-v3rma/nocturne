<?php
/**
 * Form submissions.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Receives the public forms.
 */
final class FormHandler implements Module {

	public const ACTION = 'nocturne_register';
	public const NONCE  = 'nocturne_nonce';

	/**
	 * Version of the privacy policy people agree to. Change it when the policy changes.
	 */
	public const POLICY_VERSION = '2026-12';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Handle a submission, then redirect so that reloading does not resubmit.
	 */
	public function handle(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( $_SERVER['REQUEST_METHOD'] ) : '';
		$type   = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( strtok( $_SERVER['CONTENT_TYPE'], ';' ) ) ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Sanitised on this line.
		if ( 'post' !== $method ) {
			wp_die( esc_html__( 'This address only accepts form submissions.', 'nocturne-core' ), '', array( 'response' => 405 ) );
		}
		if ( ! in_array( $type, array( 'application/x-www-form-urlencoded', 'multipart/form-data' ), true ) ) {
			wp_die( esc_html__( 'Unsupported content type.', 'nocturne-core' ), '', array( 'response' => 415 ) );
		}

		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- Verified in process().
		$result = self::process( $input );
		$token  = bin2hex( random_bytes( 16 ) );
		set_transient( 'nct_form_' . $token, $result, 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'form', $token, self::return_url( $input ) ) . '#nct-form-' . $result['kind'], 303 );
		exit;
	}

	/**
	 * Check and save a submission.
	 *
	 * @param array<string, mixed> $input Unslashed input.
	 * @return array{ok: bool, kind: string, errors: array<string, string>, values: array<string, string>}
	 */
	public static function process( array $input ): array {
		list( $data, $errors ) = Validator::validate( $input );

		$result = static fn( array $problems ): array => array(
			'ok'     => ! $problems,
			'kind'   => $data['kind'],
			'errors' => $problems,
			// Returned so that people do not have to type everything again.
			'values' => ! $problems ? array() : array(
				'name'      => $data['name'],
				'email'     => mb_substr( $data['email'], 0, 190 ),
				'phone'     => mb_substr( $data['phone'], 0, 24 ),
				'seats'     => (string) $data['seats'],
				'screening' => (string) $data['screening_id'],
			),
		);

		$nonce = $input[ self::NONCE ] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return $result( array( 'form' => __( 'This form had been open for too long. Please send it again.', 'nocturne-core' ) ) );
		}
		if ( SpamGuard::is_spam( $input ) ) {
			return $result( array( 'form' => __( 'We could not accept that. Please wait a few seconds and send it again.', 'nocturne-core' ) ) );
		}
		if ( ! SpamGuard::within_limits( $data['email'] ) ) {
			return $result( array( 'form' => __( 'Too many attempts. Please try again in an hour.', 'nocturne-core' ) ) );
		}
		if ( $errors ) {
			return $result( $errors );
		}
		$turnstile = $input['cf-turnstile-response'] ?? '';
		if ( ! SpamGuard::passes_turnstile( is_string( $turnstile ) ? $turnstile : '' ) ) {
			return $result( array( 'form' => __( 'The spam check did not finish. Please try again.', 'nocturne-core' ) ) );
		}

		$data['policy_version'] = self::POLICY_VERSION;
		list( $outcome, $id )   = Repository::save( $data, (int) get_post_meta( $data['screening_id'], 'nct_capacity', true ) );

		if ( Repository::CREATED === $outcome ) {
			// Only the ID is queued, so no personal data sits in the cron option.
			wp_schedule_single_event( time(), Confirmation::HOOK, array( $id ) );
			/**
			 * Fires after a new registration is saved.
			 *
			 * @param int $id Registration ID.
			 */
			do_action( 'nocturne_registered', $id );
		}

		return match ( $outcome ) {
			// A duplicate looks the same, so the form cannot reveal who has registered.
			Repository::CREATED, Repository::DUPLICATE => $result( array() ),
			Repository::FULL => $result( array( 'seats' => Validator::full_message( \Nocturne\Core\Content\Screenings::seats_left( $data['screening_id'] ) ) ) ),
			default          => $result( array( 'form' => __( 'Something went wrong on our side. Please try again.', 'nocturne-core' ) ) ),
		};
	}

	/**
	 * Result stored for this page view, if any. It can be read once.
	 *
	 * @param string $kind Form kind.
	 * @return array{ok: bool, kind: string, errors: array<string, string>, values: array<string, string>}|null
	 */
	public static function result( string $kind ): ?array {
		static $cache = array();
		$token        = isset( $_GET['form'] ) && is_string( $_GET['form'] ) ? sanitize_key( $_GET['form'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Random one-use token.
		if ( 1 !== preg_match( '/\A[0-9a-f]{32}\z/', $token ) ) {
			return null;
		}
		if ( ! array_key_exists( $token, $cache ) ) {
			$stored          = get_transient( 'nct_form_' . $token );
			$cache[ $token ] = is_array( $stored ) ? $stored : null;
			delete_transient( 'nct_form_' . $token );
		}
		return ( $cache[ $token ]['kind'] ?? '' ) === $kind ? $cache[ $token ] : null;
	}

	/**
	 * Page to go back to, limited to this site.
	 *
	 * @param array<string, mixed> $input Input.
	 */
	private static function return_url( array $input ): string {
		$page = filter_var( $input['page'] ?? 0, FILTER_VALIDATE_INT );
		$url  = $page ? get_permalink( $page ) : false;
		return $url ? $url : home_url( '/register/' );
	}
}

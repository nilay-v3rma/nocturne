<?php
/**
 * Mandatory two-factor login.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Requires everyone who can edit the site to set up two-factor login.
 *
 * The Two Factor plugin does the authentication. This class makes it compulsory.
 */
final class TwoFactor implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_filter( 'two_factor_providers', array( $this, 'remove_email' ) );
		add_action( 'admin_init', array( $this, 'require_setup' ), 0 );
		add_filter( 'rest_pre_dispatch', array( $this, 'require_setup_for_api' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Remove emailed codes, which are only as safe as the mailbox.
	 *
	 * @param array<string, mixed> $providers Login methods.
	 * @return array<string, mixed>
	 */
	public function remove_email( array $providers ): array {
		unset( $providers['Two_Factor_Email'] );
		return $providers;
	}

	/**
	 * Whether a user must use two-factor login.
	 *
	 * @param int|\WP_User $user User.
	 */
	public static function required( int|\WP_User $user ): bool {
		return user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_options' );
	}

	/**
	 * Whether the Two Factor plugin is running.
	 */
	public static function available(): bool {
		return class_exists( 'Two_Factor_Core' );
	}

	/**
	 * Whether a user still has to set it up.
	 *
	 * @param int $user_id User ID.
	 */
	public static function pending( int $user_id ): bool {
		return $user_id > 0 && self::available() && self::required( $user_id ) && ! \Two_Factor_Core::is_user_using_two_factor( $user_id );
	}

	/**
	 * Send the user to their profile until two-factor login is set up.
	 */
	public function require_setup(): void {
		global $pagenow;
		// WP-CLI runs some commands as an admin page. It needs server access anyway.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		if ( 'profile.php' === $pagenow || ! self::pending( get_current_user_id() ) ) {
			return;
		}
		if ( wp_doing_ajax() || 'admin-post.php' === $pagenow ) {
			wp_die( esc_html__( 'Set up two-factor login first.', 'nocturne-core' ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( admin_url( 'profile.php#two-factor-options' ) );
		exit;
	}

	/**
	 * Allow only the set-up API until two-factor login is set up.
	 *
	 * @param mixed            $result  Earlier result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function require_setup_for_api( $result, \WP_REST_Server $server, \WP_REST_Request $request ) {
		if ( ! str_starts_with( $request->get_route(), '/two-factor/1.0/' ) && self::pending( get_current_user_id() ) ) {
			return new \WP_Error( 'nocturne_two_factor', __( 'Set up two-factor login first.', 'nocturne-core' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Explain what to do.
	 */
	public function notice(): void {
		if ( ! self::available() && current_user_can( 'manage_options' ) ) {
			wp_admin_notice( __( '<strong>Two-factor login is off.</strong> Activate the Two Factor plugin.', 'nocturne-core' ), array( 'type' => 'error' ) );
		} elseif ( self::pending( get_current_user_id() ) ) {
			wp_admin_notice(
				__( '<strong>One step before you start:</strong> set up two-factor login. Scroll to “Two-Factor Options”, turn on “Authenticator App”, scan the code with an app on your phone, and save. Then create recovery codes in case you lose your phone.', 'nocturne-core' ),
				array( 'type' => 'warning' )
			);
		}
	}
}

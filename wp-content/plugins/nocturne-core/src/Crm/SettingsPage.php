<?php
/**
 * CRM settings screen.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Crm;

use Nocturne\Core\Module;
use Nocturne\Core\Security\AuditLog;
use Nocturne\Core\Support\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Settings > Nocturne CRM.
 */
final class SettingsPage implements Module {

	private const PAGE = 'nocturne-crm';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'settings' ) );
		add_action( 'admin_post_nocturne_crm_test', array( $this, 'test' ) );
		add_action( 'update_option_' . Settings::OPTION, static fn() => AuditLog::record( 'crm_settings_changed' ) );
	}

	/**
	 * Add the menu item.
	 */
	public function menu(): void {
		add_options_page( __( 'Nocturne CRM', 'nocturne-core' ), __( 'Nocturne CRM', 'nocturne-core' ), 'manage_options', self::PAGE, array( $this, 'screen' ) );
	}

	/**
	 * Register the option. WordPress checks the nonce and capability on save.
	 */
	public function settings(): void {
		register_setting(
			self::PAGE,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
				'autoload'          => false,
			)
		);
	}

	/**
	 * Print the screen.
	 */
	public function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$name   = Settings::OPTION;
		$locked = static fn( string $key ): string => '' === Config::get( $key ) ? '' : ' disabled';
		$note   = static function ( string $key ): void {
			if ( '' !== Config::get( $key ) ) {
				echo '<p class="description">' . esc_html__( 'Set on the server, so it cannot be changed here.', 'nocturne-core' ) . '</p>';
			}
		};

		echo '<div class="wrap"><h1>' . esc_html__( 'Nocturne CRM', 'nocturne-core' ) . '</h1>';
		echo '<p>' . esc_html__( 'New registrations are sent to your CRM automatically. If the CRM is unavailable, they wait here and are tried again.', 'nocturne-core' ) . '</p>';

		$result = get_transient( 'nct_crm_test_' . get_current_user_id() );
		if ( is_array( $result ) ) {
			delete_transient( 'nct_crm_test_' . get_current_user_id() );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', $result['ok'] ? 'success' : 'error', esc_html( $result['message'] ) );
		}

		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<table class="form-table" role="presentation">';

		printf( '<tr><th scope="row">%s</th><td><label><input type="checkbox" name="%s[enabled]" value="1"%s%s> %s</label>', esc_html__( 'Sending', 'nocturne-core' ), esc_attr( $name ), checked( Settings::enabled(), true, false ), esc_attr( $locked( 'NOCTURNE_CRM_ENABLED' ) ), esc_html__( 'Send new registrations to the CRM', 'nocturne-core' ) );
		$note( 'NOCTURNE_CRM_ENABLED' );
		printf( '</td></tr><tr><th scope="row"><label for="nct-url">%s</label></th><td><input type="url" class="regular-text" id="nct-url" name="%s[url]" value="%s"%s>', esc_html__( 'CRM address', 'nocturne-core' ), esc_attr( $name ), esc_attr( Settings::url() ), esc_attr( $locked( 'NOCTURNE_CRM_URL' ) ) );
		$note( 'NOCTURNE_CRM_URL' );
		printf( '</td></tr><tr><th scope="row"><label for="nct-secret">%s</label></th><td><input type="password" class="regular-text" id="nct-secret" name="%s[secret]" value="" autocomplete="new-password"%s>', esc_html__( 'Shared secret', 'nocturne-core' ), esc_attr( $name ), esc_attr( $locked( 'NOCTURNE_CRM_SECRET' ) ) );
		echo '<p class="description">' . ( '' === Settings::secret() ? esc_html__( 'Not set yet.', 'nocturne-core' ) : esc_html__( 'A secret is saved. It is never shown. Leave this empty to keep it.', 'nocturne-core' ) ) . '</p>';
		$note( 'NOCTURNE_CRM_SECRET' );
		printf( '</td></tr><tr><th scope="row"><label for="nct-retention">%s</label></th><td><input type="number" min="0" max="3650" id="nct-retention" name="%s[retention]" value="%d"> %s<p class="description">%s</p></td></tr></table>', esc_html__( 'Keep registrations for', 'nocturne-core' ), esc_attr( $name ), (int) Settings::retention(), esc_html__( 'days', 'nocturne-core' ), esc_html__( 'Older registrations are deleted automatically. Use 0 to keep them forever.', 'nocturne-core' ) );

		echo '<h2>' . esc_html__( 'Field names', 'nocturne-core' ) . '</h2><p>' . esc_html__( 'What the CRM calls each piece of information. Leave one empty to stop sending it.', 'nocturne-core' ) . '</p><table class="form-table" role="presentation">';
		foreach ( Settings::map() as $ours => $theirs ) {
			if ( isset( Settings::FIELDS[ $ours ] ) ) {
				printf( '<tr><th scope="row"><label for="nct-map-%1$s"><code>%1$s</code></label></th><td><input type="text" id="nct-map-%1$s" name="%2$s[map][%1$s]" value="%3$s"></td></tr>', esc_attr( $ours ), esc_attr( $name ), esc_attr( $theirs ) );
			}
		}
		echo '</table>';
		submit_button();
		echo '</form><h2>' . esc_html__( 'Test the connection', 'nocturne-core' ) . '</h2>';
		printf( '<form method="post" action="%s"><input type="hidden" name="action" value="nocturne_crm_test">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( 'nocturne_crm_test' );
		submit_button( __( 'Send a test message', 'nocturne-core' ), 'secondary' );
		echo '</form></div>';
	}

	/**
	 * Send a test message containing no personal data.
	 */
	public function test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nocturne-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nocturne_crm_test' );

		$response = Dispatcher::send( array( 'test' => true ), wp_generate_uuid4() );
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$ok       = $code >= 200 && $code < 300;
		$message  = match ( true ) {
			$ok                      => __( 'The CRM accepted the test message.', 'nocturne-core' ),
			is_wp_error( $response ) => $response->get_error_message(),
			/* translators: %d: HTTP status code. */
			default                  => sprintf( __( 'The CRM refused the test message (HTTP %d).', 'nocturne-core' ), $code ),
		};
		set_transient( 'nct_crm_test_' . get_current_user_id(), compact( 'ok', 'message' ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}
}

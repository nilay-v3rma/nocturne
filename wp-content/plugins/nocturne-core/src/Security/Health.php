<?php
/**
 * Security Health screen.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Crm\Dispatcher;
use Nocturne\Core\Crm\Settings;
use Nocturne\Core\Module;
use Nocturne\Core\Registration\SpamGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Tools > Security Health: the state of each control, and recent security events.
 */
final class Health implements Module {

	private const PAGE = 'nocturne-health';

	private const OK   = 'ok';
	private const WARN = 'warn';
	private const BAD  = 'bad';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
	}

	/**
	 * Add the menu item.
	 */
	public function menu(): void {
		add_management_page( __( 'Security Health', 'nocturne-core' ), __( 'Security Health', 'nocturne-core' ), 'manage_options', self::PAGE, array( $this, 'screen' ) );
	}

	/**
	 * Print the screen.
	 */
	public function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$labels = array(
			self::OK   => __( 'Good', 'nocturne-core' ),
			self::WARN => __( 'Check', 'nocturne-core' ),
			self::BAD  => __( 'Fix now', 'nocturne-core' ),
		);
		$icons  = array(
			self::OK   => 'yes-alt',
			self::WARN => 'warning',
			self::BAD  => 'dismiss',
		);

		echo '<div class="wrap"><h1>' . esc_html__( 'Security Health', 'nocturne-core' ) . '</h1>';
		echo '<p>' . esc_html__( 'This page checks the site’s settings. It does not check web server rules or scan for malware.', 'nocturne-core' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Status', 'nocturne-core' ) . '</th><th scope="col">' . esc_html__( 'Control', 'nocturne-core' ) . '</th><th scope="col">' . esc_html__( 'Details', 'nocturne-core' ) . '</th></tr></thead><tbody>';
		foreach ( self::checks() as list( $label, $status, $detail ) ) {
			printf(
				'<tr><td><span class="dashicons dashicons-%s" aria-hidden="true"></span> %s</td><th scope="row">%s</th><td>%s</td></tr>',
				esc_attr( $icons[ $status ] ),
				esc_html( $labels[ $status ] ),
				esc_html( $label ),
				esc_html( $detail )
			);
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Recent events', 'nocturne-core' ) . '</h2>';
		echo '<p>' . esc_html__( 'Times are in UTC. Events from the same address share a source code; the address itself is not stored.', 'nocturne-core' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Time', 'nocturne-core' ) . '</th><th scope="col">' . esc_html__( 'Event', 'nocturne-core' ) . '</th><th scope="col">' . esc_html__( 'User', 'nocturne-core' ) . '</th><th scope="col">' . esc_html__( 'Details', 'nocturne-core' ) . '</th><th scope="col">' . esc_html__( 'Source', 'nocturne-core' ) . '</th></tr></thead><tbody>';
		$events = AuditLog::latest( 50 );
		foreach ( $events as $event ) {
			$user = $event->user_id ? get_userdata( (int) $event->user_id ) : false;
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><code>%s</code></td></tr>',
				esc_html( $event->created_at ),
				esc_html( ucfirst( str_replace( '_', ' ', $event->event ) ) ),
				esc_html( $user ? $user->user_login : '' ),
				esc_html( $event->detail ),
				esc_html( substr( $event->ip_hash, 0, 8 ) )
			);
		}
		if ( ! $events ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No events yet.', 'nocturne-core' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Run every check.
	 *
	 * @return list<array{string, string, string}> Label, status and detail.
	 */
	public static function checks(): array {
		return array(
			self::two_factor(),
			self::result( __( 'HTTPS', 'nocturne-core' ), is_ssl() && str_starts_with( home_url(), 'https:' ), self::BAD, __( 'All pages use HTTPS.', 'nocturne-core' ), __( 'The site address does not use HTTPS.', 'nocturne-core' ) ),
			self::hsts(),
			self::csp(),
			self::result( __( 'Login lockout', 'nocturne-core' ), self::class_active( LoginProtection::class ), self::BAD, __( 'Five wrong passwords lock the account for 15 minutes from that address.', 'nocturne-core' ), __( 'Lockout is off.', 'nocturne-core' ) ),
			self::result( __( 'Application passwords', 'nocturne-core' ), ! wp_is_application_passwords_available(), self::BAD, __( 'Off, because they bypass two-factor login.', 'nocturne-core' ), __( 'On. Another plugin has enabled them.', 'nocturne-core' ) ),
			self::result( __( 'XML-RPC', 'nocturne-core' ), ! apply_filters( 'xmlrpc_enabled', true ), self::BAD, __( 'Off.', 'nocturne-core' ), __( 'On. Another plugin has enabled it.', 'nocturne-core' ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
			self::result( __( 'File editing', 'nocturne-core' ), defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT, self::BAD, __( 'Code cannot be edited from the admin.', 'nocturne-core' ), __( 'Set DISALLOW_FILE_EDIT in wp-config.php.', 'nocturne-core' ) ),
			self::result( __( 'Installing plugins', 'nocturne-core' ), ! wp_is_file_mod_allowed( 'nocturne_health' ), self::WARN, __( 'Locked. Updates are done by deployment.', 'nocturne-core' ), __( 'Allowed. Set DISALLOW_FILE_MODS on a live site.', 'nocturne-core' ) ),
			self::debug(),
			self::salts(),
			self::table_prefix(),
			self::config_file(),
			self::updates(),
			self::crm(),
			self::cron(),
			self::result( __( 'Form bot check', 'nocturne-core' ), '' !== SpamGuard::turnstile_key(), self::OK, __( 'Turnstile is on, as well as the built-in checks.', 'nocturne-core' ), __( 'Built-in checks only. Turnstile is optional.', 'nocturne-core' ) ),
		);
	}

	/**
	 * Build one result.
	 *
	 * @param string $label Control name.
	 * @param bool   $pass  Whether it passes.
	 * @param string $fail  Status when it does not.
	 * @param string $good  Detail when it passes.
	 * @param string $bad   Detail when it does not.
	 * @return array{string, string, string}
	 */
	private static function result( string $label, bool $pass, string $fail, string $good, string $bad ): array {
		return array( $label, $pass ? self::OK : $fail, $pass ? $good : $bad );
	}

	/**
	 * Whether a module's sign-in hook is attached.
	 *
	 * @param string $module Class name.
	 */
	private static function class_active( string $module ): bool {
		global $wp_filter;
		foreach ( $wp_filter['authenticate']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof $module ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether everyone who must use two-factor login does.
	 *
	 * @return array{string, string, string}
	 */
	private static function two_factor(): array {
		$label = __( 'Two-factor login', 'nocturne-core' );
		if ( ! TwoFactor::available() ) {
			return array( $label, self::BAD, __( 'The Two Factor plugin is not active.', 'nocturne-core' ) );
		}
		$pending = 0;
		foreach ( get_users( array( 'fields' => 'ID' ) ) as $id ) {
			$pending += TwoFactor::pending( (int) $id ) ? 1 : 0;
		}
		return self::result(
			$label,
			0 === $pending,
			self::WARN,
			__( 'Everyone who can edit the site uses it.', 'nocturne-core' ),
			/* translators: %d: number of people. */
			sprintf( _n( '%d person has not set it up. They cannot use the admin until they do.', '%d people have not set it up. They cannot use the admin until they do.', $pending, 'nocturne-core' ), $pending )
		);
	}

	/**
	 * HSTS state.
	 *
	 * @return array{string, string, string}
	 */
	private static function hsts(): array {
		$value = Headers::hsts();
		preg_match( '/max-age=(\d+)/', $value, $match );
		/* translators: %s: header value. */
		$detail = '' === $value ? __( 'Off in development.', 'nocturne-core' ) : sprintf( __( 'Current value: %s. See DEPLOYMENT.md before raising it.', 'nocturne-core' ), $value );
		return array( __( 'HTTPS lock-in (HSTS)', 'nocturne-core' ), (int) ( $match[1] ?? 0 ) >= YEAR_IN_SECONDS ? self::OK : self::WARN, $detail );
	}

	/**
	 * Content Security Policy state.
	 *
	 * @return array{string, string, string}
	 */
	private static function csp(): array {
		return self::result( __( 'Content Security Policy', 'nocturne-core' ), 'enforce' === Headers::csp_mode(), self::WARN, __( 'Enforced.', 'nocturne-core' ), __( 'Not enforced. Remove NOCTURNE_CSP_MODE.', 'nocturne-core' ) );
	}

	/**
	 * Debug settings.
	 *
	 * @return array{string, string, string}
	 */
	private static function debug(): array {
		$label = __( 'Error messages', 'nocturne-core' );
		if ( WP_DEBUG && WP_DEBUG_DISPLAY ) {
			return array( $label, self::BAD, __( 'Errors are shown to visitors.', 'nocturne-core' ) );
		}
		$log = WP_DEBUG && WP_DEBUG_LOG ? (string) ini_get( 'error_log' ) : '';
		if ( '' !== $log && str_starts_with( wp_normalize_path( $log ), wp_normalize_path( ABSPATH ) ) ) {
			return array( $label, self::BAD, __( 'The error log is inside the public folder.', 'nocturne-core' ) );
		}
		return self::result( $label, ! WP_DEBUG || 'production' !== wp_get_environment_type(), self::WARN, __( 'Hidden from visitors.', 'nocturne-core' ), __( 'Hidden, but WP_DEBUG is on for a live site.', 'nocturne-core' ) );
	}

	/**
	 * Secret keys.
	 *
	 * @return array{string, string, string}
	 */
	private static function salts(): array {
		$values = array();
		foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $name ) {
			foreach ( array( 'KEY', 'SALT' ) as $type ) {
				$values[] = defined( "{$name}_{$type}" ) ? (string) constant( "{$name}_{$type}" ) : '';
			}
		}
		$strong = array_filter( $values, static fn( $value ) => strlen( $value ) >= 32 && ! str_contains( $value, 'unique phrase' ) );
		return self::result( __( 'Secret keys', 'nocturne-core' ), 8 === count( array_unique( $strong ) ), self::BAD, __( 'All eight are set and different.', 'nocturne-core' ), __( 'Some are missing, short or repeated.', 'nocturne-core' ) );
	}

	/**
	 * Database table prefix.
	 *
	 * @return array{string, string, string}
	 */
	private static function table_prefix(): array {
		global $wpdb;
		return self::result( __( 'Table prefix', 'nocturne-core' ), 'wp_' !== $wpdb->prefix, self::WARN, __( 'Not the default.', 'nocturne-core' ), __( 'The default, wp_. This matters little.', 'nocturne-core' ) );
	}

	/**
	 * Permissions of wp-config.php.
	 *
	 * @return array{string, string, string}
	 */
	private static function config_file(): array {
		$label = __( 'wp-config.php', 'nocturne-core' );
		$file  = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		$mode  = file_exists( $file ) ? fileperms( $file ) : false;
		if ( false === $mode ) {
			return array( $label, self::WARN, __( 'Could not be checked.', 'nocturne-core' ) );
		}
		/* translators: %s: file mode such as 640. */
		return self::result( $label, ! ( $mode & 0007 ), self::WARN, __( 'Not readable by other users on the server.', 'nocturne-core' ), sprintf( __( 'Its mode is %s. Change it to 640 or 600.', 'nocturne-core' ), decoct( $mode & 0777 ) ) );
	}

	/**
	 * Pending updates.
	 *
	 * @return array{string, string, string}
	 */
	private static function updates(): array {
		$data  = wp_get_update_data();
		$total = (int) ( $data['counts']['total'] ?? 0 );
		/* translators: %d: number of updates. */
		return self::result( __( 'Updates', 'nocturne-core' ), 0 === $total, self::WARN, __( 'None known. If this server cannot reach wordpress.org, it would not know.', 'nocturne-core' ), sprintf( _n( '%d update is waiting.', '%d updates are waiting.', $total, 'nocturne-core' ), $total ) );
	}

	/**
	 * CRM deliveries.
	 *
	 * @return array{string, string, string}
	 */
	private static function crm(): array {
		$label = __( 'CRM delivery', 'nocturne-core' );
		if ( ! Settings::enabled() ) {
			return array( $label, self::WARN, __( 'Off. Registrations are saved but not sent.', 'nocturne-core' ) );
		}
		$failed = (int) ( Dispatcher::counts()['dead'] ?? 0 );
		/* translators: %d: number of registrations. */
		return self::result( $label, 0 === $failed, self::BAD, __( 'No failed deliveries.', 'nocturne-core' ), sprintf( _n( '%d registration could not be sent. Retry it under Registrations.', '%d registrations could not be sent. Retry them under Registrations.', $failed, 'nocturne-core' ), $failed ) );
	}

	/**
	 * Scheduled tasks.
	 *
	 * @return array{string, string, string}
	 */
	private static function cron(): array {
		$next = wp_next_scheduled( Dispatcher::HOOK );
		return self::result( __( 'Scheduled tasks', 'nocturne-core' ), false !== $next && $next > time() - 10 * MINUTE_IN_SECONDS, self::BAD, __( 'Running.', 'nocturne-core' ), __( 'Not running, so emails and CRM deliveries are stuck. Ask your host to check the cron job.', 'nocturne-core' ) );
	}
}

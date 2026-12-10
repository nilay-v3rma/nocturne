<?php
/**
 * Confirmation emails.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Registration;

use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Module;
use Nocturne\Core\Security\AuditLog;
use Nocturne\Core\Support\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Sends plain-text confirmation emails, and connects WordPress to a mail server.
 */
final class Confirmation implements Module {

	public const HOOK = 'nocturne_send_confirmation';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'send' ) );
		add_action( 'phpmailer_init', array( $this, 'configure' ) );
		if ( '' !== Config::get( 'NOCTURNE_MAIL_FROM' ) ) {
			add_filter( 'wp_mail_from', static fn(): string => Config::get( 'NOCTURNE_MAIL_FROM' ) );
			add_filter( 'wp_mail_from_name', static fn(): string => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		}
	}

	/**
	 * Use the SMTP server from wp-config.php or the environment, if there is one.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public function configure( $mailer ): void {
		$host = Config::get( 'NOCTURNE_SMTP_HOST' );
		if ( '' === $host ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName -- PHPMailer's names.
		$mailer->isSMTP();
		$mailer->Host = $host;
		$mailer->Port = (int) ( Config::get( 'NOCTURNE_SMTP_PORT' ) ?: 587 ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Default port.
		if ( '' !== Config::get( 'NOCTURNE_SMTP_USER' ) ) {
			$mailer->SMTPAuth   = true;
			$mailer->Username   = Config::get( 'NOCTURNE_SMTP_USER' );
			$mailer->Password   = Config::get( 'NOCTURNE_SMTP_PASSWORD' );
			$mailer->SMTPSecure = 'tls';
		} else {
			$mailer->SMTPAutoTLS = false;
		}
		// phpcs:enable
	}

	/**
	 * Send the confirmation for a registration.
	 *
	 * @param int $id Registration ID.
	 */
	public function send( int $id ): void {
		$row = Repository::find( $id );
		if ( ! $row ) {
			return;
		}

		$site = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		if ( Repository::NEWSLETTER === $row->kind ) {
			/* translators: %s: site name. */
			$subject = sprintf( __( 'You are on the %s list', 'nocturne-core' ), $site );
			$lines   = array( __( 'Thank you for signing up. We will write when there is festival news.', 'nocturne-core' ) );
		} else {
			$title  = html_entity_decode( get_the_title( (int) $row->screening_id ), ENT_QUOTES, 'UTF-8' );
			$starts = Screenings::starts_at( (int) $row->screening_id );
			/* translators: %s: screening name. */
			$subject = sprintf( __( 'Your seats for %s', 'nocturne-core' ), $title );
			$lines   = array(
				/* translators: %s: name. */
				sprintf( __( 'Hello %s,', 'nocturne-core' ), $row->name ),
				__( 'Your reservation is confirmed.', 'nocturne-core' ),
				implode(
					"\n",
					array_filter(
						array(
							$title,
							$starts ? wp_date( 'l j F Y, H:i', $starts->getTimestamp() ) : '',
							(string) get_post_meta( (int) $row->screening_id, 'nct_venue', true ),
							/* translators: %d: number of seats. */
							sprintf( _n( '%d seat', '%d seats', (int) $row->seats, 'nocturne-core' ), (int) $row->seats ),
						)
					)
				),
				__( 'Doors open thirty minutes before the screening.', 'nocturne-core' ),
			);
		}//end if
		$lines[] = $site . "\n" . home_url( '/' );

		// Line breaks in a subject could add headers.
		$subject = (string) preg_replace( '/[\r\n]+/', ' ', $subject );
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_mail_wp_mail -- One message per registration.
		if ( ! wp_mail( $row->email, $subject, implode( "\n\n", $lines ), array( 'Content-Type: text/plain; charset=UTF-8' ) ) ) {
			AuditLog::record( 'email_failed', "registration {$id}", 0 );
		}
	}
}

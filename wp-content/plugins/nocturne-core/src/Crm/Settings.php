<?php
/**
 * CRM settings.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Crm;

use Nocturne\Core\Support\Config;
use Nocturne\Core\Support\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Reads CRM settings. The server's configuration wins over the database.
 */
final class Settings {

	public const OPTION = 'nocturne_crm';

	/** Our field names and the CRM's default names for them. */
	public const FIELDS = array(
		'first_name'    => 'first_name',
		'last_name'     => 'last_name',
		'email'         => 'email',
		'phone'         => 'mobile',
		'source'        => 'source',
		'campaign'      => 'campaign',
		'kind'          => 'lead_type',
		'screening'     => 'event_name',
		'starts_at'     => 'event_date',
		'seats'         => 'seats',
		'utm_source'    => 'utm_source',
		'utm_medium'    => 'utm_medium',
		'utm_campaign'  => 'utm_campaign',
		'utm_term'      => 'utm_term',
		'utm_content'   => 'utm_content',
		'consent_at'    => 'consent_at',
		'registered_at' => 'registered_at',
	);

	/**
	 * Stored settings.
	 *
	 * @return array{enabled: bool, url: string, secret: string, map: array<string, string>, retention: int}
	 */
	private static function stored(): array {
		return (array) get_option( self::OPTION, array() ) + array(
			'enabled'   => false,
			'url'       => '',
			'secret'    => '',
			'map'       => array(),
			'retention' => 180,
		);
	}

	/**
	 * Whether deliveries are switched on.
	 */
	public static function enabled(): bool {
		$value = Config::get( 'NOCTURNE_CRM_ENABLED' );
		return '' === $value ? (bool) self::stored()['enabled'] : in_array( $value, array( '1', 'true' ), true );
	}

	/**
	 * CRM address.
	 */
	public static function url(): string {
		$value = Config::get( 'NOCTURNE_CRM_URL' );
		return '' === $value ? (string) self::stored()['url'] : $value;
	}

	/**
	 * Shared secret. Never print this.
	 */
	public static function secret(): string {
		$value = Config::get( 'NOCTURNE_CRM_SECRET' );
		return '' === $value ? Vault::decrypt( (string) self::stored()['secret'] ) : $value;
	}

	/**
	 * Field names to send.
	 *
	 * @return array<string, string> Our name to the CRM's name; empty means "do not send".
	 */
	public static function map(): array {
		return (array) self::stored()['map'] + self::FIELDS;
	}

	/**
	 * Days to keep registrations. 0 keeps them forever.
	 */
	public static function retention(): int {
		return (int) self::stored()['retention'];
	}

	/**
	 * Clean settings submitted by an administrator.
	 *
	 * @param mixed $input Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( mixed $input ): array {
		$old   = self::stored();
		$input = is_array( $input ) ? $input : array();
		$clean = array(
			'enabled'   => ! empty( $input['enabled'] ),
			'url'       => esc_url_raw( trim( (string) ( $input['url'] ?? $old['url'] ) ) ),
			'secret'    => $old['secret'],
			'map'       => array(),
			'retention' => max( 0, min( 3650, (int) ( $input['retention'] ?? $old['retention'] ) ) ),
		);

		// Only an untouched value is already encrypted; WordPress may call this twice.
		$secret = is_string( $input['secret'] ?? null ) ? trim( $input['secret'] ) : '';
		if ( '' !== $secret && $secret !== $old['secret'] ) {
			if ( '' !== Vault::decrypt( $secret ) ) {
				$clean['secret'] = $secret;
			} elseif ( strlen( $secret ) < 16 ) {
				add_settings_error( self::OPTION, 'secret', __( 'The shared secret must be at least 16 characters. It was not changed.', 'nocturne-core' ) );
			} else {
				$clean['secret'] = Vault::encrypt( $secret );
			}
		}

		foreach ( array_keys( self::FIELDS ) as $field ) {
			$name = is_string( $input['map'][ $field ] ?? null ) ? trim( $input['map'][ $field ] ) : self::FIELDS[ $field ];
			if ( '' !== $name && 1 !== preg_match( '/\A[A-Za-z][A-Za-z0-9_.-]{0,63}\z/', $name ) ) {
				/* translators: %s: field name. */
				add_settings_error( self::OPTION, $field, sprintf( __( 'The CRM name for "%s" may only contain letters, numbers, dots, dashes and underscores.', 'nocturne-core' ), $field ) );
				$name = self::FIELDS[ $field ];
			}
			$clean['map'][ $field ] = $name;
		}

		if ( '' !== $clean['url'] ) {
			$target = UrlGuard::inspect( $clean['url'] );
			if ( is_wp_error( $target ) ) {
				add_settings_error( self::OPTION, 'url', $target->get_error_message() . ' ' . __( 'The old address was kept.', 'nocturne-core' ) );
				$clean['url'] = $old['url'];
			}
		}
		return $clean;
	}
}

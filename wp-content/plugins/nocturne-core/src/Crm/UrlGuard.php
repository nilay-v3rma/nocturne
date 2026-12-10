<?php
/**
 * CRM address checks.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Crm;

use Nocturne\Core\Support\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Stops the CRM address being used to reach internal systems (SSRF).
 */
final class UrlGuard {

	/**
	 * Check an address and resolve it once.
	 *
	 * @param string        $url      Address.
	 * @param callable|null $resolver Resolves a host to a list of IPs; replaceable in tests.
	 * @return array{host: string, port: int, ip: string, local: bool}|\WP_Error
	 */
	public static function inspect( string $url, ?callable $resolver = null ): array|\WP_Error {
		$parts = wp_parse_url( $url );
		$error = static fn( string $message ): \WP_Error => new \WP_Error( 'nocturne_crm_url', $message );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $error( __( 'The CRM address is not valid.', 'nocturne-core' ) );
		}

		$host  = strtolower( $parts['host'] );
		$local = self::is_local_host( $host );

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return $error( __( 'The CRM address must not contain a username, password or fragment.', 'nocturne-core' ) );
		}
		if ( ! $local && 'https' !== ( $parts['scheme'] ?? '' ) ) {
			return $error( __( 'The CRM address must start with https://', 'nocturne-core' ) );
		}
		if ( ! $local && 443 !== ( $parts['port'] ?? 443 ) ) {
			return $error( __( 'The CRM address must use the standard HTTPS port.', 'nocturne-core' ) );
		}
		$allowed = strtolower( Config::get( 'NOCTURNE_CRM_ALLOWED_HOST' ) );
		if ( '' !== $allowed && $host !== $allowed && ! $local ) {
			return $error( __( 'That CRM host is not allowed on this server.', 'nocturne-core' ) );
		}

		$ips = $resolver ? $resolver( $host ) : self::resolve( $host );
		if ( ! $ips ) {
			return $error( __( 'The CRM host could not be found.', 'nocturne-core' ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! $local && ! self::is_public( $ip ) ) {
				return $error( __( 'The CRM address points to a private network.', 'nocturne-core' ) );
			}
		}

		return array(
			'host'  => $host,
			'port'  => $parts['port'] ?? ( 'http' === $parts['scheme'] ? 80 : 443 ),
			'ip'    => $ips[0],
			'local' => $local,
		);
	}

	/**
	 * Whether this is the mock CRM on a developer's machine.
	 *
	 * @param string $host Host name.
	 */
	private static function is_local_host( string $host ): bool {
		return 'local' === wp_get_environment_type() && '' !== Config::get( 'NOCTURNE_CRM_LOCAL_HOST' ) && Config::get( 'NOCTURNE_CRM_LOCAL_HOST' ) === $host;
	}

	/**
	 * Whether an IP address is reachable on the public internet.
	 *
	 * @param string $ip IP address.
	 */
	public static function is_public( string $ip ): bool {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE ) ) {
			return false;
		}
		$packed = (string) inet_pton( $ip );
		if ( 4 === strlen( $packed ) ) {
			return ord( $packed[0] ) < 224; 
			// Multicast and above.
		}
		// IPv6 ranges that can carry a private IPv4 address inside: mapped, NAT64, 6to4, Teredo.
		foreach ( array( '00000000000000000000', '0064ff9b', '2002', '20010000', 'ff' ) as $prefix ) {
			if ( str_starts_with( bin2hex( $packed ), $prefix ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Resolve a host to IP addresses.
	 *
	 * @param string $host Host name or IP address.
	 * @return list<string>
	 */
	private static function resolve( string $host ): array {
		$host = trim( $host, '[]' );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		$ipv4 = gethostbynamel( $host );
		$ipv6 = dns_get_record( $host, DNS_AAAA );
		return array_merge( $ipv4 ? $ipv4 : array(), array_column( $ipv6 ? $ipv6 : array(), 'ipv6' ) );
	}

	/**
	 * Send a request to an inspected address.
	 *
	 * The connection is pinned to the IP that was checked. Otherwise the host could
	 * resolve to a different, private address a moment later (DNS rebinding).
	 *
	 * @param string                                                  $url    Address.
	 * @param array{host: string, port: int, ip: string, local: bool} $target Result of inspect().
	 * @param array<string, mixed>                                    $args   Request arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function post( string $url, array $target, array $args ): array|\WP_Error {
		if ( ! function_exists( 'curl_exec' ) ) {
			// Without cURL the connection could not be pinned.
			return new \WP_Error( 'nocturne_crm_url', __( 'The PHP cURL extension is needed to contact the CRM.', 'nocturne-core' ) );
		}
		$pin      = static function ( $handle ) use ( $target ): void {
			$ip = str_contains( $target['ip'], ':' ) ? "[{$target['ip']}]" : $target['ip'];
			// phpcs:disable WordPress.WP.AlternativeFunctions -- Adjusts WordPress's own cURL handle.
			curl_setopt( $handle, CURLOPT_RESOLVE, array( "{$target['host']}:{$target['port']}:{$ip}" ) );
			curl_setopt( $handle, CURLOPT_PROXY, '' );
			// phpcs:enable
		};
		$external = static fn( bool $is, string $host ): bool => $is || ( $target['local'] && $host === $target['host'] );

		add_action( 'http_api_curl', $pin );
		add_filter( 'http_request_host_is_external', $external, 10, 2 );
		try {
			return wp_safe_remote_post(
				$url,
				array(
					'timeout'             => 8, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout -- Runs in cron, so nobody is waiting.
					'redirection'         => 0,
					'limit_response_size' => 4096,
					'user-agent'          => 'Nocturne/' . NOCTURNE_VERSION,
				) + $args
			);
		} finally {
			remove_action( 'http_api_curl', $pin );
			remove_filter( 'http_request_host_is_external', $external );
		}
	}
}

<?php
/**
 * Attack surface reduction.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Security;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Switches off WordPress features this site does not need.
 */
final class Hardening implements Module {

	private const UPLOAD_TYPES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
		'avif'         => 'image/avif',
		'pdf'          => 'application/pdf',
	);

	private const MAX_UPLOAD = 5 * 1024 * 1024;

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		// Features that are not used.
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array' );
		// Application passwords would bypass two-factor login.
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
		add_filter( 'should_load_remote_block_patterns', '__return_false' );
		// Gravatar would send hashed email addresses to a third party.
		add_filter( 'pre_option_show_avatars', static fn() => '0' );
		add_action( 'init', array( $this, 'clean_head' ) );
		add_filter( 'wp_headers', array( $this, 'clean_headers' ) );

		// Anonymous API access and user enumeration.
		add_filter( 'rest_authentication_errors', array( $this, 'require_login_for_api' ), 99 );
		add_action( 'template_redirect', array( $this, 'hide_authors' ), 0 );
		add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
		add_filter( 'oembed_response_data', array( $this, 'hide_oembed_author' ) );
		add_filter( 'the_author', static fn( $name ) => is_feed() ? get_bloginfo( 'name' ) : $name );

		// Asset addresses.
		add_filter( 'style_loader_src', array( $this, 'mask_version' ) );
		add_filter( 'script_loader_src', array( $this, 'mask_version' ) );

		// Uploads.
		add_filter( 'upload_mimes', static fn() => self::UPLOAD_TYPES, 99 ); // phpcs:ignore WordPressVIPMinimum.Hooks.RestrictedHooks.upload_mimes -- Narrows the list.
		add_filter( 'upload_size_limit', static fn( $size ) => min( (int) $size, self::MAX_UPLOAD ) );
	}

	/**
	 * Remove links and scripts for unused features.
	 */
	public function clean_head(): void {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		remove_action( 'wp_head', 'rest_output_link_wp_head' );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
	}

	/**
	 * Drop the pingback header.
	 *
	 * @param array<string, string> $headers Headers.
	 * @return array<string, string>
	 */
	public function clean_headers( array $headers ): array {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * The public site makes no API calls, so anonymous visitors get none.
	 *
	 * @param mixed $result Earlier decision.
	 * @return mixed
	 */
	public function require_login_for_api( $result ) {
		if ( is_wp_error( $result ) || is_user_logged_in() ) {
			return $result;
		}
		return new \WP_Error( 'nocturne_login_required', __( 'Sign in to use the API.', 'nocturne-core' ), array( 'status' => 401 ) );
	}

	/**
	 * Answer author pages with 404 before WordPress redirects to a username.
	 */
	public function hide_authors(): void {
		if ( is_author() ) {
			global $wp_query;
			$wp_query->set_404();
			$wp_query->set( 'author', '' );
			status_header( 404 );
			nocache_headers();
			// Otherwise WordPress guesses a similar address and may reveal the name.
			remove_action( 'template_redirect', 'redirect_canonical' );
		}
	}

	/**
	 * Remove the author from embed data.
	 *
	 * @param array<string, mixed> $data Embed data.
	 * @return array<string, mixed>
	 */
	public function hide_oembed_author( array $data ): array {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/**
	 * Replace ?ver= with an opaque value. Caches still refresh after an update.
	 *
	 * @param mixed $src Asset address.
	 * @return mixed
	 */
	public function mask_version( $src ) {
		if ( ! is_string( $src ) || is_admin() ) {
			return $src;
		}
		wp_parse_str( (string) wp_parse_url( $src, PHP_URL_QUERY ), $query );
		if ( ! isset( $query['ver'] ) || ! is_string( $query['ver'] ) ) {
			return $src;
		}
		return add_query_arg( 'ver', substr( hash_hmac( 'sha256', $query['ver'], wp_salt( 'nonce' ) ), 0, 8 ), $src );
	}
}

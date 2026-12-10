<?php
/**
 * Publishing checks.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Stops incomplete content being published from the editor, with a clear message.
 */
final class PublishGuard implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		foreach ( ContentTypes::TYPES as $type ) {
			add_filter( "rest_pre_insert_{$type}", array( $this, 'check' ), 10, 2 );
		}
	}

	/**
	 * Reject publishing when a required field is empty or a trailer link is unusable.
	 *
	 * @param \stdClass|\WP_Error $post    Prepared post.
	 * @param \WP_REST_Request    $request Request.
	 */
	public function check( \stdClass|\WP_Error $post, \WP_REST_Request $request ): \stdClass|\WP_Error {
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$id     = (int) ( $post->ID ?? 0 );
		$status = $post->post_status ?? ( $id ? get_post_status( $id ) : 'draft' );
		if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
			return $post;
		}

		$sent     = is_array( $request['meta'] ) ? $request['meta'] : array();
		$problems = array();

		foreach ( Fields::definitions()[ $post->post_type ] ?? array() as $key => $field ) {
			$value = array_key_exists( $key, $sent )
				? $sent[ $key ]
				: ( $id ? get_post_meta( $id, $key, ! Fields::is_multiple( $field ) ) : '' );
			$clean = $this->clean_all( $value, $field );

			if ( ! empty( $field['required'] ) && ! $clean ) {
				/* translators: %s: field label. */
				$problems[] = sprintf( __( 'Please fill in "%s".', 'nocturne-core' ), $field['label'] );
			} elseif ( 'trailer' === $field['type'] && $value && ! $clean ) {
				$problems[] = __( 'The trailer must be a YouTube or Vimeo link starting with https://', 'nocturne-core' );
			}
		}

		return $problems
			? new \WP_Error( 'nocturne_incomplete', implode( ' ', $problems ), array( 'status' => 400 ) )
			: $post;
	}

	/**
	 * Sanitise a value and drop empty entries and links to anything but films.
	 *
	 * @param mixed                $value Raw value or list of values.
	 * @param array<string, mixed> $field Field definition.
	 * @return list<string|int|bool>
	 */
	private function clean_all( mixed $value, array $field ): array {
		$clean = array();
		foreach ( is_array( $value ) ? $value : array( $value ) as $item ) {
			$clean[] = Sanitizer::clean( $item, $field );
		}
		$clean = array_filter( $clean );
		if ( 'films' === $field['type'] ) {
			$clean = array_filter( $clean, static fn( $id ): bool => ContentTypes::FILM === get_post_type( (int) $id ) );
		}
		return array_values( $clean );
	}
}

<?php
/**
 * Content fields.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * The single list of fields for each content type.
 *
 * Storage, REST, sanitising, validation and the editor panel all read from
 * definitions(), so adding a field means adding one entry there.
 */
final class Fields implements Module {

	/** Field types that store one database row per value. */
	private const MULTIPLE = array( 'films', 'links' );

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Field definitions by post type.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function definitions(): array {
		return array(
			ContentTypes::FILM      => array(
				'nct_director'    => array(
					'type'     => 'text',
					'label'    => __( 'Director', 'nocturne-core' ),
					'required' => true,
				),
				'nct_runtime'     => array(
					'type'  => 'number',
					'label' => __( 'Runtime in minutes', 'nocturne-core' ),
					'max'   => 600,
				),
				'nct_year'        => array(
					'type'  => 'number',
					'label' => __( 'Year made', 'nocturne-core' ),
					'max'   => 2100,
				),
				'nct_language'    => array(
					'type'  => 'text',
					'label' => __( 'Language', 'nocturne-core' ),
				),
				'nct_rating'      => array(
					'type'    => 'select',
					'label'   => __( 'Age rating', 'nocturne-core' ),
					'options' => array(
						'all' => __( 'All ages', 'nocturne-core' ),
						'12'  => __( '12 and over', 'nocturne-core' ),
						'16'  => __( '16 and over', 'nocturne-core' ),
						'18'  => __( '18 and over', 'nocturne-core' ),
					),
					'default' => 'all',
				),
				'nct_trailer_url' => array(
					'type'  => 'trailer',
					'label' => __( 'Trailer link', 'nocturne-core' ),
					'help'  => __( 'A YouTube or Vimeo link, starting with https://', 'nocturne-core' ),
				),
			),
			ContentTypes::SCREENING => array(
				'nct_starts_at'         => array(
					'type'     => 'datetime',
					'label'    => __( 'Date and start time', 'nocturne-core' ),
					'required' => true,
				),
				'nct_venue'             => array(
					'type'     => 'text',
					'label'    => __( 'Venue', 'nocturne-core' ),
					'required' => true,
				),
				'nct_film_ids'          => array(
					'type'     => 'films',
					'label'    => __( 'Films in this screening', 'nocturne-core' ),
					'required' => true,
				),
				'nct_capacity'          => array(
					'type'     => 'number',
					'label'    => __( 'Number of seats', 'nocturne-core' ),
					'max'      => 5000,
					'required' => true,
				),
				'nct_registration_open' => array(
					'type'    => 'toggle',
					'label'   => __( 'Registration is open', 'nocturne-core' ),
					'help'    => __( 'Turn off to stop new reservations. "Sold out" appears by itself when seats run out.', 'nocturne-core' ),
					'default' => true,
				),
			),
			ContentTypes::PERSON    => array(
				'nct_role'       => array(
					'type'    => 'select',
					'label'   => __( 'Role at the festival', 'nocturne-core' ),
					'options' => array(
						'jury'   => __( 'Jury', 'nocturne-core' ),
						'guest'  => __( 'Guest', 'nocturne-core' ),
						'mentor' => __( 'Mentor', 'nocturne-core' ),
					),
					'default' => 'jury',
				),
				'nct_profession' => array(
					'type'  => 'text',
					'label' => __( 'Profession', 'nocturne-core' ),
					'help'  => __( 'For example: Film editor', 'nocturne-core' ),
				),
				'nct_country'    => array(
					'type'  => 'text',
					'label' => __( 'Country', 'nocturne-core' ),
				),
				'nct_links'      => array(
					'type'  => 'links',
					'label' => __( 'Links', 'nocturne-core' ),
					'help'  => __( 'One web address per line, starting with https://', 'nocturne-core' ),
				),
			),
			ContentTypes::DISPATCH  => array(
				'nct_pinned' => array(
					'type'    => 'toggle',
					'label'   => __( 'Pin to the top', 'nocturne-core' ),
					'help'    => __( 'Pinned dispatches are listed first.', 'nocturne-core' ),
					'default' => false,
				),
			),
		);
	}

	/**
	 * Whether a field stores several values.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	public static function is_multiple( array $field ): bool {
		return in_array( $field['type'], self::MULTIPLE, true );
	}

	/**
	 * Register every field as post meta.
	 */
	public function register_meta(): void {
		foreach ( self::definitions() as $post_type => $fields ) {
			foreach ( $fields as $key => $field ) {
				$args = array(
					'single'            => ! self::is_multiple( $field ),
					'type'              => match ( $field['type'] ) {
						'number', 'films' => 'integer',
						'toggle'          => 'boolean',
						default           => 'string',
					},
					'description'       => $field['label'],
					'revisions_enabled' => true,
					'show_in_rest'      => isset( $field['options'] )
						? array( 'schema' => array( 'enum' => array_map( 'strval', array_keys( $field['options'] ) ) ) )
						: true,
					'sanitize_callback' => static fn( mixed $value ) => Sanitizer::clean( $value, $field ),
					'auth_callback'     => static fn( bool $allowed, string $meta_key, int $post_id ): bool =>
						current_user_can( 'edit_post', $post_id ),
				);
				if ( isset( $field['default'] ) ) {
					$args['default'] = $field['default'];
				}
				register_post_meta( $post_type, $key, $args );
			}//end foreach
		}//end foreach
	}
}

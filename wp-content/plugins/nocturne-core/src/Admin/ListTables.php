<?php
/**
 * Admin list columns and filters.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Admin;

use Nocturne\Core\Content\ContentTypes;
use Nocturne\Core\Content\Fields;
use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the admin lists show and filter by festival details.
 */
final class ListTables implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		foreach ( ContentTypes::TYPES as $type ) {
			add_filter( "manage_{$type}_posts_columns", fn( array $columns ): array => $this->columns( $columns, $type ) );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'cell' ), 10, 2 );
		}
		add_filter( 'manage_edit-' . ContentTypes::SCREENING . '_sortable_columns', array( $this, 'sortable' ) );
		add_action( 'restrict_manage_posts', array( $this, 'filters' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'pre_get_posts', array( $this, 'apply' ) );
	}

	/**
	 * Insert our columns after the title.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @param string                $type    Post type.
	 * @return array<string, string>
	 */
	private function columns( array $columns, string $type ): array {
		$ours = match ( $type ) {
			ContentTypes::FILM      => array(
				'nct_image'    => __( 'Poster', 'nocturne-core' ),
				'nct_director' => __( 'Director', 'nocturne-core' ),
				'nct_year'     => __( 'Year', 'nocturne-core' ),
			),
			ContentTypes::SCREENING => array(
				'nct_starts_at'         => __( 'Starts', 'nocturne-core' ),
				'nct_venue'             => __( 'Venue', 'nocturne-core' ),
				'nct_film_ids'          => __( 'Films', 'nocturne-core' ),
				'nct_capacity'          => __( 'Seats', 'nocturne-core' ),
				'nct_registration_open' => __( 'Registration', 'nocturne-core' ),
			),
			ContentTypes::PERSON    => array(
				'nct_image'      => __( 'Photo', 'nocturne-core' ),
				'nct_role'       => __( 'Role', 'nocturne-core' ),
				'nct_profession' => __( 'Profession', 'nocturne-core' ),
			),
			default                 => array( 'nct_pinned' => __( 'Pinned', 'nocturne-core' ) ),
		};

		$at = (int) array_search( 'title', array_keys( $columns ), true ) + 1;
		return array_slice( $columns, 0, $at, true ) + $ours + array_slice( $columns, $at, null, true );
	}

	/**
	 * Print one cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function cell( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'nct_image':
				echo get_the_post_thumbnail( $post_id, array( 48, 72 ) );
				break;
			case 'nct_starts_at':
				$date = date_create_immutable( (string) get_post_meta( $post_id, $column, true ), wp_timezone() );
				if ( $date && get_post_meta( $post_id, $column, true ) ) {
					echo esc_html( wp_date( 'D j M Y, H:i', $date->getTimestamp() ) );
				}
				break;
			case 'nct_film_ids':
				$titles = array_map( 'get_the_title', array_map( 'absint', get_post_meta( $post_id, $column, false ) ) );
				echo esc_html( html_entity_decode( implode( ', ', array_filter( $titles ) ), ENT_QUOTES, 'UTF-8' ) );
				break;
			case 'nct_registration_open':
				echo esc_html( get_post_meta( $post_id, $column, true ) ? __( 'Open', 'nocturne-core' ) : __( 'Closed', 'nocturne-core' ) );
				break;
			case 'nct_pinned':
				echo esc_html( get_post_meta( $post_id, $column, true ) ? __( 'Pinned', 'nocturne-core' ) : '' );
				break;
			case 'nct_role':
				$roles = Fields::definitions()[ ContentTypes::PERSON ]['nct_role']['options'];
				echo esc_html( $roles[ get_post_meta( $post_id, $column, true ) ] ?? '' );
				break;
			case 'nct_director':
			case 'nct_year':
			case 'nct_venue':
			case 'nct_capacity':
			case 'nct_profession':
				echo esc_html( (string) get_post_meta( $post_id, $column, true ) );
				break;
		}//end switch
	}

	/**
	 * Allow sorting screenings by start time.
	 *
	 * @param array<string, mixed> $columns Sortable columns.
	 * @return array<string, mixed>
	 */
	public function sortable( array $columns ): array {
		$columns['nct_starts_at'] = 'nct_starts_at';
		return $columns;
	}

	/**
	 * Print filter menus above the list.
	 *
	 * @param string $type Post type.
	 */
	public function filters( string $type ): void {
		$taxonomies = match ( $type ) {
			ContentTypes::FILM     => array( 'nct_section', 'nct_genre', 'nct_country' ),
			ContentTypes::DISPATCH => array( 'nct_topic' ),
			default                => array(),
		};

		foreach ( $taxonomies as $taxonomy ) {
			$name = get_taxonomy( $taxonomy )->labels->name;
			printf( '<label class="screen-reader-text" for="filter-%1$s">%2$s</label>', esc_attr( $taxonomy ), esc_html( $name ) );
			wp_dropdown_categories(
				array(
					'taxonomy'        => $taxonomy,
					'name'            => $taxonomy,
					'id'              => 'filter-' . $taxonomy,
					'value_field'     => 'slug',
					'selected'        => (string) get_query_var( $taxonomy ),
					/* translators: %s: taxonomy name, such as Genres. */
					'show_option_all' => sprintf( __( 'All: %s', 'nocturne-core' ), $name ),
					'hide_if_empty'   => true,
				)
			);
		}

		if ( ContentTypes::PERSON === $type ) {
			printf(
				'<label class="screen-reader-text" for="filter-nct_role">%s</label><select name="nct_role" id="filter-nct_role"><option value="">%s</option>',
				esc_html__( 'Role', 'nocturne-core' ),
				esc_html__( 'All roles', 'nocturne-core' )
			);
			foreach ( Fields::definitions()[ ContentTypes::PERSON ]['nct_role']['options'] as $value => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( get_query_var( 'nct_role' ), $value, false ), esc_html( $label ) );
			}
			echo '</select>';
		}
	}

	/**
	 * Accept the role filter in admin lists.
	 *
	 * @param array $vars Query variables.
	 * @return list<string>
	 */
	public function query_vars( array $vars ): array {
		if ( is_admin() ) {
			$vars[] = 'nct_role';
		}
		return $vars;
	}

	/**
	 * Apply filters and the default screening order.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function apply( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$type = $query->get( 'post_type' );

		if ( ContentTypes::SCREENING === $type && in_array( $query->get( 'orderby' ), array( '', 'nct_starts_at' ), true ) ) {
			// The NOT EXISTS branch keeps drafts without a date in the list.
			$query->set(
				'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery -- Admin list of a small content type.
				array(
					'relation' => 'OR',
					'starts'   => array(
						'key'     => 'nct_starts_at',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'nct_starts_at',
						'compare' => 'NOT EXISTS',
					),
				)
			);
			$query->set( 'orderby', array( 'starts' => 'DESC' === strtoupper( (string) $query->get( 'order' ) ) && 'nct_starts_at' === $query->get( 'orderby' ) ? 'DESC' : 'ASC' ) );
		}

		$role = $query->get( 'nct_role' );
		if ( ContentTypes::PERSON === $type && is_string( $role ) && '' !== $role ) {
			$query->set( 'meta_key', 'nct_role' ); // phpcs:ignore WordPress.DB.SlowDBQuery -- Admin list of a small content type.
			$query->set( 'meta_value', sanitize_key( $role ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- As above.
		}
	}
}

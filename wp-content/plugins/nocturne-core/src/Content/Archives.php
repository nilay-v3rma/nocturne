<?php
/**
 * Archive ordering and filtering.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Orders the public archives and applies the programme filters.
 */
final class Archives implements Module {

	/** Programme filter parameters and the taxonomy each one uses. */
	public const FILTERS = array(
		'film_section' => 'nct_section',
		'film_genre'   => 'nct_genre',
		'film_country' => 'nct_country',
	);

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'pre_get_posts', array( $this, 'order' ) );
		add_filter( 'query_loop_block_query_vars', array( $this, 'order_loop' ) );
		add_filter( 'posts_clauses', array( $this, 'order_by_meta' ), 10, 2 );
	}

	/**
	 * Accept the programme filters in URLs.
	 *
	 * @param array $vars Query variables.
	 * @return list<string>
	 */
	public function query_vars( array $vars ): array {
		return array_merge( $vars, array_keys( self::FILTERS ), array( 'film_year' ) );
	}

	/**
	 * Read one filter from the URL. Arrays are ignored.
	 *
	 * @param string $name Parameter name.
	 */
	public static function filter_value( string $name ): string {
		$value = get_query_var( $name );
		return is_string( $value ) ? sanitize_title( $value ) : '';
	}

	/**
	 * Order public archives.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function order( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->is_post_type_archive( ContentTypes::FILM ) || $query->is_tax( array_values( self::FILTERS ) ) ) {
			$query->set( 'posts_per_page', 48 );
			$query->set( 'orderby', 'title' );
			$query->set( 'order', 'ASC' );
			$this->filter_films( $query );
		} elseif ( $query->is_post_type_archive( ContentTypes::PERSON ) ) {
			$query->set( 'posts_per_page', 48 );
			$query->set( 'orderby', 'menu_order title' );
			$query->set( 'order', 'ASC' );
		} elseif ( $query->is_post_type_archive( ContentTypes::DISPATCH ) ) {
			$query->set( 'nct_order_meta', 'nct_pinned' );
		}
	}

	/**
	 * Apply the programme filters.
	 *
	 * @param \WP_Query $query Query.
	 */
	private function filter_films( \WP_Query $query ): void {
		$taxonomies = array();
		foreach ( self::FILTERS as $name => $taxonomy ) {
			$value = $query->get( $name );
			if ( is_string( $value ) && '' !== $value ) {
				$taxonomies[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => sanitize_title( $value ),
				);
			}
		}
		if ( $taxonomies ) {
			$query->set( 'tax_query', $taxonomies ); // phpcs:ignore WordPress.DB.SlowDBQuery -- Small content type.
		}

		$year = $query->get( 'film_year' );
		if ( is_string( $year ) && ctype_digit( $year ) ) {
			$query->set( 'meta_key', 'nct_year' ); // phpcs:ignore WordPress.DB.SlowDBQuery -- Small content type.
			$query->set( 'meta_value', $year ); // phpcs:ignore WordPress.DB.SlowDBQuery -- As above.
		}
	}

	/**
	 * List pinned dispatches first in Query Loop blocks too.
	 *
	 * @param array $vars Query variables.
	 * @return array<string, mixed>
	 */
	public function order_loop( array $vars ): array {
		if ( ContentTypes::DISPATCH === ( $vars['post_type'] ?? '' ) ) {
			$vars['nct_order_meta'] = 'nct_pinned';
		}
		return $vars;
	}

	/**
	 * Order by a meta field without dropping posts that lack it.
	 *
	 * WP_Query's own EXISTS / NOT EXISTS approach sorts such posts by an unrelated
	 * meta value, so join explicitly instead.
	 *
	 * @param array     $clauses SQL clauses.
	 * @param \WP_Query $query   Query.
	 * @return array<string, string>
	 */
	public function order_by_meta( array $clauses, \WP_Query $query ): array {
		$key = $query->get( 'nct_order_meta' );
		if ( ! in_array( $key, array( 'nct_pinned', 'nct_starts_at' ), true ) ) {
			return $clauses;
		}

		global $wpdb;
		$direction = 'nct_pinned' === $key || 'DESC' === $query->get( 'nct_order_dir' ) ? 'DESC' : 'ASC';

		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS nct_om ON ( nct_om.post_id = {$wpdb->posts}.ID AND nct_om.meta_key = %s )", $key );
		$clauses['orderby'] = "nct_om.meta_value {$direction}, {$wpdb->posts}.post_date DESC";
		return $clauses;
	}
}

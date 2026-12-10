<?php
/**
 * Search and sharing metadata.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Seo;

use Nocturne\Core\Content\ContentTypes;
use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Prints descriptions, canonical links, sharing tags and structured data.
 */
final class Seo implements Module {

	/** Pages kept out of search engines. */
	private const NOINDEX = array( 'admin-handbook' );

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'tags' ), 5 );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'sitemap' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'sitemap_types' ) );
	}

	/**
	 * Keep private-ish pages and filtered lists out of search engines.
	 *
	 * @param array $robots Directives.
	 * @return array<string, mixed>
	 */
	public function robots( array $robots ): array {
		if ( is_page( self::NOINDEX ) || ( is_archive() && isset( $_GET['film_genre'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Only checks presence.
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Leave noindex pages out of the sitemap.
	 *
	 * @param array  $args Query arguments.
	 * @param string $type Post type.
	 * @return array<string, mixed>
	 */
	public function sitemap( array $args, string $type ): array {
		if ( 'page' === $type ) {
			$ids                  = array_filter( array_map( static fn( string $slug ): int => get_page_by_path( $slug )->ID ?? 0, self::NOINDEX ) );
			$args['post__not_in'] = array_merge( $args['post__not_in'] ?? array(), $ids ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One ID, small query.
		}
		return $args;
	}

	/**
	 * Leave unused core posts out of the sitemap.
	 *
	 * @param array $types Post types.
	 * @return array<string, \WP_Post_Type>
	 */
	public function sitemap_types( array $types ): array {
		unset( $types['post'] );
		return $types;
	}

	/**
	 * Print the tags.
	 */
	public function tags(): void {
		if ( is_404() || is_search() ) {
			return;
		}

		$url         = $this->url();
		$description = $this->description();
		$image       = $this->image();

		$og = array(
			'og:type'        => is_singular( ContentTypes::DISPATCH ) ? 'article' : 'website',
			'og:site_name'   => get_bloginfo( 'name' ),
			'og:title'       => wp_get_document_title(),
			'og:description' => $description,
			'og:url'         => $url,
			'og:image'       => $image['url'] ?? '',
			'og:image:alt'   => $image['alt'] ?? '',
			'og:locale'      => get_locale(),
		);

		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
		}
		if ( ! is_singular() && '' !== $url ) { 
			// Core handles single pages.
			printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
		}
		foreach ( array_filter( $og ) as $property => $content ) {
			printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $property ), esc_attr( $content ) );
		}
		printf( '<meta name="twitter:card" content="%s">' . "\n", isset( $image['url'] ) ? 'summary_large_image' : 'summary' );

		$data = $this->structured_data( $description, $image['url'] ?? '' );
		if ( $data ) {
			// JSON_HEX_TAG stops content closing the script element.
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Address of the current page, without tracking or filter parameters.
	 */
	private function url(): string {
		return match ( true ) {
			is_singular()          => (string) wp_get_canonical_url(),
			is_front_page()        => home_url( '/' ),
			is_post_type_archive() => (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) ),
			is_tax()               => (string) get_term_link( get_queried_object() ),
			default                => '',
		};
	}

	/**
	 * Short description of the current page.
	 */
	private function description(): string {
		$archives = array(
			ContentTypes::FILM      => __( 'Every short film in this year\'s Nocturne programme. Filter by section, genre, country and year.', 'nocturne-core' ),
			ContentTypes::SCREENING => __( 'Dates, times and venues for every Nocturne screening. Reserve a free seat.', 'nocturne-core' ),
			ContentTypes::PERSON    => __( 'Meet the jury, guests and mentors at this year\'s Nocturne festival.', 'nocturne-core' ),
			ContentTypes::DISPATCH  => __( 'News and stories from the Nocturne short-film festival.', 'nocturne-core' ),
		);

		$text = match ( true ) {
			is_front_page()        => __( 'Nocturne is an international short-film festival: ten nights of screenings by the sea. See the programme and reserve a free seat.', 'nocturne-core' ),
			is_singular()          => get_the_excerpt( get_queried_object() ),
			is_post_type_archive() => $archives[ get_query_var( 'post_type' ) ] ?? '',
			/* translators: %s: genre, section, country or topic. */
			is_tax()               => sprintf( __( '%s at the Nocturne short-film festival.', 'nocturne-core' ), single_term_title( '', false ) ),
			default                => '',
		};
		return wp_html_excerpt( html_entity_decode( wp_strip_all_tags( $text, true ), ENT_QUOTES, 'UTF-8' ), 160, '…' );
	}

	/**
	 * Sharing image for the current page.
	 *
	 * @return array{url?: string, alt?: string}
	 */
	private function image(): array {
		$id = is_singular() ? (int) get_post_thumbnail_id( get_queried_object_id() ) : 0;
		if ( $id ) {
			return array(
				'url' => (string) wp_get_attachment_image_url( $id, 'large' ),
				'alt' => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			);
		}
		/**
		 * Filters the default sharing image, as an array with 'url' and 'alt'.
		 *
		 * @param array $image Image.
		 */
		return (array) apply_filters( 'nocturne_default_share_image', array() );
	}

	/**
	 * Structured data for the current page.
	 *
	 * @param string $description Description.
	 * @param string $image       Image address.
	 * @return array<string, mixed>
	 */
	private function structured_data( string $description, string $image ): array {
		$organisation = array(
			'@type' => 'Organization',
			'@id'   => home_url( '/#organization' ),
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);
		$id           = get_queried_object_id();

		$data = match ( true ) {
			is_front_page()                        => $organisation,
			is_singular( ContentTypes::FILM )      => $this->film( $id ),
			is_singular( ContentTypes::SCREENING ) => $this->screening( $id, $organisation ),
			is_singular( ContentTypes::PERSON )    => array(
				'@type'    => 'Person',
				'name'     => $this->title( $id ),
				'jobTitle' => (string) get_post_meta( $id, 'nct_profession', true ),
				'url'      => get_permalink( $id ),
			),
			is_singular( ContentTypes::DISPATCH )  => array(
				'@type'         => 'NewsArticle',
				'headline'      => $this->title( $id ),
				'datePublished' => get_the_date( 'c', $id ),
				'dateModified'  => get_the_modified_date( 'c', $id ),
				'author'        => $organisation,
				'publisher'     => $organisation,
			),
			default                                => array(),
		};

		if ( ! $data ) {
			return array();
		}
		return array_filter(
			array( '@context' => 'https://schema.org' ) + $data + array(
				'description' => $description,
				'image'       => $image,
			)
		);
	}

	/**
	 * Structured data for a film.
	 *
	 * @param int $id Film ID.
	 * @return array<string, mixed>
	 */
	private function film( int $id ): array {
		$runtime   = (int) get_post_meta( $id, 'nct_runtime', true );
		$terms     = get_the_terms( $id, 'nct_genre' );
		$countries = get_the_terms( $id, 'nct_country' );
		$director  = (string) get_post_meta( $id, 'nct_director', true );
		return array_filter(
			array(
				'@type'           => 'Movie',
				'name'            => $this->title( $id ),
				'url'             => get_permalink( $id ),
				'duration'        => $runtime ? "PT{$runtime}M" : '',
				'genre'           => is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array(),
				'dateCreated'     => (string) get_post_meta( $id, 'nct_year', true ),
				'director'        => '' === $director ? array() : array(
					'@type' => 'Person',
					'name'  => $director,
				),
				'countryOfOrigin' => is_array( $countries ) ? array_map(
					static fn( \WP_Term $term ): array => array(
						'@type' => 'Country',
						'name'  => $term->name,
					),
					$countries
				) : array(),
			)
		);
	}

	/**
	 * Structured data for a screening.
	 *
	 * @param int                  $id           Screening ID.
	 * @param array<string, mixed> $organisation Organiser.
	 * @return array<string, mixed>
	 */
	private function screening( int $id, array $organisation ): array {
		$starts = Screenings::starts_at( $id );
		if ( ! $starts ) {
			return array();
		}
		return array(
			'@type'               => 'ScreeningEvent',
			'name'                => $this->title( $id ),
			'url'                 => get_permalink( $id ),
			'startDate'           => $starts->format( 'c' ),
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'isAccessibleForFree' => true,
			'location'            => array(
				'@type'   => 'Place',
				'name'    => (string) get_post_meta( $id, 'nct_venue', true ),
				'address' => 'Vellamar',
			),
			'organizer'           => $organisation,
			'workPresented'       => array_map( fn( \WP_Post $film ): array => $this->film( $film->ID ), Screenings::films( $id ) ),
		);
	}

	/**
	 * Plain-text title.
	 *
	 * @param int $id Post ID.
	 */
	private function title( int $id ): string {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
	}
}

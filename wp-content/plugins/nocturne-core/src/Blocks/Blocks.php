<?php
/**
 * Dynamic blocks.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Blocks;

use Nocturne\Core\Content\Archives;
use Nocturne\Core\Content\ContentTypes;
use Nocturne\Core\Content\Fields;
use Nocturne\Core\Content\Screenings;
use Nocturne\Core\Content\Trailer;
use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Registers PHP-rendered blocks that show festival data.
 *
 * Markup only. All styling lives in the theme.
 */
final class Blocks implements Module {

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( $this, 'category' ) );
	}

	/**
	 * Give our blocks their own section in the inserter.
	 *
	 * @param array $categories Categories.
	 * @return list<array<string, mixed>>
	 */
	public function category( array $categories ): array {
		array_unshift(
			$categories,
			array(
				'slug'  => 'nocturne',
				'title' => __( 'Nocturne festival', 'nocturne-core' ),
			)
		);
		return $categories;
	}

	/**
	 * Register the blocks.
	 */
	public function register_blocks(): void {
		$limit = array(
			'limit' => array(
				'type'    => 'integer',
				'label'   => __( 'How many to show (0 for all)', 'nocturne-core' ),
				'default' => 0,
			),
		);

		$this->add( 'festival-dates', __( 'Festival dates', 'nocturne-core' ), 'calendar', array( $this, 'festival_dates' ) );
		$this->add( 'schedule', __( 'Screening schedule', 'nocturne-core' ), 'calendar-alt', array( $this, 'schedule' ), $limit );
		$this->add( 'film-filters', __( 'Programme filters', 'nocturne-core' ), 'filter', array( $this, 'film_filters' ) );
		$this->add( 'details', __( 'Festival details', 'nocturne-core' ), 'info', array( $this, 'details' ) );
		$this->add( 'film-screenings', __( 'Screening times for this film', 'nocturne-core' ), 'clock', array( $this, 'film_screenings' ) );
		$this->add( 'screening-panel', __( 'Screening time and reservation', 'nocturne-core' ), 'tickets-alt', array( $this, 'screening_panel' ) );
		$this->add( 'screening-films', __( 'Films in this screening', 'nocturne-core' ), 'video-alt2', array( $this, 'screening_films' ) );
		$this->add( 'related-films', __( 'Related films', 'nocturne-core' ), 'images-alt2', array( $this, 'related_films' ) );
		$this->add( 'trailer', __( 'Film trailer', 'nocturne-core' ), 'video-alt3', array( $this, 'trailer' ) );
		$this->add( 'person-links', __( 'Links for this person', 'nocturne-core' ), 'admin-links', array( $this, 'person_links' ) );

		wp_register_script( 'nocturne-trailer', plugins_url( 'assets/trailer.js', NOCTURNE_FILE ), array(), NOCTURNE_VERSION, array( 'strategy' => 'defer' ) );
	}

	/**
	 * Register one block. WordPress adds editor support by itself (autoRegister).
	 *
	 * @param string               $name       Short name.
	 * @param string               $title      Title in the inserter.
	 * @param string               $icon       Dashicon.
	 * @param callable             $render     Receives attributes and the current post ID.
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function add( string $name, string $title, string $icon, callable $render, array $attributes = array() ): void {
		register_block_type(
			"nocturne/{$name}",
			array(
				'api_version'     => 3,
				'title'           => $title,
				'icon'            => $icon,
				'category'        => 'nocturne',
				'attributes'      => $attributes,
				'uses_context'    => array( 'postId', 'postType' ),
				'supports'        => array(
					'autoRegister' => true,
					'html'         => false,
					'align'        => array( 'wide', 'full' ),
				),
				'render_callback' => static function ( array $attrs, string $content, \WP_Block $block ) use ( $name, $title, $render ): string {
					$html = $render( $attrs, (int) ( $block->context['postId'] ?? get_the_ID() ) );
					if ( '' === $html ) {
						// In the editor, say why nothing is visible. On the site, print nothing.
						return wp_is_serving_rest_request()
							/* translators: %s: block title. */
							? '<p>' . esc_html( sprintf( __( '%s (shown on the site when there is something to list)', 'nocturne-core' ), $title ) ) . '</p>'
							: '';
					}
					return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => "nct-{$name}" ) ), $html );
				},
			)
		);
	}

	/**
	 * The span of dates covered by all screenings.
	 */
	public function festival_dates(): string {
		$all   = Screenings::find();
		$first = $all ? Screenings::starts_at( $all[0]->ID ) : null;
		$last  = $all ? Screenings::starts_at( end( $all )->ID ) : null;
		if ( ! $first || ! $last ) {
			return '';
		}

		$format = static fn( \DateTimeImmutable $date, string $f ): string => wp_date( $f, $date->getTimestamp() );
		$from   = $format( $first, $first->format( 'Y-m' ) === $last->format( 'Y-m' ) ? 'j' : ( $first->format( 'Y' ) === $last->format( 'Y' ) ? 'j F' : 'j F Y' ) );
		$to     = $format( $last, 'j F Y' );
		$text   = $first->format( 'Y-m-d' ) === $last->format( 'Y-m-d' )
			? $to
			/* translators: 1: first day, 2: last day. */
			: sprintf( __( '%1$s to %2$s', 'nocturne-core' ), $from, $to );

		return '<p>' . esc_html( $text ) . '</p>';
	}

	/**
	 * Upcoming screenings. Grouped by day, or a short flat list when limited.
	 *
	 * @param array $attrs Attributes.
	 */
	public function schedule( array $attrs ): string {
		$limit = max( 0, (int) $attrs['limit'] );
		$all   = Screenings::find(
			array(
				'upcoming' => true,
				'limit'    => $limit,
			)
		);
		if ( ! $all ) {
			return '<p>' . esc_html__( 'No screenings are scheduled at the moment. Please check back soon.', 'nocturne-core' ) . '</p>';
		}

		if ( $limit ) {
			return $this->rows( $all, true, 'h3' );
		}

		$days = array();
		foreach ( $all as $post ) {
			$starts                               = Screenings::starts_at( $post->ID );
			$days[ $starts->format( 'Y-m-d' ) ][] = $post;
		}
		$html = '';
		foreach ( $days as $day => $posts ) {
			$html .= sprintf(
				'<section class="nct-day"><h2 class="nct-day__title">%s</h2>%s</section>',
				esc_html( wp_date( 'l j F', Screenings::starts_at( $posts[0]->ID )->getTimestamp() ) ),
				$this->rows( $posts, false, 'h3' )
			);
		}
		return $html;
	}

	/**
	 * Screenings of the current film.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Film ID.
	 */
	public function film_screenings( array $attrs, int $post_id ): string {
		unset( $attrs );
		$all = ContentTypes::FILM === get_post_type( $post_id ) ? Screenings::find( array( 'film' => $post_id ) ) : array();
		return $all
			? '<h2>' . esc_html__( 'When to see it', 'nocturne-core' ) . '</h2>' . $this->rows( $all, true, 'h3' )
			: '';
	}

	/**
	 * A list of screenings.
	 *
	 * @param array  $posts         Screenings.
	 * @param bool   $show_date Whether each row shows its date.
	 * @param string $tag       Heading tag, h2 or h3.
	 */
	private function rows( array $posts, bool $show_date, string $tag ): string {
		$html = '';
		foreach ( $posts as $post ) {
			$starts = Screenings::starts_at( $post->ID );
			if ( ! $starts ) {
				continue;
			}
			$titles = array_map( 'get_the_title', Screenings::films( $post->ID ) );
			$html  .= sprintf(
				'<li class="nct-row"><time class="nct-row__time" datetime="%1$s">%2$s<span class="nct-row__clock">%3$s</span></time><div class="nct-row__body"><%4$s class="nct-row__title"><a href="%5$s">%6$s</a></%4$s><p class="nct-row__meta">%7$s</p>%8$s</div><div class="nct-row__action">%9$s</div></li>',
				esc_attr( $starts->format( 'c' ) ),
				$show_date ? '<span class="nct-row__date">' . esc_html( wp_date( 'D j M', $starts->getTimestamp() ) ) . '</span> ' : '',
				esc_html( wp_date( 'H:i', $starts->getTimestamp() ) ),
				'h2' === $tag ? 'h2' : 'h3',
				esc_url( get_permalink( $post ) ),
				esc_html( self::title( $post->ID ) ),
				esc_html( (string) get_post_meta( $post->ID, 'nct_venue', true ) ),
				$titles ? '<p class="nct-row__films">' . esc_html( html_entity_decode( implode( ', ', $titles ), ENT_QUOTES, 'UTF-8' ) ) . '</p>' : '',
				$this->action( $post->ID )
			);
		}
		return '' === $html ? '' : '<ul class="nct-rows" role="list">' . $html . '</ul>';
	}

	/**
	 * Status badge and reserve link.
	 *
	 * @param int $id Screening ID.
	 */
	private function action( int $id ): string {
		$status = Screenings::status( $id );
		$html   = sprintf( '<span class="nct-status is-%s">%s</span>', esc_attr( $status ), esc_html( Screenings::label( $status ) ) );
		if ( Screenings::is_bookable( $id ) ) {
			$html .= sprintf(
				'<a class="nct-reserve" href="%s">%s<span class="screen-reader-text"> %s</span></a>',
				esc_url( Screenings::register_url( $id ) ),
				esc_html__( 'Reserve', 'nocturne-core' ),
				/* translators: %s: screening name. */
				esc_html( sprintf( __( 'a seat for %s', 'nocturne-core' ), self::title( $id ) ) )
			);
		}
		return $html;
	}

	/**
	 * Date, venue, status and reserve button for the current screening.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Screening ID.
	 */
	public function screening_panel( array $attrs, int $post_id ): string {
		unset( $attrs );
		$starts = ContentTypes::SCREENING === get_post_type( $post_id ) ? Screenings::starts_at( $post_id ) : null;
		if ( ! $starts ) {
			return '';
		}
		return sprintf(
			'<p class="nct-panel__when"><time datetime="%s"><span class="nct-panel__date">%s</span> <span class="nct-panel__clock">%s</span></time></p><p class="nct-panel__venue">%s</p><div class="nct-row__action">%s</div>',
			esc_attr( $starts->format( 'c' ) ),
			esc_html( wp_date( 'l j F Y', $starts->getTimestamp() ) ),
			esc_html( wp_date( 'H:i', $starts->getTimestamp() ) ),
			esc_html( (string) get_post_meta( $post_id, 'nct_venue', true ) ),
			$this->action( $post_id )
		);
	}

	/**
	 * Films shown in the current screening.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Screening ID.
	 */
	public function screening_films( array $attrs, int $post_id ): string {
		unset( $attrs );
		$films = ContentTypes::SCREENING === get_post_type( $post_id ) ? Screenings::films( $post_id ) : array();
		return $films ? '<h2>' . esc_html__( 'In this screening', 'nocturne-core' ) . '</h2>' . $this->film_cards( $films ) : '';
	}

	/**
	 * Films sharing a section or genre with the current one.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Film ID.
	 */
	public function related_films( array $attrs, int $post_id ): string {
		unset( $attrs );
		if ( ContentTypes::FILM !== get_post_type( $post_id ) ) {
			return '';
		}
		$ids   = static function ( string $taxonomy ) use ( $post_id ): array {
			$terms = get_the_terms( $post_id, $taxonomy );
			return is_array( $terms ) ? wp_list_pluck( $terms, 'term_id' ) : array();
		};
		$films = get_posts(
			array(
				'post_type'        => ContentTypes::FILM,
				'numberposts'      => 5,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
				'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- Small content type.
					'relation' => 'OR',
					array(
						'taxonomy' => 'nct_section',
						'terms'    => $ids( 'nct_section' ),
					),
					array(
						'taxonomy' => 'nct_genre',
						'terms'    => $ids( 'nct_genre' ),
					),
				),
			)
		);
		// Excluding in PHP avoids a slow NOT IN query.
		$films = array_slice( array_filter( $films, static fn( \WP_Post $film ): bool => $film->ID !== $post_id ), 0, 4 );
		return $films ? '<h2>' . esc_html__( 'You might also like', 'nocturne-core' ) . '</h2>' . $this->film_cards( $films ) : '';
	}

	/**
	 * A grid of film cards.
	 *
	 * @param array<\WP_Post> $films Films.
	 */
	private function film_cards( array $films ): string {
		$html = '';
		foreach ( $films as $film ) {
			$html .= sprintf(
				'<li class="nct-card"><a class="nct-card__link" href="%s">%s<h3 class="nct-card__title">%s</h3></a><p class="nct-card__meta">%s</p></li>',
				esc_url( get_permalink( $film ) ),
				// Decorative here: the title follows immediately.
				get_the_post_thumbnail(
					$film,
					'medium_large',
					array(
						'alt'     => '',
						'loading' => 'lazy',
						'sizes'   => '(min-width: 782px) 280px, 45vw',
					)
				),
				esc_html( self::title( $film->ID ) ),
				esc_html( (string) get_post_meta( $film->ID, 'nct_director', true ) )
			);
		}
		return '<ul class="nct-cards" role="list">' . $html . '</ul>';
	}

	/**
	 * Key facts about the current film or person.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Post ID.
	 */
	public function details( array $attrs, int $post_id ): string {
		unset( $attrs );
		$meta = static fn( string $key ): string => (string) get_post_meta( $post_id, $key, true );

		if ( ContentTypes::PERSON === get_post_type( $post_id ) ) {
			$roles = Fields::definitions()[ ContentTypes::PERSON ]['nct_role']['options'];
			$facts = array( $roles[ $meta( 'nct_role' ) ] ?? '', $meta( 'nct_profession' ), $meta( 'nct_country' ) );
			return $this->facts( $facts );
		}
		if ( ContentTypes::FILM !== get_post_type( $post_id ) ) {
			return '';
		}

		$countries = get_the_terms( $post_id, 'nct_country' );
		$ratings   = Fields::definitions()[ ContentTypes::FILM ]['nct_rating']['options'];
		$facts     = array(
			/* translators: %d: minutes. */
			(int) $meta( 'nct_runtime' ) ? sprintf( __( '%d min', 'nocturne-core' ), (int) $meta( 'nct_runtime' ) ) : '',
			is_array( $countries ) ? implode( ', ', wp_list_pluck( $countries, 'name' ) ) : '',
			$meta( 'nct_language' ),
			(int) $meta( 'nct_year' ) ? $meta( 'nct_year' ) : '',
			is_singular( ContentTypes::FILM ) ? ( $ratings[ $meta( 'nct_rating' ) ] ?? '' ) : '',
		);
		$director  = $meta( 'nct_director' );
		return ( '' === $director ? '' : '<p class="nct-director">' . esc_html( $director ) . '</p>' ) . $this->facts( $facts );
	}

	/**
	 * A list of short facts.
	 *
	 * @param array $facts Facts; empty ones are skipped.
	 */
	private function facts( array $facts ): string {
		$items = array_map( static fn( string $fact ): string => '<li>' . esc_html( $fact ) . '</li>', array_filter( $facts ) );
		return $items ? '<ul class="nct-facts" role="list">' . implode( '', $items ) . '</ul>' : '';
	}

	/**
	 * Programme filters. A plain GET form, so it works without JavaScript.
	 */
	public function film_filters(): string {
		$html   = '';
		$active = false;

		foreach ( Archives::FILTERS as $name => $taxonomy ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy ) );
			if ( ! is_array( $terms ) || ! $terms ) {
				continue;
			}
			$current = Archives::filter_value( $name );
			$object  = get_queried_object();
			if ( $object instanceof \WP_Term && $object->taxonomy === $taxonomy ) {
				$current = $object->slug;
			}
			$active = $active || '' !== $current;
			$html  .= $this->select( $name, get_taxonomy( $taxonomy )->labels->singular_name, wp_list_pluck( $terms, 'name', 'slug' ), $current );
		}

		$current = Archives::filter_value( 'film_year' );
		$years   = $this->years();
		$active  = $active || '' !== $current;
		$html   .= $this->select( 'film_year', __( 'Year', 'nocturne-core' ), array_combine( $years, $years ), $current );

		$archive = (string) get_post_type_archive_link( ContentTypes::FILM );
		return sprintf(
			'<form class="nct-filters" action="%s" method="get" role="search" aria-label="%s">%s<button type="submit" class="wp-element-button">%s</button>%s</form>',
			esc_url( $archive ),
			esc_attr__( 'Filter films', 'nocturne-core' ),
			$html,
			esc_html__( 'Show films', 'nocturne-core' ),
			$active ? sprintf( '<a href="%s">%s</a>', esc_url( $archive ), esc_html__( 'Clear filters', 'nocturne-core' ) ) : ''
		);
	}

	/**
	 * Years that have at least one published film.
	 *
	 * @return list<string>
	 */
	private function years(): array {
		$ids   = get_posts(
			array(
				'post_type'        => ContentTypes::FILM,
				'numberposts'      => 100,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		$years = array();
		update_meta_cache( 'post', $ids );
		foreach ( $ids as $id ) {
			$years[] = (string) get_post_meta( $id, 'nct_year', true );
		}
		$years = array_unique( array_filter( $years ) );
		rsort( $years );
		return $years;
	}

	/**
	 * One labelled menu.
	 *
	 * @param string                    $name    Field name.
	 * @param string                    $label   Label.
	 * @param array<string|int, string> $options Options.
	 * @param string                    $current Selected value.
	 */
	private function select( string $name, string $label, array $options, string $current ): string {
		$html = '<option value="">' . esc_html__( 'All', 'nocturne-core' ) . '</option>';
		foreach ( $options as $value => $text ) {
			$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( $text ) );
		}
		return sprintf( '<label>%s<select name="%s">%s</select></label>', esc_html( $label ), esc_attr( $name ), $html );
	}

	/**
	 * Click-to-play trailer. Nothing loads from the video host until the visitor presses play.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Film ID.
	 */
	public function trailer( array $attrs, int $post_id ): string {
		unset( $attrs );
		$url   = (string) get_post_meta( $post_id, 'nct_trailer_url', true );
		$embed = Trailer::embed_url( $url );
		if ( '' === $embed ) {
			return '';
		}
		wp_enqueue_script( 'nocturne-trailer' );
		return sprintf(
			'<a class="nct-trailer__play" href="%s" rel="noopener" data-embed="%s" data-title="%s">%s</a><p class="nct-trailer__note">%s</p>',
			esc_url( $url ),
			esc_url( $embed ),
			/* translators: %s: film title. */
			esc_attr( sprintf( __( 'Trailer for %s', 'nocturne-core' ), self::title( $post_id ) ) ),
			esc_html__( 'Play trailer', 'nocturne-core' ),
			esc_html( str_contains( $embed, 'vimeo' ) ? __( 'Playing loads the video from Vimeo.', 'nocturne-core' ) : __( 'Playing loads the video from YouTube.', 'nocturne-core' ) )
		);
	}

	/**
	 * Links for the current person.
	 *
	 * @param array $attrs   Attributes.
	 * @param int   $post_id Person ID.
	 */
	public function person_links( array $attrs, int $post_id ): string {
		unset( $attrs );
		$html = '';
		foreach ( ContentTypes::PERSON === get_post_type( $post_id ) ? get_post_meta( $post_id, 'nct_links', false ) : array() as $url ) {
			$html .= sprintf( '<li><a href="%s" rel="noopener">%s</a></li>', esc_url( $url, array( 'https' ) ), esc_html( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		}
		return '' === $html ? '' : '<ul class="nct-links" role="list">' . $html . '</ul>';
	}

	/**
	 * Post title as plain text, ready for escaping.
	 *
	 * @param int $id Post ID.
	 */
	private static function title( int $id ): string {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
	}
}

<?php
/**
 * Post types and taxonomies.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core\Content;

use Nocturne\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the four festival content types and their taxonomies.
 */
final class ContentTypes implements Module {

	public const FILM      = 'nct_film';
	public const SCREENING = 'nct_screening';
	public const PERSON    = 'nct_person';
	public const DISPATCH  = 'nct_dispatch';

	public const TYPES = array( self::FILM, self::SCREENING, self::PERSON, self::DISPATCH );

	/** Capability for creating and editing genres, countries and so on. */
	public const TERMS_CAP = 'nocturne_manage_terms';

	/**
	 * Attach hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_types' ) );
		add_action( 'init', array( $this, 'register_taxonomies' ) );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
	}

	/**
	 * Register the post types. Archives replace hand-made listing pages.
	 */
	public function register_types(): void {
		$types = array(
			self::FILM      => array(
				'slug'   => 'programme',
				'icon'   => 'dashicons-video-alt2',
				'prompt' => __( 'Write the synopsis here.', 'nocturne-core' ),
				'labels' => array(
					'name'               => __( 'Films', 'nocturne-core' ),
					'singular_name'      => __( 'Film', 'nocturne-core' ),
					'add_new_item'       => __( 'Add a film', 'nocturne-core' ),
					'edit_item'          => __( 'Edit film', 'nocturne-core' ),
					'view_item'          => __( 'View film', 'nocturne-core' ),
					'search_items'       => __( 'Search films', 'nocturne-core' ),
					'not_found'          => __( 'No films yet.', 'nocturne-core' ),
					'all_items'          => __( 'All films', 'nocturne-core' ),
					'archives'           => __( 'Programme', 'nocturne-core' ),
					'featured_image'     => __( 'Poster', 'nocturne-core' ),
					'set_featured_image' => __( 'Choose a poster', 'nocturne-core' ),
				),
			),
			self::SCREENING => array(
				'slug'   => 'schedule',
				'icon'   => 'dashicons-calendar-alt',
				'prompt' => __( 'Describe this screening (optional).', 'nocturne-core' ),
				'labels' => array(
					'name'          => __( 'Screenings', 'nocturne-core' ),
					'singular_name' => __( 'Screening', 'nocturne-core' ),
					'add_new_item'  => __( 'Add a screening', 'nocturne-core' ),
					'edit_item'     => __( 'Edit screening', 'nocturne-core' ),
					'view_item'     => __( 'View screening', 'nocturne-core' ),
					'search_items'  => __( 'Search screenings', 'nocturne-core' ),
					'not_found'     => __( 'No screenings yet.', 'nocturne-core' ),
					'all_items'     => __( 'All screenings', 'nocturne-core' ),
					'archives'      => __( 'Schedule', 'nocturne-core' ),
				),
			),
			self::PERSON    => array(
				'slug'   => 'jury',
				'icon'   => 'dashicons-groups',
				'prompt' => __( 'Write the biography here.', 'nocturne-core' ),
				'labels' => array(
					'name'               => __( 'Jury & Guests', 'nocturne-core' ),
					'singular_name'      => __( 'Person', 'nocturne-core' ),
					'add_new_item'       => __( 'Add a person', 'nocturne-core' ),
					'edit_item'          => __( 'Edit person', 'nocturne-core' ),
					'view_item'          => __( 'View person', 'nocturne-core' ),
					'search_items'       => __( 'Search people', 'nocturne-core' ),
					'not_found'          => __( 'No people yet.', 'nocturne-core' ),
					'all_items'          => __( 'All people', 'nocturne-core' ),
					'archives'           => __( 'Jury & Guests', 'nocturne-core' ),
					'featured_image'     => __( 'Photo', 'nocturne-core' ),
					'set_featured_image' => __( 'Choose a photo', 'nocturne-core' ),
				),
			),
			self::DISPATCH  => array(
				'slug'   => 'dispatches',
				'icon'   => 'dashicons-megaphone',
				'prompt' => __( 'Write the dispatch here.', 'nocturne-core' ),
				'labels' => array(
					'name'          => __( 'Dispatches', 'nocturne-core' ),
					'singular_name' => __( 'Dispatch', 'nocturne-core' ),
					'add_new_item'  => __( 'Add a dispatch', 'nocturne-core' ),
					'edit_item'     => __( 'Edit dispatch', 'nocturne-core' ),
					'view_item'     => __( 'View dispatch', 'nocturne-core' ),
					'search_items'  => __( 'Search dispatches', 'nocturne-core' ),
					'not_found'     => __( 'No dispatches yet.', 'nocturne-core' ),
					'all_items'     => __( 'All dispatches', 'nocturne-core' ),
					'archives'      => __( 'Dispatches', 'nocturne-core' ),
				),
			),
		);

		$position = 20;
		foreach ( $types as $type => $args ) {
			register_post_type( // phpcs:ignore WordPress.NamingConventions.ValidPostTypeSlug.NotStringLiteral -- Class constants.
				$type,
				array(
					'labels'          => $args['labels'],
					'public'          => true,
					'has_archive'     => true,
					'show_in_rest'    => true,
					'menu_icon'       => $args['icon'],
					'menu_position'   => $position++,
					'rewrite'         => array(
						'slug'       => $args['slug'],
						'with_front' => false,
					),
					'capability_type' => array( $type, $type . 's' ),
					'map_meta_cap'    => true,
					// custom-fields is what exposes registered meta to the editor.
					'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields', 'page-attributes' ),
					'template'        => array( array( 'core/paragraph', array( 'placeholder' => $args['prompt'] ) ) ),
				)
			);
		}//end foreach
	}

	/**
	 * Register taxonomies. All are checkbox lists, to prevent typos.
	 */
	public function register_taxonomies(): void {
		$taxonomies = array(
			'nct_genre'   => array( self::FILM, 'genre', __( 'Genres', 'nocturne-core' ), __( 'Genre', 'nocturne-core' ) ),
			'nct_section' => array( self::FILM, 'section', __( 'Competition sections', 'nocturne-core' ), __( 'Competition section', 'nocturne-core' ) ),
			'nct_country' => array( self::FILM, 'country', __( 'Countries', 'nocturne-core' ), __( 'Country', 'nocturne-core' ) ),
			'nct_topic'   => array( self::DISPATCH, 'topic', __( 'Topics', 'nocturne-core' ), __( 'Topic', 'nocturne-core' ) ),
		);

		foreach ( $taxonomies as $taxonomy => list( $type, $slug, $plural, $singular ) ) {
			register_taxonomy(
				$taxonomy,
				$type,
				array(
					'labels'            => array(
						'name'          => $plural,
						'singular_name' => $singular,
					),
					'hierarchical'      => true,
					'show_in_rest'      => true,
					'show_admin_column' => true,
					'rewrite'           => array(
						'slug'       => $slug,
						'with_front' => false,
					),
					'capabilities'      => array(
						'manage_terms' => self::TERMS_CAP,
						'edit_terms'   => self::TERMS_CAP,
						'delete_terms' => self::TERMS_CAP,
						'assign_terms' => 'edit_' . $type . 's',
					),
				)
			);
		}//end foreach
	}

	/**
	 * Tell editors what the title field is for.
	 *
	 * @param string   $text Default placeholder.
	 * @param \WP_Post $post Post being edited.
	 */
	public function title_placeholder( string $text, \WP_Post $post ): string {
		return match ( $post->post_type ) {
			self::FILM      => __( 'Film title', 'nocturne-core' ),
			self::SCREENING => __( 'Screening name', 'nocturne-core' ),
			self::PERSON    => __( 'Full name', 'nocturne-core' ),
			self::DISPATCH  => __( 'Headline', 'nocturne-core' ),
			default         => $text,
		};
	}
}

<?php
/**
 * Demo content. Run with `make seed`. Never deployed.
 *
 * Items are matched by a seed key and skipped if present, so running this
 * again never overwrites an editor's changes.
 *
 * @package Nocturne
 */

defined( 'WP_CLI' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';

// Bring in the real block-safe behaviour of a logged-in admin.
wp_set_current_user( 1 );

$data  = json_decode( (string) file_get_contents( __DIR__ . '/data.json' ), true, 32, JSON_THROW_ON_ERROR );
$made  = 0;
$find  = static function ( string $type, string $key ): int {
	$ids = get_posts(
		array(
			'post_type'   => $type,
			'post_status' => 'any',
			'meta_key'    => '_nct_seed',
			'meta_value'  => $key,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	return (int) ( $ids[0] ?? 0 );
};
$text  = static fn( array $paragraphs ): string => implode(
	"\n\n",
	array_map( static fn( string $p ): string => "<!-- wp:paragraph -->\n<p>" . esc_html( $p ) . "</p>\n<!-- /wp:paragraph -->", $paragraphs )
);
$image = static function ( string $file, int $post_id, string $alt ): void {
	$temp = wp_tempnam( $file );
	copy( __DIR__ . "/images/{$file}", $temp );
	$id = media_handle_sideload(
		array(
			'name'     => $file,
			'tmp_name' => $temp,
		),
		$post_id,
		$alt
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "{$file}: " . $id->get_error_message() );
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	set_post_thumbnail( $post_id, $id );
};
$post  = static function ( string $type, string $slug, array $args, array $meta = array() ) use ( $find, &$made ): array {
	$id = $find( $type, $slug );
	if ( $id ) {
		return array( $id, false );
	}
	$id = wp_insert_post(
		wp_slash(
			$args + array(
				'post_type'   => $type,
				'post_name'   => $slug,
				'post_status' => 'publish',
				'meta_input'  => $meta + array( '_nct_seed' => $slug ),
			)
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "{$slug}: " . $id->get_error_message() );
	}
	++$made;
	return array( $id, true );
};
$terms = static function ( int $post_id, string $taxonomy, array $names ): void {
	$ids = array();
	foreach ( $names as $name ) {
		$term  = term_exists( $name, $taxonomy );
		$term  = $term ? $term : wp_insert_term( $name, $taxonomy );
		$ids[] = (int) $term['term_id'];
	}
	wp_set_object_terms( $post_id, $ids, $taxonomy );
};

$film_ids = array();
foreach ( $data['films'] as $film ) {
	list( $id, $new ) = $post(
		'nct_film',
		$film['slug'],
		array(
			'post_title'   => $film['title'],
			'post_content' => $text( $film['text'] ),
			'post_excerpt' => $film['text'][0],
		),
		array(
			'nct_director' => $film['director'],
			'nct_runtime'  => $film['runtime'],
			'nct_year'     => $film['year'],
			'nct_language' => $film['language'],
			'nct_rating'   => $film['rating'],
		)
	);
	$film_ids[ $film['slug'] ] = $id;
	if ( $new ) {
		$terms( $id, 'nct_genre', $film['genres'] );
		$terms( $id, 'nct_section', array( $film['section'] ) );
		$terms( $id, 'nct_country', array( $film['country'] ) );
		$image( "film-{$film['slug']}.webp", $id, "Poster for {$film['title']}" );
	}
}

foreach ( $data['people'] as $i => $person ) {
	list( $id, $new ) = $post(
		'nct_person',
		$person['slug'],
		array(
			'post_title'   => $person['title'],
			'post_content' => $text( array( $person['text'] ) ),
			'post_excerpt' => $person['text'],
			'menu_order'   => $i,
		),
		array(
			'nct_role'       => $person['role'],
			'nct_profession' => $person['profession'],
			'nct_country'    => $person['country'],
		)
	);
	if ( $new ) {
		$image( "person-{$person['slug']}.webp", $id, "Portrait illustration of {$person['title']}" );
	}
}

// The festival opens 60 days from the first run, so the demo is never in the past.
$opens = get_option( 'nct_seed_opens' );
if ( ! $opens ) {
	$opens = current_datetime()->modify( '+60 days' )->format( 'Y-m-d' );
	add_option( 'nct_seed_opens', $opens, '', false );
}
foreach ( $data['screenings'] as $screening ) {
	list( $id, $new ) = $post(
		'nct_screening',
		$screening['slug'],
		array(
			'post_title'   => $screening['title'],
			'post_content' => $text( array( $screening['text'] ) ),
			'post_excerpt' => $screening['text'],
		),
		array(
			'nct_starts_at'         => ( new DateTimeImmutable( $opens ) )->modify( "+{$screening['day']} days" )->format( 'Y-m-d' ) . 'T' . $screening['time'],
			'nct_venue'             => $screening['venue'],
			'nct_capacity'          => $screening['capacity'],
			'nct_registration_open' => $screening['open'],
		)
	);
	if ( $new ) {
		foreach ( $screening['films'] as $slug ) {
			add_post_meta( $id, 'nct_film_ids', $film_ids[ $slug ] );
		}
	}
}

foreach ( $data['dispatches'] as $i => $dispatch ) {
	list( $id, $new ) = $post(
		'nct_dispatch',
		$dispatch['slug'],
		array(
			'post_title'   => $dispatch['title'],
			'post_content' => $text( $dispatch['text'] ),
			'post_excerpt' => $dispatch['text'][0],
			'post_date'    => current_datetime()->modify( '-' . ( $i * 3 + 1 ) . ' days' )->format( 'Y-m-d H:i:s' ),
		),
		array( 'nct_pinned' => $dispatch['pinned'] )
	);
	if ( $new ) {
		$terms( $id, 'nct_topic', array( $dispatch['topic'] ) );
		$image( "dispatch-{$dispatch['slug']}.webp", $id, 'Abstract illustration' );
	}
}

$pages = array(
	'home'            => array( 'Home', 'Ten nights of short films by the sea.' ),
	'about'           => array( 'About', 'Nocturne is a fictional festival of short films, held over ten nights in the harbour city of Vellamar. It was built as a portfolio project.' ),
	'register'        => array( 'Reserve a Seat', 'The reservation form is being built.' ),
	'privacy-policy'  => array( 'Privacy Policy', 'This page is being written.' ),
	'accessibility'   => array( 'Accessibility Statement', 'This page is being written.' ),
	'admin-handbook'  => array( 'Admin Handbook', 'This page is being written.' ),
	'benchmark'       => array( 'Benchmark', 'This page is being researched.' ),
);
foreach ( $pages as $slug => list( $title, $body ) ) {
	list( $id, $new ) = $post(
		'page',
		$slug,
		array(
			'post_title'   => $title,
			'post_content' => $text( array( $body ) ),
		)
	);
	if ( $new && 'home' === $slug ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id );
	} elseif ( $new && 'privacy-policy' === $slug ) {
		update_option( 'wp_page_for_privacy_policy', $id );
	}
}

WP_CLI::success( "{$made} items created. Festival opens {$opens}." );

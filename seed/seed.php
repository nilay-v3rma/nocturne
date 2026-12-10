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

/**
 * Turn simple Markdown into WordPress blocks: headings, paragraphs, lists, tables,
 * and lines that are already block markup.
 *
 * @param string $markdown Markdown.
 */
function nct_seed_markdown( string $markdown ): string {
	$inline = static fn( string $s ): string => preg_replace(
		array( '/`([^`]+)`/', '/\*\*([^*]+)\*\*/', '/\[([^\]]+)\]\(([^)\s]+)\)/' ),
		array( '<code>$1</code>', '<strong>$1</strong>', '<a href="$2">$1</a>' ),
		htmlspecialchars( $s, ENT_NOQUOTES )
	);
	$cells  = static fn( string $row, string $tag ): string => '<tr>' . implode( '', array_map( static fn( string $c ): string => "<{$tag}>" . $inline( trim( $c ) ) . "</{$tag}>", explode( '|', trim( trim( $row ), '|' ) ) ) ) . '</tr>';

	$out = array();
	foreach ( preg_split( '/\n\s*\n/', trim( $markdown ) ) as $chunk ) {
		$lines = explode( "\n", trim( $chunk ) );
		if ( str_starts_with( $chunk, '![' ) ) {
			continue; // Documentation images are not uploaded.
		} elseif ( str_starts_with( $chunk, '<!-- wp:' ) ) {
			$out[] = $chunk;
		} elseif ( preg_match( '/^# /', $chunk ) ) {
			continue; // The page title is set separately.
		} elseif ( preg_match( '/^(##+) (.+)$/', $chunk, $m ) ) {
			$level = strlen( $m[1] );
			$out[] = ( 2 === $level ? '<!-- wp:heading -->' : "<!-- wp:heading {\"level\":{$level}} -->" ) . "\n<h{$level} class=\"wp-block-heading\">" . $inline( $m[2] ) . "</h{$level}>\n<!-- /wp:heading -->";
		} elseif ( str_starts_with( $chunk, '|' ) ) {
			$body  = implode( '', array_map( static fn( string $l ): string => $cells( $l, 'td' ), array_slice( $lines, 2 ) ) );
			$out[] = '<!-- wp:table {"hasFixedLayout":false,"align":"wide"} -->' . "\n" . '<figure class="wp-block-table alignwide"><table><thead>' . $cells( $lines[0], 'th' ) . "</thead><tbody>{$body}</tbody></table></figure>\n<!-- /wp:table -->";
		} elseif ( preg_match( '/^(- |\d+\. )/', $chunk, $m ) ) {
			$ordered = '- ' !== $m[1];
			$items   = implode( '', array_map( static fn( string $l ): string => "<!-- wp:list-item -->\n<li>" . $inline( preg_replace( '/^(- |\d+\. )/', '', $l ) ) . "</li>\n<!-- /wp:list-item -->\n", $lines ) );
			$out[]   = $ordered ? "<!-- wp:list {\"ordered\":true} -->\n<ol class=\"wp-block-list\">{$items}</ol>\n<!-- /wp:list -->" : "<!-- wp:list -->\n<ul class=\"wp-block-list\">{$items}</ul>\n<!-- /wp:list -->";
		} else {
			$out[] = "<!-- wp:paragraph -->\n<p>" . $inline( implode( ' ', $lines ) ) . "</p>\n<!-- /wp:paragraph -->";
		}
	}
	return implode( "\n\n", $out );
}

// WP-CLI has no web request, so WordPress would otherwise write http:// addresses.
$_SERVER['HTTPS'] = str_starts_with( home_url(), 'https:' ) ? 'on' : '';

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
	'home'           => 'Home',
	'about'          => 'About',
	'register'       => 'Reserve a Seat',
	'privacy-policy' => 'Privacy Policy',
	'accessibility'  => 'Accessibility Statement',
	'admin-handbook' => 'Admin Handbook',
	'benchmark'      => 'Benchmark',
);
foreach ( $pages as $slug => $title ) {
	$body = 'home' === $slug
		// Copy the pattern's blocks in, because the Site Editor does not preview a bare reference.
		? serialize_blocks( resolve_pattern_blocks( parse_blocks( '<!-- wp:pattern {"slug":"nocturne-theme/home"} /-->' ) ) )
		: nct_seed_markdown( (string) file_get_contents( 'admin-handbook' === $slug ? __DIR__ . '/../docs/ADMIN-HANDBOOK.md' : __DIR__ . "/pages/{$slug}.md" ) );
	list( $id, $new ) = $post(
		'page',
		$slug,
		array(
			'post_title'   => $title,
			'post_content' => $body,
			'post_excerpt' => 'benchmark' === $slug ? 'How Nocturne compares with four public festival and institution websites.' : '',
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

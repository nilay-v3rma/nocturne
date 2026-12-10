<?php
/**
 * Title: Featured films
 * Slug: nocturne-theme/featured-films
 * Categories: nocturne
 * Inserter: true
 *
 * @package Nocturne\Theme
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|60"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--60)"><!-- wp:group {"className":"nct-section-head","layout":{"type":"flex","justifyContent":"space-between"}} -->
<div class="wp-block-group nct-section-head"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'On the programme', 'nocturne-theme' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p><a href="<?php echo esc_url( home_url( '/programme/' ) ); ?>"><?php esc_html_e( 'All films', 'nocturne-theme' ); ?></a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- wp:query {"queryId":11,"query":{"perPage":4,"postType":"nct_film","order":"desc","orderBy":"date","inherit":false},"className":"nct-film-grid"} -->
<div class="wp-block-query nct-film-grid"><!-- wp:post-template {"layout":{"type":"grid","columnCount":4,"minimumColumnWidth":"9rem"}} -->
<!-- wp:post-featured-image {"aspectRatio":"2/3","sizeSlug":"medium_large"} /-->
<!-- wp:post-title {"level":3,"isLink":true} /-->
<!-- wp:nocturne/details /-->
<!-- /wp:post-template --></div>
<!-- /wp:query --></div>
<!-- /wp:group -->

<?php
/**
 * Title: Latest dispatches
 * Slug: nocturne-theme/latest-dispatches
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
<h2 class="wp-block-heading"><?php esc_html_e( 'Dispatches', 'nocturne-theme' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p><a href="<?php echo esc_url( home_url( '/dispatches/' ) ); ?>"><?php esc_html_e( 'All dispatches', 'nocturne-theme' ); ?></a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- wp:query {"queryId":13,"query":{"perPage":3,"postType":"nct_dispatch","order":"desc","orderBy":"date","inherit":false},"className":"nct-dispatches"} -->
<div class="wp-block-query nct-dispatches"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"16rem"}} -->
<!-- wp:post-featured-image {"aspectRatio":"16/9","sizeSlug":"medium_large"} /-->
<!-- wp:post-date /-->
<!-- wp:post-title {"level":3,"isLink":true,"fontSize":"large"} /-->
<!-- wp:post-excerpt {"excerptLength":24} /-->
<!-- /wp:post-template --></div>
<!-- /wp:query --></div>
<!-- /wp:group -->

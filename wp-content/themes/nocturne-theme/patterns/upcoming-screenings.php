<?php
/**
 * Title: Upcoming screenings
 * Slug: nocturne-theme/upcoming-screenings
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
<h2 class="wp-block-heading"><?php esc_html_e( 'Next screenings', 'nocturne-theme' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p><a href="<?php echo esc_url( home_url( '/schedule/' ) ); ?>"><?php esc_html_e( 'Full schedule', 'nocturne-theme' ); ?></a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- wp:nocturne/schedule {"limit":4} /--></div>
<!-- /wp:group -->

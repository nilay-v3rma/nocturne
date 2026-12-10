<?php
/**
 * Title: Hero
 * Slug: nocturne-theme/hero
 * Categories: nocturne
 * Inserter: true
 *
 * @package Nocturne\Theme
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"full","className":"nct-hero","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull nct-hero"><!-- wp:cover {"url":"<?php echo esc_url( get_theme_file_uri( 'assets/images/hero.webp' ) ); ?>","dimRatio":0,"isUserOverlayColor":true,"focalPoint":{"x":0.77,"y":0.5},"isDark":true} -->
<div class="wp-block-cover"><img class="wp-block-cover__image-background" alt="" src="<?php echo esc_url( get_theme_file_uri( 'assets/images/hero.webp' ) ); ?>" style="object-position:77% 50%" data-object-fit="cover" data-object-position="77% 50%"/><span aria-hidden="true" class="wp-block-cover__background has-background-dim-0 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:heading {"level":1,"fontSize":"display"} -->
<h1 class="wp-block-heading has-display-font-size"><?php esc_html_e( 'Short films for long nights', 'nocturne-theme' ); ?></h1>
<!-- /wp:heading --></div></div>
<!-- /wp:cover -->
<!-- wp:group {"className":"nct-hero__bar","style":{"spacing":{"padding":{"left":"var:custom|gutter","right":"var:custom|gutter"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group nct-hero__bar" style="padding-right:var(--wp--custom--gutter);padding-left:var(--wp--custom--gutter)"><!-- wp:group {"layout":{"type":"flex","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:group {"style":{"spacing":{"blockGap":"0.25rem"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:nocturne/festival-dates /-->
<!-- wp:paragraph {"textColor":"muted"} -->
<p class="has-muted-color has-text-color"><?php esc_html_e( 'Vellamar harbour, after sunset', 'nocturne-theme' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/register/' ) ); ?>"><?php esc_html_e( 'Reserve a seat', 'nocturne-theme' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

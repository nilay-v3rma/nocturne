<?php
/**
 * Title: Header
 * Slug: nocturne-theme/header
 * Categories: nocturne
 * Inserter: false
 *
 * @package Nocturne\Theme
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"full","className":"nct-header","layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull nct-header"><!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:site-title {"level":0} /-->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:navigation {"ariaLabel":"<?php esc_attr_e( 'Main', 'nocturne-theme' ); ?>","overlayMenu":"mobile","layout":{"type":"flex"}} -->
<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Programme', 'nocturne-theme' ); ?>","url":"<?php echo esc_url( home_url( '/programme/' ) ); ?>","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Schedule', 'nocturne-theme' ); ?>","url":"<?php echo esc_url( home_url( '/schedule/' ) ); ?>","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Jury & Guests', 'nocturne-theme' ); ?>","url":"<?php echo esc_url( home_url( '/jury/' ) ); ?>","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Dispatches', 'nocturne-theme' ); ?>","url":"<?php echo esc_url( home_url( '/dispatches/' ) ); ?>","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'About', 'nocturne-theme' ); ?>","url":"<?php echo esc_url( home_url( '/about/' ) ); ?>","kind":"custom"} /-->
<!-- /wp:navigation -->
<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/register/' ) ); ?>"><?php esc_html_e( 'Reserve a seat', 'nocturne-theme' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

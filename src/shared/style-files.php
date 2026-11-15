<?php
/**
 * Printing CSS that belongs to one page, from PHP, through the style API.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a page's own CSS as an inline style on a registered handle, once per handle. It prints with the late
 * styles: in the footer, after every stylesheet in the head, which is where a style tag in the page body sat.
 *
 * @param string $handle Style handle (it names the CSS, e.g. 'cp-website-taxonomy-manage').
 * @param string $css    The CSS.
 * @return void
 */
function mankai_portal_add_inline_style( $handle, $css ) {
	if ( wp_style_is( $handle, 'registered' ) ) {
		return;
	}
	wp_register_style( $handle, false, array(), defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	wp_enqueue_style( $handle );
	wp_add_inline_style( $handle, $css );
}

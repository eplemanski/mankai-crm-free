<?php
/**
 * Shared CRM form shortcode shells.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wrap CRM shortcode markup in .mk-formcard.
 *
 * @param string $inner   Inner HTML.
 * @param string $variant Optional `flat` to drop the raised card.
 * @return string
 */
function mankai_website_render_formcard( $inner, $variant = '' ) {
	$inner    = (string) $inner;
	$explicit = is_string( $variant ) ? trim( $variant ) : '';
	$resolved = function_exists( 'mankai_website_form_wrapper_resolve_variant' )
		? mankai_website_form_wrapper_resolve_variant( $explicit, array( 'variant' => $explicit ) )
		: ( 'flat' === $explicit ? 'bare' : ( '' !== $explicit ? $explicit : 'bare' ) );
	$class    = 'mk-formcard mk-form-wrap mk-form-wrap--' . $resolved;
	if ( 'flat' === $explicit || 'bare' === $explicit ) {
		$class .= ' mk-formcard--flat';
	}
	if ( '' === trim( $inner ) ) {
		return '<div class="' . $class . '" data-mk-variant="' . ( function_exists( 'mankai_website_render_esc_attr' ) ? mankai_website_render_esc_attr( $resolved ) : $resolved ) . '">' . mankai_website_render_empty( __( 'This form will appear here.', 'mankai-crm' ) ) . '</div>';
	}
	return '<div class="' . $class . '" data-mk-variant="' . ( function_exists( 'mankai_website_render_esc_attr' ) ? mankai_website_render_esc_attr( $resolved ) : $resolved ) . '">' . $inner . '</div>';
}


/**
 * Contact form shortcode shell.
 *
 * @param array<string,mixed> $args layout (form-wrapper id). Safe with array().
 * @return string
 */
function mankai_website_render_contact_form( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( function_exists( 'mankai_fb_enqueue_portal_css_for_public_forms' ) ) {
		mankai_fb_enqueue_portal_css_for_public_forms( true );
	}
	$inner = function_exists( 'do_shortcode' ) ? (string) do_shortcode( '[mankai_crm_contact_form]' ) : '';
	if ( isset( $args['layout'] ) && '' !== trim( (string) $args['layout'] ) ) {
		return mankai_website_render_formcard( $inner, (string) $args['layout'] );
	}
	return mankai_website_render_formcard( $inner, 'flat' );
}


/**
 * Gift card purchase shortcode shell.
 *
 * @param array<string,mixed> $args layout (form-wrapper id). Safe with array().
 * @return string
 */
function mankai_website_render_gift_card( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( function_exists( 'mankai_gc_purchase_enqueue_portal_css' ) ) {
		mankai_gc_purchase_enqueue_portal_css();
	}
	$inner = function_exists( 'do_shortcode' ) ? (string) do_shortcode( '[mankai_gift_card]' ) : '';
	if ( isset( $args['layout'] ) && '' !== trim( (string) $args['layout'] ) ) {
		return mankai_website_render_formcard( $inner, (string) $args['layout'] );
	}
	return mankai_website_render_formcard( $inner );
}

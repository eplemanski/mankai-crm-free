<?php
/**
 * Where a client was when they sent a message: the place names staff read ("their invoices page").
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The place name for the public website (compared against in the activity sentence).
 *
 * @return string
 */
function mankai_conv_context_website_place() {
	return __( 'the website', 'mankai-crm' );
}

/**
 * Human place-name for a stored context (galleries, an invoice, …).
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_place( array $row ) {
	$type    = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$route   = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	$title   = sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) );
	$key     = '' !== $type ? $type : $route;

	$places = array(
		'gallery'            => __( 'their galleries', 'mankai-crm' ),
		'galleries'          => __( 'their galleries', 'mankai-crm' ),
		'gallery_view'       => __( 'a gallery', 'mankai-crm' ),
		'invoice'            => __( 'an invoice', 'mankai-crm' ),
		'invoice_view'       => __( 'an invoice', 'mankai-crm' ),
		'billing'            => __( 'their invoices', 'mankai-crm' ),
		'quote'              => __( 'a quote', 'mankai-crm' ),
		'quotes'             => __( 'their quotes', 'mankai-crm' ),
		'quote_view'         => __( 'a quote', 'mankai-crm' ),
		'session'            => __( 'a session', 'mankai-crm' ),
		'sessions'           => __( 'their sessions', 'mankai-crm' ),
		'session_view'       => __( 'a session', 'mankai-crm' ),
		'print_order'        => __( 'a print order', 'mankai-crm' ),
		'print_orders'       => __( 'their print orders', 'mankai-crm' ),
		'print_shop'         => __( 'the print shop', 'mankai-crm' ),
		'questionnaire'      => __( 'a questionnaire', 'mankai-crm' ),
		'questionnaire_view' => __( 'a questionnaire', 'mankai-crm' ),
		'questionnaire_fill' => __( 'a questionnaire', 'mankai-crm' ),
		'contract'           => __( 'a contract', 'mankai-crm' ),
		'documents'          => __( 'their documents', 'mankai-crm' ),
		'package'            => __( 'a package', 'mankai-crm' ),
		'product'            => __( 'a product', 'mankai-crm' ),
		'booking'            => __( 'a booking', 'mankai-crm' ),
		'lead'               => __( 'a lead', 'mankai-crm' ),
		'home'               => __( 'their portal home', 'mankai-crm' ),
		'dashboard'          => __( 'their portal home', 'mankai-crm' ),
		'messages'           => __( 'messages', 'mankai-crm' ),
		'account'            => __( 'account settings', 'mankai-crm' ),
		'settings'           => __( 'account settings', 'mankai-crm' ),
		'transactions'       => __( 'their transactions', 'mankai-crm' ),
	);

	if ( 'page' === $key ) {
		return '' !== $title ? $title : mankai_conv_context_website_place();
	}
	if ( isset( $places[ $key ] ) ) {
		return $places[ $key ];
	}
	if ( 'widget' === $surface ) {
		return mankai_conv_context_website_place();
	}
	if ( 'portal' === $surface && '' === $route ) {
		return __( 'their portal home', 'mankai-crm' );
	}
	if ( '' !== $title ) {
		return $title;
	}
	if ( '' !== $route ) {
		return __( 'a page', 'mankai-crm' );
	}
	return '';
}

/**
 * Human page name for the popup (“their invoices page”).
 *
 * @param array<string, mixed> $row Message.
 * @return string
 */
function mankai_conv_context_activity_page( array $row ) {
	$type    = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$route   = sanitize_key( (string) ( $row['ctx_route'] ?? '' ) );
	$surface = sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) );
	$key     = '' !== $type ? $type : $route;

	$pages = array(
		'gallery'            => __( 'their galleries page', 'mankai-crm' ),
		'galleries'          => __( 'their galleries page', 'mankai-crm' ),
		'gallery_view'       => __( 'their galleries page', 'mankai-crm' ),
		'invoice'            => __( 'their invoices page', 'mankai-crm' ),
		'invoice_view'       => __( 'their invoices page', 'mankai-crm' ),
		'billing'            => __( 'their invoices page', 'mankai-crm' ),
		'quote'              => __( 'their quotes page', 'mankai-crm' ),
		'quotes'             => __( 'their quotes page', 'mankai-crm' ),
		'quote_view'         => __( 'their quotes page', 'mankai-crm' ),
		'session'            => __( 'their sessions page', 'mankai-crm' ),
		'sessions'           => __( 'their sessions page', 'mankai-crm' ),
		'session_view'       => __( 'their sessions page', 'mankai-crm' ),
		'booking'            => __( 'their sessions page', 'mankai-crm' ),
		'print_order'        => __( 'their print orders page', 'mankai-crm' ),
		'print_orders'       => __( 'their print orders page', 'mankai-crm' ),
		'print_shop'         => __( 'the print shop', 'mankai-crm' ),
		'questionnaire'      => __( 'a questionnaire', 'mankai-crm' ),
		'questionnaire_view' => __( 'a questionnaire', 'mankai-crm' ),
		'questionnaire_fill' => __( 'a questionnaire', 'mankai-crm' ),
		'contract'           => __( 'their documents page', 'mankai-crm' ),
		'documents'          => __( 'their documents page', 'mankai-crm' ),
		'package'            => __( 'a package page', 'mankai-crm' ),
		'product'            => __( 'a product page', 'mankai-crm' ),
		'lead'               => __( 'a lead page', 'mankai-crm' ),
		'home'               => __( 'their portal home', 'mankai-crm' ),
		'dashboard'          => __( 'their portal home', 'mankai-crm' ),
		'messages'           => __( 'Messages', 'mankai-crm' ),
		'account'            => __( 'account settings', 'mankai-crm' ),
		'settings'           => __( 'account settings', 'mankai-crm' ),
		'transactions'       => __( 'their transactions page', 'mankai-crm' ),
	);

	if ( 'page' === $key || 'widget' === $surface ) {
		return mankai_conv_context_website_place();
	}
	if ( isset( $pages[ $key ] ) ) {
		return $pages[ $key ];
	}
	if ( 'portal' === $surface && '' === $route ) {
		return __( 'their portal home', 'mankai-crm' );
	}
	return '';
}

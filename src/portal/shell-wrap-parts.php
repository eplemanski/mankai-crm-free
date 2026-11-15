<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the data attributes of the build fingerprint, which are printed only when WP_DEBUG is on.
 *
 * @return string Attribute markup, or an empty string.
 */
function mankai_portal_get_shell_build_attr() {
	$fingerprint   = function_exists( 'mankai_portal_get_build_fingerprint' ) ? mankai_portal_get_build_fingerprint() : array();
	$build_release = sanitize_text_field( (string) ( $fingerprint['release'] ?? ( defined( 'MANKAI_PORTAL_RELEASE_LABEL' ) ? MANKAI_PORTAL_RELEASE_LABEL : '' ) ) );
	$build_version = sanitize_text_field( (string) ( $fingerprint['version'] ?? ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' ) ) );
	$build_css     = sanitize_text_field( (string) ( $fingerprint['css'] ?? '' ) );
	$build_js      = sanitize_text_field( (string) ( $fingerprint['js'] ?? '' ) );
	$build_attr    = '';
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		if ( '' !== $build_release ) {
			$build_attr .= ' data-build-release="' . esc_attr( $build_release ) . '"'; }
		if ( '' !== $build_version ) {
			$build_attr .= ' data-build-version="' . esc_attr( $build_version ) . '"'; }
		if ( '' !== $build_css ) {
			$build_attr .= ' data-build-css="' . esc_attr( $build_css ) . '"'; }
		if ( '' !== $build_js ) {
			$build_attr .= ' data-build-js="' . esc_attr( $build_js ) . '"'; }
	}

	return $build_attr;
}

/**
 * Returns the inline styles of the shell content area for a route.
 *
 * @param string $route_key     Current route key.
 * @param int    $top_offset    Top offset in pixels.
 * @param string $header_h_calc CSS height of the header.
 * @return array{inner:string,outer:string,main:string} Inline style values.
 */
function mankai_portal_get_shell_content_styles( $route_key, $top_offset, $header_h_calc ) {
	$is_gallery_view = ( 'gallery_view' === $route_key );
	$pwa_surface     = function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
	$gallery_flush   = $is_gallery_view && $pwa_surface;
	$is_flat_canvas  = in_array( $route_key, array( 'dashboard', 'sessions', 'session_view', 'print_shop', 'billing', 'transactions', 'settings', 'notifications', 'messages', 'documents', 'quote_view' ), true );
	$inner_style     = $is_gallery_view
		? 'flex:1;padding:0;background:transparent'
		: ( $is_flat_canvas
			? 'flex:1;padding:0;background:#fff'
			: 'flex:1;padding:28px;background:var(--cp-bg,#f1f4f6)' );
	$outer_style     = 'flex:1;margin-left:0;display:flex;flex-direction:column;min-width:0'
		. ( $is_gallery_view ? ';border-radius:0;background:transparent' : ( $is_flat_canvas ? ';background:#fff' : '' ) );
	$main_style      = $gallery_flush
		? 'display:flex;flex:1;margin-top:' . $top_offset . 'px;min-height:100vh;min-height:100dvh;position:relative;background:transparent'
		: 'display:flex;flex:1;margin-top:' . ( $is_gallery_view ? $top_offset . 'px' : $header_h_calc ) . ';min-height:calc(100vh - ' . $header_h_calc . ');min-height:calc(100dvh - ' . $header_h_calc . ');position:relative'
			. ( $is_gallery_view ? ';background:transparent' : ( $is_flat_canvas ? ';background:#fff' : '' ) );

	return array(
		'inner' => $inner_style,
		'outer' => $outer_style,
		'main'  => $main_style,
	);
}

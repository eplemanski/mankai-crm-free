<?php
/**
 * Website studio identity option. No Elementor types.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stored identity keys.
 *
 * @return array<int,string>
 */
function mankai_website_identity_keys() {
	return array(
		'studio_name',
		'logo_light_id',
		'logo_dark_id',
		'email',
		'phone',
		'address',
		'hours',
		'social_instagram',
		'social_facebook',
		'social_pinterest',
		'social_tiktok',
		'primary_cta_label',
		'primary_cta_url',
		'client_access_label',
		'client_access_url',
		'newsletter_url',
	);
}

/**
 * Empty identity row. client_access_url stays empty when a portal helper exists.
 *
 * @return array<string,string|int>
 */
function mankai_website_identity_defaults() {
	$out = array();
	foreach ( mankai_website_identity_keys() as $key ) {
		$out[ $key ] = ( 0 === substr_compare( $key, '_id', -3 ) ) ? 0 : '';
	}
	return $out;
}

/**
 * Sanitize a public URL.
 *
 * @param mixed $raw Raw URL.
 * @return string
 */
function mankai_website_sanitize_identity_url( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( function_exists( 'esc_url_raw' ) ) {
		return (string) esc_url_raw( $raw );
	}
	if ( function_exists( 'sanitize_url' ) ) {
		return (string) sanitize_url( $raw );
	}
	return $raw;
}

/**
 * Sanitize a posted or stored identity array.
 *
 * @param mixed $raw Raw option or partial.
 * @return array<string,string|int>
 */
function mankai_website_sanitize_identity( $raw ) {
	$raw  = is_array( $raw ) ? $raw : array();
	$out  = mankai_website_identity_defaults();
	$text = array( 'studio_name', 'phone', 'primary_cta_label', 'client_access_label' );
	$area = array( 'address', 'hours' );
	$urls = array(
		'social_instagram',
		'social_facebook',
		'social_pinterest',
		'social_tiktok',
		'primary_cta_url',
		'client_access_url',
		'newsletter_url',
	);

	foreach ( $text as $key ) {
		$val         = isset( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
		$out[ $key ] = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $val ) : trim( $val );
	}
	foreach ( $area as $key ) {
		$val         = isset( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
		$out[ $key ] = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $val ) : trim( $val );
	}
	foreach ( $urls as $key ) {
		$out[ $key ] = mankai_website_sanitize_identity_url( $raw[ $key ] ?? '' );
	}

	$email        = isset( $raw['email'] ) ? (string) $raw['email'] : '';
	$out['email'] = function_exists( 'sanitize_email' ) ? sanitize_email( $email ) : trim( $email );

	$out['logo_light_id'] = absint( $raw['logo_light_id'] ?? 0 );
	$out['logo_dark_id']  = absint( $raw['logo_dark_id'] ?? 0 );

	return $out;
}

/**
 * Stored identity merged with empty defaults.
 *
 * @return array<string,string|int>
 */
function mankai_website_get_identity() {
	$stored = function_exists( 'get_option' ) ? get_option( 'mankai_canvas_identity', array() ) : array();
	return mankai_website_sanitize_identity( $stored );
}

/**
 * Merge a partial identity and persist.
 *
 * @param array<string,mixed> $partial Partial fields.
 * @return array<string,string|int>
 */
function mankai_website_update_identity( $partial ) {
	$current = mankai_website_get_identity();
	$partial = is_array( $partial ) ? $partial : array();
	$clean   = mankai_website_sanitize_identity( array_merge( $current, $partial ) );
	if ( function_exists( 'update_option' ) ) {
		update_option( 'mankai_canvas_identity', $clean );
	}
	return $clean;
}

/**
 * Attachment URL for the light or dark logo.
 *
 * @param string $mode light|dark.
 * @return string
 */
function mankai_website_identity_logo_url( $mode = 'light' ) {
	$mode = ( 'dark' === $mode ) ? 'dark' : 'light';
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings   = mankai_portal_get_portal_foundation_settings();
		$shell      = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
		$dark       = isset( $shell['logo_url'] ) ? (string) $shell['logo_url'] : '';
		$light      = isset( $shell['logo_url_light'] ) ? (string) $shell['logo_url_light'] : '';
		$from_shell = ( 'dark' === $mode ) ? ( '' !== $light ? $light : $dark ) : ( '' !== $dark ? $dark : $light );
		if ( '' !== $from_shell ) {
			return $from_shell;
		}
	}
	$identity = mankai_website_get_identity();
	$id       = absint( $identity[ 'logo_' . $mode . '_id' ] ?? 0 );
	if ( $id < 1 && 'dark' === $mode ) {
		$id = absint( $identity['logo_light_id'] ?? 0 );
	}
	if ( $id < 1 ) {
		return '';
	}
	if ( function_exists( 'wp_get_attachment_image_url' ) ) {
		$url = wp_get_attachment_image_url( $id, 'medium_large' );
		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}
	}
	if ( function_exists( 'wp_get_attachment_url' ) ) {
		$url = wp_get_attachment_url( $id );
		return is_string( $url ) ? $url : '';
	}
	return '';
}

/**
 * Book CTA URL: stored value, else the live booking route.
 *
 * @return string
 */
function mankai_website_identity_primary_cta_url() {
	$identity = mankai_website_get_identity();
	$stored   = isset( $identity['primary_cta_url'] ) ? (string) $identity['primary_cta_url'] : '';
	if ( '' !== $stored ) {
		return $stored;
	}
	if ( function_exists( 'mankai_fb_get_booking_page_permalink' ) ) {
		return (string) mankai_fb_get_booking_page_permalink();
	}
	return '';
}

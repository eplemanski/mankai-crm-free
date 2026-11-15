<?php
/**
 * Design settings: the stored kit, the site default of a widget family, and the
 * theme-inherit switch.
 *
 * The kit is read from the `mankai_canvas_design_kit` option and the per-family
 * defaults from `mankai_canvas_design_components`. Both names are the ones sites
 * already store, so nothing migrates; the uninstall registry keeps them
 * (src/core/lifecycle.php). When no kit is stored, the kit is seeded from the
 * `mankai_canvas_appearance` option (colours, fonts, motion) and from the defaults.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log an unknown family or variant. Never fatal.
 *
 * @param string $kind family|variant|token.
 * @param string $id   Rejected id.
 * @return void
 */
function mankai_website_design_log_unknown( $kind, $id ) {
	$kind = (string) $kind;
	$id   = (string) $id;
	mankai_log( 'Mankai website kit: unknown ' . $kind . ' "' . $id . '", using the family default.' );
}

/**
 * Sanitize a variant id against the family list. Unknown ids fall back.
 *
 * @param string $family_id Family id.
 * @param mixed  $raw       Candidate.
 * @return string
 */
function mankai_website_design_sanitize_variant_id( $family_id, $raw ) {
	$family_id = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $family_id ) : strtolower( (string) $family_id );
	$raw       = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $raw ) : strtolower( (string) $raw );
	$default   = mankai_website_design_default( $family_id );

	if ( '' === $family_id || ! mankai_website_design_family( $family_id ) ) {
		if ( '' !== $family_id ) {
			mankai_website_design_log_unknown( 'family', $family_id );
		}
		return $default;
	}

	if ( '' !== $raw && mankai_website_design_variant_exists( $family_id, $raw ) ) {
		return $raw;
	}

	if ( '' !== $raw ) {
		$resolved = mankai_website_design_resolve_layout( $family_id, $raw );
		if ( $resolved !== $raw && mankai_website_design_variant_exists( $family_id, $resolved ) ) {
			return $resolved;
		}
		mankai_website_design_log_unknown( 'variant', $family_id . ':' . $raw );
	}
	return $default;
}

/**
 * Infer a palette id from stored appearance colours.
 *
 * @param array<string,mixed> $appearance Appearance row.
 * @return string
 */
function mankai_website_design_palette_from_appearance( $appearance ) {
	$appearance = is_array( $appearance ) ? $appearance : array();
	$colors     = isset( $appearance['colors'] ) && is_array( $appearance['colors'] ) ? $appearance['colors'] : array();
	$bg         = strtoupper( (string) ( $colors['background'] ?? '' ) );
	if ( '#F6F0E6' === $bg ) {
		return 'ivory-film';
	}
	return mankai_website_design_sanitize_variant_id( 'palette', 'warm-paper' );
}

/**
 * Infer a typography id from stored appearance fonts.
 *
 * @param array<string,mixed> $appearance Appearance row.
 * @return string
 */
function mankai_website_design_typography_from_appearance( $appearance ) {
	$appearance = is_array( $appearance ) ? $appearance : array();
	$fonts      = isset( $appearance['fonts'] ) && is_array( $appearance['fonts'] ) ? $appearance['fonts'] : array();
	$heading    = (string) ( $fonts['heading'] ?? '' );
	$body       = (string) ( $fonts['body'] ?? '' );
	if ( 'Cormorant Garamond' === $heading || 'Jost' === $body ) {
		return 'cormorant-jost';
	}
	return mankai_website_design_sanitize_variant_id( 'typography', 'montserrat-solo' );
}

/**
 * Kit seeded from the appearance option.
 *
 * @return array<string,mixed>
 */
function mankai_website_design_kit_from_legacy() {
	$appearance = mankai_website_get_appearance();
	$motion     = isset( $appearance['motion'] ) ? (int) $appearance['motion'] : 1;
	return array(
		'palette'    => mankai_website_design_palette_from_appearance( $appearance ),
		'typography' => mankai_website_design_typography_from_appearance( $appearance ),
		'buttons'    => 'pill-solid',
		'edges'      => 'rising-curve',
		'motion'     => ( 0 === $motion ) ? 0 : 1,
		'overrides'  => array(),
	);
}

/**
 * Sanitize kit overrides. Unknown tokens are dropped.
 *
 * @param mixed $raw Raw map.
 * @return array<string,string>
 */
function mankai_website_design_sanitize_overrides( $raw ) {
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $token => $value ) {
		$token = is_string( $token ) ? $token : '';
		if ( '' === $token ) {
			continue;
		}
		if ( ! mankai_website_design_token_is_semantic( $token ) ) {
			mankai_website_design_log_unknown( 'token', $token );
			continue;
		}
		if ( ! is_scalar( $value ) ) {
			continue;
		}
		$out[ $token ] = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $value ) : (string) $value;
	}
	return $out;
}

/**
 * Sanitize a design kit row.
 *
 * @param mixed $raw Raw kit.
 * @return array<string,mixed>
 */
function mankai_website_design_sanitize_kit( $raw ) {
	$raw     = is_array( $raw ) ? $raw : array();
	$seed    = mankai_website_design_kit_from_legacy();
	$motion  = array_key_exists( 'motion', $raw ) ? (int) $raw['motion'] : (int) $seed['motion'];
	$spacing = isset( $raw['spacing'] ) ? (string) $raw['spacing'] : 'comfortable';
	if ( ! in_array( $spacing, array( 'comfortable', 'compact', 'generous' ), true ) ) {
		$spacing = 'comfortable';
	}
	$radius = isset( $raw['radius'] ) ? (string) $raw['radius'] : 'soft';
	if ( ! in_array( $radius, array( 'soft', 'sharp', 'mixed' ), true ) ) {
		$radius = 'soft';
	}
	return array(
		'palette'    => mankai_website_design_sanitize_variant_id( 'palette', $raw['palette'] ?? $seed['palette'] ),
		'typography' => mankai_website_design_sanitize_variant_id( 'typography', $raw['typography'] ?? $seed['typography'] ),
		'buttons'    => mankai_website_design_sanitize_variant_id( 'buttons', $raw['buttons'] ?? $seed['buttons'] ),
		'edges'      => mankai_website_design_sanitize_variant_id( 'edges', $raw['edges'] ?? $seed['edges'] ),
		'spacing'    => $spacing,
		'radius'     => $radius,
		'motion'     => ( 0 === $motion ) ? 0 : 1,
		'overrides'  => mankai_website_design_sanitize_overrides( $raw['overrides'] ?? array() ),
	);
}

/**
 * Stored kit, or a sanitized seed from appearance. Does not persist on read.
 *
 * @return array<string,mixed>
 */
function mankai_website_design_get_kit() {
	$stored = get_option( 'mankai_canvas_design_kit', null );
	if ( is_array( $stored ) && $stored ) {
		return mankai_website_design_sanitize_kit( $stored );
	}
	return mankai_website_design_sanitize_kit( mankai_website_design_kit_from_legacy() );
}

/**
 * Site default variant for a widget family, or the family's own default.
 *
 * @param string $family_id Family id.
 * @return string
 */
function mankai_website_design_site_default( $family_id ) {
	$family_id = (string) $family_id;
	if ( '' === $family_id ) {
		return '';
	}
	if ( mankai_website_design_has_site_default( $family_id ) ) {
		$stored = get_option( 'mankai_canvas_design_components', null );
		return mankai_website_design_sanitize_variant_id( $family_id, $stored[ $family_id ] );
	}
	return mankai_website_design_default( $family_id );
}

/**
 * Whether a family has an explicit site default in the components option.
 *
 * @param string $family_id Family id.
 * @return bool
 */
function mankai_website_design_has_site_default( $family_id ) {
	$family_id = (string) $family_id;
	$stored    = get_option( 'mankai_canvas_design_components', null );
	return is_array( $stored ) && array_key_exists( $family_id, $stored ) && '' !== (string) $stored[ $family_id ];
}

/**
 * Whether the semantic tokens inherit the active theme's WordPress presets.
 *
 * Default is on. Themes that define no semantic presets keep the kit values
 * through CSS fallbacks (`var(--wp--preset--color--base, #FDFCFA)`).
 *
 * @return bool
 */
function mankai_website_design_inherit_theme_enabled() {
	$stored = get_option( 'mankai_canvas_design_inherit_theme', 1 );
	$on     = ( 0 !== (int) $stored );
	return (bool) apply_filters( 'mankai_website_design_inherit_theme', $on );
}

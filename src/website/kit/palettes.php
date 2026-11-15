<?php
/**
 * Supplied palettes — primitive inputs for the token resolver.
 *
 * Each palette is a colour ramp. Surface/foreground pairs are derived by
 * `mankai_website_design_resolve_tokens()`. A palette may override a derived
 * pair only when that derivation is wrong for it; those overrides are
 * commented at the row.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All supplied palettes, keyed by id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_website_design_palettes() {
	static $palettes = null;
	if ( is_array( $palettes ) ) {
		return $palettes;
	}

	$palettes = array(
		'warm-paper'     => array(
			'id'     => 'warm-paper',
			'label'  => 'Warm paper',
			'colors' => array(
				'background' => '#FDFCFA',
				'surface'    => '#F8F5F0',
				'primary'    => '#1A1A1A',
				'text'       => '#1A1A1A',
				'muted'      => '#7A7A7A',
				'accent'     => '#C9A96E',
			),
		),
		'ivory-film'     => array(
			'id'     => 'ivory-film',
			'label'  => 'Ivory film',
			'colors' => array(
				'background' => '#F6F0E6',
				'surface'    => '#EFE6D8',
				'primary'    => '#2A2420',
				'text'       => '#4A433C',
				'muted'      => '#8A7F74',
				'accent'     => '#B08D57',
			),
		),
		'graphite'       => array(
			'id'     => 'graphite',
			'label'  => 'Graphite',
			// Phase 03 dark probe, registered. primary (inverse) is lighter
			// than background (base) — the AD4 proof.
			'colors' => array(
				'background' => '#12110F',
				'surface'    => '#1C1A17',
				'primary'    => '#F4EFE6',
				'text'       => '#EDE8E0',
				'muted'      => '#A39B90',
				'accent'     => '#C9A96E',
			),
		),
		'slate-cool'     => array(
			'id'     => 'slate-cool',
			'label'  => 'Slate cool',
			// Cool light-mid paper, not a second night theme. Public CSS
			// still treats --mk-surface-inverse as ink; a dark ground with
			// a darker inverse would make headings disappear. Graphite is
			// the dark palette. See DECISIONS.md Phase 07.
			'colors' => array(
				'background' => '#E4E9EF',
				'surface'    => '#D7DEE7',
				'primary'    => '#1A2330',
				'text'       => '#1A2330',
				'muted'      => '#5A6573',
				'accent'     => '#3A4C5C',
			),
		),
		'chalk-contrast' => array(
			'id'     => 'chalk-contrast',
			'label'  => 'Chalk contrast',
			'colors' => array(
				'background' => '#FFFFFF',
				// Raised is almost the same fill as base; cards read by
				// border, not by a tonal step (DESIGN-CATALOG §A.5).
				'surface'    => '#F5F5F5',
				'primary'    => '#000000',
				'text'       => '#000000',
				'muted'      => '#5A5A5A',
				'accent'     => '#B01028',
			),
		),
	);

	return $palettes;
}

/**
 * One palette row, or null.
 *
 * @param string $id Palette id.
 * @return array<string,mixed>|null
 */
function mankai_website_design_palette( $id ) {
	$id       = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
	$palettes = mankai_website_design_palettes();
	if ( isset( $palettes[ $id ] ) && is_array( $palettes[ $id ] ) ) {
		return $palettes[ $id ];
	}
	if ( 'custom' === $id && function_exists( 'mankai_website_design_custom_palette_row' ) ) {
		return mankai_website_design_custom_palette_row();
	}
	return null;
}

/**
 * Synthetic palette built from stored appearance colours (Phase 25).
 *
 * Not a supplied catalog row. Contrast tests iterate `mankai_website_design_palettes()`
 * and must not see this.
 *
 * @return array<string,mixed>|null
 */
function mankai_website_design_custom_palette_row() {
	if ( ! function_exists( 'get_option' ) ) {
		return null;
	}
	$stored = get_option( 'mankai_canvas_design_custom_palette', null );
	if ( ! is_array( $stored ) ) {
		return null;
	}
	$colors = isset( $stored['colors'] ) && is_array( $stored['colors'] ) ? $stored['colors'] : array();
	if ( ! $colors ) {
		return null;
	}
	return array(
		'id'     => 'custom',
		'label'  => 'Custom',
		'colors' => $colors,
	);
}

/**
 * Unlabeled Warm paper defaults for the Design color pickers.
 *
 * @return array<string,string>
 */
function mankai_website_design_picker_color_defaults() {
	return array(
		'background' => '#FDFCFA',
		'surface'    => '#F8F5F0',
		'primary'    => '#1A1A1A',
		'text'       => '#1A1A1A',
		'muted'      => '#7A7A7A',
		'accent'     => '#C9A96E',
	);
}

/**
 * Sanitize one hex color.
 *
 * @param mixed  $raw      Candidate.
 * @param string $fallback Fallback hex.
 * @return string
 */
function mankai_website_design_sanitize_picker_hex( $raw, $fallback ) {
	$raw      = trim( (string) $raw );
	$fallback = (string) $fallback;
	if ( preg_match( '/^#([0-9a-fA-F]{3})$/', $raw, $m ) ) {
		$h   = $m[1];
		$raw = '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
	}
	if ( preg_match( '/^#([0-9a-fA-F]{6})$/', $raw ) ) {
		return strtoupper( $raw );
	}
	return strtoupper( $fallback );
}

/**
 * Live picker colors: stored custom hex, else Warm paper defaults.
 *
 * @return array<string,string>
 */
function mankai_website_design_get_picker_colors() {
	$defaults = mankai_website_design_picker_color_defaults();
	$stored   = function_exists( 'get_option' ) ? get_option( 'mankai_canvas_design_custom_palette', null ) : null;
	$colors   = array();
	if ( is_array( $stored ) && isset( $stored['colors'] ) && is_array( $stored['colors'] ) ) {
		$colors = $stored['colors'];
	} elseif ( is_array( $stored ) ) {
		$colors = $stored;
	}
	$out = array();
	foreach ( $defaults as $key => $hex ) {
		$out[ $key ] = mankai_website_design_sanitize_picker_hex( $colors[ $key ] ?? $hex, $hex );
	}
	return $out;
}

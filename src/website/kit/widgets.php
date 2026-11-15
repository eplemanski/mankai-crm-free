<?php
/**
 * Variant resolution for the studio details widget and the form card.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Variant ids of the studio details widget.
 *
 * @return array<int,string>
 */
function mankai_website_design_identity_ids() {
	return array( 'stack', 'inline', 'channels', 'card', 'map-adjacent' );
}

/**
 * Variant ids of the form card around the contact and gift card forms.
 *
 * @return array<int,string>
 */
function mankai_website_design_form_wrapper_ids() {
	return array( 'bare', 'panel', 'bordered', 'inverse-panel', 'split-label' );
}

/**
 * Variant ids of one widget family.
 *
 * @param string $family Family id.
 * @return array<int,string>
 */
function mankai_website_design_widget_catalog_ids( $family ) {
	$map    = array(
		'identity'     => mankai_website_design_identity_ids(),
		'form-wrapper' => mankai_website_design_form_wrapper_ids(),
	);
	$family = (string) $family;
	return isset( $map[ $family ] ) ? $map[ $family ] : array();
}

/**
 * Known ids including live aliases.
 *
 * @param string $family Family id.
 * @return array<int,string>
 */
function mankai_website_widget_known_ids( $family ) {
	$family = (string) $family;
	$ids    = mankai_website_design_widget_catalog_ids( $family );
	if ( 'form-wrapper' === $family ) {
		return array_merge( $ids, array( 'flat' ) );
	}
	return $ids;
}

/**
 * Canonical visual id (aliases fold into catalog ids).
 *
 * @param string $family  Family id.
 * @param string $variant Raw or resolved id.
 * @return string
 */
function mankai_website_widget_canonical_id( $family, $variant ) {
	$variant = mankai_website_design_resolve_layout( $family, (string) $variant );
	if ( 'form-wrapper' === $family && 'flat' === $variant ) {
		return 'bare';
	}
	return $variant;
}

/**
 * Resolve a widget variant: explicit, then site default, then the family fallback.
 *
 * @param string              $family  Family id.
 * @param string              $variant Candidate.
 * @param array<string,mixed> $args    Optional layout / variant keys.
 * @return string
 */
function mankai_website_widget_resolve_variant( $family, $variant, $args = array() ) {
	$family   = (string) $family;
	$variant  = is_string( $variant ) ? trim( $variant ) : '';
	$args     = is_array( $args ) ? $args : array();
	$known    = mankai_website_widget_known_ids( $family );
	$fallback = (string) mankai_website_design_default( $family );
	if ( '' === $fallback ) {
		$ids      = mankai_website_design_widget_catalog_ids( $family );
		$fallback = isset( $ids[0] ) ? (string) $ids[0] : '';
	}

	if ( '' === $variant && isset( $args['variant'] ) && is_string( $args['variant'] ) ) {
		$variant = trim( $args['variant'] );
	}
	if ( '' === $variant && isset( $args['layout'] ) && is_string( $args['layout'] ) ) {
		$variant = trim( $args['layout'] );
	}

	if ( '' !== $variant ) {
		$canon = mankai_website_widget_canonical_id( $family, $variant );
		if ( in_array( $variant, $known, true ) || in_array( $canon, $known, true ) ) {
			return $canon;
		}
		if ( mankai_website_design_variant_exists( $family, $canon ) ) {
			return $canon;
		}
	}

	if ( mankai_website_design_has_site_default( $family ) ) {
		$site = mankai_website_widget_canonical_id( $family, (string) mankai_website_design_site_default( $family ) );
		if ( '' !== $site && ( in_array( $site, $known, true ) || mankai_website_design_variant_exists( $family, $site ) ) ) {
			return $site;
		}
	}

	$site = mankai_website_widget_canonical_id( $family, (string) mankai_website_design_site_default( $family ) );
	if ( '' !== $site && in_array( $site, $known, true ) ) {
		return $site;
	}

	return mankai_website_widget_canonical_id( $family, $fallback );
}

/**
 * Resolves the identity widget variant.
 *
 * @param string              $variant Candidate.
 * @param array<string,mixed> $args    Args.
 * @return string
 */
function mankai_website_identity_resolve_variant( $variant, $args = array() ) {
	return mankai_website_widget_resolve_variant( 'identity', $variant, $args );
}

/**
 * Resolves the form wrapper widget variant.
 *
 * @param string              $variant Candidate.
 * @param array<string,mixed> $args    Args.
 * @return string
 */
function mankai_website_form_wrapper_resolve_variant( $variant, $args = array() ) {
	return mankai_website_widget_resolve_variant( 'form-wrapper', $variant, $args );
}

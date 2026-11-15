<?php
/**
 * The design families the public widgets choose a variant from.
 *
 * A family is a kind of widget (testimonials, a call to action, a portfolio card)
 * or a part of the design kit (palette, typography, buttons, edges). Each lists the
 * variant ids it knows and the one it falls back to. The renderers resolve a stored
 * or requested id against this list; an id it does not know falls back to the default.
 *
 * Stored choices live in the `mankai_canvas_design_kit` and `mankai_canvas_design_components`
 * options. Those names are kept as they were written so existing sites read the
 * same values, and they stay in the uninstall registry (src/core/lifecycle.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Design kit families: palette, typography, buttons and edges.
 *
 * @return array<string,array{scope:string,default:string,variants:array<int,string>}>
 */
function mankai_website_design_kit_families() {
	return array(
		'palette'    => array(
			'scope'    => 'site',
			'default'  => 'warm-paper',
			'variants' => array(
				'warm-paper',
				'ivory-film',
				'graphite',
				'slate-cool',
				'chalk-contrast',
			),
		),
		'typography' => array(
			'scope'    => 'site',
			'default'  => 'montserrat-solo',
			'variants' => array(
				'montserrat-solo',
				'cormorant-jost',
				'fraunces-dm',
				'oswald-source',
				'syne-manrope',
			),
		),
		'buttons'    => array(
			'scope'    => 'site',
			'default'  => 'pill-solid',
			'variants' => array(
				'pill-solid',
				'square-solid',
				'outline-hairline',
				'underline-link',
				'stacked-caps',
			),
		),
		'edges'      => array(
			'scope'    => 'site',
			'default'  => 'rising-curve',
			'variants' => array(
				'rising-curve',
				'straight',
				'hairline-rule',
				'inset-panel',
				'notch-step',
			),
		),
	);
}

/**
 * Widget families for testimonials, calls to action, studio details and the form card.
 *
 * @return array<string,array{scope:string,default:string,variants:array<int,string>}>
 */
function mankai_website_design_content_widget_families() {
	return array(
		'testimonials' => array(
			'scope'    => 'block',
			'default'  => 'slider',
			'variants' => array(
				'slider',
				'quotes',
				'quote-grid',
				'single-slider',
				'marquee-strip',
				'stacked-editorial',
				'card-with-portrait',
			),
		),
		'cta'          => array(
			'scope'    => 'block',
			'default'  => 'panel',
			'variants' => array(
				'panel',
				'center',
				'split',
				'closer-curve',
				'split-panel',
				'inline-rule',
				'photo-scrim',
				'boxed-invitation',
			),
		),
		'identity'     => array(
			'scope'    => 'block',
			'default'  => 'stack',
			'variants' => array(
				'stack',
				'inline',
				'channels',
				'card',
				'map-adjacent',
			),
		),
		'form-wrapper' => array(
			'scope'    => 'block',
			'default'  => 'bare',
			'variants' => array(
				'bare',
				'panel',
				'bordered',
				'inverse-panel',
				'split-label',
			),
		),
	);
}

/**
 * Widget families for the sessions and portfolio grids and their cards.
 *
 * @return array<string,array{scope:string,default:string,variants:array<int,string>}>
 */
function mankai_website_design_catalog_widget_families() {
	return array(
		'offerings'      => array(
			'scope'    => 'block',
			'default'  => 'grid-editorial',
			'variants' => array(
				'grid-editorial',
				'slider',
				'cards',
				'list',
				'stacked-rows',
				'sectioned-by-type',
				'comparison-table',
				'story-led',
				'compact-index',
			),
		),
		'offering-card'  => array(
			'scope'    => 'block',
			'default'  => 'editorial-grid',
			'variants' => array(
				'card',
				'wide',
				'panel',
				'editorial-grid',
				'stacked-rows',
				'overlay-caption',
				'price-forward',
				'bordered-index',
			),
		),
		'portfolio'      => array(
			'scope'    => 'block',
			'default'  => 'grid',
			'variants' => array(
				'grid',
				'slider',
				'grid-uniform',
				'masonry-editorial',
				'category-tabs',
				'full-bleed-scroll',
				'index-typographic',
			),
		),
		'portfolio-card' => array(
			'scope'    => 'block',
			'default'  => 'masonry-flow',
			'variants' => array(
				'masonry-flow',
				'uniform-square',
				'editorial-pairs',
				'full-bleed-strip',
				'index-list',
			),
		),
	);
}

/**
 * All families: scope (site|block), default variant id, and the variant ids.
 *
 * @return array<string,array{scope:string,default:string,variants:array<int,string>}>
 */
function mankai_website_design_families() {
	return array_merge(
		mankai_website_design_kit_families(),
		mankai_website_design_content_widget_families(),
		mankai_website_design_catalog_widget_families()
	);
}

/**
 * One family, or null.
 *
 * @param string $id Family id.
 * @return array{scope:string,default:string,variants:array<int,string>}|null
 */
function mankai_website_design_family( $id ) {
	$all = mankai_website_design_families();
	$id  = (string) $id;
	return isset( $all[ $id ] ) ? $all[ $id ] : null;
}

/**
 * Variant ids of a family, in catalog order.
 *
 * @param string $family_id Family id.
 * @return array<int,string>
 */
function mankai_website_design_variants( $family_id ) {
	$family = mankai_website_design_family( $family_id );
	return $family ? $family['variants'] : array();
}

/**
 * Default variant id for a family, or '' for an unknown family.
 *
 * @param string $family_id Family id.
 * @return string
 */
function mankai_website_design_default( $family_id ) {
	$family = mankai_website_design_family( $family_id );
	return $family ? $family['default'] : '';
}

/**
 * Whether a variant is declared on a family. The palette family also accepts
 * `custom`, the colours picked by hand.
 *
 * @param string $family_id  Family id.
 * @param string $variant_id Variant id.
 * @return bool
 */
function mankai_website_design_variant_exists( $family_id, $variant_id ) {
	if ( 'palette' === (string) $family_id && 'custom' === (string) $variant_id ) {
		return true;
	}
	return in_array( (string) $variant_id, mankai_website_design_variants( $family_id ), true );
}

/**
 * Older layout and style names, mapped to the variant id that replaced them.
 *
 * @param string $family_id Family id.
 * @return array<string,string>
 */
function mankai_website_design_legacy_style_map( $family_id = '' ) {
	$maps      = array(
		'testimonials'  => array(
			'quotes' => 'quote-grid',
			'grid'   => 'quote-grid',
		),
		'cta'           => array(
			'center' => 'closer-curve',
			'split'  => 'split-panel',
		),
		'form-wrapper'  => array(
			'flat' => 'bare',
		),
		'offerings'     => array(
			'cards' => 'grid-editorial',
			'list'  => 'stacked-rows',
			'grid'  => 'grid-editorial',
		),
		'offering-card' => array(
			'card'  => 'editorial-grid',
			'wide'  => 'editorial-grid',
			'panel' => 'editorial-grid',
		),
	);
	$family_id = (string) $family_id;
	return isset( $maps[ $family_id ] ) ? $maps[ $family_id ] : array();
}

/**
 * Resolve a style or layout id to the canonical variant id.
 *
 * @param string $family_id Family id.
 * @param string $id        Candidate.
 * @return string
 */
function mankai_website_design_resolve_layout( $family_id, $id ) {
	$id      = (string) $id;
	$aliases = mankai_website_design_legacy_style_map( $family_id );
	if ( isset( $aliases[ $id ] ) ) {
		return $aliases[ $id ];
	}
	return $id;
}

<?php
/**
 * Section-edge treatments.
 *
 * Every treatment consumes `--mk-edge-from` and `--mk-edge-to` (CONTRACTS §5).
 * `rising-curve` is the existing closer SVG; the path string is the single
 * source so tests can lock it against the baseline. Treatments apply to
 * top-level bands only — never to a nested wrapper.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cubic path from the closer CTA. Do not change the geometry.
 *
 * @return string
 */
function mankai_website_design_rising_curve_path() {
	return 'M0 72C280 72 380 10 720 10S1160 72 1440 72V0H0Z';
}

/**
 * Edge tokens every treatment must read.
 *
 * @return array<int,string>
 */
function mankai_website_design_edge_consumed_tokens() {
	return array( '--mk-edge-from', '--mk-edge-to' );
}

/**
 * All supplied edge treatments, keyed by id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_website_design_edges() {
	static $treatments = null;
	if ( is_array( $treatments ) ) {
		return $treatments;
	}

	$consumes = mankai_website_design_edge_consumed_tokens();

	$treatments = array(
		'rising-curve'  => array(
			'id'       => 'rising-curve',
			'label'    => 'Rising curve',
			'tokens'   => array(),
			'consumes' => $consumes,
			'path'     => mankai_website_design_rising_curve_path(),
		),
		'straight'      => array(
			'id'       => 'straight',
			'label'    => 'Straight',
			'tokens'   => array(),
			'consumes' => $consumes,
		),
		'hairline-rule' => array(
			'id'       => 'hairline-rule',
			'label'    => 'Hairline rule',
			'tokens'   => array(),
			'consumes' => $consumes,
		),
		'inset-panel'   => array(
			'id'       => 'inset-panel',
			'label'    => 'Inset panel',
			'tokens'   => array(),
			'consumes' => $consumes,
		),
		'notch-step'    => array(
			'id'       => 'notch-step',
			'label'    => 'Notch step',
			'tokens'   => array(),
			'consumes' => $consumes,
		),
	);

	return $treatments;
}

/**
 * One edge treatment, or null.
 *
 * @param string $id Treatment id.
 * @return array<string,mixed>|null
 */
function mankai_website_design_edge( $id ) {
	$id         = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
	$treatments = mankai_website_design_edges();
	return isset( $treatments[ $id ] ) && is_array( $treatments[ $id ] ) ? $treatments[ $id ] : null;
}

/**
 * Supplied treatment ids in catalog order.
 *
 * @return array<int,string>
 */
function mankai_website_design_edge_ids() {
	return array_keys( mankai_website_design_edges() );
}

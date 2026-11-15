<?php
/**
 * Supplied typography pairings — families plus the type scale.
 *
 * Each pairing sets heading/body faces and the semantic scale tokens
 * (`--mk-scale-ratio`, `--mk-size-*`, `--mk-lh-*`, `--mk-tracking-*`).
 * `oswald-source` also sets `--mk-heading-transform` (the heading
 * equivalent of `--mk-btn-transform`) so uppercase is a token, not a
 * per-component rule.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All supplied typography pairings, keyed by id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_website_design_typographies() { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	static $pairings = null;
	if ( is_array( $pairings ) ) {
		return $pairings;
	}

	$pairings = array(
		'montserrat-solo' => array(
			'id'      => 'montserrat-solo',
			'label'   => 'Montserrat solo',
			'heading' => 'Montserrat',
			'body'    => 'Montserrat',
			'tokens'  => array(
				'--mk-scale-ratio'       => '1.25',
				'--mk-size-xs'           => '0.75rem',
				'--mk-size-sm'           => '0.8125rem',
				'--mk-size-md'           => '1rem',
				'--mk-size-lg'           => '1.125rem',
				'--mk-size-xl'           => '1.25rem',
				'--mk-size-2xl'          => 'clamp(1.125rem, 2.5vw, 1.5rem)',
				'--mk-size-3xl'          => 'clamp(1.5rem, 3.5vw, 2.25rem)',
				'--mk-size-4xl'          => 'clamp(2rem, 5vw, 3.25rem)',
				'--mk-lh-tight'          => '1.2',
				'--mk-lh-normal'         => '1.65',
				'--mk-lh-loose'          => '1.8',
				'--mk-tracking-tight'    => '-0.02em',
				'--mk-tracking-normal'   => '0',
				'--mk-tracking-wide'     => '0.08em',
				'--mk-heading-transform' => 'none',
				'--mk-heading-tracking'  => '0',
				'--mk-heading-leading'   => '1.2',
			),
		),
		'cormorant-jost'  => array(
			'id'      => 'cormorant-jost',
			'label'   => 'Cormorant and Jost',
			'heading' => 'Cormorant Garamond',
			'body'    => 'Jost',
			'tokens'  => array(
				'--mk-scale-ratio'       => '1.333',
				'--mk-size-xs'           => '0.75rem',
				'--mk-size-sm'           => '0.875rem',
				'--mk-size-md'           => '1rem',
				'--mk-size-lg'           => '1.2rem',
				'--mk-size-xl'           => '1.4rem',
				'--mk-size-2xl'          => 'clamp(1.2rem, 2.6vw, 1.65rem)',
				'--mk-size-3xl'          => 'clamp(1.65rem, 3.6vw, 2.4rem)',
				'--mk-size-4xl'          => 'clamp(2.15rem, 5.2vw, 3.5rem)',
				'--mk-lh-tight'          => '1.2',
				'--mk-lh-normal'         => '1.65',
				'--mk-lh-loose'          => '1.85',
				'--mk-tracking-tight'    => '-0.015em',
				'--mk-tracking-normal'   => '0',
				'--mk-tracking-wide'     => '0.06em',
				'--mk-heading-transform' => 'none',
				'--mk-heading-tracking'  => '0',
				'--mk-heading-leading'   => '1.35',
			),
		),
		'fraunces-dm'     => array(
			'id'      => 'fraunces-dm',
			'label'   => 'Fraunces and DM Sans',
			'heading' => 'Fraunces',
			'body'    => 'DM Sans',
			'tokens'  => array(
				'--mk-scale-ratio'       => '1.25',
				'--mk-size-xs'           => '0.75rem',
				'--mk-size-sm'           => '0.8125rem',
				'--mk-size-md'           => '1rem',
				'--mk-size-lg'           => '1.125rem',
				'--mk-size-xl'           => '1.25rem',
				'--mk-size-2xl'          => 'clamp(1.125rem, 2.5vw, 1.5rem)',
				'--mk-size-3xl'          => 'clamp(1.5rem, 3.5vw, 2.25rem)',
				'--mk-size-4xl'          => 'clamp(2rem, 5vw, 3.25rem)',
				'--mk-lh-tight'          => '1.15',
				'--mk-lh-normal'         => '1.6',
				'--mk-lh-loose'          => '1.8',
				'--mk-tracking-tight'    => '-0.03em',
				'--mk-tracking-normal'   => '0',
				'--mk-tracking-wide'     => '0.08em',
				'--mk-heading-transform' => 'none',
				'--mk-heading-tracking'  => '-0.03em',
				'--mk-heading-leading'   => '1.15',
			),
		),
		'oswald-source'   => array(
			'id'      => 'oswald-source',
			'label'   => 'Oswald and Source Sans',
			'heading' => 'Oswald',
			'body'    => 'Source Sans 3',
			'tokens'  => array(
				'--mk-scale-ratio'       => '1.2',
				'--mk-size-xs'           => '0.75rem',
				'--mk-size-sm'           => '0.8125rem',
				'--mk-size-md'           => '1rem',
				'--mk-size-lg'           => '1.1rem',
				'--mk-size-xl'           => '1.2rem',
				'--mk-size-2xl'          => 'clamp(1.05rem, 2.2vw, 1.35rem)',
				'--mk-size-3xl'          => 'clamp(1.35rem, 3vw, 1.85rem)',
				'--mk-size-4xl'          => 'clamp(1.65rem, 4vw, 2.55rem)',
				'--mk-lh-tight'          => '1.15',
				'--mk-lh-normal'         => '1.6',
				'--mk-lh-loose'          => '1.75',
				'--mk-tracking-tight'    => '-0.01em',
				'--mk-tracking-normal'   => '0',
				'--mk-tracking-wide'     => '0.08em',
				'--mk-heading-transform' => 'uppercase',
				'--mk-heading-tracking'  => '0.08em',
				'--mk-heading-leading'   => '1.15',
			),
		),
		'syne-manrope'    => array(
			'id'      => 'syne-manrope',
			'label'   => 'Syne and Manrope',
			'heading' => 'Syne',
			'body'    => 'Manrope',
			'tokens'  => array(
				'--mk-scale-ratio'       => '1.333',
				'--mk-size-xs'           => '0.75rem',
				'--mk-size-sm'           => '0.875rem',
				'--mk-size-md'           => '1rem',
				'--mk-size-lg'           => '1.2rem',
				'--mk-size-xl'           => '1.35rem',
				'--mk-size-2xl'          => 'clamp(1.15rem, 2.4vw, 1.55rem)',
				'--mk-size-3xl'          => 'clamp(1.55rem, 3.4vw, 2.2rem)',
				'--mk-size-4xl'          => 'clamp(2rem, 4.8vw, 3.1rem)',
				'--mk-lh-tight'          => '1.15',
				'--mk-lh-normal'         => '1.6',
				'--mk-lh-loose'          => '1.8',
				'--mk-tracking-tight'    => '-0.02em',
				'--mk-tracking-normal'   => '0',
				'--mk-tracking-wide'     => '0.06em',
				'--mk-heading-transform' => 'none',
				'--mk-heading-tracking'  => '-0.02em',
				'--mk-heading-leading'   => '1.2',
			),
		),
	);

	return $pairings;
}

/**
 * One typography pairing, or null.
 *
 * @param string $id Pairing id.
 * @return array<string,mixed>|null
 */
function mankai_website_design_typography( $id ) {
	$id       = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
	$pairings = mankai_website_design_typographies();
	return isset( $pairings[ $id ] ) && is_array( $pairings[ $id ] ) ? $pairings[ $id ] : null;
}

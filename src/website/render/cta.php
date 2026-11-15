<?php
/**
 * Shared call-to-action renderer — five catalog presentations.
 *
 * The CTA family and the edge family are independent. closer-curve consumes
 * rising-curve by default; any closer may take any of the five edges.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog CTA ids (Phase 13 §L).
 *
 * @return array<int,string>
 */
function mankai_website_design_cta_ids() {
	return array( 'closer-curve', 'split-panel', 'inline-rule', 'photo-scrim', 'boxed-invitation' );
}

/**
 * Known ids including legacy panel / center / split.
 *
 * @return array<int,string>
 */
function mankai_website_cta_known_ids() {
	return array_merge( mankai_website_design_cta_ids(), array( 'panel', 'center', 'split', 'default' ) );
}

/**
 * Canonical visual id.
 *
 * @param string $variant Raw or resolved id.
 * @return string
 */
function mankai_website_cta_canonical_id( $variant ) {
	$variant = (string) $variant;
	if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
		$variant = mankai_website_design_resolve_layout( 'cta', $variant );
	}
	if ( 'default' === $variant ) {
		return 'center';
	}
	if ( 'center' === $variant ) {
		return 'closer-curve';
	}
	if ( 'split' === $variant ) {
		return 'split-panel';
	}
	return $variant;
}

/**
 * AD8 resolve: explicit → site default → family fallback.
 *
 * @param string              $variant Candidate.
 * @param array<string,mixed> $args    Optional layout / variant keys.
 * @return string
 */
function mankai_website_cta_resolve_variant( $variant, $args = array() ) {
	$variant = is_string( $variant ) ? trim( $variant ) : '';
	$args    = is_array( $args ) ? $args : array();
	$known   = mankai_website_cta_known_ids();

	if ( '' === $variant && isset( $args['variant'] ) && is_string( $args['variant'] ) ) {
		$variant = trim( $args['variant'] );
	}
	if ( '' === $variant && isset( $args['layout'] ) && is_string( $args['layout'] ) ) {
		$variant = trim( $args['layout'] );
	}

	if ( '' !== $variant ) {
		$canon = mankai_website_cta_canonical_id( $variant );
		if ( in_array( $canon, $known, true ) || in_array( $variant, $known, true ) ) {
			return in_array( $canon, mankai_website_design_cta_ids(), true ) || in_array( $canon, array( 'panel', 'center', 'split' ), true )
				? $canon
				: $variant;
		}
		if ( function_exists( 'mankai_website_design_variant_exists' ) && mankai_website_design_variant_exists( 'cta', $canon ) ) {
			return $canon;
		}
	}

	if ( function_exists( 'mankai_website_design_site_default' ) ) {
		$site = mankai_website_cta_canonical_id( (string) mankai_website_design_site_default( 'cta' ) );
		if ( '' !== $site ) {
			return $site;
		}
	}

	if ( function_exists( 'mankai_website_design_default' ) ) {
		$fallback = (string) mankai_website_design_default( 'cta' );
		if ( '' !== $fallback ) {
			return $fallback;
		}
	}

	return 'panel';
}

/**
 * Edge ids the CTA family accepts.
 *
 * @return array<int,string>
 */
function mankai_website_cta_edge_ids() {
	if ( function_exists( 'mankai_website_design_edge_ids' ) ) {
		return mankai_website_design_edge_ids();
	}
	return array( 'rising-curve', 'straight', 'hairline-rule', 'inset-panel', 'notch-step' );
}

/**
 * Resolve the edge for this CTA. Args, then the kit, then rising-curve.
 *
 * @param array<string,mixed> $args Args.
 * @return string
 */
function mankai_website_cta_resolve_edge( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	$edge = isset( $args['edge'] ) ? trim( (string) $args['edge'] ) : '';
	if ( '' === $edge && function_exists( 'mankai_website_design_get_kit' ) ) {
		$kit  = mankai_website_design_get_kit();
		$edge = isset( $kit['edges'] ) ? (string) $kit['edges'] : '';
	}
	$known = mankai_website_cta_edge_ids();
	if ( ! in_array( $edge, $known, true ) ) {
		return 'rising-curve';
	}
	return $edge;
}

/**
 * Call to action panel.
 *
 * @param array<string,mixed> $args heading, text, button_label, button_url, layout, surface, image_id, edge.
 * @return string
 */
function mankai_website_render_cta( $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	$args = is_array( $args ) ? $args : array();

	$heading = isset( $args['heading'] ) ? (string) $args['heading'] : '';
	$text    = isset( $args['text'] ) ? (string) $args['text'] : '';
	$eyebrow = isset( $args['eyebrow'] ) ? (string) $args['eyebrow'] : '';
	$label   = isset( $args['button_label'] ) ? (string) $args['button_label'] : '';
	$url     = isset( $args['button_url'] ) ? (string) $args['button_url'] : '';
	$variant = mankai_website_cta_resolve_variant(
		isset( $args['layout'] ) ? (string) $args['layout'] : '',
		$args
	);
	$edge    = mankai_website_cta_resolve_edge( $args );

	$surface = isset( $args['surface'] ) ? (string) $args['surface'] : 'ink';
	if ( ! in_array( $surface, array( 'ink', 'image' ), true ) ) {
		$surface = 'ink';
	}

	$image_id  = isset( $args['image_id'] ) ? ( function_exists( 'absint' ) ? absint( $args['image_id'] ) : abs( (int) $args['image_id'] ) ) : 0;
	$use_photo = ( 'image' === $surface && $image_id > 0 ) || ( in_array( $variant, array( 'photo-scrim', 'split-panel' ), true ) && $image_id > 0 );

	if ( '' === trim( $url ) ) {
		$identity = mankai_website_render_identity_data();
		if ( function_exists( 'mankai_website_identity_primary_cta_url' ) ) {
			$url = (string) mankai_website_identity_primary_cta_url();
		} elseif ( ! empty( $identity['primary_cta_url'] ) ) {
			$url = (string) $identity['primary_cta_url'];
		}
		if ( '' === trim( $label ) && ! empty( $identity['primary_cta_label'] ) ) {
			$label = (string) $identity['primary_cta_label'];
		}
	}

	if ( '' === trim( $heading ) && '' === trim( $text ) && '' === trim( $eyebrow ) && ( '' === trim( $label ) || '' === trim( $url ) ) && $image_id < 1 ) {
		return mankai_website_render_empty( __( 'A call to action will appear here.', 'mankai-crm' ) );
	}

	$is_closer = in_array( $variant, array( 'closer-curve', 'center' ), true );
	$is_split  = in_array( $variant, array( 'split-panel', 'split' ), true );
	$is_panel  = ( 'panel' === $variant );
	$is_scrim  = ( 'photo-scrim' === $variant );
	$is_boxed  = ( 'boxed-invitation' === $variant );
	$is_inline = ( 'inline-rule' === $variant );

	$classes = 'mk-cta mk-cta--' . $variant . ' mk-edge--' . $edge;
	if ( $is_closer ) {
		$classes .= ' mk-cta--closer mk-cta--center mk-cta--' . ( $use_photo ? 'photo' : 'ink' );
	} elseif ( $is_split ) {
		$classes .= ' mk-cta--split';
		if ( $use_photo || $image_id > 0 ) {
			$classes .= ' mk-cta--photo';
		}
	} elseif ( $is_panel ) {
		$classes .= ' mk-cta--panel';
		if ( $use_photo || $image_id > 0 ) {
			$classes .= ' mk-cta--photo';
		}
	} elseif ( $is_scrim ) {
		$classes .= ' mk-cta--photo';
	}

	$html = '<section class="' . mankai_website_render_esc_attr( $classes ) . '" data-mk-variant="' . mankai_website_render_esc_attr( $variant ) . '" data-mk-edge="' . mankai_website_render_esc_attr( $edge ) . '">';

	if ( $is_closer ) {
		$html .= mankai_website_render_cta_curve();
	}

	$show_bg = ( $use_photo || $is_scrim || ( $is_split && $image_id > 0 ) || ( $is_closer && $image_id > 0 && $use_photo ) );
	if ( $show_bg && $image_id > 0 && function_exists( 'mankai_website_attachment_image' ) ) {
		$html .= '<div class="mk-cta__bg">';
		$html .= mankai_website_attachment_image(
			$image_id,
			'large',
			array(
				'alt' => '',
				'lcp' => false,
			)
		);
		$html .= '</div>';
	}

	if ( $is_boxed ) {
		$html .= '<div class="mk-cta__box">';
	}

	$html .= '<div class="mk-cta__content">';
	if ( '' !== $eyebrow ) {
		$html .= '<p class="mk-cta__eyebrow">' . mankai_website_render_esc_html( $eyebrow ) . '</p>';
	}
	if ( '' !== $heading ) {
		$html .= '<h2 class="mk-cta__heading">' . mankai_website_render_esc_html( $heading ) . '</h2>';
	}
	if ( '' !== $text ) {
		$body  = function_exists( 'wpautop' ) ? wpautop( $text ) : '<p>' . mankai_website_render_esc_html( $text ) . '</p>';
		$body  = function_exists( 'wp_kses_post' ) ? wp_kses_post( $body ) : $body;
		$html .= '<div class="mk-cta__text">' . $body . '</div>';
	}
	if ( '' !== $label && '' !== $url ) {
		$target = '';
		$rel    = '';
		if ( ! empty( $args['button_is_external'] ) ) {
			$target = ' target="_blank"';
			$rel    = ' rel="noopener noreferrer"';
		}
		if ( ! empty( $args['button_nofollow'] ) ) {
			$rel = ( '' === $rel ) ? ' rel="nofollow"' : ' rel="noopener noreferrer nofollow"';
		}
		$btn_class = $is_inline ? 'mk-btn mk-cta__link' : 'mk-btn';
		$html     .= '<a class="' . $btn_class . '" href="' . mankai_website_render_esc_url( $url ) . '"' . $target . $rel . '>' . mankai_website_render_esc_html( $label ) . '</a>';
	}
	$html .= '</div>';

	if ( $is_boxed ) {
		$html .= '</div>';
	}
	$html .= '</section>';
	return $html;
}

/**
 * Cream wave that sits on the ink closer so the top edge rises in the middle.
 *
 * @return string
 */
function mankai_website_render_cta_curve() {
	$path = function_exists( 'mankai_website_design_rising_curve_path' )
		? mankai_website_design_rising_curve_path()
		: 'M0 72C280 72 380 10 720 10S1160 72 1440 72V0H0Z';
	return '<div class="mk-cta__curve" aria-hidden="true"><svg viewBox="0 0 1440 72" preserveAspectRatio="none" focusable="false"><path d="' . $path . '"></path></svg></div>';
}

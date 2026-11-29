<?php
/**
 * The Look tokens and the built-in Looks.
 *
 * One token table for the three systems a Look replaces: the 16 tokens of the email layout themes
 * (src/features/email-layout/themes.php, which the palettes of src/features/email-customizer/palettes.php project onto)
 * and the ten more Mankai Reach's starter looks need. mankai_email_look_reach_map() names, for each of Reach's look
 * settings, the token it became. Built-ins: Classic, Paper, Band and Plain (the themes, same ids as the palettes) and
 * Airy, Bold and Editorial (Reach's starters, which Reach stops shipping in package 18).
 *
 * Loaded by looks.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every Look token with its kind and bounds: the themes' 16 first, in their order, then the ten Reach's looks need.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_email_look_token_specs() {
	$specs = function_exists( 'mankai_portal_email_layout_theme_token_specs' ) ? mankai_portal_email_layout_theme_token_specs() : array();
	return array_merge(
		$specs,
		array(
			'link'       => array( 'kind' => 'colour' ),
			'divider'    => array( 'kind' => 'colour' ),
			'divider_px' => array(
				'kind' => 'int',
				'min'  => 0,
				'max'  => 8,
			),
			'rule'       => array( 'kind' => 'colour' ),
			'rule_px'    => array(
				'kind' => 'int',
				'min'  => 0,
				'max'  => 8,
			),
			'align'      => array(
				'kind'   => 'choice',
				'values' => array( 'left', 'center' ),
			),
			'btnalign'   => array(
				'kind'   => 'choice',
				'values' => array( 'left', 'center' ),
			),
			'width'      => array(
				'kind' => 'int',
				'min'  => 480,
				'max'  => 640,
			),
			'top'        => array(
				'kind' => 'int',
				'min'  => 8,
				'max'  => 72,
			),
			'image'      => array(
				'kind' => 'int',
				'min'  => 240,
				'max'  => 640,
			),
		)
	);
}

/**
 * The Look token names, in order.
 *
 * @return string[]
 */
function mankai_email_look_token_names() {
	return array_keys( mankai_email_look_token_specs() );
}

/**
 * The one mapping table: each of Reach's look settings => the Look token it became. Settings that set two tokens list
 * both; the themes' tokens with no Reach setting (inset, radius, size, head) are given per look.
 *
 * @return array<string,string[]>
 */
function mankai_email_look_reach_map() {
	return array(
		'settings.background'         => array( 'page' ),
		'settings.content_background' => array( 'card', 'inset' ),
		'settings.font'               => array( 'bodyfont' ),
		'settings.heading_font'       => array( 'headfont' ),
		'settings.text_color'         => array( 'body', 'strong' ),
		'settings.link_color'         => array( 'link' ),
		'settings.muted_color'        => array( 'muted' ),
		'settings.width'              => array( 'width' ),
		'heading.align'               => array( 'align' ),
		'header.divider.color'        => array( 'rule' ),
		'header.divider.thickness'    => array( 'rule_px' ),
		'button.background'           => array( 'accent' ),
		'button.color'                => array( 'onaccent' ),
		'button.radius'               => array( 'btnradius' ),
		'button.align'                => array( 'btnalign' ),
		'divider.color'               => array( 'divider', 'hair' ),
		'divider.thickness'           => array( 'divider_px' ),
		'padding.side'                => array( 'pad' ),
		'padding.top'                 => array( 'top' ),
		'image_width'                 => array( 'image' ),
	);
}

/**
 * The stacks a Look may draw text with: the themes' inbox-safe stacks and the three Reach's looks use. None loads a
 * web font; a family a mail client lacks falls back along its stack.
 *
 * @return array<string,string> Key => stack.
 */
function mankai_email_look_font_stacks() {
	$stacks = function_exists( 'mankai_portal_email_layout_font_stacks' ) ? mankai_portal_email_layout_font_stacks() : array();
	return array_merge(
		$stacks,
		array(
			'helvetica-neue' => "'Helvetica Neue',Helvetica,Arial,sans-serif",
			'arial-black'    => "'Arial Black','Helvetica Neue',Arial,sans-serif",
			'playfair'       => "'Playfair Display',Didot,Georgia,serif",
		)
	);
}

/**
 * The themes' stack an older renderer draws each of the three added stacks with (it knows only the themes' nine).
 *
 * @return array<string,string> Added stack key => themes' stack key.
 */
function mankai_email_look_stack_fallbacks() {
	return array(
		'helvetica-neue' => 'helvetica',
		'arial-black'    => 'arial',
		'playfair'       => 'georgia',
	);
}

/**
 * The ten added tokens worked out from the themes' 16, for a Look made from a theme or a palette: links and rules in
 * its own colours, everything left-aligned on a 600 px page, its padding above and below too.
 *
 * @param array<string,mixed> $theme The 16 tokens.
 * @return array<string,mixed>
 */
function mankai_email_look_extras_from_theme( array $theme ) {
	$pad = (int) ( $theme['pad'] ?? 40 );
	return array(
		'link'       => (string) ( $theme['accent'] ?? '#262626' ),
		'divider'    => (string) ( $theme['hair'] ?? '#e5e5e5' ),
		'divider_px' => 1,
		'rule'       => (string) ( $theme['hair'] ?? '#e5e5e5' ),
		'rule_px'    => 1,
		'align'      => 'left',
		'btnalign'   => 'left',
		'width'      => 600,
		'top'        => $pad,
		'image'      => 600 - 2 * $pad,
	);
}

/**
 * The built-in Looks, keyed by id, tokens complete. The four from the themes keep their values exactly.
 *
 * @return array<string,array<string,mixed>> Id => { name, about, built_in, tokens }.
 */
function mankai_email_look_builtin_rows() {
	// The four from the themes keep their palettes' own lines; the three from Reach keep Reach's.
	$palettes = function_exists( 'mankai_portal_email_palette_builtins' ) ? mankai_portal_email_palette_builtins() : array();
	$about    = array(
		'airy'      => __( 'Bright white, lots of breathing room and soft round buttons. Lets your photos lead.', 'mankai-crm' ),
		'bold'      => __( 'Strong headings, a dark frame and one clear color. Hard to miss.', 'mankai-crm' ),
		'editorial' => __( 'A magazine page: elegant headings, fine lines and wide margins.', 'mankai-crm' ),
	);
	$out      = array();
	$theme    = function_exists( 'mankai_portal_email_layout_theme_builtins' ) ? mankai_portal_email_layout_theme_builtins() : array();
	foreach ( $theme as $id => $row ) {
		$tokens     = is_array( $row['tokens'] ?? null ) ? $row['tokens'] : array();
		$out[ $id ] = array(
			'name'     => (string) ( $row['name'] ?? $id ),
			'about'    => (string) ( $palettes[ $id ]['blurb'] ?? '' ),
			'built_in' => true,
			'tokens'   => array_merge( $tokens, mankai_email_look_extras_from_theme( $tokens ) ),
		);
	}
	$names = array(
		'airy'      => __( 'Airy', 'mankai-crm' ),
		'bold'      => __( 'Bold', 'mankai-crm' ),
		'editorial' => __( 'Editorial', 'mankai-crm' ),
	);
	foreach ( mankai_email_look_reach_rows() as $id => $tokens ) {
		$out[ $id ] = array(
			'name'     => $names[ $id ],
			'about'    => $about[ $id ],
			'built_in' => true,
			'tokens'   => $tokens,
		);
	}
	return $out;
}

/**
 * Reach's Airy, Bold and Editorial as Reach shipped them (its look settings, by the dotted names of
 * mankai_email_look_reach_map(); stacks by key of mankai_email_look_font_stacks()), with the four themes' tokens Reach
 * had no setting for. Reach's own Classic is not ported: its id is Mankai's Classic, which it duplicates (the two are
 * merged after the owner's side-by-side).
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_email_look_reach_sources() {
	$keys  = array( 'settings.background', 'settings.content_background', 'settings.font', 'settings.heading_font', 'settings.text_color', 'settings.link_color', 'settings.muted_color', 'settings.width', 'heading.align', 'header.divider.color', 'header.divider.thickness', 'button.background', 'button.color', 'button.radius', 'button.align', 'divider.color', 'divider.thickness', 'padding.side', 'padding.top', 'image_width' );
	$looks = array(
		// Airy has no rule under its header (Reach: an empty header divider), so the rule is 0 px.
		'airy'      => array( '#ffffff', '#ffffff', 'helvetica-neue', 'georgia', '#333333', '#333333', '#6b6b6b', 600, 'center', '#ececec', 0, '#333333', '#ffffff', 24, 'center', '#ececec', 1, 56, 48, 488 ),
		'bold'      => array( '#1a1a1a', '#ffffff', 'arial', 'arial-black', '#111111', '#b3412b', '#595959', 600, 'left', '#b3412b', 4, '#b3412b', '#ffffff', 0, 'left', '#111111', 2, 40, 40, 520 ),
		'editorial' => array( '#f7f4ef', '#f7f4ef', 'georgia', 'playfair', '#222222', '#222222', '#5f5f5f', 560, 'center', '#d9d2c5', 1, '#222222', '#f7f4ef', 0, 'center', '#d9d2c5', 1, 48, 56, 464 ),
	);
	$heads = array(
		'airy'      => 26,
		'bold'      => 28,
		'editorial' => 30,
	);
	$out   = array();
	foreach ( $looks as $id => $values ) {
		$out[ $id ] = array(
			'reach'  => array_combine( $keys, $values ),
			'tokens' => array(
				'radius' => 0,
				'size'   => 15,
				'head'   => $heads[ $id ],
			),
		);
	}
	return $out;
}

/**
 * Reach's Airy, Bold and Editorial as Look tokens, each setting through the one table, mankai_email_look_reach_map().
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_email_look_reach_rows() {
	$stacks = mankai_email_look_font_stacks();
	$map    = mankai_email_look_reach_map();
	$out    = array();
	foreach ( mankai_email_look_reach_sources() as $id => $source ) {
		$row = $source['tokens'];
		foreach ( $source['reach'] as $setting => $value ) {
			foreach ( $map[ $setting ] as $token ) {
				$row[ $token ] = in_array( $token, array( 'bodyfont', 'headfont' ), true ) ? $stacks[ $value ] : $value;
			}
		}
		$ordered = array();
		foreach ( mankai_email_look_token_names() as $name ) {
			$ordered[ $name ] = $row[ $name ];
		}
		$out[ $id ] = $ordered;
	}
	return $out;
}

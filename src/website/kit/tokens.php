<?php
/**
 * Website design tokens: primitives, semantics, aliases.
 *
 * Two layers (ARCHITECTURE_DECISIONS AD3):
 *
 *   primitive  --mk-c-*      a palette's raw ramp. Component CSS must never
 *                            reference these; they exist so the semantic
 *                            layer has something to derive from.
 *   semantic   --mk-surface-*, --mk-on-*, and the structural scales.
 *                            The only layer component CSS may use. Every
 *                            surface ships with its paired foreground, so a
 *                            foreground can never be orphaned from the
 *                            surface it sits on. That pairing is what makes
 *                            a dark palette work without rewriting content.
 *   alias      --mk-bg, --mk-text, ...
 *                            the pre-existing names, pointed at the semantic
 *                            layer so the Phase 03 sweep can migrate the
 *                            stylesheets one file at a time. Listed in
 *                            KNOWN_ISSUES.md with a removal condition.
 *
 * Six tokens are deliberately NOT emitted at :root because they are scoped
 * to an element and carry a per-instance value: --mk-cols, --mk-cols-tab,
 * --mk-cols-mob (grid column counts), --mk-header-main-h (measured header
 * height), --mk-cta-ink and --mk-booking-content-max. Emitting a :root
 * fallback for those would leak one component's value into every other.
 *
 * Theme inherit (MC-40): when enabled, inheritable semantics are emitted as
 * `var(--wp--preset--…, <kit>)` so the active theme wins in the browser and
 * a theme with no matching preset keeps today's kit value. Derived tokens
 * stay on the website kit — they cannot be computed from a colour PHP cannot
 * see. See `mankai_website_design_theme_inherit_candidates()`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
-------------------------------------------------------------------------
 * Colour maths
 * ----------------------------------------------------------------------
 */

/**
 * Parse #RGB or #RRGGBB into an [r, g, b] triple, or null.
 *
 * @param string $hex Colour.
 * @return array{0:int,1:int,2:int}|null
 */
function mankai_website_design_hex_rgb( $hex ) {
	$hex = trim( (string) $hex );
	if ( ! preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex, $m ) ) {
		return null;
	}
	$v = $m[1];
	if ( 3 === strlen( $v ) ) {
		$v = $v[0] . $v[0] . $v[1] . $v[1] . $v[2] . $v[2];
	}
	return array(
		(int) hexdec( substr( $v, 0, 2 ) ),
		(int) hexdec( substr( $v, 2, 2 ) ),
		(int) hexdec( substr( $v, 4, 2 ) ),
	);
}

/**
 * [r, g, b] back to #RRGGBB, uppercase. Channels may be fractional; mixing
 * produces floats and this is where they are rounded and clamped.
 *
 * @param array{0:int|float,1:int|float,2:int|float} $rgb Triple.
 * @return string
 */
function mankai_website_design_rgb_hex( $rgb ) {
	$clamp = static function ( $n ) {
		$n = (int) round( (float) $n );
		return max( 0, min( 255, $n ) );
	};
	return sprintf( '#%02X%02X%02X', $clamp( $rgb[0] ), $clamp( $rgb[1] ), $clamp( $rgb[2] ) );
}

/**
 * Mix two colours. $amount is how much of $b to take, 0..1.
 *
 * @param string $a      Base colour.
 * @param string $b      Colour mixed in.
 * @param float  $amount Proportion of $b.
 * @return string
 */
function mankai_website_design_mix( $a, $b, $amount ) {
	$ra = mankai_website_design_hex_rgb( $a );
	$rb = mankai_website_design_hex_rgb( $b );
	if ( null === $ra || null === $rb ) {
		return (string) $a;
	}
	$amount = max( 0.0, min( 1.0, (float) $amount ) );
	return mankai_website_design_rgb_hex(
		array(
			$ra[0] + ( $rb[0] - $ra[0] ) * $amount,
			$ra[1] + ( $rb[1] - $ra[1] ) * $amount,
			$ra[2] + ( $rb[2] - $ra[2] ) * $amount,
		)
	);
}

/**
 * WCAG relative luminance.
 *
 * @param string $hex Colour.
 * @return float
 */
function mankai_website_design_luminance( $hex ) {
	$rgb = mankai_website_design_hex_rgb( $hex );
	if ( null === $rgb ) {
		return 0.0;
	}
	$chan = array();
	foreach ( $rgb as $c ) {
		$s      = $c / 255;
		$chan[] = $s <= 0.03928 ? $s / 12.92 : pow( ( $s + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $chan[0] + 0.7152 * $chan[1] + 0.0722 * $chan[2];
}

/**
 * WCAG contrast ratio between two colours, 1..21.
 *
 * @param string $a Colour.
 * @param string $b Colour.
 * @return float
 */
function mankai_website_design_contrast( $a, $b ) {
	$la = mankai_website_design_luminance( $a );
	$lb = mankai_website_design_luminance( $b );
	$hi = max( $la, $lb );
	$lo = min( $la, $lb );
	return ( $hi + 0.05 ) / ( $lo + 0.05 );
}

/**
 * Pick whichever candidate contrasts best against a surface.
 *
 * @param string            $surface    Background colour.
 * @param array<int,string> $candidates Foreground options, best-preferred first.
 * @return string
 */
function mankai_website_design_best_on( $surface, $candidates ) {
	$best  = '';
	$score = -1.0;
	foreach ( (array) $candidates as $c ) {
		$r = mankai_website_design_contrast( $surface, $c );
		if ( $r > $score ) {
			$score = $r;
			$best  = (string) $c;
		}
	}
	return $best;
}

/*
-------------------------------------------------------------------------
 * Key definitions
 * ----------------------------------------------------------------------
 */

/**
 * Semantic keys, each with a type and a default.
 *
 * Types: color | length | font | number | keyword | shadow | ratio.
 * Defaults are the Atelier-era computed values measured on 2026-09-07, so a
 * kit that supplies nothing still renders exactly as the site does today.
 *
 * @return array<string,array{type:string,default:string}>
 */
function mankai_website_design_semantic_keys() { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	$t = static function ( $type, $default ) {
		return array(
			'type'    => $type,
			'default' => $default,
		);
	};

	return array(
		// Surfaces and their paired foregrounds. Never separate these.
		'--mk-surface-base'      => $t( 'color', '#FDFCFA' ),
		'--mk-on-base'           => $t( 'color', '#1A1A1A' ),
		'--mk-surface-raised'    => $t( 'color', '#F8F5F0' ),
		'--mk-on-raised'         => $t( 'color', '#1A1A1A' ),
		'--mk-surface-sunken'    => $t( 'color', '#F2EEE8' ),
		'--mk-on-sunken'         => $t( 'color', '#1A1A1A' ),
		'--mk-surface-inverse'   => $t( 'color', '#1A1A1A' ),
		'--mk-on-inverse'        => $t( 'color', '#FDFCFA' ),
		'--mk-surface-accent'    => $t( 'color', '#C9A96E' ),
		'--mk-on-accent'         => $t( 'color', '#1A1A1A' ),
		// Paper cards / form fields: white on a light kit, a lifted dark on a dark kit.
		'--mk-surface-card'      => $t( 'color', '#FFFFFF' ),
		'--mk-on-card'           => $t( 'color', '#1A1A1A' ),

		// Secondary text.
		'--mk-muted'             => $t( 'color', '#7A7A7A' ),
		'--mk-muted-on-inverse'  => $t( 'color', '#9A9A9A' ),

		// Status — semantic wrappers around the --mk-c-* primitives (AD3).
		'--mk-status-error'      => $t( 'color', '#8A2B2B' ),
		'--mk-status-ok'         => $t( 'color', '#2E7D5B' ),
		'--mk-status-warn'       => $t( 'color', '#9A6B12' ),
		'--mk-status-info'       => $t( 'color', '#2C5C8A' ),

		// Photographic scrims. Ink stays black; type on a scrim stays light.
		'--mk-scrim'             => $t( 'color', 'rgba(0, 0, 0, 0.52)' ),
		'--mk-scrim-soft'        => $t( 'color', 'rgba(0, 0, 0, 0.20)' ),
		'--mk-surface-scrim'     => $t( 'color', 'transparent' ),
		'--mk-on-scrim'          => $t( 'color', '#FFFFFF' ),
		'--mk-scrim-contrast'    => $t( 'color', '#1A1A1A' ),
		// Photo wash / type that must NOT invert with the kit (R4).
		'--mk-scrim-ink'         => $t( 'color', '#1A1A1A' ),
		'--mk-photo-fg'          => $t( 'color', '#FDFCFA' ),
		'--mk-color-scheme'      => $t( 'keyword', 'light' ),

		// Lines and focus.
		'--mk-border-hairline'   => $t( 'color', 'color-mix(in srgb, #1A1A1A 12%, transparent)' ),
		'--mk-border-strong'     => $t( 'color', '#e8e4df' ),
		// Double ring so focus stays visible on inverse as well as base.
		// Phase 08: no longer Daylight's baked gold rgba.
		'--mk-focus-ring'        => $t( 'shadow', '0 0 0 2px var(--mk-surface-inverse), 0 0 0 4px var(--mk-surface-accent)' ),

		// Radii.
		'--mk-radius-xs'         => $t( 'length', '2px' ),
		'--mk-radius-sm'         => $t( 'length', '4px' ),
		'--mk-radius-md'         => $t( 'length', '8px' ),
		'--mk-radius-lg'         => $t( 'length', '16px' ),
		'--mk-radius-pill'       => $t( 'length', '999px' ),

		// Spacing scale.
		'--mk-space-3xs'         => $t( 'length', '0.125rem' ),
		'--mk-space-xs'          => $t( 'length', '0.25rem' ),
		'--mk-space-sm'          => $t( 'length', '0.5rem' ),
		'--mk-space-md'          => $t( 'length', '1rem' ),
		'--mk-space-lg'          => $t( 'length', '1.5rem' ),
		'--mk-space-xl'          => $t( 'length', '2rem' ),
		'--mk-space-2xl'         => $t( 'length', '3rem' ),
		'--mk-space-3xl'         => $t( 'length', '4rem' ),
		'--mk-space-4xl'         => $t( 'length', '6rem' ),
		'--mk-space-section'     => $t( 'length', '5rem' ),

		// Band rhythm.
		'--mk-band-y'            => $t( 'length', 'clamp(3.5rem, 7vw, 6.5rem)' ),
		'--mk-band-y-tight'      => $t( 'length', 'clamp(2.25rem, 4vw, 3.5rem)' ),
		'--mk-band-y-loose'      => $t( 'length', 'clamp(5rem, 10vw, 9rem)' ),

		// Type.
		'--mk-font-heading'      => $t( 'font', 'Montserrat,sans-serif' ),
		'--mk-font-body'         => $t( 'font', 'Montserrat,sans-serif' ),
		'--mk-font-script'       => $t( 'font', '"Great Vibes",cursive' ),
		'--mk-scale-ratio'       => $t( 'ratio', '1.25' ),
		'--mk-size-xs'           => $t( 'length', '0.75rem' ),
		'--mk-size-sm'           => $t( 'length', '0.8125rem' ),
		'--mk-size-md'           => $t( 'length', '1rem' ),
		'--mk-size-lg'           => $t( 'length', '1.125rem' ),
		'--mk-size-xl'           => $t( 'length', '1.25rem' ),
		'--mk-size-2xl'          => $t( 'length', 'clamp(1.125rem, 2.5vw, 1.5rem)' ),
		'--mk-size-3xl'          => $t( 'length', 'clamp(1.5rem, 3.5vw, 2.25rem)' ),
		'--mk-size-4xl'          => $t( 'length', 'clamp(2rem, 5vw, 3.25rem)' ),
		'--mk-lh-tight'          => $t( 'number', '1.2' ),
		'--mk-lh-normal'         => $t( 'number', '1.65' ),
		'--mk-lh-loose'          => $t( 'number', '1.8' ),
		'--mk-tracking-tight'    => $t( 'length', '-0.02em' ),
		'--mk-tracking-normal'   => $t( 'length', '0' ),
		'--mk-tracking-wide'     => $t( 'length', '0.08em' ),
		// Heading equivalent of --mk-btn-transform (Phase 08). Pairings set
		// this; component CSS must not hard-code uppercase.
		'--mk-heading-transform' => $t( 'keyword', 'none' ),
		'--mk-heading-tracking'  => $t( 'length', '0' ),
		'--mk-heading-leading'   => $t( 'number', '1.2' ),

		// Button shape and weight. Colour is never stored here — treatments
		// set only these, and CSS reads --mk-surface-accent / --mk-on-accent.
		// Defaults match the live theme.json / .mk-btn pill.
		'--mk-btn-radius'        => $t( 'length', '100px' ),
		'--mk-btn-pad-x'         => $t( 'length', '1.2rem' ),
		'--mk-btn-pad-y'         => $t( 'length', '0.55rem' ),
		'--mk-btn-weight'        => $t( 'number', '600' ),
		'--mk-btn-tracking'      => $t( 'length', '0.02em' ),
		'--mk-btn-transform'     => $t( 'keyword', 'none' ),
		'--mk-btn-border-width'  => $t( 'length', '1.5px' ),
		'--mk-btn-fill'          => $t( 'keyword', 'solid' ),
		'--mk-btn-emphasis'      => $t( 'number', '1' ),

		// Shadows.
		'--mk-shadow-sm'         => $t( 'shadow', '0 2px 8px rgba(0, 0, 0, 0.06)' ),
		'--mk-shadow-md'         => $t( 'shadow', '0 8px 24px rgba(0, 0, 0, 0.12)' ),
		'--mk-shadow-lg'         => $t( 'shadow', '0 16px 40px rgba(0, 0, 0, 0.16)' ),
		'--mk-shadow-btn'        => $t( 'shadow', '0 2px 4px rgba(0, 0, 0, 0.08)' ),

		// Motion.
		'--mk-transition'        => $t( 'keyword', '0.2s ease' ),
		'--mk-transition-slow'   => $t( 'keyword', '0.4s ease' ),
		'--mk-motion'            => $t( 'number', '1' ),

		// Layout.
		'--mk-container-narrow'  => $t( 'length', '760px' ),
		'--mk-container-width'   => $t( 'length', '1200px' ),
		'--mk-container-wide'    => $t( 'length', '1400px' ),
		'--mk-container-pad'     => $t( 'length', '1.5rem' ),
		// Derived, and it must stay derived. Baking in the desktop-resolved
		// value would break the breakpoint: --mk-container-pad drops to
		// 1.25rem under 480px and the gutter has to follow it.
		'--mk-content-gutter'    => $t( 'length', 'max(var(--mk-container-pad), calc((100% - var(--mk-container-width)) / 2))' ),
		'--mk-grid-gap'          => $t( 'length', 'clamp(1rem, 2vw, 1.75rem)' ),

		// Banner.
		'--mk-banner-h'          => $t( 'length', 'clamp(220px, 26vw, 340px)' ),
		'--mk-banner-scrim'      => $t( 'number', '0.52' ),
	);
}

/**
 * Old token name => semantic token it now points at.
 *
 * Every alias is emitted as `var(--semantic)` so there is a single source of
 * truth, and so Phase 03 can retire a name by deleting one row here once no
 * stylesheet references it.
 *
 * @return array<string,string>
 */
function mankai_website_design_alias_map() {
	return array(
		'--mk-bg'       => '--mk-surface-base',
		'--mk-text'     => '--mk-on-base',
		'--mk-surface'  => '--mk-surface-raised',
		'--mk-primary'  => '--mk-surface-inverse',
		'--mk-ink'      => '--mk-surface-inverse',
		'--mk-accent'   => '--mk-surface-accent',
		'--mk-hairline' => '--mk-border-hairline',
		'--mk-border'   => '--mk-border-strong',
	);
}

/**
 * Breakpoint overrides, media query => token => value.
 *
 * The runtime block is emitted after every stylesheet, so an unconditional
 * :root here outranks a `@media { :root { ... } }` in website/widgets.css.
 * Without these the site would silently lose its mobile rhythm and phone
 * pages would render with desktop band spacing. The values mirror
 * website/widgets.css exactly; Phase 07/08 make them kit-controlled.
 *
 * @return array<string,array<string,string>>
 */
function mankai_website_design_responsive_overrides() {
	return array(
		'(max-width: 700px)' => array(
			'--mk-container-pad' => '1.35rem',
			'--mk-band-y'        => '2.65rem',
			'--mk-band-y-tight'  => '1.85rem',
			'--mk-band-y-loose'  => '3.35rem',
			'--mk-banner-h'      => 'clamp(240px, 56vw, 300px)',
			'--mk-grid-gap'      => '1rem',
		),
		'(max-width: 480px)' => array(
			'--mk-container-pad' => '1.25rem',
		),
	);
}

/*
-------------------------------------------------------------------------
 * Resolution
 * ----------------------------------------------------------------------
 */

/**
 * Expand a design-kit row ({palette, typography, …}) into the appearance
 * shape the resolver already understands, plus pairing/palette extras.
 *
 * @param array<string,mixed> $kit Design kit or a mixed row.
 * @return array<string,mixed>
 */
function mankai_website_design_expand_kit( $kit ) {
	$kit = is_array( $kit ) ? $kit : array();

	$stored_custom = function_exists( 'get_option' ) ? get_option( 'mankai_canvas_design_custom_palette', null ) : null;
	$has_custom    = is_array( $stored_custom ) && (
		( isset( $stored_custom['colors'] ) && is_array( $stored_custom['colors'] ) && $stored_custom['colors'] )
		|| ( ! isset( $stored_custom['colors'] ) && $stored_custom )
	);
	if ( empty( $kit['colors'] ) && $has_custom && function_exists( 'mankai_website_design_get_picker_colors' ) ) {
		$kit['colors'] = mankai_website_design_get_picker_colors();
	}
	if ( empty( $kit['colors'] ) && ! empty( $kit['palette'] ) && function_exists( 'mankai_website_design_palette' ) ) {
		$palette = mankai_website_design_palette( (string) $kit['palette'] );
		if ( is_array( $palette ) && isset( $palette['colors'] ) && is_array( $palette['colors'] ) ) {
			$kit['colors'] = $palette['colors'];
		}
		if ( is_array( $palette ) && ! empty( $palette['overrides'] ) && is_array( $palette['overrides'] ) ) {
			$kit['palette_overrides'] = $palette['overrides'];
		}
	}

	if ( empty( $kit['fonts'] ) && ! empty( $kit['typography'] ) && function_exists( 'mankai_website_design_typography' ) ) {
		$pairing = mankai_website_design_typography( (string) $kit['typography'] );
		if ( is_array( $pairing ) ) {
			$kit['fonts'] = array(
				'heading' => isset( $pairing['heading'] ) ? (string) $pairing['heading'] : 'Montserrat',
				'body'    => isset( $pairing['body'] ) ? (string) $pairing['body'] : 'Montserrat',
			);
			if ( ! empty( $pairing['tokens'] ) && is_array( $pairing['tokens'] ) ) {
				$kit['type_tokens'] = $pairing['tokens'];
			}
		}
	}

	if ( ! empty( $kit['buttons'] ) && function_exists( 'mankai_website_design_button' ) ) {
		$treatment = mankai_website_design_button( (string) $kit['buttons'] );
		if ( is_array( $treatment ) && ! empty( $treatment['tokens'] ) && is_array( $treatment['tokens'] ) ) {
			$kit['button_tokens'] = $treatment['tokens'];
		}
	}

	if ( ! empty( $kit['edges'] ) && function_exists( 'mankai_website_design_edge' ) ) {
		$treatment = mankai_website_design_edge( (string) $kit['edges'] );
		if ( is_array( $treatment ) && ! empty( $treatment['tokens'] ) && is_array( $treatment['tokens'] ) ) {
			$kit['edge_tokens'] = $treatment['tokens'];
		}
	}

	return $kit;
}

/**
 * Live token source: the stored design kit when present, else appearance.
 *
 * @return array<string,mixed>
 */
function mankai_website_design_active_source_kit() {
	if ( function_exists( 'get_option' ) ) {
		$stored = get_option( 'mankai_canvas_design_kit', null );
		if ( is_array( $stored ) && $stored ) {
			$kit = function_exists( 'mankai_website_design_get_kit' )
				? mankai_website_design_get_kit()
				: $stored;
			return mankai_website_design_expand_kit( is_array( $kit ) ? $kit : $stored );
		}
	}
	return function_exists( 'mankai_website_get_appearance' ) ? mankai_website_get_appearance() : array();
}

/**
 * Resolve a kit into the full token map.
 *
 * Accepts the appearance shape { colors, fonts, motion } or the design-kit
 * shape { palette, typography, … }. Null reads the stored design kit when
 * one has been written, otherwise the appearance option.
 *
 * @param array<string,mixed>|null $kit Kit, or null for the stored source.
 * @return array{primitives:array<string,string>,semantics:array<string,string>,aliases:array<string,string>}
 */
function mankai_website_design_resolve_tokens( $kit = null ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	if ( ! is_array( $kit ) ) {
		$kit = mankai_website_design_active_source_kit();
	} else {
		$kit = mankai_website_design_expand_kit( $kit );
	}
	$colors = isset( $kit['colors'] ) && is_array( $kit['colors'] ) ? $kit['colors'] : array();
	$fonts  = isset( $kit['fonts'] ) && is_array( $kit['fonts'] ) ? $kit['fonts'] : array();

	$bg     = isset( $colors['background'] ) ? (string) $colors['background'] : '#FDFCFA';
	$raised = isset( $colors['surface'] ) ? (string) $colors['surface'] : '#F8F5F0';
	$ink    = isset( $colors['primary'] ) ? (string) $colors['primary'] : '#1A1A1A';
	$text   = isset( $colors['text'] ) ? (string) $colors['text'] : '#1A1A1A';
	$muted  = isset( $colors['muted'] ) ? (string) $colors['muted'] : '#7A7A7A';
	$accent = isset( $colors['accent'] ) ? (string) $colors['accent'] : '#C9A96E';

	/* ---- primitives ---- */
	$primitives = array(
		'--mk-c-bg'          => $bg,
		'--mk-c-bg-2'        => $raised,
		'--mk-c-bg-3'        => mankai_website_design_mix( $bg, $text, 0.06 ),
		'--mk-c-fg'          => $text,
		'--mk-c-fg-2'        => $muted,
		'--mk-c-fg-3'        => mankai_website_design_mix( $bg, $text, 0.45 ),
		'--mk-c-accent'      => $accent,
		'--mk-c-accent-fg'   => mankai_website_design_best_on( $accent, array( $bg, $text ) ),
		'--mk-c-accent-2'    => mankai_website_design_mix( $accent, $ink, 0.22 ),
		'--mk-c-line'        => mankai_website_design_mix( $bg, $ink, 0.12 ),
		'--mk-c-line-strong' => mankai_website_design_mix( $bg, $ink, 0.22 ),
		// Status colours are palette-independent by default (CONTRACTS 1.1).
		'--mk-c-ok'          => '#2E7D5B',
		'--mk-c-warn'        => '#9A6B12',
		'--mk-c-err'         => '#8A2B2B',
		'--mk-c-info'        => '#2C5C8A',
	);

	/* ---- semantics: start from the declared defaults, then derive ---- */
	$semantics = array();
	foreach ( mankai_website_design_semantic_keys() as $key => $spec ) {
		$semantics[ $key ] = (string) $spec['default'];
	}

	// Surface/foreground pairs are DERIVED, never independently set, so a
	// foreground can never be orphaned from its surface.
	$semantics['--mk-surface-base']    = $bg;
	$semantics['--mk-on-base']         = $text;
	$semantics['--mk-surface-raised']  = $raised;
	$semantics['--mk-on-raised']       = mankai_website_design_best_on( $raised, array( $text, $bg ) );
	$semantics['--mk-surface-sunken']  = mankai_website_design_mix( $bg, $text, 0.06 );
	$semantics['--mk-on-sunken']       = mankai_website_design_best_on( $semantics['--mk-surface-sunken'], array( $text, $bg ) );
	$semantics['--mk-surface-inverse'] = $ink;
	$semantics['--mk-on-inverse']      = mankai_website_design_best_on( $ink, array( $bg, $text ) );
	$semantics['--mk-surface-accent']  = $accent;
	$semantics['--mk-on-accent']       = mankai_website_design_best_on( $accent, array( $bg, $text ) );

	// Card / field paper. On a light page this is true white so Atelier and
	// Daylight form cards do not shift; on a dark page it lifts off the base.
	$card                           = ( mankai_website_design_luminance( $bg ) > 0.5 )
		? '#FFFFFF'
		: mankai_website_design_mix( $bg, $text, 0.10 );
	$semantics['--mk-surface-card'] = $card;
	$semantics['--mk-on-card']      = mankai_website_design_best_on( $card, array( $text, $bg ) );

	$semantics['--mk-muted']            = $muted;
	$semantics['--mk-muted-on-inverse'] = mankai_website_design_mix( $ink, $bg, 0.62 );

	$semantics['--mk-status-error'] = $primitives['--mk-c-err'];
	$semantics['--mk-status-ok']    = $primitives['--mk-c-ok'];
	$semantics['--mk-status-warn']  = $primitives['--mk-c-warn'];
	$semantics['--mk-status-info']  = $primitives['--mk-c-info'];

	$semantics['--mk-scrim-contrast'] = mankai_website_design_best_on( '#FFFFFF', array( $ink, $text, $bg ) );
	$semantics['--mk-scrim-ink']      = ( mankai_website_design_luminance( $ink ) < 0.5 ) ? $ink : '#0B0B0B';
	$semantics['--mk-photo-fg']       = ( mankai_website_design_luminance( $bg ) > 0.5 ) ? $bg : '#FFFFFF';
	$semantics['--mk-color-scheme']   = ( mankai_website_design_luminance( $bg ) > 0.5 ) ? 'light' : 'dark';

	// Hairline keeps the color-mix form the stylesheets already resolve
	// against, so the emitted string matches the pre-token value exactly.
	$semantics['--mk-border-hairline'] = 'color-mix(in srgb, ' . $ink . ' 12%, transparent)';

	$semantics['--mk-font-heading'] = mankai_website_design_font_stack( isset( $fonts['heading'] ) ? $fonts['heading'] : 'Montserrat' );
	$semantics['--mk-font-body']    = mankai_website_design_font_stack( isset( $fonts['body'] ) ? $fonts['body'] : 'Montserrat' );

	$semantics['--mk-motion'] = ! empty( $kit['motion'] ) ? '1' : '0';

	$spacing = isset( $kit['spacing'] ) ? (string) $kit['spacing'] : 'comfortable';
	if ( 'compact' === $spacing ) {
		$semantics['--mk-space-md']      = '0.75rem';
		$semantics['--mk-space-lg']      = '1.125rem';
		$semantics['--mk-space-xl']      = '1.5rem';
		$semantics['--mk-space-2xl']     = '2.25rem';
		$semantics['--mk-space-3xl']     = '3rem';
		$semantics['--mk-space-section'] = '3.5rem';
		$semantics['--mk-band-y']        = 'clamp(2.5rem, 5vw, 4.5rem)';
	} elseif ( 'generous' === $spacing ) {
		$semantics['--mk-space-md']      = '1.25rem';
		$semantics['--mk-space-lg']      = '1.85rem';
		$semantics['--mk-space-xl']      = '2.5rem';
		$semantics['--mk-space-2xl']     = '3.75rem';
		$semantics['--mk-space-3xl']     = '5rem';
		$semantics['--mk-space-section'] = '6.5rem';
		$semantics['--mk-band-y']        = 'clamp(4.5rem, 9vw, 8rem)';
	}

	$radius = isset( $kit['radius'] ) ? (string) $kit['radius'] : 'soft';
	if ( 'sharp' === $radius ) {
		$semantics['--mk-radius-xs'] = '0';
		$semantics['--mk-radius-sm'] = '0';
		$semantics['--mk-radius-md'] = '0';
		$semantics['--mk-radius-lg'] = '0';
	} elseif ( 'mixed' === $radius ) {
		$semantics['--mk-radius-xs'] = '0';
		$semantics['--mk-radius-sm'] = '2px';
		$semantics['--mk-radius-md'] = '4px';
		$semantics['--mk-radius-lg'] = '12px';
	}

	$overrides = array();
	foreach ( array( 'palette_overrides', 'type_tokens', 'button_tokens', 'edge_tokens', 'overrides' ) as $bucket ) {
		if ( empty( $kit[ $bucket ] ) || ! is_array( $kit[ $bucket ] ) ) {
			continue;
		}
		foreach ( $kit[ $bucket ] as $key => $value ) {
			if ( ! is_string( $key ) || ! is_scalar( $value ) ) {
				continue;
			}
			if ( 0 !== strpos( $key, '--mk-' ) ) {
				$key = '--mk-' . ltrim( $key, '-' );
			}
			if ( isset( $semantics[ $key ] ) ) {
				$overrides[ $key ] = (string) $value;
			}
		}
	}
	foreach ( $overrides as $key => $value ) {
		$semantics[ $key ] = $value;
	}

	/* ---- aliases ---- */
	$aliases = array();
	foreach ( mankai_website_design_alias_map() as $old => $new ) {
		$aliases[ $old ] = 'var(' . $new . ')';
	}

	return array(
		'primitives' => $primitives,
		'semantics'  => $semantics,
		'aliases'    => $aliases,
	);
}

/**
 * Font family value for a CSS declaration, with a real apostrophe.
 *
 * @param string $family Allow-listed family name.
 * @return string
 */
function mankai_website_design_font_stack( $family ) {
	if ( function_exists( 'mankai_website_appearance_font_to_draw' ) ) {
		// A saved family whose font files are absent is drawn as Montserrat; the saved choice is not touched.
		$family = mankai_website_appearance_font_to_draw( (string) $family );
	}
	$value = function_exists( 'mankai_website_css_font_family_value' )
		? mankai_website_css_font_family_value( $family )
		: (string) $family;
	return $value . ',sans-serif';
}

/**
 * Sanitize a value for use inside a CSS declaration.
 *
 * Using esc_html() is wrong here: it turns the apostrophes in a quoted font family
 * into &#039; entities, which is the live defect this replaces. A <style>
 * body is not HTML text. What matters is that a value cannot terminate its
 * declaration or open a new rule or at-rule, so strip those characters.
 *
 * @param string $value Raw value.
 * @return string
 */
function mankai_website_design_css_value( $value ) {
	$value = (string) $value;
	$value = str_replace( array( "\0", "\r", "\n" ), '', $value );

	// Truncate at the first character that could terminate the declaration or
	// open a rule, rather than stripping throughout. Stripping would turn
	// `red;}body{display:none` into `redbodydisplay:none`, which is safe but
	// is nonsense that would then apply as a value. No legitimate token value
	// contains any of these.
	$cut = strcspn( $value, '<>{};@\\' );
	if ( $cut < strlen( $value ) ) {
		$value = substr( $value, 0, $cut );
	}

	return trim( $value );
}

/**
 * Custom-property declarations only — no selectors, no application rules.
 *
 * @param array<string,mixed>|null $kit Kit, or null for the stored appearance.
 * @return string
 */
function mankai_website_design_token_declarations( $kit = null ) {
	$source    = is_array( $kit ) ? mankai_website_design_expand_kit( $kit ) : mankai_website_design_active_source_kit();
	$map       = mankai_website_design_resolve_tokens( is_array( $kit ) ? $kit : null );
	$inherit   = mankai_website_design_token_inherit_enabled();
	$overrides = $inherit ? mankai_website_design_kit_user_override_keys( $source ) : array();

	if ( $inherit && empty( $overrides['--mk-on-accent'] ) ) {
		$map['semantics'] = mankai_website_design_inherit_recompute_on_accent( $map['semantics'] );
	}

	$decls = '';
	foreach ( array( 'primitives', 'semantics', 'aliases' ) as $layer ) {
		foreach ( $map[ $layer ] as $key => $value ) {
			if ( $inherit && 'semantics' === $layer ) {
				$value = mankai_website_design_inherit_wrap_value( $key, $value, $overrides );
			}
			$clean = mankai_website_design_css_value( $value );
			if ( '' === $clean ) {
				continue;
			}
			$decls .= $key . ':' . $clean . ';';
		}
	}
	return $decls;
}


/**
 * Selector that hosts emitted custom properties.
 *
 * Companion keeps `:root` so the published cascade stays byte-identical.
 * Standalone hosts tokens on `.mk-scope` so the host theme is not painted.
 * `.editor-styles-wrapper` is always included so the block editor previews.
 *
 * @param string $mode `companion` or `standalone`.
 * @return string
 */
function mankai_website_design_token_host_selector( $mode = 'companion' ) {
	if ( 'standalone' === $mode ) {
		return '.mk-scope,.editor-styles-wrapper';
	}
	return ':root,.editor-styles-wrapper';
}

/**
 * The token block, for the front end and the block editor.
 *
 * One-argument calls keep the companion sheet (the unit-test contract).
 * The public emitter passes the live render mode as the second argument.
 *
 * @param array<string,mixed>|null $kit  Kit, or null for the stored appearance.
 * @param string                   $mode `companion`, `standalone`, or empty
 *                                       for companion.
 * @return string
 */
function mankai_website_design_root_css( $kit = null, $mode = '' ) {
	if ( 'standalone' !== $mode ) {
		$mode = 'companion';
	}

	$decls = mankai_website_design_token_declarations( $kit );
	$host  = mankai_website_design_token_host_selector( $mode );

	$css = $host . '{color-scheme:var(--mk-color-scheme);' . $decls . '}';

	// Breakpoint overrides must follow the base block, and must be emitted
	// here rather than left to the stylesheet: this block loads last, so an
	// unconditional :root above would otherwise beat the stylesheet's own
	// media queries and flatten the mobile rhythm.
	foreach ( mankai_website_design_responsive_overrides() as $query => $tokens ) {
		$inner = '';
		foreach ( $tokens as $key => $value ) {
			$clean = mankai_website_design_css_value( $value );
			if ( '' === $clean ) {
				continue;
			}
			$inner .= $key . ':' . $clean . ';';
		}
		if ( '' === $inner ) {
			continue;
		}
		$safe_query = preg_replace( '/[^a-z0-9\s():\-,\.]/i', '', (string) $query );
		$css       .= '@media ' . $safe_query . '{' . $host . '{' . $inner . '}}';
	}

	if ( 'companion' === $mode ) {
		$css .= 'body,.editor-styles-wrapper{background-color:var(--mk-surface-base);color:var(--mk-on-base);font-family:var(--mk-font-body);}';
		$css .= 'h1,h2,h3,h4,h5,h6,.mk-cta__heading,.mk-sechead__title,.mk-banner__title,.mk-banner h1,.editor-styles-wrapper .wp-block-heading{font-family:var(--mk-font-heading);text-transform:var(--mk-heading-transform);letter-spacing:var(--mk-heading-tracking);line-height:var(--mk-heading-leading);overflow-wrap:break-word;}';
		$css .= 'h1{font-size:var(--mk-size-4xl);}';
		$css .= 'h2{font-size:var(--mk-size-3xl);}';
		$css .= 'h3{font-size:var(--mk-size-2xl);}';
		return $css;
	}

	// Standalone: paint the scoped surface, never the host body.
	$css .= '.mk-scope,.editor-styles-wrapper{background-color:var(--mk-surface-base);color:var(--mk-on-base);font-family:var(--mk-font-body);}';
	$css .= '.mk-scope h1,.mk-scope h2,.mk-scope h3,.mk-scope h4,.mk-scope h5,.mk-scope h6,.mk-cta__heading,.mk-sechead__title,.mk-banner__title,.mk-banner h1,.editor-styles-wrapper h1,.editor-styles-wrapper h2,.editor-styles-wrapper h3,.editor-styles-wrapper h4,.editor-styles-wrapper h5,.editor-styles-wrapper h6,.editor-styles-wrapper .wp-block-heading{font-family:var(--mk-font-heading);text-transform:var(--mk-heading-transform);letter-spacing:var(--mk-heading-tracking);line-height:var(--mk-heading-leading);overflow-wrap:break-word;}';
	$css .= '.mk-scope h1,.editor-styles-wrapper h1{font-size:var(--mk-size-4xl);}';
	$css .= '.mk-scope h2,.editor-styles-wrapper h2{font-size:var(--mk-size-3xl);}';
	$css .= '.mk-scope h3,.editor-styles-wrapper h3{font-size:var(--mk-size-2xl);}';
	return $css;
}

/**
 * Whether a tokens[] entry is a real semantic token.
 *
 * Accepts `surface-raised` or `--mk-surface-raised`.
 *
 * @param string $name Token name.
 * @return bool
 */
function mankai_website_design_token_is_semantic( $name ) {
	$name = (string) $name;
	if ( '' === $name ) {
		return false;
	}
	if ( 0 !== strpos( $name, '--mk-' ) ) {
		$name = '--mk-' . $name;
	}
	$keys = mankai_website_design_semantic_keys();
	return isset( $keys[ $name ] );
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email palettes (colour + shape + identity registry) — PALETTE_CONTRACT.md.
 *
 * Replaces the four ESS style presets (style-packs.php, removed in [EEV-01]).
 * A palette supplies colour, shape and identity (PALETTE_CONTRACT.md Sect. 2
 * and, as of the 2026-09-20 amendment, Sect. 2.1); body type and spacing
 * rhythm move to one shared house set so a single change updates every
 * palette at once. Studio accent and logo are merged in by
 * mankai_portal_email_style_tokens(), never stored here.
 *
 * [EEV-01e]: `logo.mode`, `rows.style`, `font.head_stack`, `weight.head`,
 * `size.h1`, `tracking.label` and `button.width` moved back out of the
 * house set and into the palette layer — see mankai_portal_email_house_set()
 * for why.
 *
 * Custom palettes can no longer be created or edited: [ELB-C] replaced them
 * with layout themes and removed the settings screen, and the handlers and
 * CRUD it posted to went with it. A custom palette a studio saved before
 * still resolves (mankai_portal_email_palette_custom_store()).
 */

/**
 * The shared house set: body type, spacing, logo alignment/size, hero
 * sizing. Every palette inherits these unchanged — a palette cannot move
 * body rhythm (PALETTE_CONTRACT.md Sect. 2). Values are the ESS `card`
 * preset's, so `classic` (below) reproduces `card` byte-for-byte.
 *
 * The 2026-09-20 amendment (Sect. 2.1) moved 7 "signature" keys —
 * `logo.mode`, `rows.style`, `font.head_stack`, `weight.head`, `size.h1`,
 * `tracking.label`, `button.width` — out of this set and into the palette
 * layer (see `mankai_portal_email_palette_builtins()`). The first cut of this
 * pack put them here and it collapsed Paper, Band and Plain into "Classic
 * with something removed"; do not move them back.
 *
 * @return array<string, mixed>
 */
function mankai_portal_email_house_set() {
	$system_sans = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,sans-serif";

	return array(
		'font.body_stack'    => $system_sans,
		'size.body'          => 14,
		'size.small'         => 12,
		'size.label'         => 12,
		'weight.body'        => 400,
		'weight.label'       => 600,
		'leading.head'       => '1.4',
		'leading.body'       => '1.7',
		'space.card_pad_x'   => 40,
		'space.card_pad_y'   => 32,
		'space.mobile_pad_x' => 20,
		'space.mobile_pad_y' => 24,
		'space.block_gap'    => 20,
		'logo.align'         => 'center',
		'logo.max_h'         => 48,
		'hero.position'      => 'below_greeting',
		'hero.max_h'         => 220,
	);
}

/**
 * Built-in palette definitions — colour + shape, plus the 7 identity keys
 * (PALETTE_CONTRACT.md Sect. 2.1), plus display copy. PALETTE_CONTRACT.md
 * Sect. 3, "Identity keys per palette" table. `classic` is the parity
 * target: every one of its values, including the identity keys, is the ESS
 * `card` preset's, unchanged — this amendment only relocates them, it does
 * not change what `classic` renders.
 *
 * Identity values for `paper`, `band` and `plain` are taken from the ESS
 * presets they descend from (`letter`, `studio`, `minimal`) — the exact
 * values those presets carried before [EEV-01] first collapsed them into
 * the house set.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_palette_builtins() {
	$t           = static function ( $s ) {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- every caller passes a string literal; this only guards a missing translation API.
		return function_exists( '__' ) ? __( $s, 'mankai-crm' ) : $s;
	};
	$system_sans = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,sans-serif";

	return array(
		'classic' => array(
			'label'            => $t( 'Classic' ),
			'blurb'            => $t( 'Grey page, white card, soft corners.' ),
			'surface.page'     => '#f4f4f5',
			'surface.card'     => '#ffffff',
			'surface.inset'    => '#fafafa',
			'surface.hairline' => '#e5e5e5',
			'ink.strong'       => '#0a0a0a',
			'ink.body'         => '#404040',
			'ink.muted'        => '#737373',
			'ink.on_accent'    => '#ffffff',
			'accent.on_light'  => '#0a0a0a',
			'accent.tint_ok'   => false,
			// Phase 02 parity: the live CTA is 7px, not the 4.1 idealized 6.
			'radius.card'      => 10,
			'radius.button'    => 7,
			'radius.inset'     => 6,
			'radius.hero'      => 6,
			'button.fill'      => 'solid',
			'header.mode'      => 'stripe',
			'divider.style'    => 'hairline',
			'footer.style'     => 'plain',
			// Identity keys — from the ESS `card` preset, unchanged (parity).
			'logo.mode'        => 'image',
			'rows.style'       => 'filled',
			'font.head_stack'  => $system_sans,
			'weight.head'      => 600,
			'size.h1'          => 15,
			'tracking.label'   => '.4px',
			'button.width'     => 'auto',
		),
		'paper'   => array(
			'label'            => $t( 'Paper' ),
			'blurb'            => $t( 'White page, no card, Georgia serif heading, hairline rules, line rows, square corners, text-link CTA.' ),
			'surface.page'     => '#ffffff',
			'surface.card'     => '#ffffff',
			'surface.inset'    => '#ffffff',
			'surface.hairline' => '#d4d4d4',
			'ink.strong'       => '#171717',
			'ink.body'         => '#3f3f46',
			'ink.muted'        => '#71717a',
			'ink.on_accent'    => '#ffffff',
			'accent.on_light'  => '#171717',
			'accent.tint_ok'   => false,
			'radius.card'      => 0,
			'radius.button'    => 0,
			'radius.inset'     => 0,
			'radius.hero'      => 2,
			'button.fill'      => 'link',
			'header.mode'      => 'rule',
			'divider.style'    => 'rule',
			'footer.style'     => 'plain',
			// Identity keys — from the ESS `letter` preset. The Georgia heading
			// is Paper's whole reason for existing (Sect. 2.1).
			'logo.mode'        => 'image',
			'rows.style'       => 'lines',
			'font.head_stack'  => "Georgia,'Times New Roman',serif",
			'weight.head'      => 600,
			'size.h1'          => 19,
			'tracking.label'   => '.06em',
			'button.width'     => 'auto',
		),
		'band'    => array(
			'label'            => $t( 'Band' ),
			'blurb'            => $t( 'Solid accent header band, square corners, bordered row grid, solid full-width button, inset footer.' ),
			'surface.page'     => '#ffffff',
			'surface.card'     => '#ffffff',
			'surface.inset'    => '#f5f5f5',
			'surface.hairline' => '#e5e5e5',
			'ink.strong'       => '#0a0a0a',
			'ink.body'         => '#3f3f46',
			'ink.muted'        => '#71717a',
			'ink.on_accent'    => '#ffffff',
			'accent.on_light'  => '#0a0a0a',
			// The only built-in with accent.tint_ok — the only one that can hit
			// the light-accent fallback (mankai_portal_email_accent_is_light()).
			'accent.tint_ok'   => true,
			'radius.card'      => 0,
			'radius.button'    => 0,
			'radius.inset'     => 0,
			'radius.hero'      => 0,
			'button.fill'      => 'solid',
			'header.mode'      => 'band',
			'divider.style'    => 'hairline',
			'footer.style'     => 'inset',
			// Identity keys — from the ESS `studio` preset. The bordered row
			// grid and full-width button are Band's whole reason for existing.
			'logo.mode'        => 'image',
			'rows.style'       => 'bordered',
			'font.head_stack'  => $system_sans,
			'weight.head'      => 700,
			'size.h1'          => 17,
			'tracking.label'   => '.08em',
			'button.width'     => 'full',
		),
		'plain'   => array(
			'label'            => $t( 'Plain' ),
			'blurb'            => $t( 'Monochrome, no fills, no stripe, wordmark only, line rows, outline button. Fewest bytes.' ),
			'surface.page'     => '#ffffff',
			'surface.card'     => '#ffffff',
			'surface.inset'    => '#ffffff',
			'surface.hairline' => '#e4e4e7',
			'ink.strong'       => '#18181b',
			'ink.body'         => '#3f3f46',
			'ink.muted'        => '#a1a1aa',
			'ink.on_accent'    => '#ffffff',
			'accent.on_light'  => '#18181b',
			'accent.tint_ok'   => false,
			'radius.card'      => 0,
			'radius.button'    => 0,
			'radius.inset'     => 0,
			'radius.hero'      => 0,
			'button.fill'      => 'outline',
			'header.mode'      => 'bare',
			'divider.style'    => 'none',
			'footer.style'     => 'plain',
			// Identity keys — from the ESS `minimal` preset. Wordmark-only (no
			// logo image) is Plain's whole reason for existing.
			'logo.mode'        => 'wordmark',
			'rows.style'       => 'lines',
			'font.head_stack'  => $system_sans,
			'weight.head'      => 600,
			'size.h1'          => 15,
			'tracking.label'   => '0',
			'button.width'     => 'auto',
		),
	);
}

/**
 * Raw custom palette store: mankai_portal_email_events_config['custom_palettes'].
 * Entries are colour + shape keys plus label/blurb — never a house-set
 * snapshot, so a house-set change reaches every custom palette too.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_palette_custom_store() {
	if ( ! function_exists( 'get_option' ) || ! defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ) {
		return array();
	}
	$saved = get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, array() );
	if ( ! is_array( $saved ) || ! isset( $saved['custom_palettes'] ) || ! is_array( $saved['custom_palettes'] ) ) {
		return array();
	}
	return $saved['custom_palettes'];
}

/**
 * Built-in + studio-created palettes, keyed by id (PALETTE_CONTRACT.md Sect. 2).
 * Raw entries: label/blurb + the 25 palette keys — not merged with the house
 * set. Use mankai_portal_email_palette() for a render-ready, merged palette.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_palettes() {
	$built_in = mankai_portal_email_palette_builtins();
	$custom   = array();
	foreach ( mankai_portal_email_palette_custom_store() as $id => $entry ) {
		$id = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
		// Sect. 4: a built-in id can never be overwritten.
		if ( '' === $id || isset( $built_in[ $id ] ) || ! is_array( $entry ) ) {
			continue;
		}
		$custom[ $id ] = $entry;
	}
	return array_merge( $built_in, $custom );
}

/**
 * One resolved palette: house set merged with one palette's colour + shape,
 * falling back to `classic` when the id is empty or unknown.
 *
 * @param string $id Palette id.
 * @return array<string, mixed>
 */
function mankai_portal_email_palette( $id = '' ) {
	$key      = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
	$palettes = mankai_portal_email_palettes();
	if ( '' === $key || ! isset( $palettes[ $key ] ) ) {
		$key = 'classic';
	}
	$raw = isset( $palettes[ $key ] ) && is_array( $palettes[ $key ] ) ? $palettes[ $key ] : array();
	return array_merge( mankai_portal_email_house_set(), $raw );
}

/**
 * Stored global choice. Unknown or empty resolves to classic.
 *
 * Storage: mankai_portal_email_events_config['palette'].
 *
 * @return string
 */
function mankai_portal_email_active_palette_id() {
	$id = '';
	if ( function_exists( 'get_option' ) && defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ) {
		$saved = get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, array() );
		if ( is_array( $saved ) && isset( $saved['palette'] ) ) {
			$id = (string) $saved['palette'];
		}
	}
	if ( function_exists( 'sanitize_key' ) ) {
		$id = sanitize_key( $id );
	}
	$palettes = mankai_portal_email_palettes();
	return ( '' !== $id && isset( $palettes[ $id ] ) ) ? $id : 'classic';
}

/**
 * WCAG relative luminance. Threshold 0.6 (light-accent fallback).
 *
 * @param string $hex Hex colour.
 * @return bool
 */
function mankai_portal_email_accent_is_light( $hex ) {
	$hex = ltrim( trim( (string) $hex ), '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return false;
	}
	$channel = static function ( $c ) {
		$c = $c / 255;
		return ( $c <= 0.03928 ) ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	};
	$r       = $channel( hexdec( substr( $hex, 0, 2 ) ) );
	$g       = $channel( hexdec( substr( $hex, 2, 2 ) ) );
	$b       = $channel( hexdec( substr( $hex, 4, 2 ) ) );
	$l       = ( 0.2126 * $r ) + ( 0.7152 * $g ) + ( 0.0722 * $b );
	return $l >= 0.6;
}

/**
 * Resolve palette id + tokens the same way the assembler does.
 *
 * @param array<string, mixed> $global Studio branding (may include palette).
 * @return array{palette_id:string,palette:array<string,mixed>,tokens:array<string,mixed>}
 */
function mankai_portal_email_resolve_style( array $global = array() ) {
	$requested = isset( $global['palette'] ) ? (string) $global['palette'] : '';
	if ( '' === $requested && function_exists( 'mankai_portal_email_active_palette_id' ) ) {
		$requested = mankai_portal_email_active_palette_id();
	}
	$palette_id = function_exists( 'sanitize_key' ) ? sanitize_key( $requested ) : strtolower( $requested );
	$palettes   = mankai_portal_email_palettes();
	if ( '' === $palette_id || ! isset( $palettes[ $palette_id ] ) ) {
		$palette_id = 'classic';
	}
	$palette = mankai_portal_email_palette( $palette_id );
	$tokens  = mankai_portal_email_style_tokens( $palette, $global );
	return array(
		'palette_id' => $palette_id,
		'palette'    => is_array( $palette ) ? $palette : array(),
		'tokens'     => is_array( $tokens ) ? $tokens : array(),
	);
}

/**
 * Palette tokens plus studio accent/logo, plus chrome extras the assembler
 * reads. Signature and flat-schema return shape are unchanged from ESS
 * (STYLE_CONTRACT.md Sect. 2) — $palette is a fully-resolved, house-set-merged
 * palette as returned by mankai_portal_email_palette().
 *
 * @param array<string, mixed> $palette Resolved palette (house set + colour/shape).
 * @param array<string, mixed> $global  Studio branding.
 * @return array<string, mixed>
 */
function mankai_portal_email_style_tokens( $palette, $global ) {
	$pack   = is_array( $palette ) ? $palette : array();
	$global = is_array( $global ) ? $global : array();

	$accent = (string) ( $global['email_accent_color'] ?? '' );
	if ( function_exists( 'sanitize_text_field' ) ) {
		$accent = sanitize_text_field( $accent );
	} else {
		$accent = trim( $accent );
	}
	if ( '' === $accent ) {
		$accent = '#262626';
	}

	$logo = (string) ( $global['email_logo_url'] ?? '' );
	if ( '' === $logo && function_exists( 'mankai_portal_get_client_logo_url' ) ) {
		$logo = (string) mankai_portal_get_client_logo_url( 'light' );
	}

	$tokens = $pack;
	unset( $tokens['label'], $tokens['blurb'] );
	$tokens['accent']   = $accent;
	$tokens['logo.url'] = $logo;

	// Card/Classic-shaped chrome (the default palette, and any custom palette
	// that keeps its shape) gets the exact literal padding the original
	// hand-tuned card design used, rather than the derived formula below.
	$is_classic = ( ( $pack['header.mode'] ?? '' ) === 'stripe'
		&& ( $pack['rows.style'] ?? '' ) === 'filled'
		&& (int) ( $pack['radius.card'] ?? 0 ) === 10 );

	if ( $is_classic ) {
		$tokens['surface.next_steps']   = '#fff8f0';
		$tokens['ink.meta']             = '#525252';
		$tokens['ink.copyright']        = '#737373';
		$tokens['radius.data']          = 8;
		$tokens['radius.mobile_card']   = 8;
		$tokens['space.outer_pad']      = '32px 16px';
		$tokens['space.logo_pad']       = '28px 40px 20px';
		$tokens['space.body_pad']       = '0 40px 32px';
		$tokens['space.footer_pad']     = '18px 40px';
		$tokens['space.mobile_outer']   = '16px 12px';
		$tokens['space.mobile_logo']    = '22px 20px 16px';
		$tokens['space.mobile_footer']  = '14px 20px';
		$tokens['space.mobile_next']    = '12px 14px';
		$tokens['space.mobile_data']    = '8px 12px';
		$tokens['space.data_pad']       = '9px 16px';
		$tokens['space.next_pad']       = '14px 18px';
		$tokens['space.cta_pad']        = '12px 28px';
		$tokens['space.greet_mb']       = '14px';
		$tokens['space.next_title_mb']  = '8px';
		$tokens['space.footer_text_mb'] = '4px';
		$tokens['space.fine_mt']        = '8px';
		$tokens['size.wordmark']        = 22;
		$tokens['size.data_value']      = 13;
		$tokens['size.next_body']       = 13;
		$tokens['size.closing']         = 13;
		$tokens['size.fine']            = 11;
		$tokens['weight.wordmark']      = 800;
		$tokens['weight.emphasis']      = 700;
		$tokens['tracking.wordmark']    = '-.5px';
		$tokens['tracking.next']        = '.5px';
		$tokens['width.card']           = 600;
		$tokens['width.logo_max']       = 200;
		$tokens['shadow.card']          = '0 2px 12px rgba(0,0,0,.07)';
		$tokens['media.max_width']      = 620;
	} else {
		$px   = (int) ( $pack['space.card_pad_x'] ?? 36 );
		$py   = (int) ( $pack['space.card_pad_y'] ?? 32 );
		$mx   = (int) ( $pack['space.mobile_pad_x'] ?? 20 );
		$my   = (int) ( $pack['space.mobile_pad_y'] ?? 24 );
		$h1   = (int) ( $pack['size.h1'] ?? 15 );
		$bd   = (int) ( $pack['size.body'] ?? 14 );
		$sm   = (int) ( $pack['size.small'] ?? 12 );
		$hd   = (int) ( $pack['weight.head'] ?? 600 );
		$mode = (string) ( $pack['header.mode'] ?? '' );

		$tokens['surface.next_steps'] = (string) ( $pack['surface.inset'] ?? '#ffffff' );
		$tokens['ink.meta']           = (string) ( $pack['ink.muted'] ?? '#71717a' );
		$tokens['ink.copyright']      = (string) ( $pack['ink.muted'] ?? '#71717a' );
		$tokens['radius.data']        = (int) ( $pack['radius.inset'] ?? 0 );
		$tokens['radius.mobile_card'] = (int) ( $pack['radius.card'] ?? 0 );
		$tokens['space.outer_pad']    = $py . 'px 16px';
		if ( 'band' === $mode ) {
			$tokens['space.logo_pad'] = $py . 'px ' . $px . 'px';
		} elseif ( 'rule' === $mode ) {
			$tokens['space.logo_pad'] = '8px ' . $px . 'px 16px';
		} else {
			$tokens['space.logo_pad'] = '8px ' . $px . 'px 16px';
		}
		$tokens['space.body_pad']       = '0 ' . $px . 'px ' . $py . 'px';
		$tokens['space.footer_pad']     = '18px ' . $px . 'px';
		$tokens['space.mobile_outer']   = '16px 12px';
		$tokens['space.mobile_logo']    = (int) max( 12, (int) round( $my * 0.75 ) ) . 'px ' . $mx . 'px ' . (int) max( 10, (int) round( $my * 0.55 ) ) . 'px';
		$tokens['space.mobile_footer']  = '14px ' . $mx . 'px';
		$tokens['space.mobile_next']    = '12px 14px';
		$tokens['space.mobile_data']    = '8px 12px';
		$tokens['space.data_pad']       = '9px 16px';
		$tokens['space.next_pad']       = '14px 18px';
		$tokens['space.cta_pad']        = '14px 28px';
		$tokens['space.greet_mb']       = '14px';
		$tokens['space.next_title_mb']  = '8px';
		$tokens['space.footer_text_mb'] = '4px';
		$tokens['space.fine_mt']        = '8px';
		$tokens['size.wordmark']        = $h1;
		$tokens['size.data_value']      = $bd;
		$tokens['size.next_body']       = $bd;
		$tokens['size.closing']         = $bd;
		$tokens['size.fine']            = max( 11, $sm - 1 );
		$tokens['weight.wordmark']      = $hd;
		$tokens['weight.emphasis']      = max( 600, $hd );
		$tokens['tracking.wordmark']    = '0';
		$tokens['tracking.next']        = (string) ( $pack['tracking.label'] ?? '0' );
		$tokens['width.card']           = 600;
		$tokens['width.logo_max']       = 200;
		$tokens['shadow.card']          = 'none';
		$tokens['media.max_width']      = 620;
	}

	$tokens['accent.ink'] = (string) ( $pack['ink.on_accent'] ?? '#ffffff' );
	$paints               = ( ( $pack['header.mode'] ?? '' ) === 'band' )
		|| ( ( $pack['button.fill'] ?? '' ) === 'solid' );
	if ( $paints && mankai_portal_email_accent_is_light( $accent ) ) {
		$tokens['accent.ink'] = (string) ( $pack['accent.on_light'] ?? $tokens['accent.ink'] );
	}

	return $tokens;
}

/**
 * One style token, safe to print as a CSS value inside a double-quoted style
 * attribute or a <style> block.
 *
 * Tokens are colours, lengths, numbers and font stacks. This keeps the
 * characters those are written with and drops everything else, so a stored
 * value can't end the attribute, start another declaration or rule, or open
 * a tag. Single quotes stay: font stacks quote family names ('Segoe UI'), and
 * inside a double-quoted attribute they are plain text, where esc_attr()
 * would turn them into entities in every email. An unclosed quote or
 * parenthesis would swallow the rest of a <style> block, so those are dropped.
 * Every shipped token passes through unchanged.
 *
 * @param mixed $value Token value.
 * @return string
 */
function mankai_portal_email_css_value( $value ) {
	$value = is_scalar( $value ) ? (string) preg_replace( "/[^A-Za-z0-9#%(),.' _-]/", '', (string) $value ) : '';
	if ( 0 !== substr_count( $value, "'" ) % 2 ) {
		$value = str_replace( "'", '', $value );
	}
	if ( ! preg_match( '/^[^()]*(?:\([^()]*\)[^()]*)*$/', $value ) ) {
		$value = str_replace( array( '(', ')' ), '', $value );
	}
	return $value;
}

/*
---------------------------------------------------------------------
 * One-time migration — PALETTE_CONTRACT.md Sect. 7.
 * ------------------------------------------------------------------
 */

/**
 * Old style_pack id => new palette id.
 *
 * @return array<string, string>
 */
function mankai_portal_email_palette_migration_map() {
	return array(
		'card'    => 'classic',
		'letter'  => 'paper',
		'studio'  => 'band',
		'minimal' => 'plain',
	);
}

/**
 * Maps an old style pack id to a palette id.
 *
 * @param string $style_pack_id Old preset id (may be empty or unknown).
 * @return string New palette id. card / missing / unknown => classic.
 */
function mankai_portal_email_palette_migrate_map_id( $style_pack_id ) {
	$id  = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $style_pack_id ) : strtolower( (string) $style_pack_id );
	$map = mankai_portal_email_palette_migration_map();
	return isset( $map[ $id ] ) ? $map[ $id ] : 'classic';
}

/**
 * One-shot, idempotent migration of the stored style_pack value to palette.
 * Idempotent by construction: once the old key is gone, every later call is
 * a cheap no-op (no `style_pack` key => nothing to do).
 *
 * @return bool True when this call actually migrated something.
 */
function mankai_portal_email_palette_maybe_migrate_style_pack() {
	if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) || ! defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ) {
		return false;
	}
	$saved = get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, array() );
	if ( ! is_array( $saved ) || ! array_key_exists( 'style_pack', $saved ) ) {
		return false;
	}

	$saved['palette'] = mankai_portal_email_palette_migrate_map_id( (string) $saved['style_pack'] );
	unset( $saved['style_pack'] );
	update_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, $saved );
	return true;
}

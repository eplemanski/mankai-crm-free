<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email layout builder — the 16 theme tokens, the four built-ins, custom CRUD.
 *
 * [ELB-A] SCHEMA.md "Theme tokens": stored without the `--t-` prefix. Colours
 * are solid hex only — no rgba, no gradients, both drop in Outlook. `headfont`
 * and `bodyfont` are websafe stacks; no remote webfonts, they are blocked in
 * most clients and leak the open.
 *
 * [ELB-P] `bodyfont` is the sixteenth, added beside `headfont`. It lands on
 * `font.body_stack`, which the assembler writes once, on the `<body>` element
 * every client inherits from. An old theme row has no `bodyfont` key, so the
 * sanitiser fills it from `classic` — which is the system sans the house set
 * already used — and a stored theme therefore renders byte-identically to how
 * it rendered before this token existed.
 *
 * The four built-in ids (`classic`, `paper`, `band`, `plain`) are protected:
 * they cannot be overwritten or deleted. Custom themes are capped at 20.
 *
 * Built-in token values are derived from the matching palette in
 * email-customizer/palettes.php, so applying `classic` on top of the classic
 * palette is an identity — which is what keeps the parity gate meaningful.
 */

if ( ! defined( 'MANKAI_PORTAL_OPT_EMAIL_THEMES' ) ) {
	define( 'MANKAI_PORTAL_OPT_EMAIL_THEMES', 'mankai_portal_email_themes' );
}

if ( ! defined( 'MANKAI_PORTAL_EMAIL_THEMES_MAX' ) ) {
	define( 'MANKAI_PORTAL_EMAIL_THEMES_MAX', 20 );
}

/**
 * The 16 token names, in contract order. All are required on every theme.
 *
 * @return string[]
 */
function mankai_portal_email_layout_theme_token_names() {
	return array(
		'page',
		'card',
		'inset',
		'hair',
		'strong',
		'body',
		'muted',
		'accent',
		'onaccent',
		'radius',
		'btnradius',
		'pad',
		'size',
		'head',
		'headfont',
		'bodyfont',
	);
}

/**
 * Per-token kind + bounds. `colour` tokens are solid hex only.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_layout_theme_token_specs() {
	return array(
		'page'      => array( 'kind' => 'colour' ),
		'card'      => array( 'kind' => 'colour' ),
		'inset'     => array( 'kind' => 'colour' ),
		'hair'      => array( 'kind' => 'colour' ),
		'strong'    => array( 'kind' => 'colour' ),
		'body'      => array( 'kind' => 'colour' ),
		'muted'     => array( 'kind' => 'colour' ),
		'accent'    => array( 'kind' => 'colour' ),
		'onaccent'  => array( 'kind' => 'colour' ),
		'radius'    => array(
			'kind' => 'int',
			'min'  => 0,
			'max'  => 40,
		),
		'btnradius' => array(
			'kind' => 'int',
			'min'  => 0,
			'max'  => 40,
		),
		'pad'       => array(
			'kind' => 'int',
			'min'  => 8,
			'max'  => 72,
		),
		'size'      => array(
			'kind' => 'int',
			'min'  => 11,
			'max'  => 20,
		),
		'head'      => array(
			'kind' => 'int',
			'min'  => 12,
			'max'  => 40,
		),
		'headfont'  => array( 'kind' => 'stack' ),
		'bodyfont'  => array( 'kind' => 'stack' ),
	);
}

/**
 * The websafe stacks a theme may choose, for headings and for body. No remote
 * webfonts.
 *
 * @return array<string, string>
 */
function mankai_portal_email_layout_font_stacks() {
	return array(
		'system'    => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,sans-serif",
		'georgia'   => "Georgia,'Times New Roman',serif",
		'times'     => "'Times New Roman',Times,serif",
		'helvetica' => 'Helvetica,Arial,sans-serif',
		'arial'     => 'Arial,Helvetica,sans-serif',
		'verdana'   => 'Verdana,Geneva,sans-serif',
		'tahoma'    => 'Tahoma,Geneva,sans-serif',
		'trebuchet' => "'Trebuchet MS',Tahoma,sans-serif",
		'courier'   => "'Courier New',Courier,monospace",
	);
}

/**
 * Project one resolved palette onto the 16 tokens.
 *
 * @param array<string, mixed> $palette Resolved palette (house set + colour/shape).
 * @param string               $accent  Studio accent hex.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_tokens_from_palette( array $palette, $accent = '#262626' ) {
	return array(
		'page'      => (string) ( $palette['surface.page'] ?? '#ffffff' ),
		'card'      => (string) ( $palette['surface.card'] ?? '#ffffff' ),
		'inset'     => (string) ( $palette['surface.inset'] ?? '#ffffff' ),
		'hair'      => (string) ( $palette['surface.hairline'] ?? '#e5e5e5' ),
		'strong'    => (string) ( $palette['ink.strong'] ?? '#0a0a0a' ),
		'body'      => (string) ( $palette['ink.body'] ?? '#404040' ),
		'muted'     => (string) ( $palette['ink.muted'] ?? '#737373' ),
		'accent'    => (string) $accent,
		'onaccent'  => (string) ( $palette['ink.on_accent'] ?? '#ffffff' ),
		'radius'    => (int) ( $palette['radius.card'] ?? 0 ),
		'btnradius' => (int) ( $palette['radius.button'] ?? 0 ),
		'pad'       => (int) ( $palette['space.card_pad_x'] ?? 40 ),
		'size'      => (int) ( $palette['size.body'] ?? 14 ),
		'head'      => (int) ( $palette['size.h1'] ?? 15 ),
		'headfont'  => (string) ( $palette['font.head_stack'] ?? mankai_portal_email_layout_font_stacks()['system'] ),
		'bodyfont'  => (string) ( $palette['font.body_stack'] ?? mankai_portal_email_layout_font_stacks()['system'] ),
	);
}

/**
 * The four built-in themes. Ids are protected.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_layout_theme_builtins() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}

	$labels = array(
		'classic' => 'Classic',
		'paper'   => 'Paper',
		'band'    => 'Band',
		'plain'   => 'Plain',
	);
	if ( function_exists( '__' ) ) {
		$labels = array(
			'classic' => __( 'Classic', 'mankai-crm' ),
			'paper'   => __( 'Paper', 'mankai-crm' ),
			'band'    => __( 'Band', 'mankai-crm' ),
			'plain'   => __( 'Plain', 'mankai-crm' ),
		);
	}

	/*
	 * [ELB-D] Three of the fifteen cannot come off the palette.
	 *
	 * `accent` is not a palette key at all — it is the studio's own branding
	 * colour, so a bare projection handed every built-in the function's
	 * `#262626` default and the four preset swatches came out nearly
	 * identical. `pad` and `size` map to `space.card_pad_x` and `size.body`,
	 * which live in the SHARED house set (PALETTE_CONTRACT.md Sect. 2, "a
	 * palette cannot move body rhythm"), so all four projected to 40/14.
	 *
	 * The values below are the mock's — mocks/email-layout-builder/index.html,
	 * the PRE object — which is the design authority for this picker. The one
	 * deliberate deviation is classic's `btnradius`: the mock idealises it to
	 * 6, the live palette carries 7 (palettes.php, "Phase 02 parity"), and the
	 * palette wins. `classic` must stay byte-for-byte what a bare projection
	 * produced, because it is both the sanitiser's gap-filler
	 * (mankai_portal_email_layout_classic_tokens()) and the shipped default's
	 * theme — move it and the parity gate moves with it.
	 */
	$signature = array(
		'classic' => array(
			'accent' => '#262626',
			'pad'    => 40,
			'size'   => 14,
		),
		'paper'   => array(
			'accent' => '#171717',
			'pad'    => 44,
			'size'   => 15,
		),
		'band'    => array(
			'accent' => '#1d4ed8',
			'pad'    => 36,
			'size'   => 15,
		),
		'plain'   => array(
			'accent' => '#18181b',
			'pad'    => 28,
			'size'   => 14,
		),
	);

	$out = array();
	foreach ( $labels as $id => $label ) {
		$palette = function_exists( 'mankai_portal_email_palette' ) ? mankai_portal_email_palette( $id ) : array();
		$sig     = $signature[ $id ];

		$tokens         = mankai_portal_email_layout_tokens_from_palette(
			is_array( $palette ) ? $palette : array(),
			$sig['accent']
		);
		$tokens['pad']  = $sig['pad'];
		$tokens['size'] = $sig['size'];

		$out[ $id ] = array(
			'name'     => $label,
			'built_in' => true,
			'tokens'   => mankai_portal_email_layout_sanitize_theme( $tokens ),
		);
	}

	$cache = $out;
	return $out;
}

/**
 * Built-in ids, which can never be overwritten or deleted.
 *
 * @return string[]
 */
function mankai_portal_email_layout_theme_builtin_ids() {
	return array_keys( mankai_portal_email_layout_theme_builtins() );
}

/**
 * Whether an id belongs to a built-in theme.
 *
 * @param string $id Theme id.
 * @return bool
 */
function mankai_portal_email_layout_theme_is_builtin( $id ) {
	$id = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
	return in_array( $id, mankai_portal_email_layout_theme_builtin_ids(), true );
}

/**
 * Sanitise a token map. Every one of the 16 is present on the way out;
 * anything missing or invalid falls back to the `classic` value, and
 * anything not on the list is dropped.
 *
 * @param mixed $tokens Raw tokens.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_sanitize_theme( $tokens ) {
	$tokens = is_array( $tokens ) ? $tokens : array();
	$specs  = mankai_portal_email_layout_theme_token_specs();
	$stacks = array_values( mankai_portal_email_layout_font_stacks() );
	$out    = array();

	foreach ( $specs as $name => $spec ) {
		$raw  = array_key_exists( $name, $tokens ) ? $tokens[ $name ] : null;
		$kind = (string) $spec['kind'];

		if ( 'colour' === $kind ) {
			$hex = is_scalar( $raw ) ? mankai_portal_email_layout_sanitize_hex( (string) $raw ) : null;
			if ( null !== $hex ) {
				$out[ $name ] = $hex;
			}
			continue;
		}

		if ( 'int' === $kind ) {
			if ( is_scalar( $raw ) && is_numeric( (string) $raw ) ) {
				$n = (int) $raw;
				if ( $n >= (int) $spec['min'] && $n <= (int) $spec['max'] ) {
					$out[ $name ] = $n;
				}
			}
			continue;
		}

		// stack
		$stack = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( '' !== $stack && in_array( $stack, $stacks, true ) ) {
			$out[ $name ] = $stack;
		}
	}

	// Fill the gaps from classic so a theme is always complete.
	$fallback = mankai_portal_email_layout_classic_tokens();
	foreach ( mankai_portal_email_layout_theme_token_names() as $name ) {
		if ( ! array_key_exists( $name, $out ) ) {
			$out[ $name ] = $fallback[ $name ];
		}
	}

	// Contract order.
	$ordered = array();
	foreach ( mankai_portal_email_layout_theme_token_names() as $name ) {
		$ordered[ $name ] = $out[ $name ];
	}
	return $ordered;
}

/**
 * The classic token values, without recursing through the sanitiser.
 *
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_classic_tokens() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$palette = function_exists( 'mankai_portal_email_palette' ) ? mankai_portal_email_palette( 'classic' ) : array();
	$cache   = mankai_portal_email_layout_tokens_from_palette( is_array( $palette ) ? $palette : array() );
	return $cache;
}

/**
 * The custom theme store, raw.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_layout_theme_custom_store() {
	if ( ! function_exists( 'get_option' ) ) {
		return array();
	}
	$raw = get_option( MANKAI_PORTAL_OPT_EMAIL_THEMES, array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Built-in + custom themes, keyed by id. Built-ins always win their id.
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_email_layout_themes() {
	$built_in = mankai_portal_email_layout_theme_builtins();
	$custom   = array();
	$count    = 0;

	foreach ( mankai_portal_email_layout_theme_custom_store() as $id => $entry ) {
		$id = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
		if ( '' === $id || isset( $built_in[ $id ] ) || ! is_array( $entry ) ) {
			continue;
		}
		if ( $count >= MANKAI_PORTAL_EMAIL_THEMES_MAX ) {
			break;
		}
		$name = isset( $entry['name'] ) && is_scalar( $entry['name'] ) ? (string) $entry['name'] : $id;
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			$name = $id;
		}
		$custom[ $id ] = array(
			'name'     => $name,
			'built_in' => false,
			'tokens'   => mankai_portal_email_layout_sanitize_theme( $entry['tokens'] ?? null ),
		);
		++$count;
	}

	return array_merge( $built_in, $custom );
}

/**
 * Overlay a layout theme on the assembler's resolved style tokens.
 *
 * [ELB-D] This is where a stored theme becomes a real email. It runs in the
 * assembler ABOVE both the card shell and the body region, so the whole
 * document honours it: the logo cell, the card, the footer
 * and the body. A themed body inside an unthemed card is worse than not
 * theming at all.
 *
 * Resolution order, and it is the whole contract:
 *
 *   shipped defaults -> the active palette -> THIS -> per-block props
 *
 * Only called when the studio has a stored layout (see
 * mankai_portal_email_layout_is_stored()); with no stored layout the assembler's
 * palette-resolved tokens are used untouched, which is what keeps the default
 * layout byte-identical to the baseline.
 *
 * TWO RULES, and both exist so that overlaying a theme which matches the
 * active palette is a byte-for-byte no-op:
 *
 *  1. The 15 tokens the theme owns are written unconditionally. They ARE the
 *     theme.
 *  2. Everything derived from them — the footer greys, the next-steps fill,
 *     the secondary radii, the three paddings, the secondary body sizes —
 *     moves only when the token it derives from actually moved. `classic` is a
 *     hand-tuned card whose footer grey is NOT its muted ink (#525252 against
 *     #737373) and whose inset radius is NOT its card radius (6 against 10);
 *     rederiving those from an untouched theme would repaint a card nobody
 *     asked to change, and the parity gate would catch it.
 *
 * @param array<string, mixed> $tokens Resolved style tokens.
 * @param mixed                $theme  Layout theme tokens.
 * @return array<string, mixed>
 */
function mankai_portal_email_layout_overlay_style_tokens( array $tokens, $theme ) {
	$t = mankai_portal_email_layout_sanitize_theme( $theme );

	// What the palette layer resolved, before the theme lands on it. Every
	// derived rule below compares against these.
	$was_inset  = (string) ( $tokens['surface.inset'] ?? '' );
	$was_muted  = (string) ( $tokens['ink.muted'] ?? '' );
	$was_radius = (int) ( $tokens['radius.card'] ?? 0 );
	$was_size   = (int) ( $tokens['size.body'] ?? 0 );

	/* 1 — the 16 the theme owns. */
	$tokens['surface.page']     = $t['page'];
	$tokens['surface.card']     = $t['card'];
	$tokens['surface.inset']    = $t['inset'];
	$tokens['surface.hairline'] = $t['hair'];
	$tokens['ink.strong']       = $t['strong'];
	$tokens['ink.body']         = $t['body'];
	$tokens['ink.muted']        = $t['muted'];
	$tokens['ink.on_accent']    = $t['onaccent'];
	$tokens['accent']           = $t['accent'];
	$tokens['radius.card']      = (int) $t['radius'];
	$tokens['radius.button']    = (int) $t['btnradius'];
	$tokens['space.card_pad_x'] = (int) $t['pad'];
	$tokens['size.body']        = (int) $t['size'];
	$tokens['size.h1']          = (int) $t['head'];
	$tokens['font.head_stack']  = $t['headfont'];
	$tokens['font.body_stack']  = $t['bodyfont'];

	/*
	 * 2a — ink on the accent. This reproduces the palette layer's own rule
	 * (mankai_portal_email_style_tokens()) rather than inventing a second one:
	 * when the chrome actually paints the accent — a band header, a solid
	 * button — and the accent is light, white on it is unreadable, so the
	 * palette's dark-on-light ink wins. The theme panel offers "Text on
	 * accent" and it is honoured everywhere else.
	 */
	$paints               = ( 'band' === (string) ( $tokens['header.mode'] ?? '' ) )
		|| ( 'solid' === (string) ( $tokens['button.fill'] ?? '' ) );
	$tokens['accent.ink'] = $t['onaccent'];
	if ( $paints
		&& function_exists( 'mankai_portal_email_accent_is_light' )
		&& mankai_portal_email_accent_is_light( $t['accent'] )
		&& mankai_portal_email_accent_is_light( $t['onaccent'] ) ) {
		$tokens['accent.ink'] = (string) ( $tokens['accent.on_light'] ?? $t['strong'] );
	}

	/* 2b — footer greys and the next-steps fill. */
	if ( $t['muted'] !== $was_muted ) {
		$tokens['ink.meta']      = $t['muted'];
		$tokens['ink.copyright'] = $t['muted'];
	}
	if ( $t['inset'] !== $was_inset ) {
		$tokens['surface.next_steps'] = $t['inset'];
	}

	/* 2c — the secondary radii: inset panel, data rows, hero, mobile card. */
	foreach ( array( 'radius.inset', 'radius.data', 'radius.hero', 'radius.mobile_card' ) as $key ) {
		$tokens[ $key ] = mankai_portal_email_layout_scale_radius(
			isset( $tokens[ $key ] ) ? (int) $tokens[ $key ] : $was_radius,
			$was_radius,
			(int) $t['radius']
		);
	}

	/* 2d — the three paddings that carry the card's horizontal rhythm. */
	foreach ( array( 'space.body_pad', 'space.logo_pad', 'space.footer_pad' ) as $key ) {
		if ( empty( $tokens[ $key ] ) || ! is_scalar( $tokens[ $key ] ) ) {
			continue;
		}
		$tokens[ $key ] = mankai_portal_email_layout_swap_pad_x( (string) $tokens[ $key ], (int) $t['pad'] );
	}

	/* 2e — the secondary body sizes keep their offset from the body size. */
	$shift = (int) $t['size'] - $was_size;
	if ( 0 !== $shift ) {
		foreach ( array( 'size.data_value', 'size.next_body', 'size.closing' ) as $key ) {
			if ( isset( $tokens[ $key ] ) && is_numeric( (string) $tokens[ $key ] ) ) {
				$tokens[ $key ] = (int) max( 10, (int) $tokens[ $key ] + $shift );
			}
		}
	}

	return $tokens;
}

/**
 * Move one secondary radius with the card radius, without flattening a palette
 * that deliberately keeps them apart.
 *
 * `classic` pairs a 10px card with a 6px inset and an 8px data row; `paper`
 * ties everything to 0 except a 2px hero. So: a radius the palette tied to the
 * card follows the card; one the palette kept smaller stays the smaller of the
 * two; and with no card radius to scale from, nothing moves. Handing a theme
 * its own palette's radius is therefore an identity.
 *
 * @param int $old_value Current value.
 * @param int $old_card  Card radius before the theme.
 * @param int $new_card  Card radius the theme asks for.
 * @return int
 */
function mankai_portal_email_layout_scale_radius( $old_value, $old_card, $new_card ) {
	$old_value = (int) $old_value;
	$old_card  = (int) $old_card;
	$new_card  = (int) $new_card;

	if ( $old_value === $old_card ) {
		return (int) max( 0, $new_card );
	}
	if ( $old_card <= 0 ) {
		return (int) max( 0, $old_value );
	}
	return (int) max( 0, min( $new_card, $old_value ) );
}

/**
 * Replace the horizontal component of a CSS padding shorthand.
 *
 * Every padding the card builds — `0 40px 32px`, `28px 40px 20px`,
 * `18px 40px` — encodes `space.card_pad_x` at index 1, in both the two-value
 * (`v h`) and three-value (`t h b`) forms. Swapping that one component moves
 * the logo cell, the body and the footer together while leaving each one's
 * own vertical rhythm exactly where the palette put it. Anything that is not
 * one of those two shapes is returned untouched.
 *
 * @param string $value CSS padding shorthand.
 * @param int    $pad   New horizontal padding, in px.
 * @return string
 */
function mankai_portal_email_layout_swap_pad_x( $value, $pad ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return $value;
	}
	$parts = preg_split( '/\s+/', $value );
	if ( ! is_array( $parts ) || ( 2 !== count( $parts ) && 3 !== count( $parts ) ) ) {
		return $value;
	}
	$parts[1] = ( (int) $pad ) . 'px';
	return implode( ' ', $parts );
}

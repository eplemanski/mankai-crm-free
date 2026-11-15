<?php
/**
 * Design tokens, theme inherit: emits the inheritable semantic tokens as
 * `var(--wp--preset--…, <kit value>)` so the active theme's own presets win in the
 * browser, and a theme without a matching preset keeps the kit value. Derived
 * tokens stay on the kit: PHP cannot compute them from a colour it cannot see.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Semantic tokens that may inherit a WordPress preset, and the candidate slugs
 * in preference order.
 *
 * Only these keys are wrapped. Everything else stays on the website kit:
 * derived contrast pairs (`best_on` / `mix`), photography scrims, status
 * colours, the type scale, radii, shadows, motion, and layout.
 *
 * Candidate slugs that the companion theme maps back to `--mk-*` (background,
 * text, primary, accent, …) are dropped after inspection so the chain cannot
 * cycle. Core default slugs (vivid-red, font-size small, spacing 40, …) are
 * used only when they appear on the *theme* origin.
 *
 * @return array<string,array<string,array<int,string>>>
 */
function mankai_website_design_theme_inherit_candidates() {
	return array(
		'--mk-surface-base'    => array( 'color' => array( 'base', 'background' ) ),
		'--mk-on-base'         => array( 'color' => array( 'contrast', 'text' ) ),
		'--mk-surface-raised'  => array( 'color' => array( 'base-2', 'tertiary', 'surface' ) ),
		'--mk-surface-inverse' => array( 'color' => array( 'contrast', 'primary', 'ink' ) ),
		'--mk-on-inverse'      => array( 'color' => array( 'base', 'background' ) ),
		'--mk-surface-accent'  => array( 'color' => array( 'accent', 'accent-1', 'primary' ) ),
		'--mk-muted'           => array( 'color' => array( 'contrast-2', 'accent-4', 'muted' ) ),
		'--mk-font-body'       => array( 'font-family' => array( 'body' ) ),
		'--mk-font-heading'    => array( 'font-family' => array( 'heading', 'body' ) ),
		'--mk-space-xs'        => array( 'spacing' => array( 'xs', '20' ) ),
		'--mk-space-sm'        => array( 'spacing' => array( 'sm', '30' ) ),
		'--mk-space-md'        => array( 'spacing' => array( 'md', '40' ) ),
		'--mk-space-lg'        => array( 'spacing' => array( 'lg', '50' ) ),
		'--mk-space-xl'        => array( 'spacing' => array( 'xl', '60' ) ),
		'--mk-space-2xl'       => array( 'spacing' => array( '2xl', '70' ) ),
		'--mk-space-3xl'       => array( 'spacing' => array( '3xl', '80' ) ),
		'--mk-space-4xl'       => array( 'spacing' => array( '4xl' ) ),
		'--mk-space-section'   => array( 'spacing' => array( 'section', '80' ) ),
	);
}

/**
 * Whether a preset CSS value points back at a website token (circular).
 *
 * @param string $value Declared value.
 * @return bool
 */
function mankai_website_design_preset_value_is_circular( $value ) {
	return is_string( $value ) && false !== strpos( $value, '--mk-' );
}

/**
 * Whether a slug is a WordPress *core default* preset.
 *
 * Inheriting these on a theme that did not define them would pull in
 * vivid-red / 13px small / spacing-40 and break "no presets = today".
 *
 * @param string $group color|font-family|font-size|spacing.
 * @param string $slug  Preset slug.
 * @return bool
 */
function mankai_website_design_slug_is_core_default( $group, $slug ) {
	$slug = (string) $slug;
	if ( 'color' === $group ) {
		return in_array(
			$slug,
			array(
				'black',
				'white',
				'cyan-bluish-gray',
				'pale-pink',
				'vivid-red',
				'luminous-vivid-orange',
				'luminous-vivid-amber',
				'light-green-cyan',
				'vivid-green-cyan',
				'pale-cyan-blue',
				'vivid-cyan-blue',
				'vivid-purple',
			),
			true
		);
	}
	if ( 'font-size' === $group ) {
		return in_array( $slug, array( 'small', 'medium', 'large', 'x-large', 'xx-large' ), true );
	}
	if ( 'spacing' === $group ) {
		return (bool) preg_match( '/^\d+$/', $slug );
	}
	return false;
}

/**
 * Slugs that are safe to emit without inspecting the theme.
 *
 * These are never core defaults and are never defined by the companion
 * theme (whose slugs — background, text, primary, accent — cycle).
 *
 * @return array<string,array<int,string>>
 */
function mankai_website_design_theme_inherit_safe_slugs() {
	return array(
		'color'       => array( 'base', 'base-2', 'contrast', 'contrast-2', 'contrast-3', 'accent-1', 'accent-2', 'accent-3', 'accent-4', 'accent-5', 'accent-6', 'secondary', 'tertiary' ),
		'font-family' => array( 'body', 'heading' ),
		'spacing'     => array( 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', 'section' ),
	);
}

/**
 * Rows that look like a theme.json preset list.
 *
 * @param mixed $raw Settings fragment.
 * @return array<int,array<string,mixed>>
 */
function mankai_website_design_collect_preset_rows( $raw ) {
	if ( ! is_array( $raw ) || ! $raw ) {
		return array();
	}
	if ( isset( $raw['theme'] ) && is_array( $raw['theme'] ) ) {
		return $raw['theme'];
	}
	$first = reset( $raw );
	if ( is_array( $first ) && ( isset( $first['slug'] ) || isset( $first['color'] ) || isset( $first['fontFamily'] ) || isset( $first['size'] ) ) ) {
		$out = array();
		foreach ( $raw as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}
	return array();
}

/**
 * Theme-origin presets for one group, slug => declared value.
 *
 * Core / user origins are ignored so a theme with no palette cannot
 * inherit WordPress's default vivid-red set.
 *
 * @param string $group color|font-family|spacing.
 * @return array<string,string>
 */
function mankai_website_design_theme_origin_presets( $group ) {
	$group = (string) $group;
	$rows  = array();

	$theme_paths = array(
		'color'       => array( 'color', 'palette' ),
		'font-family' => array( 'typography', 'fontFamilies' ),
		'spacing'     => array( 'spacing', 'spacingSizes' ),
	);
	$path        = isset( $theme_paths[ $group ] ) ? $theme_paths[ $group ] : array();

	if ( $path && class_exists( 'WP_Theme_JSON_Resolver' ) ) {
		$theme = WP_Theme_JSON_Resolver::get_theme_data();
		if ( is_object( $theme ) && method_exists( $theme, 'get_settings' ) ) {
			$settings = $theme->get_settings();
			$cursor   = $settings;
			foreach ( $path as $key ) {
				if ( ! is_array( $cursor ) || ! isset( $cursor[ $key ] ) ) {
					$cursor = null;
					break;
				}
				$cursor = $cursor[ $key ];
			}
			if ( is_array( $cursor ) ) {
				$rows = mankai_website_design_collect_preset_rows( $cursor );
			}
		}
	}

	if ( ! $rows && $path && function_exists( 'wp_get_global_settings' ) ) {
		$fragment = wp_get_global_settings( $path );
		$rows     = mankai_website_design_collect_preset_rows( $fragment );
	}

	$out = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) || empty( $row['slug'] ) ) {
			continue;
		}
		$slug = (string) $row['slug'];
		if ( 'color' === $group && isset( $row['color'] ) ) {
			$out[ $slug ] = (string) $row['color'];
		} elseif ( 'font-family' === $group && isset( $row['fontFamily'] ) ) {
			$out[ $slug ] = (string) $row['fontFamily'];
		} elseif ( 'spacing' === $group && isset( $row['size'] ) ) {
			$out[ $slug ] = (string) $row['size'];
		}
	}

	if ( function_exists( 'apply_filters' ) ) {
		$filtered = apply_filters( 'mankai_website_design_theme_origin_presets', $out, $group );
		if ( is_array( $filtered ) ) {
			$out = $filtered;
		}
	}

	return $out;
}

/**
 * Extra font-family slugs assigned on the theme's styles (body / heading).
 *
 * TT5 names families `manrope` / `literata` rather than `body` / `heading`.
 *
 * @return array{body:string,heading:string}
 */
function mankai_website_design_theme_style_font_slugs() {
	$out = array(
		'body'    => '',
		'heading' => '',
	);
	if ( ! function_exists( 'wp_get_global_styles' ) ) {
		return $out;
	}
	$styles = wp_get_global_styles();
	if ( ! is_array( $styles ) ) {
		return $out;
	}
	if ( ! empty( $styles['typography']['fontFamily'] ) ) {
		$out['body'] = mankai_website_design_preset_slug_from_ref( (string) $styles['typography']['fontFamily'], 'font-family' );
	}
	if ( ! empty( $styles['elements']['heading']['typography']['fontFamily'] ) ) {
		$out['heading'] = mankai_website_design_preset_slug_from_ref( (string) $styles['elements']['heading']['typography']['fontFamily'], 'font-family' );
	}
	return $out;
}

/**
 * Extract a preset slug from a theme.json / global-styles reference.
 *
 * @param string $ref   `var:preset|font-family|manrope` or `var(--wp--preset--font-family--manrope)`.
 * @param string $group Preset group.
 * @return string
 */
function mankai_website_design_preset_slug_from_ref( $ref, $group ) {
	$ref   = trim( (string) $ref );
	$group = (string) $group;
	if ( preg_match( '/^var:preset\|' . preg_quote( $group, '/' ) . '\|(.+)$/', $ref, $m ) ) {
		return (string) $m[1];
	}
	$prefix = '--wp--preset--' . $group . '--';
	if ( preg_match( '/var\(\s*' . preg_quote( $prefix, '/' ) . '([a-z0-9-]+)/i', $ref, $m ) ) {
		return (string) $m[1];
	}
	return '';
}

/**
 * Whether this process can inspect the active theme's presets.
 *
 * @return bool
 */
function mankai_website_design_can_inspect_theme_presets() {
	return class_exists( 'WP_Theme_JSON_Resolver' ) || function_exists( 'wp_get_global_settings' );
}

/**
 * Whether a candidate slug may appear in an emitted `var(--wp--preset--…)` chain.
 *
 * @param string               $group       color|font-family|spacing.
 * @param string               $slug        Candidate slug.
 * @param array<string,string> $presets     Theme-origin slug => value.
 * @param bool                 $can_inspect Whether theme data was available.
 * @return bool
 */
function mankai_website_design_theme_slug_usable( $group, $slug, $presets, $can_inspect ) {
	$group   = (string) $group;
	$slug    = (string) $slug;
	$presets = is_array( $presets ) ? $presets : array();

	if ( $can_inspect ) {
		if ( isset( $presets[ $slug ] ) ) {
			return ! mankai_website_design_preset_value_is_circular( $presets[ $slug ] );
		}
		if ( mankai_website_design_slug_is_core_default( $group, $slug ) ) {
			return false;
		}
		return true;
	}

	$safe = mankai_website_design_theme_inherit_safe_slugs();
	return isset( $safe[ $group ] ) && in_array( $slug, $safe[ $group ], true );
}

/**
 * CSS custom-property name for a WordPress preset.
 *
 * @param string $group color|font-family|font-size|spacing.
 * @param string $slug  Preset slug.
 * @return string
 */
function mankai_website_design_wp_preset_var( $group, $slug ) {
	$group = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $group ) );
	$slug  = (string) $slug;
	if ( function_exists( '_wp_to_kebab_case' ) ) {
		$slug = _wp_to_kebab_case( $slug );
	} else {
		$slug = strtolower( $slug );
		$slug = (string) preg_replace( '/([0-9])([a-z])/', '$1-$2', $slug );
		$slug = (string) preg_replace( '/[^a-z0-9-]/', '', $slug );
	}
	if ( '' === $group || '' === $slug ) {
		return '';
	}
	return '--wp--preset--' . $group . '--' . $slug;
}

/**
 * Nested `var(--preset, …)` chain ending at a kit fallback.
 *
 * @param array<int,string> $preset_vars Custom-property names.
 * @param string            $fallback    Kit value.
 * @return string
 */
function mankai_website_design_css_var_chain( $preset_vars, $fallback ) {
	$out = mankai_website_design_css_value( $fallback );
	foreach ( array_reverse( (array) $preset_vars ) as $var_name ) {
		$clean = mankai_website_design_css_value( $var_name );
		if ( '' === $clean ) {
			continue;
		}
		$out = 'var(' . $clean . ', ' . $out . ')';
	}
	return $out;
}

/**
 * User-override token keys on a kit (the `overrides` bucket only).
 *
 * Palette / type / button / edge tokens are kit values, not owner overrides.
 *
 * @param array<string,mixed> $kit Expanded kit.
 * @return array<string,true>
 */
function mankai_website_design_kit_user_override_keys( $kit ) {
	$kit = is_array( $kit ) ? $kit : array();
	$raw = ( isset( $kit['overrides'] ) && is_array( $kit['overrides'] ) ) ? $kit['overrides'] : array();
	$out = array();
	foreach ( $raw as $key => $value ) {
		if ( ! is_string( $key ) || ! is_scalar( $value ) ) {
			continue;
		}
		if ( 0 !== strpos( $key, '--mk-' ) ) {
			$key = '--mk-' . ltrim( $key, '-' );
		}
		$out[ $key ] = true;
	}
	return $out;
}

/**
 * First usable hex from a list of theme colour slugs.
 *
 * @param array<int,string>    $slugs   Candidate slugs.
 * @param array<string,string> $presets Theme colour presets.
 * @return string Empty when none are a hex.
 */
function mankai_website_design_theme_hex_from_slugs( $slugs, $presets ) {
	$presets = is_array( $presets ) ? $presets : array();
	foreach ( (array) $slugs as $slug ) {
		if ( empty( $presets[ $slug ] ) ) {
			continue;
		}
		$value = trim( (string) $presets[ $slug ] );
		if ( mankai_website_design_preset_value_is_circular( $value ) ) {
			continue;
		}
		if ( null !== mankai_website_design_hex_rgb( $value ) ) {
			return $value;
		}
	}
	return '';
}

/**
 * Wrap one semantic value in a theme-preset fallback chain, if inheritable.
 *
 * @param string             $token     Semantic key.
 * @param string             $kit_value Resolved kit value.
 * @param array<string,true> $overrides User-override keys.
 * @return string
 */
function mankai_website_design_inherit_wrap_value( $token, $kit_value, $overrides ) {
	$token = (string) $token;
	if ( isset( $overrides[ $token ] ) ) {
		return (string) $kit_value;
	}
	$map = mankai_website_design_theme_inherit_candidates();
	if ( ! isset( $map[ $token ] ) ) {
		return (string) $kit_value;
	}

	$vars = array();

	foreach ( $map[ $token ] as $group => $slugs ) {
		$presets     = mankai_website_design_theme_origin_presets( $group );
		$can_inspect = mankai_website_design_can_inspect_theme_presets() || ! empty( $presets );
		if ( 'font-family' === $group && $can_inspect ) {
			$style = mankai_website_design_theme_style_font_slugs();
			$extra = array();
			if ( '--mk-font-body' === $token && '' !== $style['body'] ) {
				$extra[] = $style['body'];
			}
			if ( '--mk-font-heading' === $token && '' !== $style['heading'] ) {
				$extra[] = $style['heading'];
			} elseif ( '--mk-font-heading' === $token && '' !== $style['body'] ) {
				$extra[] = $style['body'];
			}
			$slugs = array_values( array_unique( array_merge( $extra, $slugs ) ) );
		}
		foreach ( $slugs as $slug ) {
			if ( ! mankai_website_design_theme_slug_usable( $group, (string) $slug, $presets, $can_inspect ) ) {
				continue;
			}
			$var = mankai_website_design_wp_preset_var( $group, (string) $slug );
			if ( '' !== $var ) {
				$vars[] = $var;
			}
		}
		break;
	}

	return mankai_website_design_css_var_chain( $vars, (string) $kit_value );
}

/**
 * Recompute --mk-on-accent from a visible theme accent hex.
 *
 * `best_on()` needs a colour PHP can see. When the theme accent is a hex we
 * pick ink here; when it is `color-mix()` / `var()` we keep the kit value.
 *
 * @param array<string,string> $semantics Resolved semantics.
 * @return array<string,string>
 */
function mankai_website_design_inherit_recompute_on_accent( $semantics ) {
	$semantics = is_array( $semantics ) ? $semantics : array();
	$presets   = mankai_website_design_theme_origin_presets( 'color' );
	$accent    = mankai_website_design_theme_hex_from_slugs( array( 'accent', 'accent-1', 'primary' ), $presets );
	if ( '' === $accent ) {
		return $semantics;
	}
	$base = mankai_website_design_theme_hex_from_slugs( array( 'base', 'background' ), $presets );
	$text = mankai_website_design_theme_hex_from_slugs( array( 'contrast', 'text' ), $presets );
	if ( '' === $base && isset( $semantics['--mk-surface-base'] ) && null !== mankai_website_design_hex_rgb( $semantics['--mk-surface-base'] ) ) {
		$base = $semantics['--mk-surface-base'];
	}
	if ( '' === $text && isset( $semantics['--mk-on-base'] ) && null !== mankai_website_design_hex_rgb( $semantics['--mk-on-base'] ) ) {
		$text = $semantics['--mk-on-base'];
	}
	$candidates                  = array_values(
		array_filter(
			array( $text, $base, '#FFFFFF', '#111111', '#1A1A1A', '#FDFCFA' )
		)
	);
	$semantics['--mk-on-accent'] = mankai_website_design_best_on( $accent, $candidates );
	return $semantics;
}

/**
 * Whether theme inherit is on for this emission.
 *
 * @return bool
 */
function mankai_website_design_token_inherit_enabled() {
	if ( function_exists( 'mankai_website_design_inherit_theme_enabled' ) ) {
		return (bool) mankai_website_design_inherit_theme_enabled();
	}
	if ( function_exists( 'get_option' ) ) {
		return ( 0 !== (int) get_option( 'mankai_canvas_design_inherit_theme', 1 ) );
	}
	return true;
}

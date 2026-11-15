<?php
/**
 * Appearance option (colors, fonts, motion) and the public tokens and fonts it feeds.
 *
 * The `mankai_canvas_appearance` option seeds the design kit when none is stored. The
 * kit is published to the front end as CSS custom properties on wp_head, scoped to
 * `.mk-scope` so it never paints the host theme's own page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Atelier design tokens: the defaults when no appearance is stored.
 *
 * @return array{colors:array<string,string>,fonts:array<string,string>,motion:int}
 */
function mankai_website_appearance_defaults() {
	return array(
		'colors' => array(
			'background' => '#FDFCFA',
			'surface'    => '#F8F5F0',
			'primary'    => '#1A1A1A',
			'text'       => '#1A1A1A',
			'muted'      => '#7A7A7A',
			'accent'     => '#C9A96E',
		),
		'fonts'  => array(
			'heading' => 'Montserrat',
			'body'    => 'Montserrat',
		),
		'motion' => 1,
	);
}

/**
 * Allow-listed font families.
 *
 * @return array<int,string>
 */
function mankai_website_allowed_font_families() {
	return array(
		'Montserrat',
		'Inter',
		'Manrope',
		'Jost',
		'Source Sans 3',
		'Nunito Sans',
		'Playfair Display',
		'Cormorant Garamond',
		'Fraunces',
		'Oswald',
		'Syne',
		'DM Serif Display',
		'DM Sans',
		'Great Vibes',
	);
}

/**
 * Normalize a hex color to #RRGGBB or the fallback.
 *
 * @param mixed  $raw      Candidate.
 * @param string $fallback Valid hex.
 * @return string
 */
function mankai_website_sanitize_appearance_hex( $raw, $fallback ) {
	$raw = trim( (string) $raw );
	if ( function_exists( 'sanitize_hex_color' ) ) {
		$hex = sanitize_hex_color( $raw );
		if ( is_string( $hex ) && '' !== $hex ) {
			$raw = $hex;
		}
	}
	if ( preg_match( '/^#([0-9a-fA-F]{3})$/', $raw, $m ) ) {
		$raw = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	}
	if ( preg_match( '/^#([0-9a-fA-F]{6})$/', $raw ) ) {
		return '#' . strtoupper( substr( $raw, 1 ) );
	}
	return $fallback;
}

/**
 * Allow-listed family or fallback.
 *
 * @param mixed  $raw      Candidate.
 * @param string $fallback Allow-listed family.
 * @return string
 */
function mankai_website_sanitize_appearance_font( $raw, $fallback ) {
	$raw   = trim( (string) $raw );
	$allow = mankai_website_allowed_font_families();
	foreach ( $allow as $family ) {
		if ( 0 === strcasecmp( $family, $raw ) ) {
			return $family;
		}
	}
	return $fallback;
}

/**
 * Sanitize a full or partial appearance array against defaults.
 *
 * @param mixed $raw Raw option or partial.
 * @return array{colors:array<string,string>,fonts:array<string,string>,motion:int}
 */
function mankai_website_sanitize_appearance( $raw ) {
	$defaults = mankai_website_appearance_defaults();
	$raw      = is_array( $raw ) ? $raw : array();
	$colors   = ( isset( $raw['colors'] ) && is_array( $raw['colors'] ) ) ? $raw['colors'] : array();
	$fonts    = ( isset( $raw['fonts'] ) && is_array( $raw['fonts'] ) ) ? $raw['fonts'] : array();

	$out = array(
		'colors' => array(),
		'fonts'  => array(),
		'motion' => array_key_exists( 'motion', $raw ) ? ( (int) $raw['motion'] ? 1 : 0 ) : ( (int) $defaults['motion'] ? 1 : 0 ),
	);

	foreach ( $defaults['colors'] as $key => $fallback ) {
		$out['colors'][ $key ] = mankai_website_sanitize_appearance_hex( $colors[ $key ] ?? $fallback, $fallback );
	}
	foreach ( $defaults['fonts'] as $key => $fallback ) {
		$out['fonts'][ $key ] = mankai_website_sanitize_appearance_font( $fonts[ $key ] ?? $fallback, $fallback );
	}

	return $out;
}

/**
 * Stored appearance merged with atelier defaults.
 *
 * @return array{colors:array<string,string>,fonts:array<string,string>,motion:int}
 */
function mankai_website_get_appearance() {
	$stored = function_exists( 'get_option' ) ? get_option( 'mankai_canvas_appearance', array() ) : array();
	return mankai_website_sanitize_appearance( $stored );
}


/**
 * Quote a font family for a CSS custom property.
 *
 * @param string $family Allow-listed family.
 * @return string
 */
function mankai_website_css_font_family_value( $family ) {
	$family = trim( (string) $family );
	if ( '' === $family ) {
		return 'inherit';
	}
	if ( false !== strpos( $family, ' ' ) ) {
		return "'" . $family . "'";
	}
	return $family;
}

/**
 * Every bundled appearance font family the plugin knows, whether or not its files are installed.
 *
 * Each entry has a matching assets/fonts/<slug>/ WOFF2 bundle and
 * assets/css/foundation/fonts-<slug>.css, built from the official Google
 * Fonts files (latin + latin-ext). A build may leave a family's folder out (the WordPress.org
 * submission zip does); mankai_website_appearance_font_slugs() is the part that is installed.
 *
 * @return array<string,string> Display name => slug.
 */
function mankai_website_appearance_font_catalog() {
	return array(
		'Montserrat'         => 'montserrat',
		'Manrope'            => 'manrope',
		'Jost'               => 'jost',
		'Source Sans 3'      => 'source-sans-3',
		'Cormorant Garamond' => 'cormorant-garamond',
		'Fraunces'           => 'fraunces',
		'Oswald'             => 'oswald',
		'Syne'               => 'syne',
		'DM Sans'            => 'dm-sans',
		'Great Vibes'        => 'great-vibes',
	);
}

/**
 * Self-hosted stylesheet slug for each appearance font family that is installed.
 *
 * No fonts.googleapis.com request is made at runtime. A family with no local bundle, or whose files are
 * not in this build, is left out: it is neither offered nor loaded, and there is no remote fallback (WP.org:
 * no offloading plugin-owned assets to a remote host). The studio's saved choice of such a family is not
 * touched: mankai_website_appearance_font_to_draw() draws Montserrat while the files are absent, and the
 * choice is drawn again by itself when they are back.
 *
 * @return array<string,string> Display name => slug.
 */
function mankai_website_appearance_font_slugs() {
	return mankai_portal_installed_font_slugs( mankai_website_appearance_font_catalog() );
}

/**
 * The family to draw for a saved appearance font: the choice, or Montserrat while its files are absent.
 *
 * @param string $family Saved family name.
 * @return string
 */
function mankai_website_appearance_font_to_draw( $family ) {
	return mankai_portal_font_family_to_draw( $family, mankai_website_appearance_font_catalog() );
}

/**
 * Families that must load: heading, body, and the wordmark script (a saved family whose files are absent
 * is replaced by Montserrat here, see mankai_website_appearance_font_to_draw()).
 *
 * @return array<int,string>
 */
function mankai_website_appearance_font_families() {
	$appearance = function_exists( 'mankai_website_get_appearance' ) ? mankai_website_get_appearance() : mankai_website_appearance_defaults();
	$fonts      = isset( $appearance['fonts'] ) && is_array( $appearance['fonts'] ) ? $appearance['fonts'] : array();

	// The live pairing lives on the design kit. Appearance is only a seed.
	if ( function_exists( 'get_option' ) && function_exists( 'mankai_website_design_typography' ) ) {
		$stored = get_option( 'mankai_canvas_design_kit', null );
		if ( is_array( $stored ) && ! empty( $stored['typography'] ) ) {
			$pairing = mankai_website_design_typography( (string) $stored['typography'] );
			if ( is_array( $pairing ) ) {
				$fonts['heading'] = isset( $pairing['heading'] ) ? (string) $pairing['heading'] : ( $fonts['heading'] ?? '' );
				$fonts['body']    = isset( $pairing['body'] ) ? (string) $pairing['body'] : ( $fonts['body'] ?? '' );
			}
		}
	}

	$out = array();
	foreach ( array( $fonts['heading'] ?? '', $fonts['body'] ?? '', 'Great Vibes' ) as $family ) {
		$family = mankai_website_appearance_font_to_draw( trim( (string) $family ) );
		if ( '' === $family || in_array( $family, $out, true ) ) {
			continue;
		}
		$out[] = $family;
	}
	return $out;
}

/**
 * Load the selected branding fonts on the plugin's own public pages.
 *
 * Self-hosted: one local <link> per active family (see
 * mankai_website_appearance_font_slugs()), no external request.
 *
 * @return void
 */
function mankai_website_enqueue_appearance_fonts() {
	if ( is_admin() || ! mankai_website_is_public_region_request() ) {
		return;
	}

	$slugs = mankai_website_appearance_font_slugs();
	foreach ( mankai_website_appearance_font_families() as $family ) {
		if ( empty( $slugs[ $family ] ) ) {
			continue;
		}
		$slug = $slugs[ $family ];
		$rel  = 'assets/css/foundation/fonts-' . $slug . '.css';
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		if ( ! file_exists( $path ) ) {
			continue;
		}
		wp_enqueue_style(
			'mankai-website-font-' . $slug,
			trailingslashit( MANKAI_PORTAL_URL ) . $rel,
			array(),
			MANKAI_PORTAL_VERSION . '.' . (string) filemtime( $path )
		);
	}
}

/**
 * Public tokens on the plugin's own pages. They go on `.mk-scope` and never
 * paint the host document.
 *
 * @return void
 */
function mankai_website_print_css_vars() {
	if ( ! mankai_website_is_public_region_request() ) {
		return;
	}
	mankai_portal_print_inline_style( 'mankai-website-vars', mankai_website_design_root_css( null, 'standalone' ) );
}

/**
 * Scoped tokens for CRM widgets on a page the host theme or a page builder owns.
 *
 * Never uses `mankai-website-vars` — that id is reserved for the plugin's own pages.
 *
 * @return void
 */
function mankai_website_print_widget_css_vars() {
	if ( is_admin() || mankai_website_is_public_region_request() || ! mankai_website_public_has_crm_widget() ) {
		return;
	}
	mankai_portal_print_inline_style( 'mankai-website-widget-vars', mankai_website_design_root_css( null, 'standalone' ) );
}

<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the portal theme colors, falling back to the default for each invalid one.
 *
 * @param array<string, mixed> $colors Theme colors from the foundation settings.
 * @return array<string, string> Sanitized hex colors keyed by name.
 */
function mankai_portal_get_shell_style_colors( $colors ) {
	$color_background      = sanitize_hex_color( (string) ( $colors['background'] ?? '#f5f5f5' ) );
	$color_surface         = sanitize_hex_color( (string) ( $colors['surface'] ?? '#ffffff' ) );
	$color_sidebar         = sanitize_hex_color( (string) ( $colors['sidebar'] ?? '#0a0a0a' ) );
	$color_topbar          = sanitize_hex_color( (string) ( $colors['topbar'] ?? '#ffffff' ) );
	$color_footer          = sanitize_hex_color( (string) ( $colors['footer'] ?? '#ffffff' ) );
	$color_text            = sanitize_hex_color( (string) ( $colors['body_text'] ?? '#262626' ) );
	$color_heading         = sanitize_hex_color( (string) ( $colors['heading_text'] ?? '#0a0a0a' ) );
	$color_muted           = sanitize_hex_color( (string) ( $colors['muted_text'] ?? '#525252' ) );
	$color_border          = sanitize_hex_color( (string) ( $colors['border'] ?? '#e5e5e5' ) );
	$color_link            = sanitize_hex_color( (string) ( $colors['link'] ?? '#0a0a0a' ) );
	$color_primary_bg      = sanitize_hex_color( (string) ( $colors['button_primary_bg'] ?? '#0a0a0a' ) );
	$color_primary_text    = sanitize_hex_color( (string) ( $colors['button_primary_text'] ?? '#ffffff' ) );
	$color_secondary_bg    = sanitize_hex_color( (string) ( $colors['button_secondary_bg'] ?? '#f5f5f5' ) );
	$color_secondary_text  = sanitize_hex_color( (string) ( $colors['button_secondary_text'] ?? '#0a0a0a' ) );
	$color_primary_hover   = sanitize_hex_color( (string) ( $colors['button_primary_hover'] ?? '#262626' ) );
	$color_secondary_hover = sanitize_hex_color( (string) ( $colors['button_secondary_hover'] ?? '#e5e5e5' ) );

	if ( ! $color_background ) {
		$color_background = '#f5f5f5'; }
	if ( ! $color_surface ) {
		$color_surface = '#ffffff'; }
	if ( ! $color_sidebar ) {
		$color_sidebar = '#0a0a0a'; }
	if ( ! $color_topbar ) {
		$color_topbar = '#ffffff'; }
	if ( ! $color_footer ) {
		$color_footer = '#ffffff'; }
	if ( ! $color_text ) {
		$color_text = '#262626'; }
	if ( ! $color_heading ) {
		$color_heading = '#0a0a0a'; }
	if ( ! $color_muted ) {
		$color_muted = '#525252'; }
	if ( ! $color_border ) {
		$color_border = '#e5e5e5'; }
	if ( ! $color_link ) {
		$color_link = '#0a0a0a'; }
	if ( ! $color_primary_bg ) {
		$color_primary_bg = '#0a0a0a'; }
	if ( ! $color_primary_text ) {
		$color_primary_text = '#ffffff'; }
	if ( ! $color_secondary_bg ) {
		$color_secondary_bg = '#f5f5f5'; }
	if ( ! $color_secondary_text ) {
		$color_secondary_text = '#0a0a0a'; }
	if ( ! $color_primary_hover ) {
		$color_primary_hover = '#262626'; }
	if ( ! $color_secondary_hover ) {
		$color_secondary_hover = '#e5e5e5'; }

	return array(
		'background'      => $color_background,
		'surface'         => $color_surface,
		'sidebar'         => $color_sidebar,
		'topbar'          => $color_topbar,
		'footer'          => $color_footer,
		'text'            => $color_text,
		'heading'         => $color_heading,
		'muted'           => $color_muted,
		'border'          => $color_border,
		'link'            => $color_link,
		'primary_bg'      => $color_primary_bg,
		'primary_text'    => $color_primary_text,
		'secondary_bg'    => $color_secondary_bg,
		'secondary_text'  => $color_secondary_text,
		'primary_hover'   => $color_primary_hover,
		'secondary_hover' => $color_secondary_hover,
	);
}

/**
 * Returns the six spacing steps for a spacing scale setting.
 *
 * @param array<string, mixed> $spacing Theme spacing settings.
 * @return int[] Spacing steps in pixels.
 */
function mankai_portal_get_shell_spacing_values( $spacing ) {
	$spacing_scale = sanitize_key( (string) ( $spacing['scale'] ?? 'comfortable' ) );
	if ( ! in_array( $spacing_scale, array( 'compact', 'comfortable', 'spacious' ), true ) ) {
		$spacing_scale = 'comfortable';
	}

	$spacing_map    = array(
		'compact'     => array( 8, 12, 16, 20, 24, 28 ),
		'comfortable' => array( 10, 14, 18, 24, 30, 36 ),
		'spacious'    => array( 12, 18, 24, 32, 40, 48 ),
	);
	$spacing_values = $spacing_map[ $spacing_scale ];

	return $spacing_values;
}

/**
 * Returns the sidebar text and navigation tones for a dark or light sidebar color.
 *
 * @param string $color_sidebar Sidebar hex color.
 * @return array<string, string> Sidebar text, muted text, hover, active and border colors.
 */
function mankai_portal_get_shell_sidebar_tones( $color_sidebar ) {
	$sidebar_is_dark = mankai_portal_theme_color_is_dark( $color_sidebar );
	if ( $sidebar_is_dark ) {
		$shell_sidebar_text  = '#f5f5f5';
		$shell_sidebar_muted = 'rgba(245,245,245,.7)';
		$shell_nav_hover_bg  = 'rgba(255,255,255,.08)';
		$shell_nav_active_bg = 'rgba(255,255,255,.14)';
		$shell_nav_border    = 'rgba(255,255,255,.10)';
	} else {
		$shell_sidebar_text  = '#0a0a0a';
		$shell_sidebar_muted = 'rgba(10,10,10,.78)';
		$shell_nav_hover_bg  = 'rgba(10,10,10,.07)';
		$shell_nav_active_bg = 'rgba(10,10,10,.12)';
		$shell_nav_border    = 'rgba(10,10,10,.18)';
	}

	return array(
		'text'      => $shell_sidebar_text,
		'muted'     => $shell_sidebar_muted,
		'hover_bg'  => $shell_nav_hover_bg,
		'active_bg' => $shell_nav_active_bg,
		'border'    => $shell_nav_border,
	);
}

/**
 * Builds the map of portal CSS custom properties from the resolved theme values.
 *
 * @param array<string, string> $c              Resolved theme colors.
 * @param array<string, mixed>  $theme          Theme settings from the foundation settings.
 * @param int[]                 $spacing_values Spacing steps in pixels.
 * @param array<string, string> $tones          Sidebar tones.
 * @return array<string, mixed> CSS custom property values keyed by property name.
 */
function mankai_portal_build_shell_style_vars( $c, $theme, $spacing_values, $tones ) {
	$pills  = is_array( $theme['status_pills'] ?? null ) ? $theme['status_pills'] : array();
	$type   = is_array( $theme['typography'] ?? null ) ? $theme['typography'] : array();
	$sizing = is_array( $theme['shell_sizing'] ?? null ) ? $theme['shell_sizing'] : array();
	$radius = is_array( $theme['radius'] ?? null ) ? $theme['radius'] : array();

	$vars = array(
		'--cp-bg'                  => $c['background'],
		'--cp-surface'             => $c['surface'],
		'--cp-sidebar-bg'          => $c['sidebar'],
		'--cp-header-bg'           => $c['topbar'],
		'--cp-footer-bg'           => $c['footer'],
		'--cp-text'                => $c['text'],
		'--cp-heading-text'        => $c['heading'],
		'--cp-muted-62'            => $c['muted'],
		'--cp-muted-50'            => mankai_portal_theme_hex_to_rgba( $c['muted'], 0.82, '#525252' ),
		'--cp-border'              => $c['border'],
		'--cp-border-soft'         => mankai_portal_theme_hex_to_rgba( $c['border'], 0.66, '#d5dbe3' ),
		'--cp-border-faint'        => mankai_portal_theme_hex_to_rgba( $c['border'], 0.42, '#d5dbe3' ),
		'--cp-fill-01'             => mankai_portal_theme_hex_to_rgba( $c['text'], 0.03, '#404040' ),
		'--cp-fill-02'             => mankai_portal_theme_hex_to_rgba( $c['text'], 0.055, '#404040' ),
		'--cp-brand'               => $c['link'],
		'--cp-brand-hot'           => $c['primary_hover'],
		'--cp-link'                => $c['link'],
		'--cp-link-hover'          => $c['primary_hover'],
		'--cp-btn-primary-bg'      => $c['primary_bg'],
		'--cp-btn-primary-text'    => $c['primary_text'],
		'--cp-btn-primary-border'  => mankai_portal_theme_hex_to_rgba( $c['primary_bg'], 0.88, '#0a0a0a' ),
		'--cp-btn-secondary-bg'    => $c['secondary_bg'],
		'--cp-btn-secondary-text'  => $c['secondary_text'],
		'--cp-btn-secondary-hover' => $c['secondary_hover'],
		'--cp-focus-ring'          => mankai_portal_theme_hex_to_rgba( $c['link'], 0.24, '#0a0a0a' ),
		'--cp-pill-active-bg'      => sanitize_hex_color( (string) ( $pills['active'] ?? '#16a34a' ) ),
		'--cp-pill-completed-bg'   => sanitize_hex_color( (string) ( $pills['completed'] ?? '#0a0a0a' ) ),
		'--cp-pill-pending-bg'     => sanitize_hex_color( (string) ( $pills['pending'] ?? '#d97706' ) ),
		'--cp-pill-overdue-bg'     => sanitize_hex_color( (string) ( $pills['overdue'] ?? '#dc2626' ) ),
		'--cp-pill-upcoming-bg'    => sanitize_hex_color( (string) ( $pills['upcoming'] ?? '#2563eb' ) ),
		'--cp-pill-draft-bg'       => sanitize_hex_color( (string) ( $pills['draft'] ?? '#737373' ) ),
		'--cp-pill-neutral-bg'     => sanitize_hex_color( (string) ( $pills['neutral'] ?? '#525252' ) ),
		'--cp-pill-text'           => '#ffffff',
		'--cp-sidebar-width'       => max( 180, min( 420, absint( $sizing['sidebar_width'] ?? 280 ) ) ) . 'px',
		'--cp-header-height'       => max( 44, min( 180, absint( $sizing['topbar_height'] ?? 60 ) ) ) . 'px',
		'--cp-footer-height'       => max( 36, min( 180, absint( $sizing['footer_height'] ?? 48 ) ) ) . 'px',
		'--cp-sidebar-text'        => $tones['text'],
		'--cp-sidebar-muted'       => $tones['muted'],
		'--cp-nav-hover-bg'        => $tones['hover_bg'],
		'--cp-nav-active-bg'       => $tones['active_bg'],
		'--cp-nav-border'          => $tones['border'],
		/* Transparent so true alpha in logo assets shows the top bar behind (not a second opaque plate). */
		'--cp-logo-bg'             => 'transparent',
		'--cp-logo-text'           => mankai_portal_theme_color_is_dark( $c['topbar'] ) ? '#ffffff' : $c['heading'],
		'--cp-font-body'           => trim( (string) ( $type['body_font_family'] ?? '' ) ),
		'--cp-font-heading'        => trim( (string) ( $type['heading_font_family'] ?? '' ) ),
		'--cp-font-button'         => trim( (string) ( $type['button_font_family'] ?? '' ) ),
		'--cp-font-size'           => max( 12, min( 24, absint( $type['base_font_size'] ?? 14 ) ) ) . 'px',
		'--cp-font-weight-heading' => max( 100, min( 900, absint( $type['heading_weight'] ?? 700 ) ) ),
		'--cp-font-weight-body'    => max( 100, min( 900, absint( $type['body_weight'] ?? 400 ) ) ),
		'--cp-font-weight-button'  => max( 100, min( 900, absint( $type['button_weight'] ?? 600 ) ) ),
		'--cp-radius-global'       => max( 0, min( 40, absint( $radius['global_radius'] ?? 12 ) ) ) . 'px',
		'--cp-radius-card'         => max( 0, min( 48, absint( $radius['card_radius'] ?? 14 ) ) ) . 'px',
		'--cp-radius-input'        => max( 0, min( 48, absint( $radius['input_radius'] ?? 10 ) ) ) . 'px',
		'--cp-radius-pill'         => max( 0, min( 999, absint( $radius['pill_radius'] ?? 999 ) ) ) . 'px',
		'--cp-space-1'             => (int) $spacing_values[0] . 'px',
		'--cp-space-2'             => (int) $spacing_values[1] . 'px',
		'--cp-space-3'             => (int) $spacing_values[2] . 'px',
		'--cp-space-4'             => (int) $spacing_values[3] . 'px',
		'--cp-space-5'             => (int) $spacing_values[4] . 'px',
		'--cp-space-6'             => (int) $spacing_values[5] . 'px',
		'--cp-shadow-color'        => mankai_portal_theme_hex_to_rgba( $c['text'], 0.16, '#404040' ),
		'--cp-shadow-card'         => '0 1px 3px ' . mankai_portal_theme_hex_to_rgba( $c['text'], 0.08, '#404040' ),
	);

	return $vars;
}

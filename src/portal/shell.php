<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'menu-modules.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'pwa-surface.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'pwa-sheets.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'shell-nav-items.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'shell-style-attr.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'shell-header-parts.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'shell-trail-context.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'shell-wrap-parts.php';

/**
 * Stores the active portal route hint.
 *
 * @param string $route_key Route key to store.
 * @return void
 */
function mankai_portal_set_active_route_hint( $route_key ) {
	$GLOBALS['mankai_portal_active_route_hint'] = sanitize_key( (string) $route_key );
}

/**
 * Returns the stored active portal route hint.
 *
 * @return string Sanitized route key, or an empty string.
 */
function mankai_portal_get_active_route_hint() {
	return sanitize_key( (string) ( $GLOBALS['mankai_portal_active_route_hint'] ?? '' ) );
}


/**
 * Stores whether the portal shell is in embed mode.
 *
 * @param bool $enabled Whether embed mode is on.
 * @return void
 */
function mankai_portal_set_embed_mode( $enabled ) {
	$GLOBALS['mankai_portal_embed_mode'] = ! empty( $enabled );
}

/**
 * Checks whether the portal shell is in embed mode.
 *
 * @return bool True when embed mode is on.
 */
function mankai_portal_is_embed_mode() {
	return ! empty( $GLOBALS['mankai_portal_embed_mode'] );
}
/**
 * Stores whether portal shell wrapping is bypassed.
 *
 * @param bool $enabled Whether wrapping is skipped.
 * @return void
 */
function mankai_portal_set_shell_wrap_bypass( $enabled ) {
	$GLOBALS['mankai_portal_shell_wrap_bypass'] = ! empty( $enabled );
}

/**
 * Checks whether portal shell wrapping is bypassed.
 *
 * @return bool True when wrapping is skipped.
 */
function mankai_portal_is_shell_wrap_bypass() {
	return ! empty( $GLOBALS['mankai_portal_shell_wrap_bypass'] );
}

/**
 * Stores the shell wrap project ID.
 *
 * @param int $project_id Project ID to store.
 * @return void
 */
function mankai_portal_set_shell_wrap_project_id( $project_id ) {
	$GLOBALS['mankai_portal_shell_wrap_project_id'] = absint( $project_id );
}

/**
 * Returns the stored shell wrap project ID.
 *
 * @return int Project ID, or 0 when none is stored.
 */
function mankai_portal_get_shell_wrap_project_id() {
	return absint( $GLOBALS['mankai_portal_shell_wrap_project_id'] ?? 0 );
}
/**
 * Returns the current portal route key.
 *
 * @return string Route key from the hint or the current page, otherwise dashboard.
 */
function mankai_portal_get_current_portal_route_key() {
	$hint = mankai_portal_get_active_route_hint();
	if ( '' !== $hint ) {
		return $hint;
	}

	if ( is_page() && function_exists( 'mankai_portal_get_route_key_from_page' ) ) {
		$route_key = mankai_portal_get_route_key_from_page( get_post() );
		if ( '' !== $route_key ) {
			return $route_key;
		}
	}

	return 'dashboard';
}

/**
 * Builds the visible portal shell navigation items.
 *
 * @param string $active_menu_key Menu key to mark active.
 * @return array<int, array<string, mixed>> Navigation rows.
 */
function mankai_portal_get_shell_nav_items( $active_menu_key = '' ) {
	$active_menu_key = sanitize_key( (string) $active_menu_key );
	$menu_items      = function_exists( 'mankai_portal_get_portal_shell_menu_items' ) ? mankai_portal_get_portal_shell_menu_items() : array();
	$routes          = function_exists( 'mankai_portal_get_portal_route_definitions' ) ? mankai_portal_get_portal_route_definitions() : array();
	$items           = mankai_portal_build_shell_nav_items_from_menu( $menu_items, $routes, $active_menu_key );

	if ( empty( $items ) ) {
		$items = mankai_portal_build_shell_nav_items_from_routes( $routes, $active_menu_key );
	}

	if ( empty( $items ) && isset( $routes['dashboard'] ) ) {
		$items[] = array(
			'route_key' => 'dashboard',
			'menu_key'  => 'dashboard',
			'label'     => __( 'Overview', 'mankai-crm' ),
			'url'       => esc_url( function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'dashboard' ) : home_url( '/' ) ),
			'icon'      => 'dashicons-layout',
			'active'    => true,
		);
	}

	return mankai_portal_mark_shell_nav_items_active( $items );
}

/**
 * Primary header pills: Overview (dashboard, where every gallery is reached) and Messages.
 *
 * @return string[]
 */
function mankai_portal_get_shell_primary_nav_keys() {
	return array( 'dashboard', 'messages' );
}

/**
 * Extra hamburger destinations after the two primary tabs.
 *
 * Invoices, Quotes and Print orders are gone: those were list pages, and the
 * hub slider carries every one of those items now.
 *
 * @return string[]
 */
function mankai_portal_get_shell_drawer_extra_keys() {
	return array( 'settings' );
}

/**
 * Force dashboard rows to read Overview, and point leftover list rows at the hub.
 *
 * @param array<string, mixed> $item Nav row.
 * @return array<string, mixed>
 */
function mankai_portal_relabel_shell_nav_item( $item ) {
	$item  = is_array( $item ) ? $item : array();
	$route = sanitize_key( (string) ( $item['route_key'] ?? '' ) );
	if ( in_array( $route, array( 'dashboard', 'sessions' ), true ) ) {
		$item['label'] = __( 'Overview', 'mankai-crm' );
		if ( 'sessions' === $route && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
			$hub = (string) mankai_portal_get_portal_route_url( 'dashboard' );
			if ( '' !== $hub ) {
				$item['url'] = $hub;
			}
		}
	}
	if ( 'settings' === $route ) {
		$item['label'] = __( 'Account', 'mankai-crm' );
	}
	return $item;
}

/**
 * Index nav rows by route_key and menu_key.
 *
 * @param array<int, array<string, mixed>> $items Nav rows.
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_index_shell_nav_items( $items ) {
	$by = array();
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$route = sanitize_key( (string) ( $item['route_key'] ?? '' ) );
		$menu  = sanitize_key( (string) ( $item['menu_key'] ?? '' ) );
		if ( '' !== $route ) {
			$by[ $route ] = $item;
		}
		if ( '' !== $menu && ! isset( $by[ $menu ] ) ) {
			$by[ $menu ] = $item;
		}
	}
	return $by;
}

/**
 * Resolve one portal route into a nav row.
 *
 * @param string $route_key       Route key.
 * @param string $active_menu_key Current menu key.
 * @param string $label_override  Optional label.
 * @return array<string, mixed>|null
 */
function mankai_portal_resolve_shell_nav_item( $route_key, $active_menu_key = '', $label_override = '' ) {
	if ( function_exists( 'mankai_portal_pwa_resolve_route_item' ) ) {
		$item = mankai_portal_pwa_resolve_route_item( $route_key, $active_menu_key, $label_override );
		if ( is_array( $item ) ) {
			return mankai_portal_relabel_shell_nav_item( $item );
		}
	}
	return null;
}

/**
 * Sessions + Messages for the desktop pill bar.
 *
 * @param string $active_menu_key Current menu key.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_shell_primary_nav_items( $active_menu_key = '' ) {
	$active_menu_key = sanitize_key( (string) $active_menu_key );
	$by              = mankai_portal_index_shell_nav_items( mankai_portal_get_shell_nav_items( $active_menu_key ) );
	$hub_on          = in_array( $active_menu_key, array( 'dashboard', 'sessions' ), true );
	$out             = array();

	foreach ( mankai_portal_get_shell_primary_nav_keys() as $key ) {
		$item = isset( $by[ $key ] ) && is_array( $by[ $key ] ) ? $by[ $key ] : null;
		if ( ! is_array( $item ) ) {
			$item = mankai_portal_resolve_shell_nav_item( $key, $active_menu_key );
		}
		if ( ! is_array( $item ) ) {
			continue;
		}
		$item = mankai_portal_relabel_shell_nav_item( $item );
		if ( 'dashboard' === $key ) {
			$item['active'] = $hub_on || ! empty( $item['active'] );
		}
		$out[] = $item;
	}

	return $out;
}

/**
 * Hamburger list: Sessions, Messages, then Invoices / Quotes / Print / Account.
 *
 * @param string $active_menu_key Current menu key.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_shell_drawer_nav_items( $active_menu_key = '' ) {
	$active_menu_key = sanitize_key( (string) $active_menu_key );
	$full            = mankai_portal_index_shell_nav_items( mankai_portal_get_shell_nav_items( $active_menu_key ) );
	$out             = mankai_portal_get_shell_primary_nav_items( $active_menu_key );
	$seen            = array();
	foreach ( $out as $item ) {
		$seen[ sanitize_key( (string) ( $item['route_key'] ?? '' ) ) ] = true;
	}

	foreach ( mankai_portal_get_shell_drawer_extra_keys() as $key ) {
		if ( ! empty( $seen[ $key ] ) ) {
			continue;
		}
		$item = isset( $full[ $key ] ) && is_array( $full[ $key ] ) ? $full[ $key ] : null;
		if ( ! is_array( $item ) ) {
			$label = ( 'settings' === $key ) ? __( 'Account', 'mankai-crm' ) : '';
			$item  = mankai_portal_resolve_shell_nav_item( $key, $active_menu_key, $label );
		}
		if ( ! is_array( $item ) ) {
			continue;
		}
		$item         = mankai_portal_relabel_shell_nav_item( $item );
		$out[]        = $item;
		$seen[ $key ] = true;
	}

	return $out;
}

/**
 * Stroke SVGs for primary shell nav (desktop pill + mobile). Keys mirror Dashicon-style ids stored in portal settings.
 *
 * @return array<string, string>
 */
function mankai_portal_get_shell_nav_svg_icon_map() {
	$s = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
	$e = '</svg>';

	$home          = $s . '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>' . $e;
	$grid          = $s . '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>' . $e;
	$monitor       = $s . '<rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>' . $e;
	$folder        = $s . '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>' . $e;
	$camera        = $s . '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>' . $e;
	$gallery_frame = $s . '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>' . $e;
	$images_stack  = $s . '<rect x="2" y="4" width="14" height="14" rx="2"/><rect x="8" y="2" width="14" height="14" rx="2"/>' . $e;
	$cart          = $s . '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>' . $e;
	$printer       = $s . '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>' . $e;
	$dollar        = $s . '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>' . $e;
	$doc_fold      = $s . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>' . $e;
	$doc_lines     = $s . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>' . $e;
	$bell          = $s . '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>' . $e;
	$chat          = $s . '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>' . $e;
	$user          = $s . '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>' . $e;
	$sos           = $s . '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>' . $e;
	$calendar      = $s . '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>' . $e;
	$list          = $s . '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>' . $e;
	$gear          = $s . '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>' . $e;
	$download      = $s . '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>' . $e;
	$forms         = $s . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/><line x1="9" y1="11" x2="13" y2="11"/>' . $e;
	$fallback      = $s . '<circle cx="12" cy="12" r="10"/>' . $e;

	return array(
		'dashicons-layout'          => $home,
		'dashicons-dashboard'       => $home,
		'dashicons-admin-home'      => $home,
		'dashicons-admin-site-alt3' => $monitor,
		'dashicons-portfolio'       => $folder,
		'dashicons-camera'          => $camera,
		'dashicons-format-gallery'  => $gallery_frame,
		'dashicons-images-alt2'     => $images_stack,
		'dashicons-cart'            => $cart,
		'dashicons-printer'         => $printer,
		'dashicons-money-alt'       => $dollar,
		'dashicons-media-document'  => $doc_fold,
		'dashicons-media-text'      => $doc_lines,
		'dashicons-bell'            => $bell,
		'dashicons-email-alt'       => $chat,
		'dashicons-email'           => $chat,
		'dashicons-admin-users'     => $user,
		'dashicons-sos'             => $sos,
		'dashicons-calendar-alt'    => $calendar,
		'dashicons-list-view'       => $list,
		'dashicons-admin-generic'   => $gear,
		'dashicons-download'        => $download,
		'dashicons-forms'           => $forms,
		'__fallback__'              => $fallback,
	);
}

/**
 * Returns the SVG markup for a shell navigation icon.
 *
 * @param string $icon_key Stored menu / route icon id (e.g. dashicons-layout).
 * @return string SVG markup (safe static strings only).
 */
function mankai_portal_get_shell_nav_item_svg_icon_html( $icon_key ) {
	$icon_key = sanitize_text_field( (string) $icon_key );
	$map      = mankai_portal_get_shell_nav_svg_icon_map();
	if ( isset( $map[ $icon_key ] ) ) {
		return $map[ $icon_key ];
	}
	return $map['__fallback__'];
}

/**
 * Returns avatar markup for a portal user.
 *
 * @param mixed $user Portal user object.
 * @return string Avatar HTML, or an empty string.
 */
function mankai_portal_get_shell_avatar_markup( $user ) {
	if ( ! ( $user instanceof WP_User ) ) {
		return '';
	}

	$settings        = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$avatar_behavior = sanitize_key( (string) ( $settings['shell']['avatar_behavior'] ?? 'initials' ) );
	$user_id         = absint( $user->ID );
	$display_name    = sanitize_text_field( (string) $user->display_name );

	$avatar_url = '';
	if ( 'none' !== $avatar_behavior && function_exists( 'mankai_portal_get_user_profile_picture_url' ) ) {
		$avatar_url = (string) mankai_portal_get_user_profile_picture_url( $user_id );
	}

	if ( function_exists( 'mankai_ui_person_avatar_html' ) ) {
		return mankai_ui_person_avatar_html( $display_name, $display_name . '#' . $user_id, '', '', $avatar_url );
	}

	if ( '' !== $avatar_url ) {
		return '<img src="' . esc_url( $avatar_url ) . '" alt="' . esc_attr( $display_name ) . '" loading="lazy" decoding="async" />';
	}

	$initials = '';
	$parts    = preg_split( '/\s+/', trim( $display_name ) );
	if ( is_array( $parts ) ) {
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$initials .= strtoupper( substr( $part, 0, 1 ) );
			if ( strlen( $initials ) >= 2 ) {
				break;
			}
		}
	}
	if ( '' === $initials ) {
		$initials = 'U';
	}

	return '<span class="cp-shell-avatar__initials">' . esc_html( $initials ) . '</span>';
}

/**
 * Converts a hex color to red, green, and blue values.
 *
 * Uses the fallback color when the hex is empty or invalid, and returns 15, 23, 42 when neither is a valid hex color.
 *
 * @param string       $hex      Hex color to convert.
 * @param array|string $fallback Fallback hex color used when `$hex` is empty or invalid. Only a string is used; any other value, including the array default, falls back to #0a0a0a.
 * @return int[] Red, green, and blue channel values.
 */
function mankai_portal_theme_hex_to_rgb( $hex, $fallback = array( 15, 23, 42 ) ) {
	$sanitized = sanitize_hex_color( (string) $hex );
	if ( '' === $sanitized || null === $sanitized ) {
		$sanitized = sanitize_hex_color( is_string( $fallback ) ? $fallback : '#0a0a0a' );
	}

	if ( '' === $sanitized || null === $sanitized ) {
		return array( 15, 23, 42 );
	}

	$hex_value = ltrim( (string) $sanitized, '#' );
	if ( 3 === strlen( $hex_value ) ) {
		$hex_value = $hex_value[0] . $hex_value[0] . $hex_value[1] . $hex_value[1] . $hex_value[2] . $hex_value[2];
	}

	if ( 6 !== strlen( $hex_value ) ) {
		return array( 15, 23, 42 );
	}

	return array(
		hexdec( substr( $hex_value, 0, 2 ) ),
		hexdec( substr( $hex_value, 2, 2 ) ),
		hexdec( substr( $hex_value, 4, 2 ) ),
	);
}

/**
 * Converts a hex color to an rgba() CSS value.
 *
 * @param string $hex      Hex color to convert.
 * @param float  $alpha    Opacity from 0 to 1.
 * @param string $fallback Fallback hex color.
 * @return string CSS rgba() color.
 */
function mankai_portal_theme_hex_to_rgba( $hex, $alpha, $fallback = '#0a0a0a' ) {
	$alpha = max( 0, min( 1, (float) $alpha ) );
	$rgb   = mankai_portal_theme_hex_to_rgb( $hex, $fallback );

	$alpha_str = number_format( $alpha, 3, '.', '' );
	$alpha_str = rtrim( rtrim( $alpha_str, '0' ), '.' );
	if ( '' === $alpha_str ) {
		$alpha_str = '0';
	}

	return sprintf(
		'rgba(%d,%d,%d,%s)',
		(int) $rgb[0],
		(int) $rgb[1],
		(int) $rgb[2],
		$alpha_str
	);
}

/**
 * Checks whether a hex color is darker than a luminance cutoff.
 *
 * @param string $hex       Hex color to test.
 * @param float  $threshold Luminance cutoff.
 * @return bool True when the color is below the cutoff.
 */
function mankai_portal_theme_color_is_dark( $hex, $threshold = 0.58 ) {
	$rgb = mankai_portal_theme_hex_to_rgb( $hex, '#0a0a0a' );

	$luminance = ( ( 0.299 * (float) $rgb[0] ) + ( 0.587 * (float) $rgb[1] ) + ( 0.114 * (float) $rgb[2] ) ) / 255;
	return $luminance < (float) $threshold;
}

/**
 * Builds the inline CSS custom properties for the portal shell.
 *
 * @return string Semicolon-separated CSS variable declarations.
 */
function mankai_portal_get_shell_style_attr() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$theme    = is_array( $settings['theme'] ?? null ) ? $settings['theme'] : array();
	$colors   = is_array( $theme['colors'] ?? null ) ? $theme['colors'] : array();
	$spacing  = is_array( $theme['spacing'] ?? null ) ? $theme['spacing'] : array();

	$c              = mankai_portal_get_shell_style_colors( $colors );
	$spacing_values = mankai_portal_get_shell_spacing_values( $spacing );
	$tones          = mankai_portal_get_shell_sidebar_tones( $c['sidebar'] );
	$vars           = mankai_portal_build_shell_style_vars( $c, $theme, $spacing_values, $tones );

	if ( '' === $vars['--cp-font-button'] ) {
		$vars['--cp-font-button'] = $vars['--cp-font-body'];
	}

	$style = '';
	foreach ( $vars as $var_key => $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			continue;
		}
		$style .= $var_key . ':' . $value . ';';
	}

	return $style;
}

/*
-------------------------------------------------------------------------
	HTML rendering - ArchitectUI layout contract
	Structure: header (full width) → main (content + footer)
	------------------------------------------------------------------------
*/

/**
 * Header chat control that opens the persistent mini conversation.
 *
 * Replaces the notifications bell. The floating launcher stays in the
 * drawer host for the script and is hidden in CSS.
 *
 * @return string
 */
function mankai_portal_render_shell_header_chat_button() {
	if ( ! function_exists( 'mankai_conv_portal_drawer_should_render' ) || ! mankai_conv_portal_drawer_should_render() ) {
		return '';
	}

	$unread = function_exists( 'mankai_conv_portal_client_unread_count' ) ? absint( mankai_conv_portal_client_unread_count() ) : 0;
	$label  = $unread > 0
		? sprintf(
			/* translators: %d: unread message count. */
			__( 'Open messages (%d unread)', 'mankai-crm' ),
			$unread
		)
		: __( 'Open messages', 'mankai-crm' );

	$html  = '<button type="button" class="cp-header-icon-btn cp-header-icon-btn--chat" data-cp-conv-drawer-launch="1" aria-expanded="false" aria-controls="cp-conv-drawer-panel" aria-label="' . esc_attr( $label ) . '">';
	$html .= '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
	$html .= '<span class="cp-header-icon-btn__badge" data-cp-conv-unread-badge="1"' . ( $unread < 1 ? ' hidden' : '' ) . '>' . esc_html( (string) $unread ) . '</span>';
	$html .= '</button>';

	return $html;
}

/**
 * Renders the portal shell header.
 *
 * @param string $route_key        Current route key.
 * @param int    $admin_bar_offset Top offset in pixels.
 * @param int    $project_id       Related project or entity ID.
 * @return string Header HTML.
 */
function mankai_portal_render_shell_header( $route_key, $admin_bar_offset = 0, $project_id = 0 ) {
	$user = is_user_logged_in() ? wp_get_current_user() : null;

	$menu_key_for_nav = function_exists( 'mankai_portal_get_menu_key_for_route' ) ? mankai_portal_get_menu_key_for_route( $route_key ) : sanitize_key( (string) $route_key );
	if ( '' === $menu_key_for_nav ) {
		$menu_key_for_nav = sanitize_key( (string) $route_key );
	}
	$nav_items = mankai_portal_get_shell_primary_nav_items( $menu_key_for_nav );
	$trail     = function_exists( 'mankai_portal_get_shell_trail_context' ) ? mankai_portal_get_shell_trail_context( $route_key, $project_id ) : array();

	$display_name  = ( $user instanceof WP_User ) ? sanitize_text_field( (string) ( $user->display_name ?? '' ) ) : '';
	$user_email    = ( $user instanceof WP_User ) ? sanitize_email( (string) ( $user->user_email ?? '' ) ) : '';
	$settings      = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$show_logout   = ! empty( $settings['shell']['show_logout'] );
	$brand_text    = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? mankai_portal_get_resolved_shell_brand_text( is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array() )
		: sanitize_text_field( (string) ( $settings['shell']['brand_text'] ?? '' ) );
	$logo_url      = function_exists( 'mankai_portal_get_client_logo_url' )
		? mankai_portal_get_client_logo_url( 'light' )
		: esc_url( (string) ( $settings['shell']['logo_url'] ?? '' ) );
	$dashboard_url = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'dashboard' ) : home_url( '/' );
	$settings_url  = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'settings' ) : home_url( '/' );
	$activity_url  = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'notifications' ) : '';
	$logout_url    = wp_logout_url( $dashboard_url );

	$top_val     = $admin_bar_offset ? (int) $admin_bar_offset . 'px' : '0';
	$here_lbl    = (string) ( $trail['here_label'] ?? '' );
	$pwa_surface = function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
	$exit_chrome = ! empty( $trail );
	$hello       = ( ! $exit_chrome && $user instanceof WP_User && function_exists( 'mankai_portal_home_header_hello_html' ) )
		? mankai_portal_home_header_hello_html( $user, $route_key, $here_lbl )
		: '';

	$header_cls = 'cp-app-header';
	if ( $exit_chrome ) {
		$header_cls .= ' cp-app-header--exit';
	} elseif ( '' !== $hello ) {
		$header_cls .= ' cp-app-header--hello';
	}

	$html = '<div class="' . esc_attr( $header_cls ) . '" style="top:' . $top_val . '"' . ( $exit_chrome ? ' data-cp-nav-trail="1"' : '' ) . '>';

	if ( $exit_chrome ) {
		$html .= mankai_portal_render_shell_header_exit( $route_key, $project_id, $trail, $here_lbl, $dashboard_url );
	} else {
		$html .= '<div class="cp-app-header__mobile-menu">';
		$html .= '<button type="button" class="cp-mobile-toggle-nav" data-cp-shell-nav-toggle aria-controls="cp-mobile-menu" aria-expanded="false">';
		$html .= '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>';
		$html .= '<span class="screen-reader-text">' . esc_html__( 'Menu', 'mankai-crm' ) . '</span>';
		$html .= '</button>';
		$html .= '</div>';

		$html .= mankai_portal_render_shell_header_brand( $hello, $logo_url, $brand_text, $dashboard_url );

		$trail_html = mankai_portal_render_shell_header_trail( $trail );
		$html      .= mankai_portal_render_shell_header_pill_nav( $nav_items, $trail, $trail_html );

		$html .= '<div class="cp-app-header__content">';
	}

	$html .= '<div class="cp-app-header-right">';
	$html .= mankai_portal_render_shell_header_chat_button();

	$html .= mankai_portal_render_shell_header_profile( $user, $display_name, $user_email, $pwa_surface, $show_logout, $settings_url, $activity_url, $logout_url );

	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';

	return $html;
}

/**
 * Renders the staff client-view preview bar.
 *
 * @param int    $admin_bar_offset Top offset in pixels.
 * @param string $back_url         URL for the back link.
 * @param string $back_label       Label for the back link.
 * @return string Preview bar HTML.
 */
function mankai_portal_render_admin_preview_bar( $admin_bar_offset = 0, $back_url = '', $back_label = '' ) {
	$crm_url   = ( '' !== $back_url )
		? $back_url
		: ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url( 'admin.php?page=mankai' ) );
	$back_text = ( '' !== $back_label ) ? $back_label : __( 'Back to CRM', 'mankai-crm' );
	$top       = $admin_bar_offset ? (int) $admin_bar_offset . 'px' : '0';
	$bar_h     = 44;

	$dismiss_js = '(function(btn){'
		. 'var bar=btn.closest(".cp-admin-preview-bar");if(!bar)return;'
		. 'bar.style.display="none";'
		. 'var h=' . $bar_h . ';'
		. 'var hdr=document.querySelector(".cp-app-header");'
		. 'if(hdr){var ct=parseInt(getComputedStyle(hdr).top,10)||0;hdr.style.top=Math.max(0,ct-h)+"px";}'
		. 'var main=document.querySelector(".cp-app-main");'
		. 'if(main){var mt=parseInt(getComputedStyle(main).marginTop,10)||0;main.style.marginTop=Math.max(0,mt-h)+"px";}'
		. 'var sb=document.querySelector(".cp-app-sidebar");'
		. 'if(sb){var st=parseInt(getComputedStyle(sb).top,10)||0;sb.style.top=Math.max(0,st-h)+"px";}'
		. '})(this)';

	$bar  = '<div class="cp-admin-preview-bar" style="';
	$bar .= 'position:fixed;top:' . $top . ';left:0;right:0;z-index:100000;';
	$bar .= 'height:' . $bar_h . 'px;display:flex;align-items:center;justify-content:space-between;gap:12px;';
	$bar .= 'padding:0 16px;box-sizing:border-box;background:#0f172a;color:#e2e8f0;font-size:13px;line-height:1.3;font-family:-apple-system,BlinkMacSystemFont,&quot;Segoe UI&quot;,Roboto,sans-serif;';
	$bar .= 'box-shadow:0 1px 3px rgba(0,0,0,.25)">';

	$bar .= '<span style="display:flex;align-items:center;gap:9px;min-width:0;">';
	$bar .= '<svg viewBox="0 0 24 24" width="16" height="16" style="flex-shrink:0" fill="none" stroke="#7dd3fc" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
	$bar .= '<strong style="font-weight:700;color:#f8fafc;">' . esc_html__( 'Client view', 'mankai-crm' ) . '</strong>';
	$bar .= '<span class="cp-admin-preview-bar__note" style="color:#94a3b8;">' . esc_html__( 'You’re seeing the portal exactly as your client does', 'mankai-crm' ) . '</span>';
	$bar .= '</span>';

	$bar .= '<span style="display:flex;align-items:center;gap:8px;flex-shrink:0;">';
	$bar .= '<a href="' . esc_url( $crm_url ) . '" class="cp-nav-back cp-admin-preview-bar__back" style="';
	$bar .= 'display:inline-flex;align-items:center;justify-content:center;gap:6px;height:30px;padding:0 14px;box-sizing:border-box;';
	$bar .= 'background:rgba(255,255,255,.12);color:#f8fafc;border:1px solid rgba(255,255,255,.16);border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap;';
	$bar .= 'text-decoration:none;transition:background .15s,border-color .15s"';
	$bar .= ' onmouseover="this.style.background=\'rgba(255,255,255,.22)\';this.style.borderColor=\'rgba(255,255,255,.3)\'" onmouseout="this.style.background=\'rgba(255,255,255,.12)\';this.style.borderColor=\'rgba(255,255,255,.16)\'">';
	$bar .= '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>';
	$bar .= esc_html( $back_text );
	$bar .= '</a>';
	$bar .= '<button type="button" class="cp-admin-preview-bar__dismiss" onclick="' . esc_attr( $dismiss_js ) . '" style="';
	$bar .= 'display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;padding:0;box-sizing:border-box;';
	$bar .= 'background:transparent;border:none;border-radius:50%;color:#94a3b8;cursor:pointer;flex-shrink:0;';
	$bar .= 'transition:background .15s,color .15s" title="' . esc_attr__( 'Hide this banner', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Hide preview banner', 'mankai-crm' ) . '"';
	$bar .= ' onmouseover="this.style.background=\'rgba(255,255,255,.14)\';this.style.color=\'#fff\'" onmouseout="this.style.background=\'transparent\';this.style.color=\'#94a3b8\'">';
	$bar .= '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
	$bar .= '</button>';
	$bar .= '</span>';

	$bar .= '</div>';

	return $bar;
}

/**
 * Renders the portal mobile navigation drawer.
 *
 * @param string $active_menu_key Menu key to mark active.
 * @return string Drawer HTML.
 */
function mankai_portal_render_mobile_menu( $active_menu_key ) {
	$nav_items  = mankai_portal_get_shell_drawer_nav_items( $active_menu_key );
	$settings   = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$brand_text = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? mankai_portal_get_resolved_shell_brand_text( is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array() )
		: sanitize_text_field( (string) ( $settings['shell']['brand_text'] ?? '' ) );
	$logo_url   = function_exists( 'mankai_portal_get_client_logo_url' )
		? mankai_portal_get_client_logo_url( 'light' )
		: esc_url( (string) ( $settings['shell']['logo_url'] ?? '' ) );
	$user       = is_user_logged_in() ? wp_get_current_user() : null;
	$name       = '';
	if ( $user instanceof WP_User ) {
		$name = trim( (string) $user->first_name );
		if ( '' === $name ) {
			$parts = preg_split( '/\s+/', trim( (string) $user->display_name ) );
			$name  = ! empty( $parts[0] ) ? $parts[0] : __( 'Client', 'mankai-crm' );
		}
	}
	$hour     = (int) current_time( 'G' );
	$greeting = ( $hour < 12 ) ? _x( 'Good morning', 'greeting shown to a client', 'mankai-crm' ) : ( ( $hour < 18 ) ? _x( 'Good afternoon', 'greeting shown to a client', 'mankai-crm' ) : _x( 'Good evening', 'greeting shown to a client', 'mankai-crm' ) );

	/* Panel isolation style - hard reset prevents theme profile photos / widgets bleeding in */
	$panel_style = 'position:fixed;inset:0;display:flex;flex-direction:column;'
		. 'background:var(--cp-surface,#fff);color:var(--cp-heading-text,#0a0a0a);opacity:0;transform:translateY(10px);'
		. 'pointer-events:none;transition:opacity .2s ease,transform .2s ease;z-index:1;'
		. 'font-family:inherit;contain:strict;isolation:isolate;overflow:hidden;';

	$html  = '<div class="cp-mobile-menu" id="cp-mobile-menu" data-cp-mobile-menu hidden style="z-index:2147483600">';
	$html .= '<button class="cp-mobile-menu__overlay" type="button" data-cp-mobile-menu-close aria-label="' . esc_attr__( 'Close menu', 'mankai-crm' ) . '" style="all:unset;position:fixed;inset:0;background:rgba(0,0,0,.4);opacity:0;pointer-events:none;transition:opacity .2s ease;z-index:-1"></button>';

	$html .= '<aside class="cp-mobile-menu__panel" aria-hidden="true" style="' . $panel_style . '">';

	$html .= '<header class="cp-mobile-menu__bar">';
	if ( $logo_url ) {
		$html .= '<img class="cp-mobile-menu__logo" src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $brand_text ) . '" />';
	} else {
		$html .= '<span class="cp-mobile-menu__brand-text">' . esc_html( $brand_text ) . '</span>';
	}
	$html .= '<button class="cp-mobile-menu__close-btn" type="button" data-cp-mobile-menu-close aria-label="' . esc_attr__( 'Close menu', 'mankai-crm' ) . '">';
	$html .= '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6l-12 12"/></svg>';
	$html .= '</button>';
	$html .= '</header>';

	if ( '' !== $name || '' !== $brand_text ) {
		$html .= '<div class="cp-mobile-menu__welcome">';
		if ( '' !== $name ) {
			$html .= '<p class="cp-mobile-menu__greet">' . esc_html( sprintf( /* translators: 1: time-of-day greeting such as "Good evening", 2: the client's first name */ _x( '%1$s, %2$s', 'client portal menu greeting with the client first name', 'mankai-crm' ), $greeting, $name ) ) . '</p>';
		}
		if ( '' !== $brand_text ) {
			$html .= '<p class="cp-mobile-menu__sub">' . esc_html( $brand_text ) . '</p>';
		}
		$html .= '</div>';
	}

	$chevron = '<span class="cp-mobile-menu__chevron" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>';

	$mob_enhanced = defined( 'MANKAI_PORTAL_ENHANCED_NAV_ACTIVE' ) && MANKAI_PORTAL_ENHANCED_NAV_ACTIVE;
	$mob_hidden   = $mob_enhanced ? array( 'notifications', 'transactions', 'appointments' ) : array();

	$html .= '<nav class="cp-mobile-menu__nav" aria-label="' . esc_attr__( 'Portal navigation', 'mankai-crm' ) . '">';
	foreach ( $nav_items as $item ) {
		$mk = (string) ( $item['menu_key'] ?? '' );
		if ( in_array( $mk, $mob_hidden, true ) ) {
			continue;
		}

		$active       = ! empty( $item['active'] );
		$active_class = $active ? ' is-active' : '';
		$item_icon    = (string) ( $item['icon'] ?? '' );
		$svg_icon     = mankai_portal_get_shell_nav_item_svg_icon_html( $item_icon );

		$html .= '<a class="cp-mobile-menu__link' . $active_class . '" href="' . esc_url( (string) $item['url'] ) . '">';
		$html .= '<span class="cp-mobile-menu__ico" aria-hidden="true">' . $svg_icon . '</span>';
		$html .= '<span class="cp-mobile-menu__label">' . esc_html( (string) $item['label'] ) . '</span>';
		$html .= $chevron;
		$html .= '</a>';
	}
	$html .= '</nav>';

	$html .= '</aside>';
	$html .= '</div>';

	return $html;
}

/**
 * Renders the portal shell footer.
 *
 * @return string Footer HTML.
 */
function mankai_portal_render_shell_footer() {
	$year         = date_i18n( 'Y', current_time( 'timestamp' ) );
	$site_name    = get_bloginfo( 'name' );
	$privacy_url  = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
	$footer_links = array();
	if ( '' !== (string) $privacy_url ) {
		$footer_links[] = '<a href="' . esc_url( $privacy_url ) . '">' . esc_html__( 'Privacy', 'mankai-crm' ) . '</a>';
	}

	$html  = '<div class="cp-app-wrapper-footer">';
	$html .= '<div class="cp-app-footer"><div class="cp-app-footer__inner">';
	$html .= '<span class="cp-footer-copy">&copy; ' . esc_html( (string) $year ) . ' ' . esc_html( (string) $site_name ) . '</span>';
	if ( ! empty( $footer_links ) ) {
		$html .= '<nav class="cp-footer-links" aria-label="' . esc_attr__( 'Footer', 'mankai-crm' ) . '">';
		$html .= implode( '', $footer_links );
		$html .= '</nav>';
	}
	$html .= '</div></div>';
	$html .= '</div>';

	return $html;
}

/**
 * Returns the critical inline stylesheet markup for the portal shell.
 *
 * @return string Style element markup.
 */
function mankai_portal_get_critical_inline_css() {
	$css = ''
		. '.cp-portal{--cp-header-height:64px}'
		. '@media(max-width:860px){.cp-portal{--cp-header-height:72px}}'
		. '.cp-portal .cp-app-header{background:#fff!important;border-bottom:1px solid #e5e5e5!important;box-shadow:none!important}'
		. '.cp-portal .cp-app-header__logo-area{border-bottom:0!important;background:transparent!important}'
		. '.cp-mobile-menu{z-index:2147483600!important}'
		. '.cp-mobile-menu__overlay{z-index:2147483601!important}'
		. '.cp-mobile-menu__panel{z-index:2147483602!important;background:#fff!important;isolation:isolate}'
		. '.cp-mobile-menu__logo,.cp-portal img.cp-mobile-menu__logo{height:26px!important;width:auto!important;max-width:28px!important;max-height:26px!important;object-fit:contain!important}'
		. '.cp-mobile-menu__close-btn,.cp-mobile-menu__close-btn:hover,.cp-mobile-menu__close-btn:focus,.cp-mobile-menu__close-btn:active{display:flex!important;align-items:center!important;justify-content:center!important;width:44px!important;height:44px!important;min-width:44px!important;min-height:44px!important;border-radius:0!important;background:transparent!important;border:none!important;padding:0!important;box-shadow:none!important;outline:none!important;color:#0a0a0a!important;cursor:pointer!important;-webkit-appearance:none!important;appearance:none!important}'
		. '.cp-mobile-menu__close-btn svg{display:block!important;stroke:currentColor!important;width:20px!important;height:20px!important}'
		. '.cp-portal .cp-mobile-menu__link,.cp-portal .cp-mobile-menu__link:hover,.cp-portal .cp-mobile-menu__link:focus,.cp-portal .cp-mobile-menu__link.is-active{font-weight:400!important;background:transparent!important;color:#0a0a0a!important;text-transform:none!important;text-decoration:none!important}'
		. '.cp-mobile-menu.is-open .cp-mobile-menu__overlay{opacity:1!important;pointer-events:auto!important}'
		. '.cp-mobile-menu.is-open .cp-mobile-menu__panel{opacity:1!important;transform:none!important;pointer-events:auto!important}'
		. '.cp-portal .cp-btn:not(.cp-btn--secondary):not(.cp-btn--outline),.cp-portal input[type=button],.cp-portal input[type=submit],.cp-portal input[type=reset],.cp-portal .cp-filter-actions .cp-btn:not(.cp-btn--secondary):not(.cp-btn--outline),.cp-portal .cp-asset-btn,.cp-portal .cp-asset-related{font-weight:600!important;color:var(--cp-btn-primary-text,var(--cp-surface,#fff))!important}'
		. '.cp-portal .cp-btn.cp-btn--secondary,.cp-portal .cp-btn.cp-btn--outline{font-weight:600!important;color:var(--cp-heading-text,#0a0a0a)!important}'
		. '@media(max-width:860px){'
			. '.cp-portal .cp-app-header{background:#fff!important;border-bottom:1px solid #e5e5e5!important;box-shadow:none!important;color:#111827!important}'
			. '.cp-portal .cp-app-header__logo-area{display:flex!important;border-right:0!important;background:transparent!important}'
			. '.cp-portal .cp-shell-brand,.cp-portal .cp-shell-brand__text{color:#111827!important}'
			. '.cp-portal .cp-app-header__hello-title{color:#111827!important}'
			. '.cp-portal .cp-app-header__hello-sub{color:#6b7280!important}'
			. '.cp-portal .cp-app-header__mobile-menu{display:flex!important;align-items:center!important}'
			. '.cp-portal .cp-app-header__pill-nav:not(.cp-app-header__pill-nav--trail){display:none!important}'
			. '.cp-portal .cp-app-header__pill-nav--trail .cp-pill-nav__link{display:none!important}'
			. '.cp-portal .cp-app-header__content{padding:0!important;justify-content:flex-end!important}'
			. '.cp-portal .cp-app-header__content .cp-app-header-left{display:none!important}'
			. '.cp-portal .cp-shell-profile__name,.cp-portal .cp-shell-profile__caret{display:none!important}'
			. '.cp-portal .cp-shell-profile__trigger{padding:0!important;background:transparent!important;pointer-events:auto!important;cursor:pointer!important}'
			. '.cp-portal .cp-header-icon-btn{display:inline-flex!important;color:#111827!important}'
			. '.cp-portal .cp-app-sidebar{display:none!important}'
			. '.cp-portal .cp-app-main{background:#fff!important;padding-top:0!important}'
			. '.cp-portal .cp-app-main__outer{margin-left:0!important;border-radius:0!important;background:#fff!important;overflow:visible!important}'
			. '.cp-portal .cp-app-main__inner{padding:0 16px 24px!important;background:#fff!important}'
			. '.cp-portal[data-route-key="dashboard"] .cp-app-main__inner,.cp-portal[data-route-key="sessions"] .cp-app-main__inner,.cp-portal[data-route-key="session_view"] .cp-app-main__inner,.cp-portal[data-route-key="print_shop"] .cp-app-main__inner,.cp-portal[data-route-key="billing"] .cp-app-main__inner,.cp-portal[data-route-key="transactions"] .cp-app-main__inner,.cp-portal[data-route-key="settings"] .cp-app-main__inner,.cp-portal[data-route-key="notifications"] .cp-app-main__inner,.cp-portal[data-route-key="gallery_view"] .cp-app-main__inner{padding:0!important}'
			. '.cp-portal .cp-portal-dock{display:none!important}'
			. '.cp-portal .cp-app-wrapper-footer{display:none!important}'
		. '}'
		. '@media(max-width:1024px){'
			. '.cp-portal .cp-app-header__mobile-menu{display:flex!important;align-items:center!important}'
			. '.cp-portal .cp-app-header__pill-nav:not(.cp-app-header__pill-nav--trail){display:none!important}'
			. '.cp-portal .cp-portal-dock{display:none!important}'
		. '}'
		. '.cp-portal.cp-portal--pwa-surface[data-pwa-mode="record"] .cp-portal-dock{display:none!important}'
		. '.cp-portal.cp-portal--pwa-surface[data-pwa-mode="record"] .cp-app-header__pill-nav,.cp-portal.cp-portal--pwa-surface[data-pwa-mode="record"] .cp-pill-nav,.cp-portal.cp-portal--pwa-surface[data-pwa-mode="record"] .cp-pill-nav__trail{display:none!important}'
		. '@media(min-width:1025px){'
			. '.cp-mobile-menu{display:none!important}'
			. '.cp-portal .cp-portal-dock{display:none!important}'
			. '.cp-portal .cp-app-header__mobile-menu{display:none!important}'
		. '}';
	return mankai_portal_inline_style_markup( 'mankai-portal-critical-mobile', $css );
}

/**
 * Primary shell menu: module dimmers, not photographer/developer presets.
 *
 * @param array<int, array<string, mixed>> $items Stored menu rows from foundation settings.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_shell_menu_items_use_modules( $items ) {
	if ( function_exists( 'mankai_portal_shell_menu_items_from_modules' ) ) {
		return mankai_portal_shell_menu_items_from_modules( $items );
	}
	return $items;
}
add_filter( 'mankai_portal_shell_menu_items', 'mankai_portal_shell_menu_items_use_modules', 20 );
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'mankai_portal_maybe_migrate_portal_menu_session_keys', 36 );
}

/**
 * Returns the inline portal shell failsafe script.
 *
 * @return string Script markup.
 */
function mankai_portal_get_inline_shell_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-shell-failsafe', 'assets/js/portal-shell-failsafe.js' );
	return (string) ob_get_clean();
}

/**
 * Trial: parent list route for a nested portal page, or empty on main pages.
 *
 * @param string $route_key Current route.
 * @return string
 */
function mankai_portal_get_subpage_parent_route( $route_key ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( '' === $route_key || ! function_exists( 'mankai_portal_get_portal_route_definition' ) ) {
		return '';
	}

	$def = mankai_portal_get_portal_route_definition( $route_key );
	if ( empty( $def ) || ! empty( $def['menu_visible'] ) ) {
		return '';
	}

	$parent = sanitize_key( (string) ( $def['menu_key'] ?? '' ) );
	if ( '' === $parent || $parent === $route_key ) {
		return '';
	}

	if ( mankai_portal_get_portal_route_definition( $parent ) ) {
		return $parent;
	}

	return function_exists( 'mankai_portal_get_route_key_for_menu_key' )
		? sanitize_key( (string) mankai_portal_get_route_key_for_menu_key( $parent ) )
		: '';
}

/**
 * Trail context for the header nav: on records the active tab expands into
 * a breadcrumb pill (back chevron + Overview link + record name).
 *
 * The parent is always the hub, with the record's own slide selected. There
 * are no list pages left to go back to.
 *
 * @param string $route_key  Current route.
 * @param int    $project_id Entity ID when the wrap has one.
 * @return array{parent_route:string,parent_url:string,parent_label:string,here_label:string}|array
 */
function mankai_portal_get_shell_trail_context( $route_key, $project_id = 0 ) {
	$route_key = sanitize_key( (string) $route_key );
	$parent    = mankai_portal_get_subpage_parent_route( $route_key );
	$here_id   = absint( $project_id );
	if ( ! $here_id ) {
		$here_id = absint( wp_unslash( $_GET['project_id'] ?? $_GET['session_id'] ?? $_GET['cp_bill_project'] ?? $_GET['cp_print_order'] ?? $_GET['quote_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	$resolved = mankai_portal_resolve_shell_trail_parent( $route_key, $parent, $here_id );
	$parent   = $resolved['parent'];
	$here_id  = $resolved['here_id'];

	if ( '' === $parent || ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return array();
	}

	// The slider is the list. Every record exits to its own slide on the hub,
	// so $parent above only decides whether this page is a record at all.
	$parent     = 'dashboard';
	$parent_url = function_exists( 'mankai_portal_hub_return_url' )
		? (string) mankai_portal_hub_return_url( $route_key, $here_id )
		: (string) mankai_portal_get_portal_route_url( 'dashboard' );
	if ( '' === $parent_url ) {
		return array();
	}

	$here_def   = mankai_portal_get_portal_route_definition( $route_key );
	$parent_lbl = __( 'Overview', 'mankai-crm' );
	$here_lbl   = mankai_portal_get_shell_trail_here_label( $route_key, $here_id );

	if ( '' === $here_lbl ) {
		$here_lbl = sanitize_text_field( (string) ( $here_def['title'] ?? '' ) );
	}
	if ( '' === $here_lbl ) {
		$here_lbl = $parent_lbl;
	}

	return array(
		'parent_route' => $parent,
		'parent_url'   => $parent_url,
		'parent_label' => $parent_lbl,
		'here_label'   => $here_lbl,
	);
}

/**
 * Object vs tool chrome for a nested portal page.
 *
 * Objects use “Exit {noun}”. Tool-style pages (documents, gallery, forms) use Close.
 *
 * @param string $route_key Current route.
 * @return array{kind:string,variant:string,label:string}
 */
function mankai_portal_get_shell_exit_copy( $route_key ) {
	$route_key = sanitize_key( (string) $route_key );
	$map       = array(
		'session_view'       => array(
			'kind'    => 'session',
			'variant' => 'exit',
			'label'   => __( 'Exit session', 'mankai-crm' ),
		),
		'billing'            => array(
			'kind'    => 'invoice',
			'variant' => 'exit',
			'label'   => __( 'Exit invoice', 'mankai-crm' ),
		),
		'quote_view'         => array(
			'kind'    => 'quote',
			'variant' => 'close',
			'label'   => __( 'Close', 'mankai-crm' ),
		),
		'print_shop'         => array(
			'kind'    => 'print_order',
			'variant' => 'exit',
			'label'   => __( 'Exit print order', 'mankai-crm' ),
		),
		'documents'          => array(
			'kind'    => 'document',
			'variant' => 'close',
			'label'   => __( 'Close', 'mankai-crm' ),
		),
		'gallery_view'       => array(
			'kind'    => 'gallery',
			'variant' => 'close',
			'label'   => __( 'Close', 'mankai-crm' ),
		),
		'questionnaire_fill' => array(
			'kind'    => 'questionnaire',
			'variant' => 'exit',
			'label'   => __( 'Exit questionnaire', 'mankai-crm' ),
		),
	);
	if ( isset( $map[ $route_key ] ) ) {
		return $map[ $route_key ];
	}
	return array(
		'kind'    => 'page',
		'variant' => 'close',
		'label'   => __( 'Close', 'mankai-crm' ),
	);
}

/**
 * Header actions for a nested record (invoice download, etc.).
 *
 * @param string $route_key  Current route.
 * @param int    $project_id Entity id.
 * @return array<int, array{label:string,url:string,onclick:string}>
 */
function mankai_portal_get_shell_exit_actions( $route_key, $project_id = 0 ) {
	$route_key  = sanitize_key( (string) $route_key );
	$project_id = absint( $project_id );
	$actions    = array();

	if ( 'billing' === $route_key && $project_id > 0 && mankai_portal_billing_record_is_viewable( $project_id, get_current_user_id() )
		&& ! ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) ) {
		$pdf = function_exists( 'mankai_portal_invoice_pdf_url' ) ? (string) mankai_portal_invoice_pdf_url( $project_id ) : '';
		if ( '' !== $pdf ) {
			$actions[] = array(
				'label'   => __( 'Download', 'mankai-crm' ),
				'url'     => $pdf,
				'onclick' => '',
			);
		} else {
			$actions[] = array(
				'label'   => __( 'Download', 'mankai-crm' ),
				'url'     => '#',
				'onclick' => 'window.print();return false;',
			);
		}
	}

	if ( 'documents' === $route_key && $project_id > 0 ) {
		$instance_id = sanitize_key( (string) wp_unslash( $_GET['cp_doc_instance'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $instance_id && function_exists( 'mankai_portal_doc_pdf_url' ) ) {
			$pdf = (string) mankai_portal_doc_pdf_url( $project_id, $instance_id );
			if ( '' !== $pdf ) {
				$actions[] = array(
					'label'   => __( 'Download', 'mankai-crm' ),
					'url'     => $pdf,
					'onclick' => '',
				);
			}
		}
	}

	if ( 'quote_view' === $route_key ) {
		$quote_id = $project_id > 0 ? $project_id : absint( wp_unslash( $_GET['quote_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $quote_id > 0 && function_exists( 'mankai_portal_quote_pdf_url' ) && mankai_portal_user_can_view_quote( $quote_id ) ) {
			$pdf = (string) mankai_portal_quote_pdf_url( $quote_id );
			if ( '' !== $pdf ) {
				$actions[] = array(
					'label'   => __( 'Download', 'mankai-crm' ),
					'url'     => $pdf,
					'onclick' => '',
				);
			}
		}
	}

	return $actions;
}

/**
 * Wraps portal page markup in the shell, or returns it unchanged when wrapping is bypassed.
 *
 * @param string $html       Page markup to wrap.
 * @param int    $project_id Related project or entity ID.
 * @param string $route_key  Current route key.
 * @return string Wrapped portal HTML.
 */
function mankai_portal_wrap_portal( $html, $project_id = 0, $route_key = '' ) {
	$project_id = absint( $project_id );
	$route_key  = sanitize_key( (string) $route_key );
	if ( mankai_portal_is_shell_wrap_bypass() ) {
		mankai_portal_set_shell_wrap_project_id( $project_id );
		return (string) $html;
	}
	if ( '' === $route_key ) {
		$route_key = mankai_portal_get_current_portal_route_key();
	}
	if ( '' === $route_key ) {
		$route_key = 'dashboard';
	}

	mankai_portal_set_active_route_hint( $route_key );

	$menu_key   = function_exists( 'mankai_portal_get_menu_key_for_route' ) ? mankai_portal_get_menu_key_for_route( $route_key ) : $route_key;
	$style_attr = mankai_portal_get_shell_style_attr();

	$project_attr = $project_id ? ' data-project-id="' . esc_attr( (string) $project_id ) . '"' : '';
	$route_attr   = ' data-route-key="' . esc_attr( $route_key ) . '" data-menu-key="' . esc_attr( $menu_key ) . '"';
	$style        = '' !== $style_attr ? ' style="' . esc_attr( $style_attr ) . '"' : '';

	$build_attr = mankai_portal_get_shell_build_attr();

	if ( mankai_portal_is_embed_mode() ) {
		return '<div class="cp-portal cp-portal-embedded"' . $project_attr . $route_attr . $style . $build_attr . '>'
			. '<div class="cp-container">' . $html . '</div></div>';
	}

	$is_admin_preview = current_user_can( 'manage_options' );
	$preview_bar_h    = $is_admin_preview ? 44 : 0;
	$admin_bar_offset = is_admin_bar_showing() ? 32 : 0;
	$top_offset       = $admin_bar_offset + $preview_bar_h;
	$header_h_calc    = $top_offset ? 'calc(var(--cp-header-height,60px) + ' . $top_offset . 'px)' : 'var(--cp-header-height,60px)';

	$out = mankai_portal_get_critical_inline_css();

	if ( $is_admin_preview ) {
		$out .= mankai_portal_render_admin_preview_bar( $admin_bar_offset );
	}

	$app_shell_css = 'position:relative;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;margin:0;padding:0;width:100%';
	if ( '' !== $style_attr ) {
		$app_shell_css = rtrim( (string) $style_attr, ';' ) . ';' . $app_shell_css;
	}
	$app_container_style = ' style="' . esc_attr( $app_shell_css ) . '"';
	$pwa_class           = function_exists( 'mankai_portal_pwa_wrap_class_suffix' ) ? mankai_portal_pwa_wrap_class_suffix() : '';
	$pwa_mode_attr       = function_exists( 'mankai_portal_pwa_mode_attr' ) ? mankai_portal_pwa_mode_attr( $route_key ) : '';
	$out                .= '<div class="cp-portal cp-app-container' . esc_attr( $pwa_class ) . '" data-cp-shell-root="1"' . $project_attr . $route_attr . $pwa_mode_attr . $app_container_style . $build_attr . '>';

	$out .= mankai_portal_render_shell_header( $route_key, $top_offset, $project_id );
	$out .= mankai_portal_render_mobile_menu( $menu_key );
	$out .= '<div class="cp-sidebar-mobile-overlay" data-cp-shell-backdrop></div>';

	$styles = mankai_portal_get_shell_content_styles( $route_key, $top_offset, $header_h_calc );

	$out .= '<div class="cp-app-main" style="' . esc_attr( $styles['main'] ) . '">';
	$out .= '<div class="cp-app-main__outer cp-app-main__outer--topnav" style="' . esc_attr( $styles['outer'] ) . '">';
	$out .= '<div class="cp-app-main__inner" style="' . esc_attr( $styles['inner'] ) . '">';
	$out .= '<div class="cp-container">' . $html . '</div></div>';
	$out .= mankai_portal_render_shell_footer();
	$out .= '</div>';
	$out .= '</div>';
	if ( function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface() && function_exists( 'mankai_portal_render_pwa_sheets' ) ) {
		$out .= mankai_portal_render_pwa_sheets();
	}
	$out .= '</div>';

	$out .= mankai_portal_get_inline_shell_script();
	if ( function_exists( 'mankai_portal_pwa_get_surface_script' ) ) {
		$out .= mankai_portal_pwa_get_surface_script();
	}

	return $out;
}

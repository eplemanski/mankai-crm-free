<?php
/**
 * Staff keyboard shortcuts: the go-to keys, the words of the shortcut sheet, and the script that serves them.
 *
 * On a desktop staff page: Ctrl/Cmd+S saves the editor on the page, "?" opens the shortcut sheet, and "g" then a
 * letter opens a page. Ctrl/Cmd+K and "/" (the command palette) were already there. The phone surface has none of
 * these: the script is not loaded there and the palette is handed no go-to keys.
 *
 * - assets/js/cp-shortcuts.js        Ctrl/Cmd+S and the sheet (data: window.mankaiShortcuts)
 * - assets/js/cp-command-palette.js  "?" and the go-to keys, beside Ctrl/Cmd+K and "/" (data: mankaiCommandPalette.goTo)
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The go-to keys for this studio: press "g", then the letter, to open the page.
 *
 * A page is listed only when it exists for this studio: its route is in the route map and, for Sessions and
 * Galleries, the module is on. Nothing is listed on the phone surface.
 *
 * @param bool $is_mobile_surface Whether the phone surface renders.
 * @return array<string, array{label: string, url: string}> Letter => the page's name and address.
 */
function mankai_shortcuts_go_to_keys( $is_mobile_surface = false ) {
	if ( $is_mobile_surface || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return array();
	}
	$mods   = function_exists( 'mankai_shell_command_work_modules' ) ? mankai_shell_command_work_modules() : array();
	$routes = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$pages  = array(
		's' => array( 'sessions', __( 'Sessions', 'mankai-crm' ), ! empty( $mods['sessions'] ) ),
		'c' => array( 'calendar', __( 'Calendar', 'mankai-crm' ), true ),
		'm' => array( 'conversations', __( 'Messages', 'mankai-crm' ), true ),
		'i' => array( 'invoices', __( 'Invoices', 'mankai-crm' ), true ),
		'l' => array( 'users', __( 'Clients', 'mankai-crm' ), true ),
		'a' => array( 'galleries', __( 'Galleries', 'mankai-crm' ), ! empty( $mods['galleries'] ) ),
	);
	$keys   = array();
	foreach ( $pages as $letter => $page ) {
		list( $route, $label, $on ) = $page;
		if ( ! $on || ( ! empty( $routes ) && ! isset( $routes[ $route ] ) ) ) {
			continue;
		}
		$keys[ $letter ] = array(
			'label' => $label,
			'url'   => mankai_admin_portal_url( $route ),
		);
	}
	return $keys;
}

/**
 * What the shortcut sheet lists and says. A key named "mod" shows as Ctrl, or the Command key on a Mac.
 *
 * @param array<string, array{label: string, url: string}> $go_to The go-to keys.
 * @return array<string, mixed> Words and rows for window.mankaiShortcuts.
 */
function mankai_shortcuts_sheet_data( array $go_to ) {
	$rows = array(
		array(
			'keys'  => array( 'mod', 'k' ),
			'alt'   => array( '/' ),
			'label' => __( 'Search and jump to anything', 'mankai-crm' ),
		),
		array(
			'keys'  => array( 'mod', 's' ),
			'label' => __( 'Save what you are editing', 'mankai-crm' ),
		),
		array(
			'keys'  => array( 'esc' ),
			'label' => __( 'Close the window on top', 'mankai-crm' ),
		),
		array(
			'keys'  => array( '?' ),
			'label' => __( 'Show this list', 'mankai-crm' ),
		),
	);
	foreach ( $go_to as $letter => $page ) {
		$rows[] = array(
			'keys'  => array( 'g', $letter ),
			'chord' => true,
			/* translators: %s: a page name such as Sessions or Calendar. */
			'label' => sprintf( __( 'Go to %s', 'mankai-crm' ), $page['label'] ),
		);
	}
	return array(
		'title' => __( 'Keyboard shortcuts', 'mankai-crm' ),
		'close' => __( 'Close', 'mankai-crm' ),
		'then'  => __( 'then', 'mankai-crm' ),
		'or'    => __( 'or', 'mankai-crm' ),
		'ctrl'  => _x( 'Ctrl', 'the Control key as printed on a keyboard in your language', 'mankai-crm' ),
		'rows'  => $rows,
	);
}

/**
 * Load the shortcuts script (Ctrl/Cmd+S and the sheet) on a desktop staff page.
 *
 * @param string                                           $version Plugin version, the cache-buster.
 * @param array<string, array{label: string, url: string}> $go_to   The go-to keys (none: only the keys that are always there).
 * @return void
 */
function mankai_shortcuts_enqueue( $version, array $go_to = array() ) {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/cp-shortcuts.js';
	if ( ! file_exists( $path ) ) {
		return;
	}
	wp_enqueue_script(
		'mankai-shortcuts',
		trailingslashit( MANKAI_PORTAL_URL ) . 'assets/js/cp-shortcuts.js',
		array( 'mankai-portal-dialog' ),
		$version . '.' . filemtime( $path ),
		true
	);
	wp_localize_script( 'mankai-shortcuts', 'mankaiShortcuts', mankai_shortcuts_sheet_data( $go_to ) );
}

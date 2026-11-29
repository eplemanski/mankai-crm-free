<?php
/**
 * The add-on kit: staff screens. Documented helpers an add-on draws its staff screen with, so it looks and behaves
 * like Mankai's own and never calls Mankai's internal functions. Each one does what Mankai's own screens do, and does
 * nothing (or answers empty) where that part of Mankai is not loaded. docs/api/kit.md lists them all.
 *
 * Files are named by their full path: a file inside Mankai's folder is served the way Mankai serves its own; a file of
 * another plugin from that plugin's folder.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address of a staff screen.
 *
 * @param string              $route The screen's route, `marketing`; '' for the home.
 * @param array<string,mixed> $args  Query arguments.
 * @return string '' where the staff app is not loaded.
 */
function mankai_api_staff_url( $route = '', $args = array() ) {
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( (string) $route, (array) $args ) : '';
}

/**
 * The address of one of the studio's ready-made documents (a release, a contract) by its key, to open its preview, or ''
 * where this site has no such document (the ready-made documents are not part of every Mankai).
 *
 * @param string $key The document's key, `social-media-usage-release`.
 * @return string
 */
function mankai_api_starter_document_url( $key ) {
	return (string) apply_filters( 'mankai_api_starter_document_url', '', sanitize_key( (string) $key ) );
}

/**
 * The staff route being shown, without its slashes (`marketing/brand`), or ''.
 *
 * @return string
 */
function mankai_api_staff_route() {
	return isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' ) : '';
}

/**
 * Whether the staff shell's screen pieces (the command bar, the shell dialog) can be drawn on this request.
 *
 * @return bool
 */
function mankai_api_staff_shell_ready() {
	return function_exists( 'mankai_admin_portal_set_context_command_bar' ) && function_exists( 'mankai_admin_portal_echo_shell_filters_dialog_start' );
}

/**
 * Give the screen its command bar (the bar along the top), as markup.
 *
 * @param string $html The bar's markup, escaped.
 * @return void
 */
function mankai_api_staff_command_bar( $html ) {
	if ( function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		mankai_admin_portal_set_context_command_bar( (string) $html );
	}
}

/**
 * Open the shell dialog: an anchored popover on a wide screen, a bottom sheet on a narrow one.
 *
 * @param string $panel_id The dialog's id.
 * @param string $title_id Its title's id.
 * @param string $title    Its title, plain text.
 * @return void
 */
function mankai_api_staff_dialog_start( $panel_id, $title_id, $title ) {
	if ( function_exists( 'mankai_admin_portal_echo_shell_filters_dialog_start' ) ) {
		mankai_admin_portal_echo_shell_filters_dialog_start( (string) $panel_id, (string) $title_id, (string) $title );
	}
}

/**
 * Close the shell dialog opened by mankai_api_staff_dialog_start().
 *
 * @return void
 */
function mankai_api_staff_dialog_end() {
	if ( function_exists( 'mankai_admin_portal_echo_shell_filters_dialog_end' ) ) {
		mankai_admin_portal_echo_shell_filters_dialog_end();
	}
}

/**
 * The shell dialog's script: the button opens it; Esc, a click outside and focus are handled.
 *
 * @param string $button_id The button's id.
 * @param string $panel_id  The dialog's id.
 * @return void
 */
function mankai_api_staff_dialog_script( $button_id, $panel_id ) {
	if ( function_exists( 'mankai_admin_portal_print_shell_filters_dialog_script' ) ) {
		mankai_admin_portal_print_shell_filters_dialog_script( (string) $button_id, (string) $panel_id );
	}
}

/**
 * The staff menu's icon set: icon name => SVG markup.
 *
 * @return array<string,string>
 */
function mankai_api_staff_menu_icons() {
	return function_exists( 'mankai_admin_portal_get_nav_icon_set' ) ? (array) mankai_admin_portal_get_nav_icon_set() : array();
}

/**
 * A heading row for a column of the staff menu, or null where the menu is not loaded.
 *
 * @param string $label The heading, plain text.
 * @return array<string,mixed>|null
 */
function mankai_api_staff_menu_heading( $label ) {
	return function_exists( 'mankai_admin_portal_nav_heading_row' ) ? mankai_admin_portal_nav_heading_row( (string) $label ) : null;
}

/**
 * Mankai's loader (the spinning mark), as markup.
 *
 * @param string $size     `sm` or `lg`.
 * @param bool   $announce Whether screen readers hear that it is loading.
 * @return string '' where it is not loaded.
 */
function mankai_api_spinner_html( $size = 'lg', $announce = true ) {
	return function_exists( 'mankai_portal_spin_html' ) ? (string) mankai_portal_spin_html( (string) $size, (bool) $announce ) : '';
}

/**
 * The query arguments the page was opened with (unslashed by the caller, as WordPress leaves them).
 *
 * @return array<string,mixed>
 */
function mankai_api_request_args() {
	return function_exists( 'mankai_request_get_source' ) ? (array) mankai_request_get_source() : array();
}

/**
 * The path of a file inside Mankai's folder, relative to it, or '' for a file outside it.
 *
 * @param string $file Full path.
 * @return string
 */
function mankai_api_rel_to_mankai( $file ) {
	if ( ! defined( 'MANKAI_PORTAL_DIR' ) ) {
		return '';
	}
	$root = trailingslashit( wp_normalize_path( (string) MANKAI_PORTAL_DIR ) );
	$file = wp_normalize_path( (string) $file );
	return 0 === strpos( $file, $root ) ? substr( $file, strlen( $root ) ) : '';
}

/**
 * Print a script file where the screen is drawn, with its data before it as window globals. For a file inside Mankai's
 * folder, a screen the browser draws names the file and its data in its answer instead, as Mankai's own scripts do.
 *
 * @param string              $handle  Script handle.
 * @param string              $file    Full path of the script.
 * @param array<string,mixed> $globals Window property => data that encodes as JSON.
 * @param array<int,string>   $deps    Handles that print first.
 * @return void
 */
function mankai_api_print_script( $handle, $file, array $globals = array(), array $deps = array() ) {
	$rel = mankai_api_rel_to_mankai( $file );
	if ( '' !== $rel && function_exists( 'mankai_portal_print_script_file' ) ) {
		mankai_portal_print_script_file( (string) $handle, $rel, $globals, $deps );
		return;
	}
	if ( '' !== $rel || ! is_readable( $file ) || ! function_exists( 'mankai_portal_script_globals_js' ) ) {
		return;
	}
	wp_register_script( (string) $handle, plugins_url( basename( $file ), $file ), $deps, (string) filemtime( $file ), true );
	$data_js = mankai_portal_script_globals_js( $globals );
	if ( '' !== $data_js ) {
		wp_add_inline_script( (string) $handle, $data_js, 'before' );
	}
	wp_print_scripts( (string) $handle );
}

/**
 * The address a static file is served from: the site's fast copy when it keeps one, else the file itself.
 *
 * @param string $file Full path.
 * @param string $ver  Version for `?ver=`; none when empty.
 * @return string
 */
function mankai_api_static_url( $file, $ver = '' ) {
	$rel = mankai_api_rel_to_mankai( $file );
	if ( '' !== $rel && function_exists( 'mankai_static_url' ) ) {
		return (string) mankai_static_url( $rel, (string) $ver );
	}
	$url = '' !== $rel ? trailingslashit( (string) MANKAI_PORTAL_URL ) . $rel : plugins_url( basename( $file ), $file );
	return '' !== (string) $ver ? add_query_arg( 'ver', rawurlencode( (string) $ver ), $url ) : $url;
}

/**
 * Load a file just before Mankai shows one of the given staff routes (desktop, phone, or a screen fetched into another),
 * not on every request. A file inside Mankai's folder or another plugin's; only where the lazy loader is on.
 *
 * @param string            $file   Full path of the file.
 * @param array<int,string> $routes The routes it belongs to.
 * @return bool Whether it was registered. When not, the caller loads the file itself.
 */
function mankai_api_load_with_routes( $file, array $routes ) {
	if ( ! function_exists( 'mankai_portal_lazy_register' ) || ( function_exists( 'mankai_portal_lazy_boot_disabled' ) && mankai_portal_lazy_boot_disabled() ) ) {
		return false;
	}
	$rel  = mankai_api_rel_to_mankai( $file );
	$spec = array( 'routes' => array_values( array_map( 'strval', $routes ) ) );
	if ( 0 === strpos( $rel, 'src/' ) ) {
		mankai_portal_lazy_register( substr( $rel, 4 ), $spec );
		return true;
	}
	if ( ! is_readable( $file ) ) {
		return false;
	}
	mankai_portal_lazy_register( 'addon/' . md5( wp_normalize_path( (string) $file ) ), $spec + array( 'file' => (string) $file ) );
	return true;
}

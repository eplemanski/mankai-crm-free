<?php
/**
 * The add-on kit: the phone app and the browser-drawn staff app. Documented helpers an add-on draws a phone page or a
 * browser-drawn screen with (docs/api/kit.md lists them all). Each does what Mankai's own pages do, and does nothing
 * (or answers empty) where that part of Mankai is not loaded.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the phone page's header (back, title, main action, profile).
 *
 * @param array<string,mixed> $config `title`, `show_back`, `back_url`, `primary_action`, `subtitle`, `show_tasks`.
 * @return void
 */
function mankai_api_phone_header( array $config ) {
	if ( function_exists( 'mankai_mobile_header' ) ) {
		mankai_mobile_header( $config );
	}
}

/**
 * Print one of the phone app's shared pieces, such as `shared/desktop-redirect` (this page is for a bigger screen).
 *
 * @param string              $name The piece, `shared/<name>`.
 * @param array<string,mixed> $data What it shows.
 * @return void
 */
function mankai_api_phone_piece( $name, $data = array() ) {
	if ( function_exists( 'mankai_mobile_partial' ) ) {
		mankai_mobile_partial( (string) $name, (array) $data );
	}
}

/**
 * Print a phone sheet (the panel that slides up), its content drawn by a callback.
 *
 * @param string              $id       The sheet's id.
 * @param string              $title    Its title.
 * @param callable|string     $callback Draws its content; receives `$data`.
 * @param array<string,mixed> $data     Passed to the callback.
 * @param array<string,mixed> $attrs    More attributes on the sheet.
 * @return void
 */
function mankai_api_phone_sheet( $id, $title, $callback, $data = array(), $attrs = array() ) {
	if ( function_exists( 'mankai_mobile_sheet' ) ) {
		mankai_mobile_sheet( (string) $id, (string) $title, $callback, (array) $data, (array) $attrs );
	}
}

/**
 * Print a phone sheet's row of buttons: Cancel and the main one.
 *
 * @param array<string,mixed> $args `label`, `icon`, `sheet_id`, `cancel`, `form`, `save`.
 * @return void
 */
function mankai_api_phone_sheet_footer( array $args ) {
	if ( function_exists( 'mankai_mobile_sheet_footer' ) ) {
		mankai_mobile_sheet_footer( $args );
	}
}

/**
 * One phone icon as SVG markup, safe to print as is.
 *
 * @param string $name The icon's name.
 * @param int    $size Width and height in pixels.
 * @return string '' for a name the app does not have.
 */
function mankai_api_phone_icon( $name, $size = 18 ) {
	return function_exists( 'mankai_mobile_icon' ) ? (string) mankai_mobile_icon( (string) $name, (int) $size ) : '';
}

/**
 * Print one phone icon.
 *
 * @param string $name The icon's name.
 * @param int    $size Width and height in pixels.
 * @return void
 */
function mankai_api_phone_print_icon( $name, $size = 18 ) {
	if ( function_exists( 'mankai_mobile_print_icon' ) ) {
		mankai_mobile_print_icon( (string) $name, (int) $size );
	}
}

/**
 * Whether the browser draws this staff route (a registered app screen, switched on, on the desktop).
 *
 * @param string $route The route.
 * @return bool
 */
function mankai_api_app_draws( $route ) {
	return function_exists( 'mankai_app_route_draws' ) && (bool) mankai_app_route_draws( (string) $route );
}

/**
 * The answer a browser-drawn screen's data request gives: `{ ok: true, data, meta }`.
 *
 * @param mixed               $data The data.
 * @param array<string,mixed> $meta More about it.
 * @return array<string,mixed>
 */
function mankai_api_app_answer( $data, array $meta = array() ) {
	if ( function_exists( 'mankai_app_ok' ) ) {
		return mankai_app_ok( $data, $meta );
	}
	return array(
		'ok'   => true,
		'data' => $data,
		'meta' => $meta,
	);
}

/**
 * A browser-drawn screen's own script part, from an add-on's built `app/dist/` (its manifest names it), when it was
 * built with the app it runs in.
 *
 * @param string $dir   The folder that holds `app/dist/`.
 * @param string $url   Its address.
 * @param string $route The screen's route.
 * @return array<string,string> `chunk_url`, `chunk_file`; empty when there is none.
 */
function mankai_api_app_chunk( $dir, $url, $route ) {
	return function_exists( 'mankai_app_module_chunk' ) ? (array) mankai_app_module_chunk( (string) $dir, (string) $url, (string) $route ) : array();
}

/**
 * A browser-drawn screen's script, or a slot's, built by the add-on itself, outside Mankai's build: give it as the
 * screen's (or the slot's) `chunk_url` and `chunk_file` in the `mankai_app_screens` (or `mankai_app_slots`) slot. There
 * is no build id to match, so it keeps working whichever Mankai it runs in. The module contract: one self-contained ES
 * module that imports nothing from Mankai (it may import its own files by relative address). A screen exports
 * `start( ctx )` and returns `{ stop }`; it uses only what it is handed: `ctx` (root, route, params, first, signal,
 * navigate, t, tn, addStrings, ...), `ctx.kit` (Mankai's kit: the same markup and behaviour as Mankai's own screens,
 * with `restoreNotices( doc )` and `loadScripts( doc, absolute urls )`) and `ctx.kitVersion` (check it is '1' before relying on
 * the kit). A slot exports `draw( el, kit )`. A screen of its own carries its `styles` (a route Mankai has no stylesheet
 * bundle for is let through only then).
 *
 * @param string $file The module's file on disk.
 * @param string $url  Its address.
 * @return array<string,string> `chunk_url`, `chunk_file`; empty when the file is not there.
 */
function mankai_api_app_module( $file, $url ) {
	$file = (string) $file;
	$url  = (string) $url;
	if ( '' === $file || '' === $url || ! is_file( $file ) ) {
		return array();
	}
	return array(
		'chunk_url'  => $url,
		'chunk_file' => $file,
	);
}

<?php
/**
 * Remembered list views (src/shell/list-memory.php) for a list the browser draws. A page load gets them as today:
 * the shell adds the remembered view to the address before the page is built, and the screen's first `list` reads it
 * from there. An in-place visit asks `list` with no filter at all; it then applies the remembered view here, with the
 * same rules, and answers the view it used in `meta.params`, which the router writes into the address. A visit from
 * the list itself (its own nav link, Clear filters) sends `from_list` and gets the plain list, as a page load does.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The arguments a `list` operation reads, with the remembered view added when it was asked plainly.
 *
 * @param string               $route The list's route.
 * @param array<string,mixed>  $args  The operation's sanitized arguments (`from_list` among them).
 * @param array<string,string> $spec  The operation's declared arguments: a remembered value is sanitized by its type.
 * @return array<string,mixed> The arguments, without `from_list`.
 */
function mankai_app_list_memory_args( $route, array $args, array $spec = array() ) {
	$from_list = ! empty( $args['from_list'] );
	mankai_app_list_memory_remember( (string) $route, $args );
	unset( $args['from_list'] );
	$asked = array_filter(
		$args,
		static function ( $value ) {
			return '' !== (string) $value && '0' !== (string) $value;
		}
	);
	if ( $from_list || $asked || ! function_exists( 'mankai_admin_portal_list_memory_resolve' ) ) {
		return $args;
	}
	$found = mankai_admin_portal_list_memory_entry( (string) $route, mankai_admin_portal_list_memory_routes() );
	if ( ! $found ) {
		return $args;
	}
	list( $name, $entry ) = $found;
	$saved                = mankai_admin_portal_list_memory_saved();
	$view                 = mankai_admin_portal_list_memory_resolve(
		array(
			'page'  => 'mankai',
			'route' => (string) $route,
		),
		$name,
		$entry,
		(string) ( $saved[ $name ] ?? '' ),
		null
	);
	return array_merge( $args, mankai_app_sanitize_args( $view, $spec ) );
}

/**
 * Remember the view an in-place list was asked for, as list-memory.js does on a page (the cookie the shell reads on
 * the next plain visit), or forget it when the list was asked plainly from itself (Clear filters, its own nav link).
 * The answer carries the cookie, so a reload or the next visit sees it.
 *
 * @param string              $route The list's route.
 * @param array<string,mixed> $args  The arguments the list was asked with (`from_list` among them).
 * @return void
 */
function mankai_app_list_memory_remember( $route, array $args ) {
	if ( ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return; // A page load: the shell and its script keep the memory.
	}
	if ( ! function_exists( 'mankai_admin_portal_list_memory_entry' ) ) {
		return;
	}
	$found = mankai_admin_portal_list_memory_entry( (string) $route, mankai_admin_portal_list_memory_routes() );
	if ( ! $found || ! empty( $found[1]['calendar'] ) || ! empty( $found[1]['path'] ) ) {
		return;
	}
	list( $name, $entry ) = $found;
	$saved                = mankai_admin_portal_list_memory_saved();
	$view                 = array();
	foreach ( (array) ( $entry['keys'] ?? array() ) as $key ) {
		if ( isset( $args[ $key ] ) && '' !== (string) $args[ $key ] && '0' !== (string) $args[ $key ] ) {
			$view[ $key ] = (string) $args[ $key ];
		}
	}
	if ( $view ) {
		$saved[ $name ] = http_build_query( $view );
		mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE, (string) wp_json_encode( $saved ), time() + YEAR_IN_SECONDS );
	} elseif ( ! empty( $args['from_list'] ) && isset( $saved[ $name ] ) ) {
		mankai_admin_portal_list_memory_drop( $saved, $name );
	}
}

<?php
/**
 * Mobile in-place fragment loads (filter chips, search, month switch, pagers).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_mobile_fragment', 'mankai_mobile_ajax_fragment' );
add_action( 'wp_ajax_mankai_mobile_older_messages', 'mankai_mobile_ajax_older_messages' );

/**
 * Render a mobile route body for a staff URL (no WP chrome).
 *
 * @return void
 */
function mankai_mobile_ajax_fragment() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'mankai-crm' ) ), 403 );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot load that view.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_mobile_ajax', 'nonce' );

	$query = mankai_mobile_ajax_staff_query_from_url( isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '' );
	if ( ! $query ) {
		wp_send_json_error( array( 'message' => __( 'That link cannot be loaded here.', 'mankai-crm' ) ), 400 );
	}

	$prev_get = mankai_request_query_raw(); // The query as the readers see it: cleaned, slashed; put back below.
	$_GET     = $query;

	if ( function_exists( 'mankai_admin_portal_maybe_load_mobile_bootstrap' ) ) {
		mankai_admin_portal_maybe_load_mobile_bootstrap();
	}

	$route_slug = '';
	if ( function_exists( 'mankai_admin_portal_parse_admin_route_query' ) ) {
		$route_slug = mankai_admin_portal_parse_admin_route_query( $query['route'] ?? '' );
	} else {
		// Never sanitize_key() a whole route: it eats the separator and turns
		// `sessions/12` into `sessions12`, which resolves to nothing (A6-13).
		$route_slug = strtolower( trim( (string) ( $query['route'] ?? '' ), '/' ) );
		$route_slug = trim( (string) preg_replace( '/[^a-z0-9\-\/]/', '', $route_slug ), '/' );
	}

	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
		mankai_portal_lazy_require_for_route( $route_slug );
	}

	$GLOBALS['mankai_admin_portal_current_route'] = $route_slug;
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) ) {
		define( 'MANKAI_ADMIN_PORTAL_ACTIVE', true );
	}

	$ob_level = ob_get_level();
	try {
		$route_config = function_exists( 'mankai_admin_portal_resolve_route' )
			? mankai_admin_portal_resolve_route( $route_slug )
			: array();
		$renderer     = function_exists( 'mankai_admin_portal_get_mobile_renderer_for' )
			? mankai_admin_portal_get_mobile_renderer_for( $route_slug )
			: null;

		if ( ! $renderer || ! is_callable( $renderer['data_prep'] ?? null ) || ! is_callable( $renderer['render'] ?? null ) ) {
			$_GET = $prev_get;
			wp_send_json_error( array( 'message' => __( 'That screen cannot update in place.', 'mankai-crm' ) ), 400 );
		}

		$data = call_user_func( $renderer['data_prep'], $route_slug, is_array( $route_config ) ? $route_config : array() );
		ob_start();
		call_user_func( $renderer['render'], $route_slug, $data );
		$html = (string) ob_get_clean();
	} catch ( Throwable $e ) {
		// A renderer that throws leaves its buffer open: close it here, in the function that opened it.
		while ( ob_get_level() > $ob_level ) {
			ob_end_clean();
		}
		$_GET = $prev_get;
		wp_send_json_error( array( 'message' => __( 'Could not load that view.', 'mankai-crm' ) ), 500 );
	}

	$_GET = $prev_get;

	/**
	 * Filters the answer for a view loaded in place, so a module can send data along with the markup.
	 *
	 * @param array{html:string,url:string} $payload Markup and the address it belongs to.
	 */
	$payload = apply_filters(
		'mankai_mobile_fragment_payload',
		array(
			'html' => $html,
			'url'  => mankai_mobile_ajax_canonical_url( $query ),
		)
	);

	wp_send_json_success( $payload );
}

/**
 * Parse a same-origin staff CRM URL into a GET bag.
 *
 * @param string $url Requested href.
 * @return array<string, string>|null
 */
function mankai_mobile_ajax_staff_query_from_url( $url ) {
	$url = esc_url_raw( (string) $url );
	if ( '' === $url ) {
		return null;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return null;
	}

	$admin = wp_parse_url( admin_url( 'admin.php' ) );
	$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
	$ahost = isset( $admin['host'] ) ? strtolower( (string) $admin['host'] ) : '';
	if ( $host && $ahost && $host !== $ahost ) {
		return null;
	}

	$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '';
	$apath = isset( $admin['path'] ) ? (string) $admin['path'] : '';
	if ( $path && false === strpos( $path, 'admin.php' ) && $path !== $apath ) {
		return null;
	}

	$query = array();
	if ( ! empty( $parts['query'] ) ) {
		parse_str( (string) $parts['query'], $query );
	}
	if ( ! is_array( $query ) ) {
		return null;
	}

	$page = isset( $query['page'] ) ? sanitize_key( (string) $query['page'] ) : '';
	if ( 'mankai' !== $page && 0 !== strpos( $page, 'mankai-crm-menu-' ) ) {
		return null;
	}

	$clean = array();
	foreach ( $query as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key ) {
			continue;
		}
		if ( is_array( $value ) ) {
			continue;
		}
		$clean[ $key ] = sanitize_text_field( (string) $value );
	}
	$clean['cp_surface'] = 'mobile';
	if ( empty( $clean['page'] ) ) {
		$clean['page'] = 'mankai';
	}
	if ( empty( $clean['route'] ) && 0 === strpos( $clean['page'], 'mankai-crm-menu-' ) ) {
		$clean['route'] = substr( $clean['page'], strlen( 'mankai-crm-menu-' ) );
	}

	return $clean;
}

/**
 * Build the address-bar URL after an in-place load.
 *
 * @param array<string, string> $query Query bag.
 * @return string
 */
function mankai_mobile_ajax_canonical_url( array $query ) {
	$query['cp_surface'] = 'mobile';
	return add_query_arg( $query, admin_url( 'admin.php' ) );
}

/**
 * AJAX: the phone thread's "Load older messages". Answers the next page of older messages as the same markup the thread
 * prints, plus whether still older ones remain.
 *
 * Staff only (Messages staff: administrators), signed-in, with the nonce the thread page was given (action
 * mankai_comm_pipeline, field _ajax_nonce). The conversation must exist; the notes in it are staff's to read.
 *
 * @return void
 */
function mankai_mobile_ajax_older_messages() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_comm_pipeline', '_ajax_nonce' );
	if ( ! function_exists( 'mankai_conv_user_is_staff' ) || ! mankai_conv_user_is_staff() ) {
		wp_send_json_error( array( 'message' => __( 'You cannot load that view.', 'mankai-crm' ) ), 403 );
	}

	$conversation_id = isset( $_POST['conversation_id'] ) ? absint( wp_unslash( $_POST['conversation_id'] ) ) : 0;
	$before_seq      = isset( $_POST['before_seq'] ) ? absint( wp_unslash( $_POST['before_seq'] ) ) : 0;
	if ( ! $conversation_id || ! $before_seq || ! function_exists( 'mankai_conv_get' ) || null === mankai_conv_get( $conversation_id ) || ! function_exists( 'mankai_conv_get_messages_window' ) ) {
		wp_send_json_error( array( 'message' => __( 'That conversation could not be found.', 'mankai-crm' ) ), 404 );
	}

	$window = mankai_conv_get_messages_window(
		$conversation_id,
		array(
			'audience'   => 'staff',
			'before_seq' => $before_seq,
			'limit'      => MANKAI_MOBILE_THREAD_PAGE,
		)
	);
	$by_id  = array();
	foreach ( $window['rows'] as $row ) {
		$by_id[ (int) ( $row['id'] ?? 0 ) ] = $row;
	}
	$first = $window['rows'] ? absint( $window['rows'][0]['seq'] ?? 0 ) : 0;

	wp_send_json_success(
		array(
			'html'       => mankai_mobile_inbox_thread_rows_html( mankai_mobile_communications_message_records( $window['rows'] ), $by_id ),
			'has_more'   => $window['has_more'] && $first > 0,
			'before_seq' => $first,
		)
	);
}

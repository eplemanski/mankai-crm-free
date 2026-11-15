<?php
/**
 * The Session types list's search and Offering filter (route session-types): the search form,
 * the Offering column's filter (the shared column filter, src/shell/column-filter.php), the
 * addresses they load and the session types they leave. Both load in place: the list marks its
 * records surface as the region they redraw (mankai_portal_admin_render_session_types_list(),
 * renderer.php; src/shell/live-list.php).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's address with its search and Offering filter, changed by $change (a '' value drops
 * that one): the filter's choices and Clear, and the pagination.
 *
 * @param array<string,mixed>  $fa     Filter args (base_url, search, window).
 * @param array<string,string> $change Query arg => value.
 * @return string
 */
function mankai_portal_admin_session_types_list_url( array $fa, array $change = array() ) {
	$query = array_merge(
		array(
			'cp_st_search' => (string) ( $fa['search'] ?? '' ),
			'cp_st_window' => (string) ( $fa['window'] ?? '' ),
		),
		$change
	);
	return add_query_arg( array_map( 'rawurlencode', array_filter( $query, 'strlen' ) ), (string) ( $fa['base_url'] ?? '' ) );
}

/**
 * The session types the search (name, tagline or key) and the Offering filter leave, in order.
 *
 * @param array<int,array<string,mixed>> $session_types Session types.
 * @param array<string,mixed>            $fa            Filter args (search, window).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_admin_session_types_filter_rows( array $session_types, array $fa ) {
	$window = (string) ( $fa['window'] ?? '' );
	$search = (string) ( $fa['search'] ?? '' );
	$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
	$rows   = array();
	foreach ( $session_types as $st ) {
		if ( '' !== $window && mankai_portal_session_type_normalize_offering_window( $st['offering_window'] ?? '' ) !== $window ) {
			continue;
		}
		if ( '' !== $search ) {
			$hay = (string) ( $st['label'] ?? '' ) . ' ' . (string) ( $st['tagline'] ?? '' ) . ' ' . (string) ( $st['key'] ?? '' );
			$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
			if ( false === strpos( $hay, $needle ) ) {
				continue;
			}
		}
		$rows[] = $st;
	}
	return $rows;
}

/**
 * The Offering column filter's arguments (mankai_admin_portal_column_filter_html() takes them): its header shows the
 * chosen offering (or the column's name); each choice counts the session types the search leaves, and choosing the
 * chosen one again, or Clear, drops it while the search stays.
 *
 * @param array<string,mixed> $fa Filter args, with rows (the listed session types) and window_options.
 * @return array<string,mixed>
 */
function mankai_portal_admin_session_types_offering_filter_args( array $fa ) {
	$label   = __( 'Offering', 'mankai-crm' );
	$current = (string) ( $fa['window'] ?? '' );
	$choices = is_array( $fa['window_options'] ?? null ) ? $fa['window_options'] : array();
	$rows    = mankai_portal_admin_session_types_filter_rows( (array) ( $fa['rows'] ?? array() ), array_merge( $fa, array( 'window' => '' ) ) );
	$counts  = array_count_values(
		array_map(
			static function ( $st ) {
				return mankai_portal_session_type_normalize_offering_window( $st['offering_window'] ?? '' );
			},
			$rows
		)
	);
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => $name,
			'count'  => (int) ( $counts[ $value ] ?? 0 ),
			'active' => $on,
			'url'    => mankai_portal_admin_session_types_list_url( $fa, array( 'cp_st_window' => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'       => 'st-offering',
		'label'     => $label,
		'display'   => $choices[ $current ] ?? $label,
		'active'    => '' !== $current,
		'sections'  => array(
			array(
				'total'   => count( $rows ),
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => mankai_portal_admin_session_types_list_url( $fa, array( 'cp_st_window' => '' ) ),
	);
}


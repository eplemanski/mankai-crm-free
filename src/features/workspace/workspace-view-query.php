<?php
/**
 * The meta_query fragment for one workspace view (upcoming, past, no date, no-shows; 'all' adds no
 * clauses): the single definition of what each view means. Shared by the desktop workspace's query
 * builder (mankai_workspace_build_query_args() in workspace-shell.php) and the mobile sessions list
 * (mankai_portal_sessions_list_query_args() in features/sessions/list-data.php) so both filter the same way.
 *
 * Loaded eagerly (bootstrap.php staff files, next to workspace-shell.php) so it is defined before either
 * caller runs, including the mobile list which loads its own file lazily per route.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The meta_query clauses for one view of a date-based workspace provider.
 *
 * Currently meaningful for the sessions provider's views (upcoming, past, nodate, no_show); any other
 * view, including 'all', adds no clauses so the query is unfiltered by date or status here.
 *
 * @param array<string, mixed> $provider Provider config (date_meta, status_meta, terminal_statuses).
 * @param string               $view     View slug.
 * @return array<int, array<string, mixed>> meta_query clauses (WP's default relation between them is AND).
 */
function mankai_workspace_view_meta_query( array $provider, $view ) {
	$today     = current_time( 'Y-m-d' );
	$date_meta = $provider['date_meta'];

	switch ( $view ) {
		case 'upcoming':
			return array(
				array(
					'key'     => mankai_portal_meta_key( $date_meta ),
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => mankai_portal_meta_key( $provider['status_meta'] ),
						'value'   => $provider['terminal_statuses'],
						'compare' => 'NOT IN',
					),
					array(
						'key'     => mankai_portal_meta_key( $provider['status_meta'] ),
						'compare' => 'NOT EXISTS',
					),
				),
			);
		case 'past':
			return array(
				array(
					'key'     => mankai_portal_meta_key( $date_meta ),
					'value'   => $today,
					'compare' => '<',
					'type'    => 'DATE',
				),
			);
		case 'nodate':
			return array(
				array(
					'relation' => 'OR',
					array(
						'key'     => mankai_portal_meta_key( $date_meta ),
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => mankai_portal_meta_key( $date_meta ),
						'value'   => '',
						'compare' => '=',
					),
				),
			);
		case 'no_show':
			return array(
				array(
					'key'   => mankai_portal_meta_key( $provider['status_meta'] ),
					'value' => 'no_show',
				),
			);
		default:
			return array();
	}
}

/**
 * The requested view, sanitized and checked against the provider's views; falls back to the provider's
 * default view when the request has none or an unknown one. Used by surfaces that read the view straight
 * from a request array instead of through the desktop workspace's fuller state (mankai_workspace_get_state()),
 * e.g. the mobile sessions list.
 *
 * @param array<string, mixed> $provider Provider config (views, default_view).
 * @param array<string, mixed> $src      Request source, e.g. $_GET.
 * @return string View slug.
 */
function mankai_workspace_resolve_requested_view( array $provider, array $src ) {
	$view = isset( $src['cp_view'] ) ? sanitize_key( (string) $src['cp_view'] ) : '';
	return isset( $provider['views'][ $view ] ) ? $view : (string) $provider['default_view'];
}

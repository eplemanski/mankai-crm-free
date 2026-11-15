<?php
/**
 * The Activity list's table header: When, Who and Kind are column filters (the shared column filter,
 * src/shell/column-filter.php), so they look and work like every records page's: the header shows what
 * is chosen, the choices are one per row, Clear drops them, and the list loads them in place
 * (src/shell/live-list.php). A choice keeps the search and the other columns' choices and starts from
 * the first page. The When column is the shared date range (src/shell/date-range.php); the Who column
 * is two labelled parts: who did it, and a search for the client it is about (src/shell/column-filter-search.php).
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Options for a column filter: a link for each choice that sets the filter to it, or, on the one in
 * force, drops it.
 *
 * @param array<string,string> $choices Value => label.
 * @param string               $filter  The filter's name (mankai_portal_activity_list_args()).
 * @param array<string,mixed>  $filters The view's filters.
 * @return array<int,array{label:string,count:null,active:bool,url:string}>
 */
function mankai_portal_activity_filter_options( array $choices, $filter, array $filters ) {
	$chosen  = (string) ( $filters[ $filter ] ?? '' );
	$options = array();
	foreach ( $choices as $value => $label ) {
		$on        = $chosen === (string) $value;
		$options[] = array(
			'label'  => (string) $label,
			'count'  => null,
			'active' => $on,
			'url'    => mankai_portal_activity_list_url( $filters, array( $filter => $on ? '' : $value ) ),
		);
	}
	return $options;
}

/**
 * What the Who column's filter is drawn from (the page, and the browser-drawn page through src/app/).
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,mixed> Arguments of mankai_admin_portal_column_filter_html().
 */
function mankai_portal_activity_who_filter_args( array $filters ) {
	$by      = (string) $filters['by'];
	$client  = (int) $filters['client'];
	$chosen  = array();
	$display = array();
	if ( '' !== $by ) {
		$display[] = mankai_portal_activity_who_choices()[ $by ];
	}
	if ( $client > 0 ) {
		$person    = mankai_admin_portal_column_filter_person( $client );
		$name      = '' !== mankai_portal_activity_user_name( $client ) ? mankai_portal_activity_user_name( $client ) : ( $person ? $person['name'] : __( 'A client', 'mankai-crm' ) );
		$display[] = $name;
		$chosen    = array(
			'id'         => $client,
			'name'       => $name,
			'sub'        => $person ? $person['email'] : '',
			'avatar_url' => $person ? $person['avatar_url'] : '',
			'url'        => mankai_portal_activity_list_url( $filters, array( 'client' => 0 ) ),
		);
	}
	return array(
		'key'       => 'act-who',
		'label'     => __( 'Who', 'mankai-crm' ),
		'display'   => $display ? implode( ' · ', $display ) : __( 'Who', 'mankai-crm' ),
		'active'    => '' !== $by || $client > 0,
		'kind'      => 'search',
		'sections'  => array(
			array(
				'label'   => __( 'Who did it', 'mankai-crm' ),
				'layout'  => 'pills',
				'options' => mankai_portal_activity_filter_options( mankai_portal_activity_who_choices(), 'by', $filters ),
			),
		),
		'search'    => array(
			'source'      => 'activity-clients',
			'url'         => mankai_portal_activity_client_url_template( $filters ),
			'label'       => __( 'About a client', 'mankai-crm' ),
			'placeholder' => __( 'Search clients…', 'mankai-crm' ),
			'list_label'  => __( 'Clients', 'mankai-crm' ),
			'chosen'      => $chosen,
		),
		'clear_url' => mankai_portal_activity_list_url(
			$filters,
			array(
				'by'     => '',
				'client' => 0,
			)
		),
	);
}

/**
 * The list's address with the client left for the search to fill in: __ID__ stands where their user ID goes
 * (the address builder keeps only a real number, so a number no client has is swapped for it).
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return string
 */
function mankai_portal_activity_client_url_template( array $filters ) {
	$sentinel = '987654321012';
	return str_replace( $sentinel, '__ID__', mankai_portal_activity_list_url( $filters, array( 'client' => $sentinel ) ) );
}

/**
 * Register the Who column's client search (src/shell/column-filter-search.php): the clients with the most
 * recent activity, and a search over the clients the log has events about.
 *
 * @param array<string,array<string,mixed>> $sources Sources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_activity_register_search_source( $sources ) {
	$sources['activity-clients'] = array(
		'recent_label' => __( 'Recently active', 'mankai-crm' ),
		'recent'       => 'mankai_portal_activity_recent_clients',
		'search'       => 'mankai_portal_activity_find_clients',
	);
	return $sources;
}
add_filter( 'mankai_admin_portal_column_filter_search_sources', 'mankai_portal_activity_register_search_source' );

/**
 * The clients with the most recent activity, newest first.
 *
 * @param int $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_activity_recent_clients( $limit ) {
	return mankai_admin_portal_column_filter_person_rows( array_keys( mankai_portal_activity_list_people() ), $limit );
}

/**
 * The clients the log has events about whose name or email holds what was typed.
 *
 * @param string $term  What was typed.
 * @param int    $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_activity_find_clients( $term, $limit ) {
	$found = mankai_admin_portal_column_filter_find_users( $term );
	return mankai_admin_portal_column_filter_person_rows( mankai_portal_activity_people_with_events( $found ), $limit );
}


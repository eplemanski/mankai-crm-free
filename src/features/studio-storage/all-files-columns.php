<?php
/**
 * Files › All files: the table's header. Kind, In, Client and Added are column filters (the shared column
 * filter, src/shell/column-filter.php), so they look and work like every records page's: the header shows what
 * is chosen, the choices are one per row, Clear drops them, and the list loads them in place
 * (src/shell/live-list.php). Kind and In are short lists; Client is a search over the shared client picker
 * (src/shell/column-filter-search.php); Added is the shared date range (src/shell/date-range.php). Size sorts.
 * A choice keeps the search, the order and the other columns' choices, and starts from the first page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The table's columns, for mankai_portal_storage_table_open().
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_storage_all_columns( array $filters ) {
	$base = mankai_portal_storage_all_list_url(
		$filters,
		array(
			'order' => '',
			'dir'   => '',
		)
	);
	return array(
		'name'   => array( 'label' => __( 'File', 'mankai-crm' ) ),
		'kind'   => array( 'html' => mankai_portal_storage_all_list_filter_html( 'kind', __( 'Kind', 'mankai-crm' ), mankai_portal_storage_kinds(), $filters ) ),
		'in'     => array( 'html' => mankai_portal_storage_all_list_filter_html( 'area', __( 'In', 'mankai-crm' ), array_column( mankai_portal_storage_areas(), 'label' ), $filters, array_keys( mankai_portal_storage_areas() ) ) ),
		'client' => array( 'html' => mankai_portal_storage_all_client_filter_html( $filters ) ),
		'added'  => array( 'html' => mankai_portal_storage_all_added_filter_html( $filters ) ),
		'size'   => array(
			'num'  => true,
			'html' => mankai_portal_storage_sort_heading( __( 'Size', 'mankai-crm' ), 'bytes', 'bytes' === $filters['order'] ? 'bytes' : '', (string) $filters['dir'], $base ),
		),
	);
}

/**
 * A short list as a column filter: a link for each choice that sets the filter to it, or, on the one in
 * force, drops it.
 *
 * @param string              $filter  The filter's name (kind or area).
 * @param string              $label   The column's name.
 * @param string[]            $labels  The choices' names.
 * @param array<string,mixed> $filters The view's filters.
 * @param string[]            $values  The choices' values, when they are not the names' keys.
 * @return string Escaped markup.
 */
function mankai_portal_storage_all_list_filter_html( $filter, $label, array $labels, array $filters, array $values = array() ) {
	$choices = $values ? array_combine( $values, array_values( $labels ) ) : $labels;
	$chosen  = (string) ( $filters[ $filter ] ?? '' );
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = $chosen === (string) $value;
		$options[] = array(
			'label'  => (string) $name,
			'count'  => null,
			'active' => $on,
			'url'    => mankai_portal_storage_all_list_url( $filters, array( $filter => $on ? '' : $value ) ),
		);
	}
	return mankai_admin_portal_column_filter_html(
		array(
			'key'       => 'files-' . $filter,
			'label'     => $label,
			'display'   => (string) ( $choices[ $chosen ] ?? $label ),
			'active'    => '' !== $chosen,
			'sections'  => array(
				array(
					'limit'   => count( $options ),
					'options' => $options,
				),
			),
			'clear_url' => mankai_portal_storage_all_list_url( $filters, array( $filter => '' ) ),
		)
	);
}

/**
 * The Added column's filter: the shared date range over the first and last day.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return string Escaped markup.
 */
function mankai_portal_storage_all_added_filter_html( array $filters ) {
	$args = mankai_portal_storage_all_args();
	return mankai_admin_portal_date_range_filter_html(
		array(
			'key'       => 'files-added',
			'label'     => __( 'Added', 'mankai-crm' ),
			'action'    => mankai_portal_storage_all_url(),
			'names'     => array(
				'from' => $args['from'],
				'to'   => $args['to'],
			),
			'from'      => (string) $filters['from'],
			'to'        => (string) $filters['to'],
			// The form sets the two days itself and hands on the rest of the view, as hidden fields.
			'carry'     => array_diff_key( mankai_portal_storage_all_query( $filters ), array_flip( array( $args['from'], $args['to'], $args['paged'] ) ) ),
			'clear_url' => mankai_portal_storage_all_list_url(
				$filters,
				array(
					'from' => '',
					'to'   => '',
				)
			),
		)
	);
}

/**
 * A client's name for a row or a header ('' when the account is gone).
 *
 * @param int $user_id The client.
 * @return string
 */
function mankai_portal_storage_client_name( $user_id ) {
	static $names = array();
	$user_id      = (int) $user_id;
	if ( $user_id <= 0 ) {
		return '';
	}
	if ( ! isset( $names[ $user_id ] ) ) {
		$user              = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		$names[ $user_id ] = $user ? (string) $user->display_name : '';
	}
	return $names[ $user_id ];
}

/**
 * The Client column's filter: a search for the client whose files to show.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return string Escaped markup.
 */
function mankai_portal_storage_all_client_filter_html( array $filters ) {
	$client = (int) $filters['client'];
	$chosen = array();
	$name   = '';
	if ( $client > 0 ) {
		$person = function_exists( 'mankai_admin_portal_column_filter_person' ) ? mankai_admin_portal_column_filter_person( $client ) : null;
		$name   = '' !== mankai_portal_storage_client_name( $client ) ? mankai_portal_storage_client_name( $client ) : __( 'A client', 'mankai-crm' );
		$chosen = array(
			'id'         => $client,
			'name'       => $name,
			'sub'        => $person ? $person['email'] : '',
			'avatar_url' => $person ? $person['avatar_url'] : '',
			'url'        => mankai_portal_storage_all_list_url( $filters, array( 'client' => 0 ) ),
		);
	}
	// The address builder keeps only a real number, so a number no client has stands where the search puts theirs.
	$sentinel = '987654321012';
	return mankai_admin_portal_column_filter_html(
		array(
			'key'       => 'files-client',
			'label'     => __( 'Client', 'mankai-crm' ),
			'display'   => '' !== $name ? $name : __( 'Client', 'mankai-crm' ),
			'active'    => $client > 0,
			'kind'      => 'search',
			'search'    => array(
				'source'      => 'files-clients',
				'url'         => str_replace( $sentinel, '__ID__', mankai_portal_storage_all_list_url( $filters, array( 'client' => $sentinel ) ) ),
				'placeholder' => __( 'Search clients…', 'mankai-crm' ),
				'list_label'  => __( 'Clients', 'mankai-crm' ),
				'chosen'      => $chosen,
			),
			'clear_url' => mankai_portal_storage_all_list_url( $filters, array( 'client' => 0 ) ),
		)
	);
}

/**
 * Register the Client column's search: the clients with the most stored, and a search over the clients who
 * have files at all.
 *
 * @param array<string,array<string,mixed>> $sources Sources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_storage_register_search_source( $sources ) {
	$sources['files-clients'] = array(
		'recent_label' => __( 'Most stored', 'mankai-crm' ),
		'recent'       => 'mankai_portal_storage_clients_with_most',
		'search'       => 'mankai_portal_storage_find_clients',
	);
	return $sources;
}
add_filter( 'mankai_admin_portal_column_filter_search_sources', 'mankai_portal_storage_register_search_source' );

/**
 * The clients who have files stored, the ones with the most first.
 *
 * @param int[] $among Only these clients (a search's matches); none for every client.
 * @param int   $limit Most ids.
 * @return int[] User ids.
 */
function mankai_portal_storage_client_ids( array $among, $limit ) {
	global $wpdb;
	if ( ! mankai_portal_storage_index_ready() ) {
		return array();
	}
	$among  = array_values( array_filter( array_map( 'absint', $among ) ) );
	$where  = 'client_user_id > 0' . ( $among ? ' AND client_user_id IN (' . implode( ',', array_fill( 0, count( $among ), '%d' ) ) . ')' : '' );
	$values = array_merge( array( mankai_portal_storage_items_table() ), $among, array( max( 1, (int) $limit ) ) );
	$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT client_user_id FROM %i WHERE {$where} GROUP BY client_user_id ORDER BY SUM( bytes ) DESC LIMIT %d", $values ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the index's own table; $where is fixed fragments and placeholders, and $values holds the table, one value per placeholder in $where, then the limit.
	return array_map( 'intval', (array) $ids );
}

/**
 * What the search offers before anything is typed: the clients with the most stored.
 *
 * @param int $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_storage_clients_with_most( $limit ) {
	return mankai_admin_portal_column_filter_person_rows( mankai_portal_storage_client_ids( array(), (int) $limit ), $limit );
}

/**
 * The clients with files whose name or email holds what was typed.
 *
 * @param string $term  What was typed.
 * @param int    $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_storage_find_clients( $term, $limit ) {
	$found = mankai_admin_portal_column_filter_find_users( $term );
	return $found ? mankai_admin_portal_column_filter_person_rows( mankai_portal_storage_client_ids( $found, (int) $limit ), $limit ) : array();
}

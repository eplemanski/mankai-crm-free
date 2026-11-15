<?php
/**
 * Resource `files`, All files (route `studio-storage/all`): the screen src/features/studio-storage/all-files-page.php
 * and all-files-columns.php print, as data, from the same functions: the page's own reading of the address
 * (mankai_portal_storage_all_filters()), the list (mankai_portal_storage_all_list()), every address a filter or a sort
 * links to (mankai_portal_storage_all_list_url()), the summary line, the pages and each row. The Client column's search
 * keeps its own endpoint (the `files-clients` source of the shared column filter search, CONTRACT.md 5c).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/files-subpage.php';

/**
 * `files-all`: every stored thing a page at a time, filtered by what the address says.
 *
 * @param array<string,mixed> $args The address's arguments (q, kind, in, client, from, to, order, dir, cp_files_page).
 * @return array<string,mixed>
 */
function mankai_app_files_op_all( array $args ) {
	mankai_app_files_load();
	mankai_portal_storage_index_refresh( 1.0 );
	$src = array();
	foreach ( mankai_portal_storage_all_args() as $name ) {
		if ( isset( $args[ $name ] ) && is_scalar( $args[ $name ] ) ) {
			$src[ $name ] = (string) $args[ $name ];
		}
	}
	$filters = mankai_portal_storage_all_filters( $src );
	$list    = mankai_portal_storage_all_list( $filters );
	$names   = mankai_portal_storage_all_args();
	$title   = __( 'All files', 'mankai-crm' );
	$data    = array(
		'screen'  => 'all',
		'title'   => $title,
		'header'  => mankai_app_shape_files_header(
			$title,
			mankai_portal_storage_url(),
			mankai_studio_storage_format_bytes( (int) $list['bytes'] ),
			array(
				array_merge(
					(array) mankai_app_shape_files_link( __( 'Export', 'mankai-crm' ), mankai_portal_storage_all_report_url( $filters ), 'download' ),
					array( 'title' => __( 'Download a CSV of what the list shows', 'mankai-crm' ) )
				),
			),
			array(
				'action'      => mankai_portal_storage_all_url(),
				'name'        => $names['search'],
				'value'       => (string) $filters['search'],
				'placeholder' => __( 'Search file names…', 'mankai-crm' ),
				'carry'       => array_diff_key( mankai_portal_storage_all_query( $filters ), array_flip( array( $names['search'], $names['paged'] ) ) ),
			)
		),
		'summary' => mankai_app_files_all_summary( $filters, $list ),
		'label'   => $title,
		'columns' => mankai_app_files_all_columns( $filters ),
		'empty'   => $list['rows'] ? '' : ( mankai_portal_storage_all_is_filtered( $filters ) ? __( 'No files match. Change a filter, or clear them all.', 'mankai-crm' ) : __( 'Nothing is stored yet.', 'mankai-crm' ) ),
		'rows'    => array_map( 'mankai_app_shape_files_all_row', $list['rows'] ),
		'pager'   => mankai_app_shape_files_pager(
			(int) $list['total'],
			mankai_portal_storage_all_page_size(),
			(int) $filters['paged'],
			mankai_portal_storage_all_url( array_merge( $filters, array( 'paged' => 1 ) ) ),
			__( 'files', 'mankai-crm' )
		),
	);
	return mankai_app_ok( $data, array( 'version' => mankai_app_version_of( $data ) ) );
}

/**
 * The line under the header: how many the list holds, how it is ordered, and the way back to everything.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @param array<string,mixed> $found   From mankai_portal_storage_all_list().
 * @return array<string,mixed>
 */
function mankai_app_files_all_summary( array $filters, array $found ) {
	$facts = array(
		mankai_app_files_fact_text(
			/* translators: %s: number of files */
			_n( '%s file', '%s files', (int) $found['total'], 'mankai-crm' ),
			array( array( 'bold' => number_format_i18n( (int) $found['total'] ) ) )
		),
	);
	if ( 'bytes' === $filters['order'] ) {
		$facts[] = array(
			mankai_app_files_node( ( 'asc' === $filters['dir'] ? __( 'Smallest first', 'mankai-crm' ) : __( 'Largest first', 'mankai-crm' ) ) . ' ' ),
			mankai_app_files_node(
				__( 'Newest first', 'mankai-crm' ),
				array(
					'url' => mankai_portal_storage_all_list_url(
						$filters,
						array(
							'order' => '',
							'dir'   => '',
						)
					),
				)
			),
		);
	} else {
		$facts[] = array( mankai_app_files_node( __( 'Newest first', 'mankai-crm' ) ) );
	}
	if ( mankai_portal_storage_all_is_filtered( $filters ) ) {
		$facts[] = array(
			mankai_app_files_node(
				__( 'Clear filters', 'mankai-crm' ),
				array(
					'url' => mankai_portal_storage_all_url(
						array(
							'order' => $filters['order'],
							'dir'   => $filters['dir'],
						)
					),
				)
			),
		);
	}
	return mankai_app_shape_files_summary( array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ), $facts );
}

/**
 * A short list as a column filter: each choice links to the view with that filter set to it, or, on the one in force,
 * dropped.
 *
 * @param string               $filter  The filter's name (kind or area).
 * @param string               $label   The column's name.
 * @param array<string,string> $choices Value => name.
 * @param array<string,mixed>  $filters The view's filters.
 * @return array<string,mixed>
 */
function mankai_app_files_all_list_filter( $filter, $label, array $choices, array $filters ) {
	$chosen  = (string) ( $filters[ $filter ] ?? '' );
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = $chosen === (string) $value;
		$options[] = array(
			'label'  => (string) $name,
			'active' => $on,
			'url'    => mankai_app_url( mankai_portal_storage_all_list_url( $filters, array( $filter => $on ? '' : $value ) ) ),
		);
	}
	return array(
		'label'     => (string) $label,
		'display'   => (string) ( $choices[ $chosen ] ?? $label ),
		'active'    => '' !== $chosen,
		'clear_url' => mankai_app_url( mankai_portal_storage_all_list_url( $filters, array( $filter => '' ) ) ),
		'options'   => $options,
	);
}

/**
 * The Added column's filter: the shared date range over the first and last day.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,mixed>
 */
function mankai_app_files_all_added_filter( array $filters ) {
	$args  = mankai_portal_storage_all_args();
	$day   = static fn( $ymd ) => '' !== (string) $ymd ? (string) date_i18n( __( 'M j, Y', 'mankai-crm' ), (int) strtotime( $ymd . ' 12:00:00' ) ) : '';
	$words = (string) mankai_admin_portal_date_range_words( (string) $filters['from'], (string) $filters['to'] );
	$quick = array();
	foreach ( mankai_admin_portal_date_range_quick_choices() as $choice ) {
		$quick[] = array(
			'label' => (string) $choice['label'],
			'from'  => (string) $choice['from'],
			'to'    => (string) $choice['to'],
		);
	}
	return array(
		'label'     => __( 'Added', 'mankai-crm' ),
		'display'   => '' !== $words ? $words : __( 'Added', 'mankai-crm' ),
		'active'    => '' !== $words,
		'clear_url' => mankai_app_url(
			mankai_portal_storage_all_list_url(
				$filters,
				array(
					'from' => '',
					'to'   => '',
				)
			)
		),
		'action'    => mankai_app_url( mankai_portal_storage_all_url() ),
		'names'     => array(
			'from' => $args['from'],
			'to'   => $args['to'],
		),
		'from'      => (string) $filters['from'],
		'to'        => (string) $filters['to'],
		'from_text' => $day( $filters['from'] ),
		'to_text'   => $day( $filters['to'] ),
		'carry'     => (object) array_diff_key( mankai_portal_storage_all_query( $filters ), array_flip( array( $args['from'], $args['to'], $args['paged'] ) ) ),
		'quick'     => $quick,
		'today'     => (string) wp_date( 'Y-m-d' ),
		'week'      => (int) get_option( 'start_of_week', 0 ),
	);
}

/**
 * The Client column's filter: a search for the client whose files to show.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,mixed>
 */
function mankai_app_files_all_client_filter( array $filters ) {
	$client = (int) $filters['client'];
	$chosen = null;
	$name   = '';
	if ( $client > 0 ) {
		$person = function_exists( 'mankai_admin_portal_column_filter_person' ) ? mankai_admin_portal_column_filter_person( $client ) : null;
		$name   = '' !== mankai_portal_storage_client_name( $client ) ? mankai_portal_storage_client_name( $client ) : __( 'A client', 'mankai-crm' );
		$chosen = array(
			'name'   => $name,
			'sub'    => $person ? (string) $person['email'] : '',
			'avatar' => mankai_app_shape_person_avatar( mankai_ui_person_avatar_parts( $name, $name . '#' . $client, 'sm', $person ? (string) $person['avatar_url'] : '' ) ),
			'url'    => mankai_app_url( mankai_portal_storage_all_list_url( $filters, array( 'client' => 0 ) ) ),
		);
	}
	// The address builder keeps only a real number, so a number no client has stands where the search puts theirs.
	$sentinel = '987654321012';
	return array(
		'label'       => __( 'Client', 'mankai-crm' ),
		'display'     => '' !== $name ? $name : __( 'Client', 'mankai-crm' ),
		'active'      => $client > 0,
		'clear_url'   => mankai_app_url( mankai_portal_storage_all_list_url( $filters, array( 'client' => 0 ) ) ),
		'url'         => mankai_app_url( str_replace( $sentinel, '__ID__', mankai_portal_storage_all_list_url( $filters, array( 'client' => $sentinel ) ) ) ),
		'placeholder' => __( 'Search clients…', 'mankai-crm' ),
		'list_label'  => __( 'Clients', 'mankai-crm' ),
		'chosen'      => $chosen,
	);
}

/**
 * The table's columns: the file, the Kind, In, Client and Added filters, and the Size sort.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return array<string,mixed>
 */
function mankai_app_files_all_columns( array $filters ) {
	$base  = mankai_portal_storage_all_list_url(
		$filters,
		array(
			'order' => '',
			'dir'   => '',
		)
	);
	$areas = array();
	foreach ( mankai_portal_storage_areas() as $key => $area ) {
		$areas[ $key ] = (string) $area['label'];
	}
	return array(
		'kind'   => mankai_app_files_all_list_filter( 'kind', __( 'Kind', 'mankai-crm' ), mankai_portal_storage_kinds(), $filters ),
		'area'   => mankai_app_files_all_list_filter( 'area', __( 'In', 'mankai-crm' ), $areas, $filters ),
		'client' => mankai_app_files_all_client_filter( $filters ),
		'added'  => mankai_app_files_all_added_filter( $filters ),
		'size'   => mankai_app_files_sort( __( 'Size', 'mankai-crm' ), 'bytes', 'bytes' === $filters['order'] ? 'bytes' : '', (string) $filters['dir'], $base ),
	);
}

/**
 * One stored thing's row: its small picture, name and what it is; its kind; the folder it is in and that folder's
 * area; whose it is; when it was added; its size.
 *
 * @param array<string,mixed> $item An index row.
 * @return array<string,mixed>
 */
function mankai_app_shape_files_all_row( array $item ) {
	$kinds  = mankai_portal_storage_kinds();
	$areas  = mankai_portal_storage_areas();
	$area   = (string) $item['area'];
	$folder = mankai_portal_storage_all_folder( (string) $item['folder_key'], $area );
	$client = (int) $item['client_user_id'];
	return array(
		'thumb'  => mankai_app_shape_files_thumb( $item ),
		'name'   => (string) $item['name'],
		'about'  => mankai_portal_storage_item_about( $item ),
		'kind'   => (string) ( $kinds[ (string) $item['kind'] ] ?? $kinds['other'] ),
		'folder' => array(
			'name' => $folder['name'],
			'url'  => mankai_app_url( $folder['url'] ),
		),
		'area'   => array(
			'key'   => sanitize_html_class( $area ),
			'label' => (string) ( $areas[ $area ]['label'] ?? '' ),
		),
		'client' => mankai_app_shape_files_client( $client, mankai_portal_storage_client_name( $client ), ( $client && function_exists( 'mankai_portal_client_profile_url' ) ) ? (string) mankai_portal_client_profile_url( $client ) : '' ),
		'added'  => mankai_app_shape_files_when( (int) $item['added_ts'] ),
		'size'   => mankai_studio_storage_format_bytes( (int) $item['bytes'] ),
	);
}

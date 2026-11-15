<?php
/**
 * Resource `files`, Folders and one folder (route `studio-storage/folders`): the screens
 * src/features/studio-storage/folders-page.php and folder-files-page.php print, as data, from the same functions: the
 * index's folders and items, each folder's identity, the facts under its name, the page's own request reading, sort
 * addresses and pages. One operation answers both, as the PHP page does: a `folder` argument names one folder, else
 * `in` names a top folder.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/files-subpage.php';

/**
 * `files-folders`: a top folder's rows, one folder's files, or the "gone" screen.
 *
 * @param array<string,mixed> $args The address's arguments: in, order, dir, cp_files_page, folder, view, q.
 * @return array<string,mixed>
 */
function mankai_app_files_op_folders( array $args ) {
	mankai_app_files_load();
	$src = array_map( 'strval', array_filter( $args, 'is_scalar' ) );
	if ( '' !== (string) ( $src['folder'] ?? '' ) ) {
		mankai_portal_storage_index_refresh( 1.0 );
		$data = mankai_app_files_folder_files( mankai_portal_storage_folder_files_request_from( $src ) );
	} else {
		mankai_portal_storage_index_refresh( 1.0 );
		$data = mankai_app_files_folders_list( mankai_portal_storage_folders_request_from( $src ) );
	}
	return mankai_app_ok( $data, array( 'version' => mankai_app_version_of( $data ) ) );
}

/**
 * The header action that opens the area's own page (the Galleries page for galleries, and so on).
 *
 * @param string $area gallery, print, message or upload.
 * @return array<string,mixed>|null
 */
function mankai_app_files_folders_record_link( $area ) {
	$pages = array(
		'gallery' => array( 'galleries', __( 'Open Galleries', 'mankai-crm' ) ),
		'print'   => array( 'print-orders', __( 'Open Print orders', 'mankai-crm' ) ),
		'message' => array( 'conversations', __( 'Open Messages', 'mankai-crm' ) ),
	);
	if ( ! isset( $pages[ $area ] ) || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return null;
	}
	return mankai_app_shape_files_link( $pages[ $area ][1], (string) mankai_admin_portal_url( $pages[ $area ][0] ), 'out' );
}

/**
 * A top folder: the galleries, print orders, conversations or groups of uploads, one row each.
 *
 * @param array{area:string,order:string,dir:string,page:int} $request From mankai_portal_storage_folders_request_from().
 * @return array<string,mixed>
 */
function mankai_app_files_folders_list( array $request ) {
	$area   = $request['area'];
	$areas  = mankai_portal_storage_areas();
	$totals = mankai_portal_storage_totals();
	$found  = mankai_portal_storage_folders(
		array(
			'area'     => $area,
			'order'    => $request['order'],
			'dir'      => $request['dir'],
			'page'     => $request['page'],
			'per_page' => 25,
		)
	);
	$sum    = $totals['areas'][ $area ];
	$base   = mankai_portal_storage_url( 'folders', array( 'in' => $area ) );
	$names  = array(
		'gallery' => __( 'Gallery', 'mankai-crm' ),
		'print'   => __( 'Print order', 'mankai-crm' ),
		'message' => __( 'Conversation', 'mankai-crm' ),
		'upload'  => __( 'Group', 'mankai-crm' ),
	);
	$sort   = static fn( $label, $key ) => mankai_app_files_sort( $label, $key, $request['order'], $request['dir'], $base );
	$cols   = array( mankai_app_files_column( 'name', $names[ $area ] ) );
	if ( 'upload' !== $area ) {
		$cols[] = mankai_app_files_column( 'client', __( 'Client', 'mankai-crm' ) );
		$cols[] = mankai_app_files_column( 'state', __( 'Status', 'mankai-crm' ) );
	}
	$cols[] = mankai_app_files_column( 'added', __( 'Last added', 'mankai-crm' ), array( 'sort' => $sort( __( 'Last added', 'mankai-crm' ), 'last_added' ) ) );
	$cols[] = mankai_app_files_column(
		'size',
		__( 'Size', 'mankai-crm' ),
		array(
			'num'  => true,
			'sort' => $sort( __( 'Size', 'mankai-crm' ), 'bytes' ),
		)
	);
	$cols[] = mankai_app_files_column( 'go', __( 'Open', 'mankai-crm' ), array( 'sr' => true ) );
	$kinds  = mankai_portal_storage_folder_kind_counts( array_column( $found['rows'], 'folder_key' ) );
	return array(
		'screen'  => 'folders',
		'area'    => $area,
		'title'   => (string) $areas[ $area ]['label'],
		'header'  => mankai_app_shape_files_header(
			(string) $areas[ $area ]['label'],
			mankai_portal_storage_url(),
			mankai_studio_storage_format_bytes( (int) $sum['bytes'] ),
			array( mankai_app_files_folders_record_link( $area ) )
		),
		'summary' => mankai_app_shape_files_summary(
			array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ),
			array(
				/* translators: 1: a count, 2: what is counted ("12", "galleries") */
				mankai_app_files_fact_text( __( '%1$s %2$s', 'mankai-crm' ), array( array( 'bold' => number_format_i18n( (int) $sum['folders'] ) ), 1 === (int) $sum['folders'] ? $areas[ $area ]['one'] : $areas[ $area ]['many'] ) ),
				array( mankai_app_files_node( mankai_portal_storage_count_words( (int) $sum['items'], 'other' ) ) ),
			)
		),
		'label'   => (string) $areas[ $area ]['label'],
		'columns' => $cols,
		'empty'   => $found['rows'] ? '' : __( 'Nothing is stored here yet.', 'mankai-crm' ),
		'rows'    => array_map(
			static fn( $folder ) => mankai_app_shape_files_folder_row( $folder, $kinds[ $folder['folder_key'] ] ?? array() ),
			$found['rows']
		),
		'pager'   => $found['rows'] ? mankai_app_shape_files_pager(
			(int) $found['total'],
			25,
			$request['page'],
			add_query_arg(
				array(
					'order' => $request['order'],
					'dir'   => $request['dir'],
				),
				$base
			),
			(string) $areas[ $area ]['many']
		) : null,
	);
}

/**
 * One folder's row of a top folder's table.
 *
 * @param array<string,mixed> $folder A folder row of the index.
 * @param array<string,int>   $kinds  How many photos, videos, documents and other files it holds.
 * @return array<string,mixed>
 */
function mankai_app_shape_files_folder_row( array $folder, array $kinds ) {
	$who    = mankai_portal_storage_folder_identity( $folder );
	$area   = (string) $folder['area'];
	$holds  = mankai_portal_storage_kinds_words( $kinds );
	$copies = max( 0, (int) $folder['bytes'] - (int) $folder['orig_bytes'] );
	return array(
		'area'   => $area,
		'name'   => $who['name'],
		'url'    => mankai_app_url( $who['url'] ),
		'holds'  => '' !== $holds ? $holds : __( 'Empty', 'mankai-crm' ),
		'client' => 'upload' === $area ? null : mankai_app_shape_files_client( (int) $folder['client_user_id'], $who['client_name'], $who['client_url'] ),
		'status' => 'upload' === $area ? null : mankai_app_shape_files_status( $who['status_label'], $who['status_tone'] ),
		'note'   => $who['note'],
		'added'  => mankai_app_shape_files_when( (int) $folder['last_added'] ),
		'size'   => mankai_studio_storage_format_bytes( (int) $folder['bytes'] ),
		/* translators: %s: a size, e.g. 4 MB */
		'copies' => ( $copies > 0 && 'upload' !== $area ) ? sprintf( __( '%s in smaller copies', 'mankai-crm' ), mankai_studio_storage_format_bytes( $copies ) ) : '',
	);
}

/**
 * One folder's files, or the screen an address gets when its folder is not in the index.
 *
 * @param array<string,mixed> $request From mankai_portal_storage_folder_files_request_from().
 * @return array<string,mixed>
 */
function mankai_app_files_folder_files( array $request ) {
	$folder = '' !== $request['key'] ? mankai_portal_storage_folder( $request['key'] ) : null;
	if ( ! $folder ) {
		return array(
			'screen'  => 'gone',
			'title'   => __( 'Folder', 'mankai-crm' ),
			'header'  => mankai_app_shape_files_header( __( 'Folder', 'mankai-crm' ), mankai_portal_storage_url(), '' ),
			'summary' => mankai_app_shape_files_summary( array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ), array() ),
			'empty'   => __( 'This folder is not here any more. It may have been deleted, or the files have not been counted yet.', 'mankai-crm' ),
		);
	}
	$who    = mankai_portal_storage_folder_identity( $folder );
	$area   = (string) $folder['area'];
	$grid   = 'grid' === $request['view'];
	$size   = $grid ? 60 : 50;
	$found  = mankai_portal_storage_items(
		array(
			'folder_key' => (string) $folder['folder_key'],
			'search'     => $request['search'],
			'order'      => $request['order'],
			'dir'        => $request['dir'],
			'page'       => $request['page'],
			'per_page'   => $size,
		)
	);
	$kept   = array_filter(
		array(
			'view' => $grid ? 'grid' : '',
			'q'    => rawurlencode( $request['search'] ),
		)
	);
	$base   = add_query_arg( $kept, mankai_portal_storage_folder_url( $folder ) );
	$record = array(
		'gallery' => __( 'Open gallery', 'mankai-crm' ),
		'print'   => __( 'Open print order', 'mankai-crm' ),
		'message' => __( 'Open conversation', 'mankai-crm' ),
	);
	$facts  = '' !== $request['search']
		? array(
			mankai_app_files_fact_text(
				/* translators: 1: number of files found, 2: what was searched for */
				_n( '%1$s file matches "%2$s"', '%1$s files match "%2$s"', (int) $found['total'], 'mankai-crm' ),
				array( array( 'bold' => number_format_i18n( (int) $found['total'] ) ), $request['search'] )
			),
			array(
				mankai_app_files_node(
					__( 'Show every file', 'mankai-crm' ),
					array( 'url' => remove_query_arg( 'q', $base ) )
				),
			),
		)
		: mankai_app_files_folder_facts( $folder, $who );
	return array(
		'screen'  => 'folder',
		'title'   => $who['name'],
		'view'    => $grid ? 'grid' : 'list',
		'header'  => mankai_app_shape_files_header(
			$who['name'],
			mankai_portal_storage_folder_up_url( $area ),
			mankai_studio_storage_format_bytes( (int) $folder['bytes'] ),
			array( isset( $record[ $area ] ) ? mankai_app_shape_files_link( $record[ $area ], (string) $who['record_url'], 'out' ) : null ),
			array(
				'action'      => mankai_portal_storage_folder_url( $folder ),
				'name'        => 'q',
				'value'       => $request['search'],
				'placeholder' => __( 'Search this folder…', 'mankai-crm' ),
				'carry'       => array_filter( array( 'view' => $grid ? 'grid' : '' ) ),
			),
			array(
				'list' => remove_query_arg( 'view', $base ),
				'grid' => add_query_arg( 'view', 'grid', $base ),
				'view' => $request['view'],
			)
		),
		'summary' => mankai_app_shape_files_summary( mankai_portal_storage_folder_path( $area ), $facts ),
		'label'   => $who['name'],
		'columns' => mankai_app_files_item_columns( $request, $base ),
		'empty'   => $found['rows'] ? '' : ( '' !== $request['search'] ? __( 'No file in this folder has that in its name.', 'mankai-crm' ) : __( 'Nothing is stored in this folder.', 'mankai-crm' ) ),
		'rows'    => array_map( 'mankai_app_shape_files_item_row', $found['rows'] ),
		'pager'   => $found['rows'] ? mankai_app_shape_files_pager(
			(int) $found['total'],
			$size,
			$request['page'],
			add_query_arg(
				array(
					'order' => $request['order'],
					'dir'   => $request['dir'],
				),
				$base
			),
			__( 'files', 'mankai-crm' )
		) : null,
	);
}

/**
 * The columns of one folder's table: the file, a note, when it was added and its size; three of them sort.
 *
 * @param array<string,mixed> $request From mankai_portal_storage_folder_files_request_from().
 * @param string              $base    The folder's address with what the person chose.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_files_item_columns( array $request, $base ) {
	$sort = static fn( $label, $key ) => mankai_app_files_sort( $label, $key, $request['order'], $request['dir'], $base );
	return array(
		mankai_app_files_column( 'name', __( 'File', 'mankai-crm' ), array( 'sort' => $sort( __( 'File', 'mankai-crm' ), 'name' ) ) ),
		mankai_app_files_column( 'note', __( 'Note', 'mankai-crm' ), array( 'sr' => true ) ),
		mankai_app_files_column( 'added', __( 'Added', 'mankai-crm' ), array( 'sort' => $sort( __( 'Added', 'mankai-crm' ), 'added_ts' ) ) ),
		mankai_app_files_column(
			'size',
			__( 'Size', 'mankai-crm' ),
			array(
				'num'  => true,
				'sort' => $sort( __( 'Size', 'mankai-crm' ), 'bytes' ),
			)
		),
	);
}

/**
 * What the line under a folder's name says: its state, whose it is, what it holds, how much is originals and how much
 * the smaller copies made from them, the plain note, and what the gallery holds.
 *
 * @param array<string,mixed> $folder The folder's row.
 * @param array<string,mixed> $who    From mankai_portal_storage_folder_identity().
 * @return array<int,array> Facts, each a list of nodes.
 */
function mankai_app_files_folder_facts( array $folder, array $who ) {
	$facts = array();
	if ( '' !== $who['status_label'] ) {
		$facts[] = array( mankai_app_files_node( $who['status_label'], array( 'tone' => sanitize_html_class( $who['status_tone'] ) ) ) );
	}
	if ( '' !== $who['client_name'] ) {
		$name = '' !== $who['client_url'] ? array(
			'link' => $who['client_name'],
			'url'  => $who['client_url'],
		) : array( 'bold' => $who['client_name'] );
		/* translators: %s: a client's name */
		$facts[] = mankai_app_files_fact_text( __( 'Client %s', 'mankai-crm' ), array( $name ) );
	}
	$kinds = mankai_portal_storage_folder_kind_counts( array( (string) $folder['folder_key'] ) );
	$holds = mankai_portal_storage_kinds_words( $kinds[ (string) $folder['folder_key'] ] ?? array() );
	if ( '' !== $holds ) {
		$facts[] = array( mankai_app_files_node( $holds ) );
	}
	$copies = max( 0, (int) $folder['bytes'] - (int) $folder['orig_bytes'] );
	if ( (int) $folder['orig_bytes'] > 0 && $copies > 0 ) {
		/* translators: %s: a size, e.g. 29 MB */
		$facts[] = mankai_app_files_fact_text( __( '%s originals', 'mankai-crm' ), array( array( 'bold' => mankai_studio_storage_format_bytes( (int) $folder['orig_bytes'] ) ) ) );
		/* translators: %s: a size, e.g. 4 MB */
		$facts[] = mankai_app_files_fact_text( __( '%s smaller copies', 'mankai-crm' ), array( array( 'bold' => mankai_studio_storage_format_bytes( $copies ) ) ) );
	}
	if ( '' !== $who['note'] ) {
		$facts[] = array( mankai_app_files_node( $who['note'] ) );
	}
	$facts[] = mankai_app_files_held_fact( $folder );
	return $facts;
}

/**
 * What the line under a gallery's name says about its held photos.
 *
 * @param array<string,mixed> $folder The folder's row.
 * @return array<int,array> Nodes; empty when the folder is not a gallery's or holds nothing.
 */
function mankai_app_files_held_fact( array $folder ) {
	if ( 'gallery' !== (string) ( $folder['area'] ?? '' ) ) {
		return array();
	}
	$id   = absint( $folder['folder_id'] ?? 0 );
	$held = mankai_portal_storage_held( $id )[ $id ] ?? null;
	if ( ! $held || $held['count'] <= 0 ) {
		return array();
	}
	$said = mankai_app_files_fact_text(
		/* translators: 1: number of held photos, 2: their size, e.g. 12 MB */
		_n( '%1$s held photo, %2$s.', '%1$s held photos, %2$s.', (int) $held['count'], 'mankai-crm' ),
		array( array( 'bold' => number_format_i18n( $held['count'] ) ), mankai_studio_storage_format_bytes( $held['bytes'] ) )
	);
	$last = count( $said ) - 1;
	if ( $last >= 0 && ! $said[ $last ]['bold'] && '' === $said[ $last ]['url'] ) {
		$said[ $last ]['text'] .= ' ' . mankai_portal_storage_held_when_words( $held );
		return $said;
	}
	$said[] = mankai_app_files_node( ' ' . mankai_portal_storage_held_when_words( $held ) );
	return $said;
}

/**
 * One stored thing's row: its small picture, its name and what it is, a note when something is off, when it was
 * added, and its size with what its smaller copies take.
 *
 * @param array<string,mixed> $item An index row.
 * @return array<string,mixed>
 */
function mankai_app_shape_files_item_row( array $item ) {
	$copies = max( 0, (int) $item['files'] - 1 );
	$extra  = max( 0, (int) $item['bytes'] - (int) $item['orig_bytes'] );
	return array(
		'thumb' => mankai_app_shape_files_thumb( $item ),
		'name'  => (string) $item['name'],
		'about' => mankai_portal_storage_item_about( $item ),
		'note'  => mankai_app_shape_files_note( $item ),
		'added' => mankai_app_shape_files_when( (int) $item['added_ts'] ),
		'size'  => mankai_studio_storage_format_bytes( (int) $item['bytes'] ),
		/* translators: 1: number of smaller copies of a photo or video, 2: their size, e.g. 146 KB */
		'extra' => ( $copies > 0 && $extra > 0 && (int) $item['orig_bytes'] > 0 ) ? sprintf( _n( '%1$s smaller copy, %2$s', '%1$s smaller copies, %2$s', $copies, 'mankai-crm' ), number_format_i18n( $copies ), mankai_studio_storage_format_bytes( $extra ) ) : '',
	);
}

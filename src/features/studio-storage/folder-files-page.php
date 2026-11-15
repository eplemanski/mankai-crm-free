<?php
/**
 * Files › one folder (route studio-storage/folders, with folder=g-3785): what one gallery, print order,
 * conversation, group of uploads, left-behind folder or folder of the CRM's own holds, one row a stored thing
 * (a photo with its smaller copies is one row), on the full-page frame every screen under the Files home shares
 * (page-frame.php): Close, the folder's name with its size in a pill, and its actions in the header (a search
 * of its file names, the list or grid switch, the way to its own record, the "?"); under it one calm line (whose
 * it is, what state it is in, what it holds), then the records table flat on the page, or the same things as a
 * grid of larger pictures.
 *
 * The rows come from the index (index-query.php), so this screen does not walk the disk; the small pictures
 * arrive in one request (thumbs.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the address asks this screen for.
 *
 * @return array{key:string,order:string,dir:string,page:int,view:string,search:string} key is '' when the
 *         address names no folder.
 */
function mankai_portal_storage_folder_files_request() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which folder, order and page to show; changes nothing.
	return mankai_portal_storage_folder_files_request_from(
		array(
			'folder'        => isset( $_GET['folder'] ) ? sanitize_text_field( wp_unslash( $_GET['folder'] ) ) : '',
			'order'         => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '',
			'dir'           => isset( $_GET['dir'] ) ? sanitize_text_field( wp_unslash( $_GET['dir'] ) ) : '',
			'cp_files_page' => isset( $_GET['cp_files_page'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_files_page'] ) ) : '',
			'view'          => isset( $_GET['view'] ) ? sanitize_text_field( wp_unslash( $_GET['view'] ) ) : '',
			'q'             => isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '',
		)
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * What a set of arguments asks this screen for: the page's address, or the browser screen's operation.
 *
 * @param array<string,string> $src folder, order, dir, cp_files_page, view and q, as typed ('' for none).
 * @return array{key:string,order:string,dir:string,page:int,view:string,search:string}
 */
function mankai_portal_storage_folder_files_request_from( array $src ) {
	$slug  = sanitize_text_field( (string) ( $src['folder'] ?? '' ) );
	$order = '' !== (string) ( $src['order'] ?? '' ) ? sanitize_key( (string) $src['order'] ) : 'bytes';
	$dir   = '' !== (string) ( $src['dir'] ?? '' ) ? sanitize_key( (string) $src['dir'] ) : 'desc';
	$page  = '' !== (string) ( $src['cp_files_page'] ?? '' ) ? absint( $src['cp_files_page'] ) : 1;
	$view  = '' !== (string) ( $src['view'] ?? '' ) ? sanitize_key( (string) $src['view'] ) : 'list';
	$find  = sanitize_text_field( (string) ( $src['q'] ?? '' ) );
	return array(
		'key'    => mankai_portal_storage_folder_key_from_slug( $slug ),
		'order'  => in_array( $order, array( 'bytes', 'added_ts', 'name' ), true ) ? $order : 'bytes',
		'dir'    => 'asc' === $dir ? 'asc' : 'desc',
		'page'   => max( 1, $page ),
		'view'   => 'grid' === $view ? 'grid' : 'list',
		'search' => function_exists( 'mb_substr' ) ? mb_substr( $find, 0, 100 ) : substr( $find, 0, 100 ),
	);
}

/**
 * The screen.
 *
 * @return void
 */
function mankai_portal_storage_folder_files_page() {
	mankai_portal_storage_index_refresh( 1.0 );
	$request = mankai_portal_storage_folder_files_request();
	$folder  = '' !== $request['key'] ? mankai_portal_storage_folder( $request['key'] ) : null;
	if ( ! $folder ) {
		mankai_portal_storage_folder_gone_page();
		return;
	}
	$who   = mankai_portal_storage_folder_identity( $folder );
	$area  = (string) $folder['area'];
	$grid  = 'grid' === $request['view'];
	$size  = $grid ? 60 : 50;
	$found = mankai_portal_storage_items(
		array(
			'folder_key' => (string) $folder['folder_key'],
			'search'     => $request['search'],
			'order'      => $request['order'],
			'dir'        => $request['dir'],
			'page'       => $request['page'],
			'per_page'   => $size,
		)
	);
	// The folder's address with what the person chose: the layout and the search (and, for the pages, the order).
	$kept = array_filter(
		array(
			'view' => $grid ? 'grid' : '',
			'q'    => rawurlencode( $request['search'] ),
		)
	);
	$base = add_query_arg( $kept, mankai_portal_storage_folder_url( $folder ) );

	mankai_portal_storage_subpage_header(
		$who['name'],
		mankai_portal_storage_folder_up_url( $area ),
		array(
			mankai_portal_storage_header_search( mankai_portal_storage_folder_url( $folder ), 'q', $request['search'], __( 'Search this folder…', 'mankai-crm' ), array_filter( array( 'view' => $grid ? 'grid' : '' ) ) ),
			mankai_portal_storage_header_views( remove_query_arg( 'view', $base ), add_query_arg( 'view', 'grid', $base ), $request['view'] ),
			mankai_portal_storage_folder_record_link( $area, $who['record_url'] ),
			mankai_portal_storage_header_help(),
		),
		mankai_studio_storage_format_bytes( (int) $folder['bytes'] )
	);

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-files-sub cp-files-folder-page">';
	echo '<h1 class="screen-reader-text">' . esc_html( $who['name'] ) . '</h1>';
	$facts = mankai_portal_storage_folder_facts( $folder, $who );
	if ( '' !== $request['search'] ) {
		/* translators: 1: number of files found, 2: what was searched for */
		$facts   = array( sprintf( esc_html( _n( '%1$s file matches "%2$s"', '%1$s files match "%2$s"', (int) $found['total'], 'mankai-crm' ) ), '<b>' . esc_html( number_format_i18n( (int) $found['total'] ) ) . '</b>', esc_html( $request['search'] ) ) );
		$facts[] = '<a class="cp-files-summary__link" href="' . esc_url( remove_query_arg( 'q', $base ) ) . '">' . esc_html__( 'Show every file', 'mankai-crm' ) . '</a>';
	}
	mankai_portal_storage_echo_summary( mankai_portal_storage_folder_path( $area ), $facts );
	if ( ! $found['rows'] ) {
		echo '<p class="cp-files-empty">' . esc_html( '' !== $request['search'] ? __( 'No file in this folder has that in its name.', 'mankai-crm' ) : __( 'Nothing is stored in this folder.', 'mankai-crm' ) ) . '</p></div>';
		return;
	}
	if ( $grid ) {
		mankai_portal_storage_folder_files_echo_grid( $found['rows'] );
	} else {
		mankai_portal_storage_table_open( mankai_portal_storage_folder_files_columns( $request, $base ), $who['name'] );
		foreach ( $found['rows'] as $item ) {
			mankai_portal_storage_folder_files_echo_row( $item );
		}
		mankai_portal_storage_table_close();
	}
	mankai_portal_storage_echo_pages(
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
	);
	echo '</div>';
	mankai_portal_storage_print_thumbs_script();
}

/**
 * The folder's things as a grid: a larger picture, the name, the size, and a note when something is off.
 *
 * @param array<int,array<string,mixed>> $items Index rows.
 * @return void
 */
function mankai_portal_storage_folder_files_echo_grid( array $items ) {
	echo '<ul class="cp-files-grid">';
	foreach ( $items as $item ) {
		$note = mankai_portal_storage_item_note( $item );
		echo '<li class="cp-files-grid__item">';
		echo mankai_portal_storage_thumb_html( $item, 'cp-files-thumb--large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
		echo '<span class="cp-files-grid__name" title="' . esc_attr( (string) $item['name'] ) . '">' . esc_html( (string) $item['name'] ) . '</span>';
		echo '<span class="cp-files-grid__sub"><span>' . esc_html( mankai_portal_storage_item_about( $item ) ) . '</span><b>' . esc_html( mankai_studio_storage_format_bytes( (int) $item['bytes'] ) ) . '</b></span>';
		if ( $note ) {
			echo '<span class="cp-admin-status cp-admin-status--sm cp-admin-status--solid cp-admin-status--' . esc_attr( sanitize_html_class( (string) $note['tone'] ) ) . ' cp-files-grid__note">' . esc_html( (string) $note['text'] ) . '</span>';
		}
		echo '</li>';
	}
	echo '</ul>';
}

/**
 * The screen an address gets when its folder is not in the index (deleted since, or never there).
 *
 * @return void
 */
function mankai_portal_storage_folder_gone_page() {
	mankai_portal_storage_subpage_header( __( 'Folder', 'mankai-crm' ), mankai_portal_storage_url(), array( mankai_portal_storage_header_help() ) );
	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-files-sub cp-files-folder-page">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Folder', 'mankai-crm' ) . '</h1>';
	mankai_portal_storage_echo_summary( array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ), array() );
	echo '<p class="cp-files-empty">' . esc_html__( 'This folder is not here any more. It may have been deleted, or the files have not been counted yet.', 'mankai-crm' ) . '</p>';
	echo '</div>';
}

/**
 * The levels above a folder, top first, for the line under the header.
 *
 * @param string $area The folder's area.
 * @return array<int,array{0:string,1:string}>
 */
function mankai_portal_storage_folder_path( $area ) {
	$areas = mankai_portal_storage_areas();
	$path  = array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) );
	if ( in_array( $area, array( 'gallery', 'print', 'message', 'upload' ), true ) ) {
		$path[] = array( (string) $areas[ $area ]['label'], mankai_portal_storage_folder_up_url( $area ) );
	} elseif ( mankai_portal_storage_view_exists( 'clean' ) ) {
		$path[] = array( __( 'Clean out', 'mankai-crm' ), mankai_portal_storage_url( 'clean' ) );
	}
	return $path;
}

/**
 * The header action that opens the folder's own record: the gallery, the print order or the conversation.
 *
 * @param string $area The folder's area.
 * @param string $url  The record's address ('' when it has none).
 * @return string Escaped markup; '' when there is nothing to open.
 */
function mankai_portal_storage_folder_record_link( $area, $url ) {
	$labels = array(
		'gallery' => __( 'Open gallery', 'mankai-crm' ),
		'print'   => __( 'Open print order', 'mankai-crm' ),
		'message' => __( 'Open conversation', 'mankai-crm' ),
	);
	return isset( $labels[ $area ] ) ? mankai_portal_storage_header_link( $labels[ $area ], (string) $url, 'out' ) : '';
}

/**
 * What the line under the header says about a folder: its state, whose it is, what it holds, and how much of
 * it is originals and how much the smaller copies made from them.
 *
 * @param array<string,mixed> $folder The folder's row.
 * @param array<string,mixed> $who    From mankai_portal_storage_folder_identity().
 * @return string[] Escaped facts for mankai_portal_storage_echo_summary().
 */
function mankai_portal_storage_folder_facts( array $folder, array $who ) {
	$facts = array();
	if ( '' !== $who['status_label'] ) {
		$facts[] = '<span class="cp-admin-status cp-admin-status--sm cp-admin-status--solid cp-admin-status--' . esc_attr( sanitize_html_class( $who['status_tone'] ) ) . '">' . esc_html( $who['status_label'] ) . '</span>';
	}
	if ( '' !== $who['client_name'] ) {
		$name = '' !== $who['client_url']
			? '<a class="cp-files-summary__link" href="' . esc_url( $who['client_url'] ) . '">' . esc_html( $who['client_name'] ) . '</a>'
			: '<b>' . esc_html( $who['client_name'] ) . '</b>';
		/* translators: %s: a client's name */
		$facts[] = sprintf( esc_html__( 'Client %s', 'mankai-crm' ), $name );
	}
	$kinds = mankai_portal_storage_folder_kind_counts( array( (string) $folder['folder_key'] ) );
	$holds = mankai_portal_storage_kinds_words( $kinds[ (string) $folder['folder_key'] ] ?? array() );
	if ( '' !== $holds ) {
		$facts[] = esc_html( $holds );
	}
	$copies = max( 0, (int) $folder['bytes'] - (int) $folder['orig_bytes'] );
	if ( (int) $folder['orig_bytes'] > 0 && $copies > 0 ) {
		/* translators: %s: a size, e.g. 29 MB */
		$facts[] = sprintf( esc_html__( '%s originals', 'mankai-crm' ), '<b>' . esc_html( mankai_studio_storage_format_bytes( (int) $folder['orig_bytes'] ) ) . '</b>' );
		/* translators: %s: a size, e.g. 4 MB */
		$facts[] = sprintf( esc_html__( '%s smaller copies', 'mankai-crm' ), '<b>' . esc_html( mankai_studio_storage_format_bytes( $copies ) ) . '</b>' );
	}
	if ( '' !== $who['note'] ) {
		$facts[] = esc_html( $who['note'] );
	}
	$facts[] = mankai_portal_storage_held_fact( $folder );
	return $facts;
}

/**
 * The table's columns. Name, Added and Size sort.
 *
 * @param array<string,mixed> $request From mankai_portal_storage_folder_files_request().
 * @param string              $base    The folder's address.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_storage_folder_files_columns( array $request, $base ) {
	return array(
		'name'  => array( 'html' => mankai_portal_storage_sort_heading( __( 'File', 'mankai-crm' ), 'name', $request['order'], $request['dir'], $base ) ),
		'note'  => array( 'sr' => __( 'Note', 'mankai-crm' ) ),
		'added' => array( 'html' => mankai_portal_storage_sort_heading( __( 'Added', 'mankai-crm' ), 'added_ts', $request['order'], $request['dir'], $base ) ),
		'size'  => array(
			'num'  => true,
			'html' => mankai_portal_storage_sort_heading( __( 'Size', 'mankai-crm' ), 'bytes', $request['order'], $request['dir'], $base ),
		),
	);
}

/**
 * The words and the colour of what can be off about a stored thing, by the flag the index keeps.
 *
 * @return array<string,array{text:string,tone:string}>
 */
function mankai_portal_storage_flag_notes() {
	$notes           = mankai_studio_storage_item_flag_notes();
	$notes['unused'] = array(
		'text' => __( 'Not in use', 'mankai-crm' ),
		'tone' => 'neutral',
	);
	return $notes;
}

/**
 * The note a stored thing carries: that its gallery holds it (a proof taken out after the client picked,
 * held.php), or what is off about it. Empty when there is nothing to say.
 *
 * @param array<string,mixed> $item An index row.
 * @return array{text:string,tone:string}|array{}
 */
function mankai_portal_storage_item_note( array $item ) {
	if ( mankai_portal_storage_item_is_held( $item ) ) {
		return array(
			'text' => __( 'Held', 'mankai-crm' ),
			'tone' => 'info',
		);
	}
	$notes = mankai_portal_storage_flag_notes();
	return $notes[ (string) ( $item['flag'] ?? '' ) ] ?? array();
}

/**
 * One stored thing's row: its small picture, its name and what it is, a note when something is off, when it
 * was added, and its size with what its smaller copies take.
 *
 * @param array<string,mixed> $item An index row.
 * @return void
 */
function mankai_portal_storage_folder_files_echo_row( array $item ) {
	$note   = mankai_portal_storage_item_note( $item );
	$when   = mankai_portal_storage_when_words( (int) $item['added_ts'] );
	$copies = max( 0, (int) $item['files'] - 1 );
	$extra  = max( 0, (int) $item['bytes'] - (int) $item['orig_bytes'] );

	echo '<tr class="cp-records-table__row">';
	echo '<td class="cp-records-table__td--name"><span class="cp-files-file">';
	echo mankai_portal_storage_thumb_html( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	echo '<span class="cp-files-file__text"><span class="cp-files-file__name">' . esc_html( (string) $item['name'] ) . '</span>';
	echo '<span class="cp-files-file__sub">' . esc_html( mankai_portal_storage_item_about( $item ) ) . '</span>';
	echo '</span></span></td>';
	echo '<td>';
	if ( $note ) {
		echo '<span class="cp-admin-status cp-admin-status--sm cp-admin-status--solid cp-admin-status--' . esc_attr( sanitize_html_class( (string) $note['tone'] ) ) . '">' . esc_html( (string) $note['text'] ) . '</span>';
	}
	echo '</td>';
	echo '<td class="cp-files-nowrap">';
	if ( '' !== $when['day'] ) {
		echo '<time class="cp-files-where" datetime="' . esc_attr( gmdate( 'c', (int) $item['added_ts'] ) ) . '" title="' . esc_attr( $when['full'] ) . '"><span>' . esc_html( $when['day'] ) . '</span><span class="cp-files-where__area">' . esc_html( $when['time'] ) . '</span></time>';
	}
	echo '</td>';
	echo '<td class="is-num"><span class="cp-files-where"><span class="cp-files-strong">' . esc_html( mankai_studio_storage_format_bytes( (int) $item['bytes'] ) ) . '</span>';
	if ( $copies > 0 && $extra > 0 && (int) $item['orig_bytes'] > 0 ) {
		/* translators: 1: number of smaller copies of a photo or video, 2: their size, e.g. 146 KB */
		echo '<span class="cp-files-where__area">' . esc_html( sprintf( _n( '%1$s smaller copy, %2$s', '%1$s smaller copies, %2$s', $copies, 'mankai-crm' ), number_format_i18n( $copies ), mankai_studio_storage_format_bytes( $extra ) ) ) . '</span>';
	}
	echo '</span></td>';
	echo '</tr>';
}

<?php
/**
 * Files › a top folder (route studio-storage/folders, with in=gallery, print, message or upload): the
 * galleries, the print orders, the conversations or the groups of uploads, one row each, on the full-page frame
 * every screen under the Files home shares (page-frame.php): Close, the name with its total size in a pill, and
 * the actions in the header; under it one line of figures and the records table flat on the page. Each top
 * folder is a screen of its own, reached from the home's Folders card; Close goes back there.
 *
 * The rows come from the index (index-query.php); names, clients and states from each folder's own record
 * (index-identity.php). A row opens that folder's files (folder-files-page.php): the same route with
 * folder=g-3785 in place of in.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the address asks this screen for.
 *
 * @return array{area:string,order:string,dir:string,page:int}
 */
function mankai_portal_storage_folders_request() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which tab, order and page to show; changes nothing.
	return mankai_portal_storage_folders_request_from(
		array(
			'in'            => isset( $_GET['in'] ) ? sanitize_text_field( wp_unslash( $_GET['in'] ) ) : '',
			'order'         => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '',
			'dir'           => isset( $_GET['dir'] ) ? sanitize_text_field( wp_unslash( $_GET['dir'] ) ) : '',
			'cp_files_page' => isset( $_GET['cp_files_page'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_files_page'] ) ) : '',
		)
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * What a set of arguments asks this screen for: the page's address, or the browser screen's operation.
 *
 * @param array<string,string> $src in, order, dir and cp_files_page, as typed ('' for none).
 * @return array{area:string,order:string,dir:string,page:int}
 */
function mankai_portal_storage_folders_request_from( array $src ) {
	$area  = '' !== (string) ( $src['in'] ?? '' ) ? sanitize_key( (string) $src['in'] ) : 'gallery';
	$order = '' !== (string) ( $src['order'] ?? '' ) ? sanitize_key( (string) $src['order'] ) : 'bytes';
	$dir   = '' !== (string) ( $src['dir'] ?? '' ) ? sanitize_key( (string) $src['dir'] ) : 'desc';
	$page  = '' !== (string) ( $src['cp_files_page'] ?? '' ) ? absint( $src['cp_files_page'] ) : 1;
	return array(
		'area'  => in_array( $area, array( 'gallery', 'print', 'message', 'upload' ), true ) ? $area : 'gallery',
		'order' => in_array( $order, array( 'bytes', 'last_added', 'items' ), true ) ? $order : 'bytes',
		'dir'   => 'asc' === $dir ? 'asc' : 'desc',
		'page'  => max( 1, $page ),
	);
}

/**
 * The screen.
 *
 * @return void
 */
function mankai_portal_storage_folders_page() {
	if ( isset( $_GET['folder'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; changes nothing.
		mankai_portal_storage_folder_files_page();
		return;
	}
	mankai_portal_storage_index_refresh( 1.0 );
	$request = mankai_portal_storage_folders_request();
	$area    = $request['area'];
	$areas   = mankai_portal_storage_areas();
	$totals  = mankai_portal_storage_totals();
	$found   = mankai_portal_storage_folders(
		array(
			'area'     => $area,
			'order'    => $request['order'],
			'dir'      => $request['dir'],
			'page'     => $request['page'],
			'per_page' => 25,
		)
	);

	$sum = $totals['areas'][ $area ];
	mankai_portal_storage_subpage_header(
		(string) $areas[ $area ]['label'],
		mankai_portal_storage_url(),
		array( mankai_portal_storage_folders_record_link( $area ), mankai_portal_storage_header_help() ),
		mankai_studio_storage_format_bytes( (int) $sum['bytes'] )
	);

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-files-sub cp-files-folders-page">';
	echo '<h1 class="screen-reader-text">' . esc_html( (string) $areas[ $area ]['label'] ) . '</h1>';
	/* translators: 1: a count, 2: what is counted ("12", "galleries") */
	$count = sprintf( __( '%1$s %2$s', 'mankai-crm' ), '<b>' . esc_html( number_format_i18n( (int) $sum['folders'] ) ) . '</b>', esc_html( 1 === (int) $sum['folders'] ? $areas[ $area ]['one'] : $areas[ $area ]['many'] ) );
	mankai_portal_storage_echo_summary(
		array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ),
		array( $count, esc_html( mankai_portal_storage_count_words( (int) $sum['items'], 'other' ) ) )
	);

	$base = mankai_portal_storage_url( 'folders', array( 'in' => $area ) );
	if ( ! $found['rows'] ) {
		echo '<p class="cp-files-empty">' . esc_html__( 'Nothing is stored here yet.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	mankai_portal_storage_table_open( mankai_portal_storage_folders_columns( $area, $request, $base ), (string) $areas[ $area ]['label'] );
	$kinds = mankai_portal_storage_folder_kind_counts( array_column( $found['rows'], 'folder_key' ) );
	foreach ( $found['rows'] as $folder ) {
		mankai_portal_storage_folders_echo_row( $folder, $kinds[ $folder['folder_key'] ] ?? array() );
	}
	mankai_portal_storage_table_close();
	mankai_portal_storage_echo_pages(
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
	);
	echo '</div>';
}

/**
 * The header action that opens the area's own page (the Galleries page for galleries, and so on).
 *
 * @param string $area gallery, print, message or upload.
 * @return string Escaped markup; '' for uploads, which have no page of their own.
 */
function mankai_portal_storage_folders_record_link( $area ) {
	$pages = array(
		'gallery' => array( 'galleries', __( 'Open Galleries', 'mankai-crm' ) ),
		'print'   => array( 'print-orders', __( 'Open Print orders', 'mankai-crm' ) ),
		'message' => array( 'conversations', __( 'Open Messages', 'mankai-crm' ) ),
	);
	if ( ! isset( $pages[ $area ] ) || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	return mankai_portal_storage_header_link( $pages[ $area ][1], (string) mankai_admin_portal_url( $pages[ $area ][0] ), 'out' );
}

/**
 * The table's columns for an area. Size and Last added sort.
 *
 * @param string              $area    gallery, print, message or upload.
 * @param array<string,mixed> $request From mankai_portal_storage_folders_request().
 * @param string              $base    The list's address with its tab.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_storage_folders_columns( $area, array $request, $base ) {
	$names   = array(
		'gallery' => __( 'Gallery', 'mankai-crm' ),
		'print'   => __( 'Print order', 'mankai-crm' ),
		'message' => __( 'Conversation', 'mankai-crm' ),
		'upload'  => __( 'Group', 'mankai-crm' ),
	);
	$columns = array(
		'name' => array( 'label' => $names[ $area ] ),
	);
	if ( 'upload' !== $area ) {
		$columns['client'] = array( 'label' => __( 'Client', 'mankai-crm' ) );
		$columns['state']  = array( 'label' => __( 'Status', 'mankai-crm' ) );
	}
	$columns['added'] = array( 'html' => mankai_portal_storage_sort_heading( __( 'Last added', 'mankai-crm' ), 'last_added', $request['order'], $request['dir'], $base ) );
	$columns['size']  = array(
		'num'  => true,
		'html' => mankai_portal_storage_sort_heading( __( 'Size', 'mankai-crm' ), 'bytes', $request['order'], $request['dir'], $base ),
	);
	$columns['go']    = array( 'sr' => __( 'Open', 'mankai-crm' ) );
	return $columns;
}

/**
 * One folder's row.
 *
 * @param array<string,mixed> $folder A folder row of the index.
 * @param array<string,int>   $kinds  How many photos, videos, documents and other files it holds.
 * @return void
 */
function mankai_portal_storage_folders_echo_row( array $folder, array $kinds ) {
	$who    = mankai_portal_storage_folder_identity( $folder );
	$area   = (string) $folder['area'];
	$holds  = mankai_portal_storage_kinds_words( $kinds );
	$when   = mankai_portal_storage_when_words( (int) $folder['last_added'] );
	$copies = max( 0, (int) $folder['bytes'] - (int) $folder['orig_bytes'] );

	echo '<tr class="cp-records-table__row' . ( '' !== $who['url'] ? ' is-link' : '' ) . '">';
	echo '<td class="cp-records-table__td--name"><span class="cp-files-file">';
	echo mankai_portal_storage_folder_icon( $area ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '<span class="cp-files-file__text">';
	echo '' !== $who['url']
		? '<a class="cp-files-file__name cp-records-table__open" href="' . esc_url( $who['url'] ) . '">' . esc_html( $who['name'] ) . '</a>'
		: '<span class="cp-files-file__name">' . esc_html( $who['name'] ) . '</span>';
	echo '<span class="cp-files-file__sub">' . esc_html( '' !== $holds ? $holds : __( 'Empty', 'mankai-crm' ) ) . '</span>';
	echo '</span></span></td>';
	if ( 'upload' !== $area ) {
		echo '<td>' . mankai_portal_storage_client_html( (int) $folder['client_user_id'], $who['client_name'], $who['client_url'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
		echo '<td><span class="cp-files-where">';
		if ( '' !== $who['status_label'] ) {
			echo '<span><span class="cp-admin-status cp-admin-status--sm cp-admin-status--solid cp-admin-status--' . esc_attr( sanitize_html_class( $who['status_tone'] ) ) . '">' . esc_html( $who['status_label'] ) . '</span></span>';
		}
		if ( '' !== $who['note'] ) {
			echo '<span class="cp-files-where__area">' . esc_html( $who['note'] ) . '</span>';
		}
		echo '</span></td>';
	}
	echo '<td class="cp-files-nowrap">' . ( '' !== $when['day'] ? '<time datetime="' . esc_attr( gmdate( 'c', (int) $folder['last_added'] ) ) . '" title="' . esc_attr( $when['full'] ) . '">' . esc_html( $when['day'] ) . '</time>' : '' ) . '</td>';
	echo '<td class="is-num"><span class="cp-files-where"><span class="cp-files-strong">' . esc_html( mankai_studio_storage_format_bytes( (int) $folder['bytes'] ) ) . '</span>';
	if ( $copies > 0 && 'upload' !== $area ) {
		/* translators: %s: a size, e.g. 4 MB */
		echo '<span class="cp-files-where__area">' . esc_html( sprintf( __( '%s in smaller copies', 'mankai-crm' ), mankai_studio_storage_format_bytes( $copies ) ) ) . '</span>';
	}
	echo '</span></td>';
	echo '<td class="cp-records-table__td--go">' . ( '' !== $who['url'] ? mankai_portal_storage_icon( 'chevron' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	echo '</tr>';
}

<?php
/**
 * Files › All files (route studio-storage/all): every stored thing in one list, on the full-page frame
 * (page-frame.php): Close back to the Files home, "All files" with the size of what the list holds in a pill,
 * and on the right the search, Export and the "?". Under the header one calm line (how many, and how to get
 * back to everything), then the records table flat on the page with its column filters
 * (all-files-columns.php) and the pages. Choosing a filter, an order or searching redraws the list in place
 * (src/shell/live-list.php); the export follows the filters.
 *
 * Rows come from the index (mankai_portal_storage_all_list(), all-files-request.php); nothing here walks the disk.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mankai_portal_storage_files_report', 'mankai_portal_storage_all_handle_report' );

/**
 * The screen.
 *
 * @return void
 */
function mankai_portal_storage_all_files_page() {
	mankai_portal_storage_index_refresh( 1.0 );
	$filters = mankai_portal_storage_all_request();
	$list    = mankai_portal_storage_all_list( $filters );
	$args    = mankai_portal_storage_all_args();
	$live    = function_exists( 'mankai_admin_portal_live_region_attrs' );

	$export  = '<a class="cp-ap-context-command-bar__item cp-files-header-link" href="' . esc_url( mankai_portal_storage_all_report_url( $filters ) ) . '"' . ( $live ? mankai_admin_portal_live_region_attrs( 'files-all-export' ) : '' ) . ' title="' . esc_attr__( 'Download a CSV of what the list shows', 'mankai-crm' ) . '">';
	$export .= mankai_portal_storage_icon( 'download' ) . '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Export', 'mankai-crm' ) . '</span></a>';
	mankai_portal_storage_subpage_header(
		__( 'All files', 'mankai-crm' ),
		mankai_portal_storage_url(),
		array(
			mankai_portal_storage_header_search(
				mankai_portal_storage_all_url(),
				$args['search'],
				(string) $filters['search'],
				__( 'Search file names…', 'mankai-crm' ),
				array_diff_key( mankai_portal_storage_all_query( $filters ), array_flip( array( $args['search'], $args['paged'] ) ) ),
				'files-all-search'
			),
			$export,
			mankai_portal_storage_header_help(),
		),
		mankai_studio_storage_format_bytes( (int) $list['bytes'] ),
		'files-all-total'
	);

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-files-sub cp-files-all-page">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'All files', 'mankai-crm' ) . '</h1>';
	echo '<div class="cp-files-live"' . ( $live ? mankai_admin_portal_live_region_attrs( 'files-all-list' ) : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an escaped attribute.
	mankai_portal_storage_all_echo_summary( $filters, $list );
	mankai_portal_storage_table_open( mankai_portal_storage_all_columns( $filters ), __( 'All files', 'mankai-crm' ), true );
	foreach ( $list['rows'] as $item ) {
		mankai_portal_storage_all_echo_row( $item );
	}
	if ( ! $list['rows'] ) {
		echo '<tr class="cp-records-table__row"><td colspan="6" class="cp-files-empty">' . esc_html( mankai_portal_storage_all_is_filtered( $filters ) ? __( 'No files match. Change a filter, or clear them all.', 'mankai-crm' ) : __( 'Nothing is stored yet.', 'mankai-crm' ) ) . '</td></tr>';
	}
	mankai_portal_storage_table_close();
	echo '<div data-cp-live-links>';
	mankai_portal_storage_echo_pages( (int) $list['total'], mankai_portal_storage_all_page_size(), (int) $filters['paged'], mankai_portal_storage_all_url( array_merge( $filters, array( 'paged' => 1 ) ) ), __( 'files', 'mankai-crm' ) );
	echo '</div></div></div>';
	mankai_portal_storage_print_thumbs_script();
}

/**
 * The line under the header: how many the list holds, how it is ordered, and the way back to everything.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @param array<string,mixed> $list    From mankai_portal_storage_all_list().
 * @return void
 */
function mankai_portal_storage_all_echo_summary( array $filters, array $list ) {
	$facts = array(
		/* translators: %s: number of files */
		sprintf( esc_html( _n( '%s file', '%s files', (int) $list['total'], 'mankai-crm' ) ), '<b>' . esc_html( number_format_i18n( (int) $list['total'] ) ) . '</b>' ),
	);
	if ( 'bytes' === $filters['order'] ) {
		$facts[] = esc_html( 'asc' === $filters['dir'] ? __( 'Smallest first', 'mankai-crm' ) : __( 'Largest first', 'mankai-crm' ) )
			. ' <a class="cp-files-summary__link" href="' . esc_url(
				mankai_portal_storage_all_list_url(
					$filters,
					array(
						'order' => '',
						'dir'   => '',
					)
				)
			) . '">' . esc_html__( 'Newest first', 'mankai-crm' ) . '</a>';
	} else {
		$facts[] = esc_html__( 'Newest first', 'mankai-crm' );
	}
	if ( mankai_portal_storage_all_is_filtered( $filters ) ) {
		$facts[] = '<a class="cp-files-summary__link" href="' . esc_url(
			mankai_portal_storage_all_url(
				array(
					'order' => $filters['order'],
					'dir'   => $filters['dir'],
				)
			)
		) . '">' . esc_html__( 'Clear filters', 'mankai-crm' ) . '</a>';
	}
	mankai_portal_storage_echo_summary( array( array( __( 'Files', 'mankai-crm' ), mankai_portal_storage_url() ) ), $facts, true );
}

/**
 * A folder's name and address for a row, looked up once a page however many of its files are listed.
 *
 * @param string $folder_key The folder.
 * @param string $area       Its area.
 * @return array{name:string,url:string}
 */
function mankai_portal_storage_all_folder( $folder_key, $area ) {
	static $folders = array();
	if ( ! isset( $folders[ $folder_key ] ) ) {
		$who                    = mankai_portal_storage_folder_identity(
			array(
				'folder_key' => (string) $folder_key,
				'area'       => (string) $area,
			)
		);
		$folders[ $folder_key ] = array(
			'name' => (string) $who['name'],
			'url'  => (string) $who['url'],
		);
	}
	return $folders[ $folder_key ];
}

/**
 * One stored thing's row: its small picture, name and what it is; its kind; the folder it is in and that
 * folder's area; whose it is; when it was added; its size.
 *
 * @param array<string,mixed> $item An index row.
 * @return void
 */
function mankai_portal_storage_all_echo_row( array $item ) {
	$kinds  = mankai_portal_storage_kinds();
	$areas  = mankai_portal_storage_areas();
	$area   = (string) $item['area'];
	$folder = mankai_portal_storage_all_folder( (string) $item['folder_key'], $area );
	$when   = mankai_portal_storage_when_words( (int) $item['added_ts'] );
	$client = (int) $item['client_user_id'];

	echo '<tr class="cp-records-table__row">';
	echo '<td class="cp-records-table__td--name"><span class="cp-files-file">';
	echo mankai_portal_storage_thumb_html( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	echo '<span class="cp-files-file__text"><span class="cp-files-file__name">' . esc_html( (string) $item['name'] ) . '</span>';
	echo '<span class="cp-files-file__sub">' . esc_html( mankai_portal_storage_item_about( $item ) ) . '</span>';
	echo '</span></span></td>';
	echo '<td class="cp-files-nowrap">' . esc_html( (string) ( $kinds[ (string) $item['kind'] ] ?? $kinds['other'] ) ) . '</td>';
	echo '<td class="cp-records-table__td--in"><span class="cp-files-where">';
	echo '' !== $folder['url']
		? '<a class="cp-files-where__folder" href="' . esc_url( $folder['url'] ) . '">' . esc_html( $folder['name'] ) . '</a>'
		: '<span class="cp-files-where__folder">' . esc_html( $folder['name'] ) . '</span>';
	echo '<span class="cp-files-where__area"><i class="cp-files-dot cp-files-tone--' . esc_attr( sanitize_html_class( $area ) ) . '"></i>' . esc_html( (string) ( $areas[ $area ]['label'] ?? '' ) ) . '</span></span></td>';
	echo '<td>' . mankai_portal_storage_client_html( $client, mankai_portal_storage_client_name( $client ), ( $client && function_exists( 'mankai_portal_client_profile_url' ) ) ? (string) mankai_portal_client_profile_url( $client ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	echo '<td class="cp-files-nowrap">';
	if ( '' !== $when['day'] ) {
		echo '<time class="cp-files-where" datetime="' . esc_attr( gmdate( 'c', (int) $item['added_ts'] ) ) . '" title="' . esc_attr( $when['full'] ) . '"><span>' . esc_html( $when['day'] ) . '</span><span class="cp-files-where__area">' . esc_html( $when['time'] ) . '</span></time>';
	}
	echo '</td>';
	echo '<td class="is-num cp-files-strong">' . esc_html( mankai_studio_storage_format_bytes( (int) $item['bytes'] ) ) . '</td>';
	echo '</tr>';
}

/**
 * Most rows an export holds.
 *
 * @return int
 */
function mankai_portal_storage_all_csv_limit() {
	return 5000;
}

/**
 * Download link for a view: its search, filters and order, not its page.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return string A raw URL (the page escapes it).
 */
function mankai_portal_storage_all_report_url( array $filters ) {
	$args = array_map( 'rawurlencode', mankai_portal_storage_all_query( array_merge( $filters, array( 'paged' => 1 ) ) ) );
	return add_query_arg(
		$args + array(
			'action'   => 'mankai_portal_storage_files_report',
			'_wpnonce' => wp_create_nonce( 'mankai_portal_storage_files_report' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The export as spreadsheet rows: a header, then each stored thing. A note closes a list that was cut short.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return array<int,array<int,string>>
 */
function mankai_portal_storage_all_csv_rows( array $filters ) {
	$kinds = mankai_portal_storage_kinds();
	$areas = mankai_portal_storage_areas();
	$rows  = array(
		array( __( 'File', 'mankai-crm' ), __( 'Kind', 'mankai-crm' ), __( 'In', 'mankai-crm' ), __( 'Area', 'mankai-crm' ), __( 'Client', 'mankai-crm' ), __( 'Added', 'mankai-crm' ), __( 'Size', 'mankai-crm' ), __( 'Bytes', 'mankai-crm' ), __( 'Files on disk', 'mankai-crm' ) ),
	);
	$total = 0;
	$limit = mankai_portal_storage_all_csv_limit();
	$pages = (int) ceil( $limit / 200 );
	for ( $page = 1; $page <= $pages; $page++ ) {
		$list  = mankai_portal_storage_all_list( $filters, 200, $page );
		$total = (int) $list['total'];
		foreach ( $list['rows'] as $item ) {
			$folder = mankai_portal_storage_all_folder( (string) $item['folder_key'], (string) $item['area'] );
			$rows[] = array(
				(string) $item['name'],
				(string) ( $kinds[ (string) $item['kind'] ] ?? $kinds['other'] ),
				$folder['name'],
				(string) ( $areas[ (string) $item['area'] ]['label'] ?? '' ),
				mankai_portal_storage_client_name( (int) $item['client_user_id'] ),
				(int) $item['added_ts'] > 0 ? wp_date( 'Y-m-d H:i', (int) $item['added_ts'] ) : '',
				mankai_studio_storage_format_bytes( (int) $item['bytes'] ),
				(string) (int) $item['bytes'],
				(string) (int) $item['files'],
			);
		}
		if ( count( $list['rows'] ) < 200 ) {
			break;
		}
	}
	$rows = array_slice( $rows, 0, $limit + 1 );
	if ( $total > count( $rows ) - 1 ) {
		$rows[] = array();
		/* translators: %s: how many rows the export holds, e.g. 5,000 */
		$rows[] = array( sprintf( __( 'These are the first %s. Use a filter for the rest.', 'mankai-crm' ), number_format_i18n( $limit ) ) );
	}
	return $rows;
}

/**
 * Send the export as a CSV download (admin-post).
 *
 * @return void
 */
function mankai_portal_storage_all_handle_report() {
	check_admin_referer( 'mankai_portal_storage_files_report' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$filters = array_merge( mankai_portal_storage_all_request(), array( 'paged' => 1 ) );
	mankai_portal_report_csv_send( mankai_portal_storage_all_csv_rows( $filters ), 'files-' . wp_date( 'Y-m-d' ) );
}

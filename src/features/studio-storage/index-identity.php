<?php
/**
 * Files: what a folder of the index is called, whose it is, what state it is in and where it leads.
 *
 * The index (index-table.php) keeps sizes and counts; names, clients and states are read from the folder's own
 * record each time (folder-facts.php), so a renamed gallery or a delivered one shows at once. Folders that have
 * no record (uploads grouped by what they are, left-behind folders, the CRM's own) get their words here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Files address: the home, or one of the screens under it.
 *
 * @param string              $view '' (home), folders, browse, all or clean.
 * @param array<string,mixed> $args Query arguments.
 * @return string
 */
function mankai_portal_storage_url( $view = '', array $args = array() ) {
	$view  = sanitize_key( (string) $view );
	$route = 'studio-storage' . ( '' !== $view ? '/' . $view : '' );
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( $route, $args ) : add_query_arg( array_merge( array( 'route' => $route ), $args ), admin_url( 'admin.php?page=mankai' ) );
}

/**
 * Whether a Files screen is built yet. The home links only to the ones that are, so a screen appears in the
 * header and on the cards the day its page function exists.
 *
 * @param string $view folders, all or clean.
 * @return bool
 */
function mankai_portal_storage_view_exists( $view ) {
	$pages = array(
		'folders' => 'mankai_portal_storage_folders_page',
		'all'     => 'mankai_portal_storage_all_files_page',
		'clean'   => 'mankai_portal_storage_clean_page',
	);
	return isset( $pages[ $view ] ) && function_exists( $pages[ $view ] );
}

/**
 * A folder's key as an address carries it: g:3785 is g-3785 (what the page before Files called it too).
 *
 * @param string $folder_key A folder key of the index.
 * @return string
 */
function mankai_portal_storage_folder_slug( $folder_key ) {
	$parts = explode( ':', (string) $folder_key, 2 );
	return isset( $parts[1] ) ? $parts[0] . '-' . $parts[1] : '';
}

/**
 * The folder key an address names: g-3785 is g:3785. The page before Files called a gallery folder with no
 * gallery o-1842; that is lg:1842 now.
 *
 * @param string $slug What the address carries.
 * @return string '' when it names no folder.
 */
function mankai_portal_storage_folder_key_from_slug( $slug ) {
	if ( ! preg_match( '/^(g|p|c|o|u|s|lg|lc|lp|lu)-([a-z0-9_-]{1,60})$/', strtolower( (string) $slug ), $m ) ) {
		return '';
	}
	return ( 'o' === $m[1] ? 'lg' : $m[1] ) . ':' . $m[2];
}

/**
 * The words for a group of uploads, by what the uploads are.
 *
 * @param string $what The upload's kind as the private-media feature recorded it ('' or unknown: other).
 * @return string
 */
function mankai_portal_storage_upload_group_label( $what ) {
	$labels = array(
		'questionnaire_file' => __( 'Form uploads', 'mankai-crm' ),
		'expense_receipt'    => __( 'Receipts', 'mankai-crm' ),
		'project_file'       => __( 'Session files', 'mankai-crm' ),
		'client_upload'      => __( 'Client uploads', 'mankai-crm' ),
		'gallery'            => __( 'Older gallery photos', 'mankai-crm' ),
		'message'            => __( 'Message files', 'mankai-crm' ),
		'document'           => __( 'Documents', 'mankai-crm' ),
		'filebase'           => __( 'Media library', 'mankai-crm' ),
	);
	return $labels[ (string) $what ] ?? __( 'Other uploads', 'mankai-crm' );
}

/**
 * A folder's name, client, state and links.
 *
 * @param array<string,mixed> $folder A folder row (folder_key, area, and folder_id when the caller has it).
 * @return array{name:string,client_name:string,client_url:string,status_label:string,status_tone:string,note:string,record_url:string,url:string}
 *         note is one plain line about the folder (why it is left behind, when its gallery closed); record_url
 *         opens the gallery, order or conversation itself; url opens the folder's files inside Files.
 */
function mankai_portal_storage_folder_identity( array $folder ) {
	$key  = (string) ( $folder['folder_key'] ?? '' );
	$area = (string) ( $folder['area'] ?? '' );
	$id   = (int) ( $folder['folder_id'] ?? 0 );
	if ( ! $id ) {
		// A row that carries only the key (a recent upload): a numbered folder's key ends in its number.
		$id = (int) substr( (string) strrchr( $key, ':' ), 1 );
	}
	$out   = array(
		'name'         => $key,
		'client_name'  => '',
		'client_url'   => '',
		'status_label' => '',
		'status_tone'  => 'neutral',
		'note'         => '',
		'record_url'   => '',
		'url'          => mankai_portal_storage_folder_url( $folder ),
	);
	$kinds = array(
		'gallery' => 'gallery',
		'print'   => 'print',
		'message' => 'conversation',
	);
	if ( isset( $kinds[ $area ] ) && $id ) {
		$who                 = mankai_studio_storage_folder_identity( $kinds[ $area ], $id );
		$out['name']         = (string) $who['name'];
		$out['client_name']  = (string) $who['clientName'];
		$out['client_url']   = (string) $who['clientUrl'];
		$out['status_label'] = (string) $who['statusLabel'];
		$out['status_tone']  = (string) $who['statusTone'];
		$out['record_url']   = (string) $who['openUrl'];
		$out['note']         = 'gallery' === $area ? mankai_portal_storage_gallery_closed_note( $id ) : '';
		return $out;
	}
	if ( 'upload' === $area ) {
		$out['name'] = mankai_portal_storage_upload_group_label( substr( $key, 2 ) );
		return $out;
	}
	$words       = mankai_portal_storage_unowned_folder_words( $key, $id );
	$out['name'] = $words['name'];
	$out['note'] = $words['note'];
	if ( 'left' === $area ) {
		$out['status_label'] = __( 'No owner', 'mankai-crm' );
		$out['status_tone']  = 'warning';
	}
	return $out;
}

/**
 * The name and the plain reason of a folder that has no record: left behind, or one of the CRM's own.
 *
 * @param string $key The folder's key.
 * @param int    $id  Its number, when it has one.
 * @return array{name:string,note:string}
 */
function mankai_portal_storage_unowned_folder_words( $key, $id ) {
	$prefix = (string) strtok( (string) $key, ':' );
	$words  = array(
		/* translators: %d: the number of a deleted gallery */
		'lg' => array( sprintf( __( 'Gallery %d', 'mankai-crm' ), $id ), __( 'The gallery was deleted. Its folder is still here.', 'mankai-crm' ) ),
		/* translators: %d: the number of a deleted conversation */
		'lc' => array( sprintf( __( 'Conversation %d', 'mankai-crm' ), $id ), __( 'The conversation was deleted. Its files are still here.', 'mankai-crm' ) ),
		/* translators: %d: the number of a deleted print order */
		'lp' => array( sprintf( __( 'Print order %d', 'mankai-crm' ), $id ), __( 'The print order was deleted. Its files are still here.', 'mankai-crm' ) ),
		/* translators: %d: the number of a deleted upload */
		'lu' => array( sprintf( __( 'Upload %d', 'mankai-crm' ), $id ), __( 'The upload was deleted from the media library. Its files are still here.', 'mankai-crm' ) ),
	);
	if ( isset( $words[ $prefix ] ) ) {
		return array(
			'name' => $words[ $prefix ][0],
			'note' => $words[ $prefix ][1],
		);
	}
	$own = array(
		's:watermarks' => array( __( 'Watermark copies', 'mankai-crm' ), __( 'Watermarked copies of gallery photos. The CRM makes a new one whenever it needs it.', 'mankai-crm' ) ),
		's:backups'    => array( __( 'Backups', 'mankai-crm' ), __( 'Copies the CRM kept when it moved older records.', 'mankai-crm' ) ),
		's:tmp'        => array( __( 'Unfinished uploads', 'mankai-crm' ), __( 'Gallery uploads that were started and not finished.', 'mankai-crm' ) ),
		's:other'      => array( __( 'Other files', 'mankai-crm' ), __( 'Files in private storage that the CRM did not put there.', 'mankai-crm' ) ),
	);
	return array(
		'name' => $own[ $key ][0] ?? (string) $key,
		'note' => $own[ $key ][1] ?? '',
	);
}

/**
 * "Closed Oct 6" for a gallery past its closing date, '' while it is open.
 *
 * @param int $gallery_id The gallery.
 * @return string
 */
function mankai_portal_storage_gallery_closed_note( $gallery_id ) {
	if ( ! function_exists( 'mankai_portal_gallery_is_expired' ) || ! mankai_portal_gallery_is_expired( $gallery_id ) ) {
		return '';
	}
	$date = function_exists( 'mankai_portal_gallery_expiry_sanitize_date' ) ? mankai_portal_gallery_expiry_sanitize_date( get_post_meta( $gallery_id, 'mankai_expiry_date', true ) ) : '';
	$day  = '' !== $date ? DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() ) : false;
	if ( ! $day ) {
		return _x( 'Closed', 'gallery status: closed to new uploads', 'mankai-crm' );
	}
	/* translators: %s: the last day a gallery was open, e.g. Oct 6 */
	return sprintf( __( 'Closed %s', 'mankai-crm' ), mankai_portal_client_date( 'short', $day->getTimestamp() ) );
}

/**
 * Where a folder's row leads inside Files: the screen that lists its files (folder-files-page.php).
 *
 * @param array<string,mixed> $folder A folder row (folder_key).
 * @return string '' for a row with no key.
 */
function mankai_portal_storage_folder_url( array $folder ) {
	$slug = mankai_portal_storage_folder_slug( (string) ( $folder['folder_key'] ?? '' ) );
	return '' !== $slug ? mankai_portal_storage_url( 'folders', array( 'folder' => $slug ) ) : '';
}

/**
 * One level up from a folder: the list of its area's folders, or Clean out for a folder that has no owner or
 * is one of the CRM's own.
 *
 * @param string $area The folder's area.
 * @return string
 */
function mankai_portal_storage_folder_up_url( $area ) {
	if ( in_array( $area, array( 'gallery', 'print', 'message', 'upload' ), true ) ) {
		return mankai_portal_storage_url( 'folders', array( 'in' => $area ) );
	}
	return mankai_portal_storage_view_exists( 'clean' ) ? mankai_portal_storage_url( 'clean' ) : mankai_portal_storage_url();
}

<?php
/**
 * The client's Galleries page (gallery-list.php): the files staff attached to a session before galleries
 * existed, one card per session, each file with its download link. They used to be on the Deliverables
 * page, which is gone. Nothing attaches new ones: the classic session editor box that did is removed, and
 * WordPress's own session editor always opens the CRM (src/features/sessions/classic-editor-guard.php).
 * Files saved before stay downloadable here.
 *
 * Loaded from gallery-list.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cards of files saved on the client's own sessions, newest session first (up to 50 sessions).
 *
 * @param int $user_id The signed-in client.
 * @return string HTML, '' when none of their sessions has a file.
 */
function mankai_portal_gal_list_files_html( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return '';
	}
	$sessions = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'     => 'mankai_delivered_files',
					'compare' => 'EXISTS',
				),
			),
		)
	);
	$html     = '';
	foreach ( $sessions as $sess_post ) {
		$files = get_post_meta( $sess_post->ID, 'mankai_delivered_files', true );
		$list  = is_array( $files ) ? mankai_portal_gal_list_files_list_html( $files ) : '';
		if ( '' === $list ) {
			continue;
		}
		/* translators: %d: session ID */
		$title = '' !== (string) $sess_post->post_title ? (string) $sess_post->post_title : sprintf( __( 'Session #%d', 'mankai-crm' ), (int) $sess_post->ID );
		/* translators: %d: number of files */
		$count = sprintf( _n( '%d file', '%d files', count( $files ), 'mankai-crm' ), count( $files ) );
		$html .= '<section class="cp-card cp-gal-files__session"><div class="cp-gal-files__head"><h3 class="cp-gal-files__title">' . esc_html( $title ) . '</h3><span class="cp-gal-files__count">' . esc_html( $count ) . '</span></div>' . $list . '</section>';
	}
	if ( '' === $html ) {
		return '';
	}
	mankai_portal_gal_list_files_enqueue_style();
	return '<div class="cp-gal-files">' . $html . '</div>';
}

/**
 * The files section's stylesheet (assets/css/portal-gallery-files.css). Client routes draw before
 * wp_head, so it is queued while the page draws, only when there are files to show.
 *
 * @return void
 */
function mankai_portal_gal_list_files_enqueue_style() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_style' ) ) {
		return;
	}
	$rel = 'assets/css/portal-gallery-files.css';
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : false;
	wp_enqueue_style( 'mankai-portal-gallery-files', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, $ver ) : $ver );
}

/**
 * One session's files: each with an icon for its kind, its name, its size and Download.
 *
 * @param array<int,array<string,mixed>> $files The session's mankai_delivered_files meta.
 * @return string HTML, '' when no file has a link.
 */
function mankai_portal_gal_list_files_list_html( array $files ) {
	$items = '';
	foreach ( $files as $file ) {
		if ( ! is_array( $file ) || empty( $file['url'] ) ) {
			continue;
		}
		$filename = sanitize_text_field( (string) ( $file['filename'] ?? basename( (string) $file['url'] ) ) );
		$label    = sanitize_text_field( (string) ( $file['label'] ?? '' ) );
		$label    = '' !== $label ? $label : $filename;
		$bytes    = absint( $file['filesize'] ?? 0 );
		$meta     = $bytes && function_exists( 'mankai_gallery_size_text' ) ? mankai_gallery_size_text( $bytes ) : ( $filename !== $label ? $filename : '' );
		$items   .= '<div class="cp-gal-files__item">';
		$items   .= '<span class="cp-gal-files__icon">' . mankai_portal_gal_list_file_icon( strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ), (string) ( $file['mime_type'] ?? '' ) ) . '</span>';
		$items   .= '<span class="cp-gal-files__info"><span class="cp-gal-files__name" title="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</span>';
		$items   .= '' !== $meta ? '<span class="cp-gal-files__meta">' . esc_html( $meta ) . '</span>' : '';
		$items   .= '</span>';
		$items   .= '<a href="' . esc_url( (string) $file['url'] ) . '" class="cp-gal-files__dl" download>' . mankai_portal_gal_list_file_icon( 'download', '' ) . ' ' . esc_html__( 'Download', 'mankai-crm' ) . '</a>';
		$items   .= '</div>';
	}
	return '' !== $items ? '<div class="cp-gal-files__list">' . $items . '</div>' : '';
}

/**
 * A file's icon: Download, or its kind (an archive, an image, a PDF, else a plain file).
 *
 * @param string $ext  Lowercase file extension, or 'download' for the Download button's arrow.
 * @param string $mime The file's MIME type, '' when unknown.
 * @return string Fixed SVG markup.
 */
function mankai_portal_gal_list_file_icon( $ext, $mime ) {
	$open = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
	if ( in_array( $ext, array( 'download', 'zip', 'tar', 'gz', '7z' ), true ) ) {
		return $open . '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
	}
	if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'tiff', 'tif', 'heic' ), true ) || 0 === strpos( (string) $mime, 'image/' ) ) {
		return $open . '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
	}
	$page = $open . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>';
	return ( 'pdf' === $ext || 'application/pdf' === $mime ) ? $page . '<path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg>' : $page . '</svg>';
}

<?php
/**
 * Overview hub: the files staff attached to a session before galleries existed, one Download row each on
 * that session's slide. They used to be on the client's Galleries list page, which is gone; nothing attaches
 * new ones (the classic session editor box that did is removed, and WordPress's own session editor always
 * opens the CRM), so files saved before stay downloadable here.
 *
 * Loaded from dashboard-home.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Download rows for a session's saved files, in the This-session list. Only the session's own client
 * sees them.
 *
 * @param int      $session_id Session post ID.
 * @param callable $mark       Marks a URL as listed, returns false when it already was.
 * @return string HTML, '' when the session holds no file or is not the signed-in client's.
 */
function mankai_portal_home_hub_file_rows( $session_id, $mark ) {
	$session_id = absint( $session_id );
	$user_id    = get_current_user_id();
	if ( ! $session_id || ! $user_id || absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ) !== $user_id ) {
		return '';
	}
	$files = get_post_meta( $session_id, 'mankai_delivered_files', true );
	if ( ! is_array( $files ) ) {
		return '';
	}
	$html = '';
	foreach ( $files as $file ) {
		$url = is_array( $file ) ? (string) ( $file['url'] ?? '' ) : '';
		if ( '' === $url || ! $mark( $url ) ) {
			continue;
		}
		$filename = sanitize_text_field( (string) ( $file['filename'] ?? basename( $url ) ) );
		$label    = sanitize_text_field( (string) ( $file['label'] ?? '' ) );
		$bytes    = absint( $file['filesize'] ?? 0 );
		$size     = $bytes && function_exists( 'mankai_gallery_size_text' ) ? mankai_gallery_size_text( $bytes ) : '';
		$html    .= mankai_portal_home_render_hub_row( 'folder', 'ok', '' !== $label ? $label : $filename, $size, __( 'Download', 'mankai-crm' ), $url );
	}
	return $html;
}

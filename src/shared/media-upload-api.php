<?php
/**
 * WordPress's media upload functions, loaded from core the standard way before an upload is stored.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load media_handle_upload() and the two files it uses. media_handle_upload() (media.php) stores the file with
 * wp_handle_upload() (file.php) and builds its sizes with wp_generate_attachment_metadata() (image.php), so all three
 * are loaded, as its documentation says; each only when WordPress has not loaded it already (on admin screens it has).
 *
 * @return void
 */
function mankai_portal_require_media_upload_api() {
	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	if ( ! function_exists( 'media_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
	}
}

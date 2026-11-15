<?php
/**
 * Keeps the plugin's private files out of the Media Library.
 *
 * Message files, questionnaire uploads, expense receipts and client deliverables are attachments, so
 * WordPress offers them in the Media Library grid and list, in the picker window every screen opens,
 * and in the REST media list the block editor reads. A private file has no public thumbnails, so core
 * built an address for each one next to the signed delivery link, and every one of them was a page
 * that does not exist: one full WordPress 404 per tile. A grid of them held every PHP process the
 * host allows and the whole site timed out.
 *
 * One test removes them from every one of those lists: a file is private when it carries the private
 * flag, the conversation id, or sits in the folder of the retired message module. The test is a single
 * indexed lookup per attachment (the post_id key of the meta table), run once in the same query that
 * lists the files. Nothing else about the Media Library changes; the studio's own files stay listed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Query variable that marks a list query as one that must not return private files.
 */
const MANKAI_PRIVATE_MEDIA_HIDE_VAR = 'mankai_hide_private_files';

/**
 * Mark a set of attachment query arguments so private files are left out.
 *
 * Used for the picker window (`ajax_query_attachments_args`) and the REST media list
 * (`rest_attachment_query`).
 *
 * @param mixed $args Query arguments.
 * @return array<string,mixed>
 */
function mankai_private_media_library_query_args( $args ) {
	$args = is_array( $args ) ? $args : array();

	$args[ MANKAI_PRIVATE_MEDIA_HIDE_VAR ] = true;
	return $args;
}
add_filter( 'ajax_query_attachments_args', 'mankai_private_media_library_query_args' );
add_filter( 'rest_attachment_query', 'mankai_private_media_library_query_args' );

/**
 * Mark the Media Library list screen's own query (upload.php, list view).
 *
 * @param WP_Query $query Query being built.
 * @return void
 */
function mankai_private_media_library_list_query( $query ) {
	global $pagenow;
	if ( 'upload.php' !== $pagenow || ! is_object( $query ) || ! method_exists( $query, 'is_main_query' ) || ! $query->is_main_query() ) {
		return;
	}
	if ( function_exists( 'is_admin' ) && ! is_admin() ) {
		return;
	}
	$query->set( MANKAI_PRIVATE_MEDIA_HIDE_VAR, true );
}
add_action( 'pre_get_posts', 'mankai_private_media_library_list_query' );

/**
 * The SQL that leaves private files out: no row of the meta table says the file is private.
 *
 * @return string An " AND NOT EXISTS ( ... )" condition for the posts table.
 */
function mankai_private_media_library_exclusion_sql() {
	global $wpdb;

	// Keys are the private flag and the conversation id (every message file has both; the id still
	// covers a file whose flag was removed by a rollback). The folder test covers files stored by the
	// retired message module, which were never flagged.
	return " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} mankai_pm WHERE mankai_pm.post_id = {$wpdb->posts}.ID AND ( mankai_pm.meta_key IN ( '" . MANKAI_PRIVATE_MEDIA_FLAG_META . "', '_mankai_conv_conversation_id' ) OR ( mankai_pm.meta_key = '_wp_attached_file' AND mankai_pm.meta_value LIKE 'comm-attachments/%' ) ) )";
}

/**
 * Add the exclusion to a query that was marked above.
 *
 * @param string   $where Current WHERE clause.
 * @param WP_Query $query Query being run.
 * @return string
 */
function mankai_private_media_library_where( $where, $query = null ) {
	if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! $query->get( MANKAI_PRIVATE_MEDIA_HIDE_VAR ) ) {
		return $where;
	}
	return $where . mankai_private_media_library_exclusion_sql();
}
add_filter( 'posts_where', 'mankai_private_media_library_where', 10, 2 );

/**
 * Give a private file no thumbnail sizes in the picker window's data.
 *
 * Core builds each size's address by swapping the file name in the file's link. The link of a private
 * file is the signed delivery address, so the swap produced a bare file name that does not exist (a
 * full WordPress 404 for every tile). A file with no sizes is shown from its own link instead.
 *
 * @param array<string,mixed> $response   Data the picker window gets for the file.
 * @param mixed               $attachment Attachment post.
 * @return array<string,mixed>
 */
function mankai_private_media_library_js_attachment( $response, $attachment = null ) {
	$id = ( is_object( $attachment ) && isset( $attachment->ID ) ) ? (int) $attachment->ID : 0;
	if ( ! is_array( $response ) || ! $id || ! mankai_private_media_is_private( $id ) ) {
		return $response;
	}
	unset( $response['sizes'] );
	return $response;
}
add_filter( 'wp_prepare_attachment_for_js', 'mankai_private_media_library_js_attachment', 20, 2 );

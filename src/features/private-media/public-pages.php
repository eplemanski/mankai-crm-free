<?php
/**
 * Private files have no public page.
 *
 * A private file is an attachment, and WordPress gives every attachment a page of its own
 * (?attachment_id=<id>, or its pretty link) that prints the file's name in the title, the Open Graph
 * tags, the breadcrumb and the structured data an SEO plugin adds. For a visitor the main query of
 * the front end leaves private files out, so that page finds nothing and WordPress answers 404 before
 * anything is printed; the same test keeps them out of search results and feeds. Sitemaps, the REST
 * search endpoint and oEmbed leave them out too. The REST media list and a media item's own route
 * already do (library-hide.php, service.php). A request by name (the pretty address) is only known to be
 * an attachment after WordPress has run the query, so the results are filtered again once it has
 * (the_posts), and WordPress's canonical and guessed redirects are stopped from carrying the file's
 * name to a visitor. Staff (manage_options) and a file's owner keep what they had, and nothing here runs in wp-admin,
 * where the CRM is.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the person viewing is staff, who may open any private file.
 *
 * @return bool
 */
function mankai_private_media_viewer_is_staff() {
	$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	return $user_id > 0 && function_exists( 'user_can' ) && user_can( $user_id, 'manage_options' );
}

/**
 * Leave private files out of the front end's main query for anyone who is not staff: an attachment
 * page then answers 404, and search results and feeds do not list them.
 *
 * @param WP_Query $query Query being built.
 * @return void
 */
function mankai_private_media_public_main_query( $query ) {
	if ( ! is_object( $query ) || ! method_exists( $query, 'is_main_query' ) || ! $query->is_main_query() ) {
		return;
	}
	if ( ( function_exists( 'is_admin' ) && is_admin() ) || ! mankai_private_media_query_can_list_files( $query ) || mankai_private_media_viewer_is_staff() ) {
		return;
	}
	$query->set( MANKAI_PRIVATE_MEDIA_HIDE_VAR, true );
}

/**
 * Whether a front-end query can return attachments: an attachment page, a search, or a query for the
 * attachment type or any type (a feed of one). A blog page or a list of posts cannot, so it is left alone.
 *
 * @param WP_Query $query Query being built.
 * @return bool
 */
function mankai_private_media_query_can_list_files( $query ) {
	if ( ( method_exists( $query, 'is_attachment' ) && $query->is_attachment() ) || ( method_exists( $query, 'is_search' ) && $query->is_search() ) ) {
		return true;
	}
	$types = method_exists( $query, 'get' ) ? (array) $query->get( 'post_type' ) : array();
	return (bool) array_intersect( array( 'attachment', 'any' ), $types );
}
add_action( 'pre_get_posts', 'mankai_private_media_public_main_query' );

/**
 * Leave private files out of a list a visitor can read: the sitemaps and the REST search endpoint.
 *
 * @param mixed $args Query arguments.
 * @return mixed
 */
function mankai_private_media_public_list_args( $args ) {
	if ( mankai_private_media_viewer_is_staff() ) {
		return $args;
	}
	return mankai_private_media_library_query_args( $args );
}
add_filter( 'wp_sitemaps_posts_query_args', 'mankai_private_media_public_list_args' );
add_filter( 'rest_post_search_query', 'mankai_private_media_public_list_args' );

/**
 * Give a private file no oEmbed answer (it would carry the file's name) for anyone who may not open it.
 *
 * @param int $post_id Post the oEmbed address points at.
 * @return int 0 for a private file the viewer may not see.
 */
function mankai_private_media_oembed_post_id( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id && mankai_private_media_post_is_private_file( $post_id ) && ! mankai_private_media_viewer_may_open_file( $post_id ) ) {
		return 0;
	}
	return $post_id;
}
add_filter( 'oembed_request_post_id', 'mankai_private_media_oembed_post_id' );

/**
 * Whether a post is a file the plugin holds privately: it carries the private flag, a conversation id,
 * or sits in the folder of the retired message module (the same three markers the library hide tests).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_private_media_post_is_private_file( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || 'attachment' !== get_post_type( $post_id ) ) {
		return false;
	}
	if ( mankai_private_media_is_private( $post_id ) || '' !== (string) get_post_meta( $post_id, '_mankai_conv_conversation_id', true ) ) {
		return true;
	}
	return 0 === strpos( (string) get_post_meta( $post_id, '_wp_attached_file', true ), 'comm-attachments/' );
}

/**
 * Whether the person viewing may be shown a private file: staff, or whoever the plugin's own access
 * check allows (the owner). Everyone else is told it does not exist.
 *
 * @param int $post_id Attachment ID.
 * @return bool
 */
function mankai_private_media_viewer_may_open_file( $post_id ) {
	if ( mankai_private_media_viewer_is_staff() ) {
		return true;
	}
	$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	return $user_id > 0 && mankai_private_media_can_access( $post_id, $user_id );
}

/**
 * Take private files out of what the front end's main query found, once WordPress has resolved the
 * request. A request by name (the pretty attachment address) is only known to be an attachment after
 * the query has run, so the query hide above cannot catch it; this does, and leaves an empty singular
 * query, which WordPress answers with its ordinary 404 (status, template and all).
 *
 * @param mixed    $posts Posts the query found.
 * @param WP_Query $query Query that found them.
 * @return mixed
 */
function mankai_private_media_public_main_posts( $posts, $query = null ) {
	if ( ! is_array( $posts ) || ! $posts || ! is_object( $query ) || ! method_exists( $query, 'is_main_query' ) || ! $query->is_main_query() ) {
		return $posts;
	}
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return $posts;
	}
	$kept = array();
	foreach ( $posts as $post ) {
		$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : absint( $post );
		if ( ! mankai_private_media_post_is_private_file( $post_id ) || mankai_private_media_viewer_may_open_file( $post_id ) ) {
			$kept[] = $post;
		}
	}
	if ( count( $kept ) === count( $posts ) ) {
		return $posts;
	}
	if ( ! $kept && method_exists( $query, 'is_singular' ) && $query->is_singular() ) {
		// The query still names the file as the page's queried object; a theme reading it on the 404 would print it.
		unset( $query->queried_object );
		$query->queried_object_id = 0;
	}
	return $kept;
}
add_filter( 'the_posts', 'mankai_private_media_public_main_posts', 10, 2 );

/**
 * Do not let WordPress's canonical redirect send a request that names a private file (?attachment_id=,
 * ?p=, ?page_id=, or a comment feed of one) to the file's own address, which carries its name.
 *
 * @param mixed $redirect_url URL WordPress would redirect to, or false.
 * @return mixed
 */
function mankai_private_media_no_name_redirect( $redirect_url ) {
	if ( ! $redirect_url || ( function_exists( 'is_admin' ) && is_admin() ) ) {
		return $redirect_url;
	}
	foreach ( array( 'attachment_id', 'p', 'page_id' ) as $var ) {
		$post_id = (int) get_query_var( $var );
		if ( mankai_private_media_post_is_private_file( $post_id ) && ! mankai_private_media_viewer_may_open_file( $post_id ) ) {
			return false;
		}
	}
	return $redirect_url;
}
add_filter( 'redirect_canonical', 'mankai_private_media_no_name_redirect' );

/**
 * Close comments and pings on a private file for anyone who may not open it. A comment posted to the
 * file's id is redirected to its address, which carries the file's name.
 *
 * @param bool $open    Whether the post is open.
 * @param int  $post_id Post ID.
 * @return bool
 */
function mankai_private_media_comments_open( $open, $post_id = 0 ) {
	$post_id = absint( $post_id );
	if ( $open && $post_id && mankai_private_media_post_is_private_file( $post_id ) && ! mankai_private_media_viewer_may_open_file( $post_id ) ) {
		return false;
	}
	return $open;
}
add_filter( 'comments_open', 'mankai_private_media_comments_open', 10, 2 );
add_filter( 'pings_open', 'mankai_private_media_comments_open', 10, 2 );

/**
 * Keep private files out of the media library XML-RPC lists for anyone who is not staff. Core's
 * wp.getMediaLibrary asks with suppress_filters, so the hide's posts_where never runs; this switches the
 * filters back on for that query and marks it.
 *
 * @param WP_Query $query Query being built.
 * @return void
 */
function mankai_private_media_xmlrpc_query( $query ) {
	if ( ! defined( 'XMLRPC_REQUEST' ) || ! is_object( $query ) || ! method_exists( $query, 'get' ) || mankai_private_media_viewer_is_staff() ) {
		return;
	}
	if ( ! in_array( 'attachment', (array) $query->get( 'post_type' ), true ) ) {
		return;
	}
	$query->set( 'suppress_filters', false );
	$query->set( MANKAI_PRIVATE_MEDIA_HIDE_VAR, true );
}
add_action( 'pre_get_posts', 'mankai_private_media_xmlrpc_query' );

/**
 * Answer wp.getMediaItem for a private file the viewer may not open as core answers a missing one.
 *
 * @param mixed $item Prepared media item.
 * @param mixed $post Attachment post.
 * @return mixed
 */
function mankai_private_media_xmlrpc_media_item( $item, $post = null ) {
	$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
	if ( $post_id && mankai_private_media_post_is_private_file( $post_id ) && ! mankai_private_media_viewer_may_open_file( $post_id ) ) {
		return new IXR_Error( 404, __( 'Invalid attachment ID.', 'mankai-crm' ) );
	}
	return $item;
}
add_filter( 'xmlrpc_prepare_media_item', 'mankai_private_media_xmlrpc_media_item', 10, 2 );

/**
 * Close a private file to comments and pings, for everyone. A new attachment takes the site's default,
 * which is usually open, so a comment posted to its id would be sent to its address (and name). Every
 * place that makes a file private marks it, which calls this.
 *
 * @param int $attachment_id Attachment post ID.
 * @return void
 */
function mankai_private_media_close_comments( $attachment_id ) {
	global $wpdb;
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id || ! is_object( $wpdb ) ) {
		return;
	}
	// Only an attachment is closed: a wrong id from a caller must never close comments on a page or post.
	$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one narrow write that must skip the save hooks; the post cache is cleaned below.
		$wpdb->posts,
		array(
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		),
		array(
			'ID'        => $attachment_id,
			'post_type' => 'attachment',
		)
	);
	if ( function_exists( 'clean_post_cache' ) ) {
		clean_post_cache( $attachment_id );
	}
}

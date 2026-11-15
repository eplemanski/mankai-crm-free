<?php
/**
 * Deleting website posts from their lists (Blog, Portfolio, Session groups, Testimonials): Select
 * picks them (src/shell/list-select.php) and this trashes them. Blog posts, portfolio posts and
 * session groups then wait on their Archives screen to be restored (archives.php keeps them out of
 * WordPress's 30-day purge); testimonials follow the normal trash.
 *
 * Loaded from editor-chrome.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trash one website post of the given type, when the user may delete it. A post that's already
 * in the trash counts as done (it's in Archives); it's never deleted for good from here.
 *
 * @param int    $post_id   Post ID.
 * @param string $post_type The type the list holds; a post of any other type is left alone.
 * @return bool Whether the post is now in the trash (or gone, where the site keeps no trash).
 */
function mankai_website_trash_post( $post_id, $post_type ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || ! isset( mankai_website_cpt_routes()[ $post_type ] ) || get_post_type( $post_id ) !== $post_type ) {
		return false;
	}
	if ( ! current_user_can( 'delete_post', $post_id ) ) {
		return false;
	}
	if ( 'trash' !== get_post_status( $post_id ) && ! wp_trash_post( $post_id ) ) {
		return false;
	}
	if ( function_exists( 'mankai_website_archives_retain_trashed_post' ) && get_post( $post_id ) ) {
		mankai_website_archives_retain_trashed_post( $post_id );
	}
	return true;
}

/**
 * The nonce action for trashing one list's posts: tied to the post type, so a request can't
 * reach another list.
 *
 * @param string $post_type Post type.
 * @return string
 */
function mankai_website_bulk_trash_nonce_action( $post_type ) {
	return 'mankai_website_bulk_trash_' . sanitize_key( (string) $post_type );
}

/**
 * A website list's select bar arguments (mankai_admin_portal_list_select_bar_html()), shared with the
 * browser-drawn lists.
 *
 * @param string $post_type The list's post type.
 * @param string $id_base   The list's id base (its route).
 * @param string $target    The id of the element holding the items ('' for the card grid).
 * @return array<string,mixed>
 */
function mankai_website_list_select_bar_args( $post_type, $id_base, $target = '' ) {
	return ( mankai_website_list_select_words()[ $post_type ] ?? array() ) + array(
		'id'           => 'cp-' . $id_base . '-select-bar',
		'target'       => '' !== $target ? $target : 'cp-' . $id_base . '-grid',
		'action'       => 'mankai_website_bulk_trash',
		'nonce_action' => mankai_website_bulk_trash_nonce_action( $post_type ),
		'undo'         => mankai_website_post_type_has_undo( $post_type ),
		'fields'       => array( 'post_type' => $post_type ),
	);
}

/**
 * How each list words deleting (the confirm's question and note, the toast after).
 *
 * @return array<string,array<string,string>> Post type => words.
 */
function mankai_website_list_select_words() {
	$archives = __( 'They move to Archives, where you can restore them.', 'mankai-crm' );
	return array(
		'post'               => array(
			/* translators: %d: 1 */
			'one'       => __( 'Delete %d blog post?', 'mankai-crm' ),
			/* translators: %d: how many posts */
			'many'      => __( 'Delete %d blog posts?', 'mankai-crm' ),
			'note'      => $archives,
			/* translators: %d: 1 */
			'done_one'  => __( '%d blog post moved to Archives.', 'mankai-crm' ),
			/* translators: %d: how many posts */
			'done_many' => __( '%d blog posts moved to Archives.', 'mankai-crm' ),
		),
		'mankai_portfolio'   => array(
			/* translators: %d: 1 */
			'one'       => __( 'Delete %d portfolio post?', 'mankai-crm' ),
			/* translators: %d: how many posts */
			'many'      => __( 'Delete %d portfolio posts?', 'mankai-crm' ),
			'note'      => $archives,
			/* translators: %d: 1 */
			'done_one'  => __( '%d portfolio post moved to Archives.', 'mankai-crm' ),
			/* translators: %d: how many posts */
			'done_many' => __( '%d portfolio posts moved to Archives.', 'mankai-crm' ),
		),
		'mankai_session'     => array(
			/* translators: %d: 1 */
			'one'       => __( 'Delete %d session group?', 'mankai-crm' ),
			/* translators: %d: how many session groups */
			'many'      => __( 'Delete %d session groups?', 'mankai-crm' ),
			'note'      => $archives,
			/* translators: %d: 1 */
			'done_one'  => __( '%d session group moved to Archives.', 'mankai-crm' ),
			/* translators: %d: how many session groups */
			'done_many' => __( '%d session groups moved to Archives.', 'mankai-crm' ),
		),
		'mankai_testimonial' => array(
			/* translators: %d: 1 */
			'one'       => __( 'Delete %d testimonial?', 'mankai-crm' ),
			/* translators: %d: how many testimonials */
			'many'      => __( 'Delete %d testimonials?', 'mankai-crm' ),
			'note'      => __( 'They move to the trash and leave your website.', 'mankai-crm' ),
			/* translators: %d: 1 */
			'done_one'  => __( '%d testimonial deleted.', 'mankai-crm' ),
			/* translators: %d: how many testimonials */
			'done_many' => __( '%d testimonials deleted.', 'mankai-crm' ),
		),
	);
}

/**
 * AJAX: trash the posts a website list's Select picked. The nonce is tied to the list's post type;
 * each post is checked on its own (its type and delete_post) before it moves.
 *
 * @return void
 */
function mankai_website_ajax_bulk_trash() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce, tied to this post type, is checked next in mankai_admin_portal_list_select_request_ids().
	$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
	if ( ! isset( mankai_website_cpt_routes()[ $post_type ] ) ) {
		wp_send_json_error( array( 'message' => __( 'This list can’t be changed here.', 'mankai-crm' ) ), 400 );
	}
	$ids  = mankai_admin_portal_list_select_request_ids( mankai_website_bulk_trash_nonce_action( $post_type ), 'absint', 'edit_posts' );
	$done = mankai_website_bulk_trash( $post_type, $ids );
	mankai_admin_portal_list_select_send_result( $done['deleted'], $done['failed'], '', $done['undo'] );
}

/**
 * Move picked posts of one type to the trash (Archives), with Undo where the list has it: what the select bar's
 * handler does once it has checked the request, shared with the browser-drawn lists.
 *
 * @param string $post_type The list's post type.
 * @param int[]  $ids       The picked posts.
 * @return array{deleted:int[],failed:int[],undo:array|null}
 */
function mankai_website_bulk_trash( $post_type, array $ids ) {
	$deleted = array();
	$failed  = array();
	$fresh   = array(); // Moved to the trash by this request (one already in Archives is not part of the Undo).
	foreach ( $ids as $id ) {
		$was_live = 'trash' !== get_post_status( $id );
		if ( mankai_website_trash_post( $id, $post_type ) ) {
			$deleted[] = $id;
			if ( $was_live ) {
				$fresh[] = $id;
			}
		} else {
			$failed[] = $id;
		}
	}
	return array(
		'deleted' => $deleted,
		'failed'  => $failed,
		'undo'    => mankai_website_post_type_has_undo( $post_type ) ? mankai_undo_register_trashed_posts( 'website_post', $fresh, '' ) : null,
	);
}
add_action( 'wp_ajax_mankai_website_bulk_trash', 'mankai_website_ajax_bulk_trash' );

/**
 * Whether deleting from this list can be taken back: the Archives lists (blog, portfolio, session groups).
 * Testimonials are left out: bringing one back changes its status, which the incentive code reads as a new approval.
 *
 * @param string $post_type The list's post type.
 * @return bool
 */
function mankai_website_post_type_has_undo( $post_type ) {
	return isset( mankai_website_archives_routes()[ $post_type ] ) && mankai_undo_available();
}

add_filter( 'mankai_undo_kinds', 'mankai_website_undo_kinds' );

/**
 * Add the website post kind to the kinds Undo can restore: a blog, portfolio or session group post that
 * Select moved to the trash (and Archives) comes back with the status it had.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_website_undo_kinds( $kinds ) {
	$kinds['website_post'] = mankai_undo_post_kind(
		array(
			'post_types' => array_keys( mankai_website_archives_routes() ),
			'can'        => static function ( $post_id ) {
				return current_user_can( 'delete_post', (int) $post_id );
			},
			'message'    => __( 'Restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

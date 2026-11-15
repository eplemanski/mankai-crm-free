<?php
/**
 * Resource `galleries`: the Client Galleries list (route `galleries`, src/features/galleries/list-view.php and
 * renderer.php) as data.
 *
 * `list` reads what the page prints, from the same functions: the galleries the search and filters leave
 * (mankai_portal_galleries_list_filter_galleries()), each with its stage, one card each
 * (mankai_portal_galleries_list_card_row()), the stage tabs' counts, the filters panel
 * (mankai_portal_galleries_list_filter_menu()) and the page's one-time notices. `delete_ask` is the Select bar's question
 * (mankai_gallery_delete_ask_words(), what its AJAX summary answers) and `delete` its delete
 * (mankai_portal_gallery_bulk_delete(), what its AJAX handler calls: each gallery checked with delete_post before it
 * goes). Galleries have no trash, so a delete is never offered back. `dialog` is the New gallery dialog's words and
 * its client list; the dialog's form posts to the page's own create handler, as on the PHP page.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_galleries_list_card_row' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/galleries/renderer.php' );
}
require_once __DIR__ . '/galleries-cards.php';

/**
 * Whether the request names a gallery the browser-drawn editor opens, so the list's own answers are not built.
 *
 * @param array<string,mixed> $args The operation's arguments (`cp_edit_gallery`).
 * @return bool
 */
function mankai_app_galleries_editor_asked( array $args ) {
	return ! empty( $args['cp_edit_gallery'] ) && mankai_app_gallery_editor_is_on() && (bool) mankai_portal_get_gallery( (int) $args['cp_edit_gallery'] );
}

/**
 * `list`: every gallery the search and filters leave, as cards, with what the page draws around them.
 *
 * @param array<string,mixed> $args The address's search, stage, filters and order (declared in the screen file), and
 *                                  `from_list`.
 * @return array<string,mixed>
 */
function mankai_app_galleries_op_list( array $args ) {
	if ( mankai_app_galleries_editor_asked( $args ) ) {
		return mankai_app_ok( array(), array( 'editor' => true ) ); // The address names the editor: its own operation answers.
	}
	$args  = mankai_app_list_memory_args( 'galleries', $args, (array) ( mankai_app_resources()['galleries']['ops']['list']['args'] ?? array() ) );
	$state = mankai_portal_galleries_list_filter_state_from(
		array(
			'search' => (string) ( $args['cp_gal_search'] ?? '' ),
			'stage'  => (string) ( $args['cp_gal_stage'] ?? '' ),
			'mode'   => (string) ( $args['cp_gal_mode'] ?? '' ),
			'type'   => (string) ( $args['cp_gal_type'] ?? '' ),
			'sort'   => (string) ( $args['cp_gal_sort'] ?? '' ),
		)
	);
	$all   = function_exists( 'mankai_portal_list_all_galleries' ) ? (array) mankai_portal_list_all_galleries() : array();
	$items = mankai_portal_galleries_list_with_stages( mankai_portal_galleries_list_filter_galleries( $all, $state ) );
	$cards = mankai_app_galleries_cards( $items );
	$meta  = mankai_app_galleries_list_meta( $all, $items, $state );
	// The version covers the cards and the view, not the stage tab (switched in place) or the one-time notices.
	$meta['version']  = mankai_app_version_of( array( $cards, $meta['filters']['search'], $meta['filters']['mode'], $meta['filters']['type'], $meta['filters']['sort'], $meta['has_any'] ) );
	$meta['notices']  = mankai_app_galleries_notices();
	$meta['redirect'] = mankai_app_galleries_redirect();
	return mankai_app_ok( $cards, $meta );
}

/**
 * The page's one-time notices, as it shows them above the list: a create or deliver that failed, and the note a
 * delete left. Read, never forgotten (CONTRACT.md section 3, one-time notices): the screen forgets the ones it drew
 * with its own `notices_seen` write after drawing them, as the PHP page forgets them on load.
 *
 * @return array<int,array{name:string,tone:string,text:string}>
 */
function mankai_app_galleries_notices() {
	$out = array();
	foreach ( mankai_app_galleries_notice_keys() as $name => $spec ) {
		$text = get_transient( $spec[0] );
		if ( $text ) {
			$out[] = array(
				'name' => $name,
				'tone' => $spec[1],
				'text' => (string) $text,
			);
		}
	}
	return $out;
}

/**
 * Where a create or deliver that could not redirect (the page had already begun) left the person to go: the PHP list
 * follows it and stops (mankai_portal_admin_render_galleries_list()), so the browser-drawn list follows it too, once.
 * Kept in the same transient, `mankai_gallery_create_redirect`, which the create and deliver handlers set. Read, never
 * forgotten here: `notices_seen` forgets it by the name `redirect`, before the screen goes.
 *
 * @return string The address ('' when there is none, or it is not this site's).
 */
function mankai_app_galleries_redirect() {
	$url = get_transient( 'mankai_gallery_create_redirect' );
	return $url ? (string) wp_validate_redirect( (string) $url, '' ) : '';
}

/**
 * Each one-time notice by name: the transient it is kept in and its tone. The list's one-time redirect is named
 * `redirect` beside these (mankai_app_galleries_redirect()); these two and that one are the three names the PHP list
 * reads and clears.
 *
 * @return array<string,array{0:string,1:string}>
 */
function mankai_app_galleries_notice_keys() {
	return array(
		'create_error' => array( 'mankai_gallery_create_error', 'error' ),
		'deleted'      => array( 'mankai_gallery_deleted_note_' . get_current_user_id(), 'success' ),
	);
}

/**
 * `notices_seen` (a write): forgets the one-time notices the screen drew, by name, as the PHP page forgets them once
 * shown. A name it does not know is left alone.
 *
 * @param array<string,mixed> $args `names`.
 * @return array<string,mixed>
 */
function mankai_app_galleries_op_notices_seen( array $args ) {
	$keys = mankai_app_galleries_notice_keys() + array( 'redirect' => array( 'mankai_gallery_create_redirect', '' ) );
	$gone = array();
	foreach ( (array) ( $args['names'] ?? array() ) as $name ) {
		if ( isset( $keys[ $name ] ) ) {
			delete_transient( $keys[ $name ][0] );
			$gone[] = $name;
		}
	}
	return mankai_app_ok( array( 'forgotten' => $gone ) );
}

/**
 * `dialog`: the New gallery dialog (mankai_portal_gallery_new_dialog_spec() and mankai_portal_gallery_new_words()),
 * with the clients its picker offers.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_galleries_op_dialog( array $args ) {
	if ( mankai_app_galleries_editor_asked( $args ) ) {
		return mankai_app_ok( array(), array( 'editor' => true ) );
	}
	return mankai_app_ok( mankai_app_shape_galleries_dialog() );
}

/**
 * `delete_ask`: what deleting the galleries picked would do, for the confirm (the Select bar's summary).
 *
 * @param array<string,mixed> $args `ids`.
 * @return array<string,mixed>
 */
function mankai_app_galleries_op_delete_ask( array $args ) {
	$ids = array_slice( array_values( array_unique( array_filter( (array) ( $args['ids'] ?? array() ) ) ) ), 0, MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX );
	if ( ! $ids ) {
		return mankai_app_fail( 'invalid', '', array( 'ids' => __( 'Nothing was selected.', 'mankai-crm' ) ) );
	}
	$words = mankai_gallery_delete_ask_words( $ids );
	return null === $words
		? mankai_app_fail( 'not_found', __( 'Those galleries are no longer there. Reload the page.', 'mankai-crm' ) )
		: mankai_app_ok( $words );
}

/**
 * `delete`: the galleries picked, for good, each when the user may delete it. Each carries the version of its card;
 * a gallery that changed since the list was drawn stops the whole delete (`conflict`), and nothing goes.
 *
 * @param array<string,mixed> $args `ids` and `versions` (in the same order).
 * @return array<string,mixed> `deleted` and `failed` (ids) and `note` (the Media Library copies that stayed, and why).
 */
function mankai_app_galleries_op_delete( array $args ) {
	$ids      = array_values( (array) ( $args['ids'] ?? array() ) );
	$versions = array_values( (array) ( $args['versions'] ?? array() ) );
	if ( ! $ids || count( $ids ) > MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX || count( array_unique( $ids ) ) !== count( $ids ) ) {
		return mankai_app_fail( 'invalid', '', array( 'ids' => __( 'Nothing was selected.', 'mankai-crm' ) ) );
	}
	if ( count( $versions ) !== count( $ids ) || in_array( '', $versions, true ) ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = mankai_app_galleries_versions( $ids );
	foreach ( $ids as $i => $id ) {
		if ( ! isset( $now[ $id ] ) ) {
			return mankai_app_fail( 'not_found', __( 'Those galleries are no longer there. Reload the page.', 'mankai-crm' ) );
		}
		if ( $now[ $id ] !== (string) $versions[ $i ] ) {
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => null ) );
		}
	}
	return mankai_app_ok( mankai_portal_gallery_bulk_delete( $ids ) );
}

/**
 * The version of each named gallery's card as it is now.
 *
 * @param int[] $ids Gallery post IDs.
 * @return array<int,string> Id => version, for those that are galleries.
 */
function mankai_app_galleries_versions( array $ids ) {
	$found = array();
	foreach ( $ids as $id ) {
		$gallery = mankai_portal_get_gallery( (int) $id );
		if ( $gallery ) {
			$found[] = $gallery;
		}
	}
	$out = array();
	foreach ( mankai_app_galleries_cards( mankai_portal_galleries_list_with_stages( $found ) ) as $card ) {
		$out[ $card['id'] ] = $card['version'];
	}
	return $out;
}

/**
 * `strings`: the words the page prints around its data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_galleries_op_strings( array $args ) {
	if ( mankai_app_galleries_editor_asked( $args ) ) {
		return mankai_app_ok( array(), array( 'editor' => true ) );
	}
	return mankai_app_ok(
		array(
			'title'              => __( 'Client Galleries', 'mankai-crm' ),
			'description'        => __( 'Client-facing galleries and delivery.', 'mankai-crm' ),
			'search'             => __( 'Search', 'mankai-crm' ),
			'search_label'       => __( 'Search client galleries', 'mankai-crm' ),
			'search_placeholder' => __( 'Search galleries…', 'mankai-crm' ),
			'filter_label'       => __( 'Filter client galleries', 'mankai-crm' ),
			'filters'            => __( 'Filters', 'mankai-crm' ),
			'filters_title'      => __( 'Gallery filters', 'mankai-crm' ),
			'close'              => __( 'Close', 'mankai-crm' ),
			'more'               => __( 'More', 'mankai-crm' ),
			'select'             => __( 'Select', 'mankai-crm' ),
			'cancel'             => __( 'Cancel', 'mankai-crm' ),
			'selection'          => __( 'Selection', 'mankai-crm' ),
			'select_all'         => __( 'Select all', 'mankai-crm' ),
			'deselect_all'       => __( 'Deselect all', 'mankai-crm' ),
			'select_items'       => __( 'Select items', 'mankai-crm' ),
			/* translators: %d: how many items are picked */
			'selected'           => __( '%d selected', 'mankai-crm' ),
			'working'            => __( 'Working…', 'mankai-crm' ),
			'done'               => __( 'Done', 'mankai-crm' ),
			'not_done'           => __( 'Not done', 'mankai-crm' ),
			'failed'             => __( 'Couldn’t reach the site. Check your connection and try again.', 'mankai-crm' ),
			/* translators: %d: how many picked items were left as they were */
			'partial'            => __( '%d couldn’t be changed.', 'mankai-crm' ),
			'new_long'           => __( 'New Gallery', 'mankai-crm' ),
			'new_short'          => __( '+ New', 'mankai-crm' ),
			'new_cta'            => __( '+ New Gallery', 'mankai-crm' ),
			'no_cover'           => __( 'No cover photo set', 'mankai-crm' ),
			'stage_empty'        => __( 'No galleries at this stage.', 'mankai-crm' ),
			'empty_title'        => __( 'No galleries yet', 'mankai-crm' ),
			'empty_text'         => __( 'Galleries are how clients see their photos: proofing, favorites, selections and final delivery all happen here. Make one from a session, or on its own for any client.', 'mankai-crm' ),
			'filtered_title'     => __( 'No galleries match your filters', 'mankai-crm' ),
			'filtered_text'      => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
			'clear_filters'      => __( 'Clear filters', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'galleries' ) )
	);
}

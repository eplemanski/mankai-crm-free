<?php
/**
 * The card lists kind of the `website-lists` resource: Blog posts, Portfolio and Session groups
 * (mankai_website_render_post_type_card_grid() and its sections in src/features/website/), with Delete from select
 * mode.
 *
 * A list's settings are the page's own (mankai_website_card_list_route_args()); its posts are the page's query; its
 * tabs, filter menu, cards and status pills come from the functions the PHP page prints them from
 * (mankai_website_cpt_list_tabs_spec(), _filter_menu_spec(), _card_view(), _card_words(),
 * mankai_website_post_status_pill_parts()). Delete goes through mankai_website_bulk_trash(), the function the select
 * bar's admin-ajax handler calls, with its Undo.
 *
 * Read from website-lists.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/website-lists-cards-shapes.php';

/**
 * The search and filter state an operation asked for, as the page reads it from its address.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<string,string> The address arguments the list reads.
 */
function mankai_app_website_cards_query( array $args ) {
	$query = array();
	foreach ( array( 'cp_search', 'cp_filter_status', 'cp_filter_category', 'cp_sort' ) as $name ) {
		if ( isset( $args[ $name ] ) && '' !== (string) $args[ $name ] ) {
			$query[ $name ] = (string) $args[ $name ];
		}
	}
	return $query;
}

/**
 * The card list as it is now.
 *
 * @param array<string,string> $route The route.
 * @param array<string,mixed>  $args  The operation's arguments (the address's filters).
 * @return array<string,mixed>
 */
function mankai_app_website_cards_answer( array $route, array $args ) {
	$a        = mankai_website_card_list_route_args( $route['route'] );
	$list_ctx = mankai_website_cpt_list_prepare_ctx( $a['ctx'] + array( 'query' => mankai_app_website_cards_query( $args ) ) );
	$posts    = mankai_website_cpt_list_query_posts( $a['post_type'], $list_ctx['state'], $a['taxonomy'] );
	$query    = mankai_website_cpt_list_context_query( $list_ctx['state'] );
	$rows     = array();
	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post ) {
			$rows[] = mankai_app_shape_website_card( $post, $route['route'], $query, $a['hub'] );
		}
	}
	return mankai_app_ok( $rows, mankai_app_website_cards_meta( $route, $a, $list_ctx, $posts ) );
}

/**
 * Delete from select mode: the picked posts go to Archives, through the select bar handler's own function, and the
 * answer is the list as it now is, with what the page's toast says and its Undo.
 *
 * @param array<string,string> $route The route.
 * @param array<string,mixed>  $args  `ids`, and the address's filters.
 * @return array<string,mixed>
 */
function mankai_app_website_cards_trash( array $route, array $args ) {
	$ids = array_values( array_filter( array_map( 'absint', (array) ( $args['ids'] ?? array() ) ) ) );
	if ( ! $ids ) {
		return mankai_app_fail( 'invalid', '', array( 'ids' => __( 'Nothing was selected.', 'mankai-crm' ) ) );
	}
	$a    = mankai_website_card_list_route_args( $route['route'] );
	$done = mankai_website_bulk_trash( $a['post_type'], array_slice( $ids, 0, MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX ) );
	$list = mankai_app_website_cards_answer( $route, $args );
	if ( mankai_app_is_fail( $list ) ) {
		return $list;
	}
	$list['meta']['trashed'] = mankai_app_website_cards_trashed_note( $a['post_type'], $done );
	return $list;
}

/**
 * What the toast says after a delete from select mode, in the select bar's words (what list-select.js says after
 * its reload), with the Undo offer when there is one.
 *
 * @param string              $post_type The list's post type.
 * @param array<string,mixed> $done      mankai_website_bulk_trash()'s answer.
 * @return array{variant:string,title:string,message:string,undo:array|null}
 */
function mankai_app_website_cards_trashed_note( $post_type, array $done ) {
	$words   = mankai_website_list_select_words()[ $post_type ] ?? array();
	$deleted = count( $done['deleted'] );
	$failed  = count( $done['failed'] );
	$lines   = array();
	if ( $deleted ) {
		$lines[] = sprintf( (string) ( 1 === $deleted ? ( $words['done_one'] ?? '' ) : ( $words['done_many'] ?? '' ) ), $deleted );
	}
	if ( $failed ) {
		/* translators: %d: how many picked items were left as they were */
		$lines[] = sprintf( __( '%d couldn’t be changed.', 'mankai-crm' ), $failed );
	}
	$message = implode( ' ', $lines );
	$undo    = is_array( $done['undo'] ) && ! empty( $done['undo']['token'] ) && $deleted ? $done['undo'] + array( 'label' => $message ) : null;
	return array(
		'variant' => $failed ? 'error' : 'success',
		'title'   => $failed ? __( 'Not done', 'mankai-crm' ) : __( 'Done', 'mankai-crm' ),
		'message' => $message,
		'undo'    => $undo,
	);
}

/**
 * The card lists' own words (the bar, select mode, the cards and the states without cards), as the pages print
 * them.
 *
 * @return array<string,string|string[]>
 */
function mankai_app_website_cards_words() {
	return array(
		'search'         => __( 'Search', 'mankai-crm' ),
		'select'         => __( 'Select', 'mankai-crm' ),
		'cancel'         => __( 'Cancel', 'mankai-crm' ),
		'selection'      => __( 'Selection', 'mankai-crm' ),
		'select_all'     => __( 'Select all', 'mankai-crm' ),
		'select_clear'   => __( 'Deselect all', 'mankai-crm' ),
		'select_none'    => __( 'Select items', 'mankai-crm' ),
		'working'        => __( 'Working…', 'mankai-crm' ),
		'selected'       => mankai_app_forms( '%d selected', '%d selected' ),
		'more'           => __( 'More', 'mankai-crm' ),
		'view'           => __( 'View', 'mankai-crm' ),
		'edit'           => __( 'Edit', 'mankai-crm' ),
		'add_image'      => __( 'Add featured image', 'mankai-crm' ),
		'no_match_title' => __( 'No matching items', 'mankai-crm' ),
		'no_match_text'  => __( 'Try a different search or clear your filters.', 'mankai-crm' ),
		'clear_filters'  => __( 'Clear filters', 'mankai-crm' ),
	);
}

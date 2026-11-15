<?php
/**
 * The Bound User column's people search (src/shell/column-filter-search.php) on the Gift cards list: who may
 * ask, the users with the most gift cards, and a search over the users cards are bound to. It lives apart
 * from the page (renderer.php loads only for the Gift cards route) because the search is answered by
 * admin-ajax, on any staff request.
 *
 * Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the Bound User column's search (src/shell/column-filter-search.php): the users with the most
 * gift cards, and a search over the users cards are bound to. Finance only, like the page.
 *
 * @param array<string,array<string,mixed>> $sources Sources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_admin_gift_cards_register_search_source( $sources ) {
	$sources['gift-card-users'] = array(
		'capability'   => 'mankai_portal_user_can_manage_finance',
		'recent_label' => __( 'Most gift cards', 'mankai-crm' ),
		'recent'       => 'mankai_portal_admin_gift_cards_top_users',
		'search'       => 'mankai_portal_admin_gift_cards_find_users',
	);
	return $sources;
}
add_filter( 'mankai_admin_portal_column_filter_search_sources', 'mankai_portal_admin_gift_cards_register_search_source' );

/**
 * How many gift cards each user holds.
 *
 * @return array<int,int> User ID => cards, the most first.
 */
function mankai_portal_admin_gift_cards_user_counts() {
	$counts = array();
	foreach ( (array) mankai_gc_get_all() as $card ) {
		$uid = (int) ( $card['bound_user'] ?? 0 );
		if ( $uid > 0 ) {
			$counts[ $uid ] = ( $counts[ $uid ] ?? 0 ) + 1;
		}
	}
	arsort( $counts );
	return $counts;
}

/**
 * Users as picker rows, each with how many gift cards they hold on the second line.
 *
 * @param int[]          $ids    User IDs, in the order to show them.
 * @param array<int,int> $counts User ID => cards.
 * @param int            $limit  Most rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_admin_gift_cards_user_rows( array $ids, array $counts, $limit ) {
	$rows = array();
	foreach ( array_slice( $ids, 0, (int) $limit ) as $id ) {
		$row = mankai_admin_portal_column_filter_person_row(
			(int) $id,
			/* translators: %d: how many gift cards */
			sprintf( _n( '%d gift card', '%d gift cards', (int) ( $counts[ $id ] ?? 0 ), 'mankai-crm' ), (int) ( $counts[ $id ] ?? 0 ) )
		);
		if ( $row ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * The users with the most gift cards.
 *
 * @param int $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_admin_gift_cards_top_users( $limit ) {
	$counts = mankai_portal_admin_gift_cards_user_counts();
	return mankai_portal_admin_gift_cards_user_rows( array_keys( $counts ), $counts, $limit );
}

/**
 * The users cards are bound to whose name or email holds what was typed.
 *
 * @param string $term  What was typed.
 * @param int    $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_admin_gift_cards_find_users( $term, $limit ) {
	$counts = mankai_portal_admin_gift_cards_user_counts();
	return mankai_portal_admin_gift_cards_user_rows( array_values( array_intersect( mankai_admin_portal_column_filter_find_users( $term ), array_keys( $counts ) ) ), $counts, $limit );
}

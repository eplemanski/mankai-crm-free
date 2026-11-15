<?php
/**
 * The Testimonials table's column headers: Author, Status and Rating (both filters: the shared
 * column filter, src/shell/column-filter.php), Quote, Updated and Actions. A column's choices keep
 * the search and the other column's choice; on the list they load in place with the table.
 *
 * Loaded from editor-chrome.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Status and Rating column filters' arguments (what mankai_admin_portal_column_filter_html() takes): their
 * choices keep the search and the other column's choice. The header cells print them, and so does the
 * browser-drawn list.
 *
 * @param array<string,mixed> $list_ctx From mankai_website_cpt_list_prepare_ctx().
 * @return array{status:array<string,mixed>,rating:array<string,mixed>}
 */
function mankai_website_tm_column_filters( array $list_ctx ) {
	$state  = isset( $list_ctx['state'] ) && is_array( $list_ctx['state'] ) ? $list_ctx['state'] : array();
	$base   = (string) ( $list_ctx['base_url'] ?? '' );
	$status = (string) ( $state['filter_status'] ?? '' );
	$rating = ! empty( $state['filter_rating'] ) ? (string) (int) $state['filter_rating'] : '';
	$url    = static fn( array $change ) => add_query_arg( array_map( 'rawurlencode', array_map( 'strval', array_filter( array_merge( mankai_website_cpt_list_context_query( $state ), $change ) ) ) ), $base );

	$statuses = array(
		'publish' => __( 'Published', 'mankai-crm' ),
		'draft'   => __( 'Draft', 'mankai-crm' ),
		'pending' => __( 'Pending review', 'mankai-crm' ),
		'private' => __( 'Private', 'mankai-crm' ),
		'future'  => __( 'Scheduled', 'mankai-crm' ),
	);
	$ratings  = array();
	for ( $i = 5; $i >= 1; $i-- ) {
		/* translators: %d: star rating 1-5 */
		$ratings[ (string) $i ] = sprintf( _n( '%d star', '%d stars', $i, 'mankai-crm' ), $i );
	}

	return array(
		'status' => mankai_website_tm_column_filter_args( 'tm-status', __( 'Status', 'mankai-crm' ), 'cp_filter_status', $statuses, $status, $url ),
		'rating' => mankai_website_tm_column_filter_args( 'tm-rating', __( 'Rating', 'mankai-crm' ), 'cp_filter_rating', $ratings, $rating, $url ),
	);
}

/**
 * One filtered column's arguments: its header shows the chosen value (or the column's name) and opens its
 * choices; choosing the chosen one again, or Clear, drops the filter.
 *
 * @param string               $key     The column's key.
 * @param string               $label   The column's name.
 * @param string               $param   The query arg it sets.
 * @param array<string,string> $choices Value => label.
 * @param string               $current The chosen value, or ''.
 * @param callable             $url     Builds the list's URL with a change (query arg => value, '' drops it).
 * @return array<string,mixed> The arguments of mankai_admin_portal_column_filter_html().
 */
function mankai_website_tm_column_filter_args( $key, $label, $param, array $choices, $current, callable $url ) {
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => $name,
			'count'  => null,
			'active' => $on,
			'url'    => $url( array( $param => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'       => $key,
		'label'     => $label,
		'display'   => $choices[ $current ] ?? $label,
		'active'    => '' !== $current,
		'sections'  => array(
			array(
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => $url( array( $param => '' ) ),
	);
}

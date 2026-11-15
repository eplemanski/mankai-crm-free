<?php
/**
 * WP_Query helpers for paginating through large result sets without silent truncation.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run WP_Query in fixed-size pages and merge all matching post IDs.
 *
 * @param array $args Base WP_Query arguments (do not set `paged`).
 * @param int   $per_page Batch size (default 500).
 * @param int   $max_pages Safety valve on page count (default 5000 → up to 2.5M post IDs at 500/page).
 * @return int[] Unique post IDs.
 */
function mankai_portal_query_all_post_ids( array $args, $per_page = 500, $max_pages = 5000 ) {
	$per_page              = max( 1, (int) $per_page );
	$max_pages             = max( 1, (int) $max_pages );
	$args['fields']        = 'ids';
	$args['no_found_rows'] = true;
	$ids                   = array();
	$page                  = 1;
	while ( $page <= $max_pages ) {
		$args['posts_per_page'] = $per_page;
		$args['paged']          = $page;
		$q                      = new WP_Query( $args );
		$batch                  = array_map( 'absint', (array) $q->posts );
		$ids                    = array_merge( $ids, $batch );
		if ( count( $batch ) < $per_page ) {
			break;
		}
		++$page;
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

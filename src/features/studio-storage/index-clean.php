<?php
/**
 * Files: what could be cleaned out, in figures, read from the index (index-table.php). Nothing here deletes.
 *
 * Two kinds of thing. Safe to clear: folders nothing in the CRM points to any more, once they have sat
 * unchanged for a week (a conversation deleted a moment ago is not called left behind); watermark copies no
 * gallery photo uses; uploads that were started and never finished. Yours to decide: galleries past their
 * closing date, which still hold every photo.
 *
 * The home's card shows these figures. The Clean out screen (phase 4) lists what is behind them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a folder with no owner must sit unchanged before it is called left behind. */
if ( ! defined( 'MANKAI_PORTAL_STORAGE_LEFT_AFTER' ) ) {
	define( 'MANKAI_PORTAL_STORAGE_LEFT_AFTER', 7 * 86400 );
}

/**
 * What could be cleaned out.
 *
 * @return array{left:array{folders:int,files:int,bytes:int},copies:array{files:int,bytes:int},unfinished:array{files:int,bytes:int},closed:array{galleries:int,bytes:int},safe_bytes:int}
 *         left: left-behind folders a week old; copies: watermark copies nothing uses; unfinished: uploads never
 *         finished, a day old; closed: galleries past their closing date; safe_bytes: left + copies + unfinished.
 */
function mankai_portal_storage_clean_summary() {
	global $wpdb;
	$out = array(
		'left'       => array(
			'folders' => 0,
			'files'   => 0,
			'bytes'   => 0,
		),
		'copies'     => array(
			'files' => 0,
			'bytes' => 0,
		),
		'unfinished' => array(
			'files' => 0,
			'bytes' => 0,
		),
		'closed'     => array(
			'galleries' => 0,
			'bytes'     => 0,
		),
		'safe_bytes' => 0,
	);
	if ( ! mankai_portal_storage_index_ready() ) {
		return $out;
	}
	$items   = mankai_portal_storage_items_table();
	$folders = mankai_portal_storage_folders_table();
	$left    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS folders, COALESCE( SUM( files ), 0 ) AS files, COALESCE( SUM( bytes ), 0 ) AS bytes FROM %i WHERE area = 'left' AND GREATEST( last_added, dir_mtime ) < %d", $folders, time() - MANKAI_PORTAL_STORAGE_LEFT_AFTER ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	$copies  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS files, COALESCE( SUM( bytes ), 0 ) AS bytes FROM %i WHERE folder_key = 's:watermarks' AND flag = 'unused'", $items ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	$tmp     = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS files, COALESCE( SUM( bytes ), 0 ) AS bytes FROM %i WHERE folder_key = 's:tmp' AND added_ts < %d", $items, time() - DAY_IN_SECONDS ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.

	$out['left']       = array_map( 'intval', (array) $left ) + $out['left'];
	$out['copies']     = array_map( 'intval', (array) $copies ) + $out['copies'];
	$out['unfinished'] = array_map( 'intval', (array) $tmp ) + $out['unfinished'];
	$out['safe_bytes'] = $out['left']['bytes'] + $out['copies']['bytes'] + $out['unfinished']['bytes'];

	$closed = mankai_portal_storage_closed_gallery_ids();
	if ( $closed ) {
		$found                      = mankai_portal_storage_folders(
			array(
				'area'     => 'gallery',
				'ids'      => $closed,
				'per_page' => 1,
			)
		);
		$out['closed']['galleries'] = (int) $found['total'];
		$out['closed']['bytes']     = (int) $found['bytes'];
	}
	return $out;
}

/**
 * The galleries past their closing date (clients can no longer open them; the photos are still stored).
 *
 * @return int[] Gallery ids.
 */
function mankai_portal_storage_closed_gallery_ids() {
	if ( ! function_exists( 'get_posts' ) || ! function_exists( 'mankai_portal_gallery_is_expired' ) ) {
		return array();
	}
	$dated = get_posts(
		array(
			'post_type'      => defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery',
			'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- galleries that have a closing date, a few hundred at most, for one staff card.
				array(
					'key'     => 'mankai_expiry_date',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	return array_values( array_filter( array_map( 'absint', (array) $dated ), 'mankai_portal_gallery_is_expired' ) );
}

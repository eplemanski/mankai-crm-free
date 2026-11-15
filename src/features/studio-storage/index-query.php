<?php
/**
 * Files: reading the index (index-table.php). Every Files screen gets its figures and its rows here, with
 * plain queries, so none of them walks the disk.
 *
 * What is here: mankai_portal_storage_totals() is what is stored, by kind and by area (the home's tiles);
 * mankai_portal_storage_folders( $args ) lists folders with their sums, a page at a time (Galleries, Print orders);
 * mankai_portal_storage_items( $args ) lists stored things, a page at a time, sorted and filtered (a folder, All
 * files); mankai_portal_storage_recent_uploads() is what was added lately, one entry per upload;
 * mankai_portal_storage_folder( $key ) is one folder's row. What a folder is called and whose it is comes from its
 * record (index-identity.php); what could be cleaned out is index-clean.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The areas of private storage, in the order screens list them.
 *
 * @return array<string,array{label:string,one:string,many:string}> Area => its name and what one folder of it is called.
 */
function mankai_portal_storage_areas() {
	return array(
		'gallery' => array(
			'label' => __( 'Galleries', 'mankai-crm' ),
			'one'   => __( 'gallery', 'mankai-crm' ),
			'many'  => __( 'galleries', 'mankai-crm' ),
		),
		'print'   => array(
			'label' => __( 'Print orders', 'mankai-crm' ),
			'one'   => __( 'order', 'mankai-crm' ),
			'many'  => __( 'orders', 'mankai-crm' ),
		),
		'message' => array(
			'label' => __( 'Messages', 'mankai-crm' ),
			'one'   => __( 'chat', 'mankai-crm' ),
			'many'  => __( 'chats', 'mankai-crm' ),
		),
		'upload'  => array(
			'label' => __( 'Uploads', 'mankai-crm' ),
			'one'   => __( 'group', 'mankai-crm' ),
			'many'  => __( 'groups', 'mankai-crm' ),
		),
		'left'    => array(
			'label' => __( 'Left behind', 'mankai-crm' ),
			'one'   => __( 'folder', 'mankai-crm' ),
			'many'  => __( 'folders', 'mankai-crm' ),
		),
		'system'  => array(
			'label' => __( 'System files', 'mankai-crm' ),
			'one'   => __( 'folder', 'mankai-crm' ),
			'many'  => __( 'folders', 'mankai-crm' ),
		),
	);
}

/**
 * The kinds of stored things, in the order the home's tiles show them.
 *
 * @return array<string,string> Kind => its name.
 */
function mankai_portal_storage_kinds() {
	return array(
		'photo'    => __( 'Photos', 'mankai-crm' ),
		'video'    => __( 'Videos', 'mankai-crm' ),
		'document' => __( 'Documents', 'mankai-crm' ),
		'other'    => __( 'Other', 'mankai-crm' ),
	);
}

/**
 * Whether the index can be read yet.
 *
 * @return bool
 */
function mankai_portal_storage_index_ready() {
	return function_exists( 'mankai_portal_storage_index_tables_exist' ) && mankai_portal_storage_index_tables_exist();
}

/**
 * Everything stored, in figures: the whole, each kind and each area.
 *
 * @return array{bytes:int,items:int,files:int,kinds:array<string,array{items:int,bytes:int}>,areas:array<string,array{folders:int,items:int,bytes:int}>}
 */
function mankai_portal_storage_totals() {
	global $wpdb;
	$totals = array(
		'bytes' => 0,
		'items' => 0,
		'files' => 0,
		'kinds' => array(),
		'areas' => array(),
	);
	foreach ( array_keys( mankai_portal_storage_kinds() ) as $kind ) {
		$totals['kinds'][ $kind ] = array(
			'items' => 0,
			'bytes' => 0,
		);
	}
	foreach ( array_keys( mankai_portal_storage_areas() ) as $area ) {
		$totals['areas'][ $area ] = array(
			'folders' => 0,
			'items'   => 0,
			'bytes'   => 0,
		);
	}
	if ( ! mankai_portal_storage_index_ready() ) {
		return $totals;
	}
	$by_kind = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, COUNT(*) AS items, COALESCE( SUM( bytes ), 0 ) AS bytes, COALESCE( SUM( files ), 0 ) AS files FROM %i GROUP BY kind', mankai_portal_storage_items_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	foreach ( (array) $by_kind as $row ) {
		$kind                               = isset( $totals['kinds'][ $row['kind'] ] ) ? (string) $row['kind'] : 'other';
		$totals['kinds'][ $kind ]['items'] += (int) $row['items'];
		$totals['kinds'][ $kind ]['bytes'] += (int) $row['bytes'];
		$totals['items']                   += (int) $row['items'];
		$totals['bytes']                   += (int) $row['bytes'];
		$totals['files']                   += (int) $row['files'];
	}
	$by_area = $wpdb->get_results( $wpdb->prepare( 'SELECT area, COUNT(*) AS items, COUNT( DISTINCT folder_key ) AS folders, COALESCE( SUM( bytes ), 0 ) AS bytes FROM %i GROUP BY area', mankai_portal_storage_items_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	foreach ( (array) $by_area as $row ) {
		if ( isset( $totals['areas'][ $row['area'] ] ) ) {
			$totals['areas'][ $row['area'] ] = array(
				'folders' => (int) $row['folders'],
				'items'   => (int) $row['items'],
				'bytes'   => (int) $row['bytes'],
			);
		}
	}
	// A gallery with no photos yet is still a folder.
	$empty = $wpdb->get_results( $wpdb->prepare( 'SELECT area, COUNT(*) AS folders FROM %i WHERE items = 0 GROUP BY area', mankai_portal_storage_folders_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	foreach ( (array) $empty as $row ) {
		if ( isset( $totals['areas'][ $row['area'] ] ) ) {
			$totals['areas'][ $row['area'] ]['folders'] += (int) $row['folders'];
		}
	}
	return $totals;
}

/**
 * Folders with their sums, a page at a time.
 *
 * @param array<string,mixed> $args {
 *     What to list.
 *
 *     @type string|string[] $area     One area or several (mankai_portal_storage_areas()); '' for every area.
 *     @type int             $client   Only this client's folders (0 for all).
 *     @type int[]           $ids      Only these folder numbers (gallery, order or conversation ids).
 *     @type int             $quiet_before Only folders nothing was added to or changed in since this Unix time.
 *     @type string          $order    bytes (default), items, files or last_added.
 *     @type string          $dir      desc (default) or asc.
 *     @type int             $page     Page, from 1.
 *     @type int             $per_page Rows a page (default 25, at most 200).
 * }
 * @return array{rows:array<int,array<string,mixed>>,total:int,bytes:int} Each row: folder_key, area, folder_id,
 *         client_user_id, items, files, bytes, orig_bytes, last_added (Unix time). bytes is the sum over every match.
 */
function mankai_portal_storage_folders( array $args = array() ) {
	global $wpdb;
	$out = array(
		'rows'  => array(),
		'total' => 0,
		'bytes' => 0,
	);
	if ( ! mankai_portal_storage_index_ready() ) {
		return $out;
	}
	$where  = array( '1 = 1' );
	$values = array( mankai_portal_storage_folders_table() );
	$areas  = array_values( array_filter( array_map( 'sanitize_key', (array) ( $args['area'] ?? array() ) ) ) );
	if ( $areas ) {
		$where[] = 'area IN (' . implode( ',', array_fill( 0, count( $areas ), '%s' ) ) . ')';
		$values  = array_merge( $values, $areas );
	}
	if ( ! empty( $args['client'] ) ) {
		$where[]  = 'client_user_id = %d';
		$values[] = absint( $args['client'] );
	}
	$ids = array_values( array_filter( array_map( 'absint', (array) ( $args['ids'] ?? array() ) ) ) );
	if ( $ids ) {
		$where[] = 'folder_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		$values  = array_merge( $values, $ids );
	}
	if ( ! empty( $args['quiet_before'] ) ) {
		$where[]  = 'GREATEST( last_added, dir_mtime ) < %d';
		$values[] = absint( $args['quiet_before'] );
	}
	$orders   = array( 'bytes', 'items', 'files', 'last_added' );
	$order    = in_array( (string) ( $args['order'] ?? '' ), $orders, true ) ? (string) $args['order'] : 'bytes';
	$dir      = 'asc' === strtolower( (string) ( $args['dir'] ?? '' ) ) ? 'ASC' : 'DESC';
	$per_page = min( 200, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
	$offset   = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page;
	$sql      = ' FROM %i WHERE ' . implode( ' AND ', $where );

	$sum          = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, COALESCE( SUM( bytes ), 0 ) AS bytes' . $sql, $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $sql is fixed fragments and placeholders; $values holds the table, then one value per placeholder.
	$out['total'] = (int) ( $sum['total'] ?? 0 );
	$out['bytes'] = (int) ( $sum['bytes'] ?? 0 );
	$rows         = $wpdb->get_results( $wpdb->prepare( 'SELECT folder_key, area, folder_id, client_user_id, items, files, bytes, orig_bytes, last_added' . $sql . " ORDER BY {$order} {$dir}, folder_key ASC LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed fragments; $order and $dir come from the lists above; $values holds the table, one value per placeholder, then the limit and the offset.
	foreach ( (array) $rows as $row ) {
		foreach ( array( 'folder_id', 'client_user_id', 'items', 'files', 'bytes', 'orig_bytes', 'last_added' ) as $number ) {
			$row[ $number ] = (int) $row[ $number ];
		}
		$out['rows'][] = $row;
	}
	return $out;
}

/**
 * Stored things, a page at a time: the rows of a folder, or of All files.
 *
 * @param array<string,mixed> $args {
 *     What to list.
 *
 *     @type string|string[] $area       One area or several; '' for every area.
 *     @type string          $folder_key Only this folder (g:3785, c:29, u:receipt...).
 *     @type string          $kind       photo, video, document or other.
 *     @type int             $client     Only this client's (0 for all).
 *     @type string          $search     Part of a file's name.
 *     @type string          $flag       Only rows with this flag (unused, unlisted, original_missing...).
 *     @type int             $added_from Added at or after this Unix time.
 *     @type int             $added_to   Added before this Unix time.
 *     @type int             $min_bytes  At least this big.
 *     @type int             $max_bytes  Smaller than this.
 *     @type string          $order      bytes (default), added_ts, name or kind.
 *     @type string          $dir        desc (default) or asc.
 *     @type int             $page       Page, from 1.
 *     @type int             $per_page   Rows a page (default 25, at most 200).
 * }
 * @return array{rows:array<int,array<string,mixed>>,total:int,bytes:int} Each row is a whole index row (id, area,
 *         folder_key, item_key, name, kind, ext, bytes, orig_bytes, files, width, height, duration_ms,
 *         client_user_id, added_ts, flag, thumb_rel). bytes is the sum over every match, not just the page.
 */
function mankai_portal_storage_items( array $args = array() ) {
	global $wpdb;
	$out = array(
		'rows'  => array(),
		'total' => 0,
		'bytes' => 0,
	);
	if ( ! mankai_portal_storage_index_ready() ) {
		return $out;
	}
	list( $where, $values ) = mankai_portal_storage_items_where( $args );
	array_unshift( $values, mankai_portal_storage_items_table() );
	$orders   = array( 'bytes', 'added_ts', 'name', 'kind' );
	$order    = in_array( (string) ( $args['order'] ?? '' ), $orders, true ) ? (string) $args['order'] : 'bytes';
	$dir      = 'asc' === strtolower( (string) ( $args['dir'] ?? '' ) ) ? 'ASC' : 'DESC';
	$per_page = min( 200, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
	$offset   = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page;
	$sql      = ' FROM %i WHERE ' . implode( ' AND ', $where );

	$sum          = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, COALESCE( SUM( bytes ), 0 ) AS bytes' . $sql, $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $sql is fixed fragments and placeholders; $values holds the table, then one value per placeholder.
	$out['total'] = (int) ( $sum['total'] ?? 0 );
	$out['bytes'] = (int) ( $sum['bytes'] ?? 0 );
	$rows         = $wpdb->get_results( $wpdb->prepare( 'SELECT *' . $sql . " ORDER BY {$order} {$dir}, id ASC LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed fragments; $order and $dir come from the lists above; $values holds the table, one value per placeholder, then the limit and the offset.
	foreach ( (array) $rows as $row ) {
		$out['rows'][] = mankai_portal_storage_item_typed( $row );
	}
	return $out;
}

/**
 * The conditions of an items query, as fragments with placeholders and their values.
 *
 * @param array<string,mixed> $args See mankai_portal_storage_items().
 * @return array{0:string[],1:array<int,mixed>}
 */
function mankai_portal_storage_items_where( array $args ) {
	global $wpdb;
	$where  = array( '1 = 1' );
	$values = array();
	$areas  = array_values( array_filter( array_map( 'sanitize_key', (array) ( $args['area'] ?? array() ) ) ) );
	if ( $areas ) {
		$where[] = 'area IN (' . implode( ',', array_fill( 0, count( $areas ), '%s' ) ) . ')';
		$values  = array_merge( $values, $areas );
	}
	$texts = array(
		'folder_key' => 'folder_key = %s',
		'kind'       => 'kind = %s',
		'flag'       => 'flag = %s',
	);
	foreach ( $texts as $key => $fragment ) {
		if ( isset( $args[ $key ] ) && '' !== (string) $args[ $key ] ) {
			$where[]  = $fragment;
			$values[] = (string) $args[ $key ];
		}
	}
	$numbers = array(
		'client'     => 'client_user_id = %d',
		'added_from' => 'added_ts >= %d',
		'added_to'   => 'added_ts < %d',
		'min_bytes'  => 'bytes >= %d',
		'max_bytes'  => 'bytes < %d',
	);
	foreach ( $numbers as $key => $fragment ) {
		if ( ! empty( $args[ $key ] ) ) {
			$where[]  = $fragment;
			$values[] = max( 0, (int) $args[ $key ] );
		}
	}
	$search = trim( (string) ( $args['search'] ?? '' ) );
	if ( '' !== $search ) {
		$where[]  = 'name LIKE %s';
		$values[] = '%' . $wpdb->esc_like( $search ) . '%';
	}
	return array( $where, $values );
}

/**
 * An index row with its numbers as numbers.
 *
 * @param array<string,mixed> $row A row of the items table.
 * @return array<string,mixed>
 */
function mankai_portal_storage_item_typed( array $row ) {
	foreach ( array( 'id', 'bytes', 'orig_bytes', 'files', 'width', 'height', 'duration_ms', 'client_user_id', 'added_ts', 'seen_run' ) as $number ) {
		$row[ $number ] = (int) ( $row[ $number ] ?? 0 );
	}
	return $row;
}

/**
 * What was added lately, newest first, one entry per upload: the things added to one folder on one day.
 *
 * @param int $limit How many uploads.
 * @return array<int,array<string,mixed>> Each: folder_key, area, items, bytes, newest (Unix time), kinds
 *         (photo, video, document and other counts) and sample (up to three of its item rows, those with a small
 *         picture first).
 */
function mankai_portal_storage_recent_uploads( $limit = 8 ) {
	global $wpdb;
	if ( ! mankai_portal_storage_index_ready() ) {
		return array();
	}
	$shift = function_exists( 'wp_timezone' ) ? (int) wp_timezone()->getOffset( new DateTimeImmutable( 'now' ) ) : 0;
	$table = mankai_portal_storage_items_table();
	$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
		$wpdb->prepare(
			"SELECT folder_key, area, FLOOR( ( added_ts + %d ) / 86400 ) AS day, COUNT(*) AS items, COALESCE( SUM( bytes ), 0 ) AS bytes, MAX( added_ts ) AS newest,
				SUM( kind = 'photo' ) AS photo, SUM( kind = 'video' ) AS video, SUM( kind = 'document' ) AS document, SUM( kind = 'other' ) AS other
			FROM %i WHERE area IN ( 'gallery', 'print', 'message', 'upload' ) AND added_ts > 0
			GROUP BY folder_key, area, day ORDER BY newest DESC LIMIT %d",
			$shift,
			$table,
			max( 1, (int) $limit )
		),
		ARRAY_A
	);
	$out   = array();
	foreach ( (array) $rows as $row ) {
		$from   = (int) $row['day'] * 86400 - $shift;
		$sample = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE folder_key = %s AND added_ts >= %d AND added_ts < %d ORDER BY ( thumb_rel <> '' ) DESC, added_ts DESC, id ASC LIMIT 3", $table, (string) $row['folder_key'], $from, $from + 86400 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
		$out[]  = array(
			'folder_key' => (string) $row['folder_key'],
			'area'       => (string) $row['area'],
			'items'      => (int) $row['items'],
			'bytes'      => (int) $row['bytes'],
			'newest'     => (int) $row['newest'],
			'kinds'      => array(
				'photo'    => (int) $row['photo'],
				'video'    => (int) $row['video'],
				'document' => (int) $row['document'],
				'other'    => (int) $row['other'],
			),
			'sample'     => array_map( 'mankai_portal_storage_item_typed', (array) $sample ),
		);
	}
	return $out;
}

/**
 * How many photos, videos, documents and other files each of some folders holds.
 *
 * @param string[] $folder_keys Folder keys.
 * @return array<string,array<string,int>> Folder key => kind => count.
 */
function mankai_portal_storage_folder_kind_counts( array $folder_keys ) {
	global $wpdb;
	$keys = array_values( array_unique( array_filter( array_map( 'strval', $folder_keys ) ) ) );
	$out  = array();
	if ( ! $keys || ! mankai_portal_storage_index_ready() ) {
		return $out;
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT folder_key, kind, COUNT(*) AS n FROM %i WHERE folder_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') GROUP BY folder_key, kind', array_merge( array( mankai_portal_storage_items_table() ), $keys ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- the index's own table; the list is placeholders.
	foreach ( (array) $rows as $row ) {
		$out[ (string) $row['folder_key'] ][ (string) $row['kind'] ] = (int) $row['n'];
	}
	return $out;
}

/**
 * One folder's row by its key, or null.
 *
 * @param string $folder_key The folder's key.
 * @return array<string,mixed>|null
 */
function mankai_portal_storage_folder( $folder_key ) {
	global $wpdb;
	if ( ! mankai_portal_storage_index_ready() ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE folder_key = %s', mankai_portal_storage_folders_table(), (string) $folder_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	if ( ! is_array( $row ) ) {
		return null;
	}
	foreach ( array( 'folder_id', 'client_user_id', 'items', 'files', 'bytes', 'orig_bytes', 'last_added', 'dir_mtime', 'seen_run' ) as $number ) {
		$row[ $number ] = (int) $row[ $number ];
	}
	return $row;
}

<?php
/**
 * Files: the count of private storage, kept in two tables so no screen walks the disk.
 *
 * {prefix}mankai_storage_items holds one row per stored thing: a photo or video with the smaller copies made from
 * it, a print line, a message file, an upload, a file nothing points to any more, a copy the CRM made.
 * {prefix}mankai_storage_folders holds one row per folder with its sums: a gallery, a print order, a conversation,
 * a group of uploads, a left-behind folder.
 *
 * Areas: gallery, print, message, upload, left (nothing in the CRM points to it), system (copies and backups
 * the CRM made). A folder's key is its area letter and its number or name: g:3785, p:4403, c:29, u:receipt,
 * lg:1842 (a gallery folder with no gallery), lc:26, lp:999, lu:2625, s:watermarks.
 *
 * This file is the tables and the writes. index-scan.php fills them; index-query.php reads them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PORTAL_STORAGE_DB_VERSION     = '1.0.0';
const MANKAI_PORTAL_STORAGE_DB_VERSION_OPT = 'mankai_portal_storage_db_version';

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_portal_storage_index_install' );
}

/**
 * The items table's name.
 *
 * @return string
 */
function mankai_portal_storage_items_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_storage_items';
}

/**
 * The folders table's name.
 *
 * @return string
 */
function mankai_portal_storage_folders_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_storage_folders';
}

/**
 * Whether both tables are really there (the version option alone is not proof: clones, partial restores).
 *
 * @return bool
 */
function mankai_portal_storage_index_tables_exist() {
	global $wpdb;
	static $exist = null;
	if ( true === $exist ) {
		return true;
	}
	foreach ( array( mankai_portal_storage_items_table(), mankai_portal_storage_folders_table() ) as $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- a schema check, remembered for the request once true.
			return false;
		}
	}
	$exist = true;
	return true;
}

/**
 * Create or upgrade the two tables. Registered in mankai_portal_lifecycle_tables(), so a missing table heals itself.
 *
 * @return void
 */
function mankai_portal_storage_index_install() {
	global $wpdb;
	if ( MANKAI_PORTAL_STORAGE_DB_VERSION === get_option( MANKAI_PORTAL_STORAGE_DB_VERSION_OPT, '' ) && mankai_portal_storage_index_tables_exist() ) {
		return;
	}
	$items   = mankai_portal_storage_items_table();
	$folders = mankai_portal_storage_folders_table();
	$charset = $wpdb->get_charset_collate();

	$sql = array(
		"CREATE TABLE {$items} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			area VARCHAR(12) NOT NULL DEFAULT '',
			folder_key VARCHAR(40) NOT NULL DEFAULT '',
			item_key VARCHAR(120) NOT NULL DEFAULT '',
			name VARCHAR(255) NOT NULL DEFAULT '',
			kind VARCHAR(10) NOT NULL DEFAULT 'other',
			ext VARCHAR(16) NOT NULL DEFAULT '',
			bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
			orig_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
			files INT UNSIGNED NOT NULL DEFAULT 1,
			width INT UNSIGNED NOT NULL DEFAULT 0,
			height INT UNSIGNED NOT NULL DEFAULT 0,
			duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
			client_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			added_ts INT UNSIGNED NOT NULL DEFAULT 0,
			flag VARCHAR(20) NOT NULL DEFAULT '',
			thumb_rel VARCHAR(191) NOT NULL DEFAULT '',
			seen_run INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY folder_item (folder_key,item_key),
			KEY area_kind (area,kind),
			KEY kind_bytes (kind,bytes),
			KEY client (client_user_id),
			KEY added (added_ts),
			KEY bytes (bytes)
		) {$charset};",
		"CREATE TABLE {$folders} (
			folder_key VARCHAR(40) NOT NULL DEFAULT '',
			area VARCHAR(12) NOT NULL DEFAULT '',
			folder_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			client_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			items INT UNSIGNED NOT NULL DEFAULT 0,
			files INT UNSIGNED NOT NULL DEFAULT 0,
			bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
			orig_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
			last_added INT UNSIGNED NOT NULL DEFAULT 0,
			dir_mtime INT UNSIGNED NOT NULL DEFAULT 0,
			seen_run INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (folder_key),
			KEY area_bytes (area,bytes)
		) {$charset};",
	);

	if ( ! function_exists( 'dbDelta' ) && file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	if ( function_exists( 'dbDelta' ) ) {
		dbDelta( $sql );
	}
	update_option( MANKAI_PORTAL_STORAGE_DB_VERSION_OPT, MANKAI_PORTAL_STORAGE_DB_VERSION, false );
}

/**
 * The columns of an item row and how each is written.
 *
 * @return array<string,string> Column => %s or %d.
 */
function mankai_portal_storage_item_columns() {
	return array(
		'area'           => '%s',
		'folder_key'     => '%s',
		'item_key'       => '%s',
		'name'           => '%s',
		'kind'           => '%s',
		'ext'            => '%s',
		'bytes'          => '%d',
		'orig_bytes'     => '%d',
		'files'          => '%d',
		'width'          => '%d',
		'height'         => '%d',
		'duration_ms'    => '%d',
		'client_user_id' => '%d',
		'added_ts'       => '%d',
		'flag'           => '%s',
		'thumb_rel'      => '%s',
		'seen_run'       => '%d',
	);
}

/**
 * An item's key as it is stored: as it is when short, cut and hashed when a long path would not fit.
 *
 * @param string $key A blob, line or upload number, or a file's path inside its folder.
 * @return string At most 120 characters.
 */
function mankai_portal_storage_item_key( $key ) {
	$key = (string) $key;
	return strlen( $key ) <= 120 ? $key : substr( $key, 0, 87 ) . '~' . md5( $key );
}

/**
 * Replace everything the index holds for one folder with these items, and store the folder's sums.
 *
 * @param array<string,mixed>            $folder folder_key, area, folder_id, client_user_id, dir_mtime.
 * @param array<int,array<string,mixed>> $items  Item rows (mankai_portal_storage_item_columns() without area,
 *                                               folder_key and seen_run, which come from the folder).
 * @param int                            $run    The count this belongs to.
 * @return void
 */
function mankai_portal_storage_index_write_folder( array $folder, array $items, $run ) {
	global $wpdb;
	$key = (string) ( $folder['folder_key'] ?? '' );
	if ( '' === $key ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE folder_key = %s', mankai_portal_storage_items_table(), $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	foreach ( $items as $i => $item ) {
		$items[ $i ]['area']       = (string) ( $folder['area'] ?? '' );
		$items[ $i ]['folder_key'] = $key;
		$items[ $i ]['seen_run']   = (int) $run;
	}
	mankai_portal_storage_index_insert_items( $items );
	mankai_portal_storage_index_write_folder_sums( $folder, $items, $run );
}

/**
 * Write item rows, a hundred to a statement. A row whose folder and key are already there is replaced.
 *
 * @param array<int,array<string,mixed>> $items Whole item rows.
 * @return void
 */
function mankai_portal_storage_index_insert_items( array $items ) {
	global $wpdb;
	$columns = mankai_portal_storage_item_columns();
	$names   = implode( ',', array_keys( $columns ) );
	$one     = '(' . implode( ',', $columns ) . ')';
	$update  = array();
	foreach ( array_keys( $columns ) as $column ) {
		if ( 'folder_key' !== $column && 'item_key' !== $column ) {
			$update[] = $column . ' = VALUES(' . $column . ')';
		}
	}
	foreach ( array_chunk( $items, 100 ) as $chunk ) {
		$values = array( mankai_portal_storage_items_table() );
		foreach ( $chunk as $item ) {
			$item['item_key'] = mankai_portal_storage_item_key( (string) ( $item['item_key'] ?? '' ) );
			foreach ( $columns as $column => $format ) {
				$value    = $item[ $column ] ?? ( '%d' === $format ? 0 : '' );
				$values[] = '%d' === $format ? max( 0, (int) $value ) : (string) $value;
			}
		}
		$sql = 'INSERT INTO %i (' . $names . ') VALUES ' . implode( ',', array_fill( 0, count( $chunk ), $one ) ) . ' ON DUPLICATE KEY UPDATE ' . implode( ', ', $update );
		$wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- $sql is fixed column names and placeholders.
	}
}

/**
 * Store one folder's row from its items.
 *
 * @param array<string,mixed>            $folder folder_key, area, folder_id, client_user_id, dir_mtime.
 * @param array<int,array<string,mixed>> $items  Its item rows.
 * @param int                            $run    The count this belongs to.
 * @return void
 */
function mankai_portal_storage_index_write_folder_sums( array $folder, array $items, $run ) {
	global $wpdb;
	$sums = array(
		'files'      => 0,
		'bytes'      => 0,
		'orig_bytes' => 0,
		'last_added' => 0,
	);
	foreach ( $items as $item ) {
		$sums['files']      += max( 1, (int) ( $item['files'] ?? 1 ) );
		$sums['bytes']      += (int) ( $item['bytes'] ?? 0 );
		$sums['orig_bytes'] += (int) ( $item['orig_bytes'] ?? 0 );
		$sums['last_added']  = max( $sums['last_added'], (int) ( $item['added_ts'] ?? 0 ) );
	}
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
		$wpdb->prepare(
			'REPLACE INTO %i (folder_key, area, folder_id, client_user_id, items, files, bytes, orig_bytes, last_added, dir_mtime, seen_run) VALUES (%s, %s, %d, %d, %d, %d, %d, %d, %d, %d, %d)',
			mankai_portal_storage_folders_table(),
			(string) $folder['folder_key'],
			(string) ( $folder['area'] ?? '' ),
			(int) ( $folder['folder_id'] ?? 0 ),
			(int) ( $folder['client_user_id'] ?? 0 ),
			count( $items ),
			$sums['files'],
			$sums['bytes'],
			$sums['orig_bytes'],
			$sums['last_added'],
			(int) ( $folder['dir_mtime'] ?? 0 ),
			(int) $run
		)
	);
}

/**
 * Forget one folder: its items and its row.
 *
 * @param string $folder_key The folder's key.
 * @return void
 */
function mankai_portal_storage_index_delete_folder( $folder_key ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE folder_key = %s', mankai_portal_storage_items_table(), (string) $folder_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE folder_key = %s', mankai_portal_storage_folders_table(), (string) $folder_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
}

/**
 * After a whole count: forget every folder and item that count did not see (they are gone from the disk).
 *
 * @param int $run The count that just finished.
 * @return void
 */
function mankai_portal_storage_index_forget_unseen( $run ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seen_run < %d', mankai_portal_storage_items_table(), (int) $run ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seen_run < %d', mankai_portal_storage_folders_table(), (int) $run ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
}

/**
 * Work the folder rows of one area out again from its items: for folders that are groups of single files
 * spread over the disk (uploads, by what they are), which no one directory stands for.
 *
 * @param string $area The area.
 * @param int    $run  The count this belongs to.
 * @return void
 */
function mankai_portal_storage_index_resum_area( $area, $run ) {
	global $wpdb;
	$items   = mankai_portal_storage_items_table();
	$folders = mankai_portal_storage_folders_table();
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE area = %s', $folders, (string) $area ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own tables.
		$wpdb->prepare(
			'INSERT INTO %i (folder_key, area, folder_id, client_user_id, items, files, bytes, orig_bytes, last_added, dir_mtime, seen_run) SELECT folder_key, area, 0, 0, COUNT(*), SUM(files), SUM(bytes), SUM(orig_bytes), MAX(added_ts), 0, %d FROM %i WHERE area = %s GROUP BY folder_key, area',
			$folders,
			(int) $run,
			$items,
			(string) $area
		)
	);
}

/**
 * Mark a folder so the next look at Files counts it again (a gallery that just took an upload).
 *
 * @param string $folder_key The folder's key.
 * @return void
 */
function mankai_portal_storage_index_mark_stale( $folder_key ) {
	global $wpdb;
	if ( ! mankai_portal_storage_index_tables_exist() ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET dir_mtime = 0 WHERE folder_key = %s', mankai_portal_storage_folders_table(), (string) $folder_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the index's own table.
	delete_transient( 'mankai_portal_storage_checked' );
}

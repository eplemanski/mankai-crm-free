<?php
/**
 * SCALE-001 — Indexed gallery-image storage with dual-read and atomic updates.
 *
 * Gallery contents were one serialized `gallery_images` post-meta array: every selection
 * toggle, reorder, add, or remove rewrote the ENTIRE array, hitting DB packet / memory /
 * serialization / concurrent-write limits well below large proofing volumes.
 *
 * This module introduces an indexed child table ({prefix}mankai_gallery_images) and:
 *   - DUAL-READ: a gallery reads from the table once migrated, otherwise from legacy meta,
 *     so nothing breaks mid-migration and rollback is trivial (clear the flag);
 *   - ATOMIC updates: a client selection/notes change is a single-row UPDATE, never a
 *     whole-array rewrite;
 *   - PAGINATION: reads are page/offset bounded;
 *   - RESUMABLE migration: per-gallery copy from meta -> table, preserving the meta.
 *
 * Loaded on demand from galleries/domain.php (require_once). Table self-heal (existence
 * check before skipping dbDelta) satisfies the owned slice of DATA-003.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_GALLERY_IMAGES_DB_VERSION_OPT = 'mankai_gallery_images_db_version';
const MANKAI_GALLERY_IMAGES_DB_VERSION     = '1.1.0';
const MANKAI_GALLERY_MIGRATED_META         = '_mankai_gallery_images_migrated';
const MANKAI_GALLERY_BLOBS_DB_VERSION_OPT  = 'mankai_gallery_blobs_db_version';
const MANKAI_GALLERY_BLOBS_DB_VERSION      = '1.1.0'; // 1.1.0: kind (photo|video), duration_ms, codec, crc32.

// Self-heal: create/upgrade the table if missing (version + physical-existence guarded).
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_gallery_images_install' );
	add_action( 'admin_init', 'mankai_gallery_blobs_install' );
}

/**
 * Fully-qualified gallery-images table name.
 *
 * @return string
 */
function mankai_gallery_images_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_gallery_images';
}

/**
 * Whether the physical table exists (self-heal guard; do not trust the version option).
 *
 * @return bool
 */
function mankai_gallery_images_table_exists() {
	global $wpdb;
	$table = mankai_gallery_images_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return ( $found === $table );
}

/**
 * Create/upgrade the table. DATA-003: verifies physical existence before skipping dbDelta.
 *
 * @return void
 */
function mankai_gallery_images_install() {
	global $wpdb;
	$installed = get_option( MANKAI_GALLERY_IMAGES_DB_VERSION_OPT, '' );
	if ( MANKAI_GALLERY_IMAGES_DB_VERSION === $installed && mankai_gallery_images_table_exists() ) {
		return;
	}

	$table           = mankai_gallery_images_table();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		gallery_id BIGINT UNSIGNED NOT NULL,
		attachment_id BIGINT UNSIGNED NULL,
		blob_id BIGINT UNSIGNED NULL,
		sort_order INT UNSIGNED NOT NULL DEFAULT 0,
		client_selected TINYINT(1) NOT NULL DEFAULT 0,
		client_notes TEXT NULL,
		print_sizes_ordered LONGTEXT NULL,
		original_url TEXT NULL,
		watermarked_url TEXT NULL,
		thumbnail_url TEXT NULL,
		filename VARCHAR(255) NULL,
		PRIMARY KEY (id),
		UNIQUE KEY gallery_attachment (gallery_id, attachment_id),
		KEY gallery_sort (gallery_id, sort_order),
		KEY gallery_selected (gallery_id, client_selected),
		KEY gallery_blob (gallery_id, blob_id)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php'; // dbDelta(), called next.
	}
	if ( function_exists( 'dbDelta' ) ) {
		dbDelta( $sql );
	}

	// dbDelta will not drop NOT NULL on attachment_id reliably (STORAGE_CONTRACT §2).
	mankai_gallery_images_alter_blob_columns();

	update_option( MANKAI_GALLERY_IMAGES_DB_VERSION_OPT, MANKAI_GALLERY_IMAGES_DB_VERSION, false );
}

/**
 * Fully-qualified gallery-blobs table name.
 *
 * @return string
 */
function mankai_gallery_blobs_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_gallery_blobs';
}

/**
 * Whether the physical blobs table exists. A yes is remembered for the rest of the request (the
 * table is not dropped mid-request); a no is asked again, because install may create it.
 *
 * @return bool
 */
function mankai_gallery_blobs_table_exists() {
	global $wpdb;
	static $known = array();
	$table = mankai_gallery_blobs_table();
	if ( isset( $known[ $table ] ) ) {
		return true;
	}
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	if ( $found === $table ) {
		$known[ $table ] = true;
		return true;
	}
	return false;
}

/**
 * Create/upgrade `{prefix}mankai_gallery_blobs` (G4). 1.1.0 adds kind (photo, or video from the Pro
 * video module), duration_ms, codec (h264, hevc, ...) and crc32 (worked out at ingest for the
 * streaming ZIP; NULL until known for files stored before).
 *
 * @return void
 */
function mankai_gallery_blobs_install() {
	global $wpdb;
	$installed = get_option( MANKAI_GALLERY_BLOBS_DB_VERSION_OPT, '' );
	if ( MANKAI_GALLERY_BLOBS_DB_VERSION === $installed && mankai_gallery_blobs_table_exists() ) {
		return;
	}

	$table           = mankai_gallery_blobs_table();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		gallery_id BIGINT UNSIGNED NOT NULL,
		sha256 CHAR(64) NOT NULL DEFAULT '',
		crc32 INT UNSIGNED NULL,
		bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
		mime VARCHAR(64) NOT NULL DEFAULT '',
		ext VARCHAR(16) NOT NULL DEFAULT '',
		kind VARCHAR(10) NOT NULL DEFAULT 'photo',
		width INT UNSIGNED NOT NULL DEFAULT 0,
		height INT UNSIGNED NOT NULL DEFAULT 0,
		duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
		codec VARCHAR(16) NOT NULL DEFAULT '',
		rel_dir VARCHAR(191) NOT NULL DEFAULT '',
		status VARCHAR(20) NOT NULL DEFAULT 'pending',
		created_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		KEY gallery_id (gallery_id),
		KEY sha256 (sha256),
		KEY status (status)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php'; // dbDelta(), called next.
	}
	if ( function_exists( 'dbDelta' ) ) {
		dbDelta( $sql );
	}

	update_option( MANKAI_GALLERY_BLOBS_DB_VERSION_OPT, MANKAI_GALLERY_BLOBS_DB_VERSION, false );
}

/**
 * Width, height and media kind for one or more blob rows (client masonry, video tiles).
 *
 * @param int[] $blob_ids Blob PKs.
 * @return array<int,array{width:int,height:int,kind:string,duration_ms:int,codec:string}>
 */
function mankai_gallery_blob_dimensions_map( $blob_ids ) {
	$blob_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $blob_ids ) ) ) );
	if ( ! $blob_ids || ! mankai_gallery_blobs_table_exists() ) {
		return array();
	}

	global $wpdb;
	$table = mankai_gallery_blobs_table();
	$cols  = mankai_gallery_blobs_has_media_columns() ? 'id, width, height, kind, duration_ms, codec' : 'id, width, height';
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . $cols . ' FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $blob_ids ), '%d' ) ) . ')', array_merge( array( $table ), $blob_ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $cols is one of two fixed column lists.
	$out   = array();
	foreach ( (array) $rows as $row ) {
		$id = (int) ( $row['id'] ?? 0 );
		if ( $id < 1 ) {
			continue;
		}
		$out[ $id ] = array(
			'width'       => (int) ( $row['width'] ?? 0 ),
			'height'      => (int) ( $row['height'] ?? 0 ),
			'kind'        => 'video' === ( $row['kind'] ?? '' ) ? 'video' : 'photo',
			'duration_ms' => (int) ( $row['duration_ms'] ?? 0 ),
			'codec'       => (string) ( $row['codec'] ?? '' ),
		);
	}

	return $out;
}

/**
 * Whether the blobs table has kind, duration_ms, codec and crc32. SHOW COLUMNS decides this when
 * the table exists, and that true or false answer is remembered for the rest of the request. A
 * missing table is not remembered: install may create it later in the same request.
 *
 * @return bool
 */
function mankai_gallery_blobs_has_media_columns() {
	static $has = null;
	if ( null !== $has ) {
		return $has;
	}
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
		return false;
	}
	if ( ! mankai_gallery_blobs_table_exists() ) {
		return false;
	}

	$table = mankai_gallery_blobs_table();
	if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
		return false;
	}

	foreach ( array( 'kind', 'duration_ms', 'codec', 'crc32' ) as $column ) {
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM `' . $table . '` LIKE %s', $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		if ( (string) $found !== $column ) {
			$has = false;
			return false;
		}
	}

	$has = true;
	return true;
}

/**
 * Stored size and CRC-32 of blobs, for the streaming ZIP (a NULL CRC is not known yet).
 *
 * @param int[] $blob_ids Blob PKs.
 * @return array<int,array{bytes:int,crc:int|null}>
 */
function mankai_gallery_blob_zip_facts( $blob_ids ) {
	$blob_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $blob_ids ) ) ) );
	if ( ! $blob_ids || ! mankai_gallery_blobs_table_exists() ) {
		return array();
	}
	global $wpdb;
	$cols = mankai_gallery_blobs_has_media_columns() ? 'id, bytes, crc32' : 'id, bytes';
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . $cols . ' FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $blob_ids ), '%d' ) ) . ')', array_merge( array( mankai_gallery_blobs_table() ), $blob_ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $cols is one of two fixed column lists.
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row['id'] ] = array(
			'bytes' => (int) ( $row['bytes'] ?? 0 ),
			'crc'   => isset( $row['crc32'] ) && '' !== (string) $row['crc32'] ? (int) $row['crc32'] : null,
		);
	}
	return $out;
}

/**
 * Keep a blob's CRC-32 once worked out (files stored before 1.1.0 had none).
 *
 * @param int $blob_id Blob PK.
 * @param int $crc     CRC-32.
 * @return void
 */
function mankai_gallery_blob_keep_crc( $blob_id, $crc ) {
	$blob_id = absint( $blob_id );
	if ( ! $blob_id || ! mankai_gallery_blobs_has_media_columns() ) {
		return;
	}
	global $wpdb;
	$wpdb->update( mankai_gallery_blobs_table(), array( 'crc32' => (int) $crc ), array( 'id' => $blob_id ), array( '%d' ), array( '%d' ) );
}

// Removed (audit A6-48): cp_gallery_blob_dimensions() - no references; callers use mankai_gallery_blob_dimensions_map().

/**
 * Raw ALTER so existing installs get nullable attachment_id + blob_id.
 *
 * @return void
 */
function mankai_gallery_images_alter_blob_columns() {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) ) {
		return;
	}
	if ( ! mankai_gallery_images_table_exists() ) {
		return;
	}

	$table = mankai_gallery_images_table();
	if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "ALTER TABLE {$table} MODIFY attachment_id BIGINT UNSIGNED NULL" );

	$has_blob = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM `' . $table . '` LIKE %s', 'blob_id' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
	if ( 'blob_id' !== (string) $has_blob ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE {$table} ADD COLUMN blob_id BIGINT UNSIGNED NULL AFTER attachment_id" );
	}
}

/**
 * Whether a gallery's images have been migrated to the indexed table.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_is_migrated( $gallery_id ) {
	return '1' === (string) get_post_meta( absint( $gallery_id ), MANKAI_GALLERY_MIGRATED_META, true );
}

/**
 * Normalize a raw DB/array row into the canonical image shape.
 *
 * @param array<string,mixed> $row Raw row (DB or legacy meta).
 * @return array<string,mixed>
 */
function mankai_gallery_normalize_image_row( array $row ) {
	$psizes = $row['print_sizes_ordered'] ?? array();
	if ( is_string( $psizes ) ) {
		$decoded = json_decode( $psizes, true );
		$psizes  = is_array( $decoded ) ? $decoded : array();
	}
	return array(
		'attachment_id'       => mankai_gallery_optional_positive_id( $row['attachment_id'] ?? null ),
		'blob_id'             => mankai_gallery_optional_positive_id( $row['blob_id'] ?? null ),
		'original_url'        => (string) ( $row['original_url'] ?? '' ),
		'watermarked_url'     => (string) ( $row['watermarked_url'] ?? '' ),
		'thumbnail_url'       => (string) ( $row['thumbnail_url'] ?? '' ),
		'filename'            => (string) ( $row['filename'] ?? '' ),
		'sort_order'          => absint( $row['sort_order'] ?? 0 ),
		'client_selected'     => ! empty( $row['client_selected'] ) ? 1 : 0,
		'client_notes'        => (string) ( $row['client_notes'] ?? '' ),
		'print_sizes_ordered' => is_array( $psizes ) ? $psizes : array(),
	);
}

/**
 * Positive integer identity, or null. Never 0 (UNIQUE gallery_attachment).
 *
 * @param mixed $value Raw id.
 * @return int|null
 */
function mankai_gallery_optional_positive_id( $value ) {
	if ( null === $value || '' === $value || false === $value ) {
		return null;
	}
	$id = absint( $value );
	return $id > 0 ? $id : null;
}

/**
 * Fetch a bounded page of images from the indexed table (SCALE-001 pagination).
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $page       1-based page number.
 * @param int $per_page   Rows per page.
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_images_get_page( $gallery_id, $page = 1, $per_page = 100 ) {
	global $wpdb;
	$gallery_id = absint( $gallery_id );
	$page       = max( 1, (int) $page );
	$per_page   = max( 1, min( 1000, (int) $per_page ) );
	$offset     = ( $page - 1 ) * $per_page;
	$table      = mankai_gallery_images_table();

	// Default OBJECT output; each row is cast to array below (works with WP stdClass rows
	// and the in-memory test rows alike).
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE gallery_id = %d ORDER BY sort_order ASC, id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$gallery_id,
			$per_page,
			$offset
		)
	);

	$out = array();
	foreach ( (array) $rows as $row ) {
		$out[] = mankai_gallery_normalize_image_row( (array) $row );
	}
	return $out;
}

/**
 * Read every image row for a migrated gallery (paginated internally to stay bounded).
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_images_get_all_from_table( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$per_page   = 500;
	$page       = 1;
	$all        = array();
	do {
		$batch     = mankai_gallery_images_get_page( $gallery_id, $page, $per_page );
		$batch_len = count( $batch );
		$all       = array_merge( $all, $batch );
		++$page;
	} while ( $batch_len === $per_page );
	return $all;
}

/**
 * Atomically update a single image's client selection + notes (no whole-array rewrite).
 *
 * @param int         $gallery_id    Gallery post ID.
 * @param int         $attachment_id Attachment ID to update (0 when blob-only).
 * @param bool        $selected      New selection state.
 * @param string|null $notes         New client notes, or null to leave unchanged.
 * @param int         $blob_id       Blob PK when the row has no attachment_id.
 * @return bool
 */
function mankai_gallery_set_image_selection( $gallery_id, $attachment_id, $selected, $notes = null, $blob_id = 0 ) {
	global $wpdb;
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		return false;
	}
	$table = mankai_gallery_images_table();
	$data  = array( 'client_selected' => $selected ? 1 : 0 );
	$fmt   = array( '%d' );
	if ( null !== $notes ) {
		$data['client_notes'] = (string) $notes;
		$fmt[]                = '%s';
	}
	$where = array( 'gallery_id' => $gallery_id );
	$wfmt  = array( '%d' );
	if ( $attachment_id ) {
		$where['attachment_id'] = $attachment_id;
		$wfmt[]                 = '%d';
	} else {
		$where['blob_id'] = $blob_id;
		$wfmt[]           = '%d';
	}
	$updated = $wpdb->update(
		$table,
		$data,
		$where,
		$fmt,
		$wfmt
	);
	return false !== $updated;
}

/**
 * Upsert one image row into the indexed table.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $img        Normalized image row.
 * @return bool
 */
function mankai_gallery_upsert_image_row( $gallery_id, array $img ) {
	global $wpdb;
	$gallery_id    = absint( $gallery_id );
	$attachment_id = mankai_gallery_optional_positive_id( $img['attachment_id'] ?? null );
	$blob_id       = mankai_gallery_optional_positive_id( $img['blob_id'] ?? null );
	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		return false;
	}
	$table = mankai_gallery_images_table();
	$row   = array(
		'gallery_id'          => $gallery_id,
		'attachment_id'       => $attachment_id,
		'blob_id'             => $blob_id,
		'sort_order'          => absint( $img['sort_order'] ?? 0 ),
		'client_selected'     => ! empty( $img['client_selected'] ) ? 1 : 0,
		'client_notes'        => (string) ( $img['client_notes'] ?? '' ),
		'print_sizes_ordered' => wp_json_encode( is_array( $img['print_sizes_ordered'] ?? null ) ? $img['print_sizes_ordered'] : array() ),
		'original_url'        => (string) ( $img['original_url'] ?? '' ),
		'watermarked_url'     => (string) ( $img['watermarked_url'] ?? '' ),
		'thumbnail_url'       => (string) ( $img['thumbnail_url'] ?? '' ),
		'filename'            => (string) ( $img['filename'] ?? '' ),
	);
	$fmt   = array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' );

	if ( $attachment_id ) {
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				// Table name is an internal constant-derived identifier, not user input.
				'SELECT id FROM ' . $table . ' WHERE gallery_id = %d AND attachment_id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$gallery_id,
				$attachment_id
			)
		);
	} else {
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . $table . ' WHERE gallery_id = %d AND blob_id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$gallery_id,
				$blob_id
			)
		);
	}
	if ( $existing ) {
		return false !== $wpdb->update( $table, $row, array( 'id' => (int) $existing ), $fmt, array( '%d' ) );
	}
	return false !== $wpdb->insert( $table, $row, $fmt );
}

/**
 * Migrate one gallery from the serialized meta array into the indexed table.
 *
 * Resumable + idempotent: upserts by (gallery_id, attachment_id); the legacy meta is left
 * in place (dual-read / rollback). Sets the migrated flag only after all rows are written.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int Rows migrated.
 */
function mankai_gallery_migrate_gallery( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return 0;
	}
	mankai_gallery_images_install();

	$legacy = get_post_meta( $gallery_id, 'mankai_gallery_images', true );
	if ( ! is_array( $legacy ) ) {
		$legacy = array();
	}

	$count = 0;
	foreach ( $legacy as $img ) {
		if ( ! is_array( $img ) ) {
			continue;
		}
		$norm = mankai_gallery_normalize_image_row( $img );
		if ( ! $norm['attachment_id'] && ! $norm['blob_id'] ) {
			continue;
		}
		if ( mankai_gallery_upsert_image_row( $gallery_id, $norm ) ) {
			++$count;
		}
	}

	update_post_meta( $gallery_id, MANKAI_GALLERY_MIGRATED_META, '1' );
	return $count;
}

/**
 * Sync a migrated gallery's table rows to exactly match the given normalized image set
 * (upsert present, delete absent). Used by bulk save paths; the hot client-selection path
 * uses {@see mankai_gallery_set_image_selection()} for single-row atomic updates instead.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $images     Normalized image rows.
 * @return void
 */
function mankai_gallery_sync_from_array( $gallery_id, array $images ) {
	global $wpdb;
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return;
	}
	mankai_gallery_images_install();
	$table = mankai_gallery_images_table();

	$keep_att  = array();
	$keep_blob = array();
	foreach ( $images as $img ) {
		$att  = mankai_gallery_optional_positive_id( $img['attachment_id'] ?? null );
		$blob = mankai_gallery_optional_positive_id( $img['blob_id'] ?? null );
		if ( ! $att && ! $blob ) {
			continue;
		}
		if ( $att ) {
			$keep_att[] = $att;
		}
		if ( $blob ) {
			$keep_blob[] = $blob;
		}
		mankai_gallery_upsert_image_row( $gallery_id, $img );
	}

	$existing = $wpdb->get_results( $wpdb->prepare( "SELECT id, attachment_id, blob_id FROM {$table} WHERE gallery_id = %d", $gallery_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $existing as $row ) {
		$row  = (array) $row;
		$att  = mankai_gallery_optional_positive_id( $row['attachment_id'] ?? null );
		$blob = mankai_gallery_optional_positive_id( $row['blob_id'] ?? null );
		$keep = ( $att && in_array( $att, $keep_att, true ) ) || ( $blob && in_array( $blob, $keep_blob, true ) );
		if ( ! $keep && ! empty( $row['id'] ) ) {
			$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
		}
	}
}

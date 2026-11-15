<?php
/**
 * The pick record: what the client sent, kept apart from the photos.
 *
 * A pick lives on its photo's row, so every list of picks was a list of the picked rows still in
 * the gallery. Once the picks are in, the photographer removes the proofs and uploads the finished
 * files to the same gallery: with each proof that went, a pick, its note and its file name left
 * the Selections tab and its three exports, and with the last one the gallery read "No picks yet"
 * and could not be delivered (crm-tester, 2026-10-10).
 *
 * The moment the picks are frozen (mankai_portal_gallery_lock_selections_if_settled(), domain.php) the
 * gallery's whole photo list is written down here, in the `selections_record` post meta: every
 * photo that was in the gallery, in order, with its file name, whether it was picked and the
 * client's note, and which photo was the cover. Nothing rewrites it afterwards and it goes only
 * when the gallery is deleted. It answers two questions:
 *
 *   - What did the client pick? mankai_gallery_picks_with_status(): the Selections tab, Copy file
 *     names, the CSV and the ZIP read it, and say where each pick stands now.
 *   - What was the client looking at? Every row of it: the client's frozen view until the gallery
 *     is delivered (client-view.php), and which photos are proofs when one is removed
 *     (held-photos.php).
 *
 * A gallery whose picks came in before records were kept gets one made from what it still holds
 * the first time it is asked for (mankai_gallery_pick_record_migrate()).
 *
 * Loaded from domain.php; loads the frozen client view, the held photos, and what staff are asked
 * and told about them (proofs-words.php, deliver-confirm.php, proofs-actions.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/pick-names.php';
require_once __DIR__ . '/client-view.php';
require_once __DIR__ . '/held-photos.php';
require_once __DIR__ . '/proofs-words.php';
require_once __DIR__ . '/deliver-confirm.php';
require_once __DIR__ . '/proofs-actions.php';

/**
 * The post meta the record is kept in.
 */
const MANKAI_GALLERY_PICK_RECORD_META = 'mankai_selections_record';

/**
 * Whether the client's picks are in for good: sent, with nothing owed on extras. From then on the
 * gallery counts as picked however many of those photos are still in it.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_portal_gallery_picks_are_in( $gallery_id ) {
	return (bool) get_post_meta( absint( $gallery_id ), 'mankai_selections_locked', true );
}

/**
 * A gallery's pick record, or null while its picks aren't in.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{at:string,by:int,rows:array<int,array<string,mixed>>,cover:string,lost:int,migrated:int}|null
 */
function mankai_gallery_pick_record( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return null;
	}
	$record = get_post_meta( $gallery_id, MANKAI_GALLERY_PICK_RECORD_META, true );
	if ( is_array( $record ) && is_array( $record['rows'] ?? null ) ) {
		return $record + array(
			'at'       => '',
			'by'       => 0,
			'cover'    => '',
			'lost'     => 0,
			'migrated' => 0,
		);
	}
	return mankai_portal_gallery_picks_are_in( $gallery_id ) ? mankai_gallery_pick_record_migrate( $gallery_id ) : null;
}

/**
 * Write the record: the gallery's photos as they are now. Called once, when the picks are frozen;
 * a gallery that already has one keeps it.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed>|null The record, or null for no gallery.
 */
function mankai_gallery_pick_record_write( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return null;
	}
	$existing = get_post_meta( $gallery_id, MANKAI_GALLERY_PICK_RECORD_META, true );
	if ( is_array( $existing ) && is_array( $existing['rows'] ?? null ) ) {
		return $existing;
	}
	$rows = (array) mankai_portal_get_gallery_images( $gallery_id );
	return mankai_gallery_pick_record_save(
		$gallery_id,
		array(
			'at'       => current_time( 'mysql' ),
			'by'       => (int) get_current_user_id(),
			'rows'     => array_map( 'mankai_gallery_pick_record_pack', $rows ),
			'cover'    => mankai_gallery_cover_key_among( $gallery_id, $rows ),
			'lost'     => 0,
			'migrated' => 0,
		)
	);
}

/**
 * The gallery's cover as a row key ("b12", "a34"), when it is one of these rows.
 *
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $rows       Gallery image rows.
 * @return string '' for no cover, or one that isn't among them.
 */
function mankai_gallery_cover_key_among( $gallery_id, array $rows ) {
	$key = mankai_gallery_row_key(
		array(
			'blob_id'       => get_post_meta( $gallery_id, defined( 'MANKAI_GALLERY_COVER_BLOB_META' ) ? MANKAI_GALLERY_COVER_BLOB_META : 'mankai_gallery_cover_blob_id', true ),
			'attachment_id' => get_post_meta( $gallery_id, 'mankai_gallery_cover_image', true ),
		)
	);
	return '' !== $key && isset( mankai_gallery_rows_by_key( $rows )[ $key ] ) ? $key : '';
}

/**
 * The record of a gallery whose picks came in before records were kept, made from what it still
 * holds: the photos that were stored by the time the picks were sent (anything uploaded later is
 * the photographer's finished work, not something the client picked from). Picks whose photos
 * were already removed can't be listed; when the number sent was kept, how many are missing is.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed>
 */
function mankai_gallery_pick_record_migrate( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$sent_at    = (string) get_post_meta( $gallery_id, 'mankai_selections_submitted_at', true );
	$rows       = mankai_gallery_rows_stored_by( (array) mankai_portal_get_gallery_images( $gallery_id ), $sent_at );
	$picked     = count( array_filter( array_column( $rows, 'client_selected' ) ) );
	return mankai_gallery_pick_record_save(
		$gallery_id,
		array(
			'at'       => $sent_at,
			'by'       => 0,
			'rows'     => array_map( 'mankai_gallery_pick_record_pack', $rows ),
			'cover'    => mankai_gallery_cover_key_among( $gallery_id, $rows ),
			'lost'     => max( 0, (int) get_post_meta( $gallery_id, 'mankai_selections_sent_count', true ) - $picked ),
			'migrated' => 1,
		)
	);
}

/**
 * Store a record as it is given (a note keeps its backslashes and quotes).
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $record     at, by, rows (packed), lost, migrated.
 * @return array<string,mixed> The record.
 */
function mankai_gallery_pick_record_save( $gallery_id, array $record ) {
	update_post_meta( absint( $gallery_id ), MANKAI_GALLERY_PICK_RECORD_META, function_exists( 'wp_slash' ) ? wp_slash( $record ) : $record );
	return $record;
}

/**
 * The rows whose file was already stored at a given moment: a privately stored photo by the time
 * it was stored, a media-library photo by its upload date. A picked row always was, and so is one
 * whose time isn't known (the client has been looking at it).
 *
 * @param array<int,array<string,mixed>> $rows Gallery image rows.
 * @param string                         $at   Site time, Y-m-d H:i:s ('' keeps every row).
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_rows_stored_by( array $rows, $at ) {
	$at = trim( (string) $at );
	if ( '' === $at ) {
		return array_values( $rows );
	}
	$stored = mankai_gallery_blob_stored_times( array_column( $rows, 'blob_id' ) );
	$out    = array();
	foreach ( $rows as $row ) {
		$blob  = absint( $row['blob_id'] ?? 0 );
		$att   = absint( $row['attachment_id'] ?? 0 );
		$stamp = $blob ? (string) ( $stored[ $blob ] ?? '' ) : ( $att ? (string) get_post_field( 'post_date', $att ) : '' );
		if ( ! empty( $row['client_selected'] ) || '' === $stamp || $stamp <= $at ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * When each of these privately stored files was stored (site time), in one query.
 *
 * @param array<int,mixed> $blob_ids Blob IDs.
 * @return array<int,string> Blob id => Y-m-d H:i:s.
 */
function mankai_gallery_blob_stored_times( array $blob_ids ) {
	$blob_ids = array_values( array_unique( array_filter( array_map( 'absint', $blob_ids ) ) ) );
	if ( ! $blob_ids || ! function_exists( 'mankai_gallery_blobs_table_exists' ) || ! mankai_gallery_blobs_table_exists() ) {
		return array();
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table; one %d placeholder per id.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $blob_ids ), '%d' ) ) . ')', array_merge( array( mankai_gallery_blobs_table() ), $blob_ids ) ), ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row['id'] ] = (string) $row['created_at'];
	}
	return $out;
}

/**
 * One gallery image row as the record keeps it: only what it needs, under short keys (a wedding's
 * proofs are hundreds of rows, read on every photo request while the client's view is frozen).
 *
 * @param array<string,mixed> $row Gallery image row.
 * @return array{b:int,a:int,f:string,o:int,s:int,n:string}
 */
function mankai_gallery_pick_record_pack( $row ) {
	$row = is_array( $row ) ? $row : array();
	return array(
		'b' => absint( $row['blob_id'] ?? 0 ),
		'a' => absint( $row['attachment_id'] ?? 0 ),
		'f' => (string) ( $row['filename'] ?? '' ),
		'o' => absint( $row['sort_order'] ?? 0 ),
		's' => empty( $row['client_selected'] ) ? 0 : 1,
		'n' => (string) ( $row['client_notes'] ?? '' ),
	);
}

/**
 * A record row back as a gallery image row (the shape mankai_portal_public_gallery_image_row() gives).
 *
 * @param array<string,mixed> $packed From mankai_gallery_pick_record_pack().
 * @return array<string,mixed>
 */
function mankai_gallery_pick_record_unpack( $packed ) {
	$packed = is_array( $packed ) ? $packed : array();
	$row    = array(
		'attachment_id'       => absint( $packed['a'] ?? 0 ) ? absint( $packed['a'] ) : null,
		'original_url'        => '',
		'watermarked_url'     => '',
		'thumbnail_url'       => '',
		'filename'            => (string) ( $packed['f'] ?? '' ),
		'sort_order'          => absint( $packed['o'] ?? 0 ),
		'client_selected'     => empty( $packed['s'] ) ? 0 : 1,
		'client_notes'        => (string) ( $packed['n'] ?? '' ),
		'print_sizes_ordered' => array(),
	);
	if ( absint( $packed['b'] ?? 0 ) ) {
		$row['blob_id'] = absint( $packed['b'] );
	}
	return $row;
}

/**
 * Every photo the record holds, as gallery image rows in gallery order: what was in the gallery
 * when the picks came in.
 *
 * @param array<string,mixed>|null $record From mankai_gallery_pick_record().
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_pick_record_rows( $record ) {
	return is_array( $record ) ? array_map( 'mankai_gallery_pick_record_unpack', array_values( (array) ( $record['rows'] ?? array() ) ) ) : array();
}

/**
 * A gallery image row's key in lookups: "b12" for a privately stored photo, "a34" for a
 * media-library one.
 *
 * @param array<string,mixed> $row Gallery image row.
 * @return string '' for a row with neither.
 */
function mankai_gallery_row_key( $row ) {
	$blob = absint( is_array( $row ) ? ( $row['blob_id'] ?? 0 ) : 0 );
	$att  = absint( is_array( $row ) ? ( $row['attachment_id'] ?? 0 ) : 0 );
	if ( $blob ) {
		return 'b' . $blob;
	}
	return $att ? 'a' . $att : '';
}

/**
 * Rows by their key.
 *
 * @param array<int,array<string,mixed>> $rows Gallery image rows.
 * @return array<string,array<string,mixed>>
 */
function mankai_gallery_rows_by_key( array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$key = mankai_gallery_row_key( $row );
		if ( '' !== $key ) {
			$out[ $key ] = $row;
		}
	}
	return $out;
}

/**
 * How many photos the client picked: before their picks are frozen, the photos hearted now;
 * afterwards the number in the record, whatever has been removed since (with the picks a gallery
 * frozen before records is known to have lost).
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $picked_now Photos picked among the gallery's rows now.
 * @return int
 */
function mankai_portal_gallery_picks_sent( $gallery_id, $picked_now ) {
	$record = mankai_portal_gallery_picks_are_in( $gallery_id ) ? mankai_gallery_pick_record( $gallery_id ) : null;
	if ( ! $record ) {
		return max( 0, (int) $picked_now );
	}
	return count( array_filter( array_column( (array) $record['rows'], 's' ) ) ) + (int) $record['lost'];
}

/**
 * The client's picks as the studio reads them now, in gallery order. Before the picks are in they
 * are the hearted photos; afterwards they are the record's, each with where it stands: 'proof'
 * (its proof is still in the gallery), 'final' (a photo added since the picks came in has its file
 * name: the finished file) or 'removed' (its proof is no longer in the gallery and no finished
 * file has its name).
 *
 * Each entry has the pick's own row (its file name and note), the matching finished photo's row
 * when there is one, and whether the proof's own file is still on this site (in the gallery, or
 * held).
 *
 * @param int                                 $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>>|null $live       The gallery's rows, when already loaded.
 * @return array<int,array{row:array<string,mixed>,status:string,final:array<string,mixed>|null,stored:bool}>
 */
function mankai_gallery_picks_with_status( $gallery_id, $live = null ) {
	$gallery_id = absint( $gallery_id );
	$live       = is_array( $live ) ? $live : (array) mankai_portal_get_gallery_images( $gallery_id );
	$record     = mankai_gallery_pick_record( $gallery_id );
	$out        = array();
	if ( ! $record ) {
		foreach ( $live as $row ) {
			if ( ! empty( $row['client_selected'] ) ) {
				$out[] = array(
					'row'    => $row,
					'status' => 'proof',
					'final'  => null,
					'stored' => true,
				);
			}
		}
		return $out;
	}

	$in_gallery = mankai_gallery_rows_by_key( $live );
	$held       = mankai_gallery_rows_by_key( mankai_gallery_held_rows( $gallery_id ) );
	$proofs     = mankai_gallery_rows_by_key( mankai_gallery_pick_record_rows( $record ) );
	$finals     = array();
	foreach ( $live as $row ) {
		$name = mankai_gallery_pick_match_name( (string) ( $row['filename'] ?? '' ) );
		if ( '' !== $name && ! isset( $proofs[ mankai_gallery_row_key( $row ) ] ) && ! isset( $finals[ $name ] ) ) {
			$finals[ $name ] = $row;
		}
	}
	foreach ( $proofs as $key => $row ) {
		if ( empty( $row['client_selected'] ) ) {
			continue;
		}
		$final = $finals[ mankai_gallery_pick_match_name( (string) $row['filename'] ) ] ?? null;
		$out[] = array(
			// A proof still in the gallery is shown as the gallery has it (its preview addresses).
			'row'    => isset( $in_gallery[ $key ] ) ? array_merge( $in_gallery[ $key ], array( 'client_notes' => $row['client_notes'] ) ) : $row,
			'status' => $final ? 'final' : ( isset( $in_gallery[ $key ] ) ? 'proof' : 'removed' ),
			'final'  => $final,
			'stored' => isset( $in_gallery[ $key ] ) || isset( $held[ $key ] ),
		);
	}
	return $out;
}

/**
 * A file name as finished files are matched to proofs: its base name (no extension, no "-scaled"),
 * whatever the case. "IMG_0412.jpg" and "img_0412.TIF" match; "IMG_0412-edit.jpg" does not.
 *
 * @param string $filename Stored file name.
 * @return string '' when there is no name.
 */
function mankai_gallery_pick_match_name( $filename ) {
	$base = mankai_gallery_pick_base_name( $filename );
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $base, 'UTF-8' ) : strtolower( $base );
}

/**
 * A pick's status in words, for the Selections tab and the CSV.
 *
 * @param array{status:string,final:array<string,mixed>|null,stored:bool} $pick From mankai_gallery_picks_with_status().
 * @return string
 */
function mankai_gallery_pick_status_text( array $pick ) {
	if ( 'final' === $pick['status'] ) {
		return __( 'Finished file uploaded', 'mankai-crm' );
	}
	if ( 'proof' === $pick['status'] ) {
		return __( 'Proof', 'mankai-crm' );
	}
	return ! empty( $pick['stored'] ) ? __( 'Removed (kept)', 'mankai-crm' ) : __( 'Removed', 'mankai-crm' );
}

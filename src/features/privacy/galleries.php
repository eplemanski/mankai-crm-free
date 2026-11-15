<?php
/**
 * Galleries a person is the client of, and what they did in them.
 *
 * A gallery is a post tied to the client's account. What the client did in it is the data about
 * the person: the photos they picked, their notes on photos, and the print sizes they chose. Those
 * live in the gallery images table (or, for a gallery not yet moved there, in a list in the
 * gallery's own meta).
 *
 * Export lists each gallery with its picks, notes and print sizes. Erase clears the picks, notes,
 * print sizes and the saved pick record, and keeps the gallery and its photos: they are the
 * studio's finished work, and deleting a delivered gallery is the studio's decision, not a side
 * effect of a privacy request. The studio is told so.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'export-format.php' );
mankai_privacy_load( 'post-units.php' );

/**
 * The gallery post type.
 *
 * @return string
 */
function mankai_privacy_gallery_type() {
	return mankai_privacy_cpt( 'MANKAI_PORTAL_GALLERY_CPT', 'mankai_crm_gallery' );
}

/**
 * Name of the gallery images table when it exists, else ''.
 *
 * @return string
 */
function mankai_privacy_gallery_table() {
	global $wpdb;
	$table = $wpdb->prefix . 'mankai_gallery_images';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a schema check on the plugin's own table.
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? $table : '';
}

/**
 * Whether a gallery's photos are in the images table rather than in its meta.
 *
 * @param int $gallery_id Gallery id.
 * @return bool
 */
function mankai_privacy_gallery_is_in_table( $gallery_id ) {
	return '1' === (string) get_post_meta( $gallery_id, '_mankai_gallery_images_migrated', true );
}

/**
 * What the client picked, noted and ordered in a gallery.
 *
 * @param int $gallery_id Gallery id.
 * @return array<int,array{filename:string,selected:bool,notes:string,sizes:string}> Only photos with something on them.
 */
function mankai_privacy_gallery_picks( $gallery_id ) {
	global $wpdb;
	$rows = array();
	$all  = array();
	$tbl  = mankai_privacy_gallery_table();
	if ( '' !== $tbl && mankai_privacy_gallery_is_in_table( $gallery_id ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$all = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT filename, client_selected, client_notes, print_sizes_ordered FROM %i WHERE gallery_id = %d ORDER BY sort_order ASC, id ASC', $tbl, $gallery_id ), ARRAY_A );
	} else {
		$meta = get_post_meta( $gallery_id, 'mankai_gallery_images', true );
		$all  = is_array( $meta ) ? $meta : array();
	}
	foreach ( $all as $image ) {
		$image = (array) $image;
		$sizes = $image['print_sizes_ordered'] ?? '';
		$sizes = is_string( $sizes ) ? $sizes : (string) wp_json_encode( $sizes );
		$row   = array(
			'filename' => (string) ( $image['filename'] ?? '' ),
			'selected' => ! empty( $image['client_selected'] ),
			'notes'    => trim( (string) ( $image['client_notes'] ?? '' ) ),
			'sizes'    => in_array( $sizes, array( '', '[]', 'null' ), true ) ? '' : $sizes,
		);
		if ( $row['selected'] || '' !== $row['notes'] || '' !== $row['sizes'] ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * The picks as the lines of an export row.
 *
 * @param array<int,array<string,mixed>> $picks From mankai_privacy_gallery_picks().
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_gallery_pick_rows( array $picks ) {
	$lines = array();
	foreach ( $picks as $pick ) {
		$line = $pick['filename'];
		if ( '' !== $pick['notes'] ) {
			/* translators: %s: the client's note on a photo. */
			$line .= ' (' . sprintf( __( 'note: %s', 'mankai-crm' ), $pick['notes'] ) . ')';
		}
		if ( '' !== $pick['sizes'] ) {
			/* translators: %s: print sizes the client chose for a photo. */
			$line .= ' (' . sprintf( __( 'print sizes: %s', 'mankai-crm' ), $pick['sizes'] ) . ')';
		}
		$lines[] = $line;
	}
	if ( ! $lines ) {
		return array();
	}
	return array(
		array(
			'name'  => __( 'Photos picked or noted', 'mankai-crm' ),
			'value' => implode( "\n", $lines ),
		),
	);
}

/**
 * The galleries export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_galleries( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	$size    = mankai_privacy_page_size();
	$ids     = mankai_privacy_post_ids(
		array( mankai_privacy_gallery_type() ),
		$subject,
		array( 'user' => 'client_user_id' ),
		array(
			'limit'  => $size,
			'offset' => ( $page - 1 ) * $size,
		)
	);
	$items   = array();
	foreach ( $ids as $id ) {
		$item = mankai_privacy_post_export_item(
			$id,
			'mankai-galleries',
			__( 'Mankai galleries', 'mankai-crm' ),
			array(
				'skip_keys'  => array( 'gallery_images', 'selections_record' ),
				'extra_rows' => mankai_privacy_gallery_pick_rows( mankai_privacy_gallery_picks( $id ) ),
			)
		);
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'data' => $items,
		'done' => count( $ids ) < $size,
	);
}

/**
 * Empties the client's picks, notes and print sizes in a gallery's meta list.
 *
 * @param int $gallery_id Gallery id.
 * @return void
 */
function mankai_privacy_clear_meta_picks( $gallery_id ) {
	$images = get_post_meta( $gallery_id, 'mankai_gallery_images', true );
	if ( ! is_array( $images ) || ! $images ) {
		return;
	}
	foreach ( $images as $i => $image ) {
		if ( ! is_array( $image ) ) {
			continue;
		}
		foreach ( array(
			'client_selected'     => 0,
			'client_notes'        => '',
			'print_sizes_ordered' => array(),
		) as $field => $empty ) {
			if ( array_key_exists( $field, $image ) ) {
				$images[ $i ][ $field ] = $empty;
			}
		}
	}
	update_post_meta( $gallery_id, 'mankai_gallery_images', wp_slash( $images ) );
}

/**
 * Clears what the client did in one gallery.
 *
 * @param int $gallery_id Gallery id.
 * @return void
 */
function mankai_privacy_clear_gallery( $gallery_id ) {
	global $wpdb;
	$tbl = mankai_privacy_gallery_table();
	if ( '' !== $tbl && mankai_privacy_gallery_is_in_table( $gallery_id ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET client_selected = 0, client_notes = NULL, print_sizes_ordered = NULL WHERE gallery_id = %d', $tbl, $gallery_id ) );
	} else {
		mankai_privacy_clear_meta_picks( $gallery_id );
	}
	delete_post_meta( $gallery_id, 'mankai_selections_record' );
	update_post_meta( $gallery_id, mankai_privacy_erased_key(), gmdate( 'Y-m-d H:i:s' ) );
}

/**
 * The galleries erase.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (only the first carries the message).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_galleries( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$size = mankai_privacy_page_size();
	$ids  = mankai_privacy_post_ids(
		array( mankai_privacy_gallery_type() ),
		$subject,
		array( 'user' => 'client_user_id' ),
		array(
			'limit'    => $size,
			'unerased' => true,
		)
	);
	foreach ( $ids as $id ) {
		mankai_privacy_clear_gallery( $id );
	}
	$message = 1 === $page && $ids ? __( 'The photos the person picked, their notes on photos and the print sizes they chose were cleared. The galleries and their photos were kept, because they are the studio\'s finished work; delete a gallery from Galleries if you also want its photos removed.', 'mankai-crm' ) : '';
	return mankai_privacy_erase_result( (bool) $ids, (bool) $ids, array( $message ), count( $ids ) < $size || $page > 400 );
}

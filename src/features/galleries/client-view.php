<?php
/**
 * What the client sees while the photographer works: the frozen view.
 *
 * Until 2026-10 the client's gallery page drew the gallery's photo list as it was that second. A
 * photographer who had the picks, removed the proofs and uploaded the finished files did all of it
 * in front of the client: proofs vanished from their page one by one and the finished photos showed
 * up (watermarked, small) days before delivery.
 *
 * From the moment the picks are in until the gallery is delivered, the client and anyone with the
 * share link see exactly the photos that were in the gallery when the picks came in: the rows of
 * the pick record (pick-record.php). What the studio adds is not shown; what it removes is still
 * shown (those files are held, held-photos.php). Delivering ends it: from then on they see the
 * gallery as it is.
 *
 * The page asks mankai_gallery_client_rows(). The image proxy asks mankai_gallery_viewer_may_see() for
 * every file, so a photo outside the client's view is refused even with an address signed for
 * them. Staff see the gallery as it is, and the frozen view when they look at the client page.
 *
 * Loaded from pick-record.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this gallery has been delivered: it is delivered now, or it was and its Published switch
 * is off (visibility.php brings such a gallery back as delivered, never as proofs).
 *
 * @param array<string,mixed>|int $gallery Gallery record, or its post ID.
 * @return bool
 */
function mankai_gallery_was_delivered( $gallery ) {
	$gallery_id = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : $gallery );
	if ( ! $gallery_id ) {
		return false;
	}
	$status = is_array( $gallery ) && isset( $gallery['gallery_status'] ) ? (string) $gallery['gallery_status'] : (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
	return 'delivered' === $status || '' !== trim( (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true ) );
}

/**
 * Whether the client's view of this gallery is frozen: their picks are in and it has never been
 * delivered.
 *
 * @param array<string,mixed>|int $gallery Gallery record, or its post ID.
 * @return bool
 */
function mankai_gallery_client_view_is_frozen( $gallery ) {
	$gallery_id = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : $gallery );
	return $gallery_id && ! mankai_gallery_was_delivered( $gallery ) && null !== mankai_gallery_pick_record( $gallery_id );
}

/**
 * The photos the client's pages show, in order: the gallery's own while nothing is frozen, and the
 * ones that were there when the picks came in while it is.
 *
 * @param int                      $gallery_id Gallery post ID.
 * @param array<string,mixed>|null $gallery    Gallery record, when already loaded.
 * @return array<int,array<string,mixed>> Gallery image rows.
 */
function mankai_gallery_client_rows( $gallery_id, $gallery = null ) {
	$gallery_id = absint( $gallery_id );
	if ( ! mankai_gallery_client_view_is_frozen( is_array( $gallery ) ? $gallery : $gallery_id ) ) {
		return (array) mankai_portal_get_gallery_images( $gallery_id );
	}
	return mankai_gallery_record_rows_on_site( $gallery_id );
}

/**
 * The photos that were in the gallery when the picks came in and are still on this site (in the
 * gallery or held), in their order. One whose file has left the site altogether (a Media Library
 * photo deleted there) is left out, so no empty frame is drawn for it.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<int,array<string,mixed>> Gallery image rows; none without a pick record.
 */
function mankai_gallery_record_rows_on_site( $gallery_id ) {
	$rows   = mankai_gallery_pick_record_rows( mankai_gallery_pick_record( $gallery_id ) );
	$stored = mankai_gallery_blob_stored_times( array_column( $rows, 'blob_id' ) );
	$out    = array();
	foreach ( $rows as $row ) {
		$blob = absint( $row['blob_id'] ?? 0 );
		if ( $blob ? isset( $stored[ $blob ] ) : (bool) get_post( absint( $row['attachment_id'] ?? 0 ) ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * The cover a client page shows while the view is frozen: the one the gallery had when the picks
 * came in, whatever the studio has set or removed since. Staff in the CRM get the gallery's own.
 *
 * @param int                     $gallery_id Gallery post ID.
 * @param array<string,mixed>|int $gallery    Gallery record, or its post ID.
 * @return array{0:int,1:int}|null Attachment ID and blob ID (both 0: no cover); null when the
 *                                 gallery's own cover shows.
 */
function mankai_gallery_frozen_cover( $gallery_id, $gallery ) {
	$gallery_id = absint( $gallery_id );
	$in_crm     = function_exists( 'is_admin' ) && is_admin() && current_user_can( 'manage_options' );
	if ( $in_crm || ! mankai_gallery_client_view_is_frozen( is_array( $gallery ) && ! empty( $gallery['ID'] ) ? $gallery : $gallery_id ) ) {
		return null;
	}
	$key = (string) ( mankai_gallery_pick_record( $gallery_id )['cover'] ?? '' );
	$row = '' !== $key ? ( mankai_gallery_rows_by_key( mankai_gallery_record_rows_on_site( $gallery_id ) )[ $key ] ?? array() ) : array();
	return array( absint( $row['attachment_id'] ?? 0 ), absint( $row['blob_id'] ?? 0 ) );
}

/**
 * What a client page says in place of the photos when the view is frozen and none of the photos
 * the client picked from is on this site any more (a gallery whose proofs were removed before
 * removed proofs were kept). The photos in it now show when it is delivered.
 *
 * @param array<string,mixed> $gallery  Gallery record.
 * @param bool                $is_staff Whether the viewer is staff looking at the client page.
 * @return string Plain text, '' when there are photos to show.
 */
function mankai_gallery_frozen_empty_notice( array $gallery, $is_staff = false ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	if ( ! mankai_gallery_client_view_is_frozen( $gallery ) || mankai_gallery_visible_rows( mankai_gallery_record_rows_on_site( $gallery_id ) ) ) {
		return '';
	}
	return $is_staff
		? __( 'Your client sees a note here, not photos: their picks are in and the proofs they chose from are no longer in this gallery. The photos in it now show when you deliver.', 'mankai-crm' )
		: __( 'Your photos are being edited. They will be here as soon as they are ready.', 'mankai-crm' );
}

/**
 * Whether the record holds this photo: it was in the gallery when the picks came in.
 *
 * @param array<string,mixed>|null $record        From mankai_gallery_pick_record().
 * @param int                      $blob_id       Blob ID (0 for a media-library photo).
 * @param int                      $attachment_id Attachment ID (0 for a privately stored photo).
 * @return bool
 */
function mankai_gallery_pick_record_has( $record, $blob_id, $attachment_id = 0 ) {
	$blob_id       = absint( $blob_id );
	$attachment_id = absint( $attachment_id );
	if ( ! is_array( $record ) || ( ! $blob_id && ! $attachment_id ) ) {
		return false;
	}
	foreach ( (array) ( $record['rows'] ?? array() ) as $row ) {
		if ( $blob_id ? (int) ( $row['b'] ?? 0 ) === $blob_id : ( ! (int) ( $row['b'] ?? 0 ) && (int) ( $row['a'] ?? 0 ) === $attachment_id ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether one of this gallery's photos is a proof: its picks are in and the photo was there when
 * they came in. A proof that is removed is held, not deleted (held-photos.php).
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $row        Gallery image row.
 * @return bool
 */
function mankai_gallery_row_is_proof( $gallery_id, $row ) {
	$record = mankai_gallery_pick_record( $gallery_id );
	return $record && is_array( $row ) && mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) );
}

/**
 * Whether the visitor may be sent this photo of this gallery at all (the image proxy's question,
 * after the address's signature and the gallery's own access rules have passed).
 *
 * Staff: any photo in the gallery, and any proof they took out of it (the held list and the
 * Selections tab still show those). Everyone else, and staff asking for the client's view: while
 * the view is frozen only the photos that were there when the picks came in, whether or not they
 * are still in the gallery; otherwise the photos in the gallery now.
 *
 * @param array<string,mixed>|int $gallery       Gallery record, or its post ID.
 * @param int                     $blob_id       Blob ID (0 for a media-library photo).
 * @param int                     $attachment_id Attachment ID (0 for a privately stored photo).
 * @param bool                    $as_client     Staff asking for what the client sees.
 * @return bool
 */
function mankai_gallery_viewer_may_see( $gallery, $blob_id, $attachment_id = 0, $as_client = false ) {
	$gallery_id    = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : $gallery );
	$blob_id       = absint( $blob_id );
	$attachment_id = absint( $attachment_id );
	if ( ! $gallery_id || ( ! $blob_id && ! $attachment_id ) ) {
		return false;
	}
	$staff = ! $as_client && current_user_can( 'manage_options' );
	if ( ! $staff && mankai_gallery_client_view_is_frozen( $gallery ) ) {
		return mankai_gallery_pick_record_has( mankai_gallery_pick_record( $gallery_id ), $blob_id, $attachment_id );
	}
	$in_gallery = $blob_id ? mankai_portal_gallery_blob_in_gallery( $gallery_id, $blob_id ) : mankai_portal_gallery_attachment_in_gallery( $gallery_id, $attachment_id );
	if ( $in_gallery || ! $staff ) {
		return $in_gallery;
	}
	return isset( mankai_gallery_rows_by_key( mankai_gallery_held_rows( $gallery_id ) )[ $blob_id ? 'b' . $blob_id : 'a' . $attachment_id ] );
}

/**
 * How a gallery's photos stand against its pick record: how many photos the client sees while the
 * view is frozen, how many of the proofs are still in the gallery, and how many photos have been
 * added since.
 *
 * @param int                                 $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>>|null $live       The gallery's rows, when already loaded.
 * @return array{record:bool,seen:int,proofs:int,added:int}
 */
function mankai_gallery_proof_counts( $gallery_id, $live = null ) {
	$gallery_id = absint( $gallery_id );
	$record     = mankai_gallery_pick_record( $gallery_id );
	$live       = is_array( $live ) ? $live : (array) mankai_portal_get_gallery_images( $gallery_id );
	$out        = array(
		'record' => (bool) $record,
		'seen'   => 0,
		'proofs' => 0,
		'added'  => 0,
	);
	if ( ! $record ) {
		return $out;
	}
	$out['seen'] = count( mankai_gallery_visible_rows( mankai_gallery_record_rows_on_site( $gallery_id ) ) );
	foreach ( mankai_gallery_visible_rows( $live ) as $row ) {
		++$out[ mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ? 'proofs' : 'added' ];
	}
	return $out;
}

/**
 * What staff are told while the client's view is frozen. '' when it isn't.
 *
 * @param array<string,mixed>|int $gallery Gallery record, or its post ID.
 * @return string
 */
function mankai_gallery_frozen_notice( $gallery ) {
	$gallery_id = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : $gallery );
	if ( ! mankai_gallery_client_view_is_frozen( $gallery ) ) {
		return '';
	}
	$seen   = mankai_gallery_proof_counts( $gallery_id )['seen'];
	$status = is_array( $gallery ) && isset( $gallery['gallery_status'] ) ? (string) $gallery['gallery_status'] : (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
	if ( 'published' !== $status ) {
		/* translators: %d: number of proofs the client sees once the gallery is published again */
		return sprintf( _n( 'This gallery is unpublished. Published again, your client sees the %d proof until you deliver.', 'This gallery is unpublished. Published again, your client sees the %d proofs until you deliver.', $seen, 'mankai-crm' ), $seen );
	}
	/* translators: %d: number of proofs the client still sees */
	return sprintf( _n( 'Your client still sees the %d proof. Changes go live when you deliver.', 'Your client still sees the %d proofs. Changes go live when you deliver.', $seen, 'mankai-crm' ), $seen );
}

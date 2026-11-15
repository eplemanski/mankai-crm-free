<?php
/**
 * What a gallery action will do, said before it is done: the words of the confirm dialogs for
 * removing a photo, removing the proofs, putting proofs back and deleting held photos (the owner's
 * rule, 2026-10-10: anything that can't be undone or that the client will notice asks first, in
 * plain words that are true for this gallery now).
 *
 * Every answer is counted when it is asked for (how many photos, how much space, who sees what),
 * never written into the page ahead of time: the editor stays open while photos come and go. An
 * answer is a short question and a few rows (confirm-dialog.php draws them: a few words beside a
 * badge, with a quieter second line where the first can't say it all); its 'message' is the same
 * rows as sentences, for anywhere that can only show text.
 * Deliver has its own dialog (deliver-confirm.php) and deleting a gallery its own words
 * (gallery-delete.php). The requests are answered in proofs-actions.php.
 *
 * Loaded from pick-record.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/confirm-dialog.php'; // The rows the answers are made of, and the dialog that shows them.

/**
 * Who sees what the gallery shows, as the subject of a sentence: the client's first name,
 * "Anyone with the share link" for a gallery only its link opens, or '' when nobody can open it
 * (not published, closed, or with neither a client nor a link).
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_gallery_viewer_subject( array $gallery ) {
	if ( ! in_array( (string) ( $gallery['gallery_status'] ?? '' ), array( 'published', 'delivered' ), true ) || mankai_portal_gallery_is_expired( $gallery ) ) {
		return '';
	}
	$user = get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	if ( $user ) {
		return mankai_gallery_first_name( $user );
	}
	return '' !== (string) ( $gallery['gallery_public_token'] ?? '' ) ? __( 'Anyone with the share link', 'mankai-crm' ) : '';
}

/**
 * The sentence that follows one about what the client sees, when the gallery also has a share
 * link: the same is true for whoever has it. '' without a client and a link both.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_gallery_link_too_sentence( array $gallery ) {
	$has_client = (bool) get_userdata( absint( $gallery['client_user_id'] ?? 0 ) );
	return $has_client && '' !== (string) ( $gallery['gallery_public_token'] ?? '' ) && '' !== mankai_gallery_viewer_subject( $gallery )
		? __( 'So does anyone with the share link.', 'mankai-crm' )
		: '';
}

/**
 * One of the gallery's rows by its IDs.
 *
 * @param array<int,array<string,mixed>> $rows          Gallery image rows.
 * @param int                            $blob_id       Blob ID (0 for a media-library photo).
 * @param int                            $attachment_id Attachment ID (used without a blob ID).
 * @return array<string,mixed>|null
 */
function mankai_gallery_find_row( array $rows, $blob_id, $attachment_id = 0 ) {
	$key = mankai_gallery_row_key(
		array(
			'blob_id'       => $blob_id,
			'attachment_id' => $attachment_id,
		)
	);
	return '' !== $key ? ( mankai_gallery_rows_by_key( $rows )[ $key ] ?? null ) : null;
}

/**
 * The answer every question here gives: the dialog's question, what will happen, and its button.
 *
 * @param string                                      $title   The question.
 * @param array<int,array<string,string>|string|null> $rows    What will happen, a row each (mankai_gallery_confirm_row());
 *                                                             a plain sentence for an answer that is only told. Empty ones are dropped.
 * @param string                                      $confirm The button that goes ahead.
 * @param bool                                        $danger  Whether going ahead deletes something for good.
 * @return array{title:string,message:string,rows:array<int,array<string,string>>,confirm:string,danger:bool}
 */
function mankai_gallery_ask_answer( $title, array $rows, $confirm, $danger ) {
	$kept = array();
	foreach ( $rows as $row ) {
		$row = is_string( $row ) ? mankai_gallery_confirm_row( 'info', 'grey', $row ) : $row;
		if ( is_array( $row ) && '' !== (string) ( $row['line'] ?? '' ) ) {
			$kept[] = $row;
		}
	}
	return array(
		'title'   => (string) $title,
		'message' => mankai_gallery_confirm_rows_text( $kept ),
		'rows'    => $kept,
		'confirm' => (string) $confirm,
		'danger'  => (bool) $danger,
	);
}

/**
 * The row about whoever can open the gallery, when photos leave it: they stop seeing them right
 * away, or still see them until delivery while what they see is frozen; and that the same goes
 * for the share link.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param int                 $count   How many photos leave.
 * @return array<string,string> A row.
 */
function mankai_gallery_ask_sees_row( array $gallery, $count ) {
	$subject = mankai_gallery_viewer_subject( $gallery );
	$count   = max( 1, absint( $count ) );
	if ( '' === $subject ) {
		return mankai_gallery_confirm_row( 'hidden', 'grey', __( 'No client can open this gallery now', 'mankai-crm' ) );
	}
	if ( mankai_gallery_client_view_is_frozen( $gallery ) ) {
		/* translators: 1: number of photos, 2: the client's first name, or "Anyone with the share link" */
		$line = sprintf( _n( '%2$s still sees it', '%2$s still sees them', $count, 'mankai-crm' ), $count, $subject );
		return mankai_gallery_confirm_row( 'visibility', 'blue', $line, trim( __( 'Until you deliver.', 'mankai-crm' ) . ' ' . mankai_gallery_link_too_sentence( $gallery ) ) );
	}
	/* translators: 1: number of photos, 2: the client's first name, or "Anyone with the share link" */
	$line = sprintf( _n( '%2$s stops seeing it right away', '%2$s stops seeing them right away', $count, 'mankai-crm' ), $count, $subject );
	return mankai_gallery_confirm_row( 'hidden', 'amber', $line, mankai_gallery_link_too_sentence( $gallery ) );
}

/**
 * Removing one photo or video: whether it is kept on this site (a proof, once the picks are in) or
 * deleted for good, and what whoever can open the gallery sees of it. The dialog's summary row
 * shows the photo itself, with its name and size.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $blob_id       Blob ID (0 for a media-library photo).
 * @param int $attachment_id Attachment ID.
 * @return array<string,mixed> The dialog's words, and 'photo' (row, about, video) for its summary row;
 *                             with 'gone' => true when the photo isn't in the gallery.
 */
function mankai_gallery_ask_remove_photo( $gallery_id, $blob_id, $attachment_id = 0 ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	$row     = $gallery ? mankai_gallery_find_row( (array) mankai_portal_get_gallery_images( $gallery_id ), $blob_id, $attachment_id ) : null;
	if ( ! $row ) {
		return array( 'gone' => true ) + mankai_gallery_ask_answer( '', array( __( 'That photo is no longer in this gallery. Reload the page to see it as it is now.', 'mankai-crm' ) ), '', false );
	}
	$blob     = absint( $row['blob_id'] ?? 0 );
	$is_video = $blob && isset( mankai_gallery_blob_video_ids( array( $blob ) )[ $blob ] );
	$held     = mankai_gallery_should_hold( $gallery_id, $row );
	$picked   = ! empty( $row['client_selected'] );
	$size     = mankai_gallery_size_text( mankai_gallery_rows_file_bytes( array( $row ) ) ); // The photo's own file, as the editor's header counts it; not the previews kept beside it.
	$kind     = $is_video ? __( 'Video', 'mankai-crm' ) : ( $held ? __( 'Proof', 'mankai-crm' ) : __( 'Photo', 'mankai-crm' ) );
	$photo    = array(
		'row'   => $row,
		/* translators: 1: a file's size, e.g. "4.2 MB", 2: what it is: Proof, Photo or Video */
		'about' => sprintf( __( '%1$s · %2$s', 'mankai-crm' ), $size, $kind ),
		'video' => $is_video,
	);

	if ( $held ) {
		$rows = array(
			mankai_gallery_confirm_row( 'archive', 'blue', __( 'Its file stays on this site', 'mankai-crm' ), __( 'You can put it back.', 'mankai-crm' ) ),
			mankai_gallery_ask_sees_row( $gallery, 1 ),
			$picked ? mankai_gallery_confirm_row( 'heart', 'blue', __( 'It is one of the picks', 'mankai-crm' ), __( 'It stays on the Selections tab.', 'mankai-crm' ) ) : null,
		);
		return array( 'photo' => $photo ) + mankai_gallery_ask_answer( $is_video ? __( 'Remove this video?', 'mankai-crm' ) : __( 'Remove this proof?', 'mankai-crm' ), $rows, $is_video ? __( 'Remove video', 'mankai-crm' ) : __( 'Remove proof', 'mankai-crm' ), false );
	}

	$att     = absint( $row['attachment_id'] ?? 0 );
	$deletes = false;
	if ( ! $blob ) {
		$first = mankai_gallery_confirm_row( 'admin-media', 'blue', __( 'Its Media Library copy stays', 'mankai-crm' ), __( 'It only leaves this gallery.', 'mankai-crm' ) );
	} elseif ( mankai_gallery_blob_has_print_ref( $blob ) ) {
		$first = mankai_gallery_confirm_row( 'cart', 'blue', __( 'Its file is kept', 'mankai-crm' ), __( 'A print order uses it. It leaves the gallery for good.', 'mankai-crm' ) );
	} else {
		// Deleted for good. One moved into private storage with its Media Library copy still there: Remove never touches that copy.
		$deletes = true;
		$first   = $att && 'attachment' === get_post_type( $att )
			? mankai_gallery_confirm_row( 'trash', 'red', __( 'The gallery’s copy is deleted for good', 'mankai-crm' ), __( 'Its copy in your Media Library stays.', 'mankai-crm' ) )
			: mankai_gallery_confirm_row( 'trash', 'red', __( 'Deleted from this site for good', 'mankai-crm' ) );
	}
	$subject = mankai_gallery_viewer_subject( $gallery );
	$rows    = array(
		$first,
		'' !== $subject && mankai_gallery_client_view_is_frozen( $gallery )
			/* translators: %s: the client's first name, or "Anyone with the share link" */
			? mankai_gallery_confirm_row( 'hidden', 'grey', sprintf( __( '%s has not seen it', 'mankai-crm' ), $subject ), __( 'It was added after the picks came in.', 'mankai-crm' ) )
			: mankai_gallery_ask_sees_row( $gallery, 1 ),
		$picked ? mankai_gallery_confirm_row( 'heart', 'amber', __( 'Its pick goes with it', 'mankai-crm' ), __( 'It is one of the photos picked so far.', 'mankai-crm' ) ) : null,
		$deletes ? mankai_gallery_confirm_row( 'lock', 'amber', __( 'Can’t be undone', 'mankai-crm' ) ) : null,
	);
	if ( ! $deletes ) {
		// Its file stays (in the Media Library, or for the print order): it is removed, not deleted.
		return array( 'photo' => $photo ) + mankai_gallery_ask_answer( $is_video ? __( 'Remove this video?', 'mankai-crm' ) : __( 'Remove this photo?', 'mankai-crm' ), $rows, $is_video ? __( 'Remove video', 'mankai-crm' ) : __( 'Remove photo', 'mankai-crm' ), false );
	}
	return array( 'photo' => $photo ) + mankai_gallery_ask_answer( $is_video ? __( 'Delete this video?', 'mankai-crm' ) : __( 'Delete this photo?', 'mankai-crm' ), $rows, $is_video ? __( 'Delete video', 'mankai-crm' ) : __( 'Delete photo', 'mankai-crm' ), true );
}

/**
 * Removing every proof still in the gallery: they are kept on this site, what was added since
 * stays, and what whoever can open the gallery sees.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed> The dialog's words; with 'gone' => true when no proof is in the gallery.
 */
function mankai_gallery_ask_remove_proofs( $gallery_id ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	$record  = $gallery ? mankai_gallery_pick_record( $gallery_id ) : null;
	$proofs  = array();
	$added   = array();
	foreach ( $record ? mankai_gallery_visible_rows( (array) mankai_portal_get_gallery_images( $gallery_id ) ) : array() as $row ) {
		if ( mankai_gallery_pick_record_has( $record, absint( $row['blob_id'] ?? 0 ), absint( $row['attachment_id'] ?? 0 ) ) ) {
			$proofs[] = $row;
		} else {
			$added[] = $row;
		}
	}
	$count = count( $proofs );
	if ( ! $count ) {
		return array( 'gone' => true ) + mankai_gallery_ask_answer( '', array( __( 'There are no proofs in this gallery now. Reload the page to see it as it is.', 'mankai-crm' ) ), '', false );
	}
	$size = mankai_gallery_size_text( mankai_gallery_rows_bytes( $gallery_id, $proofs ) );
	return mankai_gallery_ask_answer(
		/* translators: %d: number of proofs */
		sprintf( _n( 'Remove %d proof?', 'Remove %d proofs?', $count, 'mankai-crm' ), $count ),
		array(
			mankai_gallery_confirm_row(
				'archive',
				'blue',
				_n( 'Its file stays on this site', 'Their files stay on this site', $count, 'mankai-crm' ),
				/* translators: 1: number of proofs, 2: their size, e.g. "1.4 GB" */
				sprintf( _n( '%2$s. You can put it back.', '%2$s. You can put them back.', $count, 'mankai-crm' ), $count, $size )
			),
			$added
				/* translators: %s: what was added since the picks came in, e.g. "30 photos and 1 video" */
				? mankai_gallery_confirm_row( 'images-alt2', 'green', __( 'What you added since stays', 'mankai-crm' ), sprintf( __( '%s, added after the picks came in.', 'mankai-crm' ), mankai_gallery_media_count_text( $added ) ) )
				: mankai_gallery_confirm_row( 'warning', 'amber', __( 'The gallery will be empty', 'mankai-crm' ), __( 'Until you upload the finished photos.', 'mankai-crm' ) ),
			mankai_gallery_ask_sees_row( $gallery, $count ),
			mankai_gallery_confirm_row( 'heart', 'blue', __( 'The picks stay on the Selections tab', 'mankai-crm' ) ),
		),
		__( 'Remove proofs', 'mankai-crm' ),
		false
	);
}

/**
 * Putting held proofs back. Nothing to ask while the client's view is frozen or nobody can open
 * the gallery (it can be undone and nobody notices); once delivered, the client sees them again.
 *
 * @param int      $gallery_id Gallery post ID.
 * @param string[] $keys       Which held proofs ("b12", "a34"); none for all of them.
 * @return array<string,mixed> The dialog's words; with 'skip' => true when there is nothing to ask.
 */
function mankai_gallery_ask_put_back( $gallery_id, array $keys = array() ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	$held    = mankai_gallery_rows_by_key( mankai_gallery_held_rows( $gallery_id ) );
	$count   = $keys ? count( array_intersect( array_map( 'strval', $keys ), array_keys( $held ) ) ) : count( $held );
	$subject = $gallery ? mankai_gallery_viewer_subject( $gallery ) : '';
	if ( ! $gallery || ! $count || '' === $subject || mankai_gallery_client_view_is_frozen( $gallery ) ) {
		return array( 'skip' => true ) + mankai_gallery_ask_answer( '', array(), '', false );
	}
	return mankai_gallery_ask_answer(
		/* translators: %d: number of proofs */
		sprintf( _n( 'Put %d proof back?', 'Put %d proofs back?', $count, 'mankai-crm' ), $count ),
		array(
			mankai_gallery_confirm_row(
				'visibility',
				'blue',
				/* translators: 1: number of proofs, 2: the client's first name, or "Anyone with the share link" */
				sprintf( _n( '%2$s sees it again right away', '%2$s sees them again right away', $count, 'mankai-crm' ), $count, $subject ),
				trim( _n( 'And can download it.', 'And can download them.', $count, 'mankai-crm' ) . ' ' . mankai_gallery_link_too_sentence( $gallery ) )
			),
		),
		__( 'Put back', 'mankai-crm' ),
		false
	);
}

/**
 * The rows about the Media Library when held proofs are deleted: the copies that go too, the
 * copies that stay because something else uses them, and the photos that live there and are only
 * let go of.
 *
 * @param array<string,int> $copies How many of each: media_gone, copies_kept.
 * @param int               $stay   Media Library photos that are not deleted, beside ones that are.
 * @return array<int,array<string,string>|null>
 */
function mankai_gallery_ask_media_rows( array $copies, $stay ) {
	$gone = absint( $copies['media_gone'] ?? 0 );
	$kept = absint( $copies['copies_kept'] ?? 0 );
	$stay = absint( $stay );
	return array(
		/* translators: %d: number of Media Library copies deleted */
		$gone ? mankai_gallery_confirm_row( 'admin-media', 'red', sprintf( _n( '%d Media Library copy is deleted too', '%d Media Library copies are deleted too', $gone, 'mankai-crm' ), $gone ) ) : null,
		/* translators: %d: number of Media Library copies kept */
		$kept ? mankai_gallery_confirm_row( 'admin-media', 'blue', sprintf( _n( '%d Media Library copy stays', '%d Media Library copies stay', $kept, 'mankai-crm' ), $kept ), _n( 'It is used elsewhere.', 'They are used elsewhere.', $kept, 'mankai-crm' ) ) : null,
		$stay
			? mankai_gallery_confirm_row(
				'admin-media',
				'blue',
				/* translators: %d: number of Media Library photos that are not deleted */
				sprintf( _n( '%d more only leaves this gallery', '%d more only leave this gallery', $stay, 'mankai-crm' ), $stay ),
				_n( 'It is a Media Library photo that is used elsewhere, and stays there.', 'They are Media Library photos that are used elsewhere, and stay there.', $stay, 'mankai-crm' )
			)
			: null,
	);
}

/**
 * Deleting the held proofs of a delivered gallery for good: how many, the space it frees, that the
 * client doesn't see them, the picks that lose their photo on the Selections tab, the ones that
 * stay because a print order uses them, and what happens in the Media Library (a copy nothing else
 * uses goes too; a photo that lives there and is used elsewhere is not deleted, and is counted
 * apart). When every one of them is such a photo, the question is whether to clear them.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed> The dialog's words; with 'gone' => true when there is nothing to delete.
 */
function mankai_gallery_ask_delete_held( $gallery_id ) {
	$gallery = mankai_portal_get_gallery( $gallery_id );
	if ( ! $gallery || ! mankai_gallery_was_delivered( $gallery ) ) {
		return array( 'gone' => true ) + mankai_gallery_ask_answer( '', array( __( 'Held proofs can be deleted once the gallery is delivered: until then your client still sees them.', 'mankai-crm' ) ), '', false );
	}
	$split = mankai_gallery_held_split( $gallery_id );
	$fates = mankai_gallery_delete_fates( $gallery_id, $split['gone'] );
	$count = count( $fates['gone'] ); // Deleted for good.
	$stay  = count( $fates['stay'] ); // Media Library photos something else uses: not deleted, only no longer held.
	$kept  = count( $split['keep'] );
	if ( ! $count && ! $stay ) {
		/* translators: %d: number of held proofs a print order uses */
		$why = $kept ? sprintf( _n( 'The %d held proof stays: a print order uses it.', 'The %d held proofs stay: print orders use them.', $kept, 'mankai-crm' ), $kept ) : __( 'There are no held proofs now. Reload the page to see the gallery as it is.', 'mankai-crm' );
		return array( 'gone' => true ) + mankai_gallery_ask_answer( '', array( $why ), '', false );
	}
	$going   = mankai_gallery_rows_by_key( $split['gone'] );
	$no_file = 0;
	foreach ( mankai_gallery_picks_with_status( $gallery_id ) as $pick ) {
		$no_file += 'removed' === $pick['status'] && isset( $going[ mankai_gallery_row_key( $pick['row'] ) ] ) ? 1 : 0;
	}
	$subject = mankai_gallery_viewer_subject( $gallery );
	$all     = $count + $stay;
	$rows    = array(
		$count
			/* translators: %s: the space the held proofs take, e.g. "1.4 GB" */
			? mankai_gallery_confirm_row( 'trash', 'red', __( 'Deleted from this site for good', 'mankai-crm' ), sprintf( __( '%s freed.', 'mankai-crm' ), mankai_gallery_size_text( mankai_gallery_delete_fates_bytes( $gallery_id, $fates ) ) ) )
			: mankai_gallery_confirm_row( 'admin-media', 'blue', __( 'Nothing is deleted', 'mankai-crm' ), _n( 'It is a Media Library photo that is used elsewhere. It stays there, and only leaves this gallery.', 'They are Media Library photos that are used elsewhere. They stay there, and only leave this gallery.', $stay, 'mankai-crm' ) ),
		'' !== $subject
			/* translators: 1: number of held proofs, 2: the client's first name, or "Anyone with the share link" */
			? mankai_gallery_confirm_row( 'hidden', 'grey', sprintf( _n( '%2$s doesn’t see it', '%2$s doesn’t see them', $all, 'mankai-crm' ), $all, $subject ), _n( 'It is no longer in the gallery.', 'They are no longer in the gallery.', $all, 'mankai-crm' ) )
			: null,
		$no_file
			/* translators: %d: number of picks left without a photo */
			? mankai_gallery_confirm_row( 'heart', 'amber', sprintf( _n( '%d pick loses its photo', '%d picks lose their photos', $no_file, 'mankai-crm' ), $no_file ), _n( 'No finished file has its name. The Selections tab keeps its name and note.', 'No finished file has their names. The Selections tab keeps their names and notes.', $no_file, 'mankai-crm' ) )
			: null,
		$kept
			/* translators: %d: number of held proofs that stay */
			? mankai_gallery_confirm_row( 'cart', 'blue', sprintf( _n( '%d more stays', '%d more stay', $kept, 'mankai-crm' ), $kept ), _n( 'A print order uses it.', 'Print orders use them.', $kept, 'mankai-crm' ) )
			: null,
	);
	$rows    = array_merge( $rows, mankai_gallery_ask_media_rows( array_map( 'count', $fates ), $count ? $stay : 0 ) );
	if ( ! $count ) {
		// Nothing to delete for good: the held list only lets go of them.
		/* translators: %d: number of held proofs */
		return mankai_gallery_ask_answer( sprintf( _n( 'Clear %d held proof?', 'Clear %d held proofs?', $stay, 'mankai-crm' ), $stay ), $rows, __( 'Clear held photos', 'mankai-crm' ), false );
	}
	$rows[] = mankai_gallery_confirm_row( 'lock', 'amber', __( 'Can’t be undone', 'mankai-crm' ) );
	/* translators: %d: number of held proofs */
	return mankai_gallery_ask_answer( sprintf( _n( 'Delete %d held proof?', 'Delete %d held proofs?', $count, 'mankai-crm' ), $count ), $rows, __( 'Delete held photos', 'mankai-crm' ), true );
}

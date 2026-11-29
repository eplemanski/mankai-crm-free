<?php
/**
 * The client's picks in a proofing gallery: one set of rules for the heart-and-note handler, the
 * lock after submitting, and every screen that counts picks.
 *
 * - The number of photos the client's package includes is
 *   mankai_portal_resolve_included_images_for_gallery(): the session package's included photos plus
 *   any earned, or the gallery's own selection limit when that is higher. The client's counter ("4 of 25"), the
 *   limit on new picks and the staff cards all use it.
 * - Picks go beyond that number only at a per-photo price; a whole-gallery price sells every photo
 *   at once instead. Extras that cost nothing never hold a submitted gallery open.
 * - Once the picks are submitted and nothing is owed, hearts and notes are frozen.
 *
 * Loaded from domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money the client must still pay before their picks go through, for picks beyond the included
 * photos: 0 when there are no extras, extras are free, they're paid, or the studio bills them later
 * (sent while no payment processor was connected, mankai_portal_gallery_extras_billed_later()).
 *
 * @param array<string,mixed> $gallery        Gallery record.
 * @param int                 $selected_count Photos picked.
 * @return float
 */
function mankai_portal_gallery_extras_owed( $gallery, $selected_count ) {
	$gallery_id = absint( is_array( $gallery ) ? ( $gallery['ID'] ?? 0 ) : 0 );
	if ( ! $gallery_id || get_post_meta( $gallery_id, 'mankai_selections_extras_paid', true ) || mankai_portal_gallery_extras_billed_later( $gallery_id ) ) {
		return 0.0;
	}
	$included = function_exists( 'mankai_portal_resolve_included_images_for_gallery' ) ? (int) mankai_portal_resolve_included_images_for_gallery( $gallery ) : 0;
	$extras   = ( $included > 0 && (int) $selected_count > $included ) ? (int) $selected_count - $included : 0;
	if ( ! $extras || ! function_exists( 'mankai_portal_get_upsell_config' ) || ! function_exists( 'mankai_portal_calc_upsell_charge' ) ) {
		return 0.0;
	}
	return (float) mankai_portal_calc_upsell_charge( $extras, mankai_portal_get_upsell_config( (int) ( $gallery['session_id'] ?? 0 ), $gallery_id ) );
}

/**
 * Whether extra photos are billed later instead of paid when the picks are sent: no payment
 * processor is connected (mankai_portal_gateway_is_ready(), the check the print shop and the other
 * checkouts use), so the client sends their picks and the studio bills the extras afterwards.
 *
 * @return bool
 */
function mankai_portal_gallery_extras_bill_later() {
	return function_exists( 'mankai_portal_gateway_is_ready' ) && ! mankai_portal_gateway_is_ready();
}

/**
 * The extra photos a client sent to be billed later: how many, the price and currency they were
 * shown, and when (kept by mankai_portal_gallery_submit_billed_later()). Null when none were.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array{count:int,amount:float,currency:string,at:string}|null
 */
function mankai_portal_gallery_extras_billed_later( $gallery_id ) {
	$row = get_post_meta( absint( $gallery_id ), '_mankai_sel_extras_bill_later', true );
	if ( ! is_array( $row ) || (int) ( $row['count'] ?? 0 ) < 1 ) {
		return null;
	}
	return array(
		'count'    => (int) $row['count'],
		'amount'   => (float) ( $row['amount'] ?? 0 ),
		'currency' => (string) ( $row['currency'] ?? '' ),
		'at'       => (string) ( $row['at'] ?? '' ),
	);
}

/**
 * The client's words for extra photos billed later, one and many: %1$d the extra photos, %2$s their
 * price, %3$s the studio's name. The page script reads them too (gallery-page-parts.php).
 *
 * @return array{extraCostOne:string,extraCost:string}
 */
function mankai_portal_gallery_bill_later_words() {
	return array(
		/* translators: 1: number of extra photos (1), 2: their price, 3: the studio's name */
		'extraCostOne' => __( 'No payment taken. %3$s will be in touch about your %1$d extra photo (%2$s).', 'mankai-crm' ),
		/* translators: 1: number of extra photos, 2: their price, 3: the studio's name */
		'extraCost'    => __( 'No payment taken. %3$s will be in touch about your %1$d extra photos (%2$s).', 'mankai-crm' ),
	);
}

/**
 * What the client reads about the extra photos they sent to be billed later, or '' when none were.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string Plain text (escape at output).
 */
function mankai_portal_gallery_bill_later_sentence( $gallery_id ) {
	$owed = mankai_portal_gallery_extras_billed_later( $gallery_id );
	if ( ! $owed ) {
		return '';
	}
	$money  = function_exists( 'mankai_portal_format_money' ) ? wp_strip_all_tags( (string) mankai_portal_format_money( $owed['amount'], $owed['currency'] ) ) : number_format( $owed['amount'], 2 );
	$studio = function_exists( 'mankai_portal_get_studio_name' ) ? mankai_portal_get_studio_name() : get_bloginfo( 'name' );
	/* translators: 1: number of extra photos, 2: their price, 3: the studio's name */
	return sprintf( _n( 'No payment taken. %3$s will be in touch about your %1$d extra photo (%2$s).', 'No payment taken. %3$s will be in touch about your %1$d extra photos (%2$s).', $owed['count'], 'mankai-crm' ), $owed['count'], $money, $studio );
}

/**
 * How many photos a gallery's rows hold: videos never count toward picks, the package or the whole
 * gallery (media-kind.php).
 *
 * @param array<int,array<string,mixed>> $images Gallery images.
 * @return int
 */
function mankai_portal_gallery_photo_count( array $images ) {
	return function_exists( 'mankai_gallery_photo_rows' ) ? count( mankai_gallery_photo_rows( $images ) ) : count( $images );
}

/**
 * Where a photo sits in the gallery's image list, matched by attachment or blob.
 *
 * @param array<int,array<string,mixed>> $images        Gallery images.
 * @param int                            $attachment_id Attachment id (0 when blob-only).
 * @param int                            $blob_id       Blob id (0 when attachment-only).
 * @return int|null
 */
function mankai_portal_gallery_find_image_index( array $images, $attachment_id, $blob_id ) {
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	foreach ( $images as $i => $img ) {
		if ( ( $attachment_id && (int) ( $img['attachment_id'] ?? 0 ) === $attachment_id ) || ( $blob_id && (int) ( $img['blob_id'] ?? 0 ) === $blob_id ) ) {
			return $i;
		}
	}
	return null;
}

/**
 * Whether the gallery is in its picking phase: published and asking the client for picks
 * (proofing, or picks switched on). A delivered gallery is past it whatever its settings say,
 * so no screen offers hearts or "Submit selections" beside downloads and prints. The order is
 * the one mankai_portal_gallery_client_stage() tells the client: choose, editing, ready.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return bool
 */
function mankai_portal_gallery_in_picking_phase( $gallery ) {
	return is_array( $gallery )
		&& 'published' === (string) ( $gallery['gallery_status'] ?? '' )
		&& function_exists( 'mankai_portal_gallery_needs_client_selections' )
		&& mankai_portal_gallery_needs_client_selections( $gallery );
}

/**
 * Why picks can't be made or sent in this gallery right now, or '' when they can: it isn't in its
 * picking phase, it has expired, or it is password-locked for this visitor.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_gallery_closed_for_picks( $gallery ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$password   = trim( (string) ( $gallery['gallery_password'] ?? '' ) );
	if ( ! mankai_portal_gallery_in_picking_phase( $gallery )
		|| mankai_portal_gallery_is_expired( $gallery ) // After the end of its last day, site time (expiry.php).
		|| ( '' !== $password && ! current_user_can( 'manage_options' ) && ( ! function_exists( 'mankai_portal_gallery_is_unlocked' ) || ! mankai_portal_gallery_is_unlocked( $gallery_id, $password ) ) ) ) {
		return __( 'This gallery isn’t open for picks right now.', 'mankai-crm' );
	}
	return '';
}

/**
 * Why the client can't change this photo's heart or note right now; '' when they can.
 *
 * @param array<string,mixed>            $gallery Gallery record.
 * @param array<int,array<string,mixed>> $images  Gallery images.
 * @param int                            $index   The photo, from mankai_portal_gallery_find_image_index().
 * @param bool                           $select  Whether the photo will be picked after this change.
 * @return string
 */
function mankai_portal_gallery_pick_refusal( $gallery, array $images, $index, $select ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$closed     = mankai_portal_gallery_closed_for_picks( $gallery );
	if ( '' !== $closed ) {
		return $closed;
	}
	// A video is watched or downloaded, never picked (media-kind.php): no heart, no note.
	if ( function_exists( 'mankai_gallery_image_is_video' ) && mankai_gallery_image_is_video( $images[ $index ] ?? array() ) ) {
		return __( 'Videos can’t be picked. Heart your favorite photos instead.', 'mankai-crm' );
	}
	if ( get_post_meta( $gallery_id, 'mankai_selections_locked', true ) ) {
		return __( 'Your picks are with your photographer now, so they can’t be changed.', 'mankai-crm' );
	}
	if ( ! $select || ! empty( $images[ $index ]['client_selected'] ) ) {
		// Un-picking, or a note on a photo already picked: no limit applies.
		return '';
	}

	$picked   = count( array_filter( array_column( $images, 'client_selected' ) ) );
	$included = function_exists( 'mankai_portal_resolve_included_images_for_gallery' ) ? (int) mankai_portal_resolve_included_images_for_gallery( $gallery ) : 0;
	$config   = function_exists( 'mankai_portal_get_upsell_config' ) ? mankai_portal_get_upsell_config( (int) ( $gallery['session_id'] ?? 0 ), $gallery_id ) : array();
	// Only a per-photo price sells photos one by one past the package. A whole-gallery price sells them
	// all at once (src/portal/gallery-upsell.php), so without a per-photo price the picks stop here.
	if ( $included > 0 && $picked >= $included && (float) ( $config['per_photo_rate'] ?? 0 ) <= 0 ) {
		if ( function_exists( 'mankai_portal_gallery_whole_offer' ) && mankai_portal_gallery_whole_offer( $config, $included, mankai_portal_gallery_photo_count( $images ) ) ) {
			/* translators: %d: number of photos the client's package includes */
			return sprintf( _n( 'Your package includes %d photo. To get more, choose the whole gallery.', 'Your package includes %d photos. To get more, choose the whole gallery.', $included, 'mankai-crm' ), $included );
		}
		/* translators: %d: number of photos the client can pick */
		return sprintf( _n( 'You can pick %d photo.', 'You can pick up to %d photos.', $included, 'mankai-crm' ), $included );
	}
	if ( $included > 0 && 'hard' === ( $config['extras_cap_mode'] ?? '' ) && function_exists( 'mankai_portal_get_selection_extras_max_count' ) ) {
		$max_extra = (int) mankai_portal_get_selection_extras_max_count( $included );
		if ( $picked + 1 > $included + $max_extra ) {
			return sprintf(
				/* translators: 1: max extra photos allowed, 2: max total selections */
				__( 'You can select at most %1$d extra photos beyond your included amount (%2$d total).', 'mankai-crm' ),
				$max_extra,
				$included + $max_extra
			);
		}
	}
	return '';
}

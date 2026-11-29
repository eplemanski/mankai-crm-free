<?php
/**
 * What the gallery editor (route=galleries&cp_edit_gallery=<id>) prints, as data: the steps of the editor's
 * markup that decide something, so the PHP page and the browser-drawn screen (src/app/resources/gallery-editor.php)
 * read the same answer. Each function here is called by the markup helper that used to hold the step, and by the app
 * resource; none of them echoes.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One photo's tile, as data: its names, the picture addresses PHP signs (the browser builds none), and the address of
 * the large view.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $img        Gallery image row.
 * @param array<string,mixed> $tile       is_cover, bytes, cur_status, width, height (the photo's own size).
 * @return array<string,mixed> att_id, blob_id, filename, selected, show_url, preview (src, srcset, sizes), ar (the aspect ratio the tile is drawn at), bytes, is_cover.
 */
function mankai_portal_gallery_editor_tile_parts( $gallery_id, $img, array $tile ) {
	$att_id   = (int) ( $img['attachment_id'] ?? 0 );
	$blob_id  = (int) ( $img['blob_id'] ?? 0 );
	$filename = ! empty( $img['filename'] ) ? $img['filename'] : sprintf( /* translators: %d: image number */ __( 'Image #%d', 'mankai-crm' ), $blob_id ? $blob_id : $att_id );
	$show_url = ! empty( $img['watermarked_url'] ) ? $img['watermarked_url'] : $img['original_url'];
	$preview  = function_exists( 'mankai_portal_gallery_staff_preview' )
		? mankai_portal_gallery_staff_preview( $att_id, (string) ( ! empty( $img['thumbnail_url'] ) ? $img['thumbnail_url'] : $img['original_url'] ) )
		: array(
			'src'    => (string) ( ! empty( $img['thumbnail_url'] ) ? $img['thumbnail_url'] : $img['original_url'] ),
			'srcset' => '',
			'sizes'  => '(max-width: 960px) 50vw, 25vw',
		);
	$meta     = $att_id ? wp_get_attachment_metadata( $att_id ) : null;
	$iw       = is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0;
	$ih       = is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0;
	$ar       = ( $iw > 0 && $ih > 0 ) ? round( $iw / $ih, 4 ) : 1;
	if ( $blob_id && function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		$staff_ctx    = array(
			'user_id'      => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
			'blob_id'      => $blob_id,
			'is_delivered' => ( 'delivered' === $tile['cur_status'] ),
			'public_token' => '',
			'window'       => true, // The same address for six hours, so the browser keeps the thumbnails (image-proxy.php).
		);
		$signed_thumb = (string) mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'thumb', $staff_ctx );
		$signed_view  = (string) mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'view', $staff_ctx );
		if ( $signed_thumb ) {
			// The thumbnail, and the sizes the browser picks a sharper one from for this tile's shape (preview-sizes.php).
			$preview = mankai_gallery_editor_tile_sources( $gallery_id, $staff_ctx, (int) ( $tile['width'] ?? 0 ), (int) ( $tile['height'] ?? 0 ), (float) $ar );
		}
		if ( $signed_view ) {
			$show_url = $signed_view;
		}
	}
	return array(
		'att_id'   => $att_id,
		'blob_id'  => $blob_id,
		'filename' => (string) $filename,
		'selected' => ! empty( $img['client_selected'] ),
		'show_url' => (string) $show_url,
		'preview'  => $preview,
		'ar'       => $ar,
		'bytes'    => (int) $tile['bytes'],
		'is_cover' => ! empty( $tile['is_cover'] ),
	);
}

/**
 * The tiles' facts for a list of images: which is the cover, each photo's size in bytes and its own width and height,
 * and which rows are videos (a video's tile is the video module's).
 *
 * @param array<int,array<string,mixed>> $images        Its photos (and videos).
 * @param int                            $cover_blob_id Cover blob ID, or 0.
 * @param int                            $cover_id_grid Cover attachment ID, or 0.
 * @param string                         $cur_status    Gallery status.
 * @return array<int,array{img:array<string,mixed>,tile:array<string,mixed>,video:bool}> One entry per image, in order.
 */
function mankai_portal_gallery_editor_tile_rows( array $images, $cover_blob_id, $cover_id_grid, $cur_status ) {
	$blob_ids = array_column( $images, 'blob_id' );
	$videos   = mankai_gallery_blob_video_ids( $blob_ids );
	$facts    = mankai_gallery_blob_zip_facts( $blob_ids );
	$shapes   = function_exists( 'mankai_gallery_blob_dimensions_map' ) ? mankai_gallery_blob_dimensions_map( $blob_ids ) : array(); // Each photo's own size: a tile's picture is chosen by it.
	$rows     = array();
	foreach ( $images as $img ) {
		$att_id   = (int) ( $img['attachment_id'] ?? 0 );
		$blob_id  = (int) ( $img['blob_id'] ?? 0 );
		$is_cover = ( $cover_blob_id && $blob_id && $blob_id === $cover_blob_id ) || ( ! $cover_blob_id && $att_id && $att_id === $cover_id_grid );
		$rows[]   = array(
			'img'   => $img,
			'tile'  => array(
				'is_cover'   => $is_cover,
				'bytes'      => (int) ( $facts[ $blob_id ]['bytes'] ?? 0 ),
				'cur_status' => (string) $cur_status,
				'width'      => (int) ( $shapes[ $blob_id ]['width'] ?? 0 ),
				'height'     => (int) ( $shapes[ $blob_id ]['height'] ?? 0 ),
			),
			'video' => isset( $videos[ $blob_id ] ),
		);
	}
	return $rows;
}

/**
 * The Published switch row: whether it is on, and the words on its pill.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return array{on:bool,delivered:bool,text:string}
 */
function mankai_portal_gallery_editor_publish_parts( array $gallery ) {
	$status = (string) ( $gallery['gallery_status'] ?? 'draft' );
	$is_on  = in_array( $status, array( 'published', 'delivered' ), true );
	$label  = 'delivered' === $status ? __( 'Delivered', 'mankai-crm' ) : __( 'Published', 'mankai-crm' );
	return array(
		'on'        => $is_on,
		'delivered' => 'delivered' === $status,
		'text'      => $is_on ? $label : __( 'Unpublished', 'mankai-crm' ),
	);
}

/**
 * The three module cards of the rail (Gallery, Access, Booking details) with the lines each previews.
 *
 * @param array<string,mixed> $gallery              Gallery record.
 * @param string              $details_preview      Gallery title, or "Untitled gallery".
 * @param string              $cur_mode             Gallery mode.
 * @param string              $linked_session_title Linked session title, or "".
 * @param string              $expiry_label         When it closes, in words.
 * @param bool                $has_gallery_pw       Whether the gallery has a password.
 * @param array<string,mixed> $booking              Booking facts.
 * @return array<int,array{key:string,label:string,lines:array<int,array<string,mixed>>}> Lines carry text, an icon name (doc, mode, mark, cal, clock, lock), a dot flag and a summary flag.
 */
function mankai_portal_gallery_editor_module_cards( array $gallery, $details_preview, $cur_mode, $linked_session_title, $expiry_label, $has_gallery_pw, array $booking ) {
	return array(
		array(
			'key'   => 'settings',
			'label' => __( 'Gallery', 'mankai-crm' ),
			'lines' => array(
				array(
					'text' => $details_preview,
					'icon' => 'doc',
				),
				array(
					'text' => sprintf(
						/* translators: %s: gallery mode */
						__( 'Mode: %s', 'mankai-crm' ),
						'soft_proof' === $cur_mode ? __( 'Proofing first', 'mankai-crm' ) : __( 'Finished photos only', 'mankai-crm' )
					),
					'icon' => 'mode',
				),
				array(
					'text' => mankai_gallery_wm_status_label( $gallery ), // On, Off, or why On isn't true (watermark-serve.php).
					'icon' => 'mark',
				),
			),
		),
		array(
			'key'   => 'access',
			'label' => __( 'Access', 'mankai-crm' ),
			'lines' => array(
				array(
					'text' => $linked_session_title ? $linked_session_title : __( 'No session', 'mankai-crm' ),
					'icon' => 'cal',
				),
				array(
					'text'    => $expiry_label,
					'icon'    => 'clock',
					'summary' => true, // assets/js/gallery-expiry.js rewrites it after a pill.
				),
				array(
					'text' => $has_gallery_pw ? __( 'Password on', 'mankai-crm' ) : __( 'No password', 'mankai-crm' ),
					'icon' => 'lock',
				),
			),
		),
		array(
			'key'   => 'booking',
			'label' => __( 'Booking details', 'mankai-crm' ),
			'lines' => mankai_portal_gallery_editor_booking_card_lines( $booking ),
		),
	);
}

/**
 * The linked-session picker's options: the 200 newest sessions, less those linked to another gallery.
 *
 * @param int $gallery_id        Gallery post ID.
 * @param int $linked_session_id Linked session ID, or 0.
 * @return array<int,array{id:int,label:string}>
 */
function mankai_portal_gallery_editor_session_options( $gallery_id, $linked_session_id ) {
	unset( $linked_session_id );
	$all_sessions_q = new WP_Query(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'any',
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the linked-session picker lists the 200 newest sessions.
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$options        = array();
	foreach ( ( $all_sessions_q->posts ?? array() ) as $sid ) {
		$existing_gal = absint( get_post_meta( $sid, 'mankai_gallery_id', true ) );
		if ( $existing_gal && $existing_gal !== $gallery_id ) {
			continue;
		}
		$s_title = mankai_gallery_nonempty_or( get_the_title( $sid ), sprintf( /* translators: %d: session ID */ __( 'Session #%d', 'mankai-crm' ), $sid ) );
		$s_date  = get_post_meta( $sid, 'mankai_session_date', true );
		if ( $s_date ) {
			$s_title .= ' (' . mankai_portal_client_date_wall( 'long', (int) strtotime( (string) $s_date ) ) . ')';
		}
		$options[] = array(
			'id'    => (int) $sid,
			'label' => (string) $s_title,
		);
	}
	return $options;
}

/**
 * The extra photo rate field: its value, the placeholder that applies when it is empty, and the help under it.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return array{value:string,placeholder:string,help:string}
 */
function mankai_portal_gallery_editor_rate_parts( array $gallery ) {
	$gal_extra_rate = isset( $gallery['additional_photo_rate'] ) ? (float) $gallery['additional_photo_rate'] : 0;
	// The placeholder is what applies when this field is empty: the session type's own rate when its
	// type overrides gallery pricing, otherwise the studio default (gallery id 0 leaves out this field).
	$default_pricing = function_exists( 'mankai_portal_get_upsell_config' ) ? mankai_portal_get_upsell_config( (int) ( $gallery['session_id'] ?? 0 ), 0 ) : array();
	$default_rate    = (float) ( $default_pricing['per_photo_rate'] ?? 0 );
	$rate_help       = 'session_type' === ( $default_pricing['source'] ?? '' )
		? __( 'Per-photo price when a client selects more than their included amount. Leave empty to use this session type\'s rate.', 'mankai-crm' )
		: __( 'Per-photo price when a client selects more than their included amount. Leave empty to use the global default from portal settings.', 'mankai-crm' );
	return array(
		'value'       => $gal_extra_rate > 0 ? (string) $gal_extra_rate : '',
		'placeholder' => number_format( $default_rate, 2, '.', '' ),
		'help'        => $rate_help,
	);
}

/**
 * The editor bar's facts: the heading, where Preview goes (and its tip), and whether Deliver shows.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $gallery    Gallery record.
 * @param string              $title      Gallery title, or "Gallery #ID".
 * @return array{heading:string,preview_url:string,preview_tip:string,can_deliver:bool}
 */
function mankai_portal_gallery_editor_bar_parts( $gallery_id, array $gallery, $title ) {
	$status      = (string) ( $gallery['gallery_status'] ?? 'draft' );
	$can_deliver = ( 'published' === $status )
		&& ! ( function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' )
			&& mankai_portal_gallery_requires_selection_submit_before_deliver( $gallery ) );
	$heading     = trim( (string) $title );
	if ( '' === $heading ) {
		$heading = sprintf( /* translators: %d: gallery ID */ __( 'Gallery #%d', 'mankai-crm' ), $gallery_id );
	}
	return array(
		'heading'     => $heading,
		'preview_url' => function_exists( 'mankai_portal_gallery_get_preview_url' ) ? (string) mankai_portal_gallery_get_preview_url( $gallery_id ) : '',
		'preview_tip' => __( 'Open the client gallery (view-only, requires login)', 'mankai-crm' ),
		'can_deliver' => $can_deliver,
	);
}

/**
 * What the status row above the photos holds: what the gallery holds ("24 photos and 2 videos · 5.3 GB") and where
 * the gallery is and what to do next, once for the switch as it is and once for the other side of it (the page's CSS
 * shows the one that matches the Published switch).
 *
 * @param array<string,mixed>            $gallery Gallery record.
 * @param array<int,array<string,mixed>> $images  Its photos (and videos, with the video module).
 * @return array{count:string,stages:string[]} The count text, and two stage lines (escaped markup).
 */
function mankai_portal_gallery_editor_lead_parts( array $gallery, array $images ) {
	$is_on = in_array( (string) ( $gallery['gallery_status'] ?? 'draft' ), array( 'published', 'delivered' ), true );
	$flip  = $gallery;

	$flip['gallery_status'] = $is_on ? 'draft' : 'published';

	$stages = array();
	foreach ( array( $gallery, $flip ) as $side ) {
		$published = in_array( (string) $side['gallery_status'], array( 'published', 'delivered' ), true );
		$stages[]  = mankai_portal_gallery_staff_stage_line( mankai_portal_gallery_staff_stage( $side, $images ), 'next', 'cp-g-canvas-stage', array( 'data-published' => $published ? '1' : '0' ) );
	}
	return array(
		'count'  => mankai_portal_gallery_editor_count_text( $images ),
		'stages' => $stages,
	);
}

/**
 * The Add photos button's words and the file types its picker offers.
 *
 * @return array{label:string,accept:string}
 */
function mankai_portal_gallery_editor_upload_parts() {
	$types  = mankai_gallery_ingest_allowed_types();
	$videos = in_array( 'video', array_column( $types, 'kind' ), true );
	$accept = array_unique( array_merge( array_column( $types, 'mime' ), array_map( static fn( $ext ) => '.' . $ext, array_keys( $types ) ) ) );
	return array(
		'label'  => $videos ? __( 'Add photos or videos', 'mankai-crm' ) : __( 'Add photos', 'mankai-crm' ),
		'accept' => implode( ',', $accept ),
	);
}

/**
 * The Booking details pane's computed lines: the session's heading (its type added when the title does not say it),
 * when it is, what the Payment row shows, the Questionnaire row's second line and the included-photos fact.
 *
 * @param array<string,mixed> $booking Booking facts (mankai_portal_gallery_editor_booking_facts()).
 * @return array{title:string,when:string,pay_amount:string,q_sub:string,included_fact:string}
 */
function mankai_portal_gallery_editor_booking_parts( array $booking ) {
	$title = (string) ( $booking['session_title'] ?? '' );
	$type  = (string) ( $booking['session_type'] ?? '' );
	if ( '' !== $type && ! preg_match( '/\b' . preg_quote( $type, '/' ) . '\b/i', $title ) ) {
		$title = $title ? $title . ' (' . $type . ')' : $type;
	}
	$when = (string) ( $booking['time'] ?? '' );
	if ( '' === $when ) {
		$when = (string) ( $booking['duration'] ?? '' );
	}
	$pay_amount = '';
	if ( ! empty( $booking['paid_label'] ) && __( 'Paid', 'mankai-crm' ) === (string) $booking['paid_label'] ) {
		$pay_amount = (string) ( $booking['paid_fmt'] ?? '' );
	} elseif ( ! empty( $booking['remaining_fmt'] ) ) {
		$pay_amount = (string) $booking['remaining_fmt'];
	} elseif ( ! empty( $booking['total_fmt'] ) ) {
		$pay_amount = (string) $booking['total_fmt'];
	}
	$q_sub = (string) ( $booking['q_title'] ?? '' );
	if ( '' === $q_sub || 0 === strcasecmp( $q_sub, (string) __( 'Questionnaire', 'mankai-crm' ) ) ) {
		$q_sub = ! empty( $booking['q_done'] )
			? __( 'Client responses', 'mankai-crm' )
			: __( 'Waiting for the client', 'mankai-crm' );
	}
	$included_fact = '';
	if ( '' !== (string) ( $booking['included_label'] ?? '' ) ) {
		$included_fact = (int) ( $booking['included_images'] ?? 0 ) > 0
			? sprintf(
				/* translators: %s: included image count, e.g. "20 images" */
				__( '%s included', 'mankai-crm' ),
				(string) $booking['included_label']
			)
			: __( 'Unlimited images included', 'mankai-crm' );
	}
	return array(
		'title'         => $title,
		'when'          => $when,
		'pay_amount'    => $pay_amount,
		'q_sub'         => $q_sub,
		'included_fact' => $included_fact,
	);
}

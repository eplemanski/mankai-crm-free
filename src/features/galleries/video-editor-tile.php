<?php
/**
 * A video's tile in the staff gallery editor: its poster, play badge and length, Watch (the editor lightbox) and
 * Remove (like any item). Free on purpose (2026-11-12): videos a studio already put in a gallery stay listed with or
 * without the Pro plugin. The Pro video module draws its own tile instead (action mankai_gallery_editor_video_tile),
 * with the poster tools.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A signed stream URL for staff watching a video in the editor.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob ID.
 * @return string
 */
function mankai_gallery_video_staff_stream_url( $gallery_id, $blob_id ) {
	return (string) mankai_portal_gallery_client_image_url(
		$gallery_id,
		0,
		'stream',
		array(
			'user_id'      => (int) get_current_user_id(),
			'blob_id'      => absint( $blob_id ),
			'is_delivered' => false,
			'public_token' => '',
		)
	);
}

/**
 * A video's tile in the editor grid, without the Pro module's poster tools.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $img        Gallery row.
 * @param array<string,mixed> $tile       is_cover, bytes, cur_status.
 * @return string
 */
function mankai_gallery_video_editor_tile_html( $gallery_id, array $img, array $tile ) {
	$blob  = absint( $img['blob_id'] ?? 0 );
	$facts = mankai_gallery_video_facts( $gallery_id, $blob );
	$urls  = mankai_gallery_ingest_staff_urls( $gallery_id, $blob );
	/* translators: %d: video number */
	$name    = '' !== (string) ( $img['filename'] ?? '' ) ? (string) $img['filename'] : sprintf( __( 'Video #%d', 'mankai-crm' ), $blob );
	$time    = mankai_gallery_video_time_text( $facts['duration_ms'] );
	$note    = mankai_gallery_video_codec_note( $facts['codec'] );
	$classes = 'cp-g-thumb cp-g-thumb--video' . ( empty( $tile['is_cover'] ) ? '' : ' is-cover' );

	$out  = '<li class="' . esc_attr( $classes ) . '" data-kind="video" data-att-id="0" data-blob-id="' . esc_attr( (string) $blob ) . '" data-gallery-id="' . esc_attr( (string) absint( $gallery_id ) ) . '" data-bytes="' . esc_attr( (string) (int) ( $tile['bytes'] ?? 0 ) ) . '" data-stream="' . esc_url( mankai_gallery_video_staff_stream_url( $gallery_id, $blob ) ) . '" data-view="' . esc_url( $urls['view_url'] ) . '" title="' . esc_attr( $name ) . '" style="--ar:' . esc_attr( (string) mankai_gallery_video_ratio( $facts['width'], $facts['height'] ) ) . '">';
	$out .= '<span class="cp-g-thumb__cover-badge">' . esc_html__( 'Cover', 'mankai-crm' ) . '</span>';
	$out .= '<div class="cp-g-thumb__media">';
	$out .= '<img src="' . esc_url( $urls['preview_url'] ) . '" loading="lazy" decoding="async" alt="' . esc_attr( $name ) . '" />';
	$out .= '<span class="cp-g-thumb__play" aria-hidden="true">' . mankai_gallery_video_play_icon() . '</span>';
	$out .= '<span class="cp-g-thumb__time"' . ( '' === $time ? ' hidden' : '' ) . '>' . esc_html( $time ) . '</span>';
	$out .= '<div class="cp-g-thumb__overlay"><div class="cp-g-thumb__tools" role="group" aria-label="' . esc_attr__( 'Video actions', 'mankai-crm' ) . '">';
	$out .= '<button type="button" class="cp-g-thumb__tool" data-cp-g-view title="' . esc_attr__( 'Watch video', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Watch video', 'mankai-crm' ) . '"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"/></svg></button>';
	$out .= '<button type="button" class="cp-g-thumb__tool cp-g-thumb__tool--danger" data-cp-g-remove-tile title="' . esc_attr__( 'Remove video', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Remove video', 'mankai-crm' ) . '"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg></button>';
	$out .= '</div></div>';
	$out .= '</div>';
	if ( '' !== $note ) {
		$out .= '<p class="cp-g-thumb__note">' . esc_html( $note ) . '</p>';
	}
	return $out . '</li>';
}

/**
 * Echo a video's tile in the editor grid: the Pro module's when it is running (action
 * mankai_gallery_editor_video_tile), otherwise this one.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $img        Gallery row.
 * @param array<string,mixed> $tile       is_cover, bytes, cur_status.
 * @return void
 */
function mankai_gallery_video_echo_editor_tile( $gallery_id, array $img, array $tile ) {
	if ( has_action( 'mankai_gallery_editor_video_tile' ) ) {
		/**
		 * Draws a video's tile in the editor grid instead of the plain one.
		 *
		 * @param int                 $gallery_id Gallery post ID.
		 * @param array<string,mixed> $img        Gallery row.
		 * @param array<string,mixed> $tile       is_cover, bytes, cur_status.
		 */
		do_action( 'mankai_gallery_editor_video_tile', (int) $gallery_id, $img, $tile );
		return;
	}
	echo mankai_gallery_video_editor_tile_html( (int) $gallery_id, $img, $tile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

<?php
/**
 * A gallery's videos on the client pages: the grid tile (poster, play badge, length, its download once
 * delivered), what the viewer needs to play one, and the player (assets/js/portal-gallery-video.js,
 * assets/css/portal-gallery-video.css). Free on purpose (2026-11-12): a video a studio already delivered stays
 * visible and playable for its client with or without an add-on.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Length, codec and picture size of a video blob, remembered for the rest of the request (the grid,
 * the viewer data and the cards all ask).
 *
 * @param int $blob_id Blob ID.
 * @return array{width:int,height:int,duration_ms:int,codec:string}
 */
function mankai_gallery_video_blob_facts( $blob_id ) {
	static $known = array();
	$blob_id      = absint( $blob_id );
	if ( ! isset( $known[ $blob_id ] ) ) {
		$row               = function_exists( 'mankai_gallery_blob_dimensions_map' ) ? ( mankai_gallery_blob_dimensions_map( array( $blob_id ) )[ $blob_id ] ?? array() ) : array();
		$known[ $blob_id ] = array(
			'width'       => (int) ( $row['width'] ?? 0 ),
			'height'      => (int) ( $row['height'] ?? 0 ),
			'duration_ms' => (int) ( $row['duration_ms'] ?? 0 ),
			'codec'       => (string) ( $row['codec'] ?? '' ),
		);
	}
	return $known[ $blob_id ];
}

/**
 * Filter mankai_gallery_client_image_row: a video's stream URL, signed for the same viewer as its
 * previews (the client, a share link, or staff previewing). None until the gallery is delivered:
 * the stream is the original file, so before delivery a video shows its poster only, the way a
 * photo shows its preview only (free code refuses the file too, image-proxy.php). None once the
 * gallery is past its date either: view-only keeps the poster and never serves an original.
 *
 * @param array<string,mixed> $row        Prepared client row.
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $ctx        Signing context (user, share token, blob, delivered).
 * @return array<string,mixed>
 */
function mankai_gallery_video_client_row( $row, $gallery_id, $ctx ) {
	if ( ! is_array( $row ) || ! mankai_gallery_image_is_video( $row ) ) {
		return $row;
	}
	$row['video_locked']      = mankai_gallery_video_locked( $gallery_id ) ? 1 : 0;
	$row['client_stream_url'] = ( $row['video_locked'] || mankai_gallery_video_closed( $gallery_id ) ) ? '' : (string) mankai_portal_gallery_client_image_url( $gallery_id, 0, 'stream', is_array( $ctx ) ? $ctx : array() );
	return $row;
}

/**
 * Whether a gallery's videos can't be played yet: it isn't delivered. Remembered for the request.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_video_locked( $gallery_id ) {
	static $known = array();
	$gallery_id   = absint( $gallery_id );
	if ( ! isset( $known[ $gallery_id ] ) ) {
		$known[ $gallery_id ] = 'delivered' !== (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
	}
	return $known[ $gallery_id ];
}

/**
 * Whether a gallery's videos are closed to the current visitor: past its date (view-only or
 * closed; staff are never locked out). Remembered for the request.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_video_closed( $gallery_id ) {
	static $known = array();
	$gallery_id   = absint( $gallery_id );
	if ( ! isset( $known[ $gallery_id ] ) ) {
		$gallery              = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : null;
		$known[ $gallery_id ] = is_array( $gallery ) && function_exists( 'mankai_portal_gallery_viewer_expiry_state' ) && '' !== mankai_portal_gallery_viewer_expiry_state( $gallery );
	}
	return $known[ $gallery_id ];
}

/**
 * Filter mankai_portal_gallery_page_images: what the viewer needs to play a video.
 *
 * @param array<int,array<string,mixed>> $out      Viewer items, in grid order.
 * @param array<int,array<string,mixed>> $images   The prepared rows they came from.
 * @param bool                           $download Whether downloads are offered.
 * @return array<int,array<string,mixed>>
 */
function mankai_gallery_video_page_images( $out, $images, $download ) {
	unset( $download ); // A video's download is its row's, set by free code (delivered, downloads on).
	foreach ( (array) $out as $i => $item ) {
		if ( 'video' !== ( $item['kind'] ?? '' ) ) {
			continue;
		}
		$facts               = mankai_gallery_video_blob_facts( (int) ( $item['blob'] ?? 0 ) );
		$out[ $i ]['stream'] = (string) ( $images[ $i ]['client_stream_url'] ?? '' );
		$out[ $i ]['locked'] = ! empty( $images[ $i ]['video_locked'] );
		$out[ $i ]['time']   = mankai_gallery_video_time_text( $facts['duration_ms'] );
		$out[ $i ]['codec']  = $facts['codec'];
		$out[ $i ]['picked'] = false;
		$out[ $i ]['note']   = '';
	}
	return $out;
}

/**
 * The play badge, as inline SVG (fixed markup).
 *
 * @return string
 */
function mankai_gallery_video_play_icon() {
	return '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.92-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14z" fill="currentColor"/></svg>';
}

/**
 * Filter mankai_gallery_tile_markup: a video's tile in the client grid. It opens the viewer like a
 * photo's (data-open); no heart, no prints, the download on hover once delivered.
 *
 * @param string              $html  Markup so far ('').
 * @param int                 $index Tile index (the viewer's item index).
 * @param array<string,mixed> $img   Prepared row with _w/_h.
 * @param array<string,mixed> $ctx   Grid context (allow_downloads, ...).
 * @return string
 */
function mankai_gallery_video_tile( $html, $index, $img, $ctx ) {
	unset( $html );
	mankai_gallery_video_enqueue_client_style();
	$facts = mankai_gallery_video_blob_facts( (int) ( $img['blob_id'] ?? 0 ) );
	$urls  = mankai_portal_gallery_client_display_urls( (array) $img );
	$name  = (string) ( $img['filename'] ?? '' );
	$time  = mankai_gallery_video_time_text( $facts['duration_ms'] );
	$idx   = esc_attr( (string) (int) $index );
	/* translators: %s: the video's length, e.g. "1 minute 5 seconds" */
	$label = '' !== $time ? sprintf( __( 'Play video, %s', 'mankai-crm' ), mankai_gallery_video_time_words( $facts['duration_ms'] ) ) : __( 'Play video', 'mankai-crm' );
	$ratio = mankai_gallery_video_ratio( $facts['width'], $facts['height'] );

	$out  = '<div class="cp-ug-item cp-ug-item--video" data-index="' . $idx . '" data-selected="0" data-kind="video" style="--ar:' . esc_attr( (string) $ratio ) . '">';
	$out .= '<div class="cp-ug-img-wrap" data-open="' . $idx . '" role="button" tabindex="0" aria-label="' . esc_attr( $label ) . '">';
	// The poster at the size the tile is drawn, asked for in its turn, as a photo's tile is (galleries/preview-sizes.php).
	$thumb = (string) ( $urls['thumb'] ?? '' );
	$pic   = function_exists( 'mankai_gallery_tile_img_paced' ) ? mankai_gallery_tile_img_paced( $thumb, $urls + array( 'fit' => (string) ( $img['client_fit_url'] ?? '' ) ), (int) $facts['width'], (int) $facts['height'], 'client' ) : ' src="' . esc_url( $thumb ) . '"';
	$out  .= '<img' . $pic . ' alt="' . esc_attr( $name ) . '" class="cp-ug-img is-loaded loaded" decoding="async" />';
	$out  .= '<span class="cp-ug-video__play" aria-hidden="true">' . mankai_gallery_video_play_icon() . '</span>';
	if ( '' !== $time ) {
		$out .= '<span class="cp-ug-video__time" aria-hidden="true">' . esc_html( $time ) . '</span>';
	}
	$dl = (string) ( $img['client_download_url'] ?? '' );
	if ( ! empty( $ctx['allow_downloads'] ) && '' !== $dl ) {
		$out .= '<div class="cp-ug-hover"><div class="cp-ug-hover__actions">';
		$out .= '<a class="cp-ug-hover__btn cp-ug-hover__dl" href="' . esc_url( $dl ) . '" download="' . esc_attr( $name ) . '" title="' . esc_attr__( 'Download video', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Download video', 'mankai-crm' ) . '">' . mankai_portal_gallery_icon( 'download' ) . '</a>';
		$out .= '</div></div>';
	}
	return $out . '</div></div>';
}

/**
 * The client video styles (client-video.css), queued while the page draws (client routes draw
 * before wp_head).
 *
 * @return void
 */
function mankai_gallery_video_enqueue_client_style() {
	if ( wp_style_is( 'mankai-portal-gallery-video', 'enqueued' ) ) {
		return;
	}
	list( $url, $ver ) = mankai_gallery_video_asset( 'assets/css/portal-gallery-video.css' );
	if ( '' !== $url ) {
		wp_enqueue_style( 'mankai-portal-gallery-video', $url, array(), $ver );
	}
}

/**
 * Action mankai_portal_gallery_scripts_enqueued: the gallery viewer's player (client-video.js), when
 * the gallery has a video.
 *
 * @param array<string,mixed> $config The page's window.mankaiPortalGallery data.
 * @return void
 */
function mankai_gallery_video_enqueue_client( $config ) {
	$videos            = array_filter( (array) ( $config['images'] ?? array() ), static fn( $item ) => 'video' === ( $item['kind'] ?? '' ) );
	list( $url, $ver ) = mankai_gallery_video_asset( 'assets/js/portal-gallery-video.js' );
	if ( ! $videos || '' === $url ) {
		return;
	}
	mankai_gallery_video_enqueue_client_style();
	wp_enqueue_script( 'mankai-portal-gallery-video', $url, array( 'mankai-portal-gallery' ), $ver, true );
	$data = array(
		'i18n' => array(
			'cantPlay'   => __( 'This video won’t play here', 'mankai-crm' ),
			'cantPlayDl' => __( 'Your browser can’t play this file. Download it to watch it on this device.', 'mankai-crm' ),
			'cantPlayNo' => __( 'Your browser can’t play this file. Try Safari or another device.', 'mankai-crm' ),
			'download'   => __( 'Download video', 'mankai-crm' ),
			'play'       => __( 'Play video', 'mankai-crm' ),
			'closed'     => __( 'This video closed with the gallery', 'mankai-crm' ),
			// Before delivery: the poster only. The second line is what the photos say while they wait (gallery-page-parts.php).
			'locked'     => __( 'This video isn’t ready to watch yet', 'mankai-crm' ),
			'lockedText' => __( 'We’ll email you when your gallery is ready to download.', 'mankai-crm' ),
		),
	);
	wp_add_inline_script( 'mankai-portal-gallery-video', 'window.mankaiGalleryVideo = ' . wp_json_encode( $data ) . ';', 'before' );
}

/**
 * Address and cache-busting version of one of the plugin's files.
 *
 * @param string $rel Path from the plugin folder.
 * @return array{0:string,1:string} URL, version.
 */
function mankai_gallery_video_asset( $rel ) {
	$rel  = ltrim( (string) $rel, '/' );
	$path = defined( 'MANKAI_PORTAL_DIR' ) ? trailingslashit( (string) MANKAI_PORTAL_DIR ) . $rel : '';
	$ver  = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0.0';
	$ver .= ( '' !== $path && is_readable( $path ) ) ? '.' . (string) filemtime( $path ) : '';
	$url  = defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( (string) MANKAI_PORTAL_URL ) . $rel : '';
	return array( $url, $ver );
}

add_filter( 'mankai_gallery_client_image_row', 'mankai_gallery_video_client_row', 10, 3 );
add_filter( 'mankai_portal_gallery_page_images', 'mankai_gallery_video_page_images', 10, 3 );
add_filter( 'mankai_gallery_tile_markup', 'mankai_gallery_video_tile', 10, 4 );
add_action( 'mankai_portal_gallery_scripts_enqueued', 'mankai_gallery_video_enqueue_client' );

<?php
/**
 * Watermarks at serve time: who is answered with a stamped preview, and the stamped copy itself.
 *
 * A gallery photo's previews are kept clean in private storage: thumb.jpg (320 px), preview.jpg
 * (1600 px) and the widths in between that tiles ask for (fit-<width>.jpg, preview-sizes.php).
 * While a gallery's watermark is on, everyone but staff is answered with a stamped copy
 * instead. The copy is made the first time it is asked for and kept beside the clean file under a
 * name that changes with the mark (its image, position, size, opacity and tiling), so switching
 * the watermark off or on, or changing its design, shows on the next request with nothing to
 * rebuild. When the stamp can't be made (the mark's file is gone, or this server can't read it),
 * the request gets nothing: a clean preview is never the fallback. With no mark image chosen at
 * all there is nothing to stamp, so the switch does nothing and the gallery editor says so.
 *
 * Staff are answered with the clean preview, except on client pages (the "cv" hint the image
 * proxy reads), where they see what the client sees.
 *
 * Previews stored before this (view.jpg) may or may not have a mark baked in. They only stand in
 * when a clean one can't be made from the original; preview-rebuild.php replaces them in the
 * background.
 *
 * Loaded from domain.php. The image proxy (image-proxy.php) asks; the drivers that draw the mark
 * are in domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Part of every stamped copy's name. Raise it when the way a stamp is drawn changes, and every
 * copy is made again on its next request.
 */
const MANKAI_GALLERY_WM_STAMP_VERSION = '1';

/**
 * Where the answer to "can this server read the mark image?" is remembered, with the file it was
 * worked out for.
 */
const MANKAI_GALLERY_WM_CHECK_OPTION = 'mankai_gallery_wm_mark_check';

/**
 * The studio's mark as it stands: none chosen, usable, its file gone, or not readable here.
 *
 * @return array{state:string,fault:string,attachment_id:int,path:string,settings:array<string,mixed>}
 *         state is none|ok|missing|unreadable; fault is ''|missing|no_library|unreadable.
 */
function mankai_gallery_wm_mark() {
	$settings = function_exists( 'mankai_portal_get_watermark_settings' ) ? (array) mankai_portal_get_watermark_settings() : array();
	$mark     = array(
		'state'         => 'none',
		'fault'         => '',
		'attachment_id' => absint( $settings['attachment_id'] ?? 0 ),
		'path'          => '',
		'settings'      => $settings,
	);
	if ( ! $mark['attachment_id'] ) {
		return $mark;
	}
	$fault = mankai_gallery_wm_attachment_fault( $mark['attachment_id'] );
	if ( '' === $fault ) {
		$mark['state'] = 'ok';
		$mark['path']  = wp_normalize_path( (string) get_attached_file( $mark['attachment_id'] ) );
		return $mark;
	}
	$mark['state'] = 'missing' === $fault ? 'missing' : 'unreadable';
	$mark['fault'] = $fault;
	return $mark;
}

/**
 * Why a media-library image can't be the mark, or '' when it can: its file is gone, this server
 * has no image library, or the library can't read the file.
 *
 * @param int $attachment_id Attachment ID.
 * @return string ''|missing|no_library|unreadable
 */
function mankai_gallery_wm_attachment_fault( $attachment_id ) {
	$path = function_exists( 'get_attached_file' ) ? (string) get_attached_file( absint( $attachment_id ) ) : '';
	if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
		return 'missing';
	}
	return mankai_gallery_wm_file_fault( $path );
}

/**
 * Whether this server can read an image file as a mark, remembered until the file changes (the
 * image proxy asks on every photo request, and opening the file each time would be wasteful).
 *
 * @param string $path Absolute path of an existing file.
 * @return string ''|no_library|unreadable
 */
function mankai_gallery_wm_file_fault( $path ) {
	$path   = wp_normalize_path( (string) $path );
	$driver = function_exists( 'mankai_portal_watermark_get_driver' ) ? mankai_portal_watermark_get_driver() : 'none';
	$key    = md5( $driver . '|' . $path . '|' . (int) filesize( $path ) . '|' . (int) filemtime( $path ) );
	$known  = get_option( MANKAI_GALLERY_WM_CHECK_OPTION, array() );
	if ( is_array( $known ) && ( $known['key'] ?? '' ) === $key ) {
		return (string) ( $known['fault'] ?? '' );
	}
	$fault = mankai_gallery_wm_read_fault( $path, $driver );
	update_option(
		MANKAI_GALLERY_WM_CHECK_OPTION,
		array(
			'key'   => $key,
			'fault' => $fault,
		),
		true // With the options every request loads anyway: the image proxy reads it for each photo.
	);
	return $fault;
}

/**
 * Open the file the way a stamp would, and say what went wrong.
 *
 * @param string $path   Absolute path.
 * @param string $driver gd|imagick|none.
 * @return string ''|no_library|unreadable
 */
function mankai_gallery_wm_read_fault( $path, $driver ) {
	if ( 'imagick' === $driver ) {
		try {
			$probe = new Imagick();
			$read  = $probe->pingImage( $path );
			$probe->clear();
			return $read ? '' : 'unreadable';
		} catch ( Throwable $e ) {
			return 'unreadable';
		}
	}
	if ( 'gd' !== $driver ) {
		return 'no_library';
	}
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'image' );
	}
	$image = mankai_gallery_wm_gd_open( $path );
	if ( ! $image ) {
		return 'unreadable';
	}
	imagedestroy( $image );
	return '';
}

/**
 * Open a mark image with GD whatever its format (PNG, JPEG, WebP, GIF, BMP, AVIF), as a
 * true-colour image that keeps its transparency. The GD driver used to open PNGs only, so any
 * other mark was silently never applied.
 *
 * @param string $path Absolute path.
 * @return resource|GdImage|false
 */
function mankai_gallery_wm_gd_open( $path ) {
	$info = @getimagesize( (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false for a file that isn't an image, which is the answer.
	$type = is_array( $info ) ? (int) $info[2] : 0;
	$open = array(
		IMAGETYPE_PNG  => 'imagecreatefrompng',
		IMAGETYPE_JPEG => 'imagecreatefromjpeg',
		IMAGETYPE_GIF  => 'imagecreatefromgif',
		IMAGETYPE_WEBP => 'imagecreatefromwebp',
		IMAGETYPE_BMP  => 'imagecreatefrombmp',
	);
	if ( defined( 'IMAGETYPE_AVIF' ) ) {
		$open[ IMAGETYPE_AVIF ] = 'imagecreatefromavif';
	}
	$reader = $open[ $type ] ?? '';
	if ( '' === $reader || ! function_exists( $reader ) ) {
		return false;
	}
	$image = @call_user_func( $reader, (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a damaged file answers false.
	if ( ! $image ) {
		return false;
	}
	if ( ! imageistruecolor( $image ) ) {
		imagepalettetotruecolor( $image );
	}
	imagealphablending( $image, false );
	imagesavealpha( $image, true );
	return $image;
}

/**
 * A mark's fault in words, for the gallery editor and the watermark setting.
 *
 * @param string $fault missing|no_library|unreadable.
 * @return string
 */
function mankai_gallery_wm_fault_text( $fault ) {
	if ( 'missing' === $fault ) {
		return __( 'its file is no longer on this site', 'mankai-crm' );
	}
	if ( 'no_library' === $fault ) {
		return __( 'this server has no image library to draw it with', 'mankai-crm' );
	}
	return __( 'this server can’t read that file as an image', 'mankai-crm' );
}

/**
 * Whether a preview must carry the mark for this request: the gallery's watermark is on, the
 * studio has chosen a mark, and the viewer isn't staff looking as staff.
 *
 * @param array<string,mixed>|null $gallery   Gallery record.
 * @param bool                     $as_client Staff asking for what the client sees.
 * @return bool
 */
function mankai_gallery_wm_applies( $gallery, $as_client = false ) {
	if ( ! is_array( $gallery ) || empty( $gallery['watermark_enabled'] ) ) {
		return false;
	}
	if ( 'none' === mankai_gallery_wm_mark()['state'] ) {
		return false;
	}
	return $as_client || ! current_user_can( 'manage_options' );
}

/**
 * A photo's clean preview for a size: thumb.jpg, or preview.jpg (1600 px). A missing one is made
 * from the original first. When it can't be made, the other size or a preview stored before
 * serve-time watermarks (view.jpg) stands in; '' when there is none.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param int    $blob_id    Blob ID.
 * @param string $variant    thumb|view.
 * @return string Absolute path.
 */
function mankai_gallery_clean_preview_path( $gallery_id, $blob_id, $variant ) {
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return '';
	}
	$wanted = $dir . '/' . ( 'thumb' === $variant ? 'thumb.jpg' : 'preview.jpg' );
	if ( ! is_file( $wanted ) && function_exists( 'mankai_gallery_ensure_blob_derivatives' ) ) {
		mankai_gallery_ensure_blob_derivatives( $gallery_id, $blob_id );
		clearstatcache( true, $wanted );
	}
	$stand_ins = 'thumb' === $variant ? array( 'preview.jpg', 'view.jpg' ) : array( 'view.jpg' );
	foreach ( array_merge( array( basename( $wanted ) ), $stand_ins ) as $name ) {
		$path = wp_normalize_path( $dir . '/' . $name );
		if ( is_file( $path ) && is_readable( $path ) && mankai_gallery_path_is_safe( $path ) ) {
			return $path;
		}
	}
	return '';
}

/**
 * What a preview request is answered with: the file as it is for the entitled, its stamped copy
 * for everyone else, '' when the stamp is needed and can't be made.
 *
 * Only a photo's own clean previews are stamped: thumb.jpg, preview.jpg (or an older view.jpg)
 * and the fit previews scaled from it (fit-<width>.jpg, preview-sizes.php). The video module's
 * stand-in poster lives outside the photo's folder and goes out as it is; anything else in the
 * folder (the original, say) is never handed out as a "stamped preview".
 *
 * @param string                   $path       File chosen so far ('' for none).
 * @param string                   $variant    thumb|fit|view.
 * @param int                      $gallery_id Gallery post ID.
 * @param int                      $blob_id    Blob ID.
 * @param array<string,mixed>|null $gallery    Gallery record (read when not given).
 * @param bool                     $as_client  Staff asking for what the client sees.
 * @return string Absolute path.
 */
function mankai_gallery_wm_preview_for_viewer( $path, $variant, $gallery_id, $blob_id, $gallery = null, $as_client = false ) {
	$path = wp_normalize_path( (string) $path );
	if ( '' === $path ) {
		return '';
	}
	if ( ! is_array( $gallery ) && function_exists( 'mankai_portal_get_gallery' ) ) {
		$gallery = mankai_portal_get_gallery( $gallery_id );
	}
	if ( ! mankai_gallery_wm_applies( $gallery, $as_client ) ) {
		return $path;
	}
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir || wp_normalize_path( dirname( $path ) ) !== $dir ) {
		return $path;
	}
	$fit = function_exists( 'mankai_gallery_fit_file_width' ) ? mankai_gallery_fit_file_width( basename( $path ) ) : 0;
	if ( $fit ) {
		return mankai_gallery_wm_stamped_copy( $path, 'fit-' . $fit, mankai_gallery_wm_mark() ); // Kept as fit-<width>-wm-<mark>.jpg.
	}
	if ( ! in_array( basename( $path ), array( 'thumb.jpg', 'preview.jpg', 'view.jpg' ), true ) ) {
		return '';
	}
	return mankai_gallery_wm_stamped_copy( $path, 'thumb' === $variant ? 'thumb' : 'view', mankai_gallery_wm_mark() );
}

/**
 * The name-part that changes whenever a stamped copy would look different: another mark file or
 * another version of it, other settings, another image library, another clean file under it.
 *
 * @param array<string,mixed> $mark  From mankai_gallery_wm_mark(), state ok.
 * @param string              $clean Clean preview the stamp goes on.
 * @return string 16 hex characters.
 */
function mankai_gallery_wm_fingerprint( array $mark, $clean ) {
	$settings = (array) ( $mark['settings'] ?? array() );
	$parts    = array(
		MANKAI_GALLERY_WM_STAMP_VERSION,
		function_exists( 'mankai_portal_watermark_get_driver' ) ? mankai_portal_watermark_get_driver() : 'none',
		(string) $mark['path'],
		(int) filesize( (string) $mark['path'] ),
		(int) filemtime( (string) $mark['path'] ),
		(string) ( $settings['position'] ?? '' ),
		(int) ( $settings['opacity'] ?? 0 ),
		(int) ( $settings['size_percent'] ?? 0 ),
		(int) ( $settings['tile_angle'] ?? 0 ),
		(int) ( $settings['tile_spacing'] ?? 0 ),
		basename( (string) $clean ),
		(int) filesize( (string) $clean ),
		(int) filemtime( (string) $clean ),
	);
	return substr( sha1( implode( '|', $parts ) ), 0, 16 );
}

/**
 * The stamped copy of a clean preview, kept beside it as <size>-wm-<fingerprint>.jpg. Made now
 * when it isn't there yet; copies made for an earlier design or an earlier clean file are removed.
 *
 * @param string              $clean Clean preview (thumb.jpg, preview.jpg, an older view.jpg, or a fit-<width>.jpg).
 * @param string              $size  thumb, view, or fit-<width>.
 * @param array<string,mixed> $mark  From mankai_gallery_wm_mark().
 * @return string Absolute path, '' when the stamp can't be made.
 */
function mankai_gallery_wm_stamped_copy( $clean, $size, array $mark ) {
	$clean = wp_normalize_path( (string) $clean );
	if ( 'ok' !== ( $mark['state'] ?? '' ) || ! is_file( $clean ) ) {
		return '';
	}
	$dir   = dirname( $clean );
	$copy  = $dir . '/' . $size . '-wm-' . mankai_gallery_wm_fingerprint( $mark, $clean ) . '.jpg';
	$ready = static function () use ( $copy ) {
		clearstatcache( true, $copy );
		return is_file( $copy );
	};
	if ( $ready() ) {
		return $copy;
	}
	$stamp = static function () use ( $clean, $copy, $mark ) {
		mankai_gallery_wm_stamp_file( $clean, $copy, $mark );
	};
	// One request per photo makes it; one that comes meanwhile waits and uses it (preview-sizes.php).
	if ( function_exists( 'mankai_gallery_build_once' ) ) {
		mankai_gallery_build_once( $dir, $ready, $stamp );
	} else {
		$stamp();
	}
	if ( ! $ready() ) {
		return '';
	}
	foreach ( (array) glob( $dir . '/' . $size . '-wm-*.jpg' ) as $old ) {
		if ( wp_normalize_path( (string) $old ) !== $copy ) {
			wp_delete_file( (string) $old );
		}
	}
	return $copy;
}

/**
 * Draw the mark on a copy of $source and save it as $dest (a JPEG). The copy is written under a
 * temporary name and moved into place, so no request ever reads half a file, and it only counts
 * when it opens as an image of the same size.
 *
 * @param string              $source JPEG to stamp.
 * @param string              $dest   Where the stamped JPEG goes.
 * @param array<string,mixed> $mark   From mankai_gallery_wm_mark(), state ok.
 * @return bool
 */
function mankai_gallery_wm_stamp_file( $source, $dest, array $mark ) {
	$size = @getimagesize( (string) $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false for a file that isn't an image.
	if ( 'ok' !== ( $mark['state'] ?? '' ) || ! is_array( $size ) || $size[0] < 1 || $size[1] < 1 ) {
		return false;
	}
	$driver   = function_exists( 'mankai_portal_watermark_get_driver' ) ? mankai_portal_watermark_get_driver() : 'none';
	$settings = (array) $mark['settings'];
	$part     = dirname( (string) $dest ) . '/.stamp-' . wp_generate_password( 10, false ) . '.jpg';
	$drawn    = false;
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'image' );
	}
	if ( 'gd' === $driver ) {
		$drawn = mankai_portal_watermark_apply_gd( (string) $source, (string) $mark['path'], $part, $settings, (int) $size[0], (int) $size[1] );
	} elseif ( 'imagick' === $driver ) {
		$drawn = mankai_portal_watermark_apply_imagick( (string) $source, (string) $mark['path'], $part, $settings, (int) $size[0], (int) $size[1] );
	}
	$made = ( $drawn && is_file( $part ) ) ? @getimagesize( $part ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false for a file that isn't an image.
	if ( ! is_array( $made ) || (int) $made[0] !== (int) $size[0] || (int) $made[1] !== (int) $size[1] ) {
		if ( is_file( $part ) ) {
			wp_delete_file( $part );
		}
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- same-folder move of the file just written, so readers never see a partial copy; it fails quietly when another request got there first.
	if ( ! @rename( $part, (string) $dest ) ) {
		wp_delete_file( $part );
		return is_file( (string) $dest ); // Two requests made the same copy at once: the first one's is in place (and on Windows can't be replaced while it is being read).
	}
	return true;
}

/**
 * A media-library photo's preview (a gallery from before private storage), as a temporary file in
 * private storage: a copy scaled to fit $edge, stamped when the request needs the mark. The
 * caller sends it and deletes it.
 *
 * @param int  $attachment_id Attachment ID.
 * @param int  $edge          Longest edge, in pixels.
 * @param bool $stamp         Whether the request needs the mark (mankai_gallery_wm_applies()).
 * @return string Absolute path; '' when there is nothing that may be sent: no file, no copy could
 *                be made, or the stamp is needed and can't be made.
 */
function mankai_gallery_wm_attachment_preview_file( $attachment_id, $edge, $stamp ) {
	$source  = (string) get_attached_file( absint( $attachment_id ) );
	$tmp_dir = function_exists( 'mankai_gallery_ingest_tmp_dir' ) ? mankai_gallery_ingest_tmp_dir() : '';
	if ( '' === $source || ! is_file( $source ) || '' === $tmp_dir ) {
		return '';
	}
	$copy = $tmp_dir . '/att-' . wp_generate_password( 12, false ) . '.jpg';
	if ( ! mankai_gallery_ingest_resize_to_jpeg( $source, $copy, (int) $edge, $edge > 320 ? 82 : 70 ) ) {
		wp_delete_file( $copy );
		return '';
	}
	if ( ! $stamp ) {
		return $copy;
	}
	$stamped = $tmp_dir . '/att-' . wp_generate_password( 12, false ) . '-wm.jpg';
	$drawn   = mankai_gallery_wm_stamp_file( $copy, $stamped, mankai_gallery_wm_mark() );
	wp_delete_file( $copy ); // The clean copy never outlives the request, stamped or not.
	return $drawn ? $stamped : '';
}

/**
 * Answer a preview request for a media-library photo and end the request: its preview file
 * (above) is sent and deleted; nothing is sent (404) when there is none that may be.
 *
 * @param int  $attachment_id Attachment ID.
 * @param int  $edge          Longest edge, in pixels.
 * @param bool $stamp         Whether the request needs the mark (mankai_gallery_wm_applies()).
 * @return void
 */
function mankai_gallery_wm_send_attachment_preview( $attachment_id, $edge, $stamp ) {
	$copy = mankai_gallery_wm_attachment_preview_file( $attachment_id, $edge, $stamp );
	if ( '' === $copy ) {
		status_header( 404 );
		exit;
	}
	ignore_user_abort( true ); // A visitor who leaves mid-download must not leave the temporary copy behind.
	mankai_portal_gallery_send_image_path( $copy, absint( $attachment_id ), false, false, true );
}

/**
 * What staff are told when a gallery's watermark isn't doing what its switch says: nothing is
 * stamped because no mark is chosen, or clients see no previews because the mark can't be used.
 *
 * @param array<string,mixed>|null $gallery Gallery record.
 * @return string Plain text, '' when all is well.
 */
function mankai_gallery_wm_staff_warning( $gallery ) {
	if ( ! is_array( $gallery ) || empty( $gallery['watermark_enabled'] ) ) {
		return '';
	}
	$mark = mankai_gallery_wm_mark();
	if ( 'ok' === $mark['state'] ) {
		return '';
	}
	if ( 'none' === $mark['state'] ) {
		return __( 'Watermark is on, but you haven’t chosen a watermark image, so clients see these photos without a mark.', 'mankai-crm' );
	}
	/* translators: %s: why the watermark image can't be used, e.g. "its file is no longer on this site" */
	return sprintf( __( 'Watermark is on, but your watermark image can’t be used: %s. Clients can’t see these photos until you choose a working image, or switch the watermark off for this gallery.', 'mankai-crm' ), mankai_gallery_wm_fault_text( $mark['fault'] ) );
}

/**
 * What the client gallery page says in place of the photos when the watermark is on and its image
 * can't be used: no preview may go out, so the page would be a grid of empty frames. Clients get a
 * plain sentence; staff looking at the client page get the reason.
 *
 * @param array<string,mixed>|null $gallery  Gallery record.
 * @param bool                     $is_staff Whether the viewer is staff.
 * @return string Plain text, '' when the photos can be shown.
 */
function mankai_gallery_wm_client_notice( $gallery, $is_staff = false ) {
	if ( ! mankai_gallery_wm_applies( $gallery, true ) || 'ok' === mankai_gallery_wm_mark()['state'] ) {
		return '';
	}
	return $is_staff ? mankai_gallery_wm_staff_warning( $gallery ) : __( 'These photos can’t be shown right now. Please check back soon.', 'mankai-crm' );
}

/**
 * The gallery editor's watermark warning: the sentence and a button to the watermark setting.
 * Echoes nothing when the gallery's watermark is working or off.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return void
 */
function mankai_gallery_wm_echo_editor_warning( $gallery ) {
	$text = mankai_gallery_wm_staff_warning( $gallery );
	if ( '' === $text ) {
		return;
	}
	$url = function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ? (string) mankai_admin_portal_get_settings_tab_url( 'gallery-protection' ) : '';
	echo '<div class="cp-g-banner cp-g-banner--warning" role="alert" id="cp-g-wm-warning"><span>' . esc_html( $text ) . '</span>';
	if ( '' !== $url ) {
		echo '<a class="crm-btn crm-btn--secondary crm-btn--sm" href="' . esc_url( $url . '#cps-sec-watermark' ) . '">' . esc_html__( 'Open the watermark setting', 'mankai-crm' ) . '</a>';
	}
	echo '</div>';
}

/**
 * The words for a gallery's Watermark line in the editor's rail: On, Off, or why On isn't true.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_gallery_wm_status_label( $gallery ) {
	if ( ! is_array( $gallery ) || empty( $gallery['watermark_enabled'] ) ) {
		return __( 'Watermark: Off', 'mankai-crm' );
	}
	$state = mankai_gallery_wm_mark()['state'];
	if ( 'none' === $state ) {
		return __( 'Watermark: no image chosen', 'mankai-crm' );
	}
	return 'ok' === $state ? __( 'Watermark: On', 'mankai-crm' ) : __( 'Watermark: image can’t be used', 'mankai-crm' );
}

/**
 * The mark image a save may keep: a newly chosen image this server can't use is refused and the
 * one in use stays. Why it was refused is kept for the setting's next page load
 * (mankai_gallery_wm_take_refusal()).
 *
 * @param int $attachment_id Posted attachment ID (0 removes the mark).
 * @return int Attachment ID to save.
 */
function mankai_gallery_wm_accept_mark( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$current       = function_exists( 'mankai_portal_get_watermark_settings' ) ? absint( mankai_portal_get_watermark_settings()['attachment_id'] ?? 0 ) : 0;
	if ( ! $attachment_id || $attachment_id === $current ) {
		return $attachment_id;
	}
	$fault = mankai_gallery_wm_attachment_fault( $attachment_id );
	if ( '' === $fault ) {
		return $attachment_id;
	}
	set_transient( 'mankai_gallery_wm_refused_' . get_current_user_id(), $fault, 10 * MINUTE_IN_SECONDS );
	return $current;
}

/**
 * Why the last mark image this user chose was refused, once: in words, '' when none was.
 *
 * @return string
 */
function mankai_gallery_wm_take_refusal() {
	$key   = 'mankai_gallery_wm_refused_' . get_current_user_id();
	$fault = get_transient( $key );
	if ( ! is_string( $fault ) || '' === $fault ) {
		return '';
	}
	if ( empty( $GLOBALS['mankai_app_settings_reading'] ) ) { // The drawn Settings page reads it and leaves it (it expires).
		delete_transient( $key );
	}
	/* translators: %s: why the image can't be used, e.g. "this server can't read that file as an image" */
	return sprintf( __( 'That image wasn’t saved as your watermark: %s. Choose a PNG, JPG or WebP image.', 'mankai-crm' ), mankai_gallery_wm_fault_text( $fault ) );
}

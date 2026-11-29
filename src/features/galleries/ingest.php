<?php
/**
 * Gallery blob ingest (GOS-05 / G1). New photos never become attachments.
 *
 * Loaded from galleries/domain.php. Do not add to src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// What may be uploaded (types, size limits, the content check), and the chunked, resumable upload.
require_once __DIR__ . '/ingest-types.php';
require_once __DIR__ . '/ingest-chunked.php';

/**
 * Allowed photo extensions → MIME. Do not widen past jpeg/png/webp/tiff (videos come from the
 * video module through mankai_gallery_ingest_allowed_types(), ingest-types.php).
 *
 * @return array<string,string>
 */
function mankai_gallery_ingest_allowed_mimes() {
	$map        = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
	);
	$allow_tiff = true;
	if ( function_exists( 'get_allowed_mime_types' ) ) {
		$wp         = get_allowed_mime_types();
		$allow_tiff = isset( $wp['tif|tiff'] ) || isset( $wp['tiff'] ) || in_array( 'image/tiff', $wp, true );
	}
	if ( $allow_tiff ) {
		$map['tif']  = 'image/tiff';
		$map['tiff'] = 'image/tiff';
	}
	return $map;
}

/**
 * Whether $nonce is a valid `mankai_gallery_ingest` nonce. Empty is always invalid.
 *
 * @param mixed $nonce Raw nonce.
 * @return bool
 */
function mankai_gallery_ingest_nonce_is_valid( $nonce ) {
	$nonce = is_string( $nonce ) ? $nonce : '';
	if ( '' === $nonce ) {
		return false;
	}
	return function_exists( 'wp_verify_nonce' ) && (bool) wp_verify_nonce( $nonce, 'mankai_gallery_ingest' );
}

/**
 * Whether $gallery_id is a real mankai_crm_gallery post.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_gallery_ingest_gallery_exists( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_get_gallery' ) ) {
		return (bool) mankai_portal_get_gallery( $gallery_id );
	}
	$post = function_exists( 'get_post' ) ? get_post( $gallery_id ) : null;
	$cpt  = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';
	return is_object( $post ) && ( $post->post_type ?? '' ) === $cpt;
}

/**
 * Inspect a $_FILES-shaped upload. Does not write the blob store.
 *
 * @param array<string,mixed> $file Files array element.
 * @return array{tmp_name:string,name:string,mime:string,ext:string,bytes:int,width:int,height:int,kind:string,duration_ms:int,codec:string}|WP_Error
 */
function mankai_gallery_ingest_inspect_file( array $file ) {
	$error = isset( $file['error'] ) ? (int) $file['error'] : ( defined( 'UPLOAD_ERR_NO_FILE' ) ? UPLOAD_ERR_NO_FILE : 4 );
	if ( 0 !== $error ) {
		return new WP_Error( 'upload_error', __( 'File upload failed.', 'mankai-crm' ), array( 'status' => 400 ) );
	}

	$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
	if ( '' === $tmp || ! is_file( $tmp ) || ! is_readable( $tmp ) ) {
		return new WP_Error( 'missing_file', __( 'No file received.', 'mankai-crm' ), array( 'status' => 400 ) );
	}

	$bytes = isset( $file['size'] ) ? (int) $file['size'] : (int) filesize( $tmp );
	if ( $bytes < 1 ) {
		return new WP_Error( 'empty_file', __( 'File is empty.', 'mankai-crm' ), array( 'status' => 400 ) );
	}
	$max = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
	if ( $max > 0 && $bytes > $max ) {
		return new WP_Error( 'file_too_large', __( 'File exceeds the upload size limit.', 'mankai-crm' ), array( 'status' => 400 ) );
	}

	// Type, the kind's size limit and the real content (ingest-types.php).
	return mankai_gallery_ingest_inspect_path( $tmp, isset( $file['name'] ) ? (string) $file['name'] : '', isset( $file['type'] ) ? (string) $file['type'] : '' );
}

/**
 * Delete a confined directory tree (fail-closed).
 *
 * @param string $dir Absolute directory.
 * @return void
 */
function mankai_gallery_fail_closed_delete_dir( $dir ) {
	$dir = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( (string) $dir ) : (string) $dir;
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return;
	}
	// Audit A7-25: this walker DELETES, so it uses the strict vault check rather
	// than mankai_gallery_path_is_safe(), which widens to the whole uploads tree for
	// any existing path. Fail closed when the strict check is unavailable.
	if ( ! function_exists( 'mankai_gallery_path_is_strictly_vaulted' ) || ! mankai_gallery_path_is_strictly_vaulted( $dir ) ) {
		return;
	}
	$items = scandir( $dir );
	if ( ! is_array( $items ) ) {
		return;
	}
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . '/' . $item;
		// A symlink is never followed or removed by this walker: is_dir() is
		// true for a symlink to a directory, which is how a link out of the
		// vault would have turned into a recursive delete elsewhere.
		if ( is_link( $path ) ) {
			continue;
		}
		if ( is_dir( $path ) ) {
			mankai_gallery_fail_closed_delete_dir( $path );
		} elseif ( mankai_gallery_path_is_strictly_vaulted( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $path );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	@rmdir( $dir );
}

/**
 * Remove blob dir + pending rows after a failed ingest.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob PK.
 * @return void
 */
function mankai_gallery_fail_closed_cleanup_blob( $gallery_id, $blob_id ) {
	$gallery_id = absint( $gallery_id );
	$blob_id    = absint( $blob_id );
	if ( $gallery_id && $blob_id && function_exists( 'mankai_gallery_blob_dir' ) ) {
		$dir = mankai_gallery_blob_dir( $gallery_id, $blob_id );
		if ( $dir ) {
			mankai_gallery_fail_closed_delete_dir( $dir );
		}
	}
	global $wpdb;
	if ( ! isset( $wpdb ) || ! $blob_id ) {
		return;
	}
	if ( function_exists( 'mankai_gallery_blobs_table' ) ) {
		$wpdb->delete( mankai_gallery_blobs_table(), array( 'id' => $blob_id ), array( '%d' ) );
	}
	if ( $gallery_id && function_exists( 'mankai_gallery_images_table' ) ) {
		$wpdb->delete(
			mankai_gallery_images_table(),
			array(
				'gallery_id' => $gallery_id,
				'blob_id'    => $blob_id,
			),
			array( '%d', '%d' )
		);
	}
}

/**
 * Write a photo's clean previews beside its original: thumb.jpg (320) and preview.jpg (1600).
 * They are never stamped: the watermark goes on a copy when a preview is served
 * (watermark-serve.php). Does not rewrite existing files unless $force is true.
 *
 * Each is written under a temporary name and moved into place, so a request for the same photo
 * never reads half a file. Once preview.jpg is there, the preview stored before serve-time
 * watermarks (view.jpg, which may have a mark baked in) is removed.
 *
 * @param string $original   Absolute original path.
 * @param string $dir        Blob directory.
 * @param int    $gallery_id Gallery post ID (no longer read; the previews are the same for every gallery).
 * @param bool   $force      Rewrite even when derivatives exist.
 * @return void
 */
function mankai_gallery_ingest_write_derivatives( $original, $dir, $gallery_id = 0, $force = true ) {
	unset( $gallery_id );
	$original = (string) $original;
	$dir      = (string) $dir;
	if ( '' === $original || ! is_file( $original ) || '' === $dir ) {
		return;
	}
	if ( function_exists( 'mankai_gallery_path_is_safe' ) && ! mankai_gallery_path_is_safe( $dir ) ) {
		return;
	}
	$sizes = array(
		'thumb.jpg'   => array( 320, 70 ),
		'preview.jpg' => array( 1600, 80 ),
	);
	foreach ( $sizes as $name => $spec ) {
		$file = $dir . '/' . $name;
		if ( ! $force && is_file( $file ) ) {
			continue;
		}
		$part = $dir . '/.part-' . uniqid( '', true ) . '-' . $name;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- same-folder move of the file just written.
		if ( ! mankai_gallery_ingest_resize_to_jpeg( $original, $part, $spec[0], $spec[1] ) || ! rename( $part, $file ) ) {
			wp_delete_file( $part );
		}
	}
	if ( is_file( $dir . '/preview.jpg' ) && is_file( $dir . '/view.jpg' ) ) {
		wp_delete_file( $dir . '/view.jpg' );
	}
}

/**
 * Create a photo's missing thumb and preview once. Existing files are left alone (no per-request regen).
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob PK.
 * @return void
 */
function mankai_gallery_ensure_blob_derivatives( $gallery_id, $blob_id ) {
	$gallery_id = absint( $gallery_id );
	$blob_id    = absint( $blob_id );
	if ( ! $gallery_id || ! $blob_id || ! function_exists( 'mankai_gallery_blob_dir' ) ) {
		return;
	}
	$dir = mankai_gallery_blob_dir( $gallery_id, $blob_id );
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return;
	}
	$original = '';
	foreach ( array( 'jpg', 'jpeg', 'png', 'webp', 'tif', 'tiff' ) as $ext ) {
		$candidate = $dir . '/original.' . $ext;
		if ( is_file( $candidate ) ) {
			$original = $candidate;
			break;
		}
	}
	if ( '' === $original ) {
		return;
	}
	$ready = static function () use ( $dir ) {
		clearstatcache();
		return is_file( $dir . '/thumb.jpg' ) && is_file( $dir . '/preview.jpg' );
	};
	$build = static function () use ( $original, $dir, $gallery_id ) {
		mankai_gallery_ingest_write_derivatives( $original, $dir, $gallery_id, false );
	};
	// One request per photo makes them; one that comes meanwhile waits and uses them (preview-sizes.php).
	if ( function_exists( 'mankai_gallery_build_once' ) ) {
		mankai_gallery_build_once( $dir, $ready, $build );
	} else {
		$build();
	}
}

/**
 * Write a JPEG copy of an image, scaled down to fit a long edge (the image editor, else GD).
 *
 * @param string $src      Source path.
 * @param string $dest     Destination JPEG path.
 * @param int    $max_edge Long-edge cap.
 * @param int    $quality  JPEG quality.
 * @return bool
 */
function mankai_gallery_ingest_resize_to_jpeg( $src, $dest, $max_edge, $quality ) {
	if ( function_exists( 'wp_get_image_editor' ) ) {
		$editor = wp_get_image_editor( $src );
		if ( ! is_wp_error( $editor ) ) {
			$editor->resize( (int) $max_edge, (int) $max_edge, false );
			if ( method_exists( $editor, 'set_quality' ) ) {
				$editor->set_quality( (int) $quality );
			}
			$saved = $editor->save( $dest, 'image/jpeg' );
			if ( ! is_wp_error( $saved ) && file_exists( $dest ) ) {
				return true;
			}
		}
	}
	if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'getimagesize' ) ) {
		return false;
	}
	$info = @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! is_array( $info ) ) {
		return false;
	}
	$w    = (int) $info[0];
	$h    = (int) $info[1];
	$mime = strtolower( (string) ( $info['mime'] ?? '' ) );
	if ( $w < 1 || $h < 1 ) {
		return false;
	}
	$src_im = null;
	if ( 'image/jpeg' === $mime && function_exists( 'imagecreatefromjpeg' ) ) {
		$src_im = @imagecreatefromjpeg( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	} elseif ( 'image/png' === $mime && function_exists( 'imagecreatefrompng' ) ) {
		$src_im = @imagecreatefrompng( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	} elseif ( 'image/webp' === $mime && function_exists( 'imagecreatefromwebp' ) ) {
		$src_im = @imagecreatefromwebp( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	if ( ! $src_im ) {
		return false;
	}
	$edge  = max( $w, $h );
	$scale = $edge > $max_edge ? ( $max_edge / $edge ) : 1;
	$nw    = max( 1, (int) round( $w * $scale ) );
	$nh    = max( 1, (int) round( $h * $scale ) );
	$dst   = imagecreatetruecolor( $nw, $nh );
	imagecopyresampled( $dst, $src_im, 0, 0, 0, 0, $nw, $nh, $w, $h );
	$ok = imagejpeg( $dst, $dest, (int) $quality );
	imagedestroy( $src_im );
	imagedestroy( $dst );
	return (bool) $ok;
}

/**
 * The private staging folder for uploads ({gallery storage}/.tmp), made when missing.
 *
 * @return string '' when private storage isn't there or the folder can't be made.
 */
function mankai_gallery_ingest_tmp_dir() {
	$root = function_exists( 'mankai_gallery_storage_root' ) ? mankai_gallery_storage_root() : '';
	if ( '' === $root ) {
		return '';
	}
	$tmp_dir = $root . '/.tmp';
	if ( function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $tmp_dir );
	}
	return is_dir( $tmp_dir ) ? $tmp_dir : '';
}

/**
 * What staff read when the private folder for gallery files can't be made: which folder, and what to do.
 *
 * @return string
 */
function mankai_gallery_ingest_storage_error_message() {
	$root = function_exists( 'mankai_private_media_storage_root' ) ? (string) mankai_private_media_storage_root() : '';
	if ( '' === $root ) {
		$problem = function_exists( 'mankai_private_media_uploads_problem' ) ? mankai_private_media_uploads_problem() : '';
		return '' !== $problem ? $problem : __( 'Can\'t save files: this site has no folder WordPress can write to. Ask your host to make the uploads folder writable.', 'mankai-crm' );
	}
	/* translators: %s: absolute folder path on the server */
	return sprintf( __( 'Can\'t save files: WordPress can\'t write to %s. Ask your host to make that folder writable.', 'mankai-crm' ), function_exists( 'mankai_private_media_masked_path' ) ? mankai_private_media_masked_path( $root ) : '' );
}

/**
 * Extension → MIME for every type a gallery takes (wp_handle_upload()'s 'mimes').
 *
 * @return array<string,string>
 */
function mankai_gallery_ingest_upload_mimes() {
	return array_map( static fn( $type ) => (string) $type['mime'], mankai_gallery_ingest_allowed_types() );
}

/**
 * Ingest one photo (or, with the video module, one video) from a one-request upload into the
 * gallery blob store. Never creates an attachment.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $file       $_FILES element or CLI equivalent.
 * @param array<string,mixed> $args {
 *     Optional ingest arguments.
 *
 *   @type int  $sort_order       Position to give the image; the end of the gallery when omitted.
 *   @type bool $require_uploaded Whether the file must be an HTTP upload (checked with is_uploaded_file()).
 * }
 * @return array{blob_id:int,image:array<string,mixed>,width:int,height:int,kind:string}|WP_Error
 */
function mankai_gallery_ingest_file( $gallery_id, $file, $args = array() ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || ! mankai_gallery_ingest_gallery_exists( $gallery_id ) ) {
		return new WP_Error( 'unknown_gallery', __( 'Gallery not found.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	if ( ! is_array( $file ) ) {
		return new WP_Error( 'missing_file', __( 'No file received.', 'mankai-crm' ), array( 'status' => 400 ) );
	}

	$require_uploaded = ! empty( $args['require_uploaded'] );
	$tmp_in           = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
	if ( $require_uploaded && ( '' === $tmp_in || ! is_uploaded_file( $tmp_in ) ) ) {
		return new WP_Error( 'not_upload', __( 'File upload failed.', 'mankai-crm' ), array( 'status' => 400 ) );
	}

	$inspected = mankai_gallery_ingest_inspect_file( $file );
	if ( is_wp_error( $inspected ) ) {
		return $inspected;
	}

	mankai_gallery_ingest_install_tables();
	$tmp_dir = mankai_gallery_ingest_tmp_dir();
	if ( '' === $tmp_dir ) {
		return new WP_Error( 'storage_root', mankai_gallery_ingest_storage_error_message(), array( 'status' => 500 ) );
	}
	$tmp_dest = mankai_gallery_ingest_stage_upload( $file, $tmp_dir, $inspected['ext'], $require_uploaded );
	if ( is_wp_error( $tmp_dest ) ) {
		return $tmp_dest;
	}

	return mankai_gallery_ingest_store( $gallery_id, $tmp_dest, $inspected, $args + array( 'move' => 'sideload' ) );
}

/**
 * Make sure the gallery tables exist (and are current) before a file is stored.
 *
 * @return void
 */
function mankai_gallery_ingest_install_tables() {
	if ( function_exists( 'mankai_gallery_images_install' ) ) {
		mankai_gallery_images_install();
	}
	if ( function_exists( 'mankai_gallery_blobs_install' ) ) {
		mankai_gallery_blobs_install();
	}
}

/**
 * Stage a one-request upload in the private staging folder under a random name.
 *
 * Staged through wp_handle_upload() instead of raw copy() (WordPress.org Plugin Check), sent into the
 * private `.tmp` folder and refused when it lands anywhere else (mankai_private_media_place_upload()); 'mimes' is pinned to the
 * types galleries take (mankai_gallery_ingest_upload_mimes()), the same list
 * mankai_gallery_ingest_inspect_file() already checked the content against, rather than the site's
 * general upload_mimes.
 *
 * @param array<string,mixed> $file             $_FILES element.
 * @param string              $tmp_dir          Private staging folder.
 * @param string              $ext              Extension to stage under.
 * @param bool                $require_uploaded Whether the file must be a real HTTP upload.
 * @return string|WP_Error Staged path.
 */
function mankai_gallery_ingest_stage_upload( array $file, $tmp_dir, $ext, $require_uploaded ) {
	$tmp_basename = uniqid( 'ing_', true ) . '.' . $ext;
	$tmp_dest     = $tmp_dir . '/' . $tmp_basename;
	if ( function_exists( 'mankai_gallery_path_is_safe' ) && ! mankai_gallery_path_is_safe( $tmp_dest ) ) {
		return new WP_Error( 'unsafe_path', __( 'Ingest path is not confined to private storage.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	$staged = function_exists( 'mankai_private_media_place_upload' )
		? mankai_private_media_place_upload(
			$file,
			$tmp_dir,
			$tmp_basename,
			array(
				'test_form'   => false,
				'test_upload' => (bool) $require_uploaded,
				'mimes'       => mankai_gallery_ingest_upload_mimes(),
			)
		)
		: null;
	if ( ! is_string( $staged ) ) {
		return new WP_Error( 'copy_failed', __( 'Could not stage the upload.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	return $tmp_dest;
}

/**
 * SHA-256 and CRC-32 of a file, read once. The CRC is what the streaming ZIP (zip-stream.php)
 * writes, so Download all never reads a photo twice.
 *
 * @param string $path Absolute path.
 * @return array{0:string,1:int} Hex SHA-256 ('' when the file can't be read) and CRC-32.
 */
function mankai_gallery_ingest_hashes( $path ) {
	$handle = fopen( (string) $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- hashes a large file in steps.
	if ( ! $handle ) {
		return array( '', 0 );
	}
	$sha = hash_init( 'sha256' );
	$crc = hash_init( 'crc32b' );
	while ( ! feof( $handle ) ) {
		$bytes = fread( $handle, 1048576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see fopen above.
		if ( false === $bytes ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
			return array( '', 0 );
		}
		hash_update( $sha, $bytes );
		hash_update( $crc, $bytes );
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
	return array( hash_final( $sha ), (int) hexdec( hash_final( $crc ) ) );
}

/**
 * Store a staged file as a new blob of the gallery: checksums, the blob row, the file in its own
 * private folder, the gallery row, and a photo's thumb and view (a video's poster comes after, from
 * the video module). The staged file is gone afterwards, stored or not.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param string              $staged     Staged file in the private staging folder.
 * @param array<string,mixed> $inspected  mankai_gallery_ingest_inspect_path() result.
 * @param array<string,mixed> $args       sort_order?: int; move: sideload (a staged upload) or rename (an assembled chunked upload).
 * @return array{blob_id:int,image:array<string,mixed>,width:int,height:int,kind:string,bytes:int}|WP_Error
 */
function mankai_gallery_ingest_store( $gallery_id, $staged, array $inspected, array $args = array() ) {
	$gallery_id        = absint( $gallery_id );
	list( $sha, $crc ) = mankai_gallery_ingest_hashes( $staged );
	if ( 64 !== strlen( $sha ) ) {
		wp_delete_file( $staged );
		return new WP_Error( 'checksum', __( 'Could not checksum the upload.', 'mankai-crm' ), array( 'status' => 500 ) );
	}

	$blob_id = mankai_gallery_ingest_insert_blob( $gallery_id, $sha, $crc, $inspected );
	if ( is_wp_error( $blob_id ) ) {
		wp_delete_file( $staged );
		return $blob_id;
	}

	$original = mankai_gallery_ingest_place_original( $gallery_id, $blob_id, $staged, (string) $inspected['ext'], (string) ( $args['move'] ?? 'sideload' ) );
	if ( is_wp_error( $original ) ) {
		wp_delete_file( $staged );
		mankai_gallery_fail_closed_cleanup_blob( $gallery_id, $blob_id );
		return $original;
	}

	$is_video = 'video' === ( $inspected['kind'] ?? 'photo' );
	$width    = (int) ( $inspected['width'] ?? 0 );
	$height   = (int) ( $inspected['height'] ?? 0 );
	$probe    = $is_video ? false : @getimagesize( $original ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false for an unreadable file keeps the sizes already known.
	if ( is_array( $probe ) ) {
		$width  = isset( $probe[0] ) ? (int) $probe[0] : $width;
		$height = isset( $probe[1] ) ? (int) $probe[1] : $height;
	}

	global $wpdb;
	$updated = $wpdb->update(
		mankai_gallery_blobs_table(),
		array(
			'width'   => $width,
			'height'  => $height,
			'rel_dir' => 'galleries/' . $gallery_id . '/' . $blob_id,
			'status'  => 'ok',
		),
		array( 'id' => $blob_id ),
		array( '%d', '%d', '%s', '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		mankai_gallery_fail_closed_cleanup_blob( $gallery_id, $blob_id );
		return new WP_Error( 'blob_update', __( 'Could not finalize blob row.', 'mankai-crm' ), array( 'status' => 500 ) );
	}

	$image = mankai_gallery_ingest_add_image_row( $gallery_id, $blob_id, (string) $inspected['name'], $args );
	if ( is_wp_error( $image ) ) {
		mankai_gallery_fail_closed_cleanup_blob( $gallery_id, $blob_id );
		return $image;
	}

	if ( ! $is_video ) {
		mankai_gallery_ingest_write_derivatives( $original, dirname( $original ), $gallery_id, true );
	}
	do_action( 'mankai_gallery_ingest_stored', $gallery_id, $blob_id, $original, $inspected );

	return array(
		'blob_id' => $blob_id,
		'image'   => $image,
		'width'   => $width,
		'height'  => $height,
		'kind'    => $is_video ? 'video' : 'photo',
		'bytes'   => (int) $inspected['bytes'],
	);
}

/**
 * Insert the pending blob row for a file about to be stored.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param string              $sha        Hex SHA-256.
 * @param int                 $crc        CRC-32.
 * @param array<string,mixed> $inspected  mankai_gallery_ingest_inspect_path() result.
 * @return int|WP_Error Blob ID.
 */
function mankai_gallery_ingest_insert_blob( $gallery_id, $sha, $crc, array $inspected ) {
	global $wpdb;
	$created = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
	$row     = array(
		'gallery_id' => absint( $gallery_id ),
		'sha256'     => (string) $sha,
		'bytes'      => (int) $inspected['bytes'],
		'mime'       => (string) $inspected['mime'],
		'ext'        => (string) $inspected['ext'],
		'width'      => 0,
		'height'     => 0,
		'rel_dir'    => '',
		'status'     => 'pending',
		'created_at' => $created,
	);
	$format  = array( '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s' );
	if ( function_exists( 'mankai_gallery_blobs_has_media_columns' ) && mankai_gallery_blobs_has_media_columns() ) {
		$row   += array(
			'crc32'       => (int) $crc,
			'kind'        => 'video' === ( $inspected['kind'] ?? '' ) ? 'video' : 'photo',
			'duration_ms' => absint( $inspected['duration_ms'] ?? 0 ),
			'codec'       => substr( sanitize_key( (string) ( $inspected['codec'] ?? '' ) ), 0, 16 ),
		);
		$format = array_merge( $format, array( '%d', '%s', '%d', '%s' ) );
	}
	$inserted = $wpdb->insert( mankai_gallery_blobs_table(), $row, $format );
	$blob_id  = (int) $wpdb->insert_id;
	if ( ! $inserted || $blob_id < 1 ) {
		return new WP_Error( 'blob_insert', __( 'Could not create blob row.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	return $blob_id;
}

/**
 * Move a staged file into its blob's private folder as original.<ext>.
 *
 * A staged one-request upload goes through wp_handle_sideload(), the WordPress twin of
 * wp_handle_upload() for a file already on disk (it copies, then removes the source), sent into the blob's
 * folder under the fixed name the same way, with the gallery types. An
 * assembled chunked upload (up to a few GB) is renamed instead: same private storage, same disk,
 * so the move is instant where a copy could run past the request's time limit.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param int    $blob_id    Blob ID.
 * @param string $staged     Staged file.
 * @param string $ext        Extension to store under.
 * @param string $move       sideload|rename.
 * @return string|WP_Error Stored path.
 */
function mankai_gallery_ingest_place_original( $gallery_id, $blob_id, $staged, $ext, $move ) {
	$dir = function_exists( 'mankai_gallery_blob_dir' ) ? mankai_gallery_blob_dir( $gallery_id, $blob_id ) : '';
	if ( '' === $dir ) {
		return new WP_Error( 'unsafe_path', __( 'Blob directory is not confined to private storage.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	if ( function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $dir );
	}
	if ( ! is_dir( $dir ) || ( function_exists( 'mankai_gallery_path_is_safe' ) && ! mankai_gallery_path_is_safe( $dir ) ) ) {
		return new WP_Error( 'mkdir_failed', __( 'Could not create blob directory.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	$basename = 'original.' . $ext;
	$original = $dir . '/' . $basename;
	if ( 'rename' === $move ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- same-disk move of our own assembled upload (see above).
		if ( ! rename( $staged, $original ) || ! is_file( $original ) ) {
			return new WP_Error( 'move_failed', __( 'Could not store the original file.', 'mankai-crm' ), array( 'status' => 500 ) );
		}
		return $original;
	}

	$finalized = function_exists( 'mankai_private_media_place_upload' )
		? mankai_private_media_place_upload(
			array(
				'name'     => $basename,
				'tmp_name' => $staged,
			),
			$dir,
			$basename,
			array(
				// Our own staged file, not a live PHP upload: is_uploaded_file() would fail.
				'test_upload' => false,
				'test_form'   => false,
				'mimes'       => mankai_gallery_ingest_upload_mimes(),
			),
			'sideload'
		)
		: null;
	if ( is_file( $staged ) ) {
		wp_delete_file( $staged );
	}
	if ( ! is_string( $finalized ) ) {
		return new WP_Error( 'move_failed', __( 'Could not store the original file.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	return $original;
}

/**
 * Add the stored blob to the gallery's rows (the indexed table and the legacy meta), at the end
 * unless a sort order is given.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param int                 $blob_id    Blob ID.
 * @param string              $name       File name as uploaded.
 * @param array<string,mixed> $args       sort_order?: int.
 * @return array<string,mixed>|WP_Error The gallery row.
 */
function mankai_gallery_ingest_add_image_row( $gallery_id, $blob_id, $name, array $args ) {
	$sort = isset( $args['sort_order'] ) ? absint( $args['sort_order'] ) : null;
	if ( null === $sort ) {
		$existing = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
		$orders   = array_map( 'absint', array_column( (array) $existing, 'sort_order' ) );
		$sort     = empty( $orders ) ? 0 : ( max( $orders ) + 1 );
	}

	$filename = function_exists( 'sanitize_file_name' ) ? sanitize_file_name( $name ) : preg_replace( '/[^A-Za-z0-9._-]/', '', $name );
	$image    = array(
		'attachment_id'       => null,
		'blob_id'             => $blob_id,
		'original_url'        => '',
		'watermarked_url'     => '',
		'thumbnail_url'       => '',
		'filename'            => (string) $filename,
		'sort_order'          => $sort,
		'client_selected'     => 0,
		'client_notes'        => '',
		'print_sizes_ordered' => array(),
	);
	if ( ! function_exists( 'mankai_gallery_upsert_image_row' ) || ! mankai_gallery_upsert_image_row( $gallery_id, $image ) ) {
		return new WP_Error( 'image_insert', __( 'Could not create gallery image row.', 'mankai-crm' ), array( 'status' => 500 ) );
	}

	if ( function_exists( 'mankai_portal_get_gallery_images' ) && function_exists( 'mankai_portal_save_gallery_images' ) ) {
		$all  = mankai_portal_get_gallery_images( $gallery_id );
		$seen = false;
		foreach ( $all as $row ) {
			if ( (int) ( $row['blob_id'] ?? 0 ) === (int) $blob_id ) {
				$seen = true;
				break;
			}
		}
		if ( ! $seen ) {
			$all[] = $image;
		}
		mankai_portal_save_gallery_images( $gallery_id, $all );
	}
	return $image;
}

/**
 * Signed staff preview URLs for an ingested blob (G5a). Not persisted.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    Blob PK.
 * @return array{preview_url:string,view_url:string}
 */
function mankai_gallery_ingest_staff_urls( $gallery_id, $blob_id ) {
	$out = array(
		'preview_url' => '',
		'view_url'    => '',
	);
	if ( ! function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		return $out;
	}
	$ctx                = array(
		'user_id'      => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
		'blob_id'      => absint( $blob_id ),
		'is_delivered' => false,
		'public_token' => '',
	);
	$out['preview_url'] = (string) mankai_portal_gallery_client_image_url( (int) $gallery_id, 0, 'thumb', $ctx );
	$out['view_url']    = (string) mankai_portal_gallery_client_image_url( (int) $gallery_id, 0, 'view', $ctx );
	return $out;
}

/**
 * Staff AJAX: POST action `mankai_portal_gallery_ingest`, nonce `mankai_gallery_ingest`.
 *
 * @return void
 */
function mankai_portal_ajax_gallery_ingest() {
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce, checked next.
	if ( ! mankai_gallery_ingest_nonce_is_valid( $nonce ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid nonce.', 'mankai-crm' ) ), 403 );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'mankai-crm' ) ), 403 );
	}

	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$sort_raw   = isset( $_POST['sort_order'] ) ? sanitize_text_field( wp_unslash( $_POST['sort_order'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by mankai_gallery_ingest_nonce_is_valid() at the top of this handler.
	$args       = array( 'require_uploaded' => true );
	if ( null !== $sort_raw && '' !== $sort_raw ) {
		$args['sort_order'] = absint( $sort_raw );
	}

	$result = mankai_gallery_ingest_file( $gallery_id, mankai_request_file( 'file' ), $args ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by the caller; the upload is checked by mankai_gallery_ingest_file().
	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			)
		);
	}

	wp_send_json_success( mankai_gallery_ingest_response( $gallery_id, $result ) );
}

/**
 * What the editor gets back for a stored file (one-request and chunked uploads alike): the row,
 * signed preview URLs, size and kind. The video module adds its tile and codec note through the
 * mankai_gallery_ingest_response filter.
 *
 * @param int                 $gallery_id Gallery post ID.
 * @param array<string,mixed> $result     mankai_gallery_ingest_store() result.
 * @return array<string,mixed>
 */
function mankai_gallery_ingest_response( $gallery_id, array $result ) {
	$urls  = mankai_gallery_ingest_staff_urls( $gallery_id, (int) $result['blob_id'] );
	$width = (int) ( $result['width'] ?? 0 );
	$high  = (int) ( $result['height'] ?? 0 );
	// The new tile is drawn at the photo's own shape: the sizes its picture is picked from (preview-sizes.php).
	$sized = function_exists( 'mankai_gallery_editor_tile_sources' ) ? mankai_gallery_editor_tile_sources(
		(int) $gallery_id,
		array(
			'user_id' => (int) get_current_user_id(),
			'blob_id' => (int) $result['blob_id'],
		),
		$width,
		$high,
		( $width > 0 && $high > 0 ) ? $width / $high : 1.0
	) : array();
	$data  = array(
		'blob_id'        => (int) $result['blob_id'],
		'image'          => $result['image'],
		'preview_url'    => $urls['preview_url'],
		'preview_srcset' => (string) ( $sized['srcset'] ?? '' ),
		'preview_sizes'  => (string) ( $sized['sizes'] ?? '' ),
		'view_url'       => $urls['view_url'],
		'width'          => $width,
		'height'         => $high,
		'kind'           => 'video' === ( $result['kind'] ?? '' ) ? 'video' : 'photo',
		'bytes'          => (int) ( $result['bytes'] ?? 0 ),
	);
	return (array) apply_filters( 'mankai_gallery_ingest_response', $data, (int) $gallery_id, $result );
}

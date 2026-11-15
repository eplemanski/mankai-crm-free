<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ============================================================
// Gallery Domain - data helpers, image processing, watermarking
// ============================================================

require_once __DIR__ . '/storage.php'; // SCALE-001: registers the table self-heal (install/upgrade on admin_init, version + physical-existence guarded).
require_once __DIR__ . '/blobs.php';
require_once __DIR__ . '/ingest.php';
require_once __DIR__ . '/blob-migrate.php';
require_once __DIR__ . '/cascade.php';
require_once __DIR__ . '/staff-edit.php';
require_once __DIR__ . '/client-picks.php';
require_once __DIR__ . '/pick-record.php'; // With the frozen client view and the held photos it loads.
require_once __DIR__ . '/client-stage.php';
require_once __DIR__ . '/trash-view.php';
require_once __DIR__ . '/watermark-serve.php';
require_once __DIR__ . '/preview-rebuild.php';
require_once __DIR__ . '/bulk-delete.php';
require_once __DIR__ . '/expiry-hooks.php';
require_once __DIR__ . '/proofs-ready.php';
require_once __DIR__ . '/visibility.php';

// ── Data Helpers ─────────────────────────────────────────────

/**
 * Whether `gallery_password` meta holds a WordPress password hash (not legacy plaintext).
 *
 * @param string $stored Raw meta value.
 * @return bool
 */
function mankai_portal_gallery_password_is_hashed( $stored ) {
	$s = trim( (string) $stored );
	if ( strlen( $s ) < 20 ) {
		return false;
	}
	return (bool) preg_match( '/^\$(?:P\$|2[ay]\$|argon2(?:i|id)\$|wp\$)/', $s );
}

/**
 * Verify a submitted gallery password against stored meta; migrate legacy plaintext to a hash on success.
 *
 * @param string $plain      User-submitted password.
 * @param string $stored     Value from `gallery_password` meta.
 * @param int    $gallery_id Gallery post ID (used to persist migrated hash).
 * @return bool
 */
function mankai_portal_gallery_password_verify( $plain, $stored, $gallery_id ) {
	$stored = trim( (string) $stored );
	$plain  = (string) $plain;
	if ( '' === $stored || '' === $plain ) {
		return false;
	}
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}

	if ( mankai_portal_gallery_password_is_hashed( $stored ) ) {
		return wp_check_password( $plain, $stored );
	}

	if ( ! hash_equals( $stored, $plain ) ) {
		return false;
	}

	update_post_meta( $gallery_id, 'mankai_gallery_password', wp_hash_password( $plain ) );
	return true;
}

/**
 * Retrieve a structured gallery record by gallery post ID.
 * Returns an associative array with all meta decoded, or false if not found.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array|false
 */
function mankai_portal_get_gallery( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}

	$post = get_post( $gallery_id );
	if ( ! $post || MANKAI_PORTAL_GALLERY_CPT !== $post->post_type ) {
		return false;
	}

	$meta = array();
	foreach ( mankai_portal_meta_fields( MANKAI_GALLERY_META_KEYS ) as $key => $type ) {
		$val = get_post_meta( $gallery_id, mankai_portal_meta_key( $key ), true );
		if ( 'array' === $type ) {
			$meta[ $key ] = is_array( $val ) ? $val : array();
		} elseif ( 'integer' === $type ) {
			$meta[ $key ] = absint( $val );
		} elseif ( 'number' === $type ) {
			$meta[ $key ] = (float) $val;
		} else {
			$meta[ $key ] = (string) $val;
		}
	}

	$meta['ID']          = $gallery_id;
	$meta['post_title']  = $post->post_title;
	$meta['post_status'] = $post->post_status;
	return mankai_portal_gallery_as_seen_by_viewer( $meta ); // A trashed gallery reads as closed to its client (trash-view.php).
}

/**
 * Get the primary gallery attached to a session.
 *
 * @param int $session_id Session post ID.
 * @return array|false  Gallery record or false.
 */
function mankai_portal_get_gallery_for_session( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return false;
	}

	// First check the session's gallery_id meta (authoritative link).
	$gallery_id = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $gallery_id ) {
		$linked = mankai_portal_get_gallery( $gallery_id );
		if ( $linked ) {
			return $linked;
		}
		// Stale pointer (missing / wrong CPT): drop it and fall through.
		delete_post_meta( $session_id, 'mankai_gallery_id' );
	}

	// Fallback: query by session_id meta on the gallery.
	$q = new WP_Query(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'any',
			'meta_key'       => 'mankai_session_id',
			'meta_value'     => $session_id,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	if ( ! empty( $q->posts ) ) {
		return mankai_portal_get_gallery( (int) $q->posts[0] );
	}

	return false;
}

/**
 * When a session is trashed or permanently deleted: handle linked galleries.
 *
 * Finds galleries via session `gallery_id` and via gallery `session_id` meta. Default behavior:
 * set `gallery_status` to `archived`, clear `client_user_id`, public token, password, and `session_id`.
 * Return `'trash'` from the `mankai_portal_session_delete_cascade_gallery` filter to `wp_trash_post` instead.
 *
 * @param int $session_id Session post ID being removed.
 */
function mankai_portal_cascade_galleries_for_deleted_session( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ) {
		return;
	}

	$gallery_cpt = MANKAI_PORTAL_GALLERY_CPT;
	$ids         = array();

	$from_session = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $from_session ) {
		$ids[] = $from_session;
	}

	$q = new WP_Query(
		array(
			'post_type'      => $gallery_cpt,
			'post_status'    => 'any',
			'posts_per_page' => 100,
			'meta_key'       => 'mankai_session_id',
			'meta_value'     => $session_id,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	if ( ! empty( $q->posts ) ) {
		$ids = array_merge( $ids, array_map( 'absint', $q->posts ) );
	}
	$ids = array_values( array_unique( array_filter( $ids ) ) );

	foreach ( $ids as $gid ) {
		if ( $gid < 1 || get_post_type( $gid ) !== $gallery_cpt ) {
			continue;
		}

		/**
		 * How to handle a gallery when its session is deleted.
		 *
		 * @param string $action     Default `archive`. Use `trash` to move the gallery post to the trash.
		 * @param int    $gallery_id Gallery post ID.
		 * @param int    $session_id Session post ID.
		 */
		$action = apply_filters( 'mankai_portal_session_delete_cascade_gallery', 'archive', $gid, $session_id );

		if ( 'trash' === $action ) {
			if ( 'trash' !== get_post_status( $gid ) ) {
				wp_trash_post( $gid );
			}
			continue;
		}

		update_post_meta( $gid, 'mankai_gallery_status', 'archived' );
		update_post_meta( $gid, 'mankai_client_user_id', 0 );
		delete_post_meta( $gid, 'mankai_gallery_public_token' );
		delete_post_meta( $gid, 'mankai_gallery_password' );
		delete_post_meta( $gid, 'mankai_session_id' );
	}
}

/**
 * List all galleries for an admin overview.
 *
 * @param array $args  WP_Query overrides.
 * @return array  Array of gallery records.
 */
function mankai_portal_list_galleries( $args = array() ) {
	$defaults = array(
		'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
		'post_status'    => 'any',
		'posts_per_page' => 50,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);

	$q = new WP_Query( wp_parse_args( $args, $defaults ) );
	if ( empty( $q->posts ) ) {
		return array();
	}

	return array_values(
		array_filter(
			array_map(
				function ( $post ) {
					return mankai_portal_get_gallery( $post->ID );
				},
				$q->posts
			)
		)
	);
}

/**
 * Every gallery record, newest first, walked a page at a time.
 *
 * B5-15: the Galleries hub called `mankai_portal_list_galleries( array(
 * 'posts_per_page' => 100 ) )` and then ran its status chips, its mode chips
 * and its search across that 100-row slice. Past 100 galleries the chip counts
 * were a page size rendered as an exact total, and a gallery at position #120
 * could not be found by searching for it at all — the hub reported no match and
 * the studio concluded the gallery did not exist. The hub filters in PHP, so it
 * needs the whole set: page instead of capping.
 *
 * Same walk shape as mankai_admin_portal_client_list_metrics_walk_posts() in
 * src/features/clients/list-metrics.php — offset paging, no_found_rows, and
 * terminating on both an empty page and a short page. Ordering keeps the hub's
 * existing date-DESC sequence and adds an ID tiebreaker, without which two
 * galleries sharing a post_date could be skipped or repeated across pages.
 *
 * @return array<int, array<string, mixed>> Gallery records.
 */
function mankai_portal_list_all_galleries() {
	$out    = array();
	$batch  = 200;
	$offset = 0;

	while ( true ) {
		$ids = get_posts(
			array(
				'post_type'              => MANKAI_PORTAL_GALLERY_CPT,
				'post_status'            => 'any',
				'posts_per_page'         => $batch,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'orderby'                => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
			)
		);
		if ( empty( $ids ) ) {
			break;
		}

		foreach ( $ids as $gid ) {
			$gallery = mankai_portal_get_gallery( absint( $gid ) );
			if ( is_array( $gallery ) ) {
				$out[] = $gallery;
			}
		}

		if ( count( $ids ) < $batch ) {
			break;
		}
		$offset += $batch;
	}

	return $out;
}
/**
 * Staff gallery-edit preview URL/srcset for a sharp masonry tile (not the 150px WP thumbnail).
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $fallback      Optional fallback URL.
 * @return array{src:string,srcset:string,sizes:string}
 */
function mankai_portal_gallery_staff_preview( $attachment_id, $fallback = '' ) {
	$attachment_id = absint( $attachment_id );
	$fallback      = esc_url_raw( (string) $fallback );
	$out           = array(
		'src'    => $fallback,
		'srcset' => '',
		'sizes'  => '(max-width: 960px) 50vw, (max-width: 1400px) 33vw, 25vw',
	);

	if ( ! $attachment_id ) {
		return $out;
	}

	$src = null;
	foreach ( array( 'medium_large', 'large', 'medium' ) as $size ) {
		$candidate = wp_get_attachment_image_src( $attachment_id, $size );
		if ( $candidate && ! empty( $candidate[0] ) ) {
			$src = $candidate;
			break;
		}
	}
	if ( ! $src ) {
		$full = wp_get_attachment_url( $attachment_id );
		if ( $full ) {
			$out['src'] = $full;
		}
		return $out;
	}

	$out['src'] = $src[0];
	$srcset     = wp_get_attachment_image_srcset( $attachment_id, 'medium_large' );
	if ( ! $srcset ) {
		$srcset = wp_get_attachment_image_srcset( $attachment_id, 'large' );
	}
	if ( $srcset ) {
		$out['srcset'] = $srcset;
	}

	return $out;
}

/**
 * Public image-row shape for get/save. Keeps blob-only rows (attachment_id null, never 0).
 *
 * @param mixed $img Raw row.
 * @return array<string,mixed>|null
 */
function mankai_portal_public_gallery_image_row( $img ) {
	if ( ! is_array( $img ) ) {
		return null;
	}
	$att  = function_exists( 'mankai_gallery_optional_positive_id' )
		? mankai_gallery_optional_positive_id( $img['attachment_id'] ?? null )
		: ( ! empty( $img['attachment_id'] ) ? absint( $img['attachment_id'] ) : null );
	$blob = function_exists( 'mankai_gallery_optional_positive_id' )
		? mankai_gallery_optional_positive_id( $img['blob_id'] ?? null )
		: ( ! empty( $img['blob_id'] ) ? absint( $img['blob_id'] ) : null );
	if ( ! $att && ! $blob ) {
		return null;
	}
	$out = array(
		'attachment_id'       => $att,
		'original_url'        => esc_url_raw( (string) ( $img['original_url'] ?? '' ) ),
		'watermarked_url'     => esc_url_raw( (string) ( $img['watermarked_url'] ?? '' ) ),
		'thumbnail_url'       => esc_url_raw( (string) ( $img['thumbnail_url'] ?? '' ) ),
		'filename'            => sanitize_text_field( (string) ( $img['filename'] ?? '' ) ),
		'sort_order'          => absint( $img['sort_order'] ?? 0 ),
		'client_selected'     => ! empty( $img['client_selected'] ) ? 1 : 0,
		'client_notes'        => sanitize_textarea_field( (string) ( $img['client_notes'] ?? '' ) ),
		'print_sizes_ordered' => is_array( $img['print_sizes_ordered'] ?? null ) ? $img['print_sizes_ordered'] : array(),
	);
	if ( $blob ) {
		$out['blob_id'] = $blob;
	}
	return $out;
}

/**
 * Return the gallery_images repeater for a gallery.
 * Each item is a decoded associative array.
 *
 * @param int $gallery_id Gallery post ID.
 * @return array
 */
function mankai_portal_get_gallery_images( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return array();
	}

	// SCALE-001 dual-read: once migrated, read from the indexed child table instead of the
	// serialized meta blob. Falls back to legacy meta for un-migrated galleries.
	require_once __DIR__ . '/storage.php';
	if ( function_exists( 'mankai_gallery_is_migrated' ) && mankai_gallery_is_migrated( $gallery_id ) ) {
		$rows = mankai_gallery_images_get_all_from_table( $gallery_id );
		return array_values( array_filter( array_map( 'mankai_portal_public_gallery_image_row', $rows ) ) );
	}

	$raw = get_post_meta( $gallery_id, 'mankai_gallery_images', true );
	if ( ! is_array( $raw ) ) {
		return array();
	}

	return array_values( array_filter( array_map( 'mankai_portal_public_gallery_image_row', $raw ) ) );
}

/**
 * Save the gallery_images repeater for a gallery.
 *
 * @param int   $gallery_id Gallery post ID.
 * @param array $images     Already-normalised image rows.
 * @return bool
 */
function mankai_portal_save_gallery_images( $gallery_id, $images ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}

	$clean = array();
	foreach ( $images as $img ) {
		$row = mankai_portal_public_gallery_image_row( $img );
		if ( ! $row ) {
			continue;
		}
		$row['filename'] = sanitize_file_name( (string) ( $row['filename'] ?? '' ) );
		$clean[]         = $row;
	}

	// Sort by sort_order.
	usort(
		$clean,
		function ( $a, $b ) {
			return $a['sort_order'] <=> $b['sort_order'];
		}
	);

	update_post_meta( $gallery_id, 'mankai_gallery_images', $clean );

	// SCALE-001 dual-write: keep the indexed table in sync for migrated galleries so
	// dual-read stays consistent. Legacy meta remains the rollback source of truth.
	require_once __DIR__ . '/storage.php';
	if ( function_exists( 'mankai_gallery_is_migrated' ) && mankai_gallery_is_migrated( $gallery_id ) ) {
		mankai_gallery_sync_from_array( $gallery_id, $clean );
	} elseif ( function_exists( 'mankai_gallery_upsert_image_row' ) ) {
		foreach ( $clean as $row ) {
			if ( ! empty( $row['blob_id'] ) ) {
				mankai_gallery_upsert_image_row( $gallery_id, $row );
			}
		}
	}

	return true;
}


// ── Watermark Settings Helpers ────────────────────────────────

if ( ! defined( 'MANKAI_PORTAL_OPT_WATERMARK' ) ) {
	define( 'MANKAI_PORTAL_OPT_WATERMARK', 'mankai_portal_watermark_settings' );
}

/**
 * Get watermark settings from the options table.
 *
 * @return array {
 *     attachment_id   int     Media library attachment ID for the watermark PNG.
 *     position        string  center|bottom-right|bottom-left|tiled
 *     opacity         int     0-100
 *     size_percent    int     10-100 (% of base image width)
 * }
 */
function mankai_portal_get_watermark_settings() {
	$defaults = array(
		'attachment_id' => 0,
		'position'      => 'center',
		'opacity'       => 50,
		'size_percent'  => 40,
		'tile_angle'    => -30,
		'tile_spacing'  => 15,
	);

	$saved = get_option( MANKAI_PORTAL_OPT_WATERMARK, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	if ( function_exists( 'wp_parse_args' ) ) {
		return wp_parse_args( $saved, $defaults );
	}
	return array_merge( $defaults, $saved );
}

/**
 * Save watermark settings.
 *
 * @param array $data  Raw POST data.
 * @return bool
 */
function mankai_portal_save_watermark_settings( $data ) {
	$valid_positions = array( 'center', 'bottom-right', 'bottom-left', 'bottom-center', 'top-right', 'top-left', 'top-center', 'tiled' );
	$clean           = array(
		// A newly chosen image this server can't use is refused; the one in use stays (watermark-serve.php).
		'attachment_id' => mankai_gallery_wm_accept_mark( absint( $data['attachment_id'] ?? 0 ) ),
		'position'      => in_array( $data['position'] ?? '', $valid_positions, true ) ? $data['position'] : 'center',
		'opacity'       => max( 0, min( 100, absint( $data['opacity'] ?? 50 ) ) ),
		'size_percent'  => max( 5, min( 100, absint( $data['size_percent'] ?? 40 ) ) ),
		'tile_angle'    => max( -45, min( 45, (int) ( $data['tile_angle'] ?? -30 ) ) ),
		'tile_spacing'  => max( 5, min( 40, absint( $data['tile_spacing'] ?? 15 ) ) ),
	);

	return update_option( MANKAI_PORTAL_OPT_WATERMARK, $clean, false );
}


// ── Watermark Generation Engine ───────────────────────────────

/**
 * Get the directory path and URL for watermarked gallery images.
 * Creates the directory if it does not exist.
 *
 * @return array{path:string, url:string}
 */
function mankai_portal_get_watermark_dir() {
	// LB-001: confidential gallery watermarks live in the private folder (in the plugin's uploads
	// folder, behind its deny files and random name), never in a public uploads path.
	if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) && function_exists( 'mankai_private_media_storage_root' ) ) {
		mankai_private_media_ensure_protected_dir();
		$root = (string) mankai_private_media_storage_root();
		if ( '' !== $root ) {
			$path = trailingslashit( $root ) . 'gallery-watermarks';
			if ( ! is_dir( $path ) ) {
				mankai_private_media_mkdir( $path );
			}
			mankai_private_media_write_index_guard( $path );
			return array(
				'path' => $path,
				'url'  => '', // Intentionally not HTTP-addressable.
			);
		}
	}

	// Legacy fallback (should not apply when private-media is loaded): uploads cache + deny rules.
	$upload = wp_upload_dir();
	$path   = trailingslashit( $upload['basedir'] ) . 'cp-gallery-watermarked';
	$url    = trailingslashit( $upload['baseurl'] ) . 'cp-gallery-watermarked';

	if ( ! is_dir( $path ) ) {
		mankai_private_media_mkdir( $path );
	}

	if ( is_dir( $path ) ) {
		if ( ! file_exists( $path . '/index.php' ) ) {
			file_put_contents( $path . '/index.php', '<?php // Silence is golden.' );
		}
		if ( ! file_exists( $path . '/.htaccess' ) ) {
			$htaccess = "# MEDIA-001/LB-001: protected watermark cache - no direct HTTP access.\n"
				. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";
			file_put_contents( $path . '/.htaccess', $htaccess );
		}
	}

	return array(
		'path' => $path,
		'url'  => $url,
	);
}

/**
 * Absolute path of the legacy public watermark cache (uploads/cp-gallery-watermarked).
 *
 * @return string
 */
function mankai_portal_get_legacy_public_watermark_dir() {
	$upload = wp_upload_dir();
	$base   = isset( $upload['basedir'] ) ? trailingslashit( (string) $upload['basedir'] ) : '';
	return $base ? ( $base . 'cp-gallery-watermarked' ) : '';
}

/**
 * MEDIA-001: opaque, non-enumerable basename for a gallery watermark derivative.
 *
 * The old scheme (`g{gid}-a{att}-wm.ext`) let anyone guess the cache URL. This derives a
 * deterministic HMAC name so cache hits still work, but the path cannot be enumerated
 * without the site salt. This is defense in depth on top of the directory deny rule (for
 * servers that do not honor .htaccess).
 *
 * @param int    $gallery_id    Gallery post ID.
 * @param int    $attachment_id Attachment post ID.
 * @param string $ext Lowercase extension without dot.
 * @return string
 */
function mankai_portal_watermark_output_basename( $gallery_id, $attachment_id, $ext ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$ext           = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $ext ) );
	if ( '' === $ext ) {
		$ext = 'jpg';
	}
	$hash = substr( hash_hmac( 'sha256', 'g' . $gallery_id . '-a' . $attachment_id, wp_salt( 'cp_gallery_wm' ) ), 0, 32 );
	return 'wm-' . $hash . '.' . $ext;
}

/**
 * Detect available image processing driver.
 *
 * @return string  'gd' | 'imagick' | 'none'
 */
function mankai_portal_watermark_get_driver() {
	if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
		return 'imagick';
	}
	if ( extension_loaded( 'gd' ) && function_exists( 'imagecopyresampled' ) ) {
		return 'gd';
	}
	return 'none';
}

/**
 * Apply watermark using GD.
 *
 * @param string $source_path Absolute path of the source image.
 * @param string $wm_path     Absolute path of the watermark image.
 * @param string $out_path    Absolute path to write the watermarked file.
 * @param array  $wm_settings Watermark opacity, size, and position.
 * @param int    $base_w      Base image width in pixels.
 * @param int    $base_h      Base image height in pixels.
 * @return bool
 */
function mankai_portal_watermark_apply_gd( $source_path, $wm_path, $out_path, $wm_settings, $base_w, $base_h ) {
	$ext = strtolower( pathinfo( $source_path, PATHINFO_EXTENSION ) );

	$base_img = null;
	switch ( $ext ) {
		case 'jpg':
		case 'jpeg':
			$base_img = @imagecreatefromjpeg( $source_path );
			break;
		case 'png':
			$base_img = @imagecreatefrompng( $source_path );
			break;
		case 'webp':
			$base_img = function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $source_path ) : null;
			break;
	}

	if ( ! $base_img ) {
		return false;
	}

	$wm_raw = mankai_gallery_wm_gd_open( $wm_path ); // Any image GD reads, not only PNG (watermark-serve.php).
	if ( ! $wm_raw ) {
		imagedestroy( $base_img );
		return false;
	}

	$opacity      = max( 0, min( 100, (int) $wm_settings['opacity'] ) );
	$size_percent = max( 5, min( 100, (int) $wm_settings['size_percent'] ) );
	$position     = (string) $wm_settings['position'];

	$wm_src_w = imagesx( $wm_raw );
	$wm_src_h = imagesy( $wm_raw );

	// Scale watermark to desired size relative to base image width.
	$wm_w = (int) round( $base_w * $size_percent / 100 );
	$wm_h = (int) round( $wm_src_h * ( $wm_w / $wm_src_w ) );

	$wm_img = imagecreatetruecolor( $wm_w, $wm_h );
	imagealphablending( $wm_img, false );
	imagesavealpha( $wm_img, true );
	$transparent = imagecolorallocatealpha( $wm_img, 0, 0, 0, 127 );
	imagefill( $wm_img, 0, 0, $transparent );
	imagecopyresampled( $wm_img, $wm_raw, 0, 0, 0, 0, $wm_w, $wm_h, $wm_src_w, $wm_src_h );
	imagedestroy( $wm_raw );

	// Apply opacity to watermark (GD doesn't natively support image opacity; adjust alpha).
	$wm_with_opacity = mankai_portal_gd_apply_opacity( $wm_img, $opacity );
	imagedestroy( $wm_img );

	if ( 'tiled' === $position ) {
		$tile_angle   = isset( $wm_settings['tile_angle'] ) ? (int) $wm_settings['tile_angle'] : -30;
		$tile_spacing = max( 5, isset( $wm_settings['tile_spacing'] ) ? (int) $wm_settings['tile_spacing'] : 15 );
		$gap_x        = (int) round( $base_w * $tile_spacing / 100 );
		$gap_y        = (int) round( $base_h * $tile_spacing / 100 );
		imagealphablending( $base_img, true );

		if ( 0 !== $tile_angle && function_exists( 'imagerotate' ) ) {
			$rotated = imagerotate( $wm_with_opacity, $tile_angle, imagecolorallocatealpha( $wm_with_opacity, 0, 0, 0, 127 ) );
			if ( $rotated ) {
				imagesavealpha( $rotated, true );
				$rot_w     = imagesx( $rotated );
				$rot_h     = imagesy( $rotated );
				$overshoot = max( $rot_w, $rot_h );
				for ( $x = -$overshoot; $x < $base_w + $overshoot; $x += $rot_w + $gap_x ) {
					for ( $y = -$overshoot; $y < $base_h + $overshoot; $y += $rot_h + $gap_y ) {
						imagecopy( $base_img, $rotated, $x, $y, 0, 0, $rot_w, $rot_h );
					}
				}
				imagedestroy( $rotated );
			}
		} else {
			for ( $x = 0; $x < $base_w; $x += $wm_w + $gap_x ) {
				for ( $y = 0; $y < $base_h; $y += $wm_h + $gap_y ) {
					imagecopy( $base_img, $wm_with_opacity, $x, $y, 0, 0, $wm_w, $wm_h );
				}
			}
		}
	} else {
		list( $dst_x, $dst_y ) = mankai_portal_watermark_calc_position( $position, $base_w, $base_h, $wm_w, $wm_h );
		imagealphablending( $base_img, true );
		imagecopy( $base_img, $wm_with_opacity, $dst_x, $dst_y, 0, 0, $wm_w, $wm_h );
	}

	imagedestroy( $wm_with_opacity );

	// Save output.
	$saved = false;
	switch ( $ext ) {
		case 'jpg':
		case 'jpeg':
			$saved = imagejpeg( $base_img, $out_path, 82 );
			break;
		case 'png':
			imagesavealpha( $base_img, true );
			$saved = imagepng( $base_img, $out_path, 7 );
			break;
		case 'webp':
			$saved = function_exists( 'imagewebp' ) ? imagewebp( $base_img, $out_path, 90 ) : false;
			break;
	}

	imagedestroy( $base_img );
	return (bool) $saved;
}

/**
 * Return a copy of a GD image resource with adjusted alpha opacity.
 *
 * @param resource $img      GD image (will not be destroyed here).
 * @param int      $opacity  0–100.
 * @return resource
 */
function mankai_portal_gd_apply_opacity( $img, $opacity ) {
	$w   = imagesx( $img );
	$h   = imagesy( $img );
	$out = imagecreatetruecolor( $w, $h );
	imagealphablending( $out, false );
	imagesavealpha( $out, true );

	if ( 100 === $opacity ) {
		imagecopy( $out, $img, 0, 0, 0, 0, $w, $h );
		return $out;
	}

	$factor      = ( 100 - $opacity ) / 100;
	$color_cache = array();

	for ( $y = 0; $y < $h; $y++ ) {
		for ( $x = 0; $x < $w; $x++ ) {
			$rgba = imagecolorat( $img, $x, $y );
			if ( isset( $color_cache[ $rgba ] ) ) {
				imagesetpixel( $out, $x, $y, $color_cache[ $rgba ] );
				continue;
			}
			$src_a                = ( $rgba >> 24 ) & 0x7F;
			$new_a                = (int) round( $src_a + ( 127 - $src_a ) * $factor );
			$new_a                = max( 0, min( 127, $new_a ) );
			$r                    = ( $rgba >> 16 ) & 0xFF;
			$g                    = ( $rgba >> 8 ) & 0xFF;
			$b                    = $rgba & 0xFF;
			$color                = imagecolorallocatealpha( $out, $r, $g, $b, $new_a );
			$color_cache[ $rgba ] = $color;
			imagesetpixel( $out, $x, $y, $color );
		}
	}

	return $out;
}

/**
 * Apply watermark using Imagick.
 *
 * @param string $source_path Absolute path of the source image.
 * @param string $wm_path     Absolute path of the watermark image.
 * @param string $out_path    Absolute path to write the watermarked file.
 * @param array  $wm_settings Watermark opacity, size, and position.
 * @param int    $base_w      Base image width in pixels.
 * @param int    $base_h      Base image height in pixels.
 * @return bool
 */
function mankai_portal_watermark_apply_imagick( $source_path, $wm_path, $out_path, $wm_settings, $base_w, $base_h ) {
	try {
		$opacity      = max( 0, min( 100, (int) $wm_settings['opacity'] ) );
		$size_percent = max( 5, min( 100, (int) $wm_settings['size_percent'] ) );
		$position     = (string) $wm_settings['position'];

		$base = new Imagick( $source_path );
		$wm   = new Imagick( $wm_path );

		$wm_w = (int) round( $base_w * $size_percent / 100 );
		$wm_h = (int) round( $wm->getImageHeight() * ( $wm_w / $wm->getImageWidth() ) );
		$wm->resizeImage( $wm_w, $wm_h, Imagick::FILTER_LANCZOS, 1 );
		$wm->evaluateImage( Imagick::EVALUATE_MULTIPLY, $opacity / 100, Imagick::CHANNEL_ALPHA );

		if ( 'tiled' === $position ) {
			$tile_angle   = isset( $wm_settings['tile_angle'] ) ? (int) $wm_settings['tile_angle'] : -30;
			$tile_spacing = max( 5, isset( $wm_settings['tile_spacing'] ) ? (int) $wm_settings['tile_spacing'] : 15 );
			$gap_x        = (int) round( $base_w * $tile_spacing / 100 );
			$gap_y        = (int) round( $base_h * $tile_spacing / 100 );

			if ( 0 !== $tile_angle ) {
				$wm->rotateImage( new ImagickPixel( 'transparent' ), $tile_angle );
			}
			$rot_w     = $wm->getImageWidth();
			$rot_h     = $wm->getImageHeight();
			$overshoot = max( $rot_w, $rot_h );
			for ( $x = -$overshoot; $x < $base_w + $overshoot; $x += $rot_w + $gap_x ) {
				for ( $y = -$overshoot; $y < $base_h + $overshoot; $y += $rot_h + $gap_y ) {
					$base->compositeImage( $wm, Imagick::COMPOSITE_OVER, $x, $y );
				}
			}
		} else {
			list( $dst_x, $dst_y ) = mankai_portal_watermark_calc_position( $position, $base_w, $base_h, $wm_w, $wm_h );
			$base->compositeImage( $wm, Imagick::COMPOSITE_OVER, $dst_x, $dst_y );
		}

		$base->writeImage( $out_path );
		$base->clear();
		$wm->clear();
		return true;

	} catch ( Exception $e ) {
		mankai_log( 'Mankai CRM watermark error: ' . $e->getMessage() );
		return false;
	}
}

/**
 * Calculates where to place a watermark on a base image.
 *
 * Edge positions are inset by a margin of 3% of the shorter side of the base
 * image. Any position that is not listed falls back to center.
 *
 * @param string $position Position slug (center, top-left, top-center, top-right, bottom-left, bottom-center or bottom-right).
 * @param int    $base_w   Base image width in pixels.
 * @param int    $base_h   Base image height in pixels.
 * @param int    $wm_w     Watermark width in pixels.
 * @param int    $wm_h     Watermark height in pixels.
 * @return int[] The x and y pixel coordinates of the watermark's top-left corner, in that order.
 */
function mankai_portal_watermark_calc_position( $position, $base_w, $base_h, $wm_w, $wm_h ) {
	$margin = (int) round( min( $base_w, $base_h ) * 0.03 );

	switch ( $position ) {
		case 'bottom-right':
			return array( $base_w - $wm_w - $margin, $base_h - $wm_h - $margin );
		case 'bottom-left':
			return array( $margin, $base_h - $wm_h - $margin );
		case 'bottom-center':
			return array( (int) round( ( $base_w - $wm_w ) / 2 ), $base_h - $wm_h - $margin );
		case 'top-right':
			return array( $base_w - $wm_w - $margin, $margin );
		case 'top-left':
			return array( $margin, $margin );
		case 'top-center':
			return array( (int) round( ( $base_w - $wm_w ) / 2 ), $margin );
		case 'center':
		default:
			return array( (int) round( ( $base_w - $wm_w ) / 2 ), (int) round( ( $base_h - $wm_h ) / 2 ) );
	}
}

/**
 * Delete the cached watermarked file for an image.
 * Called when the watermark settings change.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $attachment_id Attachment post ID.
 * @return bool
 */
function mankai_portal_delete_watermarked_cache( $gallery_id, $attachment_id ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$dir           = mankai_portal_get_watermark_dir();

	$possible_exts = array( 'jpg', 'jpeg', 'png', 'webp', 'gif' );
	$deleted       = false;

	$legacy = function_exists( 'mankai_portal_get_legacy_public_watermark_dir' ) ? mankai_portal_get_legacy_public_watermark_dir() : '';
	foreach ( $possible_exts as $ext ) {
		// New opaque name and legacy predictable name (clean up both on cache invalidation).
		$candidates = array(
			trailingslashit( $dir['path'] ) . mankai_portal_watermark_output_basename( $gallery_id, $attachment_id, $ext ),
			trailingslashit( $dir['path'] ) . 'g' . $gallery_id . '-a' . $attachment_id . '-wm.' . $ext,
		);
		if ( $legacy ) {
			$candidates[] = trailingslashit( $legacy ) . mankai_portal_watermark_output_basename( $gallery_id, $attachment_id, $ext );
			$candidates[] = trailingslashit( $legacy ) . 'g' . $gallery_id . '-a' . $attachment_id . '-wm.' . $ext;
		}
		foreach ( $candidates as $path ) {
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
				$deleted = true;
			}
		}
	}

	return $deleted;
}

add_action( 'wp_ajax_mankai_portal_gallery_reorder', 'mankai_portal_ajax_gallery_reorder' );
/**
 * Saves a gallery's image sort order from a reorder request.
 *
 * @return void Exits with a JSON success or error response.
 */
function mankai_portal_ajax_gallery_reorder() {
	check_ajax_referer( 'mankai_portal_gallery_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
	}

	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$raw_order  = isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? map_deep( wp_unslash( $_POST['order'] ), 'sanitize_text_field' ) : array();
	$tokens     = array();
	foreach ( $raw_order as $token ) {
		$tokens[] = sanitize_text_field( (string) $token );
	}

	if ( ! $gallery_id || empty( $tokens ) || ! mankai_portal_get_gallery( $gallery_id ) ) { // Only a gallery's own list is ever written.
		wp_send_json_error( array( 'message' => 'Invalid parameters.' ) );
	}

	if ( ! function_exists( 'mankai_portal_gallery_apply_reorder' ) || ! mankai_portal_gallery_apply_reorder( $gallery_id, $tokens ) ) {
		wp_send_json_error( array( 'message' => 'Invalid parameters.' ) );
	}

	wp_send_json_success( array( 'message' => 'Order saved.' ) );
}

add_action( 'wp_ajax_mankai_portal_gallery_remove_image', 'mankai_portal_ajax_gallery_remove_image' );
/**
 * Removes one image from a gallery.
 *
 * @return void Exits with a JSON success or error response.
 */
function mankai_portal_ajax_gallery_remove_image() {
	check_ajax_referer( 'mankai_portal_gallery_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
	}

	$gallery_id    = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$attachment_id = absint( wp_unslash( $_POST['attachment_id'] ?? 0 ) );
	$blob_id       = absint( wp_unslash( $_POST['blob_id'] ?? 0 ) );

	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) || ! mankai_portal_get_gallery( $gallery_id ) ) { // Only a gallery's own list is ever written.
		wp_send_json_error( array( 'message' => 'Invalid parameters.' ) );
	}

	if ( ! mankai_portal_gallery_remove_image( $gallery_id, $attachment_id, $blob_id ) ) {
		wp_send_json_error( array( 'message' => 'Invalid parameters.' ) );
	}

	if ( function_exists( 'mankai_portal_gallery_clear_cover_if_removed' ) ) {
		mankai_portal_gallery_clear_cover_if_removed( $gallery_id, $attachment_id, $blob_id );
	}

	wp_send_json_success( mankai_gallery_remove_result( $gallery_id, $attachment_id, $blob_id ) ); // Kept or deleted, in words (proofs-actions.php).
}

add_action( 'wp_ajax_mankai_portal_gallery_set_cover', 'mankai_portal_ajax_gallery_set_cover' );
/**
 * Sets a gallery's cover image.
 *
 * @return void Exits with a JSON success or error response.
 */
function mankai_portal_ajax_gallery_set_cover() {
	check_ajax_referer( 'mankai_portal_gallery_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
	}

	$gallery_id    = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$attachment_id = absint( wp_unslash( $_POST['attachment_id'] ?? 0 ) );
	$blob_id       = absint( wp_unslash( $_POST['blob_id'] ?? 0 ) );

	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		wp_send_json_error( array( 'message' => 'Invalid parameters.' ) );
	}

	if ( ! function_exists( 'mankai_portal_gallery_apply_cover' ) ) {
		wp_send_json_error( array( 'message' => 'Cover helper missing.' ) );
	}

	$applied = mankai_portal_gallery_apply_cover( $gallery_id, $attachment_id, $blob_id );
	if ( ! $applied ) {
		wp_send_json_error( array( 'message' => 'Image is not in this gallery.' ) );
	}

	$url = '';
	$gal = mankai_portal_get_gallery( $gallery_id );
	if ( is_array( $gal ) ) {
		$gal['gallery_cover_image']   = (int) ( $applied['attachment_id'] ?? 0 );
		$gal['gallery_cover_blob_id'] = (int) ( $applied['blob_id'] ?? 0 );
		if ( function_exists( 'mankai_portal_gallery_cover_image_url' ) ) {
			$url = (string) mankai_portal_gallery_cover_image_url( $gallery_id, $gal, 'view', false, '' );
		}
	}
	if ( '' === $url && ! empty( $applied['attachment_id'] ) ) {
		$src = wp_get_attachment_image_src( (int) $applied['attachment_id'], 'large' );
		if ( ! $src ) {
			$src = wp_get_attachment_image_src( (int) $applied['attachment_id'], 'medium' );
		}
		$url = $src ? (string) $src[0] : '';
		if ( $url && function_exists( 'mankai_portal_gallery_url_is_public_upload' ) && mankai_portal_gallery_url_is_public_upload( $url ) && ! empty( $applied['blob_id'] ) ) {
			$url = '';
		}
	}

	wp_send_json_success(
		array(
			'attachment_id' => (int) ( $applied['attachment_id'] ?? 0 ),
			'blob_id'       => (int) ( $applied['blob_id'] ?? 0 ),
			'url'           => $url,
		)
	);
}

/*
 * AJAX: add photos to a gallery through the dedicated ingest pipeline (handler in
 * ingest.php).
 *
 * Removed (audit B4-07): cp_portal_ajax_gallery_add_images() and its
 * wp_ajax_cp_portal_gallery_add_images registration - the old wp.media attach path
 * this ingest replaced. Before deleting: the action name appeared only in its own
 * add_action; no .js file or PHP-rendered script posted it; no test, lazy-staff-map
 * entry or string callback named either symbol. Stored gallery images are untouched.
 */
add_action( 'wp_ajax_mankai_portal_gallery_ingest', 'mankai_portal_ajax_gallery_ingest' );

// ── Gallery Create / Update / Delete ─────────────────────────

/**
 * Creates a new gallery post and returns its ID.
 *
 * A session has exactly one gallery for its whole life. Proofing and delivery
 * are phases of that gallery, so nothing here creates a second one.
 *
 * @param array $data {
 *     Gallery fields for the new post.
 *
 *     @type int    $session_id     Session post ID the gallery belongs to. Optional.
 *     @type int    $client_user_id Client user ID. Taken from the session when omitted.
 *     @type string $gallery_title  Gallery title. Defaults to "Gallery for Session #<id>", or "New Gallery" with no session.
 *     @type string $gallery_status One of draft, published, delivered or archived. Defaults to draft.
 *     @type string $gallery_mode   soft_proof (client picks first) or standard (finals only). Defaults to soft_proof.
 * }
 * @return int|WP_Error New gallery post ID, or a WP_Error when the session already has a gallery or the post cannot be inserted.
 */
function mankai_portal_create_gallery( $data ) {
	$session_id = absint( $data['session_id'] ?? 0 );
	$client_uid = absint( $data['client_user_id'] ?? 0 );
	$title      = sanitize_text_field( (string) ( $data['gallery_title'] ?? '' ) );
	$status     = in_array( $data['gallery_status'] ?? '', array( 'draft', 'published', 'delivered', 'archived' ), true )
		? $data['gallery_status']
		: 'draft';
	// Proofing is the default: the client picks, then staff edit and deliver.
	$mode        = in_array( $data['gallery_mode'] ?? '', array( 'standard', 'soft_proof' ), true )
		? (string) $data['gallery_mode']
		: 'soft_proof';
	$wants_picks = ( 'soft_proof' === $mode );

	if ( ! $title ) {
		$title = $session_id ? 'Gallery for Session #' . $session_id : 'New Gallery';
	}

	// If client_user_id wasn't passed, try to derive from session.
	if ( ! $client_uid && $session_id ) {
		$client_uid = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	}

	// One gallery per session, for proofing and delivery alike.
	if ( $session_id ) {
		$existing_gal_id = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
		if ( $existing_gal_id && ! mankai_portal_get_gallery( $existing_gal_id ) ) {
			delete_post_meta( $session_id, 'mankai_gallery_id' );
			$existing_gal_id = 0;
		}
		if ( $existing_gal_id ) {
			return new WP_Error(
				'duplicate_gallery',
				sprintf(
					'This session already has a gallery (ID %d). Upload the edited files to that gallery and deliver it - a session only ever has one.',
					$existing_gal_id
				)
			);
		}
	}

	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_GALLERY_CPT,
			'post_title'  => $title,
			'post_status' => 'publish', // Always publish in WP; visibility controlled by gallery_status meta.
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	update_post_meta( $post_id, 'mankai_session_id', $session_id );
	update_post_meta( $post_id, 'mankai_client_user_id', $client_uid );
	update_post_meta( $post_id, 'mankai_gallery_status', $status );
	update_post_meta( $post_id, 'mankai_gallery_mode', $mode );
	update_post_meta( $post_id, 'mankai_watermark_enabled', 1 );
	update_post_meta( $post_id, 'mankai_protection_enabled', 1 );
	update_post_meta( $post_id, 'mankai_selection_enabled', $wants_picks ? 1 : 0 );
	update_post_meta( $post_id, 'mankai_selection_limit', 0 );
	update_post_meta( $post_id, 'mankai_print_ordering_enabled', 0 );
	update_post_meta( $post_id, 'mankai_created_at', current_time( 'mysql' ) );

	// Link back to session.
	if ( $session_id ) {
		update_post_meta( $session_id, 'mankai_gallery_id', $post_id );
	}

	do_action( 'mankai_portal_gallery_created', $post_id, $data );

	return $post_id;
}

/**
 * Nonce'd admin-post URL that creates a session's gallery immediately - no
 * title/mode prompt. Empty for a non-session id or a user who cannot create
 * galleries (same gate as the create handler: manage_options).
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_session_create_gallery_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return '';
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=mankai_session_create_gallery&session_id=' . $session_id ),
		'mankai_session_create_gallery_' . $session_id
	);
}

/**
 * Admin-post handler behind the session view's "Create gallery" button.
 *
 * Replaces the old add-gallery slide-over: no title / "how does this start?"
 * prompt. Creates the gallery straight away - proofing mode, unpublished,
 * title auto-generated from the session - and lands on its editor. A session
 * that already has a live gallery just goes to that gallery's editor instead
 * of trying (and failing) to make a second one.
 *
 * @return void
 */
function mankai_portal_admin_post_session_create_gallery() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}

	$session_id = isset( $_GET['session_id'] ) ? absint( wp_unslash( $_GET['session_id'] ) ) : 0;
	if ( ! $session_id ) {
		wp_die( esc_html__( 'Invalid session.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}

	check_admin_referer( 'mankai_session_create_gallery_' . $session_id );

	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		wp_die( esc_html__( 'Invalid session.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}

	// Already has a live gallery - go straight there instead of creating a second one
	// (mankai_portal_create_gallery() would refuse with a duplicate_gallery error anyway).
	$existing_gal_id = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $existing_gal_id && ! mankai_portal_get_gallery( $existing_gal_id ) ) {
		delete_post_meta( $session_id, 'mankai_gallery_id' );
		$existing_gal_id = 0;
	}
	if ( $existing_gal_id ) {
		$gal_args = array( 'cp_edit_gallery' => $existing_gal_id );
		if ( function_exists( 'mankai_admin_portal_merge_continuity_args' ) ) {
			$gal_args = mankai_admin_portal_merge_continuity_args( $gal_args, 'session', $session_id );
		}
		wp_safe_redirect( mankai_admin_portal_url( 'galleries', $gal_args ) );
		exit;
	}

	$auto_title = get_the_title( $session_id );
	/* translators: %s: session title. */
	$auto_title = $auto_title ? sprintf( __( 'Gallery - %s', 'mankai-crm' ), $auto_title ) : '';

	// Buffer output to catch stray warnings from other plugins' save_post hooks
	// (mirrors mankai_portal_maybe_handle_gallery_create_redirect()).
	ob_start();
	$result = mankai_portal_create_gallery(
		array(
			'session_id'     => $session_id,
			'gallery_title'  => $auto_title,
			'gallery_mode'   => 'soft_proof',
			'gallery_status' => 'draft',
		)
	);
	ob_end_clean();

	if ( is_wp_error( $result ) ) {
		$fail_args = array(
			'cp_session_id'    => $session_id,
			'cp_native_notice' => 'session_gallery_create_error',
		);
		wp_safe_redirect( mankai_admin_portal_url( 'sessions', $fail_args ) );
		exit;
	}

	$gal_args = array(
		'cp_edit_gallery'    => $result,
		'cp_gallery_created' => '1',
	);
	if ( function_exists( 'mankai_admin_portal_merge_continuity_args' ) ) {
		$gal_args = mankai_admin_portal_merge_continuity_args( $gal_args, 'session', $session_id );
	}
	wp_safe_redirect( mankai_admin_portal_url( 'galleries', $gal_args ) );
	exit;
}
add_action( 'admin_post_mankai_session_create_gallery', 'mankai_portal_admin_post_session_create_gallery' );

/**
 * Publish a gallery - updates gallery_status and records published_at.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool
 */
function mankai_portal_publish_gallery( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}

	update_post_meta( $gallery_id, 'mankai_gallery_status', 'published' );
	update_post_meta( $gallery_id, 'mankai_published_at', current_time( 'mysql' ) );

	do_action( 'mankai_portal_gallery_published', $gallery_id );

	return true;
}

/**
 * Copy shown when staff try to deliver a selection gallery before the client submits.
 *
 * @return string
 */
function mankai_portal_gallery_selections_pending_deliver_message() {
	return __( 'The client has not submitted their selections yet. Wait until they submit for edits before delivering this gallery.', 'mankai-crm' );
}

/**
 * Record a client selection submission.
 *
 * Submitting never delivers. It freezes the client's picks and hands the
 * gallery back to staff, who deliver once the edited files are uploaded.
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param int                  $user_id    Client user ID.
 * @param array<string, mixed> $opts       Optional. `extras_paid` => true records the extras payment.
 * @return bool True when this call recorded the submission, false when already submitted.
 */
function mankai_portal_gallery_mark_selections_submitted( $gallery_id, $user_id = 0, $opts = array() ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}

	$already = (bool) get_post_meta( $gallery_id, 'mankai_selections_submitted', true );

	if ( ! $already ) {
		update_post_meta( $gallery_id, 'mankai_selections_submitted', 1 );
		update_post_meta( $gallery_id, 'mankai_selections_submitted_at', current_time( 'mysql' ) );
	}

	if ( ! empty( $opts['extras_paid'] ) && ! get_post_meta( $gallery_id, 'mankai_selections_extras_paid', true ) ) {
		update_post_meta( $gallery_id, 'mankai_selections_extras_paid', 1 );
		update_post_meta( $gallery_id, 'mankai_selections_extras_paid_at', current_time( 'mysql' ) );
	}

	mankai_portal_gallery_lock_selections_if_settled( $gallery_id );

	if ( ! $already ) {
		do_action( 'mankai_portal_gallery_selections_submitted', $gallery_id, absint( $user_id ) );
	}

	return ! $already;
}

/**
 * Freeze the client's picks once nothing is still owed on extras.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool Whether selections are locked after this call.
 */
function mankai_portal_gallery_lock_selections_if_settled( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return false;
	}
	if ( get_post_meta( $gallery_id, 'mankai_selections_locked', true ) ) {
		return true;
	}
	if ( ! get_post_meta( $gallery_id, 'mankai_selections_submitted', true ) ) {
		return false;
	}

	// Free extras owe nothing, so they never hold the gallery open (client-picks.php).
	$picked = count( array_filter( array_column( (array) mankai_portal_get_gallery_images( $gallery_id ), 'client_selected' ) ) );
	if ( mankai_portal_gallery_extras_owed( mankai_portal_get_gallery( $gallery_id ), $picked ) > 0 ) {
		return false;
	}

	update_post_meta( $gallery_id, 'mankai_selections_locked', 1 );
	mankai_gallery_pick_record_write( $gallery_id ); // What they picked from and what they picked, kept apart from the photos (pick-record.php).

	return true;
}

/**
 * Whether this gallery asks the client to choose photos before it can be delivered.
 *
 * A proofing gallery always asks, even if the selections toggle was switched
 * off after the fact. Switching the gallery to "finished photos only" is the
 * one deliberate way to opt out.
 *
 * @param int|array<string, mixed> $gallery Gallery ID or gallery record.
 * @return bool
 */
function mankai_portal_gallery_needs_client_selections( $gallery ) {
	if ( is_array( $gallery ) ) {
		$gallery_id   = absint( $gallery['ID'] ?? 0 );
		$selection_on = ! empty( $gallery['selection_enabled'] );
		$mode         = (string) ( $gallery['gallery_mode'] ?? '' );
	} else {
		$gallery_id   = absint( $gallery );
		$selection_on = $gallery_id ? (bool) get_post_meta( $gallery_id, 'mankai_selection_enabled', true ) : false;
		$mode         = $gallery_id ? (string) get_post_meta( $gallery_id, 'mankai_gallery_mode', true ) : '';
	}

	if ( ! $gallery_id ) {
		return false;
	}

	return ( $selection_on || 'soft_proof' === $mode );
}

/**
 * How many images the client has chosen in this gallery.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int
 */
function mankai_portal_gallery_selected_image_count( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return 0;
	}

	$count = 0;
	foreach ( (array) mankai_portal_get_gallery_images( $gallery_id ) as $img ) {
		if ( ! empty( $img['client_selected'] ) ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Whether this gallery requires the client to submit selections before staff can deliver.
 *
 * True until the client has both submitted and actually chosen something. Picks that are in stay
 * in: removing the picked proofs to make room for the finished files never blocks delivery again.
 *
 * @param int|array<string, mixed> $gallery Gallery ID or gallery record.
 * @return bool
 */
function mankai_portal_gallery_requires_selection_submit_before_deliver( $gallery ) {
	$gallery_id = is_array( $gallery ) ? absint( $gallery['ID'] ?? 0 ) : absint( $gallery );

	if ( ! $gallery_id || ! mankai_portal_gallery_needs_client_selections( $gallery ) ) {
		return false;
	}

	if ( ! get_post_meta( $gallery_id, 'mankai_selections_submitted', true ) ) {
		return true;
	}

	// Submitted, but nothing chosen: there is still nothing to edit or deliver.
	return ! mankai_portal_gallery_picks_are_in( $gallery_id ) && mankai_portal_gallery_selected_image_count( $gallery_id ) < 1;
}

/**
 * Why staff cannot deliver this gallery, or true when delivery is allowed.
 *
 * @param int|array<string, mixed> $gallery Gallery ID or gallery record.
 * @param string                   $proofs  Whether its proofs come out first: 'remove', 'keep', or '' when nobody was asked (deliver-confirm.php).
 * @return true|WP_Error
 */
function mankai_portal_gallery_staff_deliver_block_reason( $gallery, $proofs = '' ) {
	if ( is_array( $gallery ) ) {
		$gallery_id = absint( $gallery['ID'] ?? 0 );
		$status     = (string) ( $gallery['gallery_status'] ?? '' );
		$record     = $gallery;
	} else {
		$gallery_id = absint( $gallery );
		$status     = $gallery_id ? (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ) : '';
		$record     = $gallery_id;
	}
	if ( ! $gallery_id ) {
		return new WP_Error( 'not_found', __( 'Gallery not found.', 'mankai-crm' ) );
	}
	if ( 'delivered' === $status ) {
		return new WP_Error( 'already_delivered', __( 'Gallery has already been delivered.', 'mankai-crm' ) );
	}
	if ( mankai_portal_gallery_requires_selection_submit_before_deliver( $record ) ) {
		return new WP_Error( 'selections_pending', mankai_portal_gallery_selections_pending_deliver_message() );
	}
	$block = function_exists( 'mankai_gallery_deliver_block' ) ? mankai_gallery_deliver_block( $gallery_id, (string) $proofs ) : null; // Nothing in it, or its proofs are still in and nobody has said whether they stay.

	return $block ? $block : true;
}

/**
 * Deliver a gallery: marks it and its session delivered, unlocks print ordering, switches the
 * watermark off and emails the client, in that order and before anything else runs. Nothing is
 * rebuilt here: previews are stamped or not when they are served (watermark-serve.php), so a big
 * gallery can't leave a delivery half done. Listeners (the closing date, workflows) run last.
 *
 * Selection-enabled galleries stay blocked until the client submits their picks.
 * There is no bypass: a gallery that asks for selections cannot be delivered
 * until those selections are in. Nor is a gallery with nothing in it, or one whose proofs are
 * still in it beside what was added since until someone says whether they stay (deliver-confirm.php).
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param array<string, mixed> $opts       'proofs' => 'remove' (take the proofs out first) or 'keep'; 'note' => a note for the email (send-note.php).
 * @return bool
 */
function mankai_portal_deliver_gallery( $gallery_id, $opts = array() ) {
	$gallery_id = absint( $gallery_id );
	$proofs     = is_array( $opts ) ? sanitize_key( (string) ( $opts['proofs'] ?? '' ) ) : '';
	if ( ! $gallery_id ) {
		return false;
	}

	if ( mankai_portal_gallery_requires_selection_submit_before_deliver( $gallery_id ) || ( function_exists( 'mankai_gallery_deliver_prepare' ) && ! mankai_gallery_deliver_prepare( $gallery_id, $proofs ) ) ) {
		return false;
	}

	update_post_meta( $gallery_id, 'mankai_gallery_status', 'delivered' );
	update_post_meta( $gallery_id, 'mankai_delivered_at', current_time( 'mysql' ) );
	update_post_meta( $gallery_id, 'mankai_print_ordering_enabled', 1 );
	update_post_meta( $gallery_id, 'mankai_watermark_enabled', 0 );

	$session_id = absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) );
	$user_id    = absint( get_post_meta( $gallery_id, 'mankai_client_user_id', true ) );
	if ( $session_id ) {
		update_post_meta( $session_id, 'mankai_delivered_at', current_time( 'mysql' ) );
		update_post_meta( $session_id, 'mankai_session_status', 'delivered' );
	}

	// Built-in notification: email the client, with the note the Deliver dialog was given (client-email.php).
	mankai_portal_send_delivery_notification( $gallery_id, $session_id, $user_id, is_array( $opts ) ? (string) ( $opts['note'] ?? '' ) : '' );

	do_action( 'mankai_portal_gallery_delivered', $gallery_id, $session_id, $user_id );

	return true;
}

/**
 * Delete a gallery, its private blob tree, and gallery table rows (G7).
 * Does not purge Media attachments. Does not touch print-order files.
 *
 * @param int $gallery_id Gallery post ID.
 * @return bool Whether it's gone: false for anything but a gallery, or when WordPress didn't delete it.
 */
function mankai_portal_delete_gallery( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id || get_post_type( $gallery_id ) !== ( defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery' ) ) { // Only ever a gallery: Select's bulk delete (bulk-delete.php) passes IDs from the request.
		return false;
	}

	// B5-19: the storage purge lives in cascade.php so `before_delete_post` runs the same cleanup
	// however a gallery goes (the editor's Delete, Select on the list, or outside the plugin). Calling
	// it here keeps the order explicit; it's idempotent, so the hook running it again is a no-op.
	if ( function_exists( 'mankai_portal_gallery_purge_for_deleted_post' ) ) {
		mankai_portal_gallery_purge_for_deleted_post( $gallery_id );
	}

	return (bool) wp_delete_post( $gallery_id, true );
}

/**
 * Generate a cryptographically random URL-safe token for public gallery access.
 *
 * @return string 32-char hex token.
 */
function mankai_portal_gallery_generate_public_token() {
	return bin2hex( random_bytes( 16 ) );
}

/**
 * Look up a gallery by its public token.
 *
 * @param string $token The gallery_public_token value.
 * @return int|false Gallery ID or false if not found.
 */
function mankai_portal_gallery_find_by_token( $token ) {
	$token = sanitize_text_field( $token );
	if ( ! $token || strlen( $token ) < 16 ) {
		return false;
	}

	// Audit A7-18: this runs an unindexed meta query on an UNAUTHENTICATED
	// request and was not rate-limited. The prior review's framing of the token
	// itself is disproved - bin2hex( random_bytes( 16 ) ) is 128 bits of CSPRNG
	// and WP_Query routes through $wpdb->prepare(), so it is neither
	// brute-forceable nor injectable, and an indexed B-tree lookup over a
	// network is not a timing oracle. The real exposure is the unthrottled
	// query cost. The budget is generous: a legitimate visitor hits this once
	// per page load, and a client sharing a gallery link may bring several
	// viewers from one NAT address.
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) && ! is_user_logged_in() ) {
		$token_limited = mankai_pi_rate_limit( 'gallery_token', array( mankai_pi_client_ip() ), 120, 300 );
		if ( is_wp_error( $token_limited ) ) {
			return false;
		}
	}

	$q = new WP_Query(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_key'       => 'mankai_gallery_public_token',
			'meta_value'     => $token,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	return ! empty( $q->posts ) ? (int) $q->posts[0] : false;
}

/**
 * Get the public URL for a gallery (if a public token is set).
 *
 * @param int $gallery_id Gallery post ID.
 * @return string|false URL or false if no public token.
 */
function mankai_portal_gallery_get_public_url( $gallery_id ) {
	$token = get_post_meta( absint( $gallery_id ), 'mankai_gallery_public_token', true );
	if ( ! $token ) {
		return false;
	}

	$base = function_exists( 'mankai_portal_get_portal_route_url' )
		? mankai_portal_get_portal_route_url( 'gallery_view' )
		: home_url( '/galleries/view/' );

	return add_query_arg(
		array(
			'gallery_id'       => absint( $gallery_id ),
			'cp_gallery_token' => $token,
		),
		$base
	);
}

/**
 * Create a public gallery token if one is missing.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string Token, or empty string on failure.
 */
function mankai_portal_gallery_ensure_public_token( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return '';
	}

	$token = (string) get_post_meta( $gallery_id, 'mankai_gallery_public_token', true );
	if ( '' !== $token ) {
		return $token;
	}

	$token = mankai_portal_gallery_generate_public_token();
	if ( '' === $token ) {
		return '';
	}

	update_post_meta( $gallery_id, 'mankai_gallery_public_token', $token );
	return $token;
}

/**
 * Whether a user is staff (may open Client view for any gallery).
 *
 * @param int $user_id User ID, or 0 for the current user.
 * @return bool
 */
function mankai_portal_gallery_user_is_staff( $user_id = 0 ) {
	$user_id = absint( $user_id );
	if ( $user_id ) {
		return function_exists( 'user_can' ) && user_can( $user_id, 'manage_options' );
	}
	return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
}

/**
 * Whether this user may heart or submit as the gallery's client, and open it on the client gallery
 * page at all (unified-gallery-data.php). The client's own pages list the galleries it allows
 * (portal/client-galleries.php), so they never show one that page would refuse.
 *
 * The assigned client always can. Staff can too, so Client view matches
 * the banner: the page behaves the way the client will see it.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param int                 $user_id User ID, or 0 for the current user.
 * @return bool
 */
function mankai_portal_gallery_user_can_act_as_client( $gallery, $user_id = 0 ) {
	$user_id = absint( $user_id );
	if ( ! $user_id && function_exists( 'get_current_user_id' ) ) {
		$user_id = (int) get_current_user_id();
	}
	if ( ! $user_id || ! is_array( $gallery ) ) {
		return false;
	}
	if ( (int) ( $gallery['client_user_id'] ?? 0 ) === $user_id ) {
		return true;
	}
	return function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( $user_id );
}

/**
 * Message when a public or unpaid extras path cannot act as the client.
 *
 * @return string
 */
function mankai_portal_gallery_staff_view_only_message() {
	return __( 'Preview is view-only. Only the client can do that.', 'mankai-crm' );
}

/**
 * Staff CRM URL for editing a gallery (Back from client-view preview).
 *
 * @param int $gallery_id Gallery post ID.
 * @return string
 */
function mankai_portal_gallery_staff_editor_url( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return '';
	}
	return (string) mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gallery_id ) );
}

/**
 * Wrap standalone gallery HTML with the staff Client-view banner.
 *
 * @param string $html       Gallery markup (no portal chrome).
 * @param int    $gallery_id Gallery post ID for the Back link.
 * @return string
 */
function mankai_portal_gallery_wrap_staff_preview( $html, $gallery_id = 0 ) {
	$back = function_exists( 'mankai_portal_gallery_staff_editor_url' )
		? mankai_portal_gallery_staff_editor_url( $gallery_id )
		: '';
	$bar  = function_exists( 'mankai_portal_render_admin_preview_bar' )
		? mankai_portal_render_admin_preview_bar( 0, $back, __( 'Back to gallery', 'mankai-crm' ) )
		: '';
	return '<div class="cp-ug-staff-preview">' . $bar . $html . '</div>';
}

/**
 * Staff Preview URL for a gallery.
 *
 * Opens the logged-in client gallery page. Requires a WordPress session.
 * Does not create or use a public token. Staff can heart and submit so
 * Client view matches what the client can do.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string URL or empty string.
 */
function mankai_portal_gallery_get_preview_url( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return '';
	}

	$base = '';
	if ( function_exists( 'mankai_portal_get_view_gallery_url' ) ) {
		$base = (string) mankai_portal_get_view_gallery_url( $gallery_id );
	}
	if ( '' === $base ) {
		$route = function_exists( 'mankai_portal_get_portal_route_url' )
			? mankai_portal_get_portal_route_url( 'gallery_view' )
			: home_url( '/account/galleries/view/' );
		$base  = add_query_arg( 'gallery_id', $gallery_id, $route );
	}

	return add_query_arg( 'cp_staff_preview', '1', $base );
}

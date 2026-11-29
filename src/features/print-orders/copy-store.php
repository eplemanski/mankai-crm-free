<?php
/**
 * Print-order copy store (GOS-10 / G9 / G21).
 *
 * Copies gallery/attachment sources into
 * `{private}/print-orders/{order_id}/{line_id}/` as fulfill.jpg + card.jpg.
 * Never shares the gallery inode. Loaded from print-orders/domain.php.
 * Do not add to src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PRINT_FULFILL_EDGE' ) ) {
	define( 'MANKAI_PRINT_FULFILL_EDGE', 4000 );
}
if ( ! defined( 'MANKAI_PRINT_FULFILL_QUALITY' ) ) {
	define( 'MANKAI_PRINT_FULFILL_QUALITY', 85 );
}
if ( ! defined( 'MANKAI_PRINT_CARD_EDGE' ) ) {
	define( 'MANKAI_PRINT_CARD_EDGE', 400 );
}
if ( ! defined( 'MANKAI_PRINT_CARD_QUALITY' ) ) {
	define( 'MANKAI_PRINT_CARD_QUALITY', 70 );
}

/**
 * Print-orders storage root: private root + `/print-orders`.
 *
 * @return string Normalized path or empty.
 */
function mankai_print_storage_root() {
	if ( function_exists( 'mankai_private_media_ensure_protected_dir' ) ) {
		mankai_private_media_ensure_protected_dir();
	}
	$base = function_exists( 'mankai_private_media_storage_root' ) ? (string) mankai_private_media_storage_root() : '';
	$base = $base ? wp_normalize_path( rtrim( $base, '/\\' ) ) : '';
	if ( '' === $base ) {
		return '';
	}
	$root = $base . '/print-orders';
	if ( function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $root );
	}
	return $root;
}

/**
 * Whether $path stays under the private storage root.
 *
 * @param string $path Candidate path.
 * @return bool
 */
function mankai_print_path_is_safe( $path ) {
	if ( function_exists( 'mankai_gallery_path_is_safe' ) ) {
		return (bool) mankai_gallery_path_is_safe( $path );
	}
	return function_exists( 'mankai_private_media_path_is_safe' ) && (bool) mankai_private_media_path_is_safe( $path );
}

/**
 * Directory for one print line: {storage_root}/{order_id}/{line_id}.
 *
 * @param int $order_id Payment / print-order post ID.
 * @param int $line_id  1-based line index.
 * @return string Normalized path or empty.
 */
function mankai_print_line_dir( $order_id, $line_id ) {
	$order_id = absint( $order_id );
	$line_id  = absint( $line_id );
	if ( ! $order_id || ! $line_id ) {
		return '';
	}
	$root = mankai_print_storage_root();
	if ( '' === $root ) {
		return '';
	}
	$path = wp_normalize_path( $root . '/' . $order_id . '/' . $line_id );
	if ( ! mankai_print_path_is_safe( $path ) ) {
		return '';
	}
	// A copy still only in the folder an older version used outside uploads is copied across first (legacy-read.php).
	return function_exists( 'mankai_private_media_pull_legacy' ) ? mankai_private_media_pull_legacy( $path ) : $path;
}

/**
 * Relative pointer stored on the line (from the private root).
 *
 * @param int $order_id Order post ID.
 * @param int $line_id  1-based line index.
 * @return string
 */
function mankai_print_blob_rel( $order_id, $line_id ) {
	$order_id = absint( $order_id );
	$line_id  = absint( $line_id );
	if ( ! $order_id || ! $line_id ) {
		return '';
	}
	return 'print-orders/' . $order_id . '/' . $line_id;
}

/**
 * Absolute directory from a stored `print_blob_rel`.
 *
 * @param string $rel Relative path from the private root.
 * @return string Normalized path or empty.
 */
function mankai_print_dir_from_rel( $rel ) {
	$rel = str_replace( '\\', '/', (string) $rel );
	$rel = trim( $rel, '/' );
	if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
		return '';
	}
	if ( preg_match( '#^print-orders/(\d+)/(\d+)$#', $rel, $m ) ) {
		return mankai_print_line_dir( (int) $m[1], (int) $m[2] );
	}
	if ( preg_match( '#^(\d+)/(\d+)$#', $rel, $m ) ) {
		return mankai_print_line_dir( (int) $m[1], (int) $m[2] );
	}
	return '';
}

/**
 * Absolute directory for a stored line, if resolvable.
 *
 * @param array<string,mixed> $item Print order line.
 * @return string
 */
function mankai_print_line_item_dir( array $item ) {
	$rel = (string) ( $item['print_blob_rel'] ?? '' );
	if ( '' === $rel ) {
		$oid = absint( $item['print_order_id'] ?? 0 );
		$lid = absint( $item['print_line_id'] ?? 0 );
		if ( $oid && $lid ) {
			$rel = mankai_print_blob_rel( $oid, $lid );
		}
	}
	return $rel ? mankai_print_dir_from_rel( $rel ) : '';
}

/**
 * Absolute confined file for a stored line (`fulfill.jpg` or `card.jpg`).
 *
 * @param array<string,mixed> $item     Print order line.
 * @param string              $filename Basename only.
 * @return string
 */
function mankai_print_line_file_path( array $item, $filename ) {
	$filename = basename( (string) $filename );
	if ( ! in_array( $filename, array( 'fulfill.jpg', 'card.jpg' ), true ) ) {
		return '';
	}
	$dir = mankai_print_line_item_dir( $item );
	if ( '' === $dir ) {
		return '';
	}
	$path = wp_normalize_path( $dir . '/' . $filename );
	return ( is_file( $path ) && mankai_print_path_is_safe( $path ) ) ? $path : '';
}

/**
 * Absolute fulfill.jpg for a stored line, if present.
 *
 * @param array<string,mixed> $item Print order line.
 * @return string
 */
function mankai_print_line_fulfill_path( array $item ) {
	return mankai_print_line_file_path( $item, 'fulfill.jpg' );
}

/**
 * Absolute card.jpg for a stored line, if present.
 *
 * @param array<string,mixed> $item Print order line.
 * @return string
 */
function mankai_print_line_card_path( array $item ) {
	return mankai_print_line_file_path( $item, 'card.jpg' );
}

/**
 * Resolve the copy source: blob original, else attachment file.
 *
 * @param int $gallery_id    Gallery post ID.
 * @param int $blob_id       Gallery blob PK.
 * @param int $attachment_id Legacy Media ID.
 * @return string Absolute path or empty.
 */
function mankai_print_resolve_source_path( $gallery_id, $blob_id, $attachment_id ) {
	$gallery_id    = absint( $gallery_id );
	$blob_id       = absint( $blob_id );
	$attachment_id = absint( $attachment_id );

	if ( $gallery_id && $blob_id && function_exists( 'mankai_gallery_blob_variant_path' ) ) {
		$p = mankai_gallery_blob_variant_path( $gallery_id, $blob_id, 'full' );
		if ( $p && is_file( $p ) ) {
			return $p;
		}
	}
	if ( $attachment_id && function_exists( 'get_attached_file' ) ) {
		$p = (string) get_attached_file( $attachment_id );
		if ( $p && is_file( $p ) ) {
			return wp_normalize_path( $p );
		}
	}
	return '';
}

/**
 * Whether a print-order line references this gallery blob and has a copy pointer.
 *
 * @param int $blob_id `mankai_gallery_blobs.id`.
 * @return bool
 */
function mankai_print_blob_is_referenced( $blob_id ) {
	$blob_id = absint( $blob_id );
	if ( ! $blob_id || ! function_exists( 'get_posts' ) ) {
		return false;
	}
	$cpt = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';
	$ids = get_posts(
		array(
			'post_type'      => $cpt,
			'post_status'    => 'any',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'meta_key'       => 'mankai_payment_type',
			'meta_value'     => 'print_order',
			'no_found_rows'  => true,
		)
	);
	foreach ( (array) $ids as $pid ) {
		$items = get_post_meta( (int) $pid, 'mankai_print_order_items', true );
		if ( ! is_array( $items ) ) {
			continue;
		}
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( absint( $item['blob_id'] ?? 0 ) === $blob_id && '' !== (string) ( $item['print_blob_rel'] ?? '' ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Write fulfill.jpg + card.jpg for one line. Returns the relative pointer.
 *
 * @param int $order_id    Order post ID.
 * @param int $line_id     1-based line index.
 * @param int $gallery_id  Gallery post ID.
 * @param int $blob_id     Blob PK (0 if attachment-only).
 * @param int $attachment_id Attachment ID (0 if blob-only).
 * @return string|WP_Error
 */
function mankai_print_copy_line_files( $order_id, $line_id, $gallery_id, $blob_id, $attachment_id ) {
	$source = mankai_print_resolve_source_path( $gallery_id, $blob_id, $attachment_id );
	if ( '' === $source ) {
		return new WP_Error( 'print_source', __( 'Print source file is missing.', 'mankai-crm' ) );
	}

	$dir = mankai_print_line_dir( $order_id, $line_id );
	if ( '' === $dir ) {
		return new WP_Error( 'print_path', __( 'Print line path is not confined to private storage.', 'mankai-crm' ) );
	}
	if ( function_exists( 'wp_mkdir_p' ) ) {
		mankai_private_media_mkdir( $dir );
	}
	if ( ! is_dir( $dir ) ) {
		return new WP_Error( 'print_mkdir', __( 'Could not create the print-order directory.', 'mankai-crm' ) );
	}

	$fulfill = wp_normalize_path( $dir . '/fulfill.jpg' );
	$card    = wp_normalize_path( $dir . '/card.jpg' );
	if ( ! mankai_print_path_is_safe( $fulfill ) || ! mankai_print_path_is_safe( $card ) ) {
		return new WP_Error( 'print_path', __( 'Print file path is not confined to private storage.', 'mankai-crm' ) );
	}

	$ok_f = function_exists( 'mankai_gallery_ingest_resize_to_jpeg' )
		? mankai_gallery_ingest_resize_to_jpeg( $source, $fulfill, MANKAI_PRINT_FULFILL_EDGE, MANKAI_PRINT_FULFILL_QUALITY )
		: false;
	$ok_c = function_exists( 'mankai_gallery_ingest_resize_to_jpeg' )
		? mankai_gallery_ingest_resize_to_jpeg( $source, $card, MANKAI_PRINT_CARD_EDGE, MANKAI_PRINT_CARD_QUALITY )
		: false;

	if ( ! $ok_f || ! $ok_c || ! is_file( $fulfill ) || ! is_file( $card ) ) {
		return new WP_Error( 'print_copy', __( 'Could not write fulfill.jpg and card.jpg.', 'mankai-crm' ) );
	}

	$rel = mankai_print_blob_rel( $order_id, $line_id );
	if ( '' === $rel ) {
		return new WP_Error( 'print_rel', __( 'Could not build print_blob_rel.', 'mankai-crm' ) );
	}
	return $rel;
}

/**
 * Copy every image line into the print-order tree and stamp pointers (G9 / G21).
 *
 * @param int                            $order_id   Order post ID.
 * @param int                            $gallery_id Gallery post ID.
 * @param array<int,array<string,mixed>> $items      Lines from from_cart.
 * @return array<int,array<string,mixed>>|WP_Error
 */
function mankai_print_copy_order_items( $order_id, $gallery_id, array $items ) {
	$order_id   = absint( $order_id );
	$gallery_id = absint( $gallery_id );
	if ( ! $order_id ) {
		return new WP_Error( 'print_order', __( 'Print order id is required before copying files.', 'mankai-crm' ) );
	}

	$out = array();
	foreach ( $items as $idx => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$line_id = $idx + 1;
		$blob_id = absint( $item['blob_id'] ?? 0 );
		$att_id  = absint( $item['attachment_id'] ?? 0 );

		$item['print_line_id'] = $line_id;
		if ( $blob_id ) {
			$item['blob_id'] = $blob_id;
		} else {
			unset( $item['blob_id'] );
		}

		if ( ! $blob_id && ! $att_id ) {
			$out[] = $item;
			continue;
		}

		$rel = mankai_print_copy_line_files( $order_id, $line_id, $gallery_id, $blob_id, $att_id );
		if ( is_wp_error( $rel ) ) {
			return $rel;
		}
		$item['print_blob_rel'] = $rel;
		$out[]                  = $item;
	}

	foreach ( $out as $item ) {
		if ( ! empty( $item['blob_id'] ) && '' === (string) ( $item['print_blob_rel'] ?? '' ) ) {
			return new WP_Error( 'print_no_copy', __( 'Refusing to store a gallery blob_id without a print copy.', 'mankai-crm' ) );
		}
	}

	return $out;
}

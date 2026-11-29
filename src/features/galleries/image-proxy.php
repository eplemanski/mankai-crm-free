<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gated gallery image delivery and print-order attachment validation.
 */

// Files go out through the range streamer (HEAD, 206/416, validators, a private cache lifetime);
// the client's Download all is a streaming ZIP on top of it.
require_once __DIR__ . '/range-stream.php';
require_once __DIR__ . '/zip-stream.php';
require_once __DIR__ . '/preview-sizes.php'; // The sizes a preview comes in, and a tile's srcset.

add_action( 'init', 'mankai_portal_maybe_serve_gallery_image', 4 );

/**
 * Build client image access context from a gallery row.
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param array<string, mixed> $gallery Gallery record.
 * @param bool                 $is_public_access Whether this is a view through the public share link.
 * @param string               $public_token Share-link token ('' when signed in).
 * @return array<string, mixed>
 */
function mankai_portal_gallery_build_image_context( $gallery_id, $gallery, $is_public_access = false, $public_token = '' ) {
	$gallery_id = absint( $gallery_id );
	$status     = is_array( $gallery ) ? (string) ( $gallery['gallery_status'] ?? '' ) : '';

	return array(
		'gallery_id'   => $gallery_id,
		// A share link's token is the access, so a signed-in visitor who isn't the client still sees it.
		'user_id'      => ( ! $is_public_access && is_user_logged_in() ) ? (int) get_current_user_id() : 0,
		'public_token' => $is_public_access ? sanitize_text_field( (string) $public_token ) : '',
		'is_delivered' => ( 'delivered' === $status ),
		'watermark_on' => is_array( $gallery ) ? (bool) ( $gallery['watermark_enabled'] ?? false ) : false,
		// The same address for six hours, so the browser keeps the photos it has already shown (see the expiry function).
		'window'       => true,
	);
}

/**
 * The variants a signed gallery URL may name: thumb, fit (a preview at a width in between,
 * preview-sizes.php), view and full, and for blobs whatever the mankai_gallery_proxy_variants filter
 * adds (the video module's stream). A filter can add, never take away.
 *
 * @return string[]
 */
function mankai_gallery_proxy_variants() {
	$extra = function_exists( 'apply_filters' ) ? (array) apply_filters( 'mankai_gallery_proxy_variants', array() ) : array();
	return array_values( array_unique( array_merge( array( 'thumb', 'fit', 'view', 'full' ), array_filter( array_map( 'sanitize_key', $extra ) ) ) ) );
}

/**
 * Whether a signed URL may name this variant: the four core ones always, an added one only for a blob.
 *
 * @param string $variant Variant.
 * @param int    $blob_id Blob ID (0 for a media-library row).
 * @return bool
 */
function mankai_gallery_proxy_variant_allowed( $variant, $blob_id ) {
	if ( in_array( $variant, array( 'thumb', 'fit', 'view', 'full' ), true ) ) {
		return true;
	}
	return absint( $blob_id ) > 0 && in_array( $variant, mankai_gallery_proxy_variants(), true );
}

/**
 * Whether clients are offered the print shop at all: the print module is on and the studio can take
 * payment (a payment processor is connected, mankai_portal_gateway_is_ready()). Without one a cart
 * could be filled but never paid for, so no print button, shop or cart shows until then; the staff
 * Products page says why (print-catalog/list-view.php).
 *
 * @return bool
 */
function mankai_portal_print_shop_open_to_clients() {
	if ( function_exists( 'mankai_portal_module_enabled' ) && ! mankai_portal_module_enabled( 'print' ) ) {
		return false;
	}
	return ! function_exists( 'mankai_portal_gateway_is_ready' ) || mankai_portal_gateway_is_ready();
}

/**
 * Whether print ordering is allowed for this gallery.
 *
 * @param array<string, mixed>|null $gallery Gallery record.
 * @return bool
 */
function mankai_portal_gallery_allows_print_orders( $gallery ) {
	if ( ! is_array( $gallery ) || empty( $gallery['ID'] ) ) {
		return false;
	}
	if ( 'delivered' !== (string) ( $gallery['gallery_status'] ?? '' ) ) {
		return false;
	}
	// The same rules the gallery page shows the print button by.
	if ( ! mankai_portal_print_shop_open_to_clients() ) {
		return false;
	}
	if ( mankai_portal_gallery_is_expired( $gallery ) ) { // Closed after the end of its last day, site time (expiry.php).
		return false;
	}
	return ! empty( $gallery['print_ordering_enabled'] );
}

/**
 * Whether an attachment belongs to a gallery image list.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $attachment_id Attachment ID (0 for a blob row).
 * @return bool
 */
function mankai_portal_gallery_attachment_in_gallery( $gallery_id, $attachment_id ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	if ( ! $gallery_id || ! $attachment_id || ! function_exists( 'mankai_portal_get_gallery_images' ) ) {
		return false;
	}

	foreach ( mankai_portal_get_gallery_images( $gallery_id ) as $img ) {
		if ( (int) ( $img['attachment_id'] ?? 0 ) === $attachment_id ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether a blob belongs to a gallery image list.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $blob_id    `mankai_gallery_blobs.id`.
 * @return bool
 */
function mankai_portal_gallery_blob_in_gallery( $gallery_id, $blob_id ) {
	$gallery_id = absint( $gallery_id );
	$blob_id    = absint( $blob_id );
	if ( ! $gallery_id || ! $blob_id || ! function_exists( 'mankai_portal_get_gallery_images' ) ) {
		return false;
	}

	foreach ( mankai_portal_get_gallery_images( $gallery_id ) as $img ) {
		if ( (int) ( $img['blob_id'] ?? 0 ) === $blob_id ) {
			return true;
		}
	}

	return false;
}

/**
 * Guard print checkout/add for gallery access, delivery, and print flag.
 *
 * @param array<string, mixed>|null $gallery Gallery record.
 * @param int                       $user_id User ID.
 * @return true|string True when allowed, otherwise an error message.
 */
function mankai_portal_gallery_print_order_guard( $gallery, $user_id ) {
	if ( ! is_array( $gallery ) || empty( $gallery['ID'] ) ) {
		return __( 'Gallery not found.', 'mankai-crm' );
	}
	if ( ! function_exists( 'mankai_portal_unified_cart_user_can_access_gallery' ) || ! mankai_portal_unified_cart_user_can_access_gallery( $user_id, $gallery ) ) {
		return __( 'You do not have access to this gallery.', 'mankai-crm' );
	}
	if ( ! mankai_portal_gallery_allows_print_orders( $gallery ) ) {
		return __( 'Print ordering is not available for this gallery.', 'mankai-crm' );
	}
	return true;
}

/**
 * Validate every cart line belongs to the gallery (attachment and/or blob).
 *
 * When $require_attachment_on_every_line is true (checkout), each line must
 * identify a gallery member via attachment_id or blob_id.
 *
 * @param int                              $gallery_id Gallery post ID.
 * @param array<int, array<string, mixed>> $cart Cart lines.
 * @param bool                             $require_attachment_on_every_line Checkout: every line must be a gallery image.
 * @return bool
 */
function mankai_portal_gallery_validate_print_cart_attachments( $gallery_id, $cart, $require_attachment_on_every_line = false ) {
	if ( ! is_array( $cart ) || empty( $cart ) ) {
		return false;
	}

	foreach ( $cart as $item ) {
		if ( ! is_array( $item ) ) {
			return false;
		}
		$attachment_id = absint( $item['attachment_id'] ?? 0 );
		$blob_id       = absint( $item['blob_id'] ?? 0 );
		$att_ok        = $attachment_id && mankai_portal_gallery_attachment_in_gallery( $gallery_id, $attachment_id );
		$blob_ok       = $blob_id && function_exists( 'mankai_portal_gallery_blob_in_gallery' )
			&& mankai_portal_gallery_blob_in_gallery( $gallery_id, $blob_id )
			&& ! ( function_exists( 'mankai_gallery_image_is_video' ) && mankai_gallery_image_is_video( array( 'blob_id' => $blob_id ) ) ); // Videos are never printed (media-kind.php).

		if ( $require_attachment_on_every_line ) {
			if ( ! $att_ok && ! $blob_ok ) {
				return false;
			}
			continue;
		}

		if ( ! $attachment_id && ! $blob_id ) {
			continue;
		}
		if ( $attachment_id && ! $att_ok ) {
			return false;
		}
		if ( $blob_id && ! $blob_ok ) {
			return false;
		}
	}

	return true;
}

/**
 * Strip direct media URLs and attach signed proxy URLs for client rendering.
 *
 * @param array<int, array<string, mixed>> $images Gallery image rows.
 * @param int                              $gallery_id Gallery post ID.
 * @param array<string, mixed>             $context Signing context: user, share token, blob, delivered.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_gallery_prepare_client_images( array $images, $gallery_id, array $context ) {
	$prepared = array();

	foreach ( $images as $img ) {
		if ( empty( $img ) || ! is_array( $img ) ) {
			continue;
		}
		$att_id  = absint( $img['attachment_id'] ?? 0 );
		$blob_id = absint( $img['blob_id'] ?? 0 );
		if ( ! $att_id && ! $blob_id ) {
			continue;
		}

		$row = $img;
		// Never emit permanent public upload paths to client HTML/JS (LB-001B / G20).
		unset( $row['original_url'], $row['watermarked_url'], $row['thumbnail_url'] );

		$ctx = $context;
		if ( $blob_id ) {
			$ctx['blob_id'] = $blob_id;
		}

		$row['client_thumb_url']    = mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'thumb', $ctx );
		$row['client_fit_url']      = mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'fit', $ctx ); // A tile adds the width (preview-sizes.php).
		$row['client_view_url']     = mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'view', $ctx );
		$row['client_full_url']     = ! empty( $context['is_delivered'] )
			? mankai_portal_gallery_client_image_url( $gallery_id, $att_id, 'full', $ctx )
			: '';
		$row['client_download_url'] = ! empty( $context['is_delivered'] )
			? mankai_portal_gallery_client_download_url( $gallery_id, $att_id, $ctx )
			: '';

		// Compat fields for existing templates: only proxy URLs, never public originals.
		$view                   = (string) ( $row['client_view_url'] ?? '' );
		$full                   = (string) ( $row['client_full_url'] ?? '' );
		$row['thumbnail_url']   = (string) ( $row['client_thumb_url'] ?? $view );
		$row['original_url']    = $full ? $full : $view;
		$row['watermarked_url'] = '';

		// The video module adds a video's stream URL here, signed for the same viewer.
		$prepared[] = (array) apply_filters( 'mankai_gallery_client_image_row', $row, (int) $gallery_id, $ctx );
	}

	return $prepared;
}

/**
 * Prepare gallery images for client UI using the existing gallery image proxy.
 *
 * @param array<int, array<string, mixed>> $images      Raw gallery image rows.
 * @param int                              $gallery_id  Gallery ID.
 * @param array<string, mixed>             $gallery     Gallery record.
 * @param bool                             $is_public_access Public token access.
 * @param string                           $public_token Public token when applicable.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_gallery_images_for_client_ui( array $images, $gallery_id, $gallery, $is_public_access = false, $public_token = '' ) {
	if ( ! function_exists( 'mankai_portal_gallery_build_image_context' ) || ! function_exists( 'mankai_portal_gallery_prepare_client_images' ) ) {
		return $images;
	}
	$context = mankai_portal_gallery_build_image_context( $gallery_id, is_array( $gallery ) ? $gallery : array(), (bool) $is_public_access, (string) $public_token );
	return mankai_portal_gallery_prepare_client_images( $images, $gallery_id, $context );
}

/**
 * Whether a URL is a public Media Library path (G20).
 *
 * @param string $url Candidate URL.
 * @return bool
 */
function mankai_portal_gallery_url_is_public_upload( $url ) {
	if ( ! is_string( $url ) || '' === $url || ! function_exists( 'wp_upload_dir' ) ) {
		return false;
	}
	// The uploads folder's URL path (/wp-content/uploads by default), whatever host or CDN serves it.
	$upload = wp_upload_dir( null, false );
	$path   = ! empty( $upload['baseurl'] ) ? rtrim( (string) wp_parse_url( (string) $upload['baseurl'], PHP_URL_PATH ), '/' ) : '';
	return '' !== $path && false !== strpos( $url, $path . '/' );
}

/**
 * Grid / lightbox srcs from a prepared client image row.
 *
 * Blob-backed rows never emit `/wp-content/uploads/` (G20).
 *
 * @param array<string,mixed> $img Prepared or raw image row.
 * @return array{thumb:string,view:string}
 */
function mankai_portal_gallery_client_display_urls( array $img ) {
	$blob = absint( $img['blob_id'] ?? 0 );
	$pick = static function ( $candidates ) use ( $blob ) {
		foreach ( $candidates as $url ) {
			$url = is_string( $url ) ? $url : '';
			if ( '' === $url ) {
				continue;
			}
			if ( $blob && mankai_portal_gallery_url_is_public_upload( $url ) ) {
				continue;
			}
			return $url;
		}
		return '';
	};

	$thumb = $pick(
		array(
			$img['client_thumb_url'] ?? '',
			$img['thumbnail_url'] ?? '',
			$img['client_view_url'] ?? '',
		)
	);
	$view  = $pick(
		array(
			$img['client_view_url'] ?? '',
			$img['client_full_url'] ?? '',
			$img['original_url'] ?? '',
			$thumb,
		)
	);

	return array(
		'thumb' => $thumb,
		'view'  => $view,
	);
}

/**
 * Cover blob id from gallery record or post meta (R17).
 *
 * @param int                       $gallery_id Gallery post ID.
 * @param array<string,mixed>|mixed $gallery    Gallery record.
 * @return int
 */
function mankai_portal_gallery_cover_blob_id( $gallery_id, $gallery = array() ) {
	$blob = absint( is_array( $gallery ) ? ( $gallery['gallery_cover_blob_id'] ?? 0 ) : 0 );
	if ( $blob ) {
		return $blob;
	}
	$gallery_id = absint( $gallery_id );
	if ( ! $gallery_id ) {
		return 0;
	}
	$key = defined( 'MANKAI_GALLERY_COVER_BLOB_META' ) ? MANKAI_GALLERY_COVER_BLOB_META : 'mankai_gallery_cover_blob_id';
	return absint( get_post_meta( $gallery_id, $key, true ) );
}

/**
 * Signed cover URL. Uses `b=` when a cover blob exists.
 *
 * @param int                       $gallery_id        Gallery post ID.
 * @param array<string,mixed>|mixed $gallery           Gallery record.
 * @param string                    $variant           thumb|view|full.
 * @param bool                      $is_public_access  Public token access.
 * @param string                    $public_token      Public token.
 * @param bool                      $window            Ask for the windowed kind of address (staff lists and editors).
 * @return string
 */
function mankai_portal_gallery_cover_image_url( $gallery_id, $gallery, $variant = 'thumb', $is_public_access = false, $public_token = '', $window = false ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = is_array( $gallery ) ? $gallery : array();
	$att        = absint( $gallery['gallery_cover_image'] ?? 0 );
	$blob       = mankai_portal_gallery_cover_blob_id( $gallery_id, $gallery );
	$frozen     = function_exists( 'mankai_gallery_frozen_cover' ) ? mankai_gallery_frozen_cover( $gallery_id, $gallery ) : null;
	if ( $frozen ) {
		list( $att, $blob ) = $frozen; // The cover as it was when the picks came in, until delivery (client-view.php).
	}
	if ( ! $gallery_id || ( ! $att && ! $blob ) ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_gallery_client_image_url' ) || ! function_exists( 'mankai_portal_gallery_build_image_context' ) ) {
		return '';
	}
	$ctx = mankai_portal_gallery_build_image_context( $gallery_id, $gallery, (bool) $is_public_access, (string) $public_token );
	if ( $blob ) {
		$ctx['blob_id'] = $blob;
	}
	if ( $window ) {
		$ctx['window'] = true;
	}
	return (string) mankai_portal_gallery_client_image_url( $gallery_id, $att, $variant, $ctx );
}

/**
 * Signed proxy URL for a gallery image variant.
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param int                  $attachment_id Attachment ID (0 for a blob row).
 * @param string               $variant thumb|view|full.
 * @param array<string, mixed> $context Signing context: user, share token, blob, delivered.
 * @return string
 */
function mankai_portal_gallery_client_image_url( $gallery_id, $attachment_id, $variant, array $context ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $context['blob_id'] ?? 0 );
	$variant       = sanitize_key( (string) $variant );

	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) ) {
		return '';
	}
	if ( ! mankai_gallery_proxy_variant_allowed( $variant, $blob_id ) ) {
		$variant = 'view';
	}
	if ( 'full' === $variant && empty( $context['is_delivered'] ) ) {
		$variant = 'view';
	}

	$signed = mankai_portal_gallery_image_signed_query_args( $gallery_id, $attachment_id, $variant, $context );
	if ( empty( $signed ) ) {
		return '';
	}
	// Staff looking at a client page get what the client gets (the proxy stamps for "cv"). Not signed on purpose: it can only add the mark, never take it off.
	if ( function_exists( 'is_admin' ) && ! is_admin() && current_user_can( 'manage_options' ) ) {
		$signed['cv'] = '1';
	}
	if ( function_exists( 'mankai_gallery_variant_is_preview' ) && mankai_gallery_variant_is_preview( $variant ) ) {
		$signed['lk'] = mankai_portal_gallery_image_look( $context );
	}

	return add_query_arg(
		array_merge(
			array( 'cp_gallery_img' => '1' ),
			$signed
		),
		home_url( '/' )
	);
}

/**
 * A short tag for how a preview looks to the viewer it is signed for: delivered or not, and the watermark's design
 * when the mark goes on. A windowed address stays the same for hours and the browser keeps the file it names, so when
 * the look changes (the mark is turned off or redesigned, the gallery is delivered) the address changes with it. Not
 * signed: like `w`, it only decides which copy the browser keeps, never what may be sent.
 *
 * @param array<string,mixed> $context Signing context (is_delivered, watermark_on).
 * @return string 8 hex characters.
 */
function mankai_portal_gallery_image_look( array $context ) {
	static $mark_key = null;
	$parts = array( ! empty( $context['is_delivered'] ) ? 'delivered' : 'open' );
	if ( ! empty( $context['watermark_on'] ) ) {
		if ( null === $mark_key ) {
			$mark     = function_exists( 'mankai_gallery_wm_mark' ) ? (array) mankai_gallery_wm_mark() : array();
			$path     = (string) ( $mark['path'] ?? '' );
			$mark_key = implode( '|', array( (string) ( $mark['state'] ?? 'none' ), $path, '' !== $path && is_file( $path ) ? (int) filemtime( $path ) : 0, (string) wp_json_encode( $mark['settings'] ?? array() ) ) );
		}
		$parts[] = $mark_key;
	}
	return substr( md5( implode( '|', $parts ) ), 0, 8 );
}

/**
 * Signed download URL (full resolution, attachment disposition).
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param int                  $attachment_id Attachment ID (0 for a blob row).
 * @param array<string, mixed> $context Signing context: user, share token, blob, delivered.
 * @return string
 */
function mankai_portal_gallery_client_download_url( $gallery_id, $attachment_id, array $context ) {
	$url = mankai_portal_gallery_client_image_url( $gallery_id, $attachment_id, 'full', $context );
	if ( ! $url ) {
		return '';
	}
	return add_query_arg( 'dl', '1', $url );
}

/**
 * How long one window of a windowed gallery file address is: six hours.
 *
 * @return int Seconds.
 */
function mankai_portal_gallery_image_url_window() {
	return 6 * 3600;
}

/**
 * When a windowed gallery file address signed now stops working. A plain address expires a day from the
 * second it is signed, which makes every address new each second, so a browser never has the file an
 * address names. A screen that shows the same files again and again to the same signed-in person (the staff
 * Marketing page) asks for the windowed kind: that day is rounded up to the end of a six-hour window, so
 * every address signed within one window is the same address and the browser uses the copy it has. A
 * windowed address therefore works for 24 to 30 hours; nothing else about it differs (the same signature
 * over the same fields, the same checks when it is asked for).
 *
 * @param int $now Unix time the address is signed at.
 * @return int Unix time.
 */
function mankai_portal_gallery_image_url_expiry( $now ) {
	$step = mankai_portal_gallery_image_url_window();
	return (int) ( ceil( ( (int) $now + DAY_IN_SECONDS ) / $step ) * $step );
}

/**
 * How long the browser may keep the file a signed address names, as a Cache-Control value: an hour, as
 * before; for a windowed address (its expiry sits on a window's end) until the address itself expires,
 * because the same address is asked for again until then. Always private: the file is one person's.
 * Called once the address has passed the signature and expiry checks.
 *
 * @param int|null $exp The address's expiry (the request's own when null).
 * @param int|null $now Unix time (now when null).
 * @return string
 */
function mankai_portal_gallery_image_cache_control( $exp = null, $now = null ) {
	$exp  = null === $exp ? mankai_request_get_int( 'exp' ) : (int) $exp; // Only picks how long the browser may keep a file the signed address already allowed.
	$left = $exp - ( null === $now ? time() : (int) $now );
	if ( $exp < 1 || $left < 1 || 0 !== $exp % mankai_portal_gallery_image_url_window() ) {
		return 'private, max-age=3600';
	}
	return 'private, max-age=' . min( $left, DAY_IN_SECONDS + mankai_portal_gallery_image_url_window() );
}

/**
 * The signed query arguments for a gallery file URL (G5a: b= for a blob, a= for an attachment).
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param int                  $attachment_id Attachment ID (0 for a blob row).
 * @param string               $variant thumb, view or full (or a variant the video module adds).
 * @param array<string, mixed> $context Signing context: user, share token, blob, delivered; `window` for an
 *                                      address that stays the same for six hours (see the expiry function).
 * @return array<string, int|string>
 */
function mankai_portal_gallery_image_signed_query_args( $gallery_id, $attachment_id, $variant, array $context ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $context['blob_id'] ?? 0 );
	$user_id       = max( 0, (int) ( $context['user_id'] ?? 0 ) );
	$public_token  = (string) ( $context['public_token'] ?? '' );
	$pt_hash       = $public_token ? substr( hash( 'sha256', $public_token ), 0, 16 ) : '';
	$exp           = empty( $context['window'] ) ? time() + DAY_IN_SECONDS : mankai_portal_gallery_image_url_expiry( time() );

	// G5a: when b is present, payload is gallery_id|blob_id|variant|user_id|pt_hash|exp.
	$id_part = $blob_id ? $blob_id : $attachment_id;
	if ( ! $gallery_id || ! $id_part ) {
		return array();
	}

	$payload = implode(
		'|',
		array(
			$gallery_id,
			$id_part,
			$variant,
			$user_id,
			$pt_hash,
			$exp,
		)
	);
	$sig     = hash_hmac( 'sha256', $payload, wp_salt( 'cp_gallery_img' ) );

	$args = array(
		'g'   => $gallery_id,
		'v'   => $variant,
		'u'   => $user_id,
		'pt'  => $pt_hash,
		'exp' => $exp,
		'sig' => $sig,
	);
	if ( $blob_id ) {
		$args['b'] = $blob_id;
	} else {
		$args['a'] = $attachment_id;
	}

	return $args;
}

/**
 * The parts of the address a gallery-image request is made of, each as plain text (the evaluator cleans
 * every one again by what it is: a number, a key, a signature).
 *
 * @return array<string,string>
 */
function mankai_portal_gallery_image_request_args() {
	$args = array();
	foreach ( array( 'cp_gallery_img', 'g', 'a', 'b', 'v', 'u', 'pt', 'exp', 'sig', 'w', 'cv' ) as $key ) {
		if ( mankai_request_has_get( $key ) ) {
			$args[ $key ] = mankai_request_get_text( $key );
		}
	}
	return $args;
}

/**
 * Evaluate a signed gallery-image request without streaming (G5a).
 *
 * @param array<string,mixed>|null $req Request args (the address's own when null).
 * @return array<string,mixed>|null Null when this is not a gallery-image request.
 */
function mankai_portal_gallery_evaluate_image_request( $req = null ) {
	$req = is_array( $req ) ? $req : mankai_portal_gallery_image_request_args();
	if ( empty( $req['cp_gallery_img'] ) ) {
		return null;
	}

	$gallery_id    = absint( $req['g'] ?? 0 );
	$attachment_id = absint( $req['a'] ?? 0 );
	$blob_id       = absint( $req['b'] ?? 0 );
	$variant       = sanitize_key( (string) ( $req['v'] ?? 'view' ) );
	$user_id       = max( 0, (int) ( $req['u'] ?? 0 ) );
	$pt_hash       = sanitize_text_field( (string) ( $req['pt'] ?? '' ) );
	$exp           = absint( $req['exp'] ?? 0 );
	$sig           = sanitize_text_field( (string) ( $req['sig'] ?? '' ) );
	// A fit preview's width is not part of what is signed: whatever the address says, it is one of the fixed widths (preview-sizes.php).
	$width = 'fit' === $variant ? mankai_gallery_fit_width( $req['w'] ?? 0 ) : 0;

	// Accept b XOR a. Do not require a when b is set. Do not stuff blob_id into a (G5b).
	if ( ! $gallery_id || ( ! $blob_id && ! $attachment_id ) || ! $exp || ! $sig ) {
		return array( 'status' => 400 );
	}
	if ( ! mankai_gallery_proxy_variant_allowed( $variant, $blob_id ) ) {
		return array( 'status' => 400 );
	}
	if ( time() > $exp ) {
		return array( 'status' => 403 );
	}

	$id_part  = $blob_id ? $blob_id : $attachment_id;
	$payload  = implode(
		'|',
		array(
			$gallery_id,
			$id_part,
			$variant,
			$user_id,
			$pt_hash,
			$exp,
		)
	);
	$expected = hash_hmac( 'sha256', $payload, wp_salt( 'cp_gallery_img' ) );
	if ( ! hash_equals( $expected, $sig ) ) {
		return array( 'status' => 403 );
	}

	if ( ! mankai_portal_gallery_image_request_authorized( $gallery_id, $user_id, $pt_hash ) ) {
		return array( 'status' => 403 );
	}

	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : null;
	if ( ! $gallery ) {
		return array( 'status' => 404 );
	}
	// Past its date only the previews stay (view-only): never the original, as a download (full) or a video's stream.
	if ( ! mankai_gallery_variant_is_preview( $variant ) && '' !== mankai_portal_gallery_viewer_expiry_state( $gallery ) ) {
		return array( 'status' => 403 );
	}

	// The photo has to be one this visitor may be sent: while the client's view is frozen, only what was there when their picks came in (client-view.php).
	$may_see = function_exists( 'mankai_gallery_viewer_may_see' ) ? mankai_gallery_viewer_may_see( $gallery, $blob_id, $attachment_id, ! empty( $req['cv'] ) ) : null;
	if ( $blob_id ) {
		if ( false === $may_see || ( null === $may_see && ! mankai_portal_gallery_blob_in_gallery( $gallery_id, $blob_id ) ) ) {
			return array( 'status' => 404 );
		}
		// Before delivery only previews go out, never an original: not as a download (full), not as a video's stream. Staff still play a video in the editor.
		$original = ! mankai_gallery_variant_is_preview( $variant );
		if ( $original && 'delivered' !== (string) ( $gallery['gallery_status'] ?? '' ) && ( 'full' === $variant || ! current_user_can( 'manage_options' ) ) ) {
			return array( 'status' => 403 );
		}
		$path = mankai_portal_gallery_blob_serve_path( $gallery_id, $blob_id, $variant, $gallery, ! empty( $req['cv'] ), $width );
		if ( '' === $path ) {
			return array( 'status' => 404 );
		}
		return array(
			'status'        => 200,
			'gallery_id'    => $gallery_id,
			'attachment_id' => 0,
			'blob_id'       => $blob_id,
			'variant'       => $variant,
			'width'         => $width,
			'gallery'       => $gallery,
			'path'          => $path,
		);
	}

	if ( false === $may_see || ( null === $may_see && ! mankai_portal_gallery_attachment_in_gallery( $gallery_id, $attachment_id ) ) ) {
		return array( 'status' => 404 );
	}

	return array(
		'status'        => 200,
		'gallery_id'    => $gallery_id,
		'attachment_id' => $attachment_id,
		'blob_id'       => 0,
		'variant'       => $variant,
		'width'         => $width,
		'gallery'       => $gallery,
	);
}

/**
 * Serve signed gallery image requests.
 */
function mankai_portal_maybe_serve_gallery_image() {
	$result = mankai_portal_gallery_evaluate_image_request();
	if ( null === $result ) {
		return;
	}
	if ( 200 !== (int) ( $result['status'] ?? 0 ) ) {
		status_header( (int) $result['status'] );
		exit;
	}

	mankai_portal_gallery_stream_image_variant(
		(int) $result['gallery_id'],
		(int) $result['attachment_id'],
		(string) $result['variant'],
		(array) $result['gallery'],
		(int) ( $result['blob_id'] ?? 0 ),
		(string) ( $result['path'] ?? '' ),
		(int) ( $result['width'] ?? 0 )
	);
}

/**
 * Whether the current visitor may see a gallery file the URL was signed for: the gallery is visible, open, unlocked, and the URL is theirs.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param int    $token_user_id User the URL was signed for (0 for a share link).
 * @param string $token_public_hash Share-token hash the URL was signed with ('' when none).
 * @return bool
 */
function mankai_portal_gallery_image_request_authorized( $gallery_id, $token_user_id, $token_public_hash ) {
	$gallery_id = absint( $gallery_id );
	$gallery    = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : null;
	if ( ! $gallery ) {
		return false;
	}

	$status = (string) ( $gallery['gallery_status'] ?? '' );
	if ( ! in_array( $status, array( 'published', 'delivered' ), true ) && ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	// Past its date: a closed gallery shows nothing; a view-only one keeps its previews (full size is refused in the evaluator).
	if ( 'closed' === mankai_portal_gallery_viewer_expiry_state( $gallery ) ) {
		return false;
	}

	$stored_pw = trim( (string) ( $gallery['gallery_password'] ?? '' ) );
	if ( $stored_pw && function_exists( 'mankai_portal_gallery_is_unlocked' ) && ! mankai_portal_gallery_is_unlocked( $gallery_id, $stored_pw ) ) {
		return false;
	}

	if ( $token_user_id > 0 ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$current = (int) get_current_user_id();
		if ( $current !== $token_user_id && ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$owner = (int) ( $gallery['client_user_id'] ?? 0 );
		return ( $owner === $current || current_user_can( 'manage_options' ) );
	}

	if ( '' !== $token_public_hash ) {
		$stored_token = (string) get_post_meta( $gallery_id, 'mankai_gallery_public_token', true );
		if ( ! $stored_token ) {
			return false;
		}
		$expected = substr( hash( 'sha256', $stored_token ), 0, 16 );
		return hash_equals( $expected, $token_public_hash );
	}

	return false;
}

/**
 * The file a signed blob request is answered with. A preview (thumb, fit, view) is the clean file
 * for staff and for galleries with the watermark off; while the watermark is on, everyone else gets
 * its stamped copy, made on the first request (watermark-serve.php), and nothing (404) when the
 * stamp can't be made. A missing preview is made from the original first; for anyone but staff a
 * preview is never the full-size original itself. A fit preview is the 1600 px preview scaled to
 * one of the fixed widths (preview-sizes.php), stamped by the same rule.
 *
 * @param int                      $gallery_id Gallery post ID.
 * @param int                      $blob_id    Blob ID.
 * @param string                   $variant    thumb | fit | view | full.
 * @param array<string,mixed>|null $gallery    Gallery record (read when not given).
 * @param bool                     $as_client  Staff asking for what the client sees ("cv" on the request).
 * @param int                      $width      For fit: the width asked for.
 * @return string Absolute path; '' when there is nothing to serve.
 */
function mankai_portal_gallery_blob_serve_path( $gallery_id, $blob_id, $variant, $gallery = null, $as_client = false, $width = 0 ) {
	if ( ! function_exists( 'mankai_gallery_blob_variant_path' ) ) {
		return '';
	}
	$path    = '';
	$preview = mankai_gallery_variant_is_preview( $variant );
	if ( $preview ) {
		$path = mankai_gallery_clean_preview_path( $gallery_id, $blob_id, $variant );
		if ( '' === $path && current_user_can( 'manage_options' ) ) {
			$path = mankai_gallery_blob_variant_path( $gallery_id, $blob_id, 'full' ); // Staff still see a photo no preview can be made of.
		}
	} elseif ( 'full' === $variant ) {
		$path = mankai_gallery_blob_variant_path( $gallery_id, $blob_id, 'full' );
	}
	// The video module answers for a video's files (its stream, its original, a poster it lacks).
	$path = (string) apply_filters( 'mankai_gallery_blob_serve_path', $path, (int) $gallery_id, (int) $blob_id, (string) $variant );
	if ( 'fit' === $variant ) {
		$path = mankai_gallery_fit_clean_path( $path, $width ); // Scaled from the clean preview; the stamp, when one is due, goes on that.
	}
	return $preview ? mankai_gallery_wm_preview_for_viewer( $path, $variant, $gallery_id, $blob_id, $gallery, (bool) $as_client ) : $path;
}

/**
 * Send the file a signed gallery request asked for: a blob file (with ranges), or an attachment preview.
 *
 * @param int                  $gallery_id Gallery post ID.
 * @param int                  $attachment_id Attachment ID (0 for a blob row).
 * @param string               $variant thumb, view or full (or a variant the video module adds).
 * @param array<string, mixed> $gallery Gallery record.
 * @param int                  $blob_id Blob ID (0 for a media-library row).
 * @param string               $path    A blob's file as the evaluator chose it ('' to choose it here).
 * @param int                  $width   For a fit preview: the width asked for.
 */
function mankai_portal_gallery_stream_image_variant( $gallery_id, $attachment_id, $variant, $gallery, $blob_id = 0, $path = '', $width = 0 ) {
	$gallery_id    = absint( $gallery_id );
	$attachment_id = absint( $attachment_id );
	$blob_id       = absint( $blob_id );
	$is_delivered  = ( 'delivered' === (string) ( $gallery['gallery_status'] ?? '' ) );
	$as_client     = ! empty( mankai_request_get_text( 'cv' ) ); // Only asks for the stamped copy; the signature decides who may ask at all.

	if ( $blob_id ) {
		if ( 'full' === $variant && ! $is_delivered ) {
			status_header( 403 );
			exit;
		}
		$path     = '' !== (string) $path ? (string) $path : mankai_portal_gallery_blob_serve_path( $gallery_id, $blob_id, $variant, $gallery, $as_client, $width );
		$download = ( 'full' === $variant ) && ! empty( mankai_request_get_text( 'dl' ) );
		// Saved (or streamed) under the name it was uploaded with, not the stored original.jpg.
		$images = ( $download || 'stream' === $variant ) && function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
		$index  = $images ? mankai_portal_gallery_find_image_index( $images, 0, $blob_id ) : null;
		$type   = (string) apply_filters( 'mankai_gallery_serve_content_type', '', $path, $variant, $gallery_id, $blob_id );
		mankai_portal_gallery_send_image_path( $path, 0, $download, true, false, null === $index ? '' : (string) ( $images[ $index ]['filename'] ?? '' ), $type );
		return;
	}

	if ( 'full' === $variant ) {
		if ( ! $is_delivered ) {
			status_header( 403 );
			exit;
		}
		$path     = get_attached_file( $attachment_id );
		$download = ! empty( mankai_request_get_text( 'dl' ) ); // Only picks download or inline; the signed URL decides who may ask at all.
		mankai_portal_gallery_send_image_path( $path, $attachment_id, $download, true );
	}

	// A media-library photo (a gallery from before private storage): a scaled copy made in private
	// storage, stamped while the watermark applies and never sent clean instead (watermark-serve.php).
	$stamp = mankai_gallery_wm_applies( $gallery, $as_client );
	$edge  = 'thumb' === $variant ? 320 : ( ( $is_delivered && ! $stamp ) ? 2048 : 1600 );
	if ( 'fit' === $variant ) {
		$edge = mankai_gallery_fit_attachment_edge( $attachment_id, $width, 1600 ); // One of the fixed widths, never past the 1600 px preview.
	}
	mankai_gallery_wm_send_attachment_preview( $attachment_id, $edge, $stamp );
}

/**
 * Send one gallery file and end the request: whole, or the byte range the browser asked for
 * (range-stream.php). The signed URL already expires, so the browser may keep the file for an hour, or,
 * for a windowed address, until that address expires (mankai_portal_gallery_image_cache_control()).
 *
 * @param string|false $path           File to send.
 * @param int          $attachment_id  Media-library attachment (0 for a blob).
 * @param bool         $as_download    Whether to save it (attachment) rather than show it.
 * @param bool         $allow_original Whether the attachment's own original may be sent.
 * @param bool         $delete_after   Whether $path is a temporary copy to delete afterwards.
 * @param string       $file_name      Name to save it under ('' = from the attachment or the path).
 * @param string       $type           Content-Type ('' = from the file's extension).
 */
function mankai_portal_gallery_send_image_path( $path, $attachment_id, $as_download, $allow_original = false, $delete_after = false, $file_name = '', $type = '' ) {
	$path = (string) $path;
	if ( ! $path || ! file_exists( $path ) || ! is_readable( $path ) ) {
		status_header( 404 );
		exit;
	}

	$orig_path = get_attached_file( $attachment_id );
	if ( ! $allow_original && $orig_path && wp_normalize_path( $orig_path ) === wp_normalize_path( $path ) ) {
		status_header( 403 );
		exit;
	}

	$mime = wp_check_filetype( $path );
	$type = '' !== (string) $type ? (string) $type : ( ! empty( $mime['type'] ) ? $mime['type'] : 'application/octet-stream' );
	$name = basename( $path );
	if ( '' !== sanitize_file_name( (string) $file_name ) ) {
		$name = sanitize_file_name( (string) $file_name );
	} elseif ( $attachment_id ) {
		$title = get_the_title( $attachment_id );
		if ( $title ) {
			$ext  = pathinfo( $path, PATHINFO_EXTENSION );
			$name = sanitize_file_name( $title . ( $ext ? '.' . $ext : '' ) );
		}
	}

	mankai_gallery_range_send_file(
		$path,
		array(
			'type'        => $type,
			'disposition' => $as_download ? 'attachment' : 'inline',
			'filename'    => $name,
			'cache'       => mankai_portal_gallery_image_cache_control(),
		)
	);
	if ( $delete_after ) {
		wp_delete_file( $path );
	}
	exit;
}

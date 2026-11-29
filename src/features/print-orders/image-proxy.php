<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dedicated HMAC delivery for print-order card.jpg / fulfill.jpg.
 *
 * Flag `cp_print_img=1`. Salt `wp_salt('cp_print_img')`. Not a gallery
 * public token. Loaded from print-orders/domain.php.
 */

add_action( 'init', 'mankai_portal_maybe_serve_print_image', 5 );

/**
 * Canonical print image variant. `thumb` is an alias for `card`.
 *
 * @param string $variant Requested variant.
 * @return string card|fulfill|other
 */
function mankai_print_img_canonical_variant( $variant ) {
	$variant = sanitize_key( (string) $variant );
	if ( 'thumb' === $variant ) {
		return 'card';
	}
	return $variant;
}

/**
 * Signed query args for a print-order image. Locator is not authorization.
 *
 * Payload: order_id|line_id|variant|exp. No `u=`, no public token.
 *
 * @param int    $order_id Payment / print-order post ID.
 * @param int    $line_id  1-based line id.
 * @param string $variant  card|thumb|fulfill.
 * @param int    $exp      Unix expiry; 0 = now + DAY_IN_SECONDS.
 * @return array<string,int|string>
 */
function mankai_print_img_signed_query_args( $order_id, $line_id, $variant, $exp = 0 ) {
	$order_id = absint( $order_id );
	$line_id  = absint( $line_id );
	$variant  = mankai_print_img_canonical_variant( $variant );
	if ( ! $order_id || ! $line_id || ! in_array( $variant, array( 'card', 'fulfill' ), true ) ) {
		return array();
	}

	$exp = absint( $exp );
	if ( ! $exp ) {
		$exp = time() + ( defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
	}

	$payload = implode(
		'|',
		array(
			$order_id,
			$line_id,
			$variant,
			$exp,
		)
	);
	$sig     = hash_hmac( 'sha256', $payload, wp_salt( 'cp_print_img' ) );

	return array(
		'o'   => $order_id,
		'l'   => $line_id,
		'v'   => $variant,
		'exp' => $exp,
		'sig' => $sig,
	);
}

/**
 * Public URL for a print-order image variant.
 *
 * @param int                 $order_id Payment post ID.
 * @param int                 $line_id  1-based line id.
 * @param string              $variant  card|thumb|fulfill.
 * @param array<string,mixed> $extra    Optional `dl` / `download`.
 * @return string
 */
function mankai_print_img_url( $order_id, $line_id, $variant, $extra = array() ) {
	$signed = mankai_print_img_signed_query_args( $order_id, $line_id, $variant );
	if ( empty( $signed ) ) {
		return '';
	}
	$args = array_merge( array( 'cp_print_img' => '1' ), $signed );
	if ( ! empty( $extra['download'] ) || ! empty( $extra['dl'] ) ) {
		$args['dl'] = '1';
	}
	return add_query_arg( $args, home_url( '/' ) );
}

/**
 * Render-time card URL. Stores the rel path; signs late. Empty when the
 * line has no print copy (legacy attachment / stored thumb still used).
 *
 * @param int                 $order_id   Payment post ID.
 * @param array<string,mixed> $item       Stored line.
 * @param int                 $line_index 0-based fallback when print_line_id is missing.
 * @return string
 */
function mankai_print_item_card_url( $order_id, array $item, $line_index = 0 ) {
	$order_id = absint( $order_id );
	$line_id  = absint( $item['print_line_id'] ?? 0 );
	if ( ! $line_id ) {
		$line_id = absint( $line_index ) + 1;
	}
	$rel = trim( (string) ( $item['print_blob_rel'] ?? '' ) );
	if ( ! $order_id || ! $line_id || '' === $rel ) {
		return '';
	}
	return mankai_print_img_url( $order_id, $line_id, 'card' );
}

/**
 * Staff / order-client for cards. Staff only for fulfill. Never a gallery token.
 *
 * @param int    $order_id Payment post ID.
 * @param string $variant  Canonical card|fulfill.
 * @return bool
 */
function mankai_print_img_request_authorized( $order_id, $variant ) {
	$order_id = absint( $order_id );
	$variant  = mankai_print_img_canonical_variant( $variant );
	if ( ! $order_id || ! in_array( $variant, array( 'card', 'fulfill' ), true ) ) {
		return false;
	}
	if ( 'print_order' !== (string) get_post_meta( $order_id, 'mankai_payment_category', true ) ) {
		return false;
	}
	if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
		return true;
	}
	if ( 'fulfill' === $variant ) {
		return false;
	}
	$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	if ( $uid <= 0 ) {
		return false;
	}
	return (int) get_post_meta( $order_id, 'mankai_client_user_id', true ) === $uid;
}

/**
 * Resolve a line from stored items (print_line_id or 1-based index).
 *
 * @param int $order_id Payment post ID.
 * @param int $line_id  1-based line id.
 * @return array<string,mixed>|null
 */
function mankai_print_img_find_line( $order_id, $line_id ) {
	$order_id = absint( $order_id );
	$line_id  = absint( $line_id );
	if ( ! $order_id || ! $line_id ) {
		return null;
	}
	$items = get_post_meta( $order_id, 'mankai_print_order_items', true );
	foreach ( (array) $items as $idx => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$lid = absint( $row['print_line_id'] ?? 0 );
		if ( ! $lid ) {
			$lid = absint( $idx ) + 1;
		}
		if ( $lid === $line_id ) {
			return $row;
		}
	}
	return null;
}

/**
 * Evaluate a signed print-image request without streaming.
 *
 * @param array<string,mixed>|null $req Request args (`$_GET` when null).
 * @return array<string,mixed>|null Null when this is not a print-image request.
 */
function mankai_print_img_evaluate_request( $req = null ) {
	$req = is_array( $req ) ? $req : mankai_request_get_source(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( empty( $req['cp_print_img'] ) ) {
		return null;
	}

	$order_id = absint( $req['o'] ?? 0 );
	$line_id  = absint( $req['l'] ?? 0 );
	$variant  = mankai_print_img_canonical_variant( $req['v'] ?? 'card' );
	$exp      = absint( $req['exp'] ?? 0 );
	$sig      = sanitize_text_field( (string) ( $req['sig'] ?? '' ) );

	if ( ! $order_id || ! $line_id || ! $exp || ! $sig ) {
		return array( 'status' => 400 );
	}
	if ( ! in_array( $variant, array( 'card', 'fulfill' ), true ) ) {
		return array( 'status' => 400 );
	}
	if ( time() > $exp ) {
		return array( 'status' => 403 );
	}

	$payload  = implode(
		'|',
		array(
			$order_id,
			$line_id,
			$variant,
			$exp,
		)
	);
	$expected = hash_hmac( 'sha256', $payload, wp_salt( 'cp_print_img' ) );
	if ( ! hash_equals( $expected, $sig ) ) {
		return array( 'status' => 403 );
	}

	if ( ! mankai_print_img_request_authorized( $order_id, $variant ) ) {
		return array( 'status' => 403 );
	}

	$item = mankai_print_img_find_line( $order_id, $line_id );
	if ( ! is_array( $item ) ) {
		return array( 'status' => 404 );
	}

	$path = ( 'fulfill' === $variant )
		? ( function_exists( 'mankai_print_line_fulfill_path' ) ? mankai_print_line_fulfill_path( $item ) : '' )
		: ( function_exists( 'mankai_print_line_card_path' ) ? mankai_print_line_card_path( $item ) : '' );

	if ( '' === $path ) {
		return array( 'status' => 404 );
	}

	return array(
		'status'   => 200,
		'order_id' => $order_id,
		'line_id'  => $line_id,
		'variant'  => $variant,
		'path'     => $path,
		'download' => ! empty( $req['dl'] ),
	);
}

/**
 * Stream a confined print JPEG.
 *
 * @param string $path        Absolute path already evaluated as safe.
 * @param bool   $as_download Content-Disposition: attachment.
 * @return void
 */
function mankai_print_img_send_file( $path, $as_download = false ) {
	$path = wp_normalize_path( (string) $path );
	if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
		status_header( 404 );
		exit;
	}
	if ( function_exists( 'mankai_print_path_is_safe' ) && ! mankai_print_path_is_safe( $path ) ) {
		status_header( 403 );
		exit;
	}

	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	$name = basename( $path );
	header( 'Content-Type: image/jpeg' );
	header( 'Content-Length: ' . (string) filesize( $path ) );
	header( 'X-Content-Type-Options: nosniff' );
	if ( $as_download ) {
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	} else {
		header( 'Content-Disposition: inline; filename="' . $name . '"' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	readfile( $path );
	exit;
}

/**
 * Serve signed print-image requests (`cp_print_img=1`).
 *
 * @return void
 */
function mankai_portal_maybe_serve_print_image() {
	$result = mankai_print_img_evaluate_request();
	if ( null === $result ) {
		return;
	}
	if ( 200 !== (int) ( $result['status'] ?? 0 ) ) {
		status_header( (int) $result['status'] );
		exit;
	}
	mankai_print_img_send_file( (string) ( $result['path'] ?? '' ), ! empty( $result['download'] ) );
}

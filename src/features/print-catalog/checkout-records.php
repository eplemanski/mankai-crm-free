<?php
/**
 * Print cart checkouts: one record per payment.
 *
 * A client can order prints from the same gallery again and again, so everything that says "this
 * payment is recorded" belongs to the payment (a Stripe Checkout Session or a PayPal order), never
 * to the client and gallery. The cart a payment was priced from is kept with that payment too, so
 * a second checkout started before the first is paid can't change what the first one records.
 *
 * Checkouts started before this file shipped kept one row per client and gallery; the returns
 * still read that row when a payment has none of its own.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key for everything stored about one payment.
 *
 * @param string $gateway     stripe|paypal.
 * @param string $payment_ref Stripe Checkout Session id or PayPal order id.
 * @return string '' when either part is missing.
 */
function mankai_portal_ucart_payment_token( $gateway, $payment_ref ) {
	$gateway     = sanitize_key( (string) $gateway );
	$payment_ref = sanitize_text_field( (string) $payment_ref );
	if ( '' === $gateway || '' === $payment_ref ) {
		return '';
	}
	return $gateway . '_' . $payment_ref;
}

/**
 * Key the older checkouts used: one per client and gallery.
 *
 * @param int $user_id    Client.
 * @param int $gallery_id Gallery.
 * @return string
 */
function mankai_portal_ucart_legacy_token( $user_id, $gallery_id ) {
	return absint( $user_id ) . '_' . absint( $gallery_id );
}

/**
 * Where a return goes once the payment is handled: back to the gallery.
 *
 * @param string $gateway     stripe|paypal.
 * @param string $payment_ref Stripe Checkout Session id or PayPal order id.
 * @return string Transient name.
 */
function mankai_portal_ucart_dedup_key( $gateway, $payment_ref ) {
	return 'stripe' === $gateway
		? 'mankai_uc_stripe_done_' . md5( (string) $payment_ref )
		: 'mankai_uc_pp_done_' . (string) $payment_ref;
}

/**
 * Whether this payment has already become a print order.
 *
 * @param string $gateway     stripe|paypal.
 * @param string $payment_ref Stripe Checkout Session id or PayPal order id.
 * @return bool
 */
function mankai_portal_ucart_payment_is_recorded( $gateway, $payment_ref ) {
	$token = mankai_portal_ucart_payment_token( $gateway, $payment_ref );
	if ( '' === $token ) {
		return false;
	}
	if ( function_exists( 'mankai_pi_stripe_done_id' ) && mankai_pi_stripe_done_id( 'ucart', $token ) ) {
		return true;
	}
	// Orders recorded before per-payment markers existed left only this.
	return (bool) get_transient( mankai_portal_ucart_dedup_key( $gateway, $payment_ref ) );
}

/**
 * Keep the cart and address a checkout was priced from, under that payment.
 *
 * @param string              $token      From mankai_portal_ucart_payment_token().
 * @param array<int,mixed>    $cart       Cart rows as priced.
 * @param array<string,mixed> $shipping   Shipping address.
 * @param int                 $user_id    Client.
 * @param int                 $gallery_id Gallery.
 * @param string              $cs_id      Stripe Checkout Session id (the pending sweep asks Stripe about it).
 * @return void
 */
function mankai_portal_ucart_remember_checkout( $token, array $cart, array $shipping, $user_id, $gallery_id, $cs_id = '' ) {
	if ( '' === $token || ! function_exists( 'mankai_pi_stripe_pending_put' ) ) {
		return;
	}
	mankai_pi_stripe_pending_put(
		'ucart',
		$token,
		array(
			'status'     => 'pending_payment',
			'cart'       => $cart,
			'shipping'   => $shipping,
			'user_id'    => absint( $user_id ),
			'gallery_id' => absint( $gallery_id ),
			'cs_id'      => sanitize_text_field( (string) $cs_id ),
		)
	);
}

/**
 * The cart and address to record for a payment: the ones kept with the payment, then a PayPal
 * order's own context, then (checkouts started before per-payment rows) the client's latest
 * checkout for this gallery.
 *
 * @param string     $token      From mankai_portal_ucart_payment_token().
 * @param int        $user_id    Client.
 * @param int        $gallery_id Gallery.
 * @param array|null $pp_ctx     PayPal order context, when there is one.
 * @return array{cart: array, shipping: array, legacy: bool}
 */
function mankai_portal_ucart_checkout_payload( $token, $user_id, $gallery_id, $pp_ctx = null ) {
	$pick = static function ( $row, $key ) {
		return ( is_array( $row ) && ! empty( $row[ $key ] ) && is_array( $row[ $key ] ) ) ? $row[ $key ] : null;
	};

	$own    = function_exists( 'mankai_pi_stripe_pending_get' ) ? mankai_pi_stripe_pending_get( 'ucart', $token ) : null;
	$source = $pick( $own, 'cart' ) ? $own : ( $pick( $pp_ctx, 'cart' ) ? $pp_ctx : null );
	$legacy = null === $source;
	if ( $legacy && function_exists( 'mankai_pi_stripe_pending_get' ) ) {
		$source = mankai_pi_stripe_pending_get( 'ucart', mankai_portal_ucart_legacy_token( $user_id, $gallery_id ) );
	}

	$cart = $pick( $source, 'cart' );
	if ( null === $cart && $legacy ) {
		$cart = get_transient( 'mankai_ucart_pending_' . absint( $user_id ) . '_' . absint( $gallery_id ) );
	}
	$shipping = $pick( $source, 'shipping' );
	if ( null === $shipping && $legacy ) {
		$shipping = get_transient( 'mankai_ucart_ship_' . absint( $user_id ) . '_' . absint( $gallery_id ) );
	}
	if ( ! is_array( $shipping ) ) {
		$shipping = (array) get_user_meta( absint( $user_id ), '_mankai_portal_shipping_address', true );
	}

	return array(
		'cart'     => is_array( $cart ) ? $cart : array(),
		'shipping' => $shipping,
		'legacy'   => $legacy,
	);
}

/**
 * Send the client back to the gallery after a return has been handled.
 *
 * @param int $gallery_id Gallery.
 * @return void
 */
function mankai_portal_ucart_return_redirect( $gallery_id ) {
	$redirect = function_exists( 'mankai_portal_get_view_gallery_url' )
		? mankai_portal_get_view_gallery_url( $gallery_id )
		: home_url();
	if ( function_exists( 'mankai_portal_stripe_browser_redirect' ) ) {
		mankai_portal_stripe_browser_redirect( $redirect );
	} elseif ( empty( $GLOBALS['mankai_paypal_webhook_fulfill'] ) && empty( $GLOBALS['mankai_stripe_webhook_fulfill'] ) && ! headers_sent() ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * A payment is a print order now (recorded by this request or found already recorded): mark it,
 * empty the client's cart for this gallery, queue the thank-you, and go back to the gallery.
 *
 * @param string $gateway     stripe|paypal.
 * @param string $payment_ref Stripe Checkout Session id or PayPal order id.
 * @param int    $payment_id  The print order (payment post).
 * @param int    $user_id     Client.
 * @param int    $gallery_id  Gallery.
 * @param bool   $legacy      Whether the cart came from the older per-client row.
 * @return void
 */
function mankai_portal_ucart_finish( $gateway, $payment_ref, $payment_id, $user_id, $gallery_id, $legacy ) {
	$user_id    = absint( $user_id );
	$gallery_id = absint( $gallery_id );
	if ( function_exists( 'mankai_pi_stripe_done_set' ) ) {
		mankai_pi_stripe_done_set( 'ucart', mankai_portal_ucart_payment_token( $gateway, $payment_ref ), (int) $payment_id );
	}
	set_transient( mankai_portal_ucart_dedup_key( $gateway, $payment_ref ), 1, apply_filters( 'mankai_portal_stripe_checkout_dedup_ttl', YEAR_IN_SECONDS, 'unified_print_order' ) );
	if ( $legacy && function_exists( 'mankai_pi_stripe_pending_delete' ) ) {
		mankai_pi_stripe_pending_delete( 'ucart', mankai_portal_ucart_legacy_token( $user_id, $gallery_id ) );
	}
	delete_transient( 'mankai_ucart_pending_' . $user_id . '_' . $gallery_id );
	delete_transient( 'mankai_ucart_ship_' . $user_id . '_' . $gallery_id );
	delete_transient( 'mankai_ucart_' . $user_id . '_' . $gallery_id );
	delete_transient( 'mankai_ucart_' . $user_id );

	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	// A6-31: one reader for a payment's worth; `payment_amount` is a legacy mirror.
	$amount = function_exists( 'mankai_portal_payment_get_display_gross_amount' )
		? (float) mankai_portal_payment_get_display_gross_amount( $payment_id )
		: (float) get_post_meta( $payment_id, 'mankai_amount', true );
	set_transient(
		'mankai_print_order_success_' . $user_id,
		array(
			'payment_id' => (int) $payment_id,
			'amount'     => $amount,
			'currency'   => function_exists( 'mankai_portal_get_currency' ) && $session_id ? mankai_portal_get_currency( $session_id ) : mankai_portal_get_default_currency(),
		),
		HOUR_IN_SECONDS
	);

	mankai_portal_ucart_return_redirect( $gallery_id );
}

/**
 * Record the print order for a payment exactly once. The browser return and the webhook can
 * arrive together: one records, the other finds the order already there.
 *
 * @param string              $gateway     stripe|paypal.
 * @param string              $payment_ref Stripe Checkout Session id or PayPal order id.
 * @param string              $txn_id      Stripe payment intent or PayPal capture id.
 * @param int                 $gallery_id  Gallery.
 * @param int                 $user_id     Client.
 * @param array<int,mixed>    $cart        Cart rows the payment was priced from.
 * @param float               $amount      Amount charged.
 * @param array<string,mixed> $shipping    Shipping address.
 * @return int The print order (payment post); 0 when another request holds it or it failed.
 */
function mankai_portal_ucart_record_once( $gateway, $payment_ref, $txn_id, $gallery_id, $user_id, array $cart, $amount, array $shipping ) {
	$lock = 'ucart:' . mankai_portal_ucart_payment_token( $gateway, $payment_ref );
	if ( ! function_exists( 'mankai_pi_capture_lock_acquire' ) || ! mankai_pi_capture_lock_acquire( $lock ) ) {
		return 0;
	}
	try {
		$found = ( '' !== (string) $txn_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) )
			? (int) mankai_portal_find_payment_id_by_gateway_transaction_id( $txn_id )
			: 0;
		if ( $found || mankai_portal_ucart_payment_is_recorded( $gateway, $payment_ref ) ) {
			return $found;
		}
		return (int) mankai_portal_record_unified_print_order( $gallery_id, $user_id, $cart, $amount, $gateway, $txn_id, $shipping );
	} finally {
		mankai_pi_capture_lock_release( $lock );
	}
}

/**
 * Price every cart line again from the shops as they are now. A line whose price changed takes
 * the new price; a line that can't be bought any more (shop off, size off, option gone) is dropped.
 * Lines from the old catalog (no shop) are left as they were priced.
 *
 * @param array<int,mixed> $cart Cart rows.
 * @return array{cart: array<int,array<string,mixed>>, changed: bool}
 */
function mankai_portal_ucart_reprice( array $cart ) {
	$out     = array();
	$changed = false;
	foreach ( $cart as $row ) {
		if ( ! is_array( $row ) ) {
			$changed = true;
			continue;
		}
		if ( empty( $row['shop_id'] ) || ! function_exists( 'mankai_portal_print_shop_compile_cart_line' ) ) {
			$out[] = $row;
			continue;
		}
		$qty  = max( 1, absint( $row['qty'] ?? 1 ) );
		$vars = is_array( $row['variations'] ?? null ) ? $row['variations'] : array();
		$line = mankai_portal_print_shop_compile_cart_line( (string) $row['shop_id'], (string) ( $row['size_key'] ?? '' ), (string) ( $vars['finish'] ?? '' ), (string) ( $vars['frame_type'] ?? '' ), $qty );
		if ( empty( $line['ok'] ) ) {
			$changed = true;
			continue;
		}
		if ( abs( (float) $line['unit_price'] - (float) ( $row['unit_price'] ?? 0 ) ) >= 0.005 ) {
			$row['unit_price'] = (float) $line['unit_price'];
			$row['line_total'] = round( (float) $line['unit_price'] * $qty, 2 );
			$changed           = true;
		}
		$out[] = $row;
	}
	return array(
		'cart'    => $out,
		'changed' => $changed,
	);
}

/**
 * Stop a checkout whose cart no longer matches the shops: save the repriced cart and tell the page
 * to show it again, so the client never pays a price they haven't seen.
 *
 * @param string           $cart_key Transient holding the cart.
 * @param array<int,mixed> $cart     Cart rows.
 * @return array<int,array<string,mixed>> The cart, unchanged, when nothing moved.
 */
function mankai_portal_ucart_reprice_or_stop( $cart_key, array $cart ) {
	$check = mankai_portal_ucart_reprice( $cart );
	if ( ! $check['changed'] ) {
		return $cart;
	}
	set_transient( $cart_key, $check['cart'], 2 * HOUR_IN_SECONDS );
	wp_send_json_error(
		array(
			'code'    => 'cart_changed',
			'message' => __( 'Some prints in your cart changed price or are no longer offered. Check your cart, then check out again.', 'mankai-crm' ),
		)
	);
	return $check['cart'];
}

/**
 * The shipping address posted with a checkout, or null when a required field is missing.
 *
 * @return array<string,string>|null
 */
function mankai_portal_ucart_posted_shipping_address() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );
	$address = array();
	foreach ( array( 'line1', 'line2', 'city', 'state', 'zip', 'country' ) as $part ) {
		$address[ $part ] = isset( $_POST[ 'ship_' . $part ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ 'ship_' . $part ] ) ) : '';
		if ( '' === $address[ $part ] && 'line2' !== $part ) {
			return null;
		}
	}
	return $address;
}

/**
 * Order lines keep which photo they print (the gallery, the blob: new uploads have no media
 * library attachment, and the file name) so the order card, the order ZIP and the print copy can
 * find it, and the names of their options as they were when ordered.
 *
 * @param array<int,array<string,mixed>> $order_items From mankai_portal_print_order_cart_to_order_items().
 * @param array<int,mixed>               $cart        The cart the lines came from (same order).
 * @param int                            $gallery_id  Gallery.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_ucart_order_items_with_details( array $order_items, array $cart, $gallery_id ) {
	$names = array();
	foreach ( (array) ( function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array() ) as $img ) {
		$names[ absint( $img['attachment_id'] ?? 0 ) . ':' . absint( $img['blob_id'] ?? 0 ) ] = (string) ( $img['filename'] ?? '' );
	}
	$rows = array_values( array_filter( $cart, 'is_array' ) );
	foreach ( $order_items as $i => $item ) {
		$row  = $rows[ $i ] ?? array();
		$blob = absint( $row['blob_id'] ?? 0 );
		$att  = absint( $item['attachment_id'] ?? 0 );
		$vars = is_array( $row['variations'] ?? null ) ? $row['variations'] : array();

		$order_items[ $i ]['gallery_id'] = absint( $gallery_id );
		if ( $blob ) {
			$order_items[ $i ]['blob_id'] = $blob;
		}
		$order_items[ $i ]['filename']      = $names[ $att . ':' . $blob ] ?? '';
		$order_items[ $i ]['options_label'] = ( '' === (string) ( $row['options_label'] ?? '' ) && ! empty( $row['shop_id'] ) && function_exists( 'mankai_portal_print_shop_options_label' ) )
			? mankai_portal_print_shop_options_label( (string) $row['shop_id'], (string) ( $vars['finish'] ?? '' ), (string) ( $vars['frame_type'] ?? '' ) )
			: (string) ( $row['options_label'] ?? '' );
	}
	return $order_items;
}

/**
 * A print's width and height turned to match the photo: an 8 × 10 of a landscape photo is
 * 10 × 8, so the preview, the order card and the fulfilment crop (mankai_portal_generate_crop())
 * agree. The client page sends the photo's orientation; anything else keeps the size as listed.
 *
 * @param float  $w           Width in inches, as the shop lists it.
 * @param float  $h           Height in inches.
 * @param string $orientation landscape|portrait (anything else: as listed).
 * @return array{0: float, 1: float} Width, height.
 */
function mankai_portal_ucart_oriented_size( $w, $h, $orientation ) {
	$long  = max( (float) $w, (float) $h );
	$short = min( (float) $w, (float) $h );
	if ( 'landscape' === $orientation ) {
		return array( $long, $short );
	}
	if ( 'portrait' === $orientation ) {
		return array( $short, $long );
	}
	return array( (float) $w, (float) $h );
}

/**
 * The size a cart line shows and the order keeps: the print's inches after mankai_portal_ucart_oriented_size(),
 * worded like the shop window ("10 × 8 in"), so the cart, the order and its emails say what the client chose.
 *
 * @param float  $w        Width in inches, turned to match the photo.
 * @param float  $h        Height in inches.
 * @param string $fallback What to keep when the size has no inches.
 * @return string
 */
function mankai_portal_ucart_size_label( $w, $h, $fallback = '' ) {
	if ( (float) $w <= 0 || (float) $h <= 0 ) {
		return (string) $fallback;
	}
	$inches = static function ( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
	};
	return sprintf(
		/* translators: 1: print width, 2: print height, both in inches. */
		__( '%1$s × %2$s in', 'mankai-crm' ),
		$inches( $w ),
		$inches( $h )
	);
}

/**
 * The thumbnail a cart line shows: the gallery's client thumbnail, else the media library's.
 * A blob photo never falls back to a public upload URL.
 *
 * @param int $gallery_id    Gallery.
 * @param int $attachment_id Attachment (0 for blob photos).
 * @param int $blob_id       Blob (0 for attachments).
 * @param int $user_id       The client.
 * @return string
 */
function mankai_portal_ucart_thumb_url( $gallery_id, $attachment_id, $blob_id, $user_id ) {
	$url = '';
	if ( function_exists( 'mankai_portal_gallery_client_image_url' ) ) {
		$context = array(
			'user_id'      => $user_id,
			'public_token' => '',
			'is_delivered' => true,
			'blob_id'      => $blob_id,
		);
		$url     = (string) mankai_portal_gallery_client_image_url( $gallery_id, $attachment_id, 'thumb', $context );
	}
	if ( '' === $url && $attachment_id && function_exists( 'mankai_private_media_delivery_url' ) ) {
		$url = (string) mankai_private_media_delivery_url( $attachment_id );
	} elseif ( '' === $url && $attachment_id ) {
		foreach ( array( 'thumbnail', 'medium', 'medium_large' ) as $size ) {
			$url = '' === $url ? (string) wp_get_attachment_image_url( $attachment_id, $size ) : $url;
		}
	}
	if ( $blob_id && '' !== $url && function_exists( 'mankai_portal_gallery_url_is_public_upload' ) && mankai_portal_gallery_url_is_public_upload( $url ) ) {
		$url = '';
	}
	return $url;
}

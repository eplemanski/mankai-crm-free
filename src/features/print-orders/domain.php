<?php
/**
 * Print-order domain (eager): extra-photo pricing, checkout, capture, email, tracking.
 * Staff page UI stays in renderer.php (lazy, SLS-08).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/payment-integrity/loader.php';
}

require_once __DIR__ . '/copy-store.php';
require_once __DIR__ . '/image-proxy.php';
// B2-13: print orders beside an invoice account's payment history.
require_once __DIR__ . '/invoice-history.php';

/**
 * Sanitize an upsell-pricing rule set (shared by the global option and per
 * session-type overrides). Accepts either legacy or new field names.
 *
 * @param array $raw Raw POST / stored values.
 * @return array{per_photo_rate:float,whole_gallery_enabled:int,whole_gallery_price:float,extras_cap_mode:string}
 */
function mankai_portal_sanitize_upsell_pricing( $raw ) {
	$raw = is_array( $raw ) ? $raw : array();

	// Per-photo rate: prefer new key, fall back to the legacy additional_photo_rate.
	$per_photo = $raw['per_photo_rate'] ?? ( $raw['additional_photo_rate'] ?? 0 );

	$cap_raw  = isset( $raw['extras_cap_mode'] ) ? sanitize_key( (string) $raw['extras_cap_mode'] ) : 'off';
	$cap_mode = in_array( $cap_raw, array( 'off', 'hard', 'warn' ), true ) ? $cap_raw : 'off';

	return array(
		'per_photo_rate'        => max( 0, (float) $per_photo ),
		'whole_gallery_enabled' => empty( $raw['whole_gallery_enabled'] ) ? 0 : 1,
		'whole_gallery_price'   => max( 0, (float) ( $raw['whole_gallery_price'] ?? 0 ) ),
		'extras_cap_mode'       => $cap_mode,
	);
}
/**
 * Get the global extra-photo pricing configuration (formerly "selection pricing").
 *
 * Transparently migrates the legacy shape (additional_photo_rate +
 * full_gallery_discount_*) to the new per_photo_rate / whole_gallery_* fields.
 *
 * @return array{per_photo_rate:float,whole_gallery_enabled:int,whole_gallery_price:float,extras_cap_mode:string}
 */
function mankai_portal_get_selection_pricing() {
	$defaults = array(
		'per_photo_rate'        => 0,
		'whole_gallery_enabled' => 0,
		'whole_gallery_price'   => 0,
		'extras_cap_mode'       => 'off',
	);
	$saved    = get_option( 'mankai_portal_selection_pricing', array() );
	if ( ! is_array( $saved ) ) {
		return $defaults;
	}

	// Legacy → new migration (in-memory; persisted on next save).
	if ( ! array_key_exists( 'per_photo_rate', $saved ) && array_key_exists( 'additional_photo_rate', $saved ) ) {
		$saved['per_photo_rate'] = (float) $saved['additional_photo_rate'];
	}

	$merged = array_merge( $defaults, $saved );

	return array(
		'per_photo_rate'        => max( 0, (float) $merged['per_photo_rate'] ),
		'whole_gallery_enabled' => empty( $merged['whole_gallery_enabled'] ) ? 0 : 1,
		'whole_gallery_price'   => max( 0, (float) $merged['whole_gallery_price'] ),
		'extras_cap_mode'       => in_array( $merged['extras_cap_mode'], array( 'off', 'hard', 'warn' ), true ) ? $merged['extras_cap_mode'] : 'off',
	);
}
/**
 * Read the effective extra-photo rules for a gallery/session, resolving a
 * session-type override on top of the global default.
 *
 * Resolution order:
 *   1. The session's copy of its type's `upsell` sub-array when `override` is on → full replace.
 *   2. Otherwise the global option.
 *   3. A per-gallery `additional_photo_rate` meta (> 0) always wins for the
 *      per-photo rate (existing behaviour preserved).
 *
 * @param int $session_id Session post ID (0 when unknown).
 * @param int $gallery_id Gallery post ID (0 when unknown).
 * @return array{per_photo_rate:float,whole_gallery_enabled:int,whole_gallery_price:float,extras_cap_mode:string,source:string}
 */
function mankai_portal_get_upsell_config( $session_id = 0, $gallery_id = 0 ) {
	$config           = mankai_portal_get_selection_pricing();
	$config['source'] = 'global';

	$session_id = absint( $session_id );
	if ( $session_id ) {
		$s_type = (string) get_post_meta( $session_id, 'mankai_session_type', true );
		if ( '' !== $s_type && function_exists( 'mankai_portal_session_type_row' ) ) {
			$st = mankai_portal_session_type_row( $session_id ); // The rules the session was booked with.
			if ( is_array( $st ) && ! empty( $st['upsell'] ) && is_array( $st['upsell'] ) && ! empty( $st['upsell']['override'] ) ) {
				$override           = mankai_portal_sanitize_upsell_pricing( $st['upsell'] );
				$override['source'] = 'session_type';
				$config             = $override;
			}
		}
	}

	// Per-gallery rate override for the per-photo rate only.
	$gallery_id = absint( $gallery_id );
	if ( $gallery_id ) {
		$gallery_rate = (float) get_post_meta( $gallery_id, 'mankai_additional_photo_rate', true );
		if ( $gallery_rate > 0 ) {
			$config['per_photo_rate'] = $gallery_rate;
		}
	}

	return $config;
}
/**
 * Compute the server-side charge for extra selections.
 *
 * @param int    $extras_count Photos selected beyond the included count.
 * @param array  $config       Extra-photo config from mankai_portal_get_upsell_config().
 * @param string $mode         'per_photo' or 'whole_gallery' (client's choice).
 * @return float Amount to charge (rounded to 2 dp).
 */
function mankai_portal_calc_upsell_charge( $extras_count, $config, $mode = 'per_photo' ) {
	$extras_count = max( 0, (int) $extras_count );
	if ( $extras_count <= 0 ) {
		return 0.0;
	}
	$config = is_array( $config ) ? $config : array();

	$whole_enabled = ! empty( $config['whole_gallery_enabled'] ) && (float) ( $config['whole_gallery_price'] ?? 0 ) > 0;
	if ( 'whole_gallery' === $mode && $whole_enabled ) {
		return round( (float) $config['whole_gallery_price'], 2 );
	}

	return round( $extras_count * (float) ( $config['per_photo_rate'] ?? 0 ), 2 );
}
/**
 * Effective included-image count for a gallery (session meta, session type preset, gallery selection_limit).
 *
 * @param array $gallery Gallery row from mankai_portal_get_gallery().
 * @return int
 */
function mankai_portal_resolve_included_images_for_gallery( $gallery ) {
	$gallery    = is_array( $gallery ) ? $gallery : array();
	$session_id = (int) ( $gallery['session_id'] ?? 0 );
	$sel_limit  = (int) ( $gallery['selection_limit'] ?? 0 );
	$included   = 0;
	if ( $session_id && function_exists( 'mankai_portal_session_included_images' ) ) {
		$included = (int) mankai_portal_session_included_images( $session_id );
	}
	$granted = 0;
	if ( $session_id && function_exists( 'mankai_testimonial_incentive_photos_granted' ) ) {
		$granted = (int) mankai_testimonial_incentive_photos_granted( $session_id );
	} elseif ( $session_id ) {
		$granted = max( 0, (int) get_post_meta( $session_id, 'mankai_incentive_photos_granted', true ) );
	}
	if ( function_exists( 'mankai_testimonial_incentive_included_images' ) ) {
		return mankai_testimonial_incentive_included_images( $included, $granted, $sel_limit );
	}
	// Same rule as mankai_testimonial_incentive_included_images(): the gallery's limit wins when higher.
	return max( 0, $included + $granted, $sel_limit );
}
/**
 * Max extras beyond included: max( included, included × 2 ). Zero when included is 0.
 *
 * @param int $included_images Resolved included count.
 * @return int
 */
function mankai_portal_get_selection_extras_max_count( $included_images ) {
	$inc = max( 0, (int) $included_images );
	if ( $inc <= 0 ) {
		return 0;
	}
	$raw = max( $inc, $inc * 2 );
	return (int) apply_filters( 'mankai_portal_selection_extras_max_count', $raw, $inc );
}
// ─── Get print products ───────────────────────────────────────
function mankai_portal_get_print_products( $active_only = false ) {
	$products = get_option( MANKAI_PORTAL_OPT_PRINT_PRODUCTS, array() );
	if ( ! is_array( $products ) ) {
		return array();
	}
	if ( $active_only ) {
		$products = array_values(
			array_filter(
				$products,
				function ( $p ) {
					return ! empty( $p['active'] );
				}
			)
		);
	}
	return $products;
}
// ─── Reusable PayPal order creation ──────────────────────────
function mankai_portal_paypal_create_order_api( $amount, $currency, $description, $return_url, $cancel_url ) {
	if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
		$currency = mankai_portal_gateway_paypal_currency_code( $currency );
	}

	$client_id = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' );
	$secret    = mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_PAYPAL_SECRET );
	$mode      = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );

	if ( ! $client_id || ! $secret ) {
		return array( 'error' => __( 'PayPal is not configured.', 'mankai-crm' ) );
	}

	$base_url = ( 'live' === $mode ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';

	$token_resp = wp_remote_post(
		$base_url . '/v1/oauth2/token',
		array(
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $secret ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => 'grant_type=client_credentials',
		)
	);

	if ( is_wp_error( $token_resp ) ) {
		return array( 'error' => __( 'Could not connect to PayPal.', 'mankai-crm' ) );
	}
	$token_code   = wp_remote_retrieve_response_code( $token_resp );
	$token_body   = json_decode( wp_remote_retrieve_body( $token_resp ), true );
	$access_token = $token_body['access_token'] ?? '';
	if ( $token_code < 200 || $token_code >= 300 || ! $access_token ) {
		$hint = '';
		if ( is_array( $token_body ) ) {
			if ( ! empty( $token_body['error_description'] ) ) {
				$hint = ' ' . $token_body['error_description'];
			} elseif ( ! empty( $token_body['error'] ) && is_string( $token_body['error'] ) ) {
				$hint = ' ' . $token_body['error'];
			}
		}
		return array( 'error' => __( 'PayPal authentication failed.', 'mankai-crm' ) . $hint );
	}

	$order_resp = wp_remote_post(
		$base_url . '/v2/checkout/orders',
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'intent'              => 'CAPTURE',
					'purchase_units'      => array(
						array(
							'amount'      => array(
								'currency_code' => strtoupper( $currency ),
								'value'         => $amount,
							),
							'description' => substr( $description, 0, 127 ),
						),
					),
					'application_context' => array(
						'return_url' => $return_url,
						'cancel_url' => $cancel_url,
					),
				)
			),
		)
	);

	if ( is_wp_error( $order_resp ) ) {
		return array( 'error' => __( 'Could not create PayPal order.', 'mankai-crm' ) );
	}

	$order_code  = wp_remote_retrieve_response_code( $order_resp );
	$order_body  = json_decode( wp_remote_retrieve_body( $order_resp ), true );
	$approve_url = '';
	$order_id    = is_array( $order_body ) ? ( $order_body['id'] ?? '' ) : '';
	foreach ( (array) ( $order_body['links'] ?? array() ) as $link ) {
		if ( 'approve' === ( $link['rel'] ?? '' ) ) {
			$approve_url = $link['href'];
			break;
		}
	}

	if ( ! $approve_url ) {
		$detail = '';
		if ( is_array( $order_body ) ) {
			if ( ! empty( $order_body['message'] ) ) {
				$detail = (string) $order_body['message'];
			}
			if ( ! empty( $order_body['details'] ) && is_array( $order_body['details'] ) ) {
				foreach ( $order_body['details'] as $d ) {
					if ( ! empty( $d['issue'] ) ) {
						$detail .= ( $detail ? ' ' : '' ) . (string) $d['issue'];
					}
					if ( ! empty( $d['description'] ) ) {
						$detail .= ( $detail ? ' ' : '' ) . (string) $d['description'];
					}
				}
			}
		}
		if ( $detail ) {
			return array( 'error' => $detail );
		}
		if ( $order_code && ( $order_code < 200 || $order_code >= 300 ) ) {
			return array(
				'error' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'PayPal order failed (HTTP %d).', 'mankai-crm' ),
					(int) $order_code
				),
			);
		}
		return array( 'error' => __( 'Could not get PayPal approval URL.', 'mankai-crm' ) );
	}

	return array(
		'approve_url' => $approve_url,
		'order_id'    => $order_id,
	);
}
/**
 * Normalize a raw cart into priced order items using CURRENT product config
 * (called at checkout creation time, so the snapshot matches what was priced).
 *
 * @param array $cart_raw Raw cart rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_print_order_items_from_cart( array $cart_raw ) {
	$products = mankai_portal_get_print_products( false );
	$prod_map = array();
	foreach ( $products as $p ) {
		$prod_map[ $p['id'] ] = $p;
	}

	$order_items = array();
	foreach ( $cart_raw as $ci ) {
		if ( ! is_array( $ci ) ) {
			continue;
		}
		$prod_id    = sanitize_text_field( (string) ( $ci['product_id'] ?? '' ) );
		$qty        = max( 1, absint( $ci['qty'] ?? 1 ) );
		$att_id     = absint( $ci['attachment_id'] ?? 0 );
		$blob_id    = absint( $ci['blob_id'] ?? 0 );
		$unit_price = isset( $prod_map[ $prod_id ] ) ? (float) ( $prod_map[ $prod_id ]['price'] ?? 0 ) : 0;
		$row        = array(
			'product_id'    => $prod_id,
			'product_name'  => isset( $prod_map[ $prod_id ] ) ? $prod_map[ $prod_id ]['name'] : __( 'Product', 'mankai-crm' ),
			'qty'           => $qty,
			'price'         => round( $unit_price * $qty, 2 ),
			'unit_price'    => $unit_price,
			'attachment_id' => $att_id,
			'thumb_url'     => '',
		);
		if ( $blob_id ) {
			$row['blob_id'] = $blob_id;
		}
		$order_items[] = $row;
	}
	return $order_items;
}
/**
 * Find a pending print-order record by its gateway reference.
 *
 * @param string $gateway_ref PayPal order id or Stripe Checkout Session id.
 * @return int Post id or 0.
 */
function mankai_portal_print_order_find_pending( $gateway_ref ) {
	$gateway_ref = sanitize_text_field( (string) $gateway_ref );
	if ( '' === $gateway_ref || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return 0;
	}
	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => array( 'draft', 'publish' ),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'   => '_mankai_pp_order_id',
					'value' => $gateway_ref,
				),
			),
		)
	);
	return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
}
/**
 * Transition a pending print order to paid (idempotent: a second call on an
 * already-completed record is a no-op returning the post id).
 *
 * @param int    $pending_id Pending post id.
 * @param string $txn_id     Gateway capture / PaymentIntent id.
 * @param float  $amount     Captured amount.
 * @param string $currency   Captured ISO currency.
 * @return int The completed payment post id.
 */
function mankai_portal_print_order_complete_pending( $pending_id, $txn_id, $amount, $currency ) {
	$pending_id = absint( $pending_id );
	if ( ! $pending_id ) {
		return 0;
	}
	if ( 'completed' === (string) get_post_meta( $pending_id, 'mankai_payment_status', true ) ) {
		return $pending_id;
	}

	wp_update_post(
		array(
			'ID'          => $pending_id,
			'post_status' => 'publish',
		)
	);
	update_post_meta( $pending_id, 'mankai_amount', round( (float) $amount, 2 ) );
	update_post_meta( $pending_id, 'mankai_payment_amount', round( (float) $amount, 2 ) );
	update_post_meta( $pending_id, 'mankai_currency', strtoupper( sanitize_text_field( (string) $currency ) ) );
	update_post_meta( $pending_id, 'mankai_paid_at', current_time( 'mysql' ) );
	update_post_meta( $pending_id, 'mankai_payment_status', 'completed' );
	if ( '' !== (string) $txn_id ) {
		update_post_meta( $pending_id, 'mankai_gateway_transaction_id', sanitize_text_field( (string) $txn_id ) );
	}
	update_post_meta( $pending_id, 'mankai_print_order_status', 'paid' );

	return $pending_id;
}
// ─── PayPal: capture print order on return ───────────────────
add_action( 'init', 'mankai_portal_maybe_capture_print_order_return', 5 );
function mankai_portal_maybe_capture_print_order_return() {
	if ( empty( $_GET['cp_pp_capture'] ) || empty( $_GET['cp_pp_print_order'] ) || empty( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal return for a signed-in client: gallery ownership is checked and the order is captured and verified through PayPal.
		return;
	}
	if ( ! is_user_logged_in() ) {
		return;
	}

	$user_id    = get_current_user_id();
	$gallery_id = absint( $_GET['cp_pp_gallery'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal return for a signed-in client: gallery ownership is checked and the order is captured and verified through PayPal.
	$order_id   = sanitize_text_field( wp_unslash( (string) ( $_GET['token'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal return for a signed-in client: gallery ownership is checked and the order is captured and verified through PayPal.

	if ( ! $gallery_id || ! $order_id ) {
		return;
	}

	// Fast idempotency: completion already recorded (set only after commit).
	$done_key = 'mankai_pcap_' . $order_id;
	if ( get_transient( $done_key ) ) {
		return;
	}

	// Verify gallery ownership.
	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	if ( ! $gallery || (int) ( $gallery['client_user_id'] ?? 0 ) !== $user_id ) {
		return;
	}
	if ( function_exists( 'mankai_portal_gallery_print_order_guard' ) && true !== mankai_portal_gallery_print_order_guard( $gallery, $user_id ) ) {
		return;
	}

	// Atomic capture lock (invariant I8): shared PI helper; add_option uniqueness
	// is the decider. Key remains the raw PayPal order id (same option name as before).
	$lock_key = $order_id;
	if ( ! function_exists( 'mankai_pi_capture_lock_acquire' ) || ! mankai_pi_capture_lock_acquire( $lock_key ) ) {
		return;
	}

	try {
		mankai_portal_print_order_finalize_paypal_return( $order_id, $gallery, $gallery_id, $user_id, $done_key );
	} finally {
		if ( function_exists( 'mankai_pi_capture_lock_release' ) ) {
			mankai_pi_capture_lock_release( $lock_key );
		}
	}
}
/**
 * Expected PayPal print-order currency for a gallery (legacy cart path).
 *
 * The PayPal twin of {@see mankai_portal_stripe_print_expected_currency()}, and fail
 * closed for the same reason: a gallery attached to no Session - or to one whose
 * currency cannot be resolved - has NO expected currency, and the caller's gate
 * rejects ''. It must never substitute mankai_portal_get_default_currency(), which the
 * `?:` that stood inline here did: that code is read live from site settings, so
 * the "expected" currency of an in-flight checkout moved whenever the site default
 * moved. That is the same retroactive re-pricing the 2026-09 multi-currency audit
 * removed from mankai_portal_get_currency() itself, and on a site running more than one
 * currency it is the only value the expected side would have had in common with a
 * capture this site never priced.
 *
 * @param array|mixed $gallery Gallery row.
 * @return string Upper-case ISO code, or '' when it cannot be resolved.
 */
function mankai_portal_print_order_paypal_expected_currency( $gallery ) {
	$session_id = is_array( $gallery ) ? (int) ( $gallery['session_id'] ?? 0 ) : 0;
	$currency   = function_exists( 'mankai_portal_get_currency' )
		? (string) mankai_portal_get_currency( $session_id )
		: '';
	$currency   = strtoupper( trim( sanitize_text_field( $currency ) ) );
	if ( '' === $currency ) {
		return '';
	}
	// Guarded on a resolved code deliberately: the caller's gate treats '' as
	// unresolvable, and mankai_portal_gateway_paypal_currency_code() turns '' into the
	// site default - so the normaliser may only ever see a code that already
	// resolved, or it would put the very fallback this removes straight back.
	return function_exists( 'mankai_portal_gateway_paypal_currency_code' )
		? strtoupper( (string) mankai_portal_gateway_paypal_currency_code( $currency ) )
		: $currency;
}

/**
 * Finalize a PayPal print-order return under the capture lock (PAY-003).
 *
 * Durable path: a pending order record created before redirect carries the
 * expected total/currency and the priced cart snapshot; capture is verified
 * against that snapshot and the record transitions to paid. Legacy fallback
 * (checkouts started before this release): verify against the cart transient
 * with exact currency, and delete the cart only after the insert commits.
 *
 * @param string $order_id   PayPal order id.
 * @param array  $gallery    Gallery row (ownership already verified).
 * @param int    $gallery_id Gallery id.
 * @param int    $user_id    Current user.
 * @param string $done_key   Idempotency transient key.
 */
function mankai_portal_print_order_finalize_paypal_return( $order_id, $gallery, $gallery_id, $user_id, $done_key ) {
	$pending_id = mankai_portal_print_order_find_pending( $order_id );

	// Expected totals: pending snapshot (authoritative) or legacy cart math.
	$cart_key = 'mankai_pcart_' . $user_id . '_' . $gallery_id;
	$cart_raw = get_transient( $cart_key );

	if ( $pending_id ) {
		// A different user's return cannot complete someone else's pending order.
		if ( (int) get_post_meta( $pending_id, 'mankai_client_user_id', true ) !== (int) $user_id ) {
			return;
		}
		$expected_total    = (float) get_post_meta( $pending_id, '_mankai_po_expected_total', true );
		$expected_currency = strtoupper( (string) get_post_meta( $pending_id, '_mankai_po_expected_currency', true ) );
	} else {
		if ( ! is_array( $cart_raw ) || empty( $cart_raw ) ) {
			return;
		}
		if ( function_exists( 'mankai_portal_gallery_validate_print_cart_attachments' ) && ! mankai_portal_gallery_validate_print_cart_attachments( $gallery_id, $cart_raw, true ) ) {
			return;
		}
		$products = mankai_portal_get_print_products( true );
		$prod_map = array();
		foreach ( $products as $p ) {
			$prod_map[ $p['id'] ] = $p;
		}
		$expected_total = 0.0;
		foreach ( $cart_raw as $ci ) {
			if ( ! is_array( $ci ) ) {
				continue;
			}
			$prod_id = sanitize_text_field( (string) ( $ci['product_id'] ?? '' ) );
			$qty     = max( 1, absint( $ci['qty'] ?? 1 ) );
			if ( ! isset( $prod_map[ $prod_id ] ) ) {
				continue;
			}
			$expected_total += round( (float) ( $prod_map[ $prod_id ]['price'] ?? 0 ), 2 ) * $qty;
		}
		$expected_total    = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $expected_total ) : round( $expected_total, 2 );
		$expected_currency = mankai_portal_print_order_paypal_expected_currency( $gallery );
	}

	if ( $expected_total <= 0 || '' === $expected_currency ) {
		return;
	}

	// Verified capture (invariant I1): GET-first idempotent capture, exact
	// currency + amount; a mismatched capture is refunded automatically.
	if ( ! function_exists( 'mankai_pi_paypal_capture_order_verified' ) ) {
		return;
	}
	$result = mankai_pi_paypal_capture_order_verified(
		$order_id,
		array(
			'currency' => $expected_currency,
			'amount'   => $expected_total,
			'purpose'  => 'print_order',
		),
		false // Binding enforced implicitly via the pending record; legacy returns have no ctx.
	);
	if ( is_wp_error( $result ) ) {
		mankai_log( 'Mankai CRM: print order capture rejected (' . $result->get_error_code() . ') order=' . $order_id . ' gallery=' . $gallery_id );
		return; // Cart + pending record preserved: the customer can retry.
	}

	$txn_id   = (string) $result['txn_id'];
	$amount   = (float) $result['amount'];
	$currency = (string) $result['currency'];

	// Capture-id dedup: if any completed payment already carries this txn,
	// the order was fulfilled by an earlier request (stale browser/replay).
	if ( function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) {
		$existing = mankai_portal_find_payment_id_by_gateway_transaction_id( $txn_id );
		if ( $existing && $existing !== $pending_id ) {
			set_transient( $done_key, 1, HOUR_IN_SECONDS );
			delete_transient( $cart_key );
			return;
		}
	}

	$session_id = (int) ( $gallery['session_id'] ?? 0 );

	if ( $pending_id ) {
		$payment_post_id = mankai_portal_print_order_complete_pending( $pending_id, $txn_id, $amount, $currency );
		$order_items     = get_post_meta( $payment_post_id, 'mankai_print_order_items', true );
		$order_items     = is_array( $order_items ) ? $order_items : array();
	} else {
		// Legacy fallback: insert after verified capture; the cart transient is
		// deleted only after the insert commits (money is never orphaned — an
		// insert failure queues durable reconciliation below).
		$order_items = mankai_portal_print_order_items_from_cart( is_array( $cart_raw ) ? $cart_raw : array() );

		$payment_post_id = wp_insert_post(
			array(
				'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status' => 'publish',
				'post_title'  => sprintf(
				/* translators: %s: gallery title */
					__( 'Print Order - %s', 'mankai-crm' ),
					get_the_title( $gallery_id )
				),
			),
			true
		);

		if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
			if ( function_exists( 'mankai_pi_recon_enqueue' ) ) {
				mankai_pi_recon_enqueue(
					array(
						'type'     => 'payment_record',
						'gateway'  => 'paypal',
						'txn_id'   => $txn_id,
						'amount'   => $amount,
						'currency' => $currency,
						'note'     => 'Print order insert failed after capture (gallery #' . $gallery_id . ')',
						'recipe'   => array(
							'post_title' => sprintf( /* translators: %s: gallery title */ __( 'Print Order - %s', 'mankai-crm' ), get_the_title( $gallery_id ) ),
							'meta'       => array(
								'client_user_id'         => $user_id,
								'project_id'             => $session_id ?: 0,
								'amount'                 => $amount,
								'payment_amount'         => $amount,
								'currency'               => $currency,
								'paid_at'                => current_time( 'mysql' ),
								'payment_status'         => 'completed',
								'payment_method'         => 'paypal',
								'payment_type'           => 'print_order',
								'payment_category'       => 'print_order',
								'gateway_provider'       => 'paypal',
								'gateway_transaction_id' => $txn_id,
								'applies_to_project_balance' => 0,
								'print_order_gallery_id' => $gallery_id,
								'print_order_items'      => $order_items,
								'print_order_status'     => 'paid',
							),
						),
					)
				);
			}
			return; // Cart preserved for support; reconciliation owns the money.
		}

		update_post_meta( $payment_post_id, 'mankai_client_user_id', $user_id );
		update_post_meta( $payment_post_id, 'mankai_project_id', $session_id ? $session_id : 0 );
		update_post_meta( $payment_post_id, 'mankai_amount', mankai_portal_round_money( $amount ) );
		update_post_meta( $payment_post_id, 'mankai_payment_amount', mankai_portal_round_money( $amount ) );
		update_post_meta( $payment_post_id, 'mankai_currency', $currency );
		update_post_meta( $payment_post_id, 'mankai_paid_at', current_time( 'mysql' ) );
		update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
		update_post_meta( $payment_post_id, 'mankai_payment_method', 'paypal' );
		update_post_meta( $payment_post_id, 'mankai_payment_type', 'print_order' );
		update_post_meta( $payment_post_id, 'mankai_payment_category', 'print_order' );
		update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'paypal' );
		update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 0 );
		if ( $txn_id ) {
			update_post_meta( $payment_post_id, 'mankai_gateway_transaction_id', $txn_id );
		}
		update_post_meta( $payment_post_id, 'mankai_print_order_gallery_id', $gallery_id );
		if ( function_exists( 'mankai_print_copy_order_items' ) ) {
			$copied = mankai_print_copy_order_items( (int) $payment_post_id, $gallery_id, $order_items );
			if ( ! is_wp_error( $copied ) ) {
				$order_items = $copied;
			}
		}
		update_post_meta( $payment_post_id, 'mankai_print_order_items', $order_items );
		update_post_meta( $payment_post_id, 'mankai_print_order_status', 'paid' );
	}

	do_action( 'mankai_portal_payment_recorded', $payment_post_id, $session_id ?: 0, $user_id );
	do_action( 'mankai_portal_print_order_placed', $payment_post_id, $gallery_id, $user_id, $order_items );

	// Commit order: only now do the cart and idempotency marker change.
	set_transient( $done_key, 1, HOUR_IN_SECONDS );
	delete_transient( $cart_key );
	if ( function_exists( 'mankai_pi_paypal_order_ctx_delete' ) ) {
		mankai_pi_paypal_order_ctx_delete( $order_id );
	}

	// Store confirmation message in transient for gallery page to pick up.
	set_transient(
		'mankai_print_order_success_' . $user_id,
		array(
			'payment_id' => $payment_post_id,
			'amount'     => $amount,
			'currency'   => $currency,
			'txn_id'     => $txn_id,
		),
		HOUR_IN_SECONDS
	);
}
// ─── Admin AJAX: update print order status ───────────────────
/**
 * Append one event to a print order's activity log (append-only meta array).
 *
 * Events: array{ t:int (unix), k:string (event key), d:string (detail) }.
 * Kept lean so the workspace timeline can render without extra queries.
 *
 * @param int    $payment_id Print order (payment post) ID.
 * @param string $key        Event key, e.g. 'status', 'tracking', 'problem', 'rush', 'archived', 'note'.
 * @param string $detail     Short human-readable detail (already translated).
 */
function mankai_portal_print_order_log_activity( $payment_id, $key, $detail = '' ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return;
	}
	$meta_key = defined( 'MANKAI_PRINT_ORDER_ACTIVITY_META' ) ? MANKAI_PRINT_ORDER_ACTIVITY_META : 'mankai_print_order_activity';
	$log      = get_post_meta( $payment_id, $meta_key, true );
	$log      = is_array( $log ) ? $log : array();
	$log[]    = array(
		't' => time(),
		'k' => sanitize_key( $key ),
		'd' => sanitize_text_field( $detail ),
	);
	// Cap so a long-lived order can't grow unbounded.
	if ( count( $log ) > 100 ) {
		$log = array_slice( $log, -100 );
	}
	update_post_meta( $payment_id, $meta_key, $log );
}
/**
 * Print order tracking meta (manual URL / note only).
 *
 * @return array{url:string,note:string}
 */
function mankai_portal_print_order_get_tracking( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return array(
			'url'  => '',
			'note' => '',
		);
	}
	$url  = trim( (string) get_post_meta( $payment_id, 'mankai_print_order_tracking_url', true ) );
	$note = (string) get_post_meta( $payment_id, 'mankai_print_order_tracking_note', true );
	$out  = '' !== $url ? sanitize_text_field( $url ) : '';
	return array(
		'url'  => $out,
		'note' => sanitize_text_field( $note ),
	);
}
/**
 * Build merge context for print-order email events.
 *
 * @param array $extra Context overrides (e.g. previous status labels, tracking).
 * @return array
 */
function mankai_portal_print_order_build_email_event_context( $payment_id, $extra = array() ) {
	$payment_id = absint( $payment_id );
	$extra      = is_array( $extra ) ? $extra : array();

	if ( ! $payment_id || 'print_order' !== get_post_meta( $payment_id, 'mankai_payment_category', true ) ) {
		return $extra;
	}

	$user_id       = absint( get_post_meta( $payment_id, 'mankai_client_user_id', true ) );
	$gallery_id    = absint( get_post_meta( $payment_id, 'mankai_print_order_gallery_id', true ) );
	$session_id    = 0;
	$gallery_title = $gallery_id ? get_the_title( $gallery_id ) : '';
	if ( $gallery_id && function_exists( 'mankai_portal_get_gallery' ) ) {
		$g = mankai_portal_get_gallery( $gallery_id );
		if ( is_array( $g ) ) {
			$session_id = (int) ( $g['session_id'] ?? 0 );
		}
	}

	$currency     = strtoupper( (string) ( get_post_meta( $payment_id, 'mankai_currency', true ) ? get_post_meta( $payment_id, 'mankai_currency', true ) : ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) ) );
	$amount       = function_exists( 'mankai_portal_payment_get_net_applied_amount' ) ? (float) mankai_portal_payment_get_net_applied_amount( $payment_id ) : (float) get_post_meta( $payment_id, 'mankai_amount', true );
	$amount_plain = function_exists( 'mankai_portal_email_events_format_money_plain' )
		? mankai_portal_email_events_format_money_plain( $amount, $currency )
		: ( $currency . ' ' . number_format( $amount, 2 ) );

	$po_status    = sanitize_key( (string) ( get_post_meta( $payment_id, 'mankai_print_order_status', true ) ? get_post_meta( $payment_id, 'mankai_print_order_status', true ) : 'paid' ) );
	$status_label = function_exists( 'mankai_get_print_order_status_label' )
		? mankai_get_print_order_status_label( $po_status )
		: ( MANKAI_PRINT_ORDER_STATUSES[ $po_status ] ?? ucfirst( $po_status ) );

	$track = mankai_portal_print_order_get_tracking( $payment_id );
	$txn   = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );

	// "View print orders" opens this order: the bare print-orders URL is a list
	// the account hub absorbed, and it redirects to the account home.
	$print_shop_url = function_exists( 'mankai_portal_get_print_shop_url' ) ? add_query_arg( 'cp_print_order', $payment_id, (string) mankai_portal_get_print_shop_url() ) : '';

	$track_merge = $track['url'];
	if ( $track_merge && function_exists( 'wp_http_validate_url' ) && wp_http_validate_url( $track_merge ) ) {
		$track_merge = esc_url_raw( $track_merge );
	} elseif ( $track_merge ) {
		$track_merge = sanitize_text_field( $track_merge );
	}

	$base = array(
		'client_user_id'                    => $user_id,
		'payment_id'                        => $payment_id,
		'gallery_id'                        => $gallery_id,
		'project_id'                        => $session_id,
		'gallery_title'                     => $gallery_title,
		'session_name'                      => $session_id ? get_the_title( $session_id ) : '',
		'print_shop_url'                    => $print_shop_url ? esc_url_raw( $print_shop_url ) : '',
		'amount_paid'                       => $amount_plain,
		'transaction_id'                    => $txn,
		'print_order_number'                => '#' . $payment_id,
		'print_order_status_label'          => $status_label,
		'print_order_previous_status_label' => isset( $extra['print_order_previous_status_label'] ) ? (string) $extra['print_order_previous_status_label'] : '',
		'print_tracking_url'                => $track_merge,
		'print_tracking_note'               => $track['note'],
	);

	unset( $extra['print_order_previous_status_label'] );

	return array_merge( $base, $extra );
}
/**
 * Send print order confirmation once per payment record (after successful placement).
 *
 * @param int              $payment_post_id Payment post ID.
 * @param int              $gallery_id      Gallery ID.
 * @param int              $user_id         Client user ID.
 * @param array<int,mixed> $order_items     Line items.
 */
function mankai_portal_print_order_email_on_placed( $payment_post_id, $gallery_id, $user_id, $order_items ) {
	unset( $gallery_id, $user_id, $order_items );
	$payment_post_id = absint( $payment_post_id );
	if ( ! $payment_post_id || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return;
	}
	if ( get_post_meta( $payment_post_id, '_mankai_print_order_confirmation_sent', true ) ) {
		return;
	}
	$ctx = mankai_portal_print_order_build_email_event_context( $payment_post_id );
	$res = mankai_portal_email_events_send_event( 'print_order_confirmation', $ctx );
	if ( ! empty( $res['ok'] ) ) {
		update_post_meta( $payment_post_id, '_mankai_print_order_confirmation_sent', '1' );
		return;
	}
	// A retry is already this job. Enqueueing another would reset its attempt budget.
	if ( ! empty( $GLOBALS['mankai_portal_print_order_confirmation_retry_in_worker'] ) ) {
		return;
	}
	if ( empty( $res['retryable'] ) || ! function_exists( 'mankai_portal_jobs_enqueue' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}
	mankai_portal_jobs_enqueue(
		'print_order_confirmation_retry',
		array(
			'payment_post_id' => $payment_post_id,
		),
		array(
			'delay_seconds'   => 5 * MINUTE_IN_SECONDS,
			'entity_id'       => $payment_post_id,
			'max_attempts'    => 4,
			'idempotency_key' => 'print_order_confirmation_' . $payment_post_id,
		)
	);
}
add_action( 'mankai_portal_print_order_placed', 'mankai_portal_print_order_email_on_placed', 20, 4 );

/**
 * Resend a print order confirmation that failed to send, from the automation cron.
 *
 * The in-worker flag stops that resend from enqueueing a second job. The same
 * row is completed or failed, so its attempt budget is not reset.
 *
 * @return void
 */
function mankai_portal_print_order_process_confirmation_retries() {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}
	foreach ( mankai_portal_jobs_claim( 'print_order_confirmation_retry', 20 ) as $job ) {
		$payment_id = absint( $job['payload']['payment_post_id'] ?? 0 );
		if ( ! $payment_id || ! get_post( $payment_id ) || get_post_meta( $payment_id, '_mankai_print_order_confirmation_sent', true ) ) {
			mankai_portal_jobs_complete( $job['id'] );
			continue;
		}
		$GLOBALS['mankai_portal_print_order_confirmation_retry_in_worker'] = true;
		try {
			mankai_portal_print_order_email_on_placed( $payment_id, 0, 0, array() );
		} finally {
			unset( $GLOBALS['mankai_portal_print_order_confirmation_retry_in_worker'] );
		}
		if ( get_post_meta( $payment_id, '_mankai_print_order_confirmation_sent', true ) ) {
			mankai_portal_jobs_complete( $job['id'] );
		} else {
			mankai_portal_jobs_fail( $job['id'], __( 'Print order confirmation is still failing.', 'mankai-crm' ), 15 * MINUTE_IN_SECONDS, true );
		}
	}
}
add_action( 'mankai_portal_automation_cron', 'mankai_portal_print_order_process_confirmation_retries', 30 );

/**
 * Notify client when fulfillment status changes (admin AJAX).
 *
 * @param string $old_status Previous slug.
 * @param string $new_status New slug.
 */
function mankai_portal_print_order_maybe_send_status_updated_email( $payment_id, $old_status, $new_status ) {
	$payment_id = absint( $payment_id );
	$old_status = sanitize_key( (string) $old_status );
	$new_status = sanitize_key( (string) $new_status );
	if ( ! $payment_id || $old_status === $new_status || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return;
	}
	$prev_label = function_exists( 'mankai_get_print_order_status_label' )
		? mankai_get_print_order_status_label( $old_status )
		: ( MANKAI_PRINT_ORDER_STATUSES[ $old_status ] ?? ucfirst( $old_status ) );
	$ctx        = mankai_portal_print_order_build_email_event_context(
		$payment_id,
		array( 'print_order_previous_status_label' => $prev_label )
	);
	mankai_portal_email_events_send_event( 'print_order_status_updated', $ctx );
}
/**
 * Notify client when tracking URL is set or changed to a new non-empty URL.
 *
 * @param string $old_url Previous URL (raw stored).
 * @param string $new_url New URL (raw stored).
 */
function mankai_portal_print_order_maybe_send_tracking_updated_email( $payment_id, $old_url, $new_url ) {
	$payment_id = absint( $payment_id );
	$old_url    = trim( (string) $old_url );
	$new_url    = trim( (string) $new_url );
	if ( ! $payment_id || '' === $new_url || $old_url === $new_url || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return;
	}
	mankai_portal_email_events_send_event( 'print_order_tracking_updated', mankai_portal_print_order_build_email_event_context( $payment_id ) );
}
// ─── Helper: get print order confirmation for current user ───
function mankai_portal_get_print_order_confirmation() {
	if ( ! is_user_logged_in() ) {
		return null;
	}
	$key  = 'mankai_print_order_success_' . get_current_user_id();
	$data = get_transient( $key );
	if ( $data ) {
		delete_transient( $key );
		return $data;
	}
	return null;
}

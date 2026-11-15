<?php
/**
 * Durable Stripe Checkout pending payloads (not transients).
 *
 * Transients on an object cache never hit MySQL: a Redis flush can drop a paid
 * booking questionnaire before the webhook retries. Options with autoload=no
 * survive cache eviction the same way slot holds do.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Abandoned unpaid checkouts are removed after this many seconds. */
if ( ! defined( 'MANKAI_PI_STRIPE_PENDING_MAX_AGE' ) ) {
	define( 'MANKAI_PI_STRIPE_PENDING_MAX_AGE', defined( 'DAY_IN_SECONDS' ) ? ( 14 * DAY_IN_SECONDS ) : 1209600 );
}

/**
 * Builds the option name for a pending Stripe checkout payload.
 *
 * @param string $kind  booking|gift_card|sel_extras|ucart.
 * @param string $token Opaque checkout token (or gallery_user key).
 * @return string
 */
function mankai_pi_stripe_pending_option_name( $kind, $token ) {
	$kind  = sanitize_key( (string) $kind );
	$token = sanitize_text_field( (string) $token );
	if ( '' === $kind || '' === $token ) {
		return '';
	}
	return 'mankai_stp_' . $kind . '_' . md5( $token );
}

/**
 * Builds the option name for a completed Stripe checkout marker.
 *
 * @param string $kind  Same as pending kind.
 * @param string $token Opaque checkout token.
 * @return string
 */
function mankai_pi_stripe_done_option_name( $kind, $token ) {
	$kind  = sanitize_key( (string) $kind );
	$token = sanitize_text_field( (string) $token );
	if ( '' === $kind || '' === $token ) {
		return '';
	}
	return 'mankai_std_' . $kind . '_' . md5( $token );
}

/**
 * Persist a checkout payload until fulfill or cancel.
 *
 * @param string              $kind    Kind.
 * @param string              $token   Token.
 * @param array<string,mixed> $payload Payload (merged with existing row when present).
 * @return bool
 */
function mankai_pi_stripe_pending_put( $kind, $token, array $payload ) {
	$name = mankai_pi_stripe_pending_option_name( $kind, $token );
	if ( '' === $name ) {
		return false;
	}
	$prev = get_option( $name, false );
	if ( is_array( $prev ) ) {
		$payload = array_merge( $prev, $payload );
	}
	$payload['_v']       = 1;
	$payload['_kind']    = sanitize_key( (string) $kind );
	$payload['_token']   = sanitize_text_field( (string) $token );
	$payload['_created'] = isset( $payload['_created'] ) ? (int) $payload['_created'] : time();
	$payload['_updated'] = time();
	return (bool) update_option( $name, $payload, false );
}

/**
 * Returns the stored payload for a pending Stripe checkout.
 *
 * @param string $kind  Kind.
 * @param string $token Token.
 * @return array<string,mixed>|null
 */
function mankai_pi_stripe_pending_get( $kind, $token ) {
	$name = mankai_pi_stripe_pending_option_name( $kind, $token );
	if ( '' === $name ) {
		return null;
	}
	$row = get_option( $name, false );
	return is_array( $row ) ? $row : null;
}

/**
 * Deletes the stored payload for a pending Stripe checkout.
 *
 * @param string $kind  Kind.
 * @param string $token Token.
 * @return void
 */
function mankai_pi_stripe_pending_delete( $kind, $token ) {
	$name = mankai_pi_stripe_pending_option_name( $kind, $token );
	if ( '' !== $name ) {
		delete_option( $name );
	}
}

/**
 * Stores the Stripe Checkout Session id on a pending checkout payload.
 *
 * @param string $kind  Kind.
 * @param string $token Token.
 * @param string $cs_id Stripe Checkout Session id.
 * @return void
 */
function mankai_pi_stripe_pending_bind_session( $kind, $token, $cs_id ) {
	$cs_id = sanitize_text_field( (string) $cs_id );
	if ( '' === $cs_id ) {
		return;
	}
	mankai_pi_stripe_pending_put( $kind, $token, array( 'cs_id' => $cs_id ) );
}

/**
 * Returns the created record id for a completed Stripe checkout.
 *
 * @param string $kind  Kind.
 * @param string $token Token.
 * @return int 0 when not completed.
 */
function mankai_pi_stripe_done_id( $kind, $token ) {
	$name = mankai_pi_stripe_done_option_name( $kind, $token );
	if ( '' === $name ) {
		return 0;
	}
	$row = get_option( $name, false );
	if ( is_array( $row ) && ! empty( $row['id'] ) ) {
		return (int) $row['id'];
	}
	return 0;
}

/**
 * Records a completed Stripe checkout and removes its pending payload.
 *
 * @param string              $kind  Kind.
 * @param string              $token Token.
 * @param int                 $id    Created post/card identifier.
 * @param array<string,mixed> $extra Extra fields stored on the done marker.
 * @return void
 */
function mankai_pi_stripe_done_set( $kind, $token, $id, array $extra = array() ) {
	$name = mankai_pi_stripe_done_option_name( $kind, $token );
	if ( '' === $name ) {
		return;
	}
	$row = array_merge(
		$extra,
		array(
			'id'   => (int) $id,
			'at'   => time(),
			'kind' => sanitize_key( (string) $kind ),
		)
	);
	update_option( $name, $row, false );
	mankai_pi_stripe_pending_delete( $kind, $token );
	if ( 'booking' === sanitize_key( (string) $kind ) ) {
		// The paid copy of a finished booking must not outlive it: it is what a replayed checkout token would be read from.
		delete_transient( 'mankai_stripe_booking_payment_' . $token );
	}
}

/**
 * Whether a Stripe Checkout session was created for this gallery purchase: this kind of checkout,
 * this gallery and this client.
 *
 * Every gallery checkout puts its type, gallery_id and user_id in the session metadata, and a
 * return URL carries only the session ID. So all three must match: a paid session from any other
 * purchase of the same amount - another gallery or client, or a gift card, booking or bill-pay
 * checkout, which carry no gallery - must never be recorded as this one's payment.
 *
 * @param array  $session    Checkout session from the Stripe API.
 * @param int    $gallery_id Gallery the return URL names.
 * @param int    $user_id    Client completing the return.
 * @param string $type       The checkout's metadata type: selection_extras, print_order or unified_print_order.
 *                           Empty accepts any of the three (the unified print cart's return, for now).
 * @return bool
 */
function mankai_pi_stripe_session_is_for( $session, $gallery_id, $user_id, $type = '' ) {
	$meta  = is_array( $session['metadata'] ?? null ) ? $session['metadata'] : array();
	$kinds = '' === (string) $type ? array( 'selection_extras', 'print_order', 'unified_print_order' ) : array( (string) $type );
	return absint( $gallery_id ) > 0 && absint( $user_id ) > 0 && in_array( (string) ( $meta['type'] ?? '' ), $kinds, true )
		&& array( absint( $gallery_id ), absint( $user_id ) ) === array( absint( $meta['gallery_id'] ?? 0 ), absint( $meta['user_id'] ?? 0 ) );
}

/**
 * Whether a Stripe Checkout session is paid and was created for this booking.
 *
 * The booking return URL carries the booking token and the session ID separately; the session
 * must name the same token in its metadata, so a paid session from another purchase of the same
 * amount (the client's gift card, a bill-pay checkout, another booking) can't complete it.
 *
 * @param array  $session Checkout session from the Stripe API.
 * @param string $token   Booking checkout token.
 * @return bool
 */
function mankai_pi_stripe_session_pays_booking( $session, $token ) {
	$claimed = (string) ( $session['metadata']['booking_token'] ?? '' );
	return 'paid' === (string) ( $session['payment_status'] ?? '' ) && '' !== (string) $token && hash_equals( (string) $token, $claimed );
}

/**
 * Booking checkout row: durable first, then legacy transients.
 *
 * @param string $token Booking token.
 * @return array<string,mixed>|null
 */
function mankai_pi_stripe_booking_row( $token ) {
	$token = sanitize_text_field( (string) $token );
	if ( '' === $token ) {
		return null;
	}
	$row = mankai_pi_stripe_pending_get( 'booking', $token );
	if ( is_array( $row ) ) {
		return $row;
	}
	$pay = get_transient( 'mankai_stripe_booking_payment_' . $token );
	if ( is_array( $pay ) ) {
		return $pay;
	}
	$stored = get_transient( 'mankai_stripe_booking_' . $token );
	return is_array( $stored ) ? $stored : null;
}

/**
 * Paid booking payload in the shape submit/complete expect.
 *
 * @param string $token Booking token.
 * @return array<string,mixed>|null
 */
function mankai_pi_stripe_booking_paid_payload( $token ) {
	$row = mankai_pi_stripe_booking_row( $token );
	if ( ! is_array( $row ) ) {
		return null;
	}
	$status = (string) ( $row['status'] ?? '' );
	if ( 'paid' !== $status && 'completed' !== $status && 'completed' !== (string) ( $row['payment_status'] ?? '' ) ) {
		$pay = get_transient( 'mankai_stripe_booking_payment_' . $token );
		return is_array( $pay ) ? $pay : null;
	}
	if ( empty( $row['post_data'] ) || ! is_array( $row['post_data'] ) ) {
		return null;
	}
	if ( ! isset( $row['status'] ) ) {
		$row['status'] = 'completed';
	}
	return $row;
}

/**
 * Whether this booking token already created a CRM session.
 *
 * @param string $token Booking token.
 * @return int
 */
function mankai_pi_stripe_booking_completed_id( $token ) {
	$done = mankai_pi_stripe_done_id( 'booking', $token );
	if ( $done > 0 ) {
		return $done;
	}
	$legacy = get_transient( 'mankai_stripe_booking_completed_' . $token );
	return $legacy ? (int) $legacy : 0;
}

/**
 * Prune unpaid leftovers and retry paid bookings the webhook left unfinished.
 *
 * @return void
 */
function mankai_pi_stripe_pending_reconcile() {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->options ) ) {
		return;
	}
	$like  = $wpdb->esc_like( 'mankai_stp_' ) . '%';
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 200", $like ) );
	if ( empty( $names ) || ! is_array( $names ) ) {
		return;
	}
	$max_unpaid = defined( 'MANKAI_PI_STRIPE_PENDING_MAX_AGE' ) ? (int) MANKAI_PI_STRIPE_PENDING_MAX_AGE : ( 14 * DAY_IN_SECONDS );
	$checked    = 0;
	foreach ( $names as $name ) {
		$row = get_option( $name, false );
		if ( ! is_array( $row ) ) {
			continue;
		}
		$kind   = sanitize_key( (string) ( $row['_kind'] ?? '' ) );
		$token  = sanitize_text_field( (string) ( $row['_token'] ?? '' ) );
		$status = sanitize_key( (string) ( $row['status'] ?? 'pending_payment' ) );
		$age    = time() - (int) ( $row['_created'] ?? 0 );
		if ( '' === $kind || '' === $token ) {
			continue;
		}
		if ( in_array( $status, array( 'pending_payment', 'cancelled', 'refunded' ), true ) && $age > $max_unpaid ) {
			delete_option( $name );
			continue;
		}
		// A client may have paid and closed the tab before getting back to the
		// site, on a site whose Stripe webhook is missing or failing. Ask Stripe
		// about unpaid booking checkouts (each at most hourly, a bounded number
		// per run) rather than letting a real payment sit until it is pruned.
		if ( 'pending_payment' === $status && 'booking' === $kind ) {
			$pending_cs = sanitize_text_field( (string) ( $row['cs_id'] ?? '' ) );
			$last_check = (int) ( $row['_checked'] ?? 0 );
			if ( '' !== $pending_cs && $age > 15 * 60 && time() - $last_check > 3600 && $checked < 25 && function_exists( 'mankai_portal_stripe_api_request' ) ) {
				++$checked;
				mankai_pi_stripe_pending_put( 'booking', $token, array( '_checked' => time() ) );
				$session = mankai_portal_stripe_api_request( 'checkout/sessions/' . rawurlencode( $pending_cs ), array(), 'GET' );
				if ( is_array( $session ) ) {
					if ( 'paid' === (string) ( $session['payment_status'] ?? '' ) && function_exists( 'mankai_portal_stripe_stash_and_complete_booking' ) ) {
						mankai_portal_stripe_stash_and_complete_booking( $token, $pending_cs, $session );
					} elseif ( 'expired' === (string) ( $session['status'] ?? '' ) && function_exists( 'mankai_portal_stripe_release_booking_checkout_reservations' ) ) {
						mankai_portal_stripe_release_booking_checkout_reservations( $token );
					}
				}
			}
			continue;
		}
		if ( ! in_array( $status, array( 'paid', 'completed' ), true ) ) {
			continue;
		}
		$cs_id = sanitize_text_field( (string) ( $row['cs_id'] ?? '' ) );
		if ( 'booking' === $kind && $cs_id && function_exists( 'mankai_portal_stripe_stash_and_complete_booking' ) ) {
			mankai_portal_stripe_stash_and_complete_booking( $token, $cs_id, null );
		} elseif ( 'gift_card' === $kind && $cs_id && function_exists( 'mankai_gc_stripe_fulfill_paid_session' ) ) {
			mankai_gc_stripe_fulfill_paid_session( $token, $cs_id, null );
		} elseif ( 'sel_extras' === $kind && $cs_id && function_exists( 'mankai_portal_maybe_capture_selection_extras_stripe_return' ) ) {
			$user_id    = absint( $row['user_id'] ?? 0 );
			$gallery_id = absint( $row['gallery_id'] ?? 0 );
			if ( $user_id && $gallery_id && function_exists( 'mankai_portal_stripe_invoke_return_as_user' ) ) {
				mankai_portal_stripe_invoke_return_as_user(
					$user_id,
					array(
						'cp_sel_stripe_capture' => '1',
						'cp_sel_gallery'        => $gallery_id,
						'cp_stripe_session'     => $cs_id,
					),
					'mankai_portal_maybe_capture_selection_extras_stripe_return'
				);
			}
		} elseif ( 'ucart' === $kind && $cs_id && function_exists( 'mankai_portal_maybe_capture_unified_stripe_return' ) ) {
			$user_id    = absint( $row['user_id'] ?? 0 );
			$gallery_id = absint( $row['gallery_id'] ?? 0 );
			if ( $user_id && $gallery_id && function_exists( 'mankai_portal_stripe_invoke_return_as_user' ) ) {
				mankai_portal_stripe_invoke_return_as_user(
					$user_id,
					array(
						'cp_uc_stripe_capture' => '1',
						'cp_uc_gallery'        => $gallery_id,
						'cp_stripe_session'    => $cs_id,
					),
					'mankai_portal_maybe_capture_unified_stripe_return'
				);
			}
		}
	}
}

add_action( 'mankai_portal_webhook_cron', 'mankai_pi_stripe_pending_reconcile' );

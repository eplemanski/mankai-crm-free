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
			// Still unpaid an hour on (PayPal, or a Stripe row nothing released): abandoned, once (abandoned-checkouts.php).
			if ( function_exists( 'mankai_abandoned_checkout_on_reconcile' ) ) {
				mankai_abandoned_checkout_on_reconcile( $token, $age );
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

/**
 * The pending checkouts about a person, of every kind (booking, gift_card, sel_extras, ucart), for WordPress's privacy
 * tools (src/features/privacy/pending-checkouts.php): those started by their account, and those that carry their
 * address (a booking's form, a gift card's recipient). Read a page of rows at a time.
 *
 * @param string $email   Address ('' for none).
 * @param int    $user_id Their account, 0 for none.
 * @return array<string,array<string,mixed>> option name => row.
 */
function mankai_pi_stripe_pending_of( $email, $user_id ) {
	global $wpdb;
	$email   = strtolower( trim( (string) $email ) );
	$user_id = absint( $user_id );
	$found   = array();
	if ( ( '' === $email && ! $user_id ) || ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->options ) ) {
		return $found;
	}
	$after = 0;
	for ( $page = 0; $page < 200; $page++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the checkout rows are options under one prefix, read in pages for a privacy request.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id > %d ORDER BY option_id ASC LIMIT %d", $wpdb->esc_like( 'mankai_stp_' ) . '%', $after, 500 ), ARRAY_A );
		foreach ( $rows as $r ) {
			$after = (int) $r['option_id'];
			$row   = maybe_unserialize( $r['option_value'] );
			if ( is_array( $row ) && mankai_pi_stripe_pending_is_about( $row, $email, $user_id ) ) {
				$found[ (string) $r['option_name'] ] = $row;
			}
		}
		if ( count( $rows ) < 500 ) {
			break;
		}
	}
	return $found;
}

/**
 * Whether a pending checkout is about a person: started by their account (`user_id`, a gift card's `buyer_id`), or
 * carrying their address (a booking form's `client_email`, a gift card's `recipient`).
 *
 * @param array<string,mixed> $row     The pending row.
 * @param string              $email   Lower-cased address ('' for none).
 * @param int                 $user_id Their account, 0 for none.
 * @return bool
 */
function mankai_pi_stripe_pending_is_about( array $row, $email, $user_id ) {
	$post = is_array( $row['post_data'] ?? null ) ? $row['post_data'] : array();
	if ( $user_id > 0 && in_array( $user_id, array( absint( $row['user_id'] ?? 0 ), absint( $row['buyer_id'] ?? 0 ) ), true ) ) {
		return true;
	}
	foreach ( array( $post['client_email'] ?? '', $row['recipient'] ?? '' ) as $address ) {
		if ( '' !== $email && is_scalar( $address ) && strtolower( trim( (string) $address ) ) === $email ) {
			return true;
		}
	}
	return false;
}

/**
 * Deletes the pending checkouts about a person (mankai_pi_stripe_pending_of()) that can no longer be paid: cancelled,
 * refunded, or waiting longer than a checkout stays open (mankai_pi_stripe_pending_may_be_paid()), with the short-lived
 * copies the checkout keeps. A paid one is kept: it is a payment Mankai still has to record (the reconcile finishes it),
 * and recording it deletes the row. One still open is kept too (`open`): the client may be paying it now, and the
 * payment needs the row to become a booking or an order. A refunded booking leaves only its status behind, so a
 * replayed return or webhook still stops at "refunded" instead of booking a payment that was given back.
 *
 * @param string $email   Address ('' for none).
 * @param int    $user_id Their account, 0 for none.
 * @return array{removed:int,kept:int,open:int}
 */
function mankai_pi_stripe_pending_forget( $email, $user_id ) {
	$done = array(
		'removed' => 0,
		'kept'    => 0,
		'open'    => 0,
	);
	$now  = time();
	foreach ( mankai_pi_stripe_pending_of( $email, $user_id ) as $name => $row ) {
		$status = sanitize_key( (string) ( $row['status'] ?? 'pending_payment' ) );
		if ( in_array( $status, array( 'paid', 'completed' ), true ) ) {
			++$done['kept'];
			continue;
		}
		if ( 'pending_payment' === $status && mankai_pi_stripe_pending_may_be_paid( $row, $now ) ) {
			++$done['open'];
			continue;
		}
		mankai_pi_stripe_pending_forget_row( (string) $name, $row, $status );
		++$done['removed'];
	}
	return $done;
}

/**
 * Whether an unpaid checkout may still be paid: it was started or last changed less than a day ago. A Stripe Checkout
 * session lasts at most 24 hours (a booking's 35 minutes) and a PayPal order is approved in minutes; after that the
 * row is only the person's details.
 *
 * @param array<string,mixed> $row The pending row.
 * @param int                 $now Unix time now.
 * @return bool
 */
function mankai_pi_stripe_pending_may_be_paid( array $row, $now ) {
	$last = max( (int) ( $row['_created'] ?? 0 ), (int) ( $row['_updated'] ?? 0 ) );
	return (int) $now - $last < ( defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
}

/**
 * Deletes one pending checkout that can no longer be paid, with its short-lived copies (a booking's form and its paid
 * copy, a gift card's). A refunded booking keeps a row with only its status, kind, token and dates.
 *
 * @param string              $name   Option name.
 * @param array<string,mixed> $row    The pending row.
 * @param string              $status Its status.
 * @return void
 */
function mankai_pi_stripe_pending_forget_row( $name, array $row, $status ) {
	$kind  = sanitize_key( (string) ( $row['_kind'] ?? '' ) );
	$token = sanitize_text_field( (string) ( $row['_token'] ?? '' ) );
	if ( 'booking' === $kind && 'refunded' === $status && '' !== $token ) {
		$keep = array_intersect_key( $row, array_flip( array( '_v', '_kind', '_token', '_created' ) ) );
		update_option( $name, array( 'status' => 'refunded' ) + $keep + array( '_updated' => time() ), false );
	} else {
		delete_option( $name );
	}
	if ( '' === $token ) {
		return;
	}
	if ( 'booking' === $kind ) {
		delete_transient( 'mankai_stripe_booking_' . $token );
		delete_transient( 'mankai_stripe_booking_payment_' . $token );
	} elseif ( 'gift_card' === $kind ) {
		delete_transient( 'mankai_gc_stripe_' . $token );
	}
}

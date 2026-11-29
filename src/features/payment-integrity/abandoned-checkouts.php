<?php
/**
 * An online booking that reached Pay and was never paid: do_action( 'mankai_portal_booking_abandoned', $checkout_id,
 * $row ), once per checkout. It fires when Stripe releases the checkout
 * (mankai_portal_stripe_release_booking_checkout_reservations(), before its pending row is deleted) and, for PayPal and
 * for rows nothing released, from the pending-checkout reconcile (mankai_pi_stripe_pending_reconcile()) once the row
 * is an hour old; the row is then marked so it never fires again. The Mankai API bridges the hook to the event
 * booking.abandoned.
 *
 * Only while something listens to that event does Mankai keep a slim copy of the checkout (option
 * mankai_abandoned_checkouts, autoload off, at most 200 rows, each kept 14 days), so a listener can read who it was
 * after Stripe's row is gone (mankai_abandoned_checkout_get(), the ability bookings.abandoned-get). A studio with no
 * listener stores nothing new. The copies are in WordPress's privacy tools
 * (src/features/privacy/abandoned-checkouts.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option that holds the slim copies. */
const MANKAI_ABANDONED_CHECKOUTS_OPTION = 'mankai_abandoned_checkouts';

/** How many slim copies are kept at most (the newest). */
const MANKAI_ABANDONED_CHECKOUTS_MAX = 200;

/** How long a slim copy is kept, in seconds (14 days). */
const MANKAI_ABANDONED_CHECKOUTS_KEEP = 1209600;

/** How old an unpaid checkout is before the reconcile calls it abandoned, in seconds. */
const MANKAI_ABANDONED_CHECKOUTS_AFTER = 3600;

/**
 * The id a checkout is known by outside Mankai: the first 16 characters of the md5 its pending row is named by.
 *
 * @param string $token Booking checkout token.
 * @return string
 */
function mankai_abandoned_checkout_id( $token ) {
	return substr( md5( (string) $token ), 0, 16 );
}

/**
 * Announces an abandoned checkout, unless its row was announced already or is paid: keeps the slim copy first when
 * someone listens (so a listener can read it at once), then fires the hook.
 *
 * @param string              $token Booking checkout token.
 * @param array<string,mixed> $row   The pending row (mankai_pi_stripe_booking_row()).
 * @return bool Whether it was announced.
 */
function mankai_abandoned_checkout_announce( $token, array $row ) {
	$status = sanitize_key( (string) ( $row['status'] ?? 'pending_payment' ) );
	if ( '' === (string) $token || ! empty( $row['_abandon_announced'] ) || in_array( $status, array( 'paid', 'completed' ), true ) ) {
		return false;
	}
	$checkout_id = mankai_abandoned_checkout_id( $token );
	if ( function_exists( 'mankai_api_event_heard' ) && mankai_api_event_heard( 'booking.abandoned' ) ) {
		mankai_abandoned_checkout_store( $checkout_id, $row );
	}
	/**
	 * An online booking reached Pay and was never paid.
	 *
	 * @param string              $checkout_id First 16 characters of the pending row's md5.
	 * @param array<string,mixed> $row         The pending row: post_data (the booking's fields), user_id, _created...
	 */
	do_action( 'mankai_portal_booking_abandoned', $checkout_id, $row );
	return true;
}

/**
 * The reconcile's part: an unpaid booking checkout still pending an hour after it started is announced, and its row
 * marked so it is announced once.
 *
 * @param string $token Booking checkout token.
 * @param int    $age   Seconds since the checkout started.
 * @return bool Whether it was announced.
 */
function mankai_abandoned_checkout_on_reconcile( $token, $age ) {
	if ( (int) $age < MANKAI_ABANDONED_CHECKOUTS_AFTER || ! function_exists( 'mankai_pi_stripe_pending_get' ) ) {
		return false;
	}
	// Read again: the Stripe check just before may have completed or released it.
	$row = mankai_pi_stripe_pending_get( 'booking', $token );
	if ( ! is_array( $row ) || 'pending_payment' !== sanitize_key( (string) ( $row['status'] ?? '' ) ) || ! mankai_abandoned_checkout_announce( $token, $row ) ) {
		return false;
	}
	mankai_pi_stripe_pending_put( 'booking', $token, array( '_abandon_announced' => time() ) );
	return true;
}

/**
 * Keeps the slim copy of an abandoned checkout: who, what and when, nothing about money.
 *
 * @param string              $checkout_id mankai_abandoned_checkout_id().
 * @param array<string,mixed> $row         The pending row.
 * @return void
 */
function mankai_abandoned_checkout_store( $checkout_id, array $row ) {
	$post = is_array( $row['post_data'] ?? null ) ? $row['post_data'] : array();
	$hold = is_array( $row['hold'] ?? null ) ? $row['hold'] : array();
	$uid  = absint( $row['user_id'] ?? 0 );
	$user = $uid ? get_userdata( $uid ) : false;
	$pick = static function ( array $keys, $fallback = '' ) use ( $post ) {
		foreach ( $keys as $key ) {
			if ( '' !== trim( (string) ( $post[ $key ] ?? '' ) ) ) {
				return sanitize_text_field( (string) $post[ $key ] );
			}
		}
		return (string) $fallback;
	};

	$copies                 = mankai_abandoned_checkouts_kept();
	$copies[ $checkout_id ] = array(
		'email'        => sanitize_email( $pick( array( 'client_email' ), $user ? $user->user_email : '' ) ),
		'first_name'   => $pick( array( 'client_fname' ), $user ? $user->first_name : '' ),
		'last_name'    => $pick( array( 'client_lname' ), $user ? $user->last_name : '' ),
		'user_id'      => $uid,
		'session_type' => sanitize_key( $pick( array( 'session_type_key' ) ) ),
		'date'         => $pick( array( '_cp_bf_book_date', 'appt_date' ), $hold['date'] ?? '' ),
		'time'         => $pick( array( '_cp_bf_book_time', 'appt_slot' ), $hold['time'] ?? '' ),
		'form_post_id' => absint( $post['form_post_id'] ?? 0 ),
		'started_at'   => mankai_abandoned_checkout_time( (int) ( $row['_created'] ?? 0 ) ),
		'announced_at' => mankai_abandoned_checkout_time( time() ),
	);
	update_option( MANKAI_ABANDONED_CHECKOUTS_OPTION, array_slice( $copies, -MANKAI_ABANDONED_CHECKOUTS_MAX, null, true ), false );
}

/**
 * A Unix time as ISO 8601 UTC, '' when unknown.
 *
 * @param int $ts Unix time.
 * @return string
 */
function mankai_abandoned_checkout_time( $ts ) {
	return $ts > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $ts ) : '';
}

/**
 * The slim copies still kept: those announced within the last 14 days, oldest first.
 *
 * @return array<string,array<string,mixed>> checkout_id => copy.
 */
function mankai_abandoned_checkouts_kept() {
	$copies = get_option( MANKAI_ABANDONED_CHECKOUTS_OPTION, array() );
	$kept   = array();
	foreach ( is_array( $copies ) ? $copies : array() as $id => $copy ) {
		$at = is_array( $copy ) ? strtotime( (string) ( $copy['announced_at'] ?? '' ) ) : false;
		if ( $at && time() - $at <= MANKAI_ABANDONED_CHECKOUTS_KEEP ) {
			$kept[ (string) $id ] = $copy;
		}
	}
	return $kept;
}

/**
 * One abandoned checkout's slim copy, for the Mankai API (bookings.abandoned-get).
 *
 * @param string $checkout_id mankai_abandoned_checkout_id().
 * @return array<string,mixed>|null { checkout_id, email, first_name, last_name, user_id, session_type, date, time,
 *                                  form_post_id, started_at, announced_at }, or null when none is kept (never
 *                                  stored, or more than 14 days old).
 */
function mankai_abandoned_checkout_get( $checkout_id ) {
	$checkout_id = strtolower( preg_replace( '/[^a-f0-9]/i', '', (string) $checkout_id ) );
	$kept        = mankai_abandoned_checkouts_kept();
	if ( '' === $checkout_id || ! isset( $kept[ $checkout_id ] ) ) {
		return null;
	}
	return array( 'checkout_id' => $checkout_id ) + $kept[ $checkout_id ];
}

/**
 * The slim copies about a person, however old (a copy past 14 days stays stored until the next one is kept): those
 * with their address, and those made for their account. For WordPress's privacy tools (src/features/privacy/).
 *
 * @param string $email   Address ('' for none).
 * @param int    $user_id Their account, 0 for none.
 * @return array<string,array<string,mixed>> checkout_id => copy.
 */
function mankai_abandoned_checkouts_of( $email, $user_id ) {
	$email   = strtolower( trim( (string) $email ) );
	$user_id = absint( $user_id );
	$copies  = get_option( MANKAI_ABANDONED_CHECKOUTS_OPTION, array() );
	$found   = array();
	foreach ( is_array( $copies ) ? $copies : array() as $id => $copy ) {
		if ( ! is_array( $copy ) ) {
			continue;
		}
		$by_email = '' !== $email && strtolower( trim( (string) ( $copy['email'] ?? '' ) ) ) === $email;
		$by_user  = $user_id > 0 && absint( $copy['user_id'] ?? 0 ) === $user_id;
		if ( $by_email || $by_user ) {
			$found[ (string) $id ] = $copy;
		}
	}
	return $found;
}

/**
 * Deletes the slim copies about a person (mankai_abandoned_checkouts_of()), for WordPress's privacy tools.
 *
 * @param string $email   Address ('' for none).
 * @param int    $user_id Their account, 0 for none.
 * @return int How many were deleted.
 */
function mankai_abandoned_checkouts_forget( $email, $user_id ) {
	$gone = mankai_abandoned_checkouts_of( $email, $user_id );
	if ( ! $gone ) {
		return 0;
	}
	$copies = get_option( MANKAI_ABANDONED_CHECKOUTS_OPTION, array() );
	update_option( MANKAI_ABANDONED_CHECKOUTS_OPTION, array_diff_key( is_array( $copies ) ? $copies : array(), $gone ), false );
	return count( $gone );
}

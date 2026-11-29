<?php
/**
 * Reading the booking request: the one place the booking submit, the checkout start and the contract preview read $_POST.
 *
 * Every read here happens only for a request that carries a valid booking security token (the token the booking page
 * was served with), or for the server's own replay of a payment that already happened, whose payload is the one the
 * server stored (see mankai_bf_run_internal_submit()). Values are unslashed and cleaned as they are read.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the server is replaying a stored, payment-verified booking in this process.
 *
 * @return bool
 */
function mankai_bf_is_replay() {
	return ! empty( $GLOBALS['mankai_bf_internal_stripe_complete'] ) || ! empty( $GLOBALS['mankai_bf_internal_paypal_complete'] );
}

/**
 * One field of the booking request, cleaned for the kind of value it is.
 *
 * The token is checked once per request and the answer remembered: the page sends it as `nonce` (the booking
 * steps) or `_nonce` (the Stripe checkout start), both for the action mankai_bf_submit. A token that runs out
 * part way through a request therefore cannot empty the reads that come after the first.
 *
 * @param string $key      Posted field name.
 * @param string $type     text (sanitize_text_field), key (sanitize_key), int (absint), email (sanitize_email),
 *                         url (esc_url_raw) or answers (the JSON of answers: decoded and shaped by mankai_bf_clean_answers()).
 * @param mixed  $fallback Returned when the request has no such field or carries no valid token.
 * @return mixed
 */
function mankai_bf_post_field( $key, $type = 'text', $fallback = '' ) {
	static $verdicts = array();
	$token           = '';
	foreach ( array( 'nonce', '_nonce' ) as $name ) {
		if ( isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) && '' !== $_REQUEST[ $name ] ) {
			$token = sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) );
			break;
		}
	}
	if ( '' !== $token && ! isset( $verdicts[ $token ] ) ) {
		$verdicts[ $token ] = false !== wp_verify_nonce( $token, 'mankai_bf_submit' );
	}
	if ( ! ( '' !== $token && $verdicts[ $token ] ) && ! mankai_bf_is_replay() ) {
		return $fallback;
	}
	// A list where one value is expected reads as missing (the answers JSON is checked by its own case).
	if ( ! isset( $_POST[ $key ] ) || ( 'answers' !== $type && ! is_scalar( $_POST[ $key ] ) ) ) {
		return $fallback;
	}
	switch ( $type ) {
		case 'key':
			return sanitize_key( wp_unslash( $_POST[ $key ] ) );
		case 'int':
			return absint( wp_unslash( $_POST[ $key ] ) );
		case 'email':
			return sanitize_email( wp_unslash( $_POST[ $key ] ) );
		case 'url':
			return is_string( $_POST[ $key ] ) ? esc_url_raw( wp_unslash( $_POST[ $key ] ) ) : $fallback;
		case 'answers':
			if ( ! is_string( $_POST[ $key ] ) ) {
				return $fallback;
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON text: decoded here and shaped and checked by mankai_bf_clean_answers() on the same statement.
			return mankai_bf_clean_answers( json_decode( wp_unslash( $_POST[ $key ] ), true ) );
		default:
			return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
	}
}

/**
 * One field of a booking request that is public on purpose and changes nothing (sun times for a date, a session
 * type's current pricing, the page's own token): no security token is asked for, so a page left open or served from
 * a cache keeps working. The caller is rate limited; the value is only used to look something up.
 *
 * @param string $key  Posted field name.
 * @param string $type text (sanitize_text_field) or key (sanitize_key).
 * @return string
 */
function mankai_bf_public_post_field( $key, $type = 'text' ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- public on purpose: read-only lookups, tokenless so a cached or long-open page keeps working; the callers rate limit.
	if ( ! isset( $_POST[ $key ] ) ) {
		return '';
	}
	return 'key' === $type ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

/**
 * The answers the booking form posted (a JSON object of question id to answer), decoded and shaped.
 *
 * Strings are kept as typed (invalid UTF-8 is replaced); what each answer may hold is decided by the question's own
 * cleaner in mankai_fb_sanitize_submission(), as before. Anything that is not a JSON object gives an empty list.
 *
 * @return array<string,mixed>
 */
function mankai_bf_post_answers() {
	$answers = mankai_bf_post_field( 'field_values', 'answers', array() );
	return is_array( $answers ) ? $answers : array();
}

/**
 * The posted answers as one JSON string (the cleaned answers, encoded the same way every time), for the replay scope
 * hash and for the payload stored with a started checkout.
 *
 * @return string Empty when the request has no answers.
 */
function mankai_bf_post_answers_json() {
	$answers = mankai_bf_post_answers();
	return $answers ? (string) wp_json_encode( $answers ) : '';
}

/**
 * The booking answers a started checkout keeps until the payment is confirmed (Stripe Checkout and the PayPal
 * order store the same thing): the listed fields as text, and the answers as their cleaned, re-encoded JSON. The
 * marketing box (mankai_email_consent) is kept too, so the paid replay records what the person ticked.
 *
 * @return array<string,string>
 */
function mankai_bf_checkout_post_data() {
	$keys = array( 'form_id', 'mode', 'session_type_key', 'form_post_id', 'client_fname', 'client_lname', 'client_email', 'client_phone', '_cp_bf_book_date', '_cp_bf_book_time', 'appt_date', 'appt_slot', 'appt_slot_end', 'signature', 'contract_agree', 'contract_shown', 'coupon_id', 'coupon_code', 'coupon_pct', 'coupon_applies', 'gc_id', 'gc_balance', 'gc_deduct', 'booking_addons', 'mankai_email_consent' );
	$data = array();
	foreach ( $keys as $key ) {
		$posted = mankai_bf_post_field( $key, 'text', null );
		if ( null !== $posted ) {
			$data[ $key ] = $posted;
		}
	}
	$answers_json = mankai_bf_post_answers_json();
	if ( '' !== $answers_json ) {
		$data['field_values'] = $answers_json;
	}
	return $data;
}

/**
 * Keep the shape of decoded answers (an object whose values are strings, numbers or lists of them) and drop invalid UTF-8.
 *
 * @param mixed $decoded Result of json_decode().
 * @return array<string,mixed>
 */
function mankai_bf_clean_answers( $decoded ) {
	if ( ! is_array( $decoded ) ) {
		return array();
	}
	$clean = array();
	foreach ( $decoded as $id => $value ) {
		if ( is_array( $value ) ) {
			$clean[ $id ] = mankai_bf_clean_answers( $value );
		} elseif ( is_string( $value ) ) {
			$clean[ $id ] = wp_check_invalid_utf8( $value );
		} elseif ( null === $value || is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			$clean[ $id ] = $value;
		}
	}
	return $clean;
}

/**
 * A value of the stored payload the server replays (the contract text kept when checkout started, the signer).
 *
 * @param string $key Payload key.
 * @return mixed Null outside a replay or when the payload has no such key.
 */
function mankai_bf_replay_value( $key ) {
	if ( ! mankai_bf_is_replay() || empty( $GLOBALS['mankai_bf_replay_payload'] ) || ! is_array( $GLOBALS['mankai_bf_replay_payload'] ) ) {
		return null;
	}
	return $GLOBALS['mankai_bf_replay_payload'][ $key ] ?? null;
}

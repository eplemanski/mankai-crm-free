<?php
/**
 * What a public booking request names, split out of mankai_fb_resolve_booking_request() (booking-resolve.php): the
 * ?type= / ?form= values, the Stripe return recovery of a lost form key, the lone intake form, and the session
 * type's payment settings.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// With no payment processor connected the Payment step is left out and the charge waits (the payment settings below).
require_once __DIR__ . '/booking-pay-later.php';

/**
 * Returns the session type key named by the legacy query arguments.
 *
 * Reads ?type=, ?session=, ?session_type= and ?session_type_key= in that order; the first one that is set and
 * not empty wins.
 *
 * @param bool $read_query Whether the query string is read at all.
 * @return string Session type key, empty when none is named.
 */
function mankai_fb_resolve_request_type_from_url( $read_query ) {
	$type_from_url = '';
	if ( $read_query ) {
		foreach ( array( 'type', 'session', 'session_type', 'session_type_key' ) as $arg ) {
			$candidate = mankai_request_get_key( $arg );
			if ( '' !== $candidate ) {
				$type_from_url = $candidate;
				break;
			}
		}
	}
	return $type_from_url;
}

/**
 * Returns the ?form= value, recovering a lost one when the visitor comes back from a paid Stripe checkout.
 *
 * @param bool $read_query Whether the query string is read at all.
 * @return string The form value: a session type key, an intake form id, a questionnaire id, or empty.
 */
function mankai_fb_resolve_request_form_param( $read_query ) {
	$form_get_raw = ( $read_query && mankai_request_has_get( 'form' ) ) ? mankai_request_get_text( 'form' ) : '';
	$form_get_raw = is_string( $form_get_raw ) ? $form_get_raw : '';

	$stripe_token   = '';
	$stripe_success = false;
	if ( $read_query ) {
		$stripe_token   = mankai_request_get_text( 'cp_stripe_token' );
		$stripe_success = ( '' !== $stripe_token && mankai_request_get_filled( 'cp_stripe_booking_success' ) );
	}
	if ( $stripe_success && '' === $form_get_raw ) {
		$pay_rec = mankai_pi_stripe_booking_row( $stripe_token );
		$stk     = ( is_array( $pay_rec ) && isset( $pay_rec['post_data'] ) && is_array( $pay_rec['post_data'] ) )
			? sanitize_key( (string) ( $pay_rec['post_data']['session_type_key'] ?? '' ) )
			: '';
		$fpid    = ( is_array( $pay_rec ) && isset( $pay_rec['post_data'] ) && is_array( $pay_rec['post_data'] ) )
			? absint( $pay_rec['post_data']['form_post_id'] ?? 0 )
			: 0;
		if ( '' !== $stk ) {
			$form_get_raw = $stk;
		} elseif ( $fpid > 0 ) {
			$form_get_raw = (string) $fpid;
		}
	}
	return $form_get_raw;
}

/**
 * Returns the id of the only bookable intake form, or 0 when there are none or several.
 *
 * Contact forms do not count.
 *
 * @return int Intake form post id, or 0.
 */
function mankai_fb_resolve_request_sole_intake_id() {
	$sole_intake = 0;
	if ( function_exists( 'mankai_fb_list_intake_forms' ) ) {
		$candidates = array();
		foreach ( mankai_fb_list_intake_forms() as $frow ) {
			$pid = isset( $frow['_post_id'] ) ? absint( $frow['_post_id'] ) : 0;
			if ( ! $pid ) {
				continue;
			}
			if ( function_exists( 'mankai_fb_is_contact_form' ) && mankai_fb_is_contact_form( $pid ) ) {
				continue;
			}
			$candidates[] = $pid;
		}
		$candidates = array_values( array_unique( $candidates ) );
		if ( 1 === count( $candidates ) ) {
			$sole_intake = $candidates[0];
		}
	}
	return $sole_intake;
}

/**
 * Sets the payment step of a session type's form from the session type's price and deposit.
 *
 * Pay in full charges the base price plus tax, a retainer charges the deposit plus tax, and a retainer of
 * zero turns the payment step off.
 *
 * @param array<string,mixed>|null|false $form Form row for the session type, or empty when it has none.
 * @param array<string,mixed>            $st   Session type row, already read as booking reads it.
 * @param string                         $type Session type key.
 * @return array<string,mixed>|null|false The form with its payment settings filled in (unchanged when empty).
 */
function mankai_fb_resolve_request_payment_settings( $form, array $st, $type ) {
	$bpm               = mankai_portal_session_type_get_booking_payment_mode( $st );
	$base_pf           = (float) ( $st['base_price'] ?? 0 );
	$dep_at_booking    = mankai_portal_session_type_get_deposit_at_booking( $st );
	$ret_amt           = $dep_at_booking < 0 ? 0.0 : max( 0.0, $dep_at_booking );
	$has_priced_addons = mankai_portal_booking_offers_priced_addons( $st );

	if ( $form ) {
		$form['settings']['booking_payment_mode'] = $bpm;
		$form['settings']['session_base_price']   = $base_pf;

		if ( 'pay_in_full' === $bpm ) {
			if ( $base_pf > 0 || $has_priced_addons ) {
				$form['settings']['payment_enabled']          = true;
				$pre_checkout                                 = max( 0, $base_pf );
				$tax_checkout                                 = mankai_portal_calc_booking_checkout_sales_tax( $pre_checkout, $type );
				$form['settings']['payment_amount']           = round( $pre_checkout + $tax_checkout, 2 );
				$form['settings']['payment_label']            = __( 'Session total', 'mankai-crm' );
				$form['settings']['retainer_checkout_amount'] = 0;
			}
		} elseif ( 'retainer' === $bpm && $ret_amt > 0 ) {
			$form['settings']['payment_enabled']          = true;
			$tax_ret                                      = mankai_portal_calc_booking_checkout_sales_tax( $ret_amt, $type );
			$form['settings']['payment_amount']           = round( $ret_amt + $tax_ret, 2 );
			$form['settings']['payment_label']            = __( 'Retainer', 'mankai-crm' );
			$form['settings']['retainer_checkout_amount'] = $ret_amt;
		} elseif ( 'retainer' === $bpm ) {
			$form['settings']['payment_enabled']          = false;
			$form['settings']['payment_amount']           = 0.0;
			$form['settings']['retainer_checkout_amount'] = 0;
		}
		// No payment processor connected: no Payment step that could only say "is not configured". The booking goes
		// through and what it would have charged stays owed (booking-pay-later.php).
		$form['settings'] = mankai_bf_pay_later_settings( $form['settings'] );
	}
	return $form;
}

/**
 * Returns the form, label and row for a session type key.
 *
 * Finds the session type in the catalog, collapses the add-on settings the way booking reads it, and fills the
 * form's payment settings from it. The label and row stay empty when the key is not in the catalog.
 *
 * @param string $type Session type key.
 * @return array{0:mixed,1:string,2:array<string,mixed>|null} The form, the context label, and the session type row.
 */
function mankai_fb_resolve_request_session_type( $type ) {
	$form              = mankai_fb_get_session_type_form( $type );
	$context_label     = '';
	$session_type_data = null;
	$settings          = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$types             = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( ( $st['key'] ?? '' ) === $type ) {
			// Everything downstream - the add-on step, the JS payload, the
			// calendar and the checkout math - reads this row, so collapse
			// the add-on settings here once rather than at each consumer.
			$st = mankai_bf_session_type_for_booking( $st );
			$session_type_data = $st;
			$context_label     = $st['label'] ?? $type;

			$form = mankai_fb_resolve_request_payment_settings( $form, $st, $type );
			break;
		}
	}
	return array( $form, $context_label, $session_type_data );
}

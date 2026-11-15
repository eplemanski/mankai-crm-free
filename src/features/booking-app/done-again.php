<?php
/**
 * The booking app after a booking is made: reloading the page shows the booking again instead of an empty first step.
 *
 * A booking made in the app answers with a signed reference (mankai_fb_booking_app_booked_token()); the page puts it
 * in its address as `cp_bf_booked` (assets/js/booking-claim.js). Opening that address again, by a reload or the back
 * button, renders "Your booking is in" with the session, its date and time, the way into the client's account and a
 * way to book another, instead of the wizard. The Stripe return, which also lands on a booking already made, is
 * decided here too.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The signed reference a booking's reply carries: the session ID and a keyed hash of it, so the address names only a
 * booking this site made for it and a guessed number shows nothing.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_fb_booking_app_booked_token( $session_id ) {
	$session_id = absint( $session_id );
	return $session_id > 0 ? $session_id . '.' . substr( wp_hash( 'cp_bf_booked|' . $session_id ), 0, 20 ) : '';
}

/**
 * The booked session the address names, when its reference is genuine.
 *
 * @return int Session post ID, or 0.
 */
function mankai_fb_booking_app_booked_id() {
	$raw = isset( $_GET['cp_bf_booked'] ) && is_string( $_GET['cp_bf_booked'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_bf_booked'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a signed, read-only reference.
	$id  = absint( strtok( $raw, '.' ) );
	if ( $id < 1 || ! hash_equals( mankai_fb_booking_app_booked_token( $id ), $raw ) ) {
		return 0;
	}
	return defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $id ) ? $id : 0;
}

/**
 * The card for a page that lands on a booking already made: the Stripe return, or a reload after booking. Empty when
 * the request is neither, and the wizard renders.
 *
 * @return string Notice page HTML, or ''.
 */
function mankai_fb_booking_app_done_notice() {
	// The Stripe return handler (template_redirect:8) already created the session by the time this runs, so a
	// re-render of the wizard would ask a paying client to fill the form again.
	$stripe_token = isset( $_GET['cp_stripe_token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['cp_stripe_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only return detect.
	if ( '' !== $stripe_token && ! empty( $_GET['cp_stripe_booking_success'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only return detect.
		$done_id = function_exists( 'mankai_pi_stripe_booking_completed_id' )
			? mankai_pi_stripe_booking_completed_id( $stripe_token )
			: (int) get_transient( 'mankai_stripe_booking_completed_' . $stripe_token );
		if ( $done_id > 0 && function_exists( 'mankai_bf_render_paid_booking_confirmation_html' ) ) {
			return mankai_fb_render_booking_app_notice( mankai_bf_render_paid_booking_confirmation_html() . mankai_bf_claim_notice_html( $done_id ) );
		}
	}
	$booked = mankai_fb_booking_app_booked_id();
	return $booked > 0 ? mankai_fb_render_booking_app_notice( mankai_fb_booking_app_booked_html( $booked ) ) : '';
}

/**
 * "Your booking is in": the session, its date and time, the way into the client's account (or, for a guest, the code
 * that adds the booking to it) and a way to book another session.
 *
 * @param int $session_id Session post ID.
 * @return string HTML.
 */
function mankai_fb_booking_app_booked_html( $session_id ) {
	$type  = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	$row   = function_exists( 'mankai_portal_get_session_type_by_key' ) ? mankai_portal_get_session_type_by_key( $type ) : null;
	$title = is_array( $row ) && ! empty( $row['label'] ) ? (string) $row['label'] : get_the_title( $session_id );
	$date  = (string) get_post_meta( $session_id, 'mankai_session_date', true );
	$time  = (string) get_post_meta( $session_id, 'mankai_session_time', true );
	$when  = '' !== $date ? wp_date( get_option( 'date_format' ), (int) strtotime( $date . ' 12:00:00' ) ) : '';
	if ( '' !== $when && '' !== $time ) {
		/* translators: 1: session date, 2: start time. */
		$when = sprintf( __( '%1$s at %2$s', 'mankai-crm' ), $when, wp_date( get_option( 'time_format' ), (int) strtotime( '2000-01-01 ' . $time ), new DateTimeZone( 'UTC' ) ) );
	}
	$line = '' !== $when
		/* translators: 1: session type name, 2: date and time. */
		? sprintf( __( 'We have your %1$s booking for %2$s.', 'mankai-crm' ), $title, $when )
		/* translators: %s: session type name. */
		: sprintf( __( 'We have your %s booking.', 'mankai-crm' ), $title );

	$account = function_exists( 'mankai_portal_get_portal_route_url' ) ? (string) mankai_portal_get_portal_route_url( 'dashboard' ) : '';
	$again   = remove_query_arg( array( 'cp_bf_booked' ) );

	// The receipt's own look (portal-booking-app.css): the account as the main action, booking again as a quiet link.
	$html  = '<div class="cp-bf-wrap"><div class="cp-bf-step cp-bf-confirmation" id="cp-bf-step-done"><div class="cp-bf-done-icon">&#10003;</div>';
	$html .= '<h3 class="cp-bf-step__title">' . esc_html__( 'Your booking is in', 'mankai-crm' ) . '</h3>';
	$html .= '<p class="cp-bf-step__desc">' . esc_html( $line ) . '</p>';
	// A booking that took no payment (no processor connected) says so again while the amount is still unpaid.
	$later = function_exists( 'mankai_bf_pay_later_for_session' ) && function_exists( 'mankai_bf_pay_later_client_note' ) ? mankai_bf_pay_later_for_session( $session_id ) : array();
	if ( $later ) {
		$html .= '<p class="cp-bf-step__desc">' . esc_html( mankai_bf_pay_later_client_note( $later, function_exists( 'mankai_fb_booking_app_brand' ) ? (string) ( mankai_fb_booking_app_brand( 'light' )['name'] ?? '' ) : '' ) ) . '</p>';
	}
	$html .= function_exists( 'mankai_bf_claim_notice_html' ) ? mankai_bf_claim_notice_html( $session_id ) : '';
	$html .= '<div class="mk-ba__receipt-actions">';
	if ( '' !== $account ) {
		$html .= '<a class="mk-ba__receipt-done" href="' . esc_url( $account ) . '">' . esc_html__( 'Go to your account', 'mankai-crm' ) . '</a>';
	}
	$html .= '<a class="mk-ba__receipt-chat" href="' . esc_url( $again ) . '">' . esc_html__( 'Book another session', 'mankai-crm' ) . '</a>';
	return $html . '</div></div></div>';
}

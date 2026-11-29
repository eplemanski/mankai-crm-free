<?php
/**
 * Booking confirmation when staff (or a quote) creates a session.
 *
 * Online bookings call mankai_portal_session_send_booking_confirmed_once() from booking-submit-session.php.
 * Staff paths decide from $_POST in the same request as mankai_portal_session_created.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send booking_confirmed once per session through mankai_bf_send_confirmation_email().
 *
 * @param int                  $user_id         Client user ID.
 * @param string               $subject_context Session title fallback.
 * @param int                  $session_id      Session post ID.
 * @param array<string, mixed> $settings        Optional booking-form settings (empty for staff).
 * @return bool True when the send ran; false when skipped or blocked by the once-per-session guard.
 */
function mankai_portal_session_send_booking_confirmed_once( int $user_id, string $subject_context, int $session_id, array $settings = array() ): bool {
	$session_id = absint( $session_id );
	$user_id    = absint( $user_id );
	// The booking code loads lazily, for the booking page and its AJAX only; staff create requests are neither.
	if ( ! function_exists( 'mankai_bf_send_confirmation_email' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
	if ( ! $session_id || ! $user_id || ! function_exists( 'mankai_bf_send_confirmation_email' ) ) {
		return false;
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $session_id ) ) {
		if ( get_post_meta( $session_id, '_mankai_booking_confirmed_sent_at', true ) ) {
			return false;
		}
	}
	mankai_bf_send_confirmation_email( $user_id, $subject_context, $settings, $session_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $session_id ) ) {
		update_post_meta( $session_id, '_mankai_booking_confirmed_sent_at', current_time( 'mysql' ) );
	}
	return true;
}

/**
 * The session's name as the client reads it in their own booking confirmation: without the client's own name. A
 * booking's title is "Wedding Day Collection - Morgan Ellis"; the client knows who they are, so the email says
 * "Wedding Day Collection". A title that does not end in the client's name is left as it is.
 *
 * @param string $name   The session's name (its title as plain text).
 * @param string $client The client's display name.
 * @return string
 */
function mankai_portal_booking_confirmation_session_name( string $name, string $client ): string {
	$suffix = ' - ' . trim( $client );
	if ( ' - ' === $suffix || strlen( $name ) <= strlen( $suffix ) || 0 !== strcasecmp( substr( $name, -strlen( $suffix ) ), $suffix ) ) {
		return $name;
	}
	return trim( substr( $name, 0, -strlen( $suffix ) ) );
}

/**
 * What is still owed on a booking's invoice and when, as the confirmation email prints it ("$1,336.41", "November 20,
 * 2026"). A booking paid in full, or with nothing to pay, has neither: the email leaves its rows out.
 *
 * @param int $session_id Session post ID (anything else owes nothing here).
 * @return array{booking_balance:string,booking_due_date:string}
 */
function mankai_portal_booking_confirmation_owed( int $session_id ): array {
	$none = array(
		'booking_balance'  => '',
		'booking_due_date' => '',
	);
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) || ! function_exists( 'mankai_portal_email_events_entity_remaining' ) ) {
		return $none;
	}
	$remaining = mankai_portal_email_events_entity_remaining( $session_id );
	if ( $remaining <= (float) MANKAI_PORTAL_TOLERANCE ) {
		return $none;
	}
	$owed = array(
		'booking_balance'  => mankai_portal_email_events_format_money_plain( $remaining, (string) mankai_portal_get_currency( $session_id ) ),
		'booking_due_date' => '',
	);
	$next = function_exists( 'mankai_portal_calc_next_due_date' ) ? mankai_portal_calc_next_due_date( $session_id ) : array();
	if ( ! empty( $next['date'] ) && $next['date'] instanceof DateTimeInterface ) {
		$owed['booking_due_date'] = mankai_portal_email_events_normalize_date_label( $next['date'] );
	}
	return $owed;
}

/**
 * Whether this mankai_portal_session_created source should email booking_confirmed in the current request.
 *
 * @param string $source Hook source (admin, calendar_quick, quote, booking, …).
 * @return bool
 */
function mankai_portal_session_staff_should_email_booking_confirmation( string $source ): bool {
	$source = sanitize_key( $source );
	if ( 'booking' === $source ) {
		return false;
	}
	if ( 'quote' === $source ) {
		return true;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same request as an already-nonce-checked create handler.
	$post = wp_slash( mankai_request_post_all( array( 'url' => array( 'cp_mkportal_return_url' ) ) ) ); // Slashed, as the reads below unslash each field.
	if ( 'calendar_quick' === $source ) {
		$raw = isset( $post['send_booking_confirmation'] )
			? sanitize_text_field( wp_unslash( $post['send_booking_confirmation'] ) )
			: '1';
		return '0' !== $raw && 'false' !== $raw;
	}
	if ( 'admin' === $source ) {
		$return = isset( $post['cp_mkportal_return_url'] ) ? esc_url_raw( wp_unslash( $post['cp_mkportal_return_url'] ) ) : '';
		if ( '' !== $return && false !== strpos( $return, 'cp_surface=mobile' ) ) {
			return true;
		}
		return ! empty( $post['cp_send_booking_confirmation'] );
	}
	return false;
}

/**
 * After a session is created, email booking_confirmed when the path and form say so.
 *
 * @param int    $post_id Session post ID.
 * @param string $source  Creation source passed to mankai_portal_session_created.
 * @return void
 */
function mankai_portal_session_on_created_maybe_booking_confirm( $post_id, $source ): void {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! mankai_portal_session_staff_should_email_booking_confirmation( (string) $source ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
		return;
	}
	$user_id = absint( get_post_meta( $post_id, 'mankai_client_user_id', true ) );
	if ( ! $user_id ) {
		return;
	}
	mankai_portal_session_send_booking_confirmed_once( $user_id, get_the_title( $post_id ), $post_id, array() );
}

add_action( 'mankai_portal_session_created', 'mankai_portal_session_on_created_maybe_booking_confirm', 25, 2 );

/**
 * Whether the session being created emails its client nothing: the New session wizard with "Email the client a
 * booking confirmation" unticked. The contract and the questionnaire the session type adds are still attached to
 * the session, but they are not announced (no email, no portal update) until staff send them.
 *
 * @param bool|null $set True starts holding, false stops, null only reads.
 * @return bool
 */
function mankai_portal_session_client_mail_held( $set = null ): bool {
	static $held = false;
	if ( null !== $set ) {
		$held = (bool) $set;
	}
	return $held;
}

/**
 * Start holding the client's email when the wizard's confirmation is unticked, before anything else runs on the new session.
 *
 * @param int    $post_id Session post ID.
 * @param string $source  Creation source passed to mankai_portal_session_created.
 * @return void
 */
function mankai_portal_session_hold_client_mail_on_created( $post_id, $source ): void {
	unset( $post_id );
	mankai_portal_session_client_mail_held( 'calendar_quick' === sanitize_key( (string) $source ) && ! mankai_portal_session_staff_should_email_booking_confirmation( 'calendar_quick' ) );
}

/**
 * Stop holding once every listener on the new session has run.
 *
 * @return void
 */
function mankai_portal_session_release_client_mail_on_created(): void {
	mankai_portal_session_client_mail_held( false );
}

add_action( 'mankai_portal_session_created', 'mankai_portal_session_hold_client_mail_on_created', 1, 2 );
add_action( 'mankai_portal_session_created', 'mankai_portal_session_release_client_mail_on_created', 9999, 0 );

add_action( 'mankai_portal_cal_quick_modal_footer_extras', 'mankai_portal_session_echo_cal_quick_booking_confirm_checkbox' );

/**
 * Calendar quick-create footer: booking confirmation checkbox (AJAX flag, no name attribute), and what leaving it
 * unticked means.
 *
 * @return void
 */
function mankai_portal_session_echo_cal_quick_booking_confirm_checkbox(): void {
	echo '<div class="cp-nsw__confirm-wrap">';
	echo '<label class="cp-nsw__confirm" id="cp-cal-quick-booking-confirm-wrap" for="cp-cal-quick-send-booking-confirm">';
	echo '<input type="checkbox" class="cp-nsw__check" id="cp-cal-quick-send-booking-confirm" value="1" checked aria-describedby="cp-cal-quick-booking-confirm-note" />';
	echo '<span class="cp-nsw__box" aria-hidden="true"></span>';
	echo '<span class="cp-nsw__confirm-text">' . esc_html__( 'Email the client a booking confirmation', 'mankai-crm' ) . '</span>';
	echo '</label>';
	echo '<p class="cp-nsw__hint cp-nsw__confirm-note" id="cp-cal-quick-booking-confirm-note">' . esc_html__( 'Unticked, the client gets no email. Contracts and forms are still added, for you to send later.', 'mankai-crm' ) . '</p>';
	echo '</div>';
}

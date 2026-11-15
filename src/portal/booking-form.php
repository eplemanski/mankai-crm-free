<?php
/**
 * Mankai CRM - Frontend Booking Form
 *
 * Renders the multi-step intake/booking form on the frontend.
 * Handles: user identification, questionnaire, appointment picker,
 * contract signing, PayPal payment, and submission processing.
 *
 * Shortcodes: [mankai_crm_booking_form], [mankai_crm_intake_form], [mankai_crm_contact_form] (the unprefixed tags are aliases).
 * URL args:  ?form=<session_type_key> (session key string, or numeric key if it matches a session type)
 *            ?form=<intake_form_post_id> (numeric - intake CPT id when it is not a session type key)
 *            Legacy: ?type= / ?session= / ?session_type= / ?session_type_key=
 *            Internal: ?form=form_… (questionnaire form_id string → resolves to session type)
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-resolve.php';
require_once __DIR__ . '/booking-reply.php';
require_once __DIR__ . '/booking-form-records.php';
require_once __DIR__ . '/contact-form-fields.php';
require_once __DIR__ . '/booking-form-scripts.php';
require_once __DIR__ . '/booking-submit-checks.php';
require_once __DIR__ . '/booking-submit-checkout.php';
require_once __DIR__ . '/booking-submit-session.php';
require_once __DIR__ . '/booking-submit-lead.php';
require_once __DIR__ . '/booking-render-payment.php';
require_once __DIR__ . '/booking-render-markup.php';
require_once __DIR__ . '/booking-render-data.php';
require_once __DIR__ . '/booking-contract-body.php';
require_once __DIR__ . '/booking-slot-validation.php';
require_once __DIR__ . '/booking-public-checkout.php';
require_once __DIR__ . '/booking-paypal-order.php';
require_once __DIR__ . '/booking-paypal-refund.php';
require_once __DIR__ . '/contact-form-submit.php';
require_once __DIR__ . '/contact-form-markup.php';

// Shared payment-integrity primitives (rate limits, slot holds, PayPal
// order binding/verified capture, durable reconciliation).
if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/features/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/features/payment-integrity/loader.php';
}

// Shortcodes + AJAX + public portal.css helper: portal/booking-form-register.php (SLS-08).

/**
 * Renders the booking form shortcode.
 *
 * @param array $atts Shortcode attributes, type and form.
 * @return string Form HTML, or an error message.
 */
function mankai_fb_render_booking_form_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'type' => '',
			'form' => '',
		),
		$atts,
		'mankai_crm_booking_form'
	);

	// Resolve once so booking-settings permalink logs (H1) run on every booking shortcode view.
	if ( function_exists( 'mankai_fb_get_booking_page_permalink' ) ) {
		mankai_fb_get_booking_page_permalink();
	}

	$stripe_token = mankai_request_get_text( 'cp_stripe_token' );
	if ( '' !== $stripe_token && mankai_request_get_filled( 'cp_stripe_booking_success' ) ) {
		$done_id = mankai_pi_stripe_booking_completed_id( $stripe_token );
		if ( $done_id > 0 && function_exists( 'mankai_bf_render_paid_booking_confirmation_html' ) ) {
			return mankai_bf_render_paid_booking_confirmation_html() . mankai_bf_claim_notice_html( $done_id );
		}
	}

	$resolved = mankai_fb_resolve_booking_request(
		array(
			'type' => $atts['type'],
			'form' => $atts['form'],
		)
	);

	if ( is_wp_error( $resolved ) ) {
		return '<div class="cp-bf-error"><p>' . esc_html( $resolved->get_error_message() ) . '</p></div>';
	}

	$rendered = mankai_fb_render_form( $resolved['form'], $resolved['context'] );
	return $rendered['html'];
}


// ─────────────────────────────────────────────────────────────
// BOOKING CONTRACT BODY (macros + formatting)
// ─────────────────────────────────────────────────────────────

/**
 * Build contract HTML for the booking form (server-resolved static macros; live fields preserved as {{tokens}}).
 *
 * @param array<string,mixed>      $settings           Form settings.
 * @param array<string,mixed>|null $session_type_data Session type row.
 * @param string                   $context_label      Display label for session type.
 * @param WP_User|null             $current_user       Logged-in client, if any.
 * @return array{display:string,raw:string,formatted_raw:string} display = HTML for initial render; raw = template before macro resolution (for JS); formatted_raw = wpautop(raw) with tokens intact.
 */
function mankai_fb_prepare_booking_contract_body( array $settings, $session_type_data, $context_label, $current_user ) {
	$contract_body = mankai_fb_booking_contract_template_body( $settings, $session_type_data );
	if ( ! $contract_body || ! function_exists( 'mankai_portal_doc_resolve_macros' ) ) {
		return array(
			'display'       => is_string( $contract_body ) ? $contract_body : '',
			'raw'           => is_string( $contract_body ) ? $contract_body : '',
			'formatted_raw' => is_string( $contract_body ) ? ( function_exists( 'mankai_portal_doc_format_body_html' ) ? mankai_portal_doc_format_body_html( $contract_body ) : $contract_body ) : '',
		);
	}

	$raw_template = $contract_body;

	$contract_extra = mankai_fb_booking_contract_client_values( $current_user );

	$bf_contract_curr = $settings['payment_currency'] ?? mankai_portal_get_default_currency();
	if ( is_array( $session_type_data ) ) {
		$contract_extra = array_merge(
			$contract_extra,
			mankai_fb_booking_contract_session_values( $session_type_data, $context_label ),
			mankai_fb_booking_contract_deposit_values( $session_type_data, $bf_contract_curr )
		);
	}

	// Live fields: filled in the browser from booking-step selections / ident fields.
	$preserve_live = array(
		'client_name',
		'client_email',
		'client_phone',
		'client_address',
		'session_date',
		'session_time',
		'session_time_range',
		'session_total',
		'fee',
		'total',
	);

	$contract_body = mankai_portal_doc_resolve_macros(
		$contract_body,
		0,
		$contract_extra,
		array( 'preserve_empty' => $preserve_live )
	);

	if ( function_exists( 'mankai_portal_doc_format_body_html' ) ) {
		$contract_body = mankai_portal_doc_format_body_html( $contract_body );
	}

	$formatted_raw = $raw_template;
	if ( function_exists( 'mankai_portal_doc_format_body_html' ) ) {
		$formatted_raw = mankai_portal_doc_format_body_html( $raw_template );
	}

	return array(
		'display'       => $contract_body,
		'raw'           => $raw_template,
		'formatted_raw' => $formatted_raw,
	);
}

/**
 * Whether the booking wizard should include a contract step at checkout.
 *
 * @param array<string,mixed>|null $session_type_data Session type row.
 * @param array<string,mixed>      $settings          Form settings.
 * @param array<string,mixed>      $contract_pack     Output from mankai_fb_prepare_booking_contract_body().
 */
function mankai_fb_booking_contract_at_checkout( $session_type_data, array $settings, array $contract_pack ) {
	if ( is_array( $session_type_data ) && '' !== trim( (string) ( $session_type_data['preset_contract_template_id'] ?? '' ) ) ) {
		return true;
	}
	$raw = trim( (string) ( $contract_pack['raw'] ?? '' ) );
	if ( '' !== $raw ) {
		return true;
	}
	if ( ! empty( $settings['contract_text'] ) && is_string( $settings['contract_text'] ) ) {
		return '' !== trim( $settings['contract_text'] );
	}
	return false;
}

// ─────────────────────────────────────────────────────────────
// FORM RENDERER
// ─────────────────────────────────────────────────────────────

/**
 * Build the booking wizard's markup.
 *
 * Defaults reproduce the [booking_form] output exactly. A full-screen shell that
 * wants the context banner or the progress bar somewhere else turns the matching
 * flag off; the progress markup is then handed back in 'progress_html' rather
 * than dropped, and must be wrapped in an element carrying the returned accent
 * and radius as inline --bf-accent / --bf-radius, which only #cp-bf-root sets.
 *
 * @param array $form    Form row (steps + settings).
 * @param array $context mode, context_label, session_type_key, session_type_data, form_post_id.
 * @param array $opts {
 *     Optional render flags.
 *
 *     @type bool $with_context_header Emit the .cp-bf-context block inline. Default true.
 *     @type bool $with_progress       Emit the progress bar + stepper inline. Default true.
 * }
 * @return array{html:string,progress_html:string,accent:string,radius:int,steps_meta:array<int,array{id:string,label:string}>,summary:array<string,mixed>}
 */
function mankai_fb_render_form( array $form, array $context, array $opts = array() ) {
	$with_context_header = ! isset( $opts['with_context_header'] ) || ! empty( $opts['with_context_header'] );
	$with_progress       = ! isset( $opts['with_progress'] ) || ! empty( $opts['with_progress'] );

	$form      = apply_filters( 'mankai_fb_public_form_schema', $form );
	$state     = mankai_fb_render_form_state( $form, $context );
	$js_config = mankai_fb_render_form_js_config( $form, $context, $state );

	$bf_btn_class  = ( 'rounded' === sanitize_key( (string) $state['btn_style'] ) ) ? ' cp-bf--btn-rounded' : '';
	$bf_root_style = '--bf-accent:' . esc_attr( (string) $state['accent'] ) . ';--bf-radius:' . absint( $state['radius'] ) . 'px;';
	do_action( 'mankai_fb_public_form_assets', $form );

	$bf_open_html     = mankai_fb_render_form_open_html( $bf_btn_class, $bf_root_style );
	$bf_context_html  = mankai_fb_render_form_context_html( $context, $state['is_ph'] );
	$bf_progress_html = mankai_fb_render_form_progress_html();
	$bf_body_html     = mankai_fb_render_form_body_html( $context, $state, $js_config );

	$bf_html = $bf_open_html;
	if ( $with_context_header ) {
		$bf_html .= $bf_context_html;
	}
	if ( $with_progress ) {
		$bf_html .= $bf_progress_html;
	}
	$bf_html .= $bf_body_html;

	$bf_steps_meta = mankai_fb_render_form_steps_meta(
		$state['bf_js_addon_items'],
		$state['bf_js_session_type'],
		$state['steps'],
		$state['appointment_step_active'],
		$state['bf_contract_at_checkout'],
		$state['bf_payment_step']
	);
	$bf_summary    = mankai_fb_render_form_summary( $context, $state['session_type_data'] );

	return array(
		'html'          => $bf_html,
		'progress_html' => $with_progress ? '' : $bf_progress_html,
		'accent'        => (string) $state['accent'],
		'radius'        => (int) $state['radius'],
		'steps_meta'    => $bf_steps_meta,
		'summary'       => $bf_summary,
	);
}


// ─────────────────────────────────────────────────────────────
// BOOKED DATES QUERY (photographer mode)
// ─────────────────────────────────────────────────────────────

/**
 * Returns booked dates and occupied slots for a session type.
 *
 * @param string $session_type_key Session type key.
 * @return array Booked dates and slots, or empty lists.
 */
function mankai_bf_get_booked_dates( $session_type_key ) {
	$sessions = mankai_bf_query_upcoming_session_occupancy();
	$leads    = mankai_bf_query_upcoming_lead_occupancy();
	return mankai_bf_occupancy_payload_from_rows( $sessions, $leads, $session_type_key );
}

/**
 * Returns blocked calendar dates.
 *
 * @return array Blocked dates, or an empty array.
 */
function mankai_bf_get_blocked_dates() {
	$occ = mankai_bf_get_blocked_occupancy();
	return isset( $occ['dates'] ) && is_array( $occ['dates'] ) ? $occ['dates'] : array();
}


// ─────────────────────────────────────────────────────────────
// Server-side slot validation + transient lock (booking save)
// ─────────────────────────────────────────────────────────────

/**
 * Transient key for a calendar slot: `mankai_cal_slot_{Y-m-d}_{H-i}` (time uses hyphens).
 *
 * @param string $date Y-m-d.
 * @param string $time H:i or empty.
 * @return string Empty if date invalid.
 */
function mankai_bf_cal_slot_transient_key( $date, $time ) {
	$date = sanitize_text_field( (string) $date );
	$time = sanitize_text_field( (string) $time );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return '';
	}
	if ( $time && preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		$time_part = str_replace( ':', '-', $time );
	} else {
		$time_part = '00-00';
	}
	return 'mankai_cal_slot_' . $date . '_' . $time_part;
}

/**
 * Option name of the booking commit lock for a date.
 *
 * @param string $date Y-m-d.
 * @return string Empty if the date is invalid.
 */
function mankai_bf_cal_date_lock_option( $date ) {
	$key = mankai_bf_cal_slot_transient_key( $date, '' );
	return '' === $key ? '' : $key . '_lock';
}

/**
 * Acquire the exclusive commit lock for a booking date.
 *
 * One lock per calendar DATE, not per start time: two clients choosing
 * overlapping but different start times on the same day (10:00 and 10:30)
 * must not both pass slot validation before either session is written. The
 * row is created with an exclusive insert, expires on its own if a request is
 * killed, and a concurrent commit on the same date is waited out briefly.
 *
 * @param string $date Y-m-d.
 * @param string $time H:i (kept for compatibility; the lock covers the date).
 * @return bool True if this request holds the lock.
 */
function mankai_bf_acquire_cal_slot_lock( $date, $time ) {
	$opt = mankai_bf_cal_date_lock_option( $date );
	if ( '' === $opt ) {
		return false;
	}
	if ( ! empty( $GLOBALS['mankai_bf_cal_lock_owner'][ $opt ] ) ) {
		return true; // Re-entrant within one request.
	}
	$owner    = mankai_pi_token();
	$deadline = microtime( true ) + 4.0;
	for ( $attempt = 0; $attempt < 40; $attempt++ ) {
		// TTL covers the full critical section: gateway capture HTTP round-trips
		// (up to 3 × 30s) happen while the lock is held.
		$payload = array(
			'owner'   => $owner,
			'expires' => time() + 240,
		);
		$won     = mankai_pi_option_add_exclusive( $opt, $payload );
		if ( $won ) {
			$GLOBALS['mankai_bf_cal_lock_owner'][ $opt ] = $owner;
			return true;
		}
		$row = mankai_pi_option_get_uncached( $opt );
		if ( is_array( $row ) && (int) ( $row['expires'] ?? 0 ) < time() ) {
			// Left behind by a request that died mid-commit: clear and retry now.
			mankai_pi_option_delete_if_unchanged( $opt, $row );
			continue;
		}
		if ( microtime( true ) >= $deadline ) {
			return false;
		}
		usleep( 250000 );
	}
	return false;
}

/**
 * Release the date commit lock after booking meta is saved (or on failure).
 * Only the request that took the lock can release it.
 *
 * @param string $date Y-m-d.
 * @param string $time H:i (unused; the lock covers the date).
 */
function mankai_bf_release_cal_slot_lock( $date, $time ) {
	$opt = mankai_bf_cal_date_lock_option( $date );
	if ( '' === $opt || empty( $GLOBALS['mankai_bf_cal_lock_owner'][ $opt ] ) ) {
		return;
	}
	$owner = (string) $GLOBALS['mankai_bf_cal_lock_owner'][ $opt ];
	unset( $GLOBALS['mankai_bf_cal_lock_owner'][ $opt ] );
	$row = mankai_pi_option_get_uncached( $opt );
	if ( is_array( $row ) && hash_equals( (string) ( $row['owner'] ?? '' ), $owner ) ) {
		mankai_pi_option_delete_if_unchanged( $opt, $row );
	}
}

/**
 * Public booking slot check.
 *
 * $session_duration_override is occupancy minutes when extra_time add-ons
 * lengthen the session. 0 keeps the type slot / default duration.
 *
 * @param string               $date                       Y-m-d.
 * @param string               $time                       H:i or empty.
 * @param string               $session_type_key           Type key.
 * @param array<string, mixed> $st_data                    Session type row.
 * @param int                  $session_duration_override  Occupancy minutes or 0.
 * @return true|\WP_Error
 */
function mankai_bf_validate_booking_slot( $date, $time, $session_type_key, $st_data = array(), $session_duration_override = 0 ) {
	if ( ! $date ) {
		return true;
	}

	// Validate against the studio calendar when the paid availability modes are
	// locked, so this agrees with the slots the public calendar offered.
	if ( is_array( $st_data ) ) {
		$st_data = mankai_bf_session_type_for_booking( $st_data );
	}

	$sel_ymd = mankai_bf_civil_ymd_from_booking_date( $date );
	if ( '' === $sel_ymd ) {
		return new WP_Error( 'invalid_date', __( 'The selected date is in the past.', 'mankai-crm' ) );
	}
	$date_error = mankai_bf_slot_date_window_error( $sel_ymd, $time );
	if ( $date_error ) {
		return $date_error;
	}

	if ( mankai_bf_slot_day_rejected( mankai_bf_slot_weekday_name( $sel_ymd ), $st_data ) ) {
		return new WP_Error( 'day_unavailable', __( 'The selected day is not available for booking.', 'mankai-crm' ) );
	}

	if ( ! mankai_bf_date_allowed_by_offering_window( $sel_ymd, is_array( $st_data ) ? $st_data : array() ) ) {
		return new WP_Error( 'outside_window', __( 'This session is not offered on the selected date.', 'mankai-crm' ) );
	}

	$notice_error = mankai_bf_slot_notice_error( $sel_ymd, $st_data );
	if ( $notice_error ) {
		return $notice_error;
	}

	$blocked_occ   = mankai_bf_slot_blocked_occupancy();
	$blocked_dates = isset( $blocked_occ['dates'] ) && is_array( $blocked_occ['dates'] ) ? $blocked_occ['dates'] : array();
	if ( in_array( $sel_ymd, $blocked_dates, true ) ) {
		return new WP_Error( 'date_blocked', __( 'The selected date is not available.', 'mankai-crm' ) );
	}

	$max_per_day = (int) ( $st_data['max_bookings_per_day'] ?? 0 );
	if ( $max_per_day > 0 && mankai_bf_slot_day_is_full( $sel_ymd, $session_type_key, $max_per_day ) ) {
		return new WP_Error( 'day_full', __( 'No more bookings are available on this date.', 'mankai-crm' ) );
	}

	if ( $time ) {
		return mankai_bf_slot_time_check( $sel_ymd, $time, $st_data, $session_duration_override, $blocked_occ );
	}

	return true;
}

/**
 * Slot check that uses extra_time add-ons for occupancy.
 *
 * An empty / unselected catalog keeps the type default. Money, location,
 * and shooter add-ons do not change the grid.
 *
 * @param string               $date             Y-m-d.
 * @param string               $time             H:i or empty.
 * @param string               $session_type_key Type key.
 * @param array<string, mixed> $st_data          Session type row.
 * @param mixed                $addons_raw       JSON or {id, qty} list.
 * @return true|\WP_Error
 */
function mankai_bf_validate_booking_slot_for_addons( $date, $time, $session_type_key, $st_data = array(), $addons_raw = '' ) {
	$st       = is_array( $st_data ) ? $st_data : array();
	$st       = mankai_bf_session_type_for_booking( $st );
	$override = 0;
	$override = (int) mankai_portal_booking_slot_duration_override( $st, $addons_raw );
	return mankai_bf_validate_booking_slot( $date, $time, $session_type_key, $st, $override );
}

/**
 * Serialize concurrent booking submits for the same idempotency key (TOCTOU guard).
 * Uses wp_cache_add when persistent object cache exists; else add_option (atomic on MySQL).
 *
 * @param string $idemp_key From mankai_fb_generate_idempotency_key().
 * @param string $mode      booking mode (photographer|developer).
 * @return bool True if this request holds the lock.
 */
function mankai_bf_acquire_booking_lock( $idemp_key, $mode ) {
	$idemp_key = (string) $idemp_key;
	$mode      = sanitize_key( (string) $mode );
	if ( '' === $idemp_key ) {
		return false;
	}
	$lock_id = md5( $idemp_key . '|' . $mode );
	$use_oc  = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	if ( $use_oc ) {
		// Must outlive the whole critical section (gateway capture + commit);
		// the shutdown handler releases it on every normal exit.
		return (bool) wp_cache_add( $lock_id, 1, 'mankai_bf_booking', 300 );
	}
	$opt = 'mankai_bf_booking_' . $lock_id;
	$now = microtime( true );
	$add = static function ( $name, $value ) {
		return mankai_pi_option_add_exclusive( $name, $value );
	};
	if ( $add( $opt, $now ) ) {
		return true;
	}
	// A lock left by a request that was killed outright (no shutdown handler)
	// must not block this client's booking indefinitely.
	$held = mankai_pi_option_get_uncached( $opt );
	if ( is_numeric( $held ) && (float) $held < $now - 300 ) {
		mankai_pi_option_delete_if_unchanged( $opt, $held );
		return $add( $opt, $now );
	}
	return false;
}

/**
 * Releases the booking submit lock for an idempotency key.
 *
 * @param string $idemp_key Same as acquire.
 * @param string $mode      Same as acquire.
 */
function mankai_bf_release_booking_lock( $idemp_key, $mode ) {
	$idemp_key = (string) $idemp_key;
	$mode      = sanitize_key( (string) $mode );
	if ( '' === $idemp_key ) {
		return;
	}
	$lock_id = md5( $idemp_key . '|' . $mode );
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
		wp_cache_delete( $lock_id, 'mankai_bf_booking' );
	} else {
		delete_option( 'mankai_bf_booking_' . $lock_id );
	}
}

// ─────────────────────────────────────────────────────────────
// Public AJAX reliability helpers
//
// The booking page reads every reply as text and parses JSON itself, so these
// keep replies parseable and actionable: stale security tokens come back as a
// JSON error carrying a fresh token (the page retries once), stray PHP output
// in front of the JSON is dropped, a fatal error becomes a JSON error, and slow
// follow-up work (emails, workflows) runs after the client has its answer.
// ─────────────────────────────────────────────────────────────

/**
 * Whether the request carries a valid booking security token.
 *
 * @param string $field Request field holding the token.
 * @return bool
 */
function mankai_bf_request_nonce_valid( $field = 'nonce' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this IS the verification.
	$raw = isset( $_REQUEST[ $field ] ) && is_string( $_REQUEST[ $field ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $field ] ) ) : '';
	return '' !== $raw && false !== wp_verify_nonce( $raw, 'mankai_bf_submit' );
}

/**
 * Reply to a stale or missing booking security token.
 *
 * Carries a fresh token so an open page can retry once without a reload and
 * without losing answers. A cross-site page cannot read this response, so the
 * token grants nothing a normal page load would not.
 */
function mankai_bf_send_nonce_error() {
	wp_send_json_error(
		array(
			'message' => __( 'This page was open for a while, so its security check expired. Please try again.', 'mankai-crm' ),
			'code'    => 'cp_bf_nonce',
			'nonce'   => wp_create_nonce( 'mankai_bf_submit' ),
		),
		403
	);
}

/**
 * Buffer a public booking AJAX reply so stray output cannot corrupt the JSON.
 */
function mankai_bf_ajax_output_guard() {
	if ( ! empty( $GLOBALS['mankai_bf_internal_stripe_complete'] ) || ! empty( $GLOBALS['mankai_bf_internal_paypal_complete'] ) ) {
		return;
	}
	if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() || ! empty( $GLOBALS['mankai_bf_output_guard_on'] ) ) {
		return;
	}
	$GLOBALS['mankai_bf_output_guard_on'] = true;
	ob_start( 'mankai_bf_ajax_output_filter' );
}

/**
 * Output handler for mankai_bf_ajax_output_guard(): drops notices/warnings printed
 * before the JSON body and turns a fatal error page into a JSON error.
 *
 * @param string $buffer Buffered output.
 * @param int    $phase  PHP_OUTPUT_HANDLER_* bitmask.
 * @return string
 */
function mankai_bf_ajax_output_filter( $buffer, $phase = 0 ) {
	if ( ! is_string( $buffer ) || '' === $buffer ) {
		return $buffer;
	}
	$pos = strpos( $buffer, '{"success":' );
	if ( false !== $pos ) {
		return 0 === $pos ? $buffer : substr( $buffer, $pos );
	}
	if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
		return $buffer;
	}
	$trim = trim( $buffer );
	if ( '-1' === $trim || '0' === $trim ) {
		return $buffer;
	}
	$err   = error_get_last();
	$fatal = is_array( $err ) && in_array( (int) ( $err['type'] ?? 0 ), array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR, E_USER_ERROR ), true );
	if ( ! $fatal && false === stripos( $buffer, 'critical error' ) ) {
		return $buffer;
	}
	$json = function_exists( 'wp_json_encode' ) ? 'wp_json_encode' : 'json_encode';
	return (string) $json(
		array(
			'success' => false,
			'data'    => array(
				'message' => function_exists( '__' )
					? __( 'The website hit an error while saving. Your answers are still on this page. Please try again in a moment, and contact the studio if it keeps happening.', 'mankai-crm' )
					: 'The website hit an error while saving. Please try again in a moment.',
				'code'    => 'cp_bf_server_error',
			),
		)
	);
}

/**
 * Release the short calendar-slot lock on shutdown (error exits and fatals).
 * The success path clears $GLOBALS['mankai_bf_slot_lock_held'] after releasing.
 */
function mankai_bf_slot_lock_shutdown_release() {
	if ( empty( $GLOBALS['mankai_bf_slot_lock_held'] ) || ! is_array( $GLOBALS['mankai_bf_slot_lock_held'] ) ) {
		return;
	}
	list( $d, $t ) = array_pad( $GLOBALS['mankai_bf_slot_lock_held'], 2, '' );
	mankai_bf_release_cal_slot_lock( (string) $d, (string) $t );
	$GLOBALS['mankai_bf_slot_lock_held'] = null;
}

/**
 * Release booking lock on shutdown (wp_send_json_* calls wp_die; try/finally does not run).
 */
function mankai_bf_booking_lock_shutdown_release() {
	if ( empty( $GLOBALS['mankai_bf_booking_lock_held'] ) || ! is_array( $GLOBALS['mankai_bf_booking_lock_held'] ) ) {
		return;
	}
	$h = $GLOBALS['mankai_bf_booking_lock_held'];
	mankai_bf_release_booking_lock( $h['idemp_key'] ?? '', $h['mode'] ?? '' );
	$GLOBALS['mankai_bf_booking_lock_held'] = null;
}

// ─────────────────────────────────────────────────────────────
// Failure compensation registry (invariants I5/I7)
//
// Every reservation or external capture registers a compensation spec that
// runs on shutdown unless explicitly cleared before the success response.
// wp_send_json_error() exits via wp_die(), and fatals/process death also run
// shutdown handlers, so failed checkouts always release coupon uses and
// refund-or-reconcile orphan captures.
// ─────────────────────────────────────────────────────────────

/**
 * Registers a checkout compensation to run unless the step is cleared.
 *
 * @param string $key  Unique compensation key (replaced on re-register).
 * @param array  $spec array{type:string, ...} — see mankai_bf_compensation_shutdown().
 */
function mankai_bf_compensation_register( $key, array $spec ) {
	if ( ! isset( $GLOBALS['mankai_bf_compensations'] ) || ! is_array( $GLOBALS['mankai_bf_compensations'] ) ) {
		$GLOBALS['mankai_bf_compensations'] = array();
	}
	$GLOBALS['mankai_bf_compensations'][ (string) $key ] = $spec;
	if ( empty( $GLOBALS['mankai_bf_compensation_shutdown_registered'] ) ) {
		$GLOBALS['mankai_bf_compensation_shutdown_registered'] = true;
		register_shutdown_function( 'mankai_bf_compensation_shutdown' );
	}
}

/**
 * Drops one compensation after that checkout step has committed.
 *
 * @param string $key Compensation key to drop (step committed successfully).
 */
function mankai_bf_compensation_clear( $key ) {
	unset( $GLOBALS['mankai_bf_compensations'][ (string) $key ] );
}

/** Drop all pending compensations (checkout fully committed). */
function mankai_bf_compensation_commit_all() {
	$GLOBALS['mankai_bf_compensations'] = array();
}

/**
 * Shutdown worker: executes still-registered compensations.
 */
function mankai_bf_compensation_shutdown() {
	$specs                              = isset( $GLOBALS['mankai_bf_compensations'] ) && is_array( $GLOBALS['mankai_bf_compensations'] )
		? $GLOBALS['mankai_bf_compensations']
		: array();
	$GLOBALS['mankai_bf_compensations'] = array();

	foreach ( $specs as $spec ) {
		if ( ! is_array( $spec ) ) {
			continue;
		}
		$type = (string) ( $spec['type'] ?? '' );

		if ( 'coupon_release' === $type ) {
			mankai_coupon_release_usage( (string) ( $spec['coupon_id'] ?? '' ) );
			continue;
		}

		if ( 'gc_release' === $type ) {
			mankai_gc_release_stripe_booking_reservation( (string) ( $spec['token'] ?? '' ) );
			continue;
		}

		if ( 'refund_or_reconcile' === $type ) {
			mankai_bf_refund_or_reconcile(
				(string) ( $spec['gateway'] ?? '' ),
				(string) ( $spec['txn_id'] ?? '' ),
				(float) ( $spec['amount'] ?? 0 ),
				(string) ( $spec['currency'] ?? '' ),
				(string) ( $spec['note'] ?? 'Booking did not complete' )
			);
			continue;
		}

		if ( 'recon_payment_record' === $type ) {
			mankai_pi_recon_enqueue(
				array(
					'type'     => 'payment_record',
					'gateway'  => (string) ( $spec['gateway'] ?? '' ),
					'txn_id'   => (string) ( $spec['txn_id'] ?? '' ),
					'amount'   => (float) ( $spec['amount'] ?? 0 ),
					'currency' => (string) ( $spec['currency'] ?? '' ),
					'recipe'   => isset( $spec['recipe'] ) && is_array( $spec['recipe'] ) ? $spec['recipe'] : array(),
					'note'     => (string) ( $spec['note'] ?? 'Process ended before payment record persisted' ),
				)
			);
		}
	}
}

/**
 * Compensate an external charge that cannot complete locally: try an
 * immediate gateway refund; when that fails, queue a durable reconciliation
 * event (invariant I7 — money never diverges silently).
 *
 * @param string $gateway  'paypal'|'stripe'.
 * @param string $txn_id   Capture id (PayPal) or PaymentIntent id (Stripe).
 * @param float  $amount   Charged amount.
 * @param string $currency ISO currency.
 * @param string $note     Audit note (no secrets/PII).
 * @return bool True when the refund was accepted by the gateway now.
 */
function mankai_bf_refund_or_reconcile( $gateway, $txn_id, $amount, $currency, $note = '' ) {
	$gateway = sanitize_key( (string) $gateway );
	$txn_id  = sanitize_text_field( (string) $txn_id );
	if ( '' === $txn_id ) {
		return false;
	}

	$refunded = false;
	if ( 'paypal' === $gateway ) {
		$res      = mankai_pi_paypal_refund_capture( $txn_id, (float) $amount, (string) $currency, $note );
		$refunded = ! is_wp_error( $res );
	} elseif ( 'stripe' === $gateway && function_exists( 'mankai_portal_stripe_api_request' ) && 0 === strpos( $txn_id, 'pi_' ) ) {
		$res      = mankai_portal_stripe_api_request(
			'refunds',
			array( 'payment_intent' => $txn_id ),
			'POST',
			array( 'Idempotency-Key' => 'cp1r-' . md5( $txn_id ) )
		);
		$refunded = ! is_wp_error( $res );
	}

	if ( ! $refunded ) {
		mankai_pi_recon_enqueue(
			array(
				'type'     => 'refund_required',
				'gateway'  => $gateway,
				'txn_id'   => $txn_id,
				'amount'   => (float) $amount,
				'currency' => (string) $currency,
				'note'     => (string) $note,
			)
		);
	}

	return $refunded;
}

/**
 * Durable fingerprint of one submission: who booked, what, and which slot.
 *
 * @param string $email Client email.
 * @param string $scope Idempotency scope (form | type | date | time).
 * @return string
 */
function mankai_bf_booking_fingerprint( $email, $scope ) {
	return sha1( strtolower( trim( (string) $email ) ) . '|' . (string) $scope );
}

/**
 * Existing record for this exact submission, if any.
 *
 * The 10-minute idempotency windows catch double clicks and parallel retries.
 * Photographer bookings with a chosen slot also match a permanent fingerprint,
 * so a retry after a timeout - or a payment webhook retried hours later -
 * finds the booking it already made instead of telling the client their own
 * slot is taken or creating a second session. Cancelled or rescheduled
 * sessions never match.
 *
 * @param string               $email Client email.
 * @param string               $scope Idempotency scope.
 * @param string               $cpt   Target post type.
 * @param string               $mode  photographer|developer.
 * @param string               $fp    mankai_bf_booking_fingerprint().
 * @param array<string,string> $slot  array{date:string,time:string}.
 * @return int|false
 */
function mankai_bf_find_existing_submission( $email, $scope, $cpt, $mode, $fp, array $slot ) {
	$id = mankai_fb_check_duplicate_submission( (string) $email, (string) $scope, (string) $cpt );
	if ( $id || 'photographer' !== $mode || '' === (string) $email || '' === (string) $fp ) {
		return $id;
	}
	$date = (string) ( $slot['date'] ?? '' );
	$time = (string) ( $slot['time'] ?? '' );
	if ( '' === $date || '' === $time ) {
		return false;
	}
	$ids = get_posts(
		array(
			'post_type'      => $cpt,
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => '_mankai_bf_booking_fp',
					'value' => $fp,
				),
			),
		)
	);
	foreach ( (array) $ids as $pid ) {
		$pid    = (int) $pid;
		$status = sanitize_key( (string) get_post_meta( $pid, 'mankai_session_status', true ) );
		if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
			continue;
		}
		if ( (string) get_post_meta( $pid, 'mankai_session_date', true ) !== $date || (string) get_post_meta( $pid, 'mankai_session_time', true ) !== $time ) {
			continue; // Rescheduled since: the original slot is genuinely free again.
		}
		return $pid;
	}
	return false;
}

/**
 * A second Stripe checkout paid for a booking that already exists (for
 * example the client paid, went back, and paid again): refund the extra
 * charge instead of silently keeping it.
 *
 * @param int    $existing_id Existing session/lead id.
 * @param string $payment_txn Submitted payment reference.
 */
function mankai_bf_refund_duplicate_stripe_charge( $existing_id, $payment_txn ) {
	$payment_txn = (string) $payment_txn;
	if ( 0 !== strpos( $payment_txn, 'STRIPE_' ) ) {
		return;
	}
	$token = substr( $payment_txn, 7 );
	if ( '' === $token ) {
		return;
	}
	$existing_token = (string) get_post_meta( (int) $existing_id, '_mankai_bf_checkout_token', true );
	// Same checkout finishing twice (return page + webhook), or a booking made
	// before tokens were recorded: nothing extra was charged that we can prove.
	if ( '' === $existing_token || hash_equals( $existing_token, $token ) ) {
		return;
	}
	if ( mankai_pi_stripe_booking_completed_id( $token ) ) {
		return;
	}
	$pay = mankai_pi_stripe_booking_paid_payload( $token );
	if ( ! is_array( $pay ) || empty( $pay['txn_id'] ) ) {
		return;
	}
	mankai_bf_refund_or_reconcile( 'stripe', (string) $pay['txn_id'], (float) ( $pay['amount'] ?? 0 ), (string) ( $pay['currency'] ?? '' ), 'Second checkout for existing booking #' . (int) $existing_id );
	mankai_pi_stripe_done_set( 'booking', $token, (int) $existing_id, array( 'refunded_duplicate' => 1 ) );
}

// ─────────────────────────────────────────────────────────────
// Server-authoritative public checkout math (shared by the Stripe checkout
// endpoint, the PayPal create-order endpoint, and consistency checks).
// ─────────────────────────────────────────────────────────────

/**
 * Compute the authoritative charge for a public booking checkout request.
 * Never trusts client amounts.
 *
 * @param array  $req     Raw request fields: mode, session_type_key, form_post_id,
 *                        booking_addons, coupon_code, gc_id.
 * @param int    $user_id Resolved user (0 = anonymous).
 * @param string $gc_exclude_token Own reservation token to exclude from GC availability.
 * @return array|WP_Error array{
 *     form:array, settings:array, base_amount:float, amount:float,
 *     gc_deduct:float, currency:string (UPPER ISO), gc_card:array|null,
 *     coupon:array|null, payment_enabled:bool
 * }
 */
function mankai_bf_compute_public_checkout( array $req, $user_id = 0, $gc_exclude_token = '' ) {
	$mode             = sanitize_key( (string) ( $req['mode'] ?? 'developer' ) );
	$session_type_key = sanitize_key( (string) ( $req['session_type_key'] ?? '' ) );
	$form_post_id     = absint( $req['form_post_id'] ?? 0 );
	if ( function_exists( 'mankai_bf_is_session_catalog_booking' ) && mankai_bf_is_session_catalog_booking( $session_type_key ) ) {
		$mode = 'photographer';
	}

	$form = null;

	if ( $session_type_key && function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$form = mankai_bf_checkout_session_type_form( $session_type_key, $req );
		if ( $form instanceof WP_Error ) {
			return $form;
		}
	} elseif ( $form_post_id && function_exists( 'mankai_fb_get_intake_form' ) ) {
		$form = mankai_fb_get_intake_form( $form_post_id );
	}

	if ( ! $form || empty( $form['settings']['payment_enabled'] ) ) {
		return new WP_Error( 'cp_bf_payment_disabled', __( 'Payment is not enabled for this booking form.', 'mankai-crm' ) );
	}

	if ( is_array( $form['settings'] ?? null ) && function_exists( 'mankai_fb_normalize_settings_payment_currency' ) ) {
		$form['settings'] = mankai_fb_normalize_settings_payment_currency( $form['settings'] );
	}

	$settings    = $form['settings'];
	$base_amount = (float) ( $settings['payment_amount'] ?? 0 );
	if ( $base_amount <= 0 ) {
		return new WP_Error( 'cp_bf_bad_amount', __( 'Invalid booking amount.', 'mankai-crm' ) );
	}

	$amount = $base_amount;

	// Resolved before the gift-card and total rounding below, not after: those
	// amounts go to the gateway in this currency, so they have to be rounded to its
	// minor unit instead of to a presumed two decimals.
	$currency = strtoupper( sanitize_text_field( (string) ( $settings['payment_currency'] ?? '' ) ) );
	if ( '' === $currency ) {
		$currency = strtoupper( (string) mankai_portal_get_default_currency() );
	}

	// Coupon re-validation (same applicability rules as submit).
	$coupon_applied = mankai_bf_checkout_apply_coupon( $req, $settings, $user_id, $amount );
	$amount         = $coupon_applied['amount'];

	// Gift card: ownership-aware, capped at the available (unreserved) balance.
	$gift_applied = mankai_bf_checkout_apply_gift_card( $req, $user_id, $gc_exclude_token, $amount, $currency );
	if ( $gift_applied instanceof WP_Error ) {
		return $gift_applied;
	}
	$amount = $gift_applied['amount'];

	return array(
		'form'            => $form,
		'settings'        => $settings,
		'base_amount'     => $base_amount,
		'amount'          => mankai_portal_round_money_for_currency( max( 0, $amount ), $currency ),
		'gc_deduct'       => $gift_applied['gc_deduct'],
		'currency'        => $currency,
		'gc_card'         => $gift_applied['gc_card'],
		'coupon'          => $coupon_applied['coupon'],
		'payment_enabled' => true,
	);
}

// ─────────────────────────────────────────────────────────────
// AJAX: server-created PayPal order for booking checkout (PAY-001/PAY-002)
// ─────────────────────────────────────────────────────────────


/**
 * Create the PayPal order server-side so amount, currency, slot hold, and
 * gift-card reservation are bound to the order before the buyer approves it.
 */
function mankai_bf_ajax_pp_create_order() {
	$user_id = mankai_bf_pp_order_guard();

	$req = mankai_bf_pp_order_request();

	list( $checkout, $currency ) = mankai_bf_pp_order_checkout( $req, $user_id );

	// One internal token binds hold + gift-card reservation + order context.
	$token = mankai_pi_token();

	// Invariant I2: reserve the slot before the charge can start.
	$hold = mankai_bf_pp_order_hold_slot( $req, $checkout, $token );

	// Invariant I6: earmark the gift-card portion for this checkout.
	$gc_ctx = mankai_bf_pp_order_reserve_gift_card( $checkout, $token, $user_id, $hold );

	$all_post_data = mankai_bf_pp_order_post_data();
	$result        = mankai_bf_pp_order_create( $checkout, $currency, $req, $token, $hold, $gc_ctx, $user_id, $all_post_data );

	mankai_pi_stripe_pending_put(
		'booking',
		$token,
		array(
			'status'          => 'pending_payment',
			'post_data'       => mankai_portal_doc_signer_stash( $all_post_data ),
			'amount'          => (float) $checkout['amount'],
			'gc_deduct'       => (float) $checkout['gc_deduct'],
			'gc_id'           => $checkout['gc_card'] ? (string) $checkout['gc_card']['id'] : '',
			'currency'        => $currency,
			'user_id'         => (int) $user_id,
			'hold'            => $hold,
			'paypal_order_id' => (string) ( $result['order_id'] ?? '' ),
		)
	);

	wp_send_json_success(
		array(
			'order_id' => $result['order_id'],
			'amount'   => (float) $checkout['amount'],
			'currency' => $currency,
		)
	);
}


// ─────────────────────────────────────────────────────────────
// AJAX: Submit form
// ─────────────────────────────────────────────────────────────

/**
 * Public golden-hour times for booking form calendar (photography mode, same data as admin calendar).
 */
function mankai_bf_ajax_golden_hour() {
	if ( function_exists( 'ob_get_level' ) && ob_get_level() < 50 ) {
		ob_start();
	}
	// Public, read-only sun times for a date: no security token needed, so a
	// page left open (or served from a cache) keeps working. Rate limited below.
	$ip   = mankai_pi_client_ip();
	$key  = 'mankai_bf_gh_' . md5( $ip );
	$hits = (int) get_transient( $key );
	if ( $hits > 45 ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error( array( 'message' => __( 'Too many requests.', 'mankai-crm' ) ), 429 );
	}
	set_transient( $key, $hits + 1, 60 );

	$date = mankai_bf_public_post_field( 'date' );
	if ( ! function_exists( 'mankai_cal_golden_hour_data_for_date' ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		wp_send_json_error( array( 'message' => __( 'Service unavailable.', 'mankai-crm' ) ), 500 );
	}
	$data = mankai_cal_golden_hour_data_for_date( $date );
	if ( is_wp_error( $data ) ) {
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		$err_code = ( 'invalid_date' === $data->get_error_code() ) ? 400 : 500;
		wp_send_json_error( array( 'message' => $data->get_error_message() ), $err_code );
	}
	$data            = array_intersect_key( $data, array_flip( array( 'ok', 'error', 'message', 'date', 'date_label', 'location_label', 'golden' ) ) ); // Sun times only: never the studio/home GPS.
	$data['windows'] = mankai_bf_golden_hour_windows_for_date( $date );

	if ( ob_get_level() ) {
		ob_end_clean();
	}
	wp_send_json_success( $data );
}

/**
 * The day's golden-hour windows as minutes since midnight, studio time.
 *
 * The mankai_cal_golden_hour_data_for_date() function returns them only as display strings
 * ("6:41 am - 7:41 am"), which is all its modal ever needed. The booking form
 * now labels individual time cards, so it needs the boundaries as numbers it can
 * compare a slot start against without parsing a localized, site-formatted
 * range. The cached payload behind that call already carries the timestamps, so
 * this is a second read of the same transient, not a second sun lookup.
 *
 * Additive: the existing `golden` strings are untouched.
 *
 * @param string $date Y-m-d.
 * @return array<int,array{part:string,start:int,end:int}> Empty when unavailable.
 */
function mankai_bf_golden_hour_windows_for_date( $date ) {
	if ( ! function_exists( 'mankai_cal_get_sun_coordinates' ) || ! function_exists( 'mankai_cal_get_cached_golden_hour_payload' ) ) {
		return array();
	}

	$coord = mankai_cal_get_sun_coordinates();
	if ( ! $coord ) {
		return array();
	}

	$payload = mankai_cal_get_cached_golden_hour_payload( $date, $coord['lat'], $coord['lng'] );
	if ( is_wp_error( $payload ) || ! is_array( $payload ) || empty( $payload['available'] ) ) {
		return array();
	}

	$minutes = static function ( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return null;
		}
		return ( (int) wp_date( 'G', $timestamp ) ) * 60 + (int) wp_date( 'i', $timestamp );
	};

	$windows = array();
	foreach ( array( 'morning', 'evening' ) as $part ) {
		$start = $minutes( $payload[ $part . '_start_ts' ] ?? 0 );
		$end   = $minutes( $payload[ $part . '_end_ts' ] ?? 0 );
		if ( null === $start || null === $end || $end < $start ) {
			continue;
		}
		$windows[] = array(
			'part'  => $part,
			'start' => $start,
			'end'   => $end,
		);
	}

	return $windows;
}

/**
 * Sends the current booking payment amounts for a session type.
 *
 * @return void
 */
function mankai_bf_refresh_payment_config() {
	mankai_bf_ajax_output_guard();
	// Public, read-only pricing for a session type (already printed on the page),
	// so no security token is required. SEC-003: bounded per-IP budget.
	$rl = mankai_pi_rate_limit( 'bf_refresh_cfg', array( mankai_pi_client_ip() ), 30, 60 );
	if ( is_wp_error( $rl ) ) {
		wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
	}
	$type_key = mankai_bf_public_post_field( 'session_type_key', 'key' );
	if ( '' === $type_key ) {
		wp_send_json_success( array( 'changed' => false ) );
	}
	$pf_all = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$types  = is_array( $pf_all['session_types'] ?? null ) ? $pf_all['session_types'] : array();
	$st_row = null;
	foreach ( $types as $st ) {
		if ( ( $st['key'] ?? '' ) === $type_key ) {
			$st_row = $st;
			break;
		}
	}
	if ( ! $st_row ) {
		wp_send_json_success( array( 'changed' => false ) );
	}
	// Same booking-time view the page was rendered from.
	$st_row            = mankai_bf_session_type_for_booking( $st_row );
	$has_priced_addons = mankai_portal_session_type_has_priced_addons( $st_row );
	$bpm               = mankai_portal_session_type_get_booking_payment_mode( $st_row );
	$base_price        = (float) ( $st_row['base_price'] ?? 0 );
	$dep_at            = mankai_portal_session_type_get_deposit_at_booking( $st_row );
	$ret_amt           = $dep_at < 0 ? 0.0 : max( 0.0, $dep_at );
	$currency          = mankai_portal_get_default_currency();
	if ( function_exists( 'mankai_fb_normalize_settings_payment_currency' ) ) {
		$currency = mankai_fb_normalize_settings_payment_currency( array( 'payment_currency' => $currency ) )['payment_currency'];
	}

	$payment_amount  = 0.0;
	$payment_label   = __( 'Retainer', 'mankai-crm' );
	$payment_enabled = false;
	if ( 'pay_in_full' === $bpm ) {
		$tax            = mankai_portal_calc_booking_checkout_sales_tax( $base_price, $type_key );
		$payment_amount = round( $base_price + $tax, 2 );
		$payment_label  = __( 'Session total', 'mankai-crm' );
		// Matches the render: a $0 base priced only through add-ons still pays at booking.
		$payment_enabled = $base_price > 0 || $has_priced_addons;
	} elseif ( $ret_amt > 0 ) {
		$tax             = mankai_portal_calc_booking_checkout_sales_tax( $ret_amt, $type_key );
		$payment_amount  = round( $ret_amt + $tax, 2 );
		$payment_label   = __( 'Retainer', 'mankai-crm' );
		$payment_enabled = true;
	}
	wp_send_json_success(
		array(
			'changed'                  => true,
			'booking_payment_mode'     => $bpm,
			'payment_amount'           => $payment_amount,
			'payment_label'            => $payment_label,
			'payment_enabled'          => $payment_enabled,
			'payment_currency'         => $currency,
			'retainer_checkout_amount' => ( 'retainer' === $bpm ) ? $ret_amt : 0,
			'session_base_price'       => $base_price,
		)
	);
}


/**
 * Fresh page state for an open booking form.
 *
 * Booking pages are often served from a page cache that is hours old. The page
 * calls this on load, when it becomes visible again, and before paying, so a
 * cached copy never carries an expired security token, a stale "today", or a
 * calendar missing sessions booked since. Public data only.
 */
function mankai_bf_ajax_session() {
	mankai_bf_ajax_output_guard();
	$data = array(
		'nonce'          => wp_create_nonce( 'mankai_bf_submit' ),
		'uploadNonce'    => wp_create_nonce( 'mankai_form_upload' ),
		'siteToday'      => wp_date( 'Y-m-d' ),
		'siteNowMinutes' => (int) wp_date( 'G' ) * 60 + (int) wp_date( 'i' ),
	);
	$stk  = mankai_bf_public_post_field( 'session_type_key', 'key' );
	if ( ! empty( mankai_bf_public_post_field( 'calendar' ) ) ) {
		$limited = mankai_pi_rate_limit( 'bf_session_cal', array( mankai_pi_client_ip() ), 60, 60 );
		if ( ! is_wp_error( $limited ) ) {
			$data['calendar'] = mankai_bf_public_calendar_payload( $stk, true );
		}
	}
	wp_send_json_success( $data );
}

/**
 * Release the visitor's own slot hold after they close a payment window, so
 * the time is free for other clients right away. Owner-only: it needs the
 * random per-tab owner id the page generated. Always answers success - this
 * is housekeeping the client never needs to hear about.
 */
function mankai_bf_ajax_release_hold() {
	mankai_bf_ajax_output_guard();
	$released = false;
	if ( mankai_bf_request_nonce_valid( 'nonce' ) ) {
		$owner = mankai_pi_slot_hold_owner_from_request( '' );
		$date  = mankai_bf_post_field( 'date' );
		$time  = mankai_bf_post_field( 'time' );
		if ( '' !== $owner && '' !== $date && '' !== $time && mankai_pi_slot_hold_owned_by( $date, $time, $owner ) ) {
			mankai_pi_slot_hold_release( $date, $time, $owner );
			$released = true;
		}
	}
	wp_send_json_success( array( 'released' => $released ) );
}

/**
 * Run the booking submit handler in-process for a payment that already
 * happened (the return page after paying, a gateway webhook, or cron).
 *
 * - Re-slashes the stored payload the way WordPress slashes live requests, so
 *   answers containing quotes, backslashes or line breaks arrive intact.
 * - Acts as the client who started checkout, so a logged-in client's booking
 *   still completes when the webhook (which has no cookies) gets there first.
 * - Restores response headers afterwards: the handler replies through
 *   wp_send_json(), which would otherwise leave a JSON Content-Type on the HTML
 *   page the client lands on after paying.
 *
 * @param array<string,mixed> $post_data Stored (unslashed) request fields.
 * @param array<string,mixed> $overrides Fields forced for this completion.
 * @param int                 $user_id   Client who started checkout (0 = guest).
 * @param string[]            $flags     Internal-completion globals to raise.
 * @return array{json:string,threw:string}
 */
function mankai_bf_run_internal_submit( array $post_data, array $overrides, $user_id, array $flags ) {
	$old_post                            = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- snapshot restored below; no request field is read here.
	$old_req                             = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- snapshot restored below; no request field is read here.
	$fields                              = array_merge( $post_data, $overrides );
	$fields['cp_bf_hp']                  = '';
	$GLOBALS['mankai_bf_replay_payload'] = $fields;
	$_POST                               = wp_slash( $fields );
	$_REQUEST                            = array_merge( is_array( $_REQUEST ) ? $_REQUEST : array(), $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- $_POST is the stored, payment-verified payload assigned on the line above, not request input.

	$prev_user = (int) get_current_user_id();
	$user_id   = (int) $user_id;
	$switched  = false;
	if ( $user_id > 0 && $user_id !== $prev_user && get_userdata( $user_id ) ) {
		wp_set_current_user( $user_id );
		$switched = true;
	}

	$prev_status = function_exists( 'http_response_code' ) ? http_response_code() : false;
	$prev_type   = '';
	foreach ( headers_list() as $bf_header ) {
		if ( 0 === stripos( $bf_header, 'content-type:' ) ) {
			$prev_type = $bf_header;
		}
	}

	foreach ( $flags as $flag ) {
		$GLOBALS[ $flag ] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $flag is one of the mankai_bf_internal_*_complete names the two callers pass (see their array() arguments), all prefixed; each is unset again below.
	}
	$GLOBALS['mankai_bf_internal_submit_json'] = null;

	$doing_ajax = static function () {
		return true;
	};
	add_filter( 'wp_doing_ajax', $doing_ajax, 999 );
	$die_filter = static function () {
		return static function ( $message = '', $title = '', $args = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
			$buf                                       = ob_get_clean();
			$GLOBALS['mankai_bf_internal_submit_json'] = is_string( $buf ) ? $buf : '';
			throw new Exception( 'cp_bf_stripe_submit_done' );
		};
	};
	add_filter( 'wp_die_ajax_handler', $die_filter, 999 );

	$level = ob_get_level();
	$threw = '';
	ob_start();
	try {
		mankai_bf_ajax_submit_form();
		if ( null === $GLOBALS['mankai_bf_internal_submit_json'] && ob_get_level() > $level ) {
			$GLOBALS['mankai_bf_internal_submit_json'] = ob_get_clean();
		}
	} catch ( \Throwable $e ) {
		if ( 'cp_bf_stripe_submit_done' !== $e->getMessage() ) {
			$threw = '' !== $e->getMessage() ? $e->getMessage() : get_class( $e );
		}
	}
	while ( ob_get_level() > $level ) {
		ob_end_clean();
	}

	remove_filter( 'wp_doing_ajax', $doing_ajax, 999 );
	remove_filter( 'wp_die_ajax_handler', $die_filter, 999 );
	foreach ( $flags as $flag ) {
		unset( $GLOBALS[ $flag ] );
	}
	unset( $GLOBALS['mankai_bf_replay_payload'] );
	$_POST    = $old_post;
	$_REQUEST = $old_req;
	if ( $switched ) {
		wp_set_current_user( $prev_user );
	}
	if ( ! headers_sent() ) {
		header_remove( 'Content-Type' );
		if ( '' !== $prev_type ) {
			header( $prev_type );
		}
		if ( $prev_status && function_exists( 'status_header' ) ) {
			status_header( (int) $prev_status );
		}
	}

	return array(
		'json'  => '' !== $threw ? '' : (string) $GLOBALS['mankai_bf_internal_submit_json'],
		'threw' => $threw,
	);
}

/**
 * Decode a captured submit reply, ignoring anything printed before the JSON.
 *
 * @param string $buffer Captured output.
 * @return array<string,mixed>|null
 */
function mankai_bf_decode_internal_reply( $buffer ) {
	$buffer = (string) $buffer;
	$pos    = strpos( $buffer, '{"success":' );
	if ( false !== $pos && $pos > 0 ) {
		$buffer = substr( $buffer, $pos );
	}
	$decoded = json_decode( $buffer, true );
	return is_array( $decoded ) ? $decoded : null;
}

/**
 * The client paid on Stripe but the booking can never be created: refund,
 * free the slot and gift-card earmark, tell the client on the page they
 * return to, and tell the studio.
 *
 * @param string              $token  Booking checkout token.
 * @param array<string,mixed> $pay    Paid payload.
 * @param string              $reason Why the booking was refused.
 */
function mankai_bf_refund_unbookable_stripe_payment( $token, array $pay, $reason ) {
	$token  = (string) $token;
	$reason = sanitize_text_field( (string) $reason );
	$txn    = (string) ( $pay['txn_id'] ?? '' );
	$amount = (float) ( $pay['amount'] ?? 0 );
	$curr   = (string) ( $pay['currency'] ?? '' );
	$done   = false;
	if ( '' !== $txn ) {
		$done = mankai_bf_refund_or_reconcile( 'stripe', $txn, $amount, $curr, 'Paid booking could not be created: ' . $reason );
	}
	mankai_pi_stripe_pending_put(
		'booking',
		$token,
		array(
			'status'         => 'refunded',
			'payment_status' => 'refunded',
			'refund_reason'  => $reason,
			'refunded_at'    => time(),
		)
	);
	delete_transient( 'mankai_stripe_booking_payment_' . $token );

	$hold = isset( $pay['hold'] ) && is_array( $pay['hold'] ) ? $pay['hold'] : array();
	if ( ! empty( $hold['date'] ) && ! empty( $hold['time'] ) ) {
		mankai_pi_slot_hold_release( (string) $hold['date'], (string) $hold['time'], (string) ( $hold['owner'] ?? $token ) );
	}
	mankai_gc_release_stripe_booking_reservation( $token );

	set_transient(
		'mankai_stripe_booking_notice_' . $token,
		array(
			'type'    => 'error',
			'message' => '' !== $reason
				/* translators: %s: reason the booking could not be completed. */
				? sprintf( __( 'We couldn’t complete this booking, so your payment is being refunded automatically (refunds can take 5–10 business days to appear). Reason: %s', 'mankai-crm' ), $reason )
				: __( 'We couldn’t complete this booking, so your payment is being refunded automatically (refunds can take 5–10 business days to appear).', 'mankai-crm' ),
		),
		DAY_IN_SECONDS
	);

	$post_data = isset( $pay['post_data'] ) && is_array( $pay['post_data'] ) ? $pay['post_data'] : array();
	$client    = sanitize_email( (string) ( $post_data['client_email'] ?? '' ) );
	$studio    = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : get_option( 'admin_email' );
	if ( is_email( $studio ) ) {
		wp_mail(
			$studio,
			__( 'A paid booking could not be created and was refunded', 'mankai-crm' ),
			implode(
				"\n",
				array(
					__( 'A client paid on Stripe, but the booking could not be saved, so the payment was sent back automatically.', 'mankai-crm' ),
					'',
					/* translators: %s: reason. */
					sprintf( __( 'Reason: %s', 'mankai-crm' ), '' !== $reason ? $reason : '-' ),
					/* translators: %s: client email. */
					sprintf( __( 'Client email: %s', 'mankai-crm' ), '' !== $client ? $client : '-' ),
					/* translators: 1: amount, 2: currency. */
					sprintf( __( 'Amount: %1$s %2$s', 'mankai-crm' ), number_format( $amount, 2 ), strtoupper( $curr ) ),
					/* translators: %s: Stripe payment id. */
					sprintf( __( 'Stripe payment: %s', 'mankai-crm' ), '' !== $txn ? $txn : '-' ),
					$done ? __( 'Refund status: accepted by Stripe.', 'mankai-crm' ) : __( 'Refund status: Stripe did not accept the refund yet - it has been queued for reconciliation. Please check the payment in Stripe.', 'mankai-crm' ),
				)
			)
		);
	}
}

/**
 * Confirmation markup after a paid Stripe booking is committed server-side.
 *
 * @return string
 */
function mankai_bf_render_paid_booking_confirmation_html() {
	return '<div class="cp-bf-wrap"><div class="cp-bf-step cp-bf-confirmation" id="cp-bf-step-done"><div class="cp-bf-done-icon">&#10003;</div><h3 class="cp-bf-step__title">' . esc_html__( 'You’re all set!', 'mankai-crm' ) . '</h3><p class="cp-bf-step__desc">' . esc_html__( 'Your payment was successful and your booking has been submitted.', 'mankai-crm' ) . '</p></div></div>';
}

/**
 * Create the CRM session/lead from a verified Stripe booking payment payload.
 * Used by the browser return handler and the Stripe webhook so checkout does
 * not depend on the booking form rendering or client JS.
 *
 * @param string $token Checkout token.
 * @return array<string,mixed>|WP_Error
 */
function mankai_bf_complete_paid_stripe_booking( $token ) {
	$token = sanitize_text_field( (string) $token );
	if ( '' === $token ) {
		return new WP_Error( 'cp_bf_stripe_token', 'Missing booking token' );
	}
	$already = mankai_pi_stripe_booking_completed_id( $token );
	if ( $already ) {
		return array(
			'ok'        => true,
			'duplicate' => true,
			'post_id'   => (int) $already,
		);
	}
	$pay = mankai_pi_stripe_booking_paid_payload( $token );
	if ( ! is_array( $pay ) || empty( $pay['post_data'] ) || ! is_array( $pay['post_data'] ) ) {
		return new WP_Error( 'cp_bf_stripe_payload', 'Missing paid booking payload' );
	}

	$run = mankai_bf_run_internal_submit(
		$pay['post_data'],
		array(
			'payment_txn'    => 'STRIPE_' . $token,
			'payment_status' => 'completed',
		),
		(int) ( $pay['user_id'] ?? 0 ),
		array( 'mankai_bf_internal_stripe_complete' )
	);
	if ( '' !== $run['threw'] ) {
		return new WP_Error( 'cp_bf_stripe_submit_ex', $run['threw'] );
	}

	$decoded = mankai_bf_decode_internal_reply( $run['json'] );
	if ( ! is_array( $decoded ) ) {
		return new WP_Error( 'cp_bf_stripe_submit_json', 'Booking submit returned no result' );
	}
	if ( empty( $decoded['success'] ) ) {
		$msg = '';
		if ( isset( $decoded['data']['message'] ) ) {
			$msg = (string) $decoded['data']['message'];
		} elseif ( isset( $decoded['data'] ) && is_string( $decoded['data'] ) ) {
			$msg = $decoded['data'];
		}
		$code = isset( $decoded['data']['code'] ) ? (string) $decoded['data']['code'] : '';
		if ( in_array( $code, array( 'cp_bf_busy', 'cp_bf_slot_busy', 'cp_bf_server_error' ), true ) ) {
			// Another request is finishing this (or an overlapping) booking right
			// now: leave the payment in place and let the next attempt decide.
			return new WP_Error( 'cp_bf_stripe_submit_fail', $msg !== '' ? $msg : 'Booking submit failed' );
		}
		// The client has paid, but this booking can never be created (slot taken
		// meanwhile, form changed, …). Give the money back now instead of
		// leaving it for someone to notice.
		mankai_bf_refund_unbookable_stripe_payment( $token, $pay, $msg );
		return new WP_Error( 'cp_bf_booking_refunded', $msg !== '' ? $msg : 'Booking could not be completed; payment refunded' );
	}
	$post_id = isset( $decoded['data']['post_id'] ) ? absint( $decoded['data']['post_id'] ) : 0;
	if ( $post_id > 0 ) {
		mankai_pi_stripe_done_set( 'booking', $token, $post_id );
		set_transient( 'mankai_stripe_booking_completed_' . $token, $post_id, mankai_portal_stripe_checkout_ttl() );
	}
	return array(
		'ok'      => true,
		'post_id' => $post_id,
		'data'    => $decoded['data'] ?? array(),
	);
}

/**
 * Create the CRM booking after PayPal has already captured (webhook or retry).
 *
 * @param string $order_id PayPal order id.
 * @return array<string,mixed>|WP_Error
 */
function mankai_bf_complete_paid_paypal_booking( $order_id ) {
	$order_id = sanitize_text_field( (string) $order_id );
	if ( '' === $order_id ) {
		return new WP_Error( 'cp_bf_pp_order', 'Missing PayPal order' );
	}
	$ctx = mankai_pi_paypal_order_ctx_get( $order_id );
	if ( ! is_array( $ctx ) ) {
		return new WP_Error( 'retry', 'PayPal booking context missing' );
	}
	$token = sanitize_text_field( (string) ( $ctx['token'] ?? '' ) );
	if ( $token && mankai_pi_stripe_booking_completed_id( $token ) ) {
		return array(
			'ok'        => true,
			'duplicate' => true,
			'post_id'   => mankai_pi_stripe_booking_completed_id( $token ),
		);
	}
	if ( mankai_bf_paypal_booking_refunded( $token ) ) {
		return new WP_Error( 'skipped', 'Booking could not be completed; the payment was refunded' );
	}
	$post_data = ( isset( $ctx['post_data'] ) && is_array( $ctx['post_data'] ) ) ? $ctx['post_data'] : array();
	if ( empty( $post_data ) && $token ) {
		$row = mankai_pi_stripe_booking_row( $token );
		if ( is_array( $row ) && isset( $row['post_data'] ) && is_array( $row['post_data'] ) ) {
			$post_data = $row['post_data'];
		}
	}
	if ( empty( $post_data ) ) {
		return new WP_Error( 'skipped', 'No booking payload for this PayPal order' );
	}

	if ( $token ) {
		mankai_pi_stripe_pending_put(
			'booking',
			$token,
			array(
				'status'          => 'paid',
				'payment_status'  => 'completed',
				'post_data'       => $post_data,
				'paypal_order_id' => $order_id,
			)
		);
	}

	$run = mankai_bf_run_internal_submit(
		$post_data,
		array(
			'payment_txn'    => $order_id,
			'payment_status' => 'pending_capture',
		),
		(int) ( $ctx['user_id'] ?? 0 ),
		array( 'mankai_bf_internal_stripe_complete', 'mankai_bf_internal_paypal_complete' )
	);
	if ( '' !== $run['threw'] ) {
		return new WP_Error( 'retry', $run['threw'] );
	}

	$decoded = mankai_bf_decode_internal_reply( $run['json'] );
	if ( ! is_array( $decoded ) ) {
		return new WP_Error( 'retry', 'Booking submit returned no result' );
	}
	if ( empty( $decoded['success'] ) ) {
		return mankai_bf_paypal_booking_refused( $order_id, $token, $ctx, $decoded );
	}
	$post_id = isset( $decoded['data']['post_id'] ) ? absint( $decoded['data']['post_id'] ) : 0;
	if ( $post_id > 0 && $token ) {
		mankai_pi_stripe_done_set( 'booking', $token, $post_id );
	}
	return array(
		'ok'      => true,
		'post_id' => $post_id,
		'data'    => $decoded['data'] ?? array(),
	);
}

/**
 * AJAX: submit the public booking or inquiry form.
 *
 * Also replayed in-process for checkouts already paid on Stripe or PayPal (mankai_bf_run_internal_submit()).
 * Every step refuses the submission with a JSON reply when it must. The order is the money-safety order:
 * duplicates and the booking lock, then discounts, gift card, contract and slot holds, then the gateway, then
 * the account, then the commit (booking-submit-session.php or booking-submit-lead.php).
 */
function mankai_bf_ajax_submit_form() {
	mankai_bf_submit_guard_request();

	list( 'mode' => $mode, 'form_id_str' => $form_id_str, 'session_type_key' => $session_type_key, 'form_post_id' => $form_post_id ) = mankai_bf_submit_request_fields();
	$form   = mankai_bf_submit_load_form( $session_type_key, $form_post_id );
	$values = mankai_bf_submit_answers( $form );
	list( 'settings' => $settings, 'appt_included' => $appt_included ) = mankai_bf_submit_form_settings( $form, $mode );
	list( 'settings' => $settings, 'addon_validation' => $addon_validation, 'booking_payment_mode' => $booking_payment_mode, 'bf_submit_st_row' => $bf_submit_st_row ) = mankai_bf_submit_session_type_pricing( $settings, $mode, $session_type_key );
	list( 'settings' => $settings, 'payment_required' => $payment_required, 'payment_txn' => $payment_txn, 'payment_status' => $payment_status, 'is_free_submit' => $is_free_submit, 'is_stripe_txn' => $is_stripe_txn ) = mankai_bf_submit_payment_request( $settings );
	list( 'user_id' => $user_id, 'bf_pending_user' => $bf_pending_user ) = mankai_bf_submit_identity();
	list( 'user_email' => $user_email, 'idempotency_scope' => $idempotency_scope, 'idemp_key' => $idemp_key, 'target_cpt' => $target_cpt, 'bf_booking_fp' => $bf_booking_fp, 'bf_dup_slot' => $bf_dup_slot ) = mankai_bf_submit_replay_keys( $mode, $session_type_key, $form_id_str, $user_id, $bf_pending_user );
	mankai_bf_submit_claim_booking( $user_email, $idempotency_scope, $target_cpt, $mode, $bf_booking_fp, $bf_dup_slot, $payment_txn, $idemp_key );
	list( 'coupon_pct' => $coupon_pct, 'coupon_applies' => $coupon_applies, 'coupon_data' => $coupon_data, 'coupon_user_id' => $coupon_user_id ) = mankai_bf_submit_coupon( $user_id );
	list( 'original_payment' => $original_payment, 'effective_payment' => $effective_payment, 'bf_coupon_discount' => $bf_coupon_discount, 'bf_coupon_session_discount' => $bf_coupon_session_discount, 'coupon_data' => $coupon_data, 'coupon_pct' => $coupon_pct, 'effective_payment_pre_gc' => $effective_payment_pre_gc ) = mankai_bf_submit_discount( $settings, $coupon_data, $coupon_pct, $coupon_applies );
	list( 'bf_pp_ctx' => $bf_pp_ctx, 'bf_checkout_token' => $bf_checkout_token, 'bf_hold_owner' => $bf_hold_owner )      = mankai_bf_submit_checkout_binding( $payment_required, $payment_txn, $is_free_submit, $is_stripe_txn );
	list( 'gc_id' => $gc_id, 'gc_card' => $gc_card, 'effective_payment' => $effective_payment, 'settings' => $settings ) = mankai_bf_submit_gift_card( $user_id, $bf_checkout_token, $effective_payment, $settings );
	$bf_gc_token = mankai_bf_submit_require_coverage_and_hold_card( $payment_required, $is_free_submit, $effective_payment, $gc_card, $effective_payment_pre_gc, $bf_checkout_token, $user_id );
	list( 'contract_signed' => $contract_signed, 'signature' => $signature, 'contract' => $contract_shown ) = mankai_bf_submit_contract( $settings, $bf_submit_st_row, $addon_validation );
	list( 'bf_st_data' => $bf_st_data, 'bf_book_date' => $bf_book_date, 'bf_book_time' => $bf_book_time, 'bf_slot_lock_active' => $bf_slot_lock_active, 'bf_appt_date' => $bf_appt_date, 'bf_appt_time' => $bf_appt_time, 'bf_appt_lock_active' => $bf_appt_lock_active ) = mankai_bf_submit_hold_slots( $mode, $session_type_key, $settings, $appt_included, $bf_hold_owner );
	mankai_bf_submit_reserve_coupon( $coupon_data );
	$bf_expected_currency = mankai_bf_submit_expected_currency( $settings, $is_stripe_txn );

	if ( $payment_required && $payment_txn && ! $is_free_submit && ! $is_stripe_txn ) {
		list( $payment_txn, $payment_status ) = mankai_bf_submit_capture_paypal( $bf_pp_ctx, $mode, $bf_book_date, $bf_book_time, $bf_appt_date, $bf_appt_time, $bf_checkout_token, $payment_txn, $bf_expected_currency, $effective_payment );
	} elseif ( $payment_required && $is_stripe_txn ) {
		list( $payment_txn, $payment_status ) = mankai_bf_submit_verify_stripe( $bf_checkout_token, $bf_expected_currency, $effective_payment, $gc_id, 'photographer' === $mode ? array( $bf_book_date, $bf_book_time ) : array( $bf_appt_date, $bf_appt_time ) );
	} elseif ( $is_free_submit ) {
		$payment_status = 'completed';
	}

	list( 'bf_notify_new_user' => $bf_notify_new_user, 'user_id' => $user_id, 'coupon_user_id' => $coupon_user_id, 'user_email' => $user_email ) = mankai_bf_submit_resolve_account( $user_id, $bf_pending_user, $coupon_user_id, $user_email );

	// ─── PHOTOGRAPHER: Create session ───
	if ( 'photographer' === $mode ) {
		// Slot validation, the short lock, and the checkout hold check all ran
		// BEFORE capture (invariant I2). Locals below keep the legacy names.
		$st_data          = $bf_st_data;
		$book_date        = $bf_book_date;
		$book_time        = $bf_book_time;
		$slot_lock_active = $bf_slot_lock_active;

		list( $session_title, $session_id ) = mankai_bf_submit_insert_session( $st_data, $session_type_key, $user_id );
		mankai_bf_submit_session_mark_booking( $session_id, $bf_booking_fp, $bf_checkout_token );
		mankai_bf_submit_session_register_record_replay( $session_id, $session_title, $payment_required, $payment_txn, $is_free_submit, $effective_payment, $is_stripe_txn, $bf_expected_currency, $settings, $user_id );
		// The coupon use is legitimately consumed once the entity exists.
		mankai_bf_compensation_clear( 'coupon' );

		$bf_coupon_session_discount = mankai_bf_submit_session_package_meta( $session_id, $user_id, $session_type_key, $settings, $st_data, $addon_validation, $coupon_data, $coupon_pct, $coupon_applies, $bf_coupon_session_discount, $booking_payment_mode );
		mankai_bf_submit_session_schedule( $session_id, $book_date, $book_time, $slot_lock_active, $bf_hold_owner, $values, $form_id_str, $idemp_key, $form );
		mankai_bf_submit_session_contract( $session_id, $contract_signed, $signature, $bf_st_data, $settings, $contract_shown );
		mankai_bf_submit_session_gift_card( $session_id, $user_id, $settings, $gc_card, $effective_payment_pre_gc, $bf_gc_token, $booking_payment_mode );
		mankai_bf_submit_session_payment_record( $session_id, $user_id, $settings, $payment_required, $payment_txn, $effective_payment );
		mankai_bf_submit_session_coupon( $session_id, $user_id, $settings, $coupon_data, $coupon_pct, $coupon_applies, $original_payment, $bf_coupon_discount, $bf_coupon_session_discount );
		mankai_bf_submit_session_finish( $session_id, $user_id, $values, $settings, $session_title, $bf_checkout_token, $bf_notify_new_user );
	}

	// ─── DEVELOPER: Create lead ───
	// Appointment slot validation + locks ran BEFORE capture (invariant I2).
	$appt_slot_lock_active = $bf_appt_lock_active;
	$appt_date_str         = $bf_appt_date;
	$appt_time_str         = $bf_appt_time;

	$lead_id = mankai_bf_submit_insert_lead( $user_id, $user_email, $form_post_id, $values, $contract_signed, $idemp_key, $signature );
	mankai_bf_submit_lead_attach( $lead_id, $bf_checkout_token, $form, $values );
	mankai_bf_submit_lead_register_record_replay( $lead_id, $payment_required, $payment_txn, $is_free_submit, $effective_payment, $is_stripe_txn, $bf_expected_currency, $settings, $user_id );
	mankai_bf_compensation_clear( 'coupon' );
	mankai_bf_submit_lead_appointment( $lead_id, $settings, $appt_included, $appt_date_str, $appt_time_str, $appt_slot_lock_active, $bf_hold_owner );
	mankai_bf_submit_lead_gift_card( $lead_id, $user_id, $settings, $gc_card, $effective_payment_pre_gc, $bf_gc_token );
	mankai_bf_submit_lead_payment_record( $lead_id, $user_id, $settings, $payment_required, $payment_txn, $effective_payment );
	mankai_bf_submit_lead_coupon( $lead_id, $user_id, $settings, $coupon_data, $coupon_pct, $coupon_applies, $bf_coupon_discount );
	mankai_bf_submit_lead_notify( $lead_id, $user_id, $user_email, $values );
	mankai_bf_submit_lead_finish( $lead_id, $user_id, $settings, $bf_checkout_token, $bf_notify_new_user );
}


// ─────────────────────────────────────────────────────────────
// HELPERS
// ─────────────────────────────────────────────────────────────

/**
 * When retainer payment post creation fails: flag the session payment pending and email the studio (filterable). The
 * client, who has paid, gets no status email for it (the payment_pending flag). Does not set retainer_paid.
 *
 * @param int    $session_id Session post ID.
 * @param int    $user_id    Client user ID.
 * @param string $payment_txn Gateway transaction reference.
 * @param float  $amount     Expected amount.
 */
function mankai_bf_handle_session_payment_record_failure( int $session_id, int $user_id, string $payment_txn, float $amount ) {
	if ( ! $session_id ) {
		return;
	}
	update_post_meta( $session_id, 'mankai_payment_pending', 1 );
	update_post_meta( $session_id, 'mankai_payment_pending_at', current_time( 'mysql' ) );
	$prev_status = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	update_post_meta( $session_id, 'mankai_session_status', 'payment_pending' );
	if ( 'payment_pending' !== $prev_status ) {
		do_action( 'mankai_portal_session_status_changed', $session_id, 'payment_pending' );
	}
	if ( apply_filters( 'mankai_bf_notify_admin_on_payment_record_failure', true, $session_id, 'session', $user_id, $payment_txn, $amount ) ) {
		mankai_bf_mail_admin_payment_record_failure( $session_id, $user_id, $payment_txn, $amount, 'session' );
	}
}

/**
 * Lead intake: payment post failed - meta only (no session_status).
 *
 * @param int    $lead_id     Lead post ID.
 * @param int    $user_id     Client user ID.
 * @param string $payment_txn Gateway transaction reference.
 * @param float  $amount      Expected amount.
 * @return void
 */
function mankai_bf_handle_lead_payment_record_failure( int $lead_id, int $user_id, string $payment_txn, float $amount ) {
	if ( ! $lead_id ) {
		return;
	}
	update_post_meta( $lead_id, 'mankai_payment_pending', 1 );
	update_post_meta( $lead_id, 'mankai_payment_pending_at', current_time( 'mysql' ) );
	if ( apply_filters( 'mankai_bf_notify_admin_on_payment_record_failure', true, $lead_id, 'lead', $user_id, $payment_txn, $amount ) ) {
		mankai_bf_mail_admin_payment_record_failure( $lead_id, $user_id, $payment_txn, $amount, 'lead' );
	}
}

/**
 * Plain-text admin notice when a gateway payment could not be saved as a payment post.
 *
 * @param int    $post_id Post ID (session or lead).
 * @param int    $user_id Client user.
 * @param string $payment_txn Transaction id.
 * @param float  $amount Amount.
 * @param string $kind session|lead.
 */
function mankai_bf_mail_admin_payment_record_failure( int $post_id, int $user_id, string $payment_txn, float $amount, string $kind ) {
	$studio = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : sanitize_email( (string) get_option( 'admin_email' ) );
	if ( ! is_email( $studio ) ) {
		return;
	}
	$pt = get_post_type( $post_id );
	// The record in the CRM, not WordPress's classic edit screen.
	$args = 'lead' === $kind ? array( 'cp_view_lead' => $post_id ) : array( 'cp_session_id' => $post_id );
	$edit = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'lead' === $kind ? 'users' : 'sessions', $args ) : admin_url( 'post.php?post=' . $post_id . '&action=edit' );
	/* translators: 1: site name */
	$subject = sprintf( __( '[%1$s] Booking payment could not be recorded', 'mankai-crm' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$body    = sprintf(
		"%s\n\n%s: %s\n%s: %d\n%s: %s\n%s: %d\n%s: %s\n%s: %s\n\n%s\n%s\n",
		__( 'A client completed checkout but creating the payment record failed. Verify the gateway and create the payment manually if needed.', 'mankai-crm' ),
		__( 'Record type', 'mankai-crm' ),
		$kind,
		__( 'Post ID', 'mankai-crm' ),
		$post_id,
		__( 'Post type', 'mankai-crm' ),
		$pt ? $pt : '-',
		__( 'Client user ID', 'mankai-crm' ),
		$user_id,
		__( 'Amount', 'mankai-crm' ),
		number_format( (float) $amount, 2 ),
		__( 'Transaction reference', 'mankai-crm' ),
		$payment_txn,
		__( 'Edit in admin', 'mankai-crm' ),
		$edit
	);
	wp_mail( $studio, $subject, $body );
}

/**
 * Tell the studio a gift card was not debited for a committed booking.
 *
 * @param int                 $post_id Session / lead id.
 * @param array<string,mixed> $card    Gift card row.
 * @param float               $amount  Amount that should have been deducted.
 * @param string              $reason  Why the deduction failed.
 */
function mankai_bf_mail_admin_gift_card_failure( $post_id, $card, $amount, $reason ) {
	$studio = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : sanitize_email( (string) get_option( 'admin_email' ) );
	if ( ! is_email( $studio ) ) {
		return;
	}
	$code   = is_array( $card ) ? (string) ( $card['code'] ?? '' ) : '';
	$masked = '' !== $code ? mankai_gc_mask_code( $code ) : '-';
	/* translators: %s: site name. */
	$subject = sprintf( __( '[%s] A gift card was not charged for a booking', 'mankai-crm' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$body    = implode(
		"\n",
		array(
			__( 'A booking was completed with a gift card, but the card balance could not be reduced. The client was charged the reduced amount, so please deduct it from the gift card manually.', 'mankai-crm' ),
			'',
			/* translators: %s: booking title and id. */
			sprintf( __( 'Booking: %s', 'mankai-crm' ), get_the_title( (int) $post_id ) . ' (#' . (int) $post_id . ')' ),
			/* translators: %s: masked gift card code. */
			sprintf( __( 'Gift card: %s', 'mankai-crm' ), $masked ),
			/* translators: %s: amount. */
			sprintf( __( 'Amount to deduct: %s', 'mankai-crm' ), number_format( (float) $amount, 2 ) ),
			/* translators: %s: reason. */
			sprintf( __( 'Reason: %s', 'mankai-crm' ), sanitize_text_field( (string) $reason ) ),
		)
	);
	wp_mail( $studio, $subject, $body );
}

/**
 * Creates a completed payment post and marks the session or project paid.
 *
 * @param int    $user_id               Client user ID.
 * @param int    $session_or_project_id Session or project post ID.
 * @param array  $settings              Form settings, including payment amount and currency.
 * @param string $txn_id                Gateway transaction ID.
 * @param string $label                 Payment label used in the title and note.
 * @param string $context               session for a booked session, otherwise a planning fee.
 * @param string $booking_kind          retainer or pay_in_full. Default retainer.
 * @return int                          Payment post ID, or 0 when the post could not be created.
 */
function mankai_bf_record_payment( int $user_id, int $session_or_project_id, array $settings, string $txn_id, string $label, string $context, string $booking_kind = 'retainer' ) {
	$currency = $settings['payment_currency'] ?? mankai_portal_get_default_currency();
	// Rounded to $currency's minor unit, since $amount is persisted as this payment
	// record's amount in that currency.
	$amount = mankai_portal_round_money_for_currency( (float) ( $settings['payment_amount'] ?? 0 ), (string) $currency );

	$title = ucfirst( $label ) . ' - ' . ( get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : 'User #' . $user_id );

	$pay_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_title'  => $title,
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $pay_id ) ) {
		return 0;
	}

	$gw        = mankai_portal_get_active_gateway();
	$is_stripe = ( 'stripe' === $gw ) || ( 0 === strpos( $txn_id, 'pi_' ) ) || ( 0 === strpos( $txn_id, 'cs_' ) );
	$method    = $is_stripe ? 'stripe' : 'paypal';

	update_post_meta( $pay_id, 'mankai_client_user_id', $user_id );
	update_post_meta( $pay_id, 'mankai_amount', $amount );
	update_post_meta( $pay_id, 'mankai_payment_amount', $amount );
	update_post_meta( $pay_id, 'mankai_currency', $currency );
	update_post_meta( $pay_id, 'mankai_paid_at', current_time( 'mysql' ) );
	update_post_meta( $pay_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $pay_id, 'mankai_payment_method', $method );
	update_post_meta( $pay_id, 'mankai_gateway_provider', $method );
	update_post_meta( $pay_id, 'mankai_gateway_transaction_id', $txn_id );
	update_post_meta( $pay_id, 'mankai_payment_note', $label );
	update_post_meta( $pay_id, 'mankai_session_id', $session_or_project_id );
	update_post_meta( $pay_id, 'mankai_project_id', $session_or_project_id );

	if ( 'session' === $context && $session_or_project_id ) {
		delete_post_meta( $session_or_project_id, 'mankai_payment_pending' );
		delete_post_meta( $session_or_project_id, 'mankai_payment_pending_at' );
		if ( 'pay_in_full' === $booking_kind ) {
			$computed_type = mankai_portal_calc_payment_type( $session_or_project_id, $amount );
			update_post_meta( $pay_id, 'mankai_payment_type', $computed_type );
			update_post_meta( $pay_id, 'mankai_payment_category', 'session_payment' );
			update_post_meta( $pay_id, 'mankai_applies_to_project_balance', 1 );
			update_post_meta( $session_or_project_id, 'mankai_booking_paid_in_full', 1 );
			update_post_meta( $session_or_project_id, 'mankai_booking_paid_in_full_at', current_time( 'mysql' ) );
			update_post_meta( $session_or_project_id, 'mankai_booking_payment_txn_id', $txn_id );
			update_post_meta( $session_or_project_id, 'mankai_booking_payment_id', $pay_id );
			update_post_meta( $session_or_project_id, 'mankai_retainer_paid', 1 );
			update_post_meta( $session_or_project_id, 'mankai_retainer_paid_at', current_time( 'mysql' ) );
			update_post_meta( $session_or_project_id, 'mankai_retainer_txn_id', $txn_id );
		} else {
			// The charge is the retainer, not a payoff. payment_mode is often
			// empty on a new session, and calc_payment_type() then returns
			// pay_in_full — which made a $36 deposit read as "Pay in Full".
			update_post_meta( $pay_id, 'mankai_payment_type', 'retainer' );
			update_post_meta( $pay_id, 'mankai_payment_category', 'retainer' );
			// Retainer reduces the same invoice total as balance payments; ledger paid_to_date must include it.
			update_post_meta( $pay_id, 'mankai_applies_to_project_balance', 1 );
			update_post_meta( $session_or_project_id, 'mankai_retainer_paid', 1 );
			update_post_meta( $session_or_project_id, 'mankai_retainer_paid_at', current_time( 'mysql' ) );
			update_post_meta( $session_or_project_id, 'mankai_retainer_txn_id', $txn_id );
			update_post_meta( $session_or_project_id, 'mankai_retainer_payment_id', $pay_id );
		}
		mankai_portal_invalidate_ledger_cache( $session_or_project_id );
		mankai_portal_sync_paid_amount_meta_for_payment( $pay_id );
	} else {
		update_post_meta( $pay_id, 'mankai_payment_type', 'planning_fee' );
		update_post_meta( $pay_id, 'mankai_payment_category', 'planning_fee' );
		update_post_meta( $pay_id, 'mankai_applies_to_project_balance', 0 );
		if ( $session_or_project_id ) {
			update_post_meta( $session_or_project_id, 'mankai_planning_fee_paid', 1 );
			update_post_meta( $session_or_project_id, 'mankai_planning_fee_txn_id', $txn_id );
			update_post_meta( $session_or_project_id, 'mankai_planning_fee_payment_id', $pay_id );
		}
	}

	do_action( 'mankai_portal_payment_recorded', $pay_id, $session_or_project_id, $user_id );

	return $pay_id;
}

/**
 * Tell the client their booking (a session) or inquiry (a lead) went through. A booking, and an
 * inquiry that booked an appointment, get the booking_confirmed email, with the name, the type's
 * name, and the date and start time in the site's own formats (mankai_portal_session_mail_values()). An
 * inquiry without an appointment has nothing booked, so it gets the inquiry auto-reply ("We received
 * your inquiry") instead of "Your booking is confirmed".
 *
 * @param int    $user_id         Client account.
 * @param string $subject_context The booking's title, for a record that has none.
 * @param array  $settings        Form settings (an inquiry form's booking_label is its session type's name).
 * @param int    $post_id         Session or lead post ID.
 * @return void
 */
function mankai_bf_send_confirmation_email( int $user_id, string $subject_context, array $settings, int $post_id = 0 ) {
	$user = get_userdata( $user_id );
	if ( ! $user || ! $user->user_email || ! function_exists( 'mankai_portal_email_events_send_event' ) || ! function_exists( 'mankai_portal_session_mail_values' ) ) {
		return;
	}
	$client = mankai_mail_plain_text( '' !== (string) $user->display_name ? $user->display_name : $user->user_login );
	if ( $post_id && defined( 'MANKAI_PORTAL_LEAD_CPT' ) && MANKAI_PORTAL_LEAD_CPT === get_post_type( $post_id ) && '' === (string) get_post_meta( $post_id, 'mankai_appointment_date', true ) ) {
		mankai_portal_email_events_maybe_send_lead_auto_reply(
			$post_id,
			array(
				'contact_form' => true,
				'email'        => $user->user_email,
				'name'         => $client,
			)
		);
		return;
	}
	$values = mankai_portal_session_mail_values( $post_id );
	if ( '' === $values['session_name'] ) {
		$values['session_name'] = mankai_mail_plain_text( $subject_context );
	}
	if ( '' === $values['session_type'] ) {
		// An inquiry has no session type of its own: its form's is the booking label.
		$values['session_type'] = mankai_mail_plain_text( (string) ( $settings['booking_label'] ?? '' ) );
	}
	// The greeting uses the first name, as the other emails do, and the session its name without the client's own.
	$values['session_name'] = mankai_portal_booking_confirmation_session_name( $values['session_name'], $client );

	mankai_portal_email_events_send_event(
		'booking_confirmed',
		array(
			'_override_recipient' => $user->user_email,
			'client_name'         => mankai_mail_plain_text( '' !== trim( (string) ( $user->first_name ?? '' ) ) ? $user->first_name : $client ),
			'client_email'        => $user->user_email,
			'account_url'         => function_exists( 'mankai_portal_get_dashboard_url' ) ? mankai_portal_get_dashboard_url() : home_url( '/account/' ),
		) + mankai_portal_booking_confirmation_owed( $post_id ) + $values
	);
}


// ─────────────────────────────────────────────────────────────
// CONTACT FORM SHORTCODE & SUBMISSION
// ─────────────────────────────────────────────────────────────


/**
 * Renders the contact form shortcode.
 *
 * @param array $atts Shortcode attributes, including mode.
 * @return string Contact form HTML.
 */
function mankai_fb_render_contact_form_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'mode' => '' ), $atts, 'mankai_crm_contact_form' );

	$mode = sanitize_key( $atts['mode'] );
	if ( ! $mode ) {
		$mode = ( ! function_exists( 'mankai_portal_module_enabled' ) || mankai_portal_module_enabled( 'sessions' ) )
			? 'photographer'
			: 'developer';
	}

	if ( ! function_exists( 'mankai_fb_get_contact_form' ) ) {
		return '<p>' . esc_html__( 'The contact form is not available right now.', 'mankai-crm' ) . '</p>';
	}

	$form = apply_filters( 'mankai_fb_contact_form_schema', mankai_fb_get_contact_form( $mode ), $mode );
	if ( ! $form ) {
		return '<p>' . esc_html__( 'The contact form has not been configured yet.', 'mankai-crm' ) . '</p>';
	}

	$form_post_id = $form['_post_id'] ?? 0;
	$nonce        = wp_create_nonce( 'mankai_contact_submit' );
	$ajax_url     = admin_url( 'admin-ajax.php' );
	$settings     = $form['settings'] ?? array();
	$confirmation = esc_attr( $settings['confirmation_msg'] ?? __( 'Thank you for reaching out! We will get back to you soon.', 'mankai-crm' ) );

	$look          = mankai_fb_contact_form_look( $settings );
	$btn_text      = $look['btn_text'];
	$cf_wrap_style = $look['wrap_style'];

	$fields = mankai_fb_contact_form_flat_fields( $form );
	// Device draft key: per site, form and mode (never tied to identity).
	$cf_draft_scope = substr( md5( home_url( '/' ) ), 0, 8 ) . ':' . absint( $form_post_id ) . ':' . sanitize_key( $mode );

	ob_start();
	?>
	<div class="cp-cf" id="cp-contact-form-wrap" style="<?php echo esc_attr( $cf_wrap_style ); ?>">
		<div class="cp-cf-error" id="cp-cf-error" role="alert"></div>
		<form id="cp-contact-form" novalidate>
			<input type="hidden" name="action" value="mankai_contact_form_submit" />
			<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>" />
			<input type="hidden" name="form_post_id" value="<?php echo esc_attr( $form_post_id ); ?>" />
			<input type="hidden" name="form_mode" value="<?php echo esc_attr( $mode ); ?>" />

			<?php mankai_fb_render_contact_form_field_groups( $fields ); ?>

			<div style="position:absolute;left:-9999px;top:-9999px;height:1px;width:1px;overflow:hidden;" aria-hidden="true">
				<label for="cp-cf-website-field" tabindex="-1"><?php esc_html_e( 'Leave this field empty', 'mankai-crm' ); ?></label>
				<input type="text" id="cp-cf-website-field" name="cp_cf_hp" value="" autocomplete="off" tabindex="-1" />
			</div>

			<button type="submit" class="cp-cf-submit mk-btn" id="cp-cf-submit"><?php echo esc_html( $btn_text ); ?></button>
		</form>
		<div class="cp-cf-success" id="cp-cf-success">
			<h3><?php esc_html_e( 'Message sent!', 'mankai-crm' ); ?></h3>
			<p><?php echo esc_html( $settings['confirmation_msg'] ?? __( 'Thank you! We will get back to you soon.', 'mankai-crm' ) ); ?></p>
		</div>
	</div>
	<?php
	$cf_data = mankai_fb_contact_form_script_data( $cf_draft_scope, $ajax_url, $btn_text );
	// Queued once for the footer: content can render more than once (mankai_portal_queue_script_file()).
	mankai_portal_queue_script_file( 'mankai-contact-form', 'assets/js/contact-form.js', array( 'cpContactForm' => $cf_data ) );
	return ob_get_clean();
}


// ─────────────────────────────────────────────────────────────
// CONTACT FORM AJAX SUBMISSION HANDLER
// ─────────────────────────────────────────────────────────────


/**
 * Handles the public contact form AJAX submission.
 *
 * @return void
 */
function mankai_fb_ajax_contact_form_submit() {
	if ( ! check_ajax_referer( 'mankai_contact_submit', 'nonce', false ) ) {
		// A fresh token lets the open page retry once without losing the message.
		wp_send_json_error(
			array(
				'message' => __( 'Your session expired or the security check failed. Please refresh the page and try again.', 'mankai-crm' ),
				'code'    => 'cp_cf_nonce',
				'nonce'   => wp_create_nonce( 'mankai_contact_submit' ),
			),
			403
		);
	}

	mankai_fb_contact_submit_screen_bots();

	$form_post_id = absint( wp_unslash( $_POST['form_post_id'] ?? 0 ) );
	$form_mode    = sanitize_key( wp_unslash( $_POST['form_mode'] ?? 'developer' ) );

	$form = mankai_fb_contact_submit_load_form( $form_post_id );

	list( $fields, $name, $email, $message ) = mankai_fb_contact_submit_fields( $form );

	$idem_key = mankai_fb_contact_submit_idempotency( $email, $form_mode );

	$trust                          = mankai_fb_contact_submit_account_trust( get_user_by( 'email', $email ) );
	list( $lead_id, $existing_lid ) = mankai_fb_contact_submit_save_lead( $name, $email, $message, $fields, $form_post_id, $idem_key, $trust );
	mankai_fb_contact_submit_merge_lead( $lead_id, $existing_lid, $trust, $name, $message, $fields, $form_post_id );
	$conversation_id = mankai_fb_contact_submit_ingest( $lead_id, $trust, $name, $email, $fields, $message );
	mankai_fb_contact_submit_notify( $lead_id, $form, $form_mode, $name, $email, $message, $fields );

	wp_send_json_success(
		array(
			'message'         => __( 'Message sent.', 'mankai-crm' ),
			// Non-zero tells the page to open the chat widget on this thread.
			'conversation_id' => $conversation_id,
		)
	);
}

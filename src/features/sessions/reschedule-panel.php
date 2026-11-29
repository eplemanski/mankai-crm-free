<?php
/**
 * The Reschedule session panel (session view > Booking details, or Actions): a length, a day, a start time,
 * and, above Confirm, where the session is now and where it will be.
 *
 * Loaded by edit-panels.php, whose handler saves it (mankai_portal_ajax_save_session_panel()). The panel is
 * HTML fetched into the page, so its scripts print inline with it and run each time it opens:
 * session-reschedule-duration.js (the length: common lengths and a custom one) and session-reschedule-panel.js
 * (the day-and-time picker, the From / To summary, Confirm). Styles: assets/css/popups/session-reschedule-panel.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lengths offered as one tap, in minutes with their labels. Any other length is "Custom".
 *
 * @return array<int,string>
 */
function mankai_portal_session_reschedule_duration_presets() {
	return array(
		30  => __( '30 min', 'mankai-crm' ),
		60  => __( '1 hr', 'mankai-crm' ),
		90  => __( '1.5 hr', 'mankai-crm' ),
		120 => __( '2 hr', 'mankai-crm' ),
		180 => __( '3 hr', 'mankai-crm' ),
	);
}

/**
 * One half of the custom length: a number field with a minus and a plus button inside it.
 *
 * @param string $part  hours|mins. Names the field's id and what the buttons step.
 * @param int    $value Current value.
 * @param int    $max   Largest value the field takes.
 * @param string $unit  Short unit shown after the number.
 * @param string $label Spoken name of the field.
 * @return void
 */
function mankai_portal_session_reschedule_stepper( $part, $value, $max, $unit, $label ) {
	$part = 'hours' === $part ? 'hours' : 'mins';
	/* translators: %s: Hours or Minutes. */
	$less = sprintf( __( 'Decrease %s', 'mankai-crm' ), $label );
	/* translators: %s: Hours or Minutes. */
	$more = sprintf( __( 'Increase %s', 'mankai-crm' ), $label );
	$text = 'mins' === $part ? str_pad( (string) $value, 2, '0', STR_PAD_LEFT ) : (string) $value;

	echo '<div class="cp-se-duration__stepper">';
	echo '<button type="button" class="cp-se-duration__step" data-step="' . esc_attr( $part ) . '" data-dir="-1" aria-label="' . esc_attr( $less ) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 12h12"/></svg></button>';
	echo '<input id="cp-se-duration-' . esc_attr( $part ) . '" class="cp-se-duration__num" type="number" min="0" max="' . esc_attr( (string) $max ) . '" step="1" inputmode="numeric" autocomplete="off" value="' . esc_attr( $text ) . '" placeholder="0" aria-label="' . esc_attr( $label ) . '" />';
	echo '<span class="cp-se-duration__unit">' . esc_html( $unit ) . '</span>';
	echo '<button type="button" class="cp-se-duration__step" data-step="' . esc_attr( $part ) . '" data-dir="1" aria-label="' . esc_attr( $more ) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 6v12M6 12h12"/></svg></button>';
	echo '</div>';
}

/**
 * The length: common lengths as pills with the session's own pressed, and "Custom" for the rest, which opens
 * an hours and a minutes field. Posts session_duration in minutes (the hidden field the pills and fields set).
 *
 * @param int $duration_min Current duration in minutes.
 * @return void
 */
function mankai_portal_admin_session_render_duration_field( $duration_min ) {
	$duration_min = max( 0, (int) $duration_min );
	$presets      = mankai_portal_session_reschedule_duration_presets();
	$is_custom    = $duration_min > 0 && ! isset( $presets[ $duration_min ] );
	$hours        = min( 24, (int) floor( $duration_min / 60 ) );
	$mins         = $hours >= 24 ? 0 : $duration_min % 60;

	echo '<div class="cp-se-duration" data-cp-se-duration>';
	echo '<span class="cp-se-section-label" id="cp-se-duration-label">' . esc_html__( 'Duration', 'mankai-crm' ) . '</span>';
	echo '<div class="cp-se-duration__pills" role="group" aria-labelledby="cp-se-duration-label">';
	foreach ( $presets as $minutes => $label ) {
		$on = $minutes === $duration_min;
		echo '<button type="button" class="cp-se-duration__pill' . ( $on ? ' is-selected' : '' ) . '" data-minutes="' . esc_attr( (string) $minutes ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	echo '<button type="button" class="cp-se-duration__pill' . ( $is_custom ? ' is-selected' : '' ) . '" data-custom aria-controls="cp-se-duration-custom" aria-pressed="' . ( $is_custom ? 'true' : 'false' ) . '">' . esc_html__( 'Custom', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '<div class="cp-se-duration__custom" id="cp-se-duration-custom"' . ( $is_custom ? '' : ' hidden' ) . '>';
	mankai_portal_session_reschedule_stepper( 'hours', $hours, 24, __( 'hr', 'mankai-crm' ), _x( 'Hours', 'number of hours in a stepper', 'mankai-crm' ) );
	mankai_portal_session_reschedule_stepper( 'mins', $mins, 59, __( 'min', 'mankai-crm' ), __( 'Minutes', 'mankai-crm' ) );
	echo '</div>';
	echo '<input type="hidden" id="cp-se-duration" name="cp_portal_session_meta[session_duration]" value="' . esc_attr( (string) $duration_min ) . '" />';
	echo '</div>';
}

/**
 * What the client is told when staff confirm this move, in the words the panel shows above Confirm. Mirrors what
 * a staff move sets off (sessions/reschedule.php): the studio's "Booking Rescheduled" email to the client, when
 * that email is on, the client has an address and the address is not a held placeholder's, and the note in the
 * client's Messages (conversations/context.php).
 * Only a changed date or start time tells anyone; a new length alone does not.
 *
 * @param int $session_id Session post ID.
 * @return array{move:string,length:string} The line when the date or time changes, and when only the length does.
 */
function mankai_portal_session_reschedule_client_notes( $session_id ) {
	$session_id = absint( $session_id );
	$user_id    = $session_id ? absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) ) : 0;
	$user       = $user_id ? get_userdata( $user_id ) : false;
	if ( ! $user ) {
		$nobody = __( 'No client is linked to this session, so nobody is told.', 'mankai-crm' );
		return array(
			'move'   => $nobody,
			'length' => $nobody,
		);
	}

	$name = '' !== (string) $user->first_name ? (string) $user->first_name : (string) $user->display_name;
	$cfg  = function_exists( 'mankai_portal_email_events_get_event_config' ) ? mankai_portal_email_events_get_event_config( 'booking_rescheduled' ) : array();
	// A guest's booking waits under a placeholder account until the client confirms it: the email to its address is
	// held, never sent (shared/users.php, the same two rules the send asks), so only Messages tells them.
	$held  = ( function_exists( 'mankai_portal_user_is_unconfirmed_placeholder' ) && mankai_portal_user_is_unconfirmed_placeholder( $user ) )
		|| (bool) apply_filters( 'mankai_portal_email_events_recipient_held', false, (string) $user->user_email, 'booking_rescheduled' );
	$email = '' !== (string) $user->user_email && ! empty( $cfg['enabled'] ) && ! $held;
	$chat  = function_exists( 'mankai_contact_for_wp_user' ) && function_exists( 'mankai_conv_post_message' ) && mankai_contact_for_wp_user( $user_id ) > 0;

	if ( $email && $chat ) {
		/* translators: %s: the client's first name. */
		$move = __( '%s will be told the new time by email and in Messages.', 'mankai-crm' );
	} elseif ( $email ) {
		/* translators: %s: the client's first name. */
		$move = __( '%s will be emailed the new time.', 'mankai-crm' );
	} elseif ( $chat ) {
		/* translators: %s: the client's first name. */
		$move = __( '%s will be told the new time in Messages.', 'mankai-crm' );
	} else {
		/* translators: %s: the client's first name. */
		$move = __( '%s will not be sent a message about this move.', 'mankai-crm' );
	}
	return array(
		'move'   => sprintf( $move, $name ),
		'length' => __( 'Only the length changes, so nobody is told.', 'mankai-crm' ),
	);
}

/**
 * The summary printed above Confirm: where the session is now, where it will be, and (once it changes) what the
 * client is told. session-reschedule-panel.js fills it in and keeps it current.
 *
 * @return string HTML.
 */
function mankai_portal_session_reschedule_summary_html() {
	$html  = '<div class="cp-se-resched-sum" id="cp-se-reschedule-preview">';
	$html .= '<div class="cp-se-resched-sum__move">';
	$html .= '<div class="cp-se-resched-sum__side"><span class="cp-se-resched-sum__label">' . esc_html__( 'From', 'mankai-crm' ) . '</span>';
	$html .= '<span class="cp-se-resched-sum__date" id="cp-se-reschedule-from-date"></span><span class="cp-se-resched-sum__time" id="cp-se-reschedule-from-time"></span></div>';
	$html .= '<svg class="cp-se-resched-sum__arrow" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
	$html .= '<div class="cp-se-resched-sum__side"><span class="cp-se-resched-sum__label">' . esc_html_x( 'To', 'the new date and time of a rescheduled session', 'mankai-crm' ) . '</span>';
	$html .= '<span class="cp-se-resched-sum__date" id="cp-se-reschedule-to-date"></span><span class="cp-se-resched-sum__time" id="cp-se-reschedule-to-time"></span></div>';
	$html .= '</div>';
	$html .= '<p class="cp-se-resched-sum__note" id="cp-se-reschedule-note" role="status" hidden></p>';
	$html .= '</div>';
	return $html;
}

/**
 * Print the Reschedule panel's two script files, the length's and the picker's, the second with its data: the
 * calendar's AJAX URL and nonce, the session's id, the user's locale, the words of the From / To summary and
 * what the client is told. The panel is HTML fetched into the page, so the workspace runs them each time it
 * opens; they print inline, so they run at that moment.
 *
 * @param string $cal_ajax   Quick-schedule AJAX URL.
 * @param string $cal_nonce  Quick-schedule nonce (mankai_cal_nonce).
 * @param int    $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_print_session_reschedule_script( $cal_ajax, $cal_nonce, $session_id ) {
	mankai_portal_print_script_file_inline( 'mankai-session-reschedule-duration', 'assets/js/session-reschedule-duration.js' );
	mankai_portal_print_script_file_inline(
		'mankai-session-reschedule-panel',
		'assets/js/session-reschedule-panel.js',
		array(
			'mankaiSessionReschedule' => array(
				'locale'    => str_replace( '_', '-', (string) ( function_exists( 'get_user_locale' ) ? get_user_locale() : 'en-US' ) ),
				'words'     => array(
					'notScheduled' => __( 'Not scheduled yet', 'mankai-crm' ),
					'pickDay'      => __( 'Pick a day and a time', 'mankai-crm' ),
					'same'         => __( 'No change yet', 'mankai-crm' ),
					'pickTime'     => __( 'Pick a time', 'mankai-crm' ),
					'startTime'    => __( 'Start time', 'mankai-crm' ),
				),
				'notes'     => mankai_portal_session_reschedule_client_notes( $session_id ),
				// The length the session is stored with: the field below may carry a longer one (add-ons waiting for a new time).
				'storedMin' => (int) get_post_meta( $session_id, 'mankai_session_duration', true ),
				'ajaxUrl'   => $cal_ajax,
				'nonce'     => $cal_nonce,
				'sessionId' => (string) $session_id,
			),
		)
	);
}

/**
 * Slide-in: length, day, start time, and what will change.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_reschedule_panel( $session_id ) {
	$ctx = mankai_portal_admin_session_panel_edit_context( $session_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}

	$meta     = $ctx['meta'];
	$date_raw = trim( (string) ( $meta['session_date'] ?? '' ) );
	$time_raw = trim( (string) ( $meta['session_time'] ?? '' ) );
	$dur_min  = (int) ( $meta['session_duration'] ?? 0 );

	$cal_ajax = (string) $ctx['ajax_url'];
	if ( function_exists( 'wp_make_link_relative' ) ) {
		$rel = wp_make_link_relative( $cal_ajax );
		if ( is_string( $rel ) && '' !== $rel && isset( $rel[0] ) && '/' === $rel[0] ) {
			$cal_ajax = $rel;
		}
	}
	$cal_nonce = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'mankai_cal_nonce' ) : '';

	mankai_portal_admin_session_panel_form_open(
		$ctx,
		'reschedule',
		'cp-se-panel-reschedule-form',
		'basics',
		__( 'Reschedule session', 'mankai-crm' ),
		''
	);

	// Add-ons that make the session longer than its time allows arrive with the panel (schedule-guard-addons.php): the
	// length below is the longer one, and they are saved with the new time or not at all.
	$with_addons = mankai_portal_session_reschedule_addons( (int) $ctx['session_id'], $ctx['current_type_data'] );
	if ( $with_addons['duration'] > 0 ) {
		$dur_min = (int) $with_addons['duration'];
		do_action( 'mankai_portal_session_reschedule_addons_field', $with_addons );
		echo '<div class="cp-se-reschedule-callout" role="status">';
		echo '<p class="cp-se-reschedule-callout__label">' . esc_html__( 'Add-ons need a longer slot', 'mankai-crm' ) . '</p>';
		echo '<p class="cp-se-reschedule-callout__value">' . esc_html__( 'Extra time is not saved yet. Pick a time that fits the new length, then confirm.', 'mankai-crm' ) . '</p>';
		echo '</div>';
	}

	echo '<input type="hidden" id="cp-se-type" value="' . esc_attr( (string) $ctx['current_type_key'] ) . '" />';
	mankai_portal_session_schedule_form_fields( $date_raw, $time_raw );
	mankai_portal_admin_session_render_duration_field( $dur_min );
	// The wizard's day-and-time picker (quick-session-schedule.css), calendar over times: the panel is narrow.
	echo '<div id="cp-se-schedule-mount" class="cp-cal-quick-schedule-mount cp-se-schedule-mount--flush" data-cp-qs-variant="wizard" data-cp-qs-layout="stacked"></div>';

	mankai_portal_admin_session_panel_form_close(
		$ctx,
		'cp-se-panel-reschedule-form',
		__( 'Confirm reschedule', 'mankai-crm' ),
		mankai_portal_session_reschedule_summary_html()
	);

	mankai_portal_admin_print_session_reschedule_script( $cal_ajax, $cal_nonce, (int) $ctx['session_id'] );
}

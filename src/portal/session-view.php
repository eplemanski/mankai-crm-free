<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Removed (audit A6-48): cp_portal_render_journey_indicator() - no references.

/**
 * Canonical list of session journey steps an admin can waive.
 *
 * @return array<string,string> step key => label.
 */
function mankai_portal_journey_waivable_steps() {
	return array(
		'contract'      => __( 'Contract', 'mankai-crm' ),
		'questionnaire' => __( 'Questionnaire', 'mankai-crm' ),
		'paid'          => __( 'Paid', 'mankai-crm' ),
		'delivered'     => __( 'Delivered', 'mankai-crm' ),
	);
}

/**
 * Render an admin fieldset of waivable journey steps for an entity.
 * Checked = the step is skipped on the client journey.
 *
 * @param int    $entity_id Session ID.
 * @param string $kind      Unused (kept for signature BC; always a session).
 * @return string HTML.
 */
function mankai_portal_render_journey_waive_fieldset( $entity_id, $kind ) {
	unset( $kind );
	$entity_id = absint( $entity_id );
	$steps     = mankai_portal_journey_waivable_steps();
	if ( empty( $steps ) ) {
		return '';
	}
	$waived = mankai_portal_journey_get_waived_keys( $entity_id );
	$open   = ! empty( $waived );

	$lede = __( 'Skip any milestone this session doesn’t need. Skipped steps stay on the client tracker but look intentionally skipped.', 'mankai-crm' );

	$html  = '<details class="cp-journey-waive"' . ( $open ? ' open' : '' ) . '>';
	$html .= '<summary class="cp-journey-waive__summary">';
	$html .= '<span class="cp-journey-waive__summary-text">' . esc_html__( 'Skip journey steps', 'mankai-crm' ) . '</span>';
	$html .= '<span class="cp-journey-waive__chevron" aria-hidden="true"></span>';
	$html .= '</summary>';
	$html .= '<div class="cp-journey-waive__body">';
	$html .= '<p class="cp-journey-waive__lede">' . esc_html( $lede ) . '</p>';
	$html .= '<input type="hidden" name="cp_journey_waive_fields" value="' . esc_attr( implode( ',', array_keys( $steps ) ) ) . '" />';
	$html .= '<div class="cp-journey-waive__opts" role="group" aria-label="' . esc_attr__( 'Journey steps to skip', 'mankai-crm' ) . '">';
	foreach ( $steps as $key => $label ) {
		$checked = in_array( $key, $waived, true ) ? ' checked' : '';
		$html   .= '<label class="cp-journey-waive__opt">';
		$html   .= '<input type="checkbox" name="cp_journey_waive[]" value="' . esc_attr( $key ) . '"' . $checked . ' />';
		$html   .= '<span class="cp-journey-waive__opt-label">' . esc_html( $label ) . '</span>';
		$html   .= '</label>';
	}
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</details>';
	return $html;
}

/**
 * Persist waived journey steps from a submitted admin form.
 * Only keys advertised by the form's hidden cp_journey_waive_fields are touched.
 *
 * @param int $entity_id Session ID.
 * @return bool True if the stored value changed.
 */
function mankai_portal_journey_save_waived_from_post( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! isset( $_POST['cp_journey_waive_fields'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_portal_handle_admin_add_session_update_native() before this runs.
		return false;
	}
	$fields = array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['cp_journey_waive_fields'] ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_portal_handle_admin_add_session_update_native() before this runs.
	if ( empty( $fields ) ) {
		return false;
	}
	$submitted = isset( $_POST['cp_journey_waive'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['cp_journey_waive'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in mankai_portal_handle_admin_add_session_update_native() before this runs.

	$existing = mankai_portal_journey_get_waived_keys( $entity_id );
	// Keep any waived keys not represented in this form; replace the rest from checkboxes.
	$kept = array_values( array_diff( $existing, $fields ) );
	$new  = array_values( array_unique( array_merge( $kept, array_intersect( $fields, $submitted ) ) ) );
	sort( $new );

	$old = $existing;
	sort( $old );
	if ( $new === $old ) {
		return false;
	}

	if ( empty( $new ) ) {
		delete_post_meta( $entity_id, '_mankai_journey_waived' );
	} else {
		update_post_meta( $entity_id, '_mankai_journey_waived', $new );
	}
	return true;
}

/**
 * Step keys an admin has marked waived for this entity.
 *
 * @param int $entity_id Session post ID.
 * @return array<int,string>
 */
function mankai_portal_journey_get_waived_keys( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return array();
	}
	$raw = get_post_meta( $entity_id, '_mankai_journey_waived', true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return array_values( array_filter( array_map( 'sanitize_key', $raw ) ) );
}

/**
 * Finalize a raw journey step list:
 *  - drop steps flagged not applicable to this entity,
 *  - mark admin-waived steps (that aren't already done) as 'waived',
 *  - set the first remaining pending step as 'active'.
 *
 * Each raw step: [ 'key' => string, 'label' => string, 'applicable' => bool, 'done' => bool ].
 *
 * @param int   $entity_id  Session ID.
 * @param array $raw_steps  Raw step definitions.
 * @return array Render-ready steps with 'label' + 'state'.
 */
function mankai_portal_journey_finalize_steps( $entity_id, $raw_steps ) {
	$waived = mankai_portal_journey_get_waived_keys( $entity_id );
	$steps  = array();

	foreach ( (array) $raw_steps as $raw ) {
		if ( ! is_array( $raw ) ) {
			continue;
		}
		$applicable = ! array_key_exists( 'applicable', $raw ) || (bool) $raw['applicable'];
		if ( ! $applicable ) {
			continue;
		}
		$key  = isset( $raw['key'] ) ? sanitize_key( (string) $raw['key'] ) : '';
		$done = ! empty( $raw['done'] );

		if ( $done ) {
			$state = 'done';
		} elseif ( $key && in_array( $key, $waived, true ) ) {
			$state = 'waived';
		} else {
			$state = 'pending';
		}

		$steps[] = array(
			'key'   => $key,
			'label' => (string) ( $raw['label'] ?? '' ),
			'state' => $state,
		);
	}

	foreach ( $steps as $i => $s ) {
		if ( 'pending' === $s['state'] ) {
			$steps[ $i ]['state'] = 'active';
			break;
		}
	}

	return $steps;
}

// ── Session portal helpers ──────────────────────────────────────────────────

if ( ! function_exists( 'mankai_portal_st_duration_label' ) ) {
	/**
	 * A session type's length in plain words ("7 hours 55 minutes"), for the booking pages, the session
	 * types list and editor, add-on hints and the website's service blocks.
	 *
	 * @param int $minutes Length in minutes.
	 * @return string
	 */
	function mankai_portal_st_duration_label( $minutes ) {
		return mankai_portal_duration_words( (int) $minutes );
	}
}

/**
 * Returns published sessions for a client, newest first.
 *
 * Sessions with no date yet (a quote accepted before a day was set) are included: ordering by the date meta would
 * join on it and leave them out. Every caller sorts the rows by date itself.
 *
 * @param int $user_id  Client user ID.
 * @param int $per_page Maximum number of sessions to load.
 * @return array Session posts and the total found, keyed posts and total.
 */
function mankai_portal_get_sessions_for_user( $user_id, $per_page = 50 ) {
	$user_id  = absint( $user_id );
	$per_page = max( 1, absint( $per_page ) );
	if ( ! $user_id ) {
		return array(
			'posts' => array(),
			'total' => 0,
		);
	}

	$args = array(
		'post_type'              => MANKAI_PORTAL_SESSION_CPT,
		'post_status'            => 'publish',
		'posts_per_page'         => $per_page,
		'no_found_rows'          => false,
		'meta_query'             => array(
			array(
				'key'     => 'mankai_client_user_id',
				'value'   => $user_id,
				'compare' => '=',
				'type'    => 'NUMERIC',
			),
		),
		'orderby'                => 'date',
		'order'                  => 'DESC',
		'update_post_meta_cache' => true,
		'update_post_term_cache' => false,
	);

	$q = new WP_Query( $args );
	return array(
		'posts' => $q->posts,
		'total' => (int) $q->found_posts,
	);
}

/**
 * Returns the display label for a session status.
 *
 * @param string $status Session status key.
 * @return string Status label.
 */
function mankai_portal_get_session_status_label( $status ) {
	if ( function_exists( 'mankai_get_session_status_label' ) ) {
		return mankai_get_session_status_label( $status );
	}
	$map = array(
		'payment_pending' => __( 'Payment pending', 'mankai-crm' ),
		'booked'          => __( 'Booked', 'mankai-crm' ),
		'shoot_completed' => __( 'Shoot completed', 'mankai-crm' ),
		'delivered'       => __( 'Delivered', 'mankai-crm' ),
		'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
		'no_show'         => __( 'No-show', 'mankai-crm' ),
	);
	$key = sanitize_key( (string) $status );
	return $map[ $key ] ?? ucfirst( $status );
}

/**
 * Checks whether a user may view a session.
 *
 * The ID must be a Session post: a client's own invoice, payment or other post that carries
 * client_user_id is not a session, so callers such as gift-card apply cannot be pointed at it.
 *
 * @param int $user_id    User ID to check.
 * @param int $session_id Session post ID.
 * @return bool True when the post is a session and the user is an administrator or its client.
 */
function mankai_portal_user_can_access_session( $user_id, $session_id ) {
	$user_id    = absint( $user_id );
	$session_id = absint( $session_id );
	if ( ! $user_id || ! $session_id || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return false;
	}
	if ( user_can( $user_id, 'manage_options' ) ) {
		return true;
	}
	$owner = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	return $owner === $user_id;
}

/**
 * Builds the portal fields for one session.
 *
 * @param int $session_id Session post ID.
 * @return array Session fields, or an empty array when the post is not a session.
 */
function mankai_portal_get_session_snapshot( $session_id ) {
	$session_id = absint( $session_id );
	$post       = get_post( $session_id );
	if ( ! $post || MANKAI_PORTAL_SESSION_CPT !== $post->post_type ) {
		return array();
	}

	$retainer = (float) get_post_meta( $session_id, 'mankai_retainer_amount', true );
	if ( function_exists( 'mankai_portal_apply_retainer_coupon_relief' ) ) {
		$retainer = mankai_portal_apply_retainer_coupon_relief( $session_id, $retainer, false ); // Before tax.
	}
	$currency = sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) ? sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) : mankai_portal_get_default_currency();

	// Billable total + ledger (same as bill-pay / mankai_portal_calc_remaining).
	$total     = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $session_id )
		: (float) get_post_meta( $session_id, 'mankai_total_amount', true );
	$paid      = function_exists( 'mankai_portal_calc_paid_to_date' )
		? (float) mankai_portal_calc_paid_to_date( $session_id )
		: 0.0;
	$remaining = function_exists( 'mankai_portal_calc_remaining' )
		? (float) mankai_portal_calc_remaining( $session_id )
		: max( 0.0, $total - $paid );

	// Retainer-only sum for checklist / action items. Retainer payments apply to the Session ledger (applies_to_project_balance=1).
	$retainer_paid_amount = 0.0;
	$payment_query        = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 200,
			'no_found_rows'          => true,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_project_id',
					'value'   => $session_id,
					'compare' => '=',
					'type'    => 'NUMERIC',
				),
			),
			'update_post_term_cache' => false,
		)
	);
	foreach ( (array) $payment_query->posts as $pmt ) {
		$amt     = mankai_portal_payment_get_net_applied_amount( $pmt->ID );
		$pstatus = sanitize_key( (string) get_post_meta( $pmt->ID, 'mankai_payment_status', true ) );
		$pcat    = sanitize_key( (string) get_post_meta( $pmt->ID, 'mankai_payment_category', true ) );
		if ( 'completed' === $pstatus && 'retainer' === $pcat ) {
			$retainer_paid_amount += $amt;
		}
	}

	$status_raw = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );

	return array(
		'session_id'              => $session_id,
		'title'                   => sanitize_text_field( (string) get_the_title( $session_id ) ),
		'session_type'            => sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_type', true ) ),
		'status'                  => $status_raw ? $status_raw : 'booked',
		'session_date'            => sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_date', true ) ),
		'session_time'            => sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_time', true ) ),
		'duration'                => absint( get_post_meta( $session_id, 'mankai_session_duration', true ) ),
		'location'                => sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_location', true ) ),
		'currency'                => $currency,
		'total'                   => $total,
		'retainer'                => $retainer,
		'paid'                    => $paid,
		'remaining'               => $remaining,
		'retainer_paid_amount'    => $retainer_paid_amount,
		'session_code'            => sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_session_code', true ) ),
		'questionnaire_completed' => function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' )
			? mankai_portal_is_session_questionnaire_done_for_ui( $session_id )
			: (bool) get_post_meta( $session_id, 'mankai_questionnaire_completed', true ),
		'contract_signed'         => function_exists( 'mankai_portal_doc_entity_has_signed_contract' )
			? mankai_portal_doc_entity_has_signed_contract( $session_id )
			: (bool) get_post_meta( $session_id, 'mankai_contract_signed', true ),
		'gallery_id'              => absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) ),
		'view_url'                => mankai_portal_get_view_session_url( $session_id ),
	);
}

// ── Time range helper ───────────────────────────────────────────────────────

/**
 * Real Unix time of noon on the session day (the date part of session_date meta), in the site timezone.
 *
 * @param string $session_date_raw session_date post meta.
 * @return int|false
 */
function mankai_portal_session_date_local_timestamp( $session_date_raw ) {
	$s = trim( (string) $session_date_raw );
	if ( '' === $s ) {
		return false;
	}
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/', $s, $m ) ) {
		try {
			$dt = new DateTimeImmutable( $m[1] . ' 12:00:00', wp_timezone() );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			$t = strtotime( $s );
			return $t ? $t : false;
		}
	}
	$t = strtotime( $s );
	return $t ? $t : false;
}

/**
 * Returns a 12-hour session time, with an end time when a duration is set.
 *
 * @param string      $raw_time          session_time meta (e.g. 09:00).
 * @param int         $duration_min      session duration in minutes.
 * @param string|null $session_date_raw  optional Y-m-d anchor so times are not parsed as "today".
 */
function mankai_portal_format_session_time_range( $raw_time, $duration_min = 0, $session_date_raw = null ) {
	if ( ! $raw_time ) {
		return '';
	}
	$time_part = trim( (string) $raw_time );
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $time_part, $m ) ) {
		return '';
	}
	$h  = (int) $m[1];
	$mi = (int) $m[2];

	$fmt_ampm = function ( $hour, $min ) {
		return mankai_portal_client_date_wall( 'time_fixed', gmmktime( (int) $hour, (int) $min, 0, 1, 1, 2000 ) );
	};

	$start_str    = $fmt_ampm( $h, $mi );
	$duration_min = absint( $duration_min );
	if ( $duration_min > 0 ) {
		$end_total = ( $h * 60 + $mi ) + $duration_min;
		$eh        = intdiv( $end_total, 60 ) % 24;
		$emi       = $end_total % 60;
		return $start_str . ' - ' . $fmt_ampm( $eh, $emi );
	}
	return $start_str;
}

/**
 * Start/end Unix timestamps for calendar export (session date + optional start time + duration).
 *
 * @param string $raw_date     Session date.
 * @param string $raw_time     Session start time.
 * @param int    $duration_min Length in minutes.
 * @return array{start:int,end:int}
 */
function mankai_portal_session_get_calendar_start_end_ts( $raw_date, $raw_time, $duration_min ) {
	$raw_date     = trim( (string) $raw_date );
	$raw_time     = trim( (string) $raw_time );
	$duration_min = max( 0, absint( $duration_min ) );
	$start_ts     = 0;
	if ( '' === $raw_date ) {
		return array(
			'start' => 0,
			'end'   => 0,
		);
	}
	if ( '' !== $raw_time && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_date ) ) {
		$start_ts = (int) strtotime( $raw_date . ' ' . $raw_time );
	}
	if ( $start_ts <= 0 && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_date ) ) {
		try {
			$dt       = new DateTimeImmutable( $raw_date . ' 09:00:00', wp_timezone() );
			$start_ts = $dt->getTimestamp();
		} catch ( Exception $e ) {
			$fallback = mankai_portal_session_date_local_timestamp( $raw_date );
			$start_ts = $fallback ? (int) $fallback : 0;
		}
	}
	if ( $start_ts <= 0 ) {
		$t = strtotime( $raw_date );
		if ( $t ) {
			$start_ts = (int) $t;
		}
	}
	if ( $start_ts <= 0 ) {
		return array(
			'start' => 0,
			'end'   => 0,
		);
	}
	$end_ts = $duration_min > 0
		? $start_ts + ( $duration_min * MINUTE_IN_SECONDS )
		: $start_ts + ( 8 * HOUR_IN_SECONDS );
	return array(
		'start' => $start_ts,
		'end'   => $end_ts,
	);
}

// Removed (audit A6-48): cp_portal_session_last_booked_list_cell_label() - no references.

/**
 * Escape plain text for iCalendar property values.
 *
 * @param string $text Plain text to escape.
 * @return string Escaped iCalendar text.
 */
function mankai_portal_escape_ics_text( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	return str_replace(
		array( '\\', ',', ';', "\n", "\r" ),
		array( '\\\\', '\\,', '\\;', '\\n', '' ),
		$text
	);
}

/**
 * Build a minimal VCALENDAR document for one session (UTC DTSTART/DTEND).
 *
 * The UID names the session only, never its time, and SEQUENCE counts its
 * moves (sessions/reschedule.php): a client who adds the session again after
 * it moved gets the event updated in their calendar instead of a second one.
 *
 * @param int    $session_id  Session post ID.
 * @param string $summary     Event title.
 * @param int    $start_ts    Start (Unix time).
 * @param int    $end_ts      End (Unix time).
 * @param string $description Optional description.
 * @param string $location    Optional location.
 * @return string '' when the times are unusable.
 */
function mankai_portal_build_session_ics_string( $session_id, $summary, $start_ts, $end_ts, $description = '', $location = '' ) {
	$session_id = absint( $session_id );
	$start_ts   = absint( $start_ts );
	$end_ts     = absint( $end_ts );
	if ( $start_ts <= 0 || $end_ts <= $start_ts ) {
		return '';
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$host = $host ? preg_replace( '/^www\./', '', $host ) : 'localhost';
	$uid  = 'cp-session-' . $session_id . '@' . $host;
	$seq  = function_exists( 'mankai_portal_session_schedule_sequence' ) ? mankai_portal_session_schedule_sequence( $session_id ) : 0;

	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Mankai CRM//Client Portal//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'BEGIN:VEVENT',
		'UID:' . $uid,
		'SEQUENCE:' . $seq,
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART:' . gmdate( 'Ymd\THis\Z', $start_ts ),
		'DTEND:' . gmdate( 'Ymd\THis\Z', $end_ts ),
		'SUMMARY:' . mankai_portal_escape_ics_text( $summary ),
	);
	if ( '' !== (string) $description ) {
		$lines[] = 'DESCRIPTION:' . mankai_portal_escape_ics_text( $description );
	}
	if ( '' !== (string) $location ) {
		$lines[] = 'LOCATION:' . mankai_portal_escape_ics_text( $location );
	}
	$lines[] = 'END:VEVENT';
	$lines[] = 'END:VCALENDAR';
	return implode( "\r\n", $lines ) . "\r\n";
}

/**
 * ICS body for a session the current user may view, or empty string.
 *
 * @param int $session_id Session post ID.
 * @return string Calendar file body, or an empty string when the session has no usable date.
 */
function mankai_portal_build_session_ics_for_user_download( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return '';
	}
	$snap = mankai_portal_get_session_snapshot( $session_id );
	if ( empty( $snap['session_date'] ) ) {
		return '';
	}
	$bounds = mankai_portal_session_get_calendar_start_end_ts(
		(string) ( $snap['session_date'] ?? '' ),
		(string) ( $snap['session_time'] ?? '' ),
		(int) ( $snap['duration'] ?? 0 )
	);
	if ( empty( $bounds['start'] ) ) {
		return '';
	}
	$title = ! empty( $snap['title'] ) ? (string) $snap['title'] : __( 'Session', 'mankai-crm' );
	$desc  = sprintf(
		/* translators: %d: session post ID */
		__( 'Session #%d', 'mankai-crm' ),
		$session_id
	);
	$loc = (string) ( $snap['location'] ?? '' );
	return mankai_portal_build_session_ics_string(
		$session_id,
		$title,
		(int) $bounds['start'],
		(int) $bounds['end'],
		$desc,
		$loc
	);
}

add_action( 'admin_post_mankai_portal_session_ics_download', 'mankai_portal_handle_session_ics_download' );
/**
 * Sends one session as an iCalendar download.
 *
 * @return void Prints the calendar file and exits.
 */
function mankai_portal_handle_session_ics_download() {
	if ( ! is_user_logged_in() ) {
		wp_die( esc_html__( 'You must be logged in.', 'mankai-crm' ) );
	}
	$session_id = absint( wp_unslash( $_GET['session_id'] ?? 0 ) );
	$nonce      = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
	if ( ! $session_id || ! wp_verify_nonce( $nonce, 'mankai_session_ics_' . $session_id ) ) {
		wp_die( esc_html__( 'Invalid request.', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_user_can_access_session( get_current_user_id(), $session_id ) ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ) );
	}
	$body = mankai_portal_build_session_ics_for_user_download( $session_id );
	if ( '' === $body ) {
		wp_die( esc_html__( 'Could not build calendar file.', 'mankai-crm' ) );
	}
	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="session-' . $session_id . '.ics"' );
	header( 'Cache-Control: no-store' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an .ics calendar file sent as text/calendar, not HTML: each text field is escaped for iCalendar where the file is built.
	exit;
}

// ── Session VIEW portal shortcode ──────────────────────────────────────────

/**
 * Renders the client portal page for one session.
 *
 * @return string Portal markup, or an empty string when the visitor is logged out.
 */
function mankai_portal_shortcode_session_view() {
	mankai_portal_set_active_route_hint( 'session_view' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$user_id    = get_current_user_id();
	$session_id = mankai_request_get_int( 'session_id' );

	$sessions_url = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'sessions' ) : mankai_portal_get_dashboard_url();

	if ( ! $session_id ) {
		$html  = '<section class="cp-project-payments__history">';
		$html .= '<div class="cp-alert cp-alert--error">' . esc_html__( "We couldn't find that session. It may have been moved or removed.", 'mankai-crm' ) . '</div>';
		$html .= '<div class="cp-actions">' . mankai_portal_render_back_link(
			esc_html__( '← Back', 'mankai-crm' ),
			$sessions_url,
			array(
				'wrap'   => false,
				'return' => true,
			)
		) . '</div>';
		$html .= '</section>';
		return mankai_portal_wrap_portal( $html );
	}

	if ( ! mankai_portal_user_can_access_session( $user_id, $session_id ) ) {
		$html  = '<section class="cp-project-payments__history">';
		$html .= '<div class="cp-alert cp-alert--error">' . esc_html__( "You don't have access to this session. Please contact support if you need help.", 'mankai-crm' ) . '</div>';
		$html .= '<div class="cp-actions">' . mankai_portal_render_back_link(
			esc_html__( '← Back', 'mankai-crm' ),
			$sessions_url,
			array(
				'wrap'   => false,
				'return' => true,
			)
		) . '</div>';
		$html .= '</section>';
		return mankai_portal_wrap_portal( $html );
	}

	$html = function_exists( 'mankai_portal_render_session_view' )
		? mankai_portal_render_session_view( $session_id, $user_id )
		: '';

	if ( '' === $html ) {
		$html  = '<section class="cp-page-section">';
		$html .= '<div class="cp-alert cp-alert--error">' . esc_html__( 'This session could not be loaded.', 'mankai-crm' ) . '</div>';
		$html .= '<div class="cp-actions">' . mankai_portal_render_back_link(
			esc_html__( '← Back', 'mankai-crm' ),
			$sessions_url,
			array(
				'wrap'   => false,
				'return' => true,
			)
		) . '</div>';
		$html .= '</section>';
	}

	if ( function_exists( 'mankai_portal_obligation_dead_anchor_script' ) ) {
		$html .= mankai_portal_obligation_dead_anchor_script();
	}

	return mankai_portal_wrap_portal( $html, 0, 'session_view' );
}

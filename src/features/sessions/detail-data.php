<?php
/**
 * Session detail data (mankai_sessions_get_detail_data(), used by the mobile session screen): the session's links,
 * status, client, schedule, money, gallery, related records, activity, type and cover, each read in the order
 * the detail data has always read them, and the array it returns.
 *
 * Loaded from sessions-page.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The session's stored fields, the list filters it was opened from, and its back, edit and delete links.
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed> meta, sess_list_ctx, back_url, edit_url, delete_url and delete_execute_url.
 */
function mankai_portal_sessions_detail_links( $session_id ) {
	$field_map = mankai_portal_get_session_admin_field_map();
	$meta      = array();
	foreach ( $field_map as $mk => $mt ) {
		$meta[ $mk ] = get_post_meta( $session_id, mankai_portal_meta_key( $mk ), true );
	}

	$sess_list_ctx = mankai_portal_sessions_list_context_query();
	$back_url      = mankai_admin_portal_url( 'sessions', $sess_list_ctx );

	$edit_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_edit_session' => $session_id ) ) )
		: add_query_arg(
			array_merge(
				$sess_list_ctx,
				array(
					'page'            => 'mankai-crm-menu',
					'cp_edit_session' => $session_id,
				)
			),
			admin_url( 'admin.php' )
		);

	$delete_url = mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_delete_session' => $session_id ) ) );

	$delete_execute_url = wp_nonce_url( $delete_url, 'mankai_delete_session_' . $session_id );

	return array(
		'meta'               => $meta,
		'sess_list_ctx'      => $sess_list_ctx,
		'back_url'           => $back_url,
		'edit_url'           => $edit_url,
		'delete_url'         => $delete_url,
		'delete_execute_url' => $delete_execute_url,
	);
}

/**
 * The session's status, client, schedule line and view link, and whether links point into the admin portal.
 *
 * @param int                   $session_id    Session post ID.
 * @param array<string, mixed>  $meta          The session's stored fields.
 * @param array<string, string> $sess_list_ctx The list filters it was opened from.
 * @return array<string, mixed>
 */
function mankai_portal_sessions_detail_summary( $session_id, $meta, $sess_list_ctx ) {
	$current_status = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( (string) $meta['session_status'] )
		: sanitize_key( (string) $meta['session_status'] );
	if ( '' === $current_status ) {
		$current_status = 'booked';
	}
	$status_label = mankai_get_session_status_label( $current_status );

	$client_id   = absint( $meta['client_user_id'] );
	$client      = $client_id ? get_user_by( 'id', $client_id ) : null;
	$client_name = $client ? (string) $client->display_name : ( $client_id ? (string) sprintf( /* translators: %d: user id */ __( 'User #%d', 'mankai-crm' ), $client_id ) : __( 'Unassigned', 'mankai-crm' ) );

	$session_date_raw = (string) $meta['session_date'];
	$session_date_ymd = function_exists( 'mankai_cal_normalize_stored_date_ymd' )
		? mankai_cal_normalize_stored_date_ymd( $session_date_raw )
		: ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $session_date_raw ) ? $session_date_raw : '' );
	$session_date_fmt = $session_date_raw ? mankai_portal_client_date_wall( 'long_weekday', strtotime( $session_date_raw ) ) : '-';
	$session_time_raw = (string) ( $meta['session_time'] ?? '' );
	$duration_min     = absint( $meta['session_duration'] );
	$time_range_fmt   = function_exists( 'mankai_portal_format_session_time_range' ) ? mankai_portal_format_session_time_range( $session_time_raw, $duration_min ) : '';
	$schedule_display = $session_date_fmt;
	if ( $time_range_fmt && '-' !== $schedule_display ) {
		$schedule_display .= ' · ' . $time_range_fmt;
	}

	$view_url = mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_session_id' => $session_id ) ) );

	$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	return array(
		'current_status'   => $current_status,
		'status_label'     => $status_label,
		'client_id'        => $client_id,
		'client'           => $client,
		'client_name'      => $client_name,
		'session_date_ymd' => $session_date_ymd,
		'schedule_display' => $schedule_display,
		'view_url'         => $view_url,
		'use_portal'       => $use_portal,
	);
}

/**
 * The session's money in its display currency (total, paid, remaining), and its invoice, payment and
 * documents links.
 *
 * @param int                   $session_id    Session post ID.
 * @param array<string, string> $sess_list_ctx The list filters it was opened from.
 * @param bool                  $use_portal    Whether links point into the admin portal.
 * @return array<string, mixed>
 */
function mankai_portal_sessions_detail_money( $session_id, $sess_list_ctx, $use_portal ) {
	// Financial
	$currency = function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $session_id ) : 'USD';
	if ( function_exists( 'mankai_portal_admin_effective_display_currency' ) ) {
		$currency = mankai_portal_admin_effective_display_currency( $currency );
	}
	$total         = function_exists( 'mankai_portal_get_billable_total_amount' ) ? mankai_portal_get_billable_total_amount( $session_id ) : 0;
	$paid          = function_exists( 'mankai_portal_calc_paid_to_date' ) ? mankai_portal_calc_paid_to_date( $session_id ) : 0;
	$remaining     = function_exists( 'mankai_portal_calc_remaining' ) ? mankai_portal_calc_remaining( $session_id ) : 0;
	$fmt           = function_exists( 'mankai_portal_format_money_plain' ) ? 'mankai_portal_format_money_plain' : null;
	$total_fmt     = $fmt ? $fmt( $total, $currency ) : number_format( (float) $total, 2 );
	$paid_fmt      = $fmt ? $fmt( $paid, $currency ) : number_format( (float) $paid, 2 );
	$remaining_fmt = $fmt ? $fmt( $remaining, $currency ) : number_format( (float) $remaining, 2 );

	// Audit B2-18: mankai_portal_get_admin_invoice_account_detail_url() returns a URL
	// for any non-zero id, and callers only test for a non-empty string, so the
	// "View invoice" entry rendered even for a session with no invoice account -
	// landing on "Invoice account not found". Gate it on the validator the
	// invoices route itself uses. The URL helper is left alone deliberately: it
	// is also used for post-save redirects and for draft general invoices, which
	// this check would wrongly reject.
	$invoice_url        = '';
	$invoice_account_ok = function_exists( 'mankai_workspace_invoices_validate_record' )
		? (bool) mankai_workspace_invoices_validate_record( $session_id )
		: ( 'publish' === get_post_status( $session_id ) );
	if ( $invoice_account_ok && function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ) {
		$invoice_url = mankai_portal_get_admin_invoice_account_detail_url( $session_id );
	}

	$payment_url = mankai_portal_session_payment_panel_url( $session_id, $sess_list_ctx );

	$doc_url = $use_portal
		? mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_doc_manage' => $session_id ) ) )
		: add_query_arg(
			array_merge(
				$sess_list_ctx,
				array(
					'page'          => 'mankai-crm-menu',
					'cp_doc_manage' => $session_id,
				)
			),
			admin_url( 'admin.php' )
		);

	// The coupon the booking used, when a line for it shows wherever the session's money is laid out.
	$has_coupon = function_exists( 'mankai_portal_session_coupon_line_amount' )
		&& ( mankai_portal_session_coupon_line_amount( $session_id ) > 0 || mankai_portal_session_coupon_is_on_price( $session_id ) );

	return array(
		'currency'      => $currency,
		'total'         => (float) $total,
		'paid'          => (float) $paid,
		'remaining'     => (float) $remaining,
		'total_fmt'     => $total_fmt,
		'paid_fmt'      => $paid_fmt,
		'remaining_fmt' => $remaining_fmt,
		'coupon_label'  => $has_coupon ? (string) mankai_portal_session_coupon_credit_label( $session_id ) : '',
		'invoice_url'   => $invoice_url,
		'payment_url'   => $payment_url,
		'doc_url'       => $doc_url,
	);
}

/**
 * Paid in full, a balance due, or nothing billed yet, from the detail's own figures.
 *
 * A session with nothing left to pay names the coupon its booking used, when it
 * used one; a coupon that covered the whole price leaves nothing owed rather
 * than nothing billed.
 *
 * @param array<string, mixed> $detail Session detail, with total, remaining, the formatted amounts and coupon_label.
 * @return array<string, string> state, label and sub.
 */
function mankai_portal_sessions_detail_payment_state( array $detail ) {
	$total     = (float) ( $detail['total'] ?? 0 );
	$remaining = (float) ( $detail['remaining'] ?? 0 );
	$coupon    = (string) ( $detail['coupon_label'] ?? '' );
	if ( $remaining <= 0 && ( $total > 0 || '' !== $coupon ) ) {
		return array(
			'state' => 'paid',
			'label' => $total > 0 ? __( 'Paid in full', 'mankai-crm' ) : __( 'Nothing owed', 'mankai-crm' ),
			'sub'   => $coupon,
		);
	}
	if ( $remaining > 0 ) {
		return array(
			'state' => 'due',
			'label' => sprintf(
				/* translators: %s: remaining balance */
				_x( 'Balance due %s', 'balance due as an amount', 'mankai-crm' ),
				(string) ( $detail['remaining_fmt'] ?? '' )
			),
			'sub'   => sprintf(
				/* translators: 1: amount paid, 2: total billed */
				__( '%1$s paid of %2$s', 'mankai-crm' ),
				(string) ( $detail['paid_fmt'] ?? '' ),
				(string) ( $detail['total_fmt'] ?? '' )
			),
		);
	}
	return array(
		'state' => 'none',
		'label' => __( 'Nothing billed yet', 'mankai-crm' ),
		'sub'   => '',
	);
}

/**
 * The session's gallery: its status label and its edit link.
 *
 * @param int $session_id Session post ID.
 * @return array<string, string> gallery_url, gallery_status (its label) and gallery_status_raw (its slug).
 */
function mankai_portal_sessions_detail_gallery( $session_id ) {
	// Gallery status
	$gallery_url    = '';
	$gallery_status = '';
	$gstat          = '';
	$gallery_id     = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	if ( $gallery_id ) {
		$gstat          = (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true );
		$gallery_status = ( '' !== $gstat && function_exists( 'mankai_get_gallery_status_label' ) )
			? mankai_get_gallery_status_label( $gstat )
			: $gstat;

		$gal_args = array( 'cp_edit_gallery' => $gallery_id );
		if ( function_exists( 'mankai_admin_portal_merge_continuity_args' ) ) {
			$gal_args = mankai_admin_portal_merge_continuity_args( $gal_args, 'session', $session_id );
		}
		$gallery_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'galleries', $gal_args )
			: add_query_arg(
				array(
					'page'            => 'mankai-crm-menu-galleries',
					'cp_edit_gallery' => $gallery_id,
				),
				admin_url( 'admin.php' )
			);
	}

	return array(
		'gallery_url'        => $gallery_url,
		'gallery_status'     => $gallery_status,
		'gallery_status_raw' => sanitize_key( $gstat ),
	);
}

/**
 * The client's email, their profile link and their phone.
 *
 * @param WP_User|false|null $client     The session's client.
 * @param int                $client_id  The client's user ID (0 for none).
 * @param bool               $use_portal Whether links point into the admin portal.
 * @return array<string, string> client_email, client_profile_url and client_phone.
 */
function mankai_portal_sessions_detail_client_links( $client, $client_id, $use_portal ) {
	// Client email
	$client_email = ( $client && is_email( $client->user_email ) ) ? $client->user_email : '';

	$client_profile_url = '';
	if ( $client_id && $use_portal && ! mankai_portal_user_is_unconfirmed_placeholder( $client_id ) ) {
		$client_profile_url = mankai_admin_portal_url( 'users', array( 'cp_user_id' => $client_id ) );
	}

	// Raw stored text: billing_phone, else the lead's lead_phone. Same falsy check as the client screen.
	$client_phone = $client_id ? mankai_portal_user_phone( $client_id ) : '';
	if ( ! $client_phone ) {
		$email    = ( $client && isset( $client->user_email ) ) ? (string) $client->user_email : '';
		$lead_cpt = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
		$clauses  = array( 'relation' => 'OR' );
		if ( $client_id ) {
			$clauses[] = array(
				'key'   => 'mankai_client_user_id',
				'value' => $client_id,
				'type'  => 'NUMERIC',
			);
		}
		if ( '' !== $email ) {
			$clauses[] = array(
				'key'   => 'mankai_client_email',
				'value' => $email,
			);
		}
		if ( count( $clauses ) > 1 ) {
			$leads = get_posts(
				array(
					'post_type'      => $lead_cpt,
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => 20,
					'no_found_rows'  => true,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'meta_query'     => $clauses, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one client's leads, by user id or email, for the phone on this session.
				)
			);
			foreach ( $leads as $lead ) {
				$lead_id    = is_object( $lead ) ? (int) $lead->ID : (int) $lead;
				$lead_phone = get_post_meta( $lead_id, 'mankai_lead_phone', true );
				if ( $lead_phone ) {
					$client_phone = $lead_phone;
					break;
				}
			}
		}
	}

	return array(
		'client_email'       => $client_email,
		'client_profile_url' => $client_profile_url,
		'client_phone'       => (string) $client_phone,
	);
}

/**
 * Dial string for stored phone text.
 *
 * Keeps the digits before the first extension marker that follows at least four
 * digits, so words before the number ("Text me", "Fax") and separators inside it
 * ("555,0100") are not read as an extension. Adds a leading plus only when the
 * first digit or plus in the stored text is a plus.
 *
 * @param string $raw Stored phone text.
 * @return string Digits, with a leading plus only when the stored text starts that way, or ''.
 */
function mankai_portal_sessions_detail_phone_href( $raw ) {
	$raw = (string) $raw;
	$end = strlen( $raw );
	if ( preg_match_all( '/ext|x|#|;|,/i', $raw, $markers, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $markers[0] as $marker ) {
			if ( strlen( (string) preg_replace( '/\D+/', '', substr( $raw, 0, (int) $marker[1] ) ) ) >= 4 ) {
				$end = (int) $marker[1];
				break;
			}
		}
	}
	$digits = preg_replace( '/\D+/', '', substr( $raw, 0, $end ) );
	if ( ! is_string( $digits ) || '' === $digits ) {
		return '';
	}
	if ( 1 === preg_match( '/[0-9+]/', $raw, $sign ) && '+' === $sign[0] ) {
		return '+' . $digits;
	}
	return $digits;
}

/**
 * What sits around the session: its appointments, its latest conversations, its notes and its open tasks.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $meta       The session's stored fields.
 * @param WP_Post              $post       The session post.
 * @return array<string, mixed> appointments, comm_threads, notes and action_requests.
 */
function mankai_portal_sessions_detail_related( $session_id, $meta, $post ) {
	// Appointments
	$appointments = array();
	$appt_fn      = function_exists( 'mankai_cal_get_appointments_for_session' ) ? 'mankai_cal_get_appointments_for_session' : null;
	if ( $appt_fn ) {
		$raw_appts = $appt_fn( $session_id, 10 );
		if ( is_array( $raw_appts ) ) {
			foreach ( $raw_appts as $appt ) {
				$appt_post = ( $appt instanceof WP_Post ) ? $appt : ( isset( $appt['post'] ) ? $appt['post'] : null );
				if ( ! $appt_post ) {
					continue; }
				$appt_date = get_post_meta( $appt_post->ID, 'mankai_appointment_date', true );
				$appt_time = get_post_meta( $appt_post->ID, 'mankai_appointment_time', true );
				$display   = $appt_date ? mankai_portal_client_date_wall( 'short_year', strtotime( $appt_date ) ) : '';
				if ( $appt_time ) {
					$display .= ' ' . $appt_time; }
				$appointments[] = array(
					'id'      => $appt_post->ID,
					// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
					'title'   => get_the_title( $appt_post ) ?: __( 'Appointment', 'mankai-crm' ),
					'display' => trim( $display ),
				);
			}
		}
	}

	// Comm threads
	$comm_threads = array();
	if ( $session_id > 0 && function_exists( 'mankai_conv_recent_for_context' ) ) {
		foreach ( mankai_conv_recent_for_context( 'session', $session_id, 3 ) as $row ) {
			$last = (string) ( $row['last_ts'] ?? '' );
			$subj = trim( (string) ( $row['subject'] ?? '' ) );
			if ( '' === $subj ) {
				$subj = (string) ( $row['preview'] ?? '' );
			}
			$comm_threads[] = array(
				'id'      => (int) ( $row['id'] ?? 0 ),
				'subject' => $subj,
				'date'    => $last ? mankai_portal_client_date_wall( 'short', (int) mysql2date( 'U', $last ) ) : '',
				'url'     => (string) ( $row['url'] ?? '' ),
			);
		}
	}

	$notes = trim( (string) ( $meta['session_notes'] ?? '' ) );
	if ( '' === $notes ) {
		$notes = trim( (string) $post->post_content );
	}

	// Pending tasks (open custom cards).
	$action_requests = function_exists( 'mankai_portal_session_open_custom_card_teasers' )
		? mankai_portal_session_open_custom_card_teasers( $session_id )
		: array();

	return array(
		'appointments'    => $appointments,
		'comm_threads'    => $comm_threads,
		'notes'           => $notes,
		'action_requests' => $action_requests,
	);
}

/**
 * The session's last eight activity log entries: a trimmed line, when (relative) and who.
 *
 * @param int $session_id Session post ID.
 * @return array<int, array<string, string>>
 */
function mankai_portal_sessions_detail_recent_activity( $session_id ) {
	// Recent activity
	$recent_activity = array();
	if ( function_exists( 'mankai_portal_activity_log_query' ) ) {
		$raw_activity = mankai_portal_activity_log_query(
			array(
				'session_id' => $session_id,
				'limit'      => 8,
			)
		);
		foreach ( (array) $raw_activity as $act ) {
			if ( ! is_array( $act ) ) {
				continue;
			}
			$actor    = '';
			$actor_id = absint( $act['actor_user_id'] ?? 0 );
			if ( $actor_id ) {
				$actor_user = get_userdata( $actor_id );
				$actor      = $actor_user ? (string) $actor_user->display_name : '';
			}
			$title = trim( (string) ( $act['title'] ?? '' ) );
			$desc  = trim( wp_strip_all_tags( (string) ( $act['description'] ?? '' ) ) );
			$line  = '' !== $title ? $title : $desc;
			if ( '' !== $line ) {
				$line = wp_trim_words( $line, 40, '…' );
			}
			$recent_activity[] = array(
				'description' => $line,
				'date'        => function_exists( 'mankai_portal_format_relative_time' )
					? (string) mankai_portal_format_relative_time( $act['created_at'] ?? '' )
					: (string) ( $act['created_at'] ?? '' ),
				'actor'       => $actor,
			);
		}
	}

	return $recent_activity;
}

/**
 * The session's update link, and its add-expense link for staff who manage money.
 *
 * @param int                   $session_id    Session post ID.
 * @param array<string, string> $sess_list_ctx The list filters it was opened from.
 * @param bool                  $use_portal    Whether links point into the admin portal.
 * @return array<string, string> update_url and expense_add_url.
 */
function mankai_portal_sessions_detail_actions( $session_id, $sess_list_ctx, $use_portal ) {
	$update_url = $use_portal
		? mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_session_post_update' => $session_id ) ) )
		: add_query_arg(
			array_merge(
				$sess_list_ctx,
				array(
					'page'                   => 'mankai-crm-menu',
					'cp_session_post_update' => $session_id,
				)
			),
			admin_url( 'admin.php' )
		);

	// Expense URL
	$expense_add_url = '';
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() && function_exists( 'mankai_portal_get_admin_expenses_page_url' ) ) {
		$expense_add_url = mankai_portal_get_admin_expenses_page_url(
			array(
				'cp_ex_edit'    => '0',
				'cp_ex_account' => (string) $session_id,
			)
		);
	}

	return array(
		'update_url'      => $update_url,
		'expense_add_url' => $expense_add_url,
	);
}

/**
 * The session's type (key and label), its location and its cover image.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $meta       The session's stored fields.
 * @return array<string, string> session_type, session_type_label, location and cover_image_url.
 */
function mankai_portal_sessions_detail_type( $session_id, $meta ) {
	$session_type       = (string) ( $meta['session_type'] ?? '' );
	$session_type_label = '';
	if ( $session_type && function_exists( 'mankai_get_session_type_label' ) ) {
		$session_type_label = mankai_get_session_type_label( $session_type );
	}
	$location = trim( (string) ( $meta['session_location'] ?? '' ) );

	$type_row = array();
	if ( $session_type && function_exists( 'mankai_portal_get_session_type_by_key' ) ) {
		$maybe_type = mankai_portal_get_session_type_by_key( $session_type );
		if ( is_array( $maybe_type ) ) {
			$type_row = $maybe_type;
		}
	}
	$cover_id = 0;
	if ( function_exists( 'mankai_portal_svp_cover_attachment_id' ) ) {
		$cover_id = absint( mankai_portal_svp_cover_attachment_id( $session_id, $type_row ) );
	} else {
		$cover_id = function_exists( 'get_post_thumbnail_id' ) ? absint( get_post_thumbnail_id( $session_id ) ) : 0;
		if ( ! $cover_id ) {
			$cover_id = absint( $type_row['featured_image'] ?? 0 );
		}
	}
	$cover_image_url = '';
	if ( $cover_id ) {
		$cover_image_url = (string) wp_get_attachment_image_url( $cover_id, 'large' );
		if ( '' === $cover_image_url ) {
			$cover_image_url = (string) wp_get_attachment_image_url( $cover_id, 'full' );
		}
	}

	return array(
		'session_type'       => $session_type,
		'session_type_label' => $session_type_label,
		'location'           => $location,
		'cover_image_url'    => $cover_image_url,
	);
}

/**
 * The detail data, key for key as the mobile session screen reads it. The type and add-on sheets are built
 * here, after everything else, as they always were.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $data       What the detail helpers read, keyed by their variable names.
 * @return array<string, mixed>
 */
function mankai_portal_sessions_detail_payload( $session_id, $data ) {
	return array(
		'session_id'           => $session_id,
		'title'                => get_the_title( $session_id ),
		'client_name'          => $data['client_name'],
		'client_id'            => $data['client_id'],
		'client_email'         => $data['client_email'],
		'client_phone'         => $data['client_phone'],
		'client_profile_url'   => $data['client_profile_url'],
		'schedule_display'     => $data['schedule_display'],
		'status_raw'           => $data['current_status'],
		'status_label'         => $data['status_label'],
		'session_type_label'   => $data['session_type_label'],
		'session_type_key'     => $data['session_type'],
		'cover_image_url'      => $data['cover_image_url'],
		'session_type_sheet'   => mankai_sessions_mobile_session_type_sheet( $session_id, $data['session_type'], $data['currency'] ),
		'session_addons_sheet' => mankai_sessions_mobile_session_addons_sheet( $session_id, $data['session_type'], $data['currency'] ),
		'location'             => $data['location'],
		'back_url'             => $data['back_url'],
		'edit_url'             => $data['edit_url'],
		'delete_url'           => $data['delete_url'],
		'delete_execute_url'   => $data['delete_execute_url'],
		'view_url'             => $data['view_url'],
		'session_date_ymd'     => $data['session_date_ymd'],
		'list_context_query'   => $data['sess_list_ctx'],
		// Financial
		'total'                => $data['total'],
		'paid'                 => $data['paid'],
		'remaining'            => $data['remaining'],
		'total_fmt'            => $data['total_fmt'],
		'paid_fmt'             => $data['paid_fmt'],
		'remaining_fmt'        => $data['remaining_fmt'],
		'coupon_label'         => $data['coupon_label'] ?? '',
		'invoice_url'          => $data['invoice_url'],
		'payment_url'          => $data['payment_url'],
		// Capabilities
		'doc_url'              => $data['doc_url'],
		'gallery_url'          => $data['gallery_url'],
		'gallery_status'       => $data['gallery_status'],
		'gallery_status_raw'   => $data['gallery_status_raw'] ?? '',
		// Capabilities (added)
		'update_url'           => $data['update_url'],
		'expense_add_url'      => $data['expense_add_url'],
		// Related
		'appointments'         => $data['appointments'],
		'comm_threads'         => $data['comm_threads'],
		'notes'                => $data['notes'],
		'action_requests'      => $data['action_requests'],
		'recent_activity'      => $data['recent_activity'],
	);
}

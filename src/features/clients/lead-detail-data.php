<?php
/**
 * The lead profile's data: what mankai_portal_admin_render_lead_detail() (leads-page.php) reads and works out
 * before it prints: the lead's status, notes and answers, its links, heading and badges, when and how it can
 * be scheduled, the command bar's arguments, the overview's facts and the contact form answer rows.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the lead profile prints from, worked out in the order the page always did it.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $lead    The lead (mankai_fb_get_lead()).
 * @return array<string, mixed> What mankai_portal_admin_lead_detail_record(), _links(), _heading() and _scheduling() return.
 */
function mankai_portal_admin_lead_detail_view( int $lead_id, array $lead ) {
	$view = mankai_portal_admin_lead_detail_record( $lead_id, $lead );
	$view = array_merge( $view, mankai_portal_admin_lead_detail_links( $lead_id, $lead, $view['status'] ) );
	$view = array_merge( $view, mankai_portal_admin_lead_detail_heading( $lead_id, $lead, $view ) );
	$view = array_merge( $view, mankai_portal_admin_lead_detail_scheduling( $lead_id, $view['lead_has_no_account'], $view['lead_email_raw'] ) );

	return $view;
}

/**
 * The lead's status, notes, intake form and answers as the profile reads them, and its status pill class.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $lead    The lead.
 * @return array<string, mixed> status, notes_raw, form_id, answers and status_pill_class.
 */
function mankai_portal_admin_lead_detail_record( int $lead_id, array $lead ) {
	$name      = esc_html( ! empty( $lead['client_name'] ) ? $lead['client_name'] : $lead['post_title'] );
	$email     = esc_html( $lead['client_email'] ?? '' );
	$status    = sanitize_key( $lead['lead_status'] ?? 'new' );
	$notes_raw = isset( $lead['notes'] ) ? (string) $lead['notes'] : '';
	$created   = $lead['created_at'] ? mankai_portal_client_date_wall( 'long', strtotime( $lead['created_at'] ) ) . ' ' . mankai_portal_client_date_wall( 'time', strtotime( $lead['created_at'] ) ) : mankai_portal_client_date( 'long', (int) get_post_timestamp( $lead_id ) );
	$form_id   = absint( $lead['intake_form_id'] ?? 0 );
	$answers   = is_array( $lead['form_answers'] ) ? $lead['form_answers'] : array();

	$status_pill_slugs = array(
		'new'       => 'new',
		'contacted' => 'contacted',
		'qualified' => 'qualified',
		'quoted'    => 'pending',
		'converted' => 'converted',
		'archived'  => 'archived',
	);
	$pill_slug         = $status_pill_slugs[ $status ] ?? 'muted';
	$status_pill_class = 'cp-admin-status cp-admin-status--' . $pill_slug;

	return array(
		'status'            => $status,
		'notes_raw'         => $notes_raw,
		'form_id'           => $form_id,
		'answers'           => $answers,
		'status_pill_class' => $status_pill_class,
	);
}

/**
 * The profile's links: the lead's own screen, its email and the Inbox search for it, a new quote, the convert
 * and delete actions, and the session it was converted to (empty when there is nothing to link to).
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $lead    The lead.
 * @param string               $status  Lead status key.
 * @return array<string, mixed> lead_self_url, lead_email_raw, comm_url, lead_quote_url, conv_url, del_url and proj_detail_url.
 */
function mankai_portal_admin_lead_detail_links( int $lead_id, array $lead, $status ) {
	$lead_self_url = function_exists( 'mankai_comm_get_lead_admin_url' )
		? mankai_comm_get_lead_admin_url( $lead_id )
		: mankai_admin_portal_url( 'leads', array( 'cp_view_lead' => $lead_id ) );

	$lead_email_raw = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	$comm_url       = ( $lead_email_raw && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'communications', array( 'csearch' => $lead_email_raw ) ) : '';

	$lead_quote_url = ( 'converted' !== $status && 'archived' !== $status && function_exists( 'mankai_quote_portal_new_quote_url' ) )
		? mankai_quote_portal_new_quote_url( absint( $lead['client_user_id'] ?? 0 ), $lead_id )
		: '';

	$conv_url = ( 'converted' !== $status )
		? wp_nonce_url( mankai_admin_portal_url( 'leads', array( 'cp_convert_lead' => $lead_id ) ), 'mankai_fb_convert_' . $lead_id )
		: '';

	$del_url = wp_nonce_url( mankai_admin_portal_url( 'leads', array( 'cp_delete_lead' => $lead_id ) ), 'mankai_fb_delete_' . $lead_id );

	$proj            = absint( $lead['converted_to'] ?? 0 );
	$proj_detail_url = mankai_portal_admin_converted_lead_entity_url( $proj );

	return array(
		'lead_self_url'   => $lead_self_url,
		'lead_email_raw'  => $lead_email_raw,
		'comm_url'        => $comm_url,
		'lead_quote_url'  => $lead_quote_url,
		'conv_url'        => $conv_url,
		'del_url'         => $del_url,
		'proj_detail_url' => $proj_detail_url,
	);
}

/**
 * The profile's heading: its title, the status label, the command bar's badges (lead status and appointment
 * status), the linked account and the link to the person's conversation.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $lead    The lead.
 * @param array<string, mixed> $view    status, status_pill_class, lead_email_raw and comm_url.
 * @return array<string, mixed> title_name, lead_status_label, lead_shell_status_badge, lead_uid, lead_has_no_account and inbox_url.
 */
function mankai_portal_admin_lead_detail_heading( int $lead_id, array $lead, array $view ) {
	$status            = $view['status'];
	$status_pill_class = $view['status_pill_class'];
	$lead_email_raw    = $view['lead_email_raw'];
	$comm_url          = $view['comm_url'];

	$title_name = trim( (string) ( ! empty( $lead['client_name'] ) ? $lead['client_name'] : $lead['post_title'] ) );
	if ( '' === $title_name ) {
		$title_name = __( 'Untitled lead', 'mankai-crm' );
	}
	$lead_status_label        = '' !== mankai_fb_lead_status_label( $status ) ? mankai_fb_lead_status_label( $status ) : $status;
	$lead_shell_status_badge  = '<span class="' . esc_attr( $status_pill_class ) . '">' . esc_html( $lead_status_label ) . '</span>';
	$lead_appt_st_raw         = sanitize_key( (string) get_post_meta( $lead_id, 'mankai_appointment_status', true ) );
	$lead_appt_st_raw         = $lead_appt_st_raw ? $lead_appt_st_raw : 'scheduled';
	$lead_appt_st_label       = function_exists( 'mankai_get_appointment_status_label' ) ? mankai_get_appointment_status_label( $lead_appt_st_raw ) : ucwords( str_replace( '_', ' ', $lead_appt_st_raw ) );
	$lead_shell_status_badge .= ' <span class="cp-admin-status cp-admin-status--' . esc_attr( $lead_appt_st_raw ) . '">' . esc_html( $lead_appt_st_label ) . '</span>';
	$lead_uid                 = absint( $lead['client_user_id'] ?? 0 );
	$lead_has_no_account      = ( 0 === $lead_uid );
	$inbox_url                = function_exists( 'mankai_crm_ux_get_inbox_conversation_url' )
		? mankai_crm_ux_get_inbox_conversation_url( $lead_email_raw, $lead_uid )
		: $comm_url;

	return array(
		'title_name'              => $title_name,
		'lead_status_label'       => $lead_status_label,
		'lead_shell_status_badge' => $lead_shell_status_badge,
		'lead_uid'                => $lead_uid,
		'lead_has_no_account'     => $lead_has_no_account,
		'inbox_url'               => $inbox_url,
	);
}

/**
 * When and how the lead can be scheduled: the appointment form's defaults (date, start time and duration),
 * whether it can be scheduled (no account yet and a valid email), and the Create session link that Sessions
 * offers instead of the appointment editor.
 *
 * @param int    $lead_id             Lead post ID.
 * @param bool   $lead_has_no_account Whether the lead has no client account.
 * @param string $lead_email_raw      The lead's email, sanitized.
 * @return array<string, mixed> appt_date_pref, appt_time_pref, appt_dur_pref, cp_lead_is_sessions_mode, cp_lead_can_schedule and cp_lead_create_session_url.
 */
function mankai_portal_admin_lead_detail_scheduling( int $lead_id, $lead_has_no_account, $lead_email_raw ) {
	$appt_date_pref = (string) get_post_meta( $lead_id, 'mankai_appointment_date', true );
	$appt_time_pref = (string) get_post_meta( $lead_id, 'mankai_appointment_time', true );
	$appt_dur_pref  = absint( get_post_meta( $lead_id, 'mankai_appointment_duration', true ) );
	if ( $appt_dur_pref < 1 ) {
		$appt_dur_pref = 60;
	}
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $appt_time_pref ) ) {
		$appt_time_pref = '09:00';
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $appt_date_pref ) ) {
		$appt_date_pref = current_time( 'Y-m-d' );
	}

	// Sessions (photographer) mode surfaces "Create session" instead of the appointment editor.
	$mankai_lead_is_sessions_mode   = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$mankai_lead_can_schedule       = $lead_has_no_account && is_email( $lead_email_raw );
	$mankai_lead_create_session_url = '';
	if ( $mankai_lead_is_sessions_mode ) {
		// No-JS fallback lands on sessions with the quick hub; with JS, data-cp-open-quick-session opens in place.
		$mankai_lead_create_session_url = mankai_admin_portal_url(
			'sessions',
			array(
				'cp_quick_session' => '1',
				'cp_lead_id'       => $lead_id,
			)
		);
	}

	return array(
		'appt_date_pref'             => $appt_date_pref,
		'appt_time_pref'             => $appt_time_pref,
		'appt_dur_pref'              => $appt_dur_pref,
		'cp_lead_is_sessions_mode'   => $mankai_lead_is_sessions_mode,
		'cp_lead_can_schedule'       => $mankai_lead_can_schedule,
		'cp_lead_create_session_url' => $mankai_lead_create_session_url,
	);
}

/**
 * The classic profile's shell command bar arguments (mankai_portal_admin_register_lead_profile_shell_command_bar()).
 *
 * @param int                  $lead_id  Lead post ID.
 * @param string               $back_url The leads list URL.
 * @param array<string, mixed> $view     The profile data (mankai_portal_admin_lead_detail_view()).
 * @return array<string, mixed>
 */
function mankai_portal_admin_lead_detail_command_bar_args( int $lead_id, $back_url, array $view ) {
	$title_name                     = $view['title_name'];
	$lead_shell_status_badge        = $view['lead_shell_status_badge'];
	$inbox_url                      = $view['inbox_url'];
	$mankai_lead_can_schedule       = $view['cp_lead_can_schedule'];
	$mankai_lead_is_sessions_mode   = $view['cp_lead_is_sessions_mode'];
	$mankai_lead_create_session_url = $view['cp_lead_create_session_url'];
	$lead_quote_url                 = $view['lead_quote_url'];
	$status                         = $view['status'];
	$proj_detail_url                = $view['proj_detail_url'];
	$conv_url                       = $view['conv_url'];
	$comm_url                       = $view['comm_url'];
	$del_url                        = $view['del_url'];

	return array(
		'back_url'           => $back_url,
		'lead_id'            => $lead_id,
		'profile_title'      => $title_name,
		'status_badge_html'  => $lead_shell_status_badge,
		'inbox_url'          => $inbox_url,
		'show_appointment'   => ( $mankai_lead_can_schedule && ! $mankai_lead_is_sessions_mode ),
		'create_session_url' => ( $mankai_lead_can_schedule && $mankai_lead_is_sessions_mode ) ? $mankai_lead_create_session_url : '',
		'lead_quote_url'     => $lead_quote_url,
		'status'             => $status,
		'proj_detail_url'    => $proj_detail_url,
		'conv_url'           => $conv_url,
		'comm_url'           => $comm_url,
		'del_url'            => $del_url,
	);
}

/**
 * The overview's facts: where the lead came from, its phone number (from a phone question on its intake form
 * when the lead has none) and when it was submitted.
 *
 * @param int                  $lead_id Lead post ID.
 * @param array<string, mixed> $lead    The lead.
 * @param array<string, mixed> $answers Its form answers (field ID => value).
 * @param int                  $form_id Its intake form's post ID (0 when none).
 * @return array<string, mixed> source_display, lead_phone_raw and lead_submitted_fmt.
 */
function mankai_portal_admin_lead_detail_overview_facts( int $lead_id, array $lead, array $answers, int $form_id ) {
	$source_display = function_exists( 'mankai_get_lead_origin_label' )
		? mankai_get_lead_origin_label( $lead )
		: ( function_exists( 'mankai_get_lead_source_label' )
			? mankai_get_lead_source_label( (string) ( $lead['source'] ?? '' ) )
			: ( $lead['source'] ? (string) $lead['source'] : __( 'Contact form', 'mankai-crm' ) ) );
	// The phone typed on the lead (mankai_fb_get_lead() carries none: it is stored as phone, client_phone or lead_phone meta).
	$lead_phone_raw = function_exists( 'mankai_admin_portal_clients_hub_lead_phone' ) ? mankai_admin_portal_clients_hub_lead_phone( $lead_id ) : '';
	if ( '' === $lead_phone_raw && ! empty( $answers ) && $form_id && function_exists( 'mankai_fb_get_intake_form' ) && function_exists( 'mankai_fb_flatten_form_fields' ) ) {
		$form_data_phone = mankai_fb_get_intake_form( $form_id );
		if ( $form_data_phone ) {
			foreach ( mankai_fb_flatten_form_fields( $form_data_phone ) as $f ) {
				if ( 'phone' !== ( $f['type'] ?? '' ) ) {
					continue;
				}
				$fid = $f['id'] ?? '';
				if ( $fid && isset( $answers[ $fid ] ) && '' !== trim( (string) ( is_array( $answers[ $fid ] ) ? implode( ', ', $answers[ $fid ] ) : $answers[ $fid ] ) ) ) {
					$lead_phone_raw = trim( (string) ( is_array( $answers[ $fid ] ) ? implode( ', ', $answers[ $fid ] ) : $answers[ $fid ] ) );
					break;
				}
			}
		}
	}
	$lead_submitted_fmt = $lead['created_at']
		? mankai_portal_client_date_wall( 'long', strtotime( $lead['created_at'] ) )
		: mankai_portal_client_date( 'long', (int) get_post_timestamp( $lead_id ) );

	return array(
		'source_display'     => $source_display,
		'lead_phone_raw'     => $lead_phone_raw,
		'lead_submitted_fmt' => $lead_submitted_fmt,
	);
}

/**
 * The contact form answers as rows (label and value, plus html where the answer prints as markup): uploaded
 * files as preview tiles, answers to the form's questions formatted by their type, others as plain text. Empty
 * answers are left out.
 *
 * @param array<string, mixed> $answers Form answers (field ID => value).
 * @param int                  $form_id Intake form post ID (0 when none).
 * @return array<int, array<string, string>> The rows, in answer order.
 */
function mankai_portal_admin_lead_detail_answer_rows( array $answers, int $form_id ) {
	$form_data = $form_id ? mankai_fb_get_intake_form( $form_id ) : null;
	$field_map = array();
	if ( $form_data ) {
		foreach ( mankai_fb_flatten_form_fields( $form_data ) as $f ) {
			$field_map[ $f['id'] ] = $f;
		}
	}

	$rows = array();
	foreach ( $answers as $fid => $val ) {
		$label = isset( $field_map[ $fid ] ) ? ( $field_map[ $fid ]['label'] ? $field_map[ $fid ]['label'] : $field_map[ $fid ]['type'] ) : $fid;
		// Uploaded files: previews that open in a popup with a download button.
		if ( isset( $field_map[ $fid ] ) && 'file_upload' === ( $field_map[ $fid ]['type'] ?? '' ) && function_exists( 'mankai_fu_render_file_tiles' ) ) {
			$tiles = mankai_fu_render_file_tiles( $val, 'html' );
			if ( '' !== $tiles ) {
				$rows[] = array(
					'label' => (string) $label,
					'value' => '',
					'html'  => $tiles,
				);
			}
			continue;
		}
		if ( isset( $field_map[ $fid ] ) && function_exists( 'mankai_fb_format_answer_value' ) ) {
			$fmt_html = (string) mankai_fb_format_answer_value( $val, $field_map[ $fid ], 'html' );
			$fmt_text = trim( (string) mankai_fb_format_answer_value( $val, $field_map[ $fid ], 'text' ) );
			if ( '' === $fmt_text ) {
				$fmt_text = trim( wp_strip_all_tags( $fmt_html ) );
			}
			if ( '' === $fmt_text && '' === trim( $fmt_html ) ) {
				continue;
			}
			$row = array(
				'label' => (string) $label,
				'value' => $fmt_text,
			);
			if ( '' !== $fmt_html && false !== strpos( $fmt_html, '<' ) ) {
				$row['html'] = $fmt_html;
			}
			$rows[] = $row;
			continue;
		}
		$display_val = is_array( $val ) ? implode( ', ', array_map( 'strval', $val ) ) : (string) $val;
		if ( '' === trim( $display_val ) ) {
			continue;
		}
		$rows[] = array(
			'label' => (string) $label,
			'value' => $display_val,
		);
	}

	return $rows;
}

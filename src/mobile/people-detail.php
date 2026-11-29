<?php
/**
 * The phone app's client and lead pages: everything src/mobile/partials/clients/detail.php prints, worked out
 * here so the partial only lays it out. A client comes from mankai_clients_get_detail_data() (the Clients
 * feature's users-page.php); a lead from its record (mankai_fb_get_lead(), the forms feature) and, when it has an
 * account, the same client data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address of a person's phone page: a client's by account, a lead's by its record.
 *
 * @param int                  $user_id The person's account (0 for a lead without one).
 * @param int                  $lead_id The lead record (0 for a client).
 * @param array<string, mixed> $args    Extra query arguments, e.g. the list filter to go back to.
 * @return string The address, or '' when there is neither an account nor a lead.
 */
function mankai_mobile_people_url( $user_id, $lead_id = 0, array $args = array() ) {
	$user_id = absint( $user_id );
	$lead_id = absint( $lead_id );
	if ( $user_id > 0 ) {
		$args['cp_user_id'] = $user_id;
	} elseif ( $lead_id > 0 ) {
		$args['cp_view_lead'] = $lead_id;
	} else {
		return '';
	}
	$args['cp_surface'] = 'mobile';
	return function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users', $args ) : '';
}

/**
 * A lead's status as a phone pill: its words, and the slug of the status pill that gives it its colour
 * (the canonical .cpm-status--<slug> map in mobile.css).
 *
 * @param string $status Lead status key (new, contacted, qualified, quoted, converted, archived).
 * @return array{label: string, slug: string}
 */
function mankai_mobile_people_lead_pill( $status ) {
	$status = sanitize_key( (string) $status );
	$pills  = array(
		'new'       => array( __( 'New', 'mankai-crm' ), 'pending' ),
		'contacted' => array( __( 'Contacted', 'mankai-crm' ), 'in_progress' ),
		'qualified' => array( __( 'Qualified', 'mankai-crm' ), 'approved' ),
		'quoted'    => array( __( 'Quoted', 'mankai-crm' ), 'in_review' ),
		'converted' => array( __( 'Converted', 'mankai-crm' ), 'paid' ),
		'archived'  => array( __( 'Archived', 'mankai-crm' ), 'archived' ),
	);
	if ( ! isset( $pills[ $status ] ) ) {
		return array(
			'label' => '' === $status ? __( 'Lead', 'mankai-crm' ) : ucfirst( $status ),
			'slug'  => 'draft',
		);
	}
	return array(
		'label' => $pills[ $status ][0],
		'slug'  => $pills[ $status ][1],
	);
}

/**
 * The Contact group's lines, in the order they are used: the phone (with Call and Text), the email (tap to
 * write) and the conversation (tap to open it). A line appears only when there is something behind it: a
 * phone with digits to dial, an email that is one, a conversation to open.
 *
 * @param string               $email         The person's email ('' when none).
 * @param string               $phone         The person's phone as typed ('' when none).
 * @param string               $phone_display The phone as it reads on the page.
 * @param string               $message_url   Where their conversation is ('' when there is none).
 * @param array<string, mixed> $message       Their last message (mankai_mobile_people_message_row()); empty when none.
 * @return array<int, array<string, mixed>> Each line: key, icon, tone, title, meta, and either href (the line
 *                                          is a link) or actions (the phone's Call and Text: label, href).
 */
function mankai_mobile_people_contact_lines( $email, $phone, $phone_display, $message_url, array $message ) {
	$lines = array();
	if ( ! function_exists( 'mankai_portal_sessions_detail_phone_href' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/sessions/detail-data.php' ); // Where what to dial is worked out (an extension is not dialled); the session page uses it too.
	}
	$tel = function_exists( 'mankai_portal_sessions_detail_phone_href' )
		? mankai_portal_sessions_detail_phone_href( $phone )
		: (string) preg_replace( '/[^\d+]/', '', (string) $phone );
	if ( '' !== $tel ) {
		$lines[] = array(
			'key'     => 'phone',
			'icon'    => 'phone',
			'tone'    => 'green',
			'title'   => '' !== $phone_display ? $phone_display : $phone,
			'meta'    => '',
			'href'    => '',
			'actions' => array(
				array(
					'label' => __( 'Call', 'mankai-crm' ),
					'href'  => 'tel:' . $tel,
				),
				array(
					'label' => __( 'Text', 'mankai-crm' ),
					'href'  => 'sms:' . $tel,
				),
			),
		);
	}
	if ( '' !== $email && is_email( $email ) ) {
		$lines[] = array(
			'key'     => 'email',
			'icon'    => 'mail',
			'tone'    => 'blue',
			'title'   => $email,
			'meta'    => '',
			'href'    => 'mailto:' . $email,
			'actions' => array(),
		);
	}
	if ( '' !== $message_url && $message ) {
		$bits = array( ! empty( $message['from_you'] ) ? __( 'From you', 'mankai-crm' ) : __( 'From them', 'mankai-crm' ) );
		if ( '' !== (string) ( $message['when'] ?? '' ) ) {
			$bits[] = (string) $message['when'];
		}
		$bits[]  = (string) ( $message['snippet'] ?? '' );
		$lines[] = array(
			'key'     => 'message',
			'icon'    => 'message',
			'tone'    => 'violet',
			'title'   => __( 'Message', 'mankai-crm' ),
			'meta'    => implode( ' · ', array_filter( $bits ) ),
			'href'    => $message_url,
			'actions' => array(),
		);
	}
	return $lines;
}

/**
 * What the money group says, from the figures the client page already has (billed, paid and what is left,
 * as mankai_clients_get_detail_data() sums each session's ledger). The words follow the session page's payment row.
 *
 * @param array<string, mixed> $detail The client data: total_owed, total_paid and remaining (and their _fmt twins).
 * @return array{state: string, label: string, sub: string} Empty when nothing was billed or paid.
 */
function mankai_mobile_people_money_row( array $detail ) {
	$owed      = (float) ( $detail['total_owed'] ?? 0 );
	$paid      = (float) ( $detail['total_paid'] ?? 0 );
	$remaining = (float) ( $detail['remaining'] ?? 0 );
	if ( $owed <= 0 && $paid <= 0 && $remaining <= 0 ) {
		return array();
	}
	$money = static function ( $key ) use ( $detail ) {
		return trim( wp_strip_all_tags( (string) ( $detail[ $key ] ?? '' ) ) );
	};
	if ( $remaining > 0 ) {
		return array(
			'state' => 'due',
			/* translators: %s: amount still owed */
			'label' => sprintf( _x( 'Balance due %s', 'balance due as an amount', 'mankai-crm' ), $money( 'remaining_fmt' ) ),
			/* translators: 1: amount paid, 2: total billed */
			'sub'   => sprintf( __( '%1$s paid of %2$s', 'mankai-crm' ), $money( 'total_paid_fmt' ), $money( 'total_owed_fmt' ) ),
		);
	}
	if ( $owed > 0 ) {
		return array(
			'state' => 'paid',
			'label' => __( 'Paid in full', 'mankai-crm' ),
			/* translators: %s: amount paid */
			'sub'   => sprintf( __( '%s paid', 'mankai-crm' ), $money( 'total_paid_fmt' ) ),
		);
	}
	return array(
		'state' => 'paid',
		/* translators: %s: amount paid */
		'label' => sprintf( __( '%s paid', 'mankai-crm' ), $money( 'total_paid_fmt' ) ),
		'sub'   => '',
	);
}

/**
 * Sessions in the order a person wants them: what is coming up first (soonest first), then what is past
 * (latest first), then the ones with no date.
 *
 * @param array<int, array<string, mixed>> $rows  Rows with a 'ymd' (Y-m-d, or '' for no date).
 * @param string                           $today Today as Y-m-d.
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_people_sort_sessions( array $rows, $today ) {
	$upcoming = array();
	$past     = array();
	$undated  = array();
	foreach ( $rows as $row ) {
		$ymd = (string) ( $row['ymd'] ?? '' );
		if ( '' === $ymd ) {
			$undated[] = $row;
		} elseif ( $ymd >= $today ) {
			$upcoming[] = $row;
		} else {
			$past[] = $row;
		}
	}
	usort(
		$upcoming,
		static function ( $a, $b ) {
			return strcmp( (string) $a['ymd'], (string) $b['ymd'] );
		}
	);
	usort(
		$past,
		static function ( $a, $b ) {
			return strcmp( (string) $b['ymd'], (string) $a['ymd'] );
		}
	);
	return array_merge( $upcoming, $past, $undated );
}

/**
 * The client's sessions as the Sessions list shows them (date tile, title, status, time), in the order
 * mankai_mobile_people_sort_sessions() gives.
 *
 * @param array<int, array<string, mixed>> $rows The client data's session rows: id, title and url.
 * @return array<int, array<string, mixed>> id, title, url, ymd, month, day, time, status and status_slug.
 */
function mankai_mobile_people_session_rows( array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$sid = absint( $row['id'] ?? 0 );
		if ( $sid < 1 ) {
			continue;
		}
		$when  = function_exists( 'mankai_mobile_session_when_labels' )
			? mankai_mobile_session_when_labels( $sid )
			: array(
				'time' => '',
				'ymd'  => '',
			);
		$badge = function_exists( 'mankai_mobile_date_badge_parts' )
			? mankai_mobile_date_badge_parts( (string) $when['ymd'] )
			: array(
				'month' => '',
				'day'   => '',
			);
		$slug  = function_exists( 'mankai_portal_session_status_display_slug' )
			? mankai_portal_session_status_display_slug( (string) get_post_meta( $sid, 'mankai_session_status', true ) )
			: sanitize_key( (string) get_post_meta( $sid, 'mankai_session_status', true ) );
		$out[] = array(
			'id'          => $sid,
			'title'       => (string) ( $row['title'] ?? '' ),
			'url'         => (string) ( $row['url'] ?? '' ),
			'ymd'         => (string) $when['ymd'],
			'month'       => (string) $badge['month'],
			'day'         => (string) $badge['day'],
			'time'        => (string) $when['time'],
			'status'      => function_exists( 'mankai_get_session_status_label' ) ? mankai_get_session_status_label( $slug ) : $slug,
			'status_slug' => $slug,
		);
	}
	return mankai_mobile_people_sort_sessions( $out, current_time( 'Y-m-d' ) );
}

/**
 * The last message with this person, for the Messages group: what was said, whether the studio said it,
 * and when.
 *
 * @param string $email   Their email.
 * @param int    $user_id Their account (0 for none).
 * @return array{snippet: string, from_you: bool, when: string} Empty when there is no open conversation.
 */
function mankai_mobile_people_message_row( $email, $user_id ) {
	if ( ! function_exists( 'mankai_crm_ux_get_contact_row_data' ) ) {
		return array();
	}
	$row = mankai_crm_ux_get_contact_row_data( (string) $email, absint( $user_id ) );
	if ( ! is_array( $row ) || '' === trim( (string) ( $row['snippet'] ?? '' ) ) ) {
		return array();
	}
	return array(
		'snippet'  => trim( (string) $row['snippet'] ),
		'from_you' => __( 'You', 'mankai-crm' ) === (string) ( $row['who'] ?? '' ),
		'when'     => (string) ( $row['when'] ?? '' ),
	);
}

/**
 * An answer as the plain text it says: the line breaks the form's formatter wrote as <br> become new lines,
 * other markup goes, and the entities it escaped are text again (the page escapes it when it prints).
 *
 * @param string $html The formatter's text.
 * @return string
 */
function mankai_mobile_people_plain_text( $html ) {
	$text = (string) preg_replace( '#<br\s*/?>\r?\n?#i', "\n", (string) $html );
	return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * A lead's contact form answers as lines to show: the answers that only repeat their name, email or phone
 * (which the page already shows) are left out, and an uploaded file's tile becomes its file names.
 *
 * @param array<int, array<string, string>> $rows Answer rows (label, value, and html for files).
 * @param string[]                          $skip Values the page already shows.
 * @return array<int, array{label: string, value: string}>
 */
function mankai_mobile_people_answer_lines( array $rows, array $skip ) {
	$seen = array();
	foreach ( $skip as $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value ) {
			continue;
		}
		$seen[ $value ] = true;
		$digits         = preg_replace( '/\D+/', '', $value );
		if ( strlen( $digits ) >= 7 ) {
			$seen[ $digits ] = true;
		}
	}
	$lines = array();
	foreach ( $rows as $row ) {
		$value = mankai_mobile_people_plain_text( (string) ( $row['value'] ?? '' ) );
		if ( '' === $value && ! empty( $row['html'] ) && preg_match_all( '/class="mk-file__name">(.*?)<\/span>/s', (string) $row['html'], $names ) ) {
			$value = implode( ', ', array_map( 'wp_specialchars_decode', $names[1] ) );
		}
		$digits = preg_replace( '/\D+/', '', $value );
		if ( '' === $value || isset( $seen[ strtolower( $value ) ] ) || ( strlen( $digits ) >= 7 && isset( $seen[ $digits ] ) ) ) {
			continue;
		}
		$lines[] = array(
			'label' => (string) ( $row['label'] ?? '' ),
			'value' => $value,
		);
	}
	return $lines;
}

/**
 * A phone number the lead gave in answer to a question about it, for a form whose phone question is not of the
 * phone type (the contact form's is a plain text field labelled "Phone Number").
 *
 * @param array<int, array<string, string>> $rows Answer rows (label, value).
 * @return string The number as they typed it, or '' when no answer looks like one.
 */
function mankai_mobile_people_phone_from_answers( array $rows ) {
	foreach ( $rows as $row ) {
		$value  = mankai_mobile_people_plain_text( (string) ( $row['value'] ?? '' ) );
		$digits = preg_replace( '/\D+/', '', $value );
		if ( 1 === preg_match( '/\b(phone|mobile|cell|tel)/i', (string) ( $row['label'] ?? '' ) ) && strlen( $digits ) >= 7 && strlen( $digits ) <= 15 ) {
			return $value;
		}
	}
	return '';
}

/**
 * When a lead asked to be seen: the day and the time, as the calendar words them.
 *
 * @param string $date Y-m-d ('' for none).
 * @param string $time H:i ('' for none).
 * @return string '' when there is no date.
 */
function mankai_mobile_people_requested_label( $date, $time ) {
	$ts = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ? strtotime( $date . ' 12:00:00' ) : false;
	if ( ! $ts ) {
		return '';
	}
	$label = mankai_portal_client_date( 'weekday_short', $ts );
	if ( preg_match( '/^\d{1,2}:\d{2}$/', (string) $time ) ) {
		$label .= ' · ' . ( function_exists( 'mankai_dashboard_format_local_time' ) ? mankai_dashboard_format_local_time( $time ) : $time );
	}
	return $label;
}

/**
 * What the lead page knows about the inquiry itself: status, where it came from, when, the phone number,
 * the time they asked for, their answers, and whether it can still be converted.
 *
 * @param int                  $lead_id The lead record.
 * @param array<string, mixed> $lead    The lead (mankai_fb_get_lead()).
 * @param string               $name    The name the page shows.
 * @param string               $email   The email the page shows.
 * @return array<string, mixed>
 */
function mankai_mobile_people_lead_facts( $lead_id, array $lead, $name, $email ) {
	$status  = sanitize_key( (string) ( $lead['lead_status'] ?? 'new' ) );
	$pill    = mankai_mobile_people_lead_pill( $status );
	$answers = is_array( $lead['form_answers'] ?? null ) ? $lead['form_answers'] : array();
	$form_id = absint( $lead['intake_form_id'] ?? 0 );
	$facts   = function_exists( 'mankai_portal_admin_lead_detail_overview_facts' )
		? mankai_portal_admin_lead_detail_overview_facts( $lead_id, $lead, $answers, $form_id )
		: array();
	$rows    = function_exists( 'mankai_portal_admin_lead_detail_answer_rows' )
		? mankai_portal_admin_lead_detail_answer_rows( $answers, $form_id )
		: array();
	$phone   = trim( (string) ( $facts['lead_phone_raw'] ?? '' ) );
	if ( '' === $phone ) {
		$phone = mankai_mobile_people_phone_from_answers( $rows );
	}
	$session = absint( $lead['converted_to'] ?? 0 );
	if ( $session && ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session ) ) ) {
		$session = 0;
	}

	return array(
		'id'           => (int) $lead_id,
		'status'       => $status,
		'status_label' => $pill['label'],
		'status_slug'  => $pill['slug'],
		'source'       => '' !== trim( (string) ( $lead['source'] ?? '' ) ) ? (string) ( $facts['source_display'] ?? '' ) : '',
		'received'     => (string) ( $facts['lead_submitted_fmt'] ?? '' ),
		'phone'        => $phone,
		'requested'    => mankai_mobile_people_requested_label( (string) ( $lead['appointment_date'] ?? '' ), (string) ( $lead['appointment_time'] ?? '' ) ),
		'answers'      => mankai_mobile_people_answer_lines( $rows, array( $name, $email, $phone ) ),
		'session_id'   => $session,
		'can_convert'  => 0 === $session && ! in_array( $status, array( 'converted', 'archived' ), true ),
	);
}

/**
 * Where Back goes from a page: the Clients list in the same Clients / Leads view and search it was opened from.
 *
 * @param string $mobile_base The phone Clients list's address.
 * @return string
 */
function mankai_mobile_people_back_url( $mobile_base ) {
	$args   = array();
	$type   = mankai_request_get_key( 'cp_type' );
	$search = mankai_request_get_text( 'cp_search' );
	if ( in_array( $type, array( 'client', 'lead' ), true ) ) {
		$args['cp_type'] = $type;
	}
	if ( '' !== $search ) {
		$args['cp_search'] = $search;
	}
	return $args ? add_query_arg( $args, $mobile_base ) : $mobile_base;
}

/**
 * The lead page's data: the person (the account's, when the lead has one; else the lead's own name, email
 * and phone), plus the inquiry's facts under 'lead'.
 *
 * @param int    $lead_id     The lead record.
 * @param string $mobile_base The phone Clients list's address, where Back goes.
 * @return array<string, mixed> The route's data: view, route_slug and detail (or missing_user).
 */
function mankai_mobile_people_lead_detail_data( $lead_id, $mobile_base ) {
	$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( absint( $lead_id ) ) : null;
	if ( ! $lead ) {
		return array(
			'view'         => 'detail',
			'route_slug'   => 'users',
			'missing_user' => true,
		);
	}
	$lead_id = (int) $lead['_post_id'];
	$uid     = absint( $lead['client_user_id'] ?? 0 );
	$email   = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	$name    = trim( (string) ( ( $lead['client_name'] ?? '' ) ? $lead['client_name'] : ( $lead['post_title'] ?? '' ) ) );
	$detail  = $uid ? mankai_clients_get_detail_data( $uid ) : null;

	if ( ! $detail ) {
		$mods   = function_exists( 'mankai_mobile_work_modules' ) ? mankai_mobile_work_modules() : array( 'sessions' => false );
		$detail = array(
			'user_id'       => 0,
			'name'          => '' !== $name ? $name : __( 'Untitled lead', 'mankai-crm' ),
			'email'         => $email,
			'phone'         => '',
			'type'          => 'Lead',
			'sessions'      => array(),
			'show_sessions' => ! empty( $mods['sessions'] ),
			'list_back_url' => mankai_mobile_people_back_url( $mobile_base ),
		);
	}

	$facts                 = mankai_mobile_people_lead_facts( $lead_id, $lead, (string) $detail['name'], (string) $detail['email'] );
	$detail['type']        = 'Lead';
	$detail['lead_id']     = $lead_id;
	$detail['has_account'] = $uid > 0 && ! empty( $detail['user_id'] );
	$detail['notes']       = (string) ( $lead['notes'] ?? '' );
	$detail['lead']        = $facts;
	if ( '' === trim( (string) ( $detail['phone'] ?? '' ) ) ) {
		$detail['phone'] = $facts['phone'];
	}

	return array(
		'view'       => 'detail',
		'route_slug' => 'users',
		'detail'     => $detail,
		'actions'    => array(),
	);
}

/**
 * The client page's data. A person with an account and no sessions yet is a lead; when they have an
 * inquiry on file their page is the lead page (status, what they asked for, the next step).
 *
 * @param int    $user_id     The account.
 * @param string $mobile_base The phone Clients list's address.
 * @return array<string, mixed> The route's data: view, route_slug and detail (or missing_user).
 */
function mankai_mobile_people_client_detail_data( $user_id, $mobile_base ) {
	$detail = mankai_clients_get_detail_data( $user_id );
	if ( ! $detail ) {
		return array(
			'view'         => 'detail',
			'route_slug'   => 'users',
			'missing_user' => true,
		);
	}
	if ( 'Lead' === ( $detail['type'] ?? '' ) && defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		$leads = get_posts(
			array(
				'post_type'      => MANKAI_PORTAL_LEAD_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'meta_query'     => array(
					array(
						'key'   => 'mankai_client_user_id',
						'value' => absint( $user_id ),
						'type'  => 'NUMERIC',
					),
				),
			)
		);
		if ( $leads ) {
			return mankai_mobile_people_lead_detail_data( (int) $leads[0], $mobile_base );
		}
	}
	$detail['has_account'] = true;
	return array(
		'view'       => 'detail',
		'route_slug' => 'users',
		'detail'     => $detail,
		'actions'    => array(),
	);
}

/**
 * The Actions sheet's buttons for a client or a lead, in the order they are used: the ones that need a
 * lead's account or the sessions module are left out when they do not apply. Reaching them (call, text,
 * email, their conversation) is the Contact group's, not a button here.
 *
 * @param array<string, mixed> $person The page (mankai_mobile_people_page()).
 * @return array<int, array<string, mixed>> Action-contract arrays for shared/action-grid.php.
 */
function mankai_mobile_people_grid_actions( array $person ) {
	$sheet   = static function ( $id, $label, $icon, $target ) {
		return array(
			'id'              => $id,
			'label'           => $label,
			'icon'            => $icon,
			'url'             => '#',
			'mobile_behavior' => 'sheet',
			'sheet_target'    => $target,
			'surface'         => array( 'overflow' => true ),
		);
	};
	$actions = array();
	if ( $person['show_sessions'] && $person['uid'] ) {
		$actions[] = $sheet( 'new_session', __( 'New session', 'mankai-crm' ), 'plus', 'cpm-sheet-new-session' );
	}
	$actions[] = $sheet( 'add_note', __( 'Add note', 'mankai-crm' ), 'edit-3', 'cpm-sheet-add-note' );
	$actions[] = $sheet( 'edit_person', __( 'Edit details', 'mankai-crm' ), 'user', 'cpm-sheet-edit-person' );
	if ( $person['has_lead'] ) {
		$actions[] = $sheet( 'lead_status', __( 'Change status', 'mankai-crm' ), 'flag', 'cpm-sheet-lead-status' );
		if ( ! empty( $person['lead']['can_convert'] ) ) {
			$actions[] = array(
				'id'              => 'convert_lead',
				'label'           => __( 'Convert', 'mankai-crm' ),
				'icon'            => 'user-plus',
				'url'             => $person['convert_url'],
				'mobile_behavior' => 'dialog',
				'confirm'         => $person['convert_confirm'],
				'confirm_title'   => __( 'Convert to client?', 'mankai-crm' ),
				'confirm_ok'      => __( 'Convert', 'mankai-crm' ),
				'surface'         => array( 'overflow' => true ),
			);
		}
	}
	return $actions;
}

/**
 * Everything the client or lead page prints, worked out once: who they are, how to reach them, their
 * sessions, money, messages, notes and (for a lead) the inquiry.
 *
 * @param array<string, mixed> $detail The route's detail: mankai_clients_get_detail_data(), or the lead page's data.
 * @return array<string, mixed>
 */
function mankai_mobile_people_page( array $detail ) {
	$uid     = absint( $detail['user_id'] ?? 0 );
	$lead    = isset( $detail['lead'] ) && is_array( $detail['lead'] ) ? $detail['lead'] : array();
	$lead_id = (int) ( $lead['id'] ?? 0 );
	$is_lead = $lead_id > 0 || 'Lead' === ( $detail['type'] ?? '' );
	$name    = trim( (string) ( $detail['name'] ?? '' ) );
	$email   = trim( (string) ( $detail['email'] ?? '' ) );
	$phone   = trim( (string) ( $detail['phone'] ?? '' ) );
	$email   = is_email( $email ) ? $email : '';

	$message_url   = ( ( '' !== $email || $uid ) && function_exists( 'mankai_mobile_clients_message_url' ) )
		? (string) mankai_mobile_clients_message_url( $email, $uid )
		: '';
	$work          = function_exists( 'mankai_admin_portal_profile_work_copy' ) ? mankai_admin_portal_profile_work_copy() : array();
	$show          = array_key_exists( 'show_sessions', $detail ) ? ! empty( $detail['show_sessions'] ) : ! empty( $work['sessions'] );
	$sessions      = $show && isset( $detail['sessions'] ) && is_array( $detail['sessions'] ) ? mankai_mobile_people_session_rows( $detail['sessions'] ) : array();
	$photo         = ( $uid && function_exists( 'mankai_ui_person_photo_url' ) ) ? (string) mankai_ui_person_photo_url( $uid ) : '';
	$phone_display = function_exists( 'mankai_portal_admin_format_phone_for_display' ) ? mankai_portal_admin_format_phone_for_display( $phone ) : $phone;
	$pill          = $lead
		? array(
			/* translators: %s: where the lead is (New, Contacted, ...) */
			'label' => sprintf( __( 'Lead · %s', 'mankai-crm' ), $lead['status_label'] ),
			'slug'  => $lead['status_slug'],
		)
		: array(
			'label' => $is_lead ? __( 'Lead', 'mankai-crm' ) : __( 'Client', 'mankai-crm' ),
			'slug'  => $is_lead ? 'pending' : 'active',
		);

	$person = array(
		'kind'            => $is_lead ? 'lead' : 'client',
		'uid'             => $uid,
		'lead_id'         => $lead_id,
		'has_lead'        => $lead_id > 0,
		'lead'            => $lead,
		'name'            => $name,
		'avatar'          => function_exists( 'mankai_ui_person_avatar_html' ) ? mankai_ui_person_avatar_html( $name, '' !== $email ? $email : $name, 'xl', '', $photo ) : '',
		'pill'            => $pill,
		'no_account'      => $is_lead && empty( $detail['has_account'] ),
		'email'           => $email,
		'phone'           => $phone,
		'contact_lines'   => mankai_mobile_people_contact_lines( $email, $phone, $phone_display, $message_url, mankai_mobile_people_message_row( $email, $uid ) ),
		'show_sessions'   => $show,
		'sessions'        => $sessions,
		'money'           => mankai_mobile_people_money_row( $detail ),
		'notes'           => $lead_id > 0 ? (string) ( $detail['notes'] ?? '' ) : ( $uid ? (string) get_user_meta( $uid, 'mankai_user_preferences', true ) : '' ),
		'notes_entity'    => $lead_id > 0 ? 'lead' : 'user',
		'notes_id'        => $lead_id > 0 ? $lead_id : $uid,
		'back_url'        => (string) ( $detail['list_back_url'] ?? '' ),
		'convert_url'     => '',
		'convert_confirm' => '',
	);

	if ( $lead_id > 0 && ! empty( $lead['can_convert'] ) ) {
		$person['convert_url']     = wp_nonce_url( mankai_admin_portal_url( 'users', array( 'cp_convert_lead' => $lead_id ) ), 'mankai_fb_convert_' . $lead_id );
		$person['convert_confirm'] = $uid
			? __( 'This starts a session from their inquiry and marks the lead as converted.', 'mankai-crm' )
			: __( 'This creates their client account and a session from their inquiry.', 'mankai-crm' );
	}
	$person['grid_actions'] = mankai_mobile_people_grid_actions( $person );

	return $person;
}

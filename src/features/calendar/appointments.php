<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Appointments domain and rendering support.

/**
 * Returns the appointments card markup for a portal user.
 *
 * @param int  $user_id    User ID whose appointments are rendered.
 * @param bool $skip_title Accepted by callers and not read here.
 * @return string HTML for the appointments card, or an empty string when the user id is empty.
 */
function mankai_portal_render_dashboard_appointments( $user_id, $skip_title = false ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}

	$is_photo = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	$limit = defined( 'MANKAI_PORTAL_APPOINTMENTS_LIMIT' ) ? absint( MANKAI_PORTAL_APPOINTMENTS_LIMIT ) : 10;
	$limit = max( 1, $limit );

	$data  = mankai_portal_get_user_appointments( $user_id, $limit );
	$items = $data['items'] ?? array();

	$messages_url = function_exists( 'mankai_portal_get_support_page_url' ) ? mankai_portal_get_support_page_url() : home_url( '/account/messages/' );

	$icon_cal = '<svg class="cp-appt-cal__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>';

	$html = '<div class="cp-appt-page">';

	$html .= '<div class="cp-appt-card">';

	if ( empty( $items ) ) {
		$empty_title = $is_photo
			? __( 'No upcoming sessions', 'mankai-crm' )
			: __( 'No upcoming appointments', 'mankai-crm' );
		$empty_sub   = $is_photo
			? __( 'When you have a scheduled session, it will appear here.', 'mankai-crm' )
			: __( 'When you have a scheduled meeting, it will appear here.', 'mankai-crm' );
		$html       .= '<div class="cp-appt-empty">';
		$html       .= '<div class="cp-appt-empty__icon"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z"/></svg></div>';
		$html       .= '<p class="cp-appt-empty__text">' . esc_html( $empty_title ) . '</p>';
		$html       .= '<p class="cp-appt-empty__sub">' . esc_html( $empty_sub ) . '</p>';
		$html       .= '</div>';
	} else {
		foreach ( $items as $item ) {
			$appt_id       = absint( $item['id'] ?? 0 );
			$start_ts      = absint( $item['start_ts'] ?? 0 );
			$end_ts        = absint( $item['end_ts'] ?? 0 );
			$default_title = $is_photo ? __( 'Session', 'mankai-crm' ) : __( 'Appointment', 'mankai-crm' );
			$reason        = sanitize_text_field( (string) ( $item['reason'] ?? ( $item['title'] ?? '' ) ) );
			if ( '' === $reason ) {
				$reason = $default_title;
			}
			$status = sanitize_text_field( (string) ( $item['status'] ?? '' ) );

			$date_display = '';
			$time_display = '';
			if ( $start_ts ) {
				$date_display = esc_html( mankai_portal_client_date( 'long', $start_ts ) );
				$start_fmt    = mankai_portal_client_date( 'time', $start_ts );
				$end_ts_val   = absint( $item['end_ts'] ?? 0 );
				if ( $end_ts_val && $end_ts_val > $start_ts ) {
					$time_display = esc_html( $start_fmt . ' - ' . mankai_portal_client_date( 'time', $end_ts_val ) );
				} else {
					$time_display = esc_html( $start_fmt );
				}
			}

			$status_label                             = mankai_portal_get_appointment_status_label( $status, $start_ts );
			$badge_mod                                = 'past';
			$sl                                       = strtolower( $status_label );
			if ( 'upcoming' === $sl )  $badge_mod     = 'upcoming';
			elseif ( 'confirmed' === $sl ) $badge_mod = 'confirmed';
			elseif ( 'pending' === $sl )   $badge_mod = 'pending';
			elseif ( 'missed' === $sl )    $badge_mod = 'missed';
			elseif ( 'past' === $sl )      $badge_mod = 'past';
			else $badge_mod                           = 'pending';

			$details = $appt_id
				? sprintf(
					/* translators: %d: session or appointment ID. */
					$is_photo ? __( 'Session #%d', 'mankai-crm' ) : __( 'Appointment #%d', 'mankai-crm' ),
					$appt_id
				)
				: $default_title;
			$cal_url = mankai_portal_build_google_calendar_url( $reason ? $reason : $default_title, $start_ts, $end_ts, $details );

			$html .= '<div class="cp-appt-row">';

			$html .= '<div class="cp-appt-main">';
			$html .= '<p class="cp-appt-reason">' . esc_html( $reason ? $reason : $default_title ) . '</p>';
			$html .= '<p class="cp-appt-meta">';
			if ( $date_display ) {
				$html .= '<span>' . $date_display . '</span>';
			}
			if ( $time_display ) {
				$html .= '<span>' . $time_display . '</span>';
			}
			if ( $appt_id ) {
				$html .= '<span>#' . esc_html( $appt_id ) . '</span>';
			}
			$html .= '</p>';
			$html .= '</div>';

			$html .= '<span class="cp-appt-badge cp-appt-badge--' . esc_attr( $badge_mod ) . '">' . esc_html( $status_label ) . '</span>';

			if ( $cal_url ) {
				$html .= '<a class="cp-appt-cal" href="' . esc_url( $cal_url ) . '" target="_blank" rel="noopener noreferrer">' . $icon_cal . ' ' . esc_html_x( 'Add', 'link: add the appointment to your calendar', 'mankai-crm' ) . '</a>';
			}

			$html .= '</div>';
		}

		$appt_footer_id = $is_photo ? __( 'session ID', 'mankai-crm' ) : __( 'appointment ID', 'mankai-crm' );
		$html          .= '<div class="cp-appt-footer">' . esc_html__( 'Need to cancel or reschedule?', 'mankai-crm' ) . ' ';
		$html          .= '<a href="' . esc_url( $messages_url ) . '">' . esc_html__( 'Message us', 'mankai-crm' ) . '</a>';
		$html          .= ' ' . esc_html( sprintf( /* translators: %s: session ID or appointment ID */ __( 'with your %s.', 'mankai-crm' ), $appt_footer_id ) ) . '</div>';
	}

	$html .= '</div>';

	$cta_strong = $is_photo ? __( 'Need a new session?', 'mankai-crm' ) : __( 'Need a new meeting?', 'mankai-crm' );
	$cta_sub    = __( 'Send a message and we will help you book one.', 'mankai-crm' );
	$cta_link   = $is_photo ? __( 'Request Session', 'mankai-crm' ) : __( 'Request Appointment', 'mankai-crm' );
	$html      .= '<div class="cp-appt-cta">';
	$html      .= '<p class="cp-appt-cta__text"><strong>' . esc_html( $cta_strong ) . '</strong> ' . esc_html( $cta_sub ) . '</p>';
	$html      .= '<a class="cp-appt-cta__link" href="' . esc_url( $messages_url ) . '">' . esc_html( $cta_link ) . ' &rarr;</a>';
	$html      .= '</div>';

	$html .= '</div>';

	return $html;
}

/**
 * Returns the client appointments page for a logged-in user.
 *
 * @return string Wrapped page markup, or an empty string when nobody is logged in.
 */
function mankai_portal_shortcode_appointments_page() {
	mankai_portal_set_active_route_hint( 'appointments' );

	if ( ! is_user_logged_in() ) {
		return '';
	}

	$is_photo = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	$html       = '<div class="cp-appointments-page">';
	$html      .= '<div class="cp-page-head">';
	$page_title = $is_photo ? __( 'Upcoming Sessions', 'mankai-crm' ) : __( 'Appointments', 'mankai-crm' );
	$page_sub   = $is_photo
		? __( 'Scheduled sessions and upcoming bookings.', 'mankai-crm' )
		: __( 'Scheduled meetings and review sessions.', 'mankai-crm' );
	$html      .= '<h2 class="cp-section-title cp-page-title">' . esc_html( $page_title ) . '</h2>';
	$html      .= '<p class="cp-muted cp-page-note">' . esc_html( $page_sub ) . '</p>';
	$html      .= '</div>';
	$html      .= mankai_portal_render_dashboard_appointments( get_current_user_id(), true );
	$html      .= '</div>';

	return mankai_portal_wrap_portal( $html );
}






/**
 * Real Unix time for a stored appointment date and clock time in the site's timezone.
 *
 * @param string $date Y-m-d.
 * @param string $time Clock time such as 09:00 or 9:00 AM.
 * @return int 0 when it cannot be read.
 */
function mankai_portal_appointment_local_ts( $date, $time ) {
	try {
		$at = new DateTimeImmutable( trim( (string) $date . ' ' . (string) $time ), wp_timezone() );
	} catch ( Exception $e ) {
		return 0;
	}
	return $at->getTimestamp();
}

/**
 * Built-in appointment adapter.
 *
 * Queries sessions and leads that have appointment dates stored in post meta
 * (_mankai_bf_appt_date / session_date). Returns upcoming appointments for a user.
 *
 * @param int $user_id User ID to load appointments for.
 * @param int $limit   Maximum number of rows to return.
 * @return array|null Upcoming appointment rows, or null when the user id is empty or neither the session nor the lead post type exists.
 */
function mankai_portal_get_user_appointments_from_native( $user_id, $limit ) {
	$user_id = absint( $user_id );
	$limit   = max( 1, absint( $limit ) );
	if ( ! $user_id ) {
		return null;
	}

	$today = current_time( 'Y-m-d' );
	$items = array();

	$cpts_to_check = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && post_type_exists( MANKAI_PORTAL_SESSION_CPT ) ) {
		$cpts_to_check[] = MANKAI_PORTAL_SESSION_CPT;
	}
	if ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) && post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		$cpts_to_check[] = MANKAI_PORTAL_LEAD_CPT;
	}

	if ( empty( $cpts_to_check ) ) {
		return null;
	}

	$posts = get_posts(
		array(
			'post_type'      => $cpts_to_check,
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'meta_key'       => 'mankai_client_user_id',
			'meta_value'     => $user_id,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	foreach ( $posts as $p ) {
		$appt_date = get_post_meta( $p->ID, '_mankai_bf_appt_date', true );
		$appt_slot = get_post_meta( $p->ID, '_mankai_bf_appt_slot', true );
		$appt_end  = get_post_meta( $p->ID, '_mankai_bf_appt_slot_end', true );

		if ( ! $appt_date ) {
			$appt_date = get_post_meta( $p->ID, 'mankai_session_date', true );
			$appt_slot = get_post_meta( $p->ID, 'mankai_session_time', true );
		}

		if ( ! $appt_date ) {
			$appt_date = get_post_meta( $p->ID, 'mankai_appointment_date', true );
			$appt_slot = get_post_meta( $p->ID, 'mankai_appointment_time', true );
		}

		if ( ! $appt_date || $appt_date < $today ) {
			continue;
		}

		$start_ts = mankai_portal_appointment_local_ts( $appt_date, $appt_slot ? $appt_slot : '09:00' );
		$end_ts   = $appt_end ? mankai_portal_appointment_local_ts( $appt_date, $appt_end ) : ( $start_ts + HOUR_IN_SECONDS );

		if ( ! $start_ts ) {
			continue;
		}

		$title = '' !== (string) get_the_title( $p->ID ) ? get_the_title( $p->ID ) : __( 'Appointment', 'mankai-crm' );

		$items[] = array(
			'id'       => $p->ID,
			'start_ts' => $start_ts,
			'end_ts'   => $end_ts,
			'reason'   => $title,
			'title'    => $title,
			'status'   => 'confirmed',
			'url'      => '',
		);

		if ( count( $items ) >= $limit ) {
			break;
		}
	}

	usort(
		$items,
		function ( $a, $b ) {
			return $a['start_ts'] - $b['start_ts'];
		}
	);

	return empty( $items ) ? array() : array_slice( $items, 0, $limit );
}

/**
 * Returns a user's appointments from a filter, native posts, or the appointments post type.
 *
 * @param int $user_id User ID to load.
 * @param int $limit   Maximum number of items to return.
 * @return array Keys configured (bool) and items (appointment rows).
 */
function mankai_portal_get_user_appointments( $user_id, $limit = 5 ) {
	$user_id = absint( $user_id );
	$limit   = max( 1, absint( $limit ) );

	// 1) Filter/provider wins.
	$filtered = apply_filters( 'mankai_portal_get_user_appointments', null, $user_id, $limit );
	if ( is_array( $filtered ) ) {
		$items = array();
		foreach ( $filtered as $item ) {
			$norm = mankai_portal_normalize_appointment_item( $item );
			if ( $norm ) {
				$items[] = $norm;
			}
			if ( count( $items ) >= $limit ) {
				break;
			}
		}
		return array(
			'configured' => true,
			'items'      => $items,
		);
	}

	// 1.5) Built-in session/lead appointment adapter.
	$native_items = mankai_portal_get_user_appointments_from_native( $user_id, $limit );
	if ( is_array( $native_items ) && ! empty( $native_items ) ) {
		$items = array();
		foreach ( $native_items as $item ) {
			$norm = mankai_portal_normalize_appointment_item( $item );
			if ( $norm ) {
				$items[] = $norm;
			}
			if ( count( $items ) >= $limit ) {
				break;
			}
		}
		return array(
			'configured' => true,
			'items'      => $items,
		);
	}

	// 2) CPT adapter (optional).
	$post_type = defined( 'MANKAI_PORTAL_APPOINTMENTS_POST_TYPE' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_POST_TYPE ) : '';
	if ( ! $post_type || ! post_type_exists( $post_type ) ) {
		return array(
			'configured' => false,
			'items'      => array(),
		);
	}

	$config = array(
		'post_type'        => $post_type,
		'user_meta_key'    => defined( 'MANKAI_PORTAL_APPOINTMENTS_USER_META_KEY' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_USER_META_KEY ) : '',
		'start_meta_key'   => defined( 'MANKAI_PORTAL_APPOINTMENTS_START_META_KEY' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_START_META_KEY ) : '',
		'status_meta_key'  => defined( 'MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_STATUS_META_KEY ) : '',
		'service_meta_key' => defined( 'MANKAI_PORTAL_APPOINTMENTS_SERVICE_META_KEY' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_SERVICE_META_KEY ) : '',
		'url_meta_key'     => defined( 'MANKAI_PORTAL_APPOINTMENTS_URL_META_KEY' ) ? sanitize_key( (string) MANKAI_PORTAL_APPOINTMENTS_URL_META_KEY ) : '',
	);

	$config = apply_filters( 'mankai_portal_appointments_config', $config, $user_id );

	if ( empty( $config['user_meta_key'] ) || empty( $config['start_meta_key'] ) ) {
		return array(
			'configured' => false,
			'items'      => array(),
		);
	}

	$args = array(
		'post_type'              => $config['post_type'],
		'post_status'            => 'publish',
		'posts_per_page'         => min( 50, $limit * 5 ),
		'no_found_rows'          => true,
		'fields'                 => 'ids',
		'orderby'                => 'meta_value',
		'order'                  => 'ASC',
		'meta_key'               => $config['start_meta_key'],
		'meta_query'             => array(
			array(
				'key'     => $config['user_meta_key'],
				'value'   => (string) $user_id,
				'compare' => '=',
			),
		),
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);

	$q   = new WP_Query( $args );
	$ids = array_map( 'absint', (array) $q->posts );

	if ( ! empty( $ids ) ) {
		update_meta_cache( 'post', $ids );
	}

	$now_ts = time();

	$items = array();
	foreach ( $ids as $appt_id ) {
		$start_raw = get_post_meta( $appt_id, $config['start_meta_key'], true );
		$dt        = mankai_portal_parse_datetime_flexible( $start_raw, false );
		$start_ts  = $dt ? $dt->getTimestamp() : 0;

		// Skip clearly past appointments (1h grace).
		if ( $start_ts && $start_ts < ( $now_ts - HOUR_IN_SECONDS ) ) {
			continue;
		}

		$title = '';
		if ( ! empty( $config['service_meta_key'] ) ) {
			$title = sanitize_text_field( (string) get_post_meta( $appt_id, $config['service_meta_key'], true ) );
		}
		if ( '' === $title ) {
			$title = get_the_title( $appt_id );
		}

		$status = '';
		if ( ! empty( $config['status_meta_key'] ) ) {
			$status = sanitize_text_field( (string) get_post_meta( $appt_id, $config['status_meta_key'], true ) );
		}

		$url = '';
		if ( ! empty( $config['url_meta_key'] ) ) {
			$url = esc_url( (string) get_post_meta( $appt_id, $config['url_meta_key'], true ) );
		}
		if ( ! $url ) {
			$url = get_permalink( $appt_id );
		}

		$items[] = array(
			'id'       => $appt_id,
			'start_ts' => $start_ts,
			'title'    => $title,
			'status'   => $status,
			'url'      => $url,
		);

		if ( count( $items ) >= $limit ) {
			break;
		}
	}

	return array(
		'configured' => true,
		'items'      => $items,
	);
}

/**
 * Normalizes a raw appointment item into the shared row shape.
 *
 * @param mixed $item Raw appointment data.
 * @return array|null Shared row, or null when the item is not an array.
 */
function mankai_portal_normalize_appointment_item( $item ) {
	if ( ! is_array( $item ) ) {
		return null;
	}

	$id      = $item['id'] ?? ( $item['ID'] ?? 0 );
	$reason  = $item['reason'] ?? ( $item['title'] ?? ( $item['service'] ?? ( $item['service_title'] ?? '' ) ) );
	$project = $item['project'] ?? ( $item['project_title'] ?? ( $item['project_name'] ?? '' ) );
	$status  = $item['status'] ?? '';
	$url     = $item['url'] ?? ( $item['link'] ?? '' );

	$id      = absint( $id );
	$reason  = sanitize_text_field( (string) $reason );
	$project = sanitize_text_field( (string) $project );
	$status  = sanitize_text_field( (string) $status );
	$url     = esc_url( (string) $url );

	$start = $item['start'] ?? ( $item['start_ts'] ?? ( $item['date'] ?? '' ) );
	$end   = $item['end'] ?? ( $item['end_ts'] ?? '' );

	$start_ts = 0;
	$end_ts   = 0;

	if ( is_numeric( $start ) ) {
		$start_ts = absint( $start );
	} else {
		$dt = mankai_portal_parse_datetime_flexible( $start, false );
		if ( $dt ) {
			$start_ts = $dt->getTimestamp();
		}
	}

	if ( is_numeric( $end ) ) {
		$end_ts = absint( $end );
	} else {
		$dt = mankai_portal_parse_datetime_flexible( $end, false );
		if ( $dt ) {
			$end_ts = $dt->getTimestamp();
		}
	}

	return array(
		'id'       => $id,
		'start_ts' => $start_ts,
		'end_ts'   => $end_ts,
		'reason'   => $reason,
		'title'    => $reason,
		'project'  => $project,
		'status'   => $status,
		'url'      => $url,
	);
}


/*
REMOVED: this described a "Master transaction history across all projects
 * (dashboard)" helper (primary match: payment meta client_user_id equals the
 * current user, or legacy username/email; fallback match: payment project_id
 * belongs to a project owned by the current user) that no longer exists in
 * this file — nothing follows it. Left as a non-PHPDoc marker (A6-47) rather
 * than deleted outright.
 */

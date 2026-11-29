<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/data-dashboard.php';
require_once __DIR__ . '/data-sessions.php';
require_once __DIR__ . '/data-users.php';
require_once __DIR__ . '/data-communications.php';
require_once __DIR__ . '/data-calendar.php';

/**
 * Mobile dashboard: coming up, unanswered messages, golden hour.
 * Deep-link query args delegate to the sessions data prep.
 *
 * @param string $route_slug   Raw mkportal route.
 * @param array  $route_config Resolved route config from admin portal.
 * @return array<string, mixed>
 */
function mankai_mobile_data_dashboard( $route_slug, $route_config ) {
	$mods            = function_exists( 'mankai_mobile_work_modules' ) ? mankai_mobile_work_modules() : array( 'sessions' => false );
	$is_photographer = ! empty( $mods['sessions'] );
	$dispatch        = function_exists( 'mankai_mobile_dashboard_dispatch_target' ) ? mankai_mobile_dashboard_dispatch_target( null, $mods ) : '';

	// Handle deep-link dispatch (session edit args on dashboard URL).
	if ( 'sessions' === $dispatch && function_exists( 'mankai_mobile_data_sessions' ) ) {
		return mankai_mobile_data_sessions( 'sessions', $route_config );
	}

	return array(
		'view'            => 'dashboard',
		'route_slug'      => '',
		'mode'            => 'photographer',
		'is_photographer' => $is_photographer,
		'user'            => wp_get_current_user(),
		'today'           => function_exists( 'mankai_mobile_dashboard_get_coming_up' ) ? mankai_mobile_dashboard_get_coming_up() : array(),
		'messages'        => function_exists( 'mankai_mobile_dashboard_get_unanswered_messages' ) ? mankai_mobile_dashboard_get_unanswered_messages() : array(),
		'golden_hour'     => ( $is_photographer && function_exists( 'mankai_cal_today_golden_hour_parts' ) ) ? mankai_cal_today_golden_hour_parts() : array(),
		'actions'         => array(),
	);
}

/**
 * Renders the mobile dashboard, or the sessions screen when data was dispatched there.
 *
 * @param string $route_slug Raw mkportal route.
 * @param array  $data       Output of mankai_mobile_data_dashboard (or delegated prep).
 */
function mankai_mobile_render_dashboard( $route_slug, $data ) {
	// Deep-link dispatch to sessions.
	if ( isset( $data['view'] ) && 'dashboard' !== $data['view'] ) {
		if ( 'sessions' === ( $data['route_slug'] ?? '' ) && function_exists( 'mankai_mobile_render_sessions' ) ) {
			mankai_mobile_render_sessions( 'sessions', $data );
			return;
		}
	}
	mankai_mobile_partial( 'dashboard/index', $data );
}

/**
 * Whether the Sessions module is switched on for this studio.
 *
 * Audit B5-25: the dashboard's "coming up" list returns an empty array both
 * when nothing is scheduled and when the module is off, and the view rendered
 * "Nothing coming up." for both. Asking this directly lets it say which.
 *
 * @return bool
 */
function mankai_mobile_sessions_module_enabled() {
	$mods = function_exists( 'mankai_mobile_work_modules' ) ? mankai_mobile_work_modules() : array();

	return ! empty( $mods['sessions'] );
}

/**
 * Returns the next five upcoming sessions from today.
 *
 * Applies no upper date limit and skips cancelled and no-show sessions. Returns an empty array for non-admins or when the Sessions module is off.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_dashboard_get_coming_up() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}

	if ( ! mankai_mobile_sessions_module_enabled() ) {
		// Audit B5-25: an empty list here means "we never looked", not "nothing
		// is scheduled". The view distinguishes the two via
		// mankai_mobile_sessions_module_enabled() rather than by inspecting this
		// array, so the list shape stays a plain list of sessions.
		return array();
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$today       = current_time( 'Y-m-d' );
	$use_portal  = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	$q = new WP_Query(
		array(
			'post_type'      => $session_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'no_found_rows'  => true,
			'orderby'        => 'meta_value',
			'meta_key'       => 'mankai_session_date',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_date',
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			),
		)
	);

	$out = array();
	if ( $q->have_posts() ) {
		while ( $q->have_posts() ) {
			$q->the_post();
			$sid        = (int) get_the_ID();
			$status_raw = sanitize_key( (string) get_post_meta( $sid, 'mankai_session_status', true ) );
			$status_raw = $status_raw ? $status_raw : 'booked';
			if ( in_array( $status_raw, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
				continue;
			}

			$out[] = mankai_mobile_dashboard_coming_up_row( $sid, $status_raw, $today, $use_portal );
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		wp_reset_postdata();
	}

	return $out;
}

/**
 * Conversations waiting on a reply (needs-reply bucket).
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_dashboard_get_unanswered_messages() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	if ( ! function_exists( 'mankai_conv_staff_query_list' ) ) {
		return array();
	}

	$list = mankai_conv_staff_query_list(
		'',
		'',
		1,
		5,
		get_current_user_id(),
		array( 'bucket' => 'needs_reply' )
	);
	$rows = isset( $list['rows'] ) && is_array( $list['rows'] ) ? $list['rows'] : array();
	$out  = array();

	foreach ( $rows as $c ) {
		if ( ! is_array( $c ) ) {
			continue;
		}
		$cid   = absint( $c['id'] ?? 0 );
		$name  = (string) ( $c['display_name'] ?? '' );
		$last  = (string) ( $c['last_message_at'] ?? '' );
		$email = '';
		if ( function_exists( 'mankai_conv_get' ) && function_exists( 'mankai_contact_get' ) ) {
			$conv    = mankai_conv_get( $cid );
			$contact = is_array( $conv ) ? mankai_contact_get( (int) ( $conv['contact_id'] ?? 0 ) ) : null;
			if ( is_array( $contact ) ) {
				$email = (string) ( $contact['primary_email'] ?? '' );
				if ( '' === $name && ! empty( $contact['display_name'] ) ) {
					$name = (string) $contact['display_name'];
				}
			}
		}
		$avatar = function_exists( 'mankai_mobile_inbox_thread_row_avatar' )
			? mankai_mobile_inbox_thread_row_avatar( $name, $email )
			: array(
				'avatar_url'      => '',
				'avatar_initials' => '?',
			);
		$url    = function_exists( 'mankai_conv_staff_thread_url' )
			? add_query_arg( 'cp_surface', 'mobile', mankai_conv_staff_thread_url( $cid ) )
			: ( function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url(
					'communications',
					array(
						'conversation' => $cid,
						'cp_surface'   => 'mobile',
					)
				)
				: '#' );
		$out[]  = array(
			'id'              => $cid,
			'title'           => $name,
			'contact_email'   => $email,
			'preview'         => (string) ( $c['preview'] ?? '' ),
			'time'            => $last ? mankai_portal_time_ago( (int) strtotime( $last . ' UTC' ), time() ) : '',
			'url'             => $url,
			'unread'          => ! empty( $c['unread'] ),
			'avatar_url'      => (string) ( $avatar['avatar_url'] ?? '' ),
			'avatar_initials' => (string) ( $avatar['avatar_initials'] ?? '?' ),
		);
	}

	return $out;
}

/**
 * Return the default mobile renderer registry.
 * Entries are added as Phase 2–4 prompts create each renderer.
 *
 * @return array
 */
function mankai_mobile_get_renderer_registry() {
	return array(
		''                 => array(
			'data_prep' => 'mankai_mobile_data_dashboard',
			'render'    => 'mankai_mobile_render_dashboard',
		),
		'sessions'         => array(
			'data_prep' => 'mankai_mobile_data_sessions',
			'render'    => 'mankai_mobile_render_sessions',
		),
		'users'            => array(
			'data_prep' => 'mankai_mobile_data_users',
			'render'    => 'mankai_mobile_render_users',
		),
		'communications'   => array(
			'data_prep' => 'mankai_mobile_data_communications',
			'render'    => 'mankai_mobile_render_communications',
		),
		'conversations'    => array(
			'data_prep' => 'mankai_mobile_data_communications',
			'render'    => 'mankai_mobile_render_communications',
		),
		'calendar'         => array(
			'data_prep' => 'mankai_mobile_data_calendar',
			'render'    => 'mankai_mobile_render_calendar',
		),
		'expenses'         => array(
			'data_prep' => 'mankai_mobile_data_expenses',
			'render'    => 'mankai_mobile_render_expenses',
		),
		'account-settings' => array(
			'data_prep' => 'mankai_mobile_data_account_settings',
			'render'    => 'mankai_mobile_render_account_settings',
		),

		/*
		 * Not registered, so desktop-only on phones: galleries, print-orders, settings, bookkeeping,
		 * session-types, print-products, forms, workflows, email-customizer, website-*, etc.
		 */
	);
}

/**
 * Compact date + time labels for a session row (same language as Coming up).
 *
 * @param int $session_id Session post ID.
 * @return array{date: string, time: string, ymd: string}
 */
function mankai_mobile_session_when_labels( $session_id ) {
	$session_id = (int) $session_id;
	if ( $session_id < 1 ) {
		return array(
			'date' => '',
			'time' => '',
			'ymd'  => '',
		);
	}
	$today     = current_time( 'Y-m-d' );
	$sdate     = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
		? mankai_portal_normalize_stored_civil_ymd( get_post_meta( $session_id, 'mankai_session_date', true ) )
		: (string) get_post_meta( $session_id, 'mankai_session_date', true );
	$stime_raw = (string) get_post_meta( $session_id, 'mankai_session_time', true );
	$time      = ( $stime_raw && function_exists( 'mankai_dashboard_format_local_time' ) )
		? mankai_dashboard_format_local_time( $stime_raw )
		: $stime_raw;
	$dt_ts     = $sdate ? strtotime( $sdate . ' 12:00:00' ) : false;
	if ( $sdate && $sdate === $today ) {
		$date = __( 'Today', 'mankai-crm' );
	} else {
		$date = $dt_ts ? mankai_portal_client_date( 'weekday_short', $dt_ts ) : '';
	}
	return array(
		'date' => $date,
		'time' => $time,
		'ymd'  => $sdate,
	);
}

/**
 * Month + day parts for the blue date square on mobile event cards.
 *
 * @param string $ymd Civil date Y-m-d.
 * @return array{month: string, day: string}
 */
function mankai_mobile_date_badge_parts( $ymd ) {
	$ymd = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
		? mankai_portal_normalize_stored_civil_ymd( $ymd )
		: (string) $ymd;
	if ( ! $ymd || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
		return array(
			'month' => '',
			'day'   => '',
		);
	}
	$ts = strtotime( $ymd . ' 12:00:00' );
	if ( ! $ts ) {
		return array(
			'month' => '',
			'day'   => '',
		);
	}
	$month = mankai_portal_client_date( 'month_abbr', $ts );
	return array(
		'month' => (string) $month,
		'day'   => mankai_portal_client_date( 'day_number', $ts ),
	);
}

/**
 * Builds mobile sessions data for the list, a session detail, or a missing session.
 *
 * @param string $route_slug   Raw mkportal route.
 * @param array  $route_config Resolved route config.
 * @return array<string, mixed>
 */
function mankai_mobile_data_sessions( $route_slug, $route_config ) {
	unset( $route_config );

	$resolved = mankai_mobile_resolve_view( 'sessions' );
	$view     = $resolved['view'];
	$eid      = (int) $resolved['entity_id'];

	$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
	$sess_mods  = function_exists( 'mankai_mobile_work_modules' ) ? mankai_mobile_work_modules() : array();
	$is_photo   = ! empty( $sess_mods['sessions'] )
		|| ( empty( $sess_mods ) && function_exists( 'mankai_portal_is_mode' ) && mankai_portal_is_mode( 'photographer' ) );

	if ( 'list' === $view ) {
		return mankai_mobile_sessions_list_data( $use_portal );
	}

	if ( 'detail' === $view && $eid > 0 ) {
		return mankai_mobile_sessions_detail_data( $eid, $use_portal, $is_photo );
	}

	return array(
		'view'       => $view,
		'route_slug' => 'sessions',
	);
}

/**
 * Renders the mobile sessions list or detail, or redirects when the session is missing.
 *
 * @param string $route_slug Raw mkportal route.
 * @param array  $data       Output of {@see mankai_mobile_data_sessions}.
 */
function mankai_mobile_render_sessions( $route_slug, $data ) {
	unset( $route_slug );

	if ( ! empty( $data['missing_session'] ) ) {
		$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
		$target     = $use_portal
			? mankai_admin_portal_url( 'sessions', array( 'cp_surface' => 'mobile' ) )
			: add_query_arg(
				array(
					'page'       => 'mankai-crm-menu-sessions',
					'cp_surface' => 'mobile',
				),
				admin_url( 'admin.php' )
			);
		wp_safe_redirect( $target );
		exit;
	}

	if ( isset( $data['view'] ) && 'list' === $data['view'] ) {
		mankai_mobile_partial( 'sessions/list', $data );
		return;
	}

	if ( isset( $data['view'] ) && 'detail' === $data['view'] ) {
		mankai_mobile_partial( 'sessions/detail', $data );
		return;
	}

	mankai_mobile_partial(
		'shared/desktop-redirect',
		array(
			'back_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'sessions', array( 'cp_surface' => 'mobile' ) ) : '',
		)
	);
}

/**
 * Mobile inbox URL for a client/contact (existing thread or inbox search).
 *
 * @param string $email   Contact email.
 * @param int    $user_id Linked WP user ID.
 * @return string
 */
function mankai_mobile_clients_message_url( $email, $user_id = 0 ) {
	$email   = sanitize_email( (string) $email );
	$user_id = absint( $user_id );
	$url     = '';

	if ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
		$url = (string) mankai_crm_ux_get_inbox_conversation_url( $email, $user_id );
	} elseif ( function_exists( 'mankai_conv_recent_for_context' ) ) {
		$conv_rows = $user_id > 0 ? mankai_conv_recent_for_context( 'user', $user_id, 1 ) : array();
		if ( ! $conv_rows && $email && function_exists( 'mankai_contact_ids_by_email' ) ) {
			$cids      = mankai_contact_ids_by_email( $email );
			$conv_rows = $cids ? mankai_conv_recent_for_context( 'contact', (int) $cids[0], 1 ) : array();
		}
		if ( ! empty( $conv_rows[0]['url'] ) ) {
			$url = (string) $conv_rows[0]['url'];
		}
	}

	if ( ! $url && $email && is_email( $email ) && function_exists( 'mankai_conv_staff_list_url' ) ) {
		$url = mankai_conv_staff_list_url( array( 'cp_conv_search' => $email ) );
	} elseif ( ! $url && function_exists( 'mankai_conv_staff_list_url' ) ) {
		$url = mankai_conv_staff_list_url();
	} elseif ( ! $url && function_exists( 'mankai_admin_portal_url' ) ) {
		$url = mankai_admin_portal_url( 'conversations' );
	}

	if ( $url ) {
		$url = add_query_arg( 'cp_surface', 'mobile', $url );
	}

	return $url;
}

/**
 * The Clients page's data: the list, a client's page or a lead's page (people-detail.php).
 *
 * @param string $route_slug   Raw mkportal route.
 * @param array  $route_config Resolved route config.
 * @return array<string, mixed>
 */
function mankai_mobile_data_users( $route_slug, $route_config ) {
	unset( $route_slug, $route_config );

	$resolved = mankai_mobile_resolve_view( 'users' );
	$view     = $resolved['view'];
	$eid      = (int) $resolved['entity_id'];

	$use_portal  = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
	$mobile_base = $use_portal
		? mankai_admin_portal_url( 'users', array( 'cp_surface' => 'mobile' ) )
		: add_query_arg(
			array(
				'page'       => 'mankai-crm-menu-users',
				'cp_surface' => 'mobile',
			),
			admin_url( 'admin.php' )
		);

	if ( in_array( $view, array( 'leads_delegate', 'archive', 'desktop_delegate' ), true ) ) {
		return array(
			'route_slug' => 'users',
		);
	}

	// A lead's page (people-detail.php).
	if ( 'lead_detail' === $view && $eid > 0 && function_exists( 'mankai_fb_get_lead' ) ) {
		return mankai_mobile_people_lead_detail_data( $eid, $mobile_base );
	}

	$open_add_client_sheet = ! empty( $resolved['open_add_client_sheet'] );

	if ( 'list' === $view ) {
		return mankai_mobile_users_list_data( $use_portal, $mobile_base, $open_add_client_sheet );
	}

	// A client's page (people-detail.php).
	if ( 'detail' === $view && $eid > 0 ) {
		return mankai_mobile_people_client_detail_data( $eid, $mobile_base );
	}

	return array(
		'view'       => $view,
		'route_slug' => 'users',
	);
}

/**
 * Prints the Clients page: the list, or a client's or lead's page.
 *
 * @param string $route_slug Raw mkportal route.
 * @param array  $data       Output of {@see mankai_mobile_data_users}.
 */
function mankai_mobile_render_users( $route_slug, $data ) {
	unset( $route_slug );

	if ( ! empty( $data['missing_user'] ) ) {
		$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
		$target     = $use_portal
			? mankai_admin_portal_url( 'users', array( 'cp_surface' => 'mobile' ) )
			: add_query_arg(
				array(
					'page'       => 'mankai-crm-menu-users',
					'cp_surface' => 'mobile',
				),
				admin_url( 'admin.php' )
			);
		wp_safe_redirect( $target );
		exit;
	}

	if ( isset( $data['view'] ) && 'list' === $data['view'] ) {
		mankai_mobile_partial( 'clients/list', $data );
		return;
	}

	if ( isset( $data['view'] ) && 'detail' === $data['view'] ) {
		/*
		 * B5-07: this branch used to redirect to the client's message thread
		 * and throw away the profile payload mankai_mobile_data_users() had just
		 * built, leaving src/mobile/partials/clients/detail.php unreachable.
		 * Render the profile; the thread is still one tap away from the
		 * actions sheet.
		 */
		$detail = isset( $data['detail'] ) && is_array( $data['detail'] ) ? $data['detail'] : array();
		if ( ! $detail ) {
			$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
			$list_url   = $use_portal
				? mankai_admin_portal_url( 'users', array( 'cp_surface' => 'mobile' ) )
				: add_query_arg(
					array(
						'page'       => 'mankai-crm-menu-users',
						'cp_surface' => 'mobile',
					),
					admin_url( 'admin.php' )
				);
			wp_safe_redirect( $list_url );
			exit;
		}

		mankai_mobile_partial( 'clients/detail', $data );
		return;
	}

	$back = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users', array( 'cp_surface' => 'mobile' ) ) : '';
	mankai_mobile_partial(
		'shared/desktop-redirect',
		array(
			'back_url' => $back,
		)
	);
}



/**
 * Build avatar URL (portal profile, Gravatar) and fallback initials for inbox thread rows.
 *
 * @param string $sender_name  sender_name post meta.
 * @param string $sender_email sender_email post meta.
 * @return array{avatar_url: string, avatar_initials: string}
 */
function mankai_mobile_inbox_thread_row_avatar( $sender_name, $sender_email ) {
	$sender_name  = trim( (string) $sender_name );
	$sender_email = sanitize_email( (string) $sender_email );

	$initials = '';
	if ( $sender_name !== '' ) {
		$parts = preg_split( '/\s+/u', $sender_name );
		if ( is_array( $parts ) && count( $parts ) >= 2 ) {
			$first    = (string) ( $parts[0] ?? '' );
			$last     = (string) ( $parts[ count( $parts ) - 1 ] ?? '' );
			$initials = mb_strtoupper( mb_substr( $first, 0, 1 ) . mb_substr( $last, 0, 1 ) );
		} else {
			$initials = mb_strtoupper( mb_substr( $sender_name, 0, 2 ) );
		}
	} elseif ( is_email( $sender_email ) ) {
		$local    = (string) preg_replace( '/@.+$/', '', $sender_email );
		$initials = $local !== '' ? mb_strtoupper( mb_substr( $local, 0, 2 ) ) : '';
	}
	if ( $initials === '' ) {
		$initials = '?';
	}
	if ( mb_strlen( $initials ) > 2 ) {
		$initials = mb_substr( $initials, 0, 2 );
	}

	$avatar_url = '';
	if ( is_email( $sender_email ) ) {
		$user = get_user_by( 'email', $sender_email );
		if ( $user instanceof WP_User && function_exists( 'mankai_portal_get_user_profile_picture_url' ) ) {
			$custom = (string) mankai_portal_get_user_profile_picture_url( $user->ID );
			if ( $custom !== '' ) {
				$avatar_url = $custom;
			}
		}
	}

	return array(
		'avatar_url'      => $avatar_url,
		'avatar_initials' => $initials,
	);
}

/**
 * Mobile thread URL (always communications + conversation query, never desktop path).
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_mobile_communications_thread_url( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url( 'communications', array( 'cp_surface' => 'mobile' ) )
			: add_query_arg(
				array(
					'page'       => 'mankai-crm-menu-communications',
					'cp_surface' => 'mobile',
				),
				admin_url( 'admin.php' )
			);
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url(
			'communications',
			array(
				'conversation' => $conversation_id,
				'cp_surface'   => 'mobile',
			)
		);
	}
	return add_query_arg(
		array(
			'page'         => 'mankai-crm-menu-communications',
			'conversation' => $conversation_id,
			'cp_surface'   => 'mobile',
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Conversation ID from `conversations/{id}` route slug.
 *
 * @param string $route_slug Raw route.
 * @return int
 */
function mankai_mobile_conversations_route_id( $route_slug ) {
	$parts = array_values( array_filter( array_map( 'trim', explode( '/', trim( (string) $route_slug, '/' ) ) ) ) );
	if ( 'conversations' !== ( $parts[0] ?? '' ) || ! isset( $parts[1] ) ) {
		return 0;
	}
	return ctype_digit( (string) $parts[1] ) ? absint( $parts[1] ) : 0;
}

/**
 * Returns the staff communications bucket from the request.
 *
 * Reads the bucket query argument, falls back to the legacy inbox and filter arguments when it is empty, and normalizes the result to the desktop workspace bucket keys when the conversations helper is loaded.
 *
 * @return string
 */
function mankai_mobile_communications_bucket() {
	$bucket = mankai_request_get_key( 'bucket' );
	if ( '' === $bucket ) {
		$legacy_inbox  = mankai_request_get_key( 'inbox' );
		$legacy_filter = mankai_request_get_key( 'filter' );
		if ( 'waiting' === $legacy_inbox ) {
			$bucket = 'waiting';
		} elseif ( in_array( $legacy_inbox, array( 'needs_team', 'needs_reply' ), true ) ) {
			$bucket = 'needs_reply';
		} elseif ( 'closed' === $legacy_filter ) {
			$bucket = 'closed';
		}
	}
	if ( function_exists( 'mankai_conv_staff_bucket_normalize' ) ) {
		return mankai_conv_staff_bucket_normalize( $bucket );
	}
	return '' !== $bucket ? $bucket : 'all';
}

/**
 * Builds mobile communications data for the list, a conversation, or compose.
 *
 * @param string $route_slug   Raw mkportal route.
 * @param array  $route_config Resolved route config.
 * @return array<string, mixed>
 */
function mankai_mobile_data_communications( $route_slug, $route_config ) {
	unset( $route_config );

	if ( ! current_user_can( 'manage_options' ) ) {
		return array(
			'route_slug' => 'communications',
		);
	}

	$has_conversations = function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready();

	if ( ! $has_conversations ) {
		return array(
			'route_slug' => 'communications',
		);
	}

	$resolved  = mankai_mobile_resolve_view( 'communications' );
	$view      = $resolved['view'];
	$eid       = (int) $resolved['entity_id'];
	$route_cid = function_exists( 'mankai_mobile_conversations_route_id' ) ? mankai_mobile_conversations_route_id( $route_slug ) : 0;
	if ( $route_cid > 0 ) {
		$view = 'conversation';
		$eid  = $route_cid;
	}

	$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	$mobile_hub = $use_portal
		? mankai_admin_portal_url( 'communications', array( 'cp_surface' => 'mobile' ) )
		: add_query_arg(
			array(
				'page'       => 'mankai-crm-menu-communications',
				'cp_surface' => 'mobile',
			),
			admin_url( 'admin.php' )
		);

	$ajax_url       = admin_url( 'admin-ajax.php' );
	$compose_nonce  = wp_create_nonce( 'mankai_comm_compose' );
	$pipeline_nonce = wp_create_nonce( 'mankai_comm_pipeline' );

	if ( 'compose' === $view ) {
		return mankai_mobile_communications_compose_data( $mobile_hub, $ajax_url, $compose_nonce );
	}

	/* ── Conversation detail ── */
	if ( 'conversation' === $view && $eid > 0 ) {
		return mankai_mobile_communications_conversation_data( $eid, $mobile_hub, $ajax_url, $pipeline_nonce );
	}

	/* ── List (default): query conversations ── */
	return mankai_mobile_communications_list_data( $mobile_hub, $ajax_url, $compose_nonce );
}

/**
 * Whether mobile compose has a live endpoint to post to.
 *
 * Audit B4-01. The mobile compose form posts mankai_comm_compose_new, which no
 * longer has a handler. Rather than delete a complete, styled UI, every entry
 * point asks this first, so the feature returns the moment the handler is
 * registered again - by the conversations work in progress or anything else -
 * with no further edit here.
 *
 * @return bool
 */
function mankai_mobile_communications_compose_available() {
	return function_exists( 'has_action' ) && (bool) has_action( 'wp_ajax_mankai_comm_compose_new' );
}

/**
 * Renders the mobile communications screen from prepared view data.
 *
 * @param string $route_slug Raw mkportal route.
 * @param array  $data       Output of {@see mankai_mobile_data_communications}.
 * @return void
 */
function mankai_mobile_render_communications( $route_slug, $data ) {
	unset( $route_slug );

	if ( ! empty( $data['missing_thread'] ) ) {
		$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
		$target     = $use_portal
			? mankai_admin_portal_url( 'communications', array( 'cp_surface' => 'mobile' ) )
			: add_query_arg(
				array(
					'page'       => 'mankai-crm-menu-communications',
					'cp_surface' => 'mobile',
				),
				admin_url( 'admin.php' )
			);
		wp_safe_redirect( $target );
		exit;
	}

	/*
	 * Audit B4-01. The compose form posts the AJAX action mankai_comm_compose_new,
	 * which is registered NOWHERE - it went with the inbox feature whose
	 * directory (src/features/inbox/) is now empty. Both this view and the
	 * compose card inside inbox/list are reachable through the registry, so a
	 * staff member composing from mobile got a silent failure: no handler, no
	 * error, admin-ajax returning 0.
	 *
	 * Gated on the handler actually existing rather than deleting the UI. The
	 * partial and its styling are complete and correct; only the endpoint is
	 * missing, and a concurrent session is building staff compose right now. A
	 * has_action() check means this lights up by itself the moment that handler
	 * registers, and states the truth until then instead of failing silently.
	 */
	if ( isset( $data['view'] ) && 'compose' === $data['view'] ) {
		if ( mankai_mobile_communications_compose_available() ) {
			mankai_mobile_partial( 'inbox/compose', $data );
		} else {
			mankai_mobile_partial( 'inbox/list', $data );
		}
		return;
	}

	if ( isset( $data['view'] ) && 'list' === $data['view'] ) {
		mankai_mobile_partial( 'inbox/list', $data );
		return;
	}

	if ( isset( $data['view'] ) && 'conversation' === $data['view'] ) {
		$cid = isset( $data['conversation_id'] ) ? absint( $data['conversation_id'] ) : 0;
		if ( $cid && function_exists( 'mankai_conv_staff_workspace_enqueue' ) ) {
			mankai_conv_staff_workspace_enqueue( $cid );
		}
		mankai_mobile_partial( 'inbox/thread', $data );
		return;
	}

	$back = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'communications', array( 'cp_surface' => 'mobile' ) ) : '';
	mankai_mobile_partial(
		'shared/desktop-redirect',
		array(
			'back_url' => $back,
		)
	);
}

/**
 * Expand {@see mankai_cal_get_all_events()} rows into per-day buckets (multi-day blocked spans each day).
 *
 * @param array  $events      Raw events from mankai_cal_get_all_events().
 * @param string $range_start Y-m-d inclusive.
 * @param string $range_end   Y-m-d inclusive.
 * @return array<string, array<int, array<string, mixed>>>
 */
function mankai_mobile_calendar_group_events_by_day( array $events, $range_start, $range_end ) {
	$range_start = (string) $range_start;
	$range_end   = (string) $range_end;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $range_start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $range_end ) ) {
		return array();
	}

	$by_day = array();
	try {
		$cursor = new DateTimeImmutable( $range_start . ' 12:00:00', wp_timezone() );
		$last   = new DateTimeImmutable( $range_end . ' 12:00:00', wp_timezone() );
		while ( $cursor <= $last ) {
			$by_day[ $cursor->format( 'Y-m-d' ) ] = array();
			$cursor                               = $cursor->modify( '+1 day' );
		}
	} catch ( Exception $e ) {
		return array();
	}

	foreach ( $events as $ev ) {
		if ( ! is_array( $ev ) ) {
			continue;
		}
		$type = (string) ( $ev['type'] ?? '' );
		if ( 'blocked' === $type ) {
			$sd = (string) ( $ev['date'] ?? '' );
			$ed = isset( $ev['end_date'] ) ? (string) $ev['end_date'] : $sd;
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sd ) ) {
				continue;
			}
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ed ) ) {
				$ed = $sd;
			}
			try {
				$d     = new DateTimeImmutable( $sd . ' 12:00:00', wp_timezone() );
				$d_end = new DateTimeImmutable( $ed . ' 12:00:00', wp_timezone() );
			} catch ( Exception $e ) {
				continue;
			}
			// A one-off timed block over several dates carries day_windows
			// (mankai_cal_blocked_row_day_windows()): each day shows its own part of the
			// stretch, a day it closes outright reads as all day, and a day it leaves
			// open (null: a last day ending at 00:00) is left out.
			$windows = isset( $ev['day_windows'] ) && is_array( $ev['day_windows'] ) ? $ev['day_windows'] : array();
			while ( $d <= $d_end ) {
				$key = $d->format( 'Y-m-d' );
				$d   = $d->modify( '+1 day' );
				if ( ! isset( $by_day[ $key ] ) ) {
					continue;
				}
				$copy                  = $ev;
				$copy['_display_date'] = $key;
				if ( array_key_exists( $key, $windows ) ) {
					$win = $windows[ $key ];
					if ( ! is_array( $win ) || ! isset( $win[0], $win[1] ) ) {
						continue;
					}
					$win_s = max( 0, (int) $win[0] );
					$win_e = min( 24 * 60, (int) $win[1] );
					if ( $win_s <= 0 && $win_e >= 24 * 60 ) {
						$copy['all_day']    = true;
						$copy['start_time'] = '';
						$copy['end_time']   = '';
					} else {
						$copy['start_time'] = sprintf( '%02d:%02d', intdiv( $win_s, 60 ), $win_s % 60 );
						$copy['end_time']   = sprintf( '%02d:%02d', intdiv( $win_e, 60 ) % 24, $win_e % 60 );
					}
				}
				$by_day[ $key ][] = $copy;
			}
		} else {
			$d = (string) ( $ev['date'] ?? '' );
			if ( isset( $by_day[ $d ] ) ) {
				$by_day[ $d ][] = $ev;
			}
		}
	}

	foreach ( $by_day as $dk => $rows ) {
		usort(
			$by_day[ $dk ],
			static function ( $a, $b ) {
				$ta = function_exists( 'mankai_cal_time_to_minutes' )
					? mankai_cal_time_to_minutes( (string) ( is_array( $a ) ? ( $a['start_time'] ?? '00:00' ) : '00:00' ) )
					: 0;
				$tb = function_exists( 'mankai_cal_time_to_minutes' )
					? mankai_cal_time_to_minutes( (string) ( is_array( $b ) ? ( $b['start_time'] ?? '00:00' ) : '00:00' ) )
					: 0;
				return $ta <=> $tb;
			}
		);
	}

	return $by_day;
}

/**
 * Human-readable time / range for a calendar event row.
 *
 * @param array<string, mixed> $ev Event row.
 * @return string
 */
function mankai_mobile_calendar_format_event_time( array $ev ) {
	$type = (string) ( $ev['type'] ?? '' );
	if ( 'blocked' === $type && ! empty( $ev['all_day'] ) ) {
		return __( 'All day', 'mankai-crm' );
	}
	$start = (string) ( $ev['start_time'] ?? '09:00' );
	if ( ! preg_match( '/^\d{1,2}:\d{2}/', $start ) ) {
		$start = '09:00';
	}
	$end = (string) ( $ev['end_time'] ?? '' );
	if ( 'blocked' === $type && empty( $ev['all_day'] ) && $end && preg_match( '/^\d{1,2}:\d{2}/', $end ) ) {
		return mankai_mobile_calendar_format_hhmm_pair( $start, $end );
	}
	if ( 'blocked' === $type ) {
		return __( 'All day', 'mankai-crm' );
	}
	if ( $end && preg_match( '/^\d{1,2}:\d{2}/', $end ) ) {
		return mankai_mobile_calendar_format_hhmm_pair( $start, $end );
	}
	return mankai_mobile_calendar_format_hhmm( $start );
}

/**
 * Formats an HH:MM time with the site time format.
 *
 * @param string $hhmm HH:MM.
 * @return string
 */
function mankai_mobile_calendar_format_hhmm( $hhmm ) {
	$hhmm = (string) $hhmm;
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $hhmm, $m ) ) {
		return $hhmm;
	}
	$h = max( 0, min( 23, (int) $m[1] ) );
	$i = max( 0, min( 59, (int) $m[2] ) );
	try {
		$dt = new DateTimeImmutable(
			sprintf( '2000-01-01 %02d:%02d:00', $h, $i ),
			wp_timezone()
		);
		return mankai_portal_client_date( 'time', $dt->getTimestamp() );
	} catch ( Exception $e ) {
		return $hhmm;
	}
}

/**
 * Formats a start and end HH:MM pair as a time range.
 *
 * @param string $a HH:MM.
 * @param string $b HH:MM.
 * @return string
 */
function mankai_mobile_calendar_format_hhmm_pair( $a, $b ) {
	return mankai_mobile_calendar_format_hhmm( $a ) . ' - ' . mankai_mobile_calendar_format_hhmm( $b );
}

/**
 * Build one agenda row for templates.
 *
 * @param array<string, mixed> $ev         Event from {@see mankai_cal_get_all_events()}.
 * @param bool                 $use_portal Whether MkPortal URLs are available.
 * @return array<string, mixed>
 */
function mankai_mobile_calendar_build_agenda_row( array $ev, $use_portal ) {
	$type  = (string) ( $ev['type'] ?? '' );
	$title = (string) ( $ev['title'] ?? '' );
	if ( 'session' === $type ) {
		$sl = (string) ( $ev['session_type_label'] ?? '' );
		if ( $sl ) {
			$title = $title ? $title . ' - ' . $sl : $sl;
		}
	}
	if ( 'blocked' === $type && '' === trim( $title ) ) {
		$title = __( 'Blocked', 'mankai-crm' );
	}

	$time_label = mankai_mobile_calendar_format_event_time( $ev );

	$client = '';
	if ( 'session' === $type ) {
		$client = (string) ( $ev['client_name'] ?? '' );
	} elseif ( 'lead' === $type ) {
		$client = (string) ( $ev['client_name'] ?? '' );
	}

	$row_url = '';
	if ( 'session' === $type && ! empty( $ev['id'] ) ) {
		$sid = absint( $ev['id'] );
		if ( $sid && $use_portal && function_exists( 'mankai_admin_portal_url' ) ) {
			$row_url = mankai_admin_portal_url(
				'sessions',
				array(
					'cp_session_id' => $sid,
					'cp_surface'    => 'mobile',
				)
			);
		}
	} elseif ( 'lead' === $type && ! empty( $ev['id'] ) ) {
		$lid = absint( $ev['id'] );
		if ( $lid && $use_portal && function_exists( 'mankai_admin_portal_url' ) ) {
			$row_url = mankai_admin_portal_url(
				'users',
				array(
					'cp_view_lead' => $lid,
					'cp_surface'   => 'mobile',
				)
			);
		}
	}

	$date_ymd = (string) ( $ev['date'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_ymd ) ) {
		$date_ymd = '';
	}

	return array(
		'type'           => $type,
		'title'          => $title,
		'date_ymd'       => $date_ymd,
		'time_label'     => $time_label,
		'client'         => $client,
		'row_url'        => $row_url,
		'blocked_reason' => (string) ( $ev['reason'] ?? '' ),
		'block'          => 'blocked' === $type ? mankai_mobile_calendar_block_fields( $ev ) : array(),
	);
}

/**
 * Builds the mobile calendar month grid and agenda.
 *
 * @param string $route_slug   Raw mkportal route.
 * @param array  $route_config Resolved route config.
 * @return array<string, mixed>
 */
function mankai_mobile_data_calendar( $route_slug, $route_config ) {
	unset( $route_slug, $route_config );

	if ( ! current_user_can( 'manage_options' ) ) {
		return array(
			'route_slug' => 'calendar',
		);
	}

	if ( ! function_exists( 'mankai_cal_get_all_events' ) || ! function_exists( 'mankai_cal_maybe_create_tables' ) ) {
		return array(
			'route_slug' => 'calendar',
		);
	}

	mankai_cal_maybe_create_tables();

	$today = current_time( 'Y-m-d' );
	$tz    = wp_timezone();
	try {
		$today_dt = new DateTimeImmutable( $today . ' 12:00:00', $tz );
	} catch ( Exception $e ) {
		return array(
			'route_slug' => 'calendar',
		);
	}

	$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	// Month view data - events for the visible grid (dots + day overlay).
	$month_view = mankai_mobile_calendar_month_view( $today_dt, $tz, $use_portal );
	$month_data = $month_view['month_data'];

	$is_ph = function_exists( 'mankai_mobile_calendar_create_uses_session' ) && mankai_mobile_calendar_create_uses_session();

	$day_groups = mankai_mobile_calendar_day_groups( $month_view['by_day'], $use_portal );

	return array(
		'view'        => 'agenda',
		'route_slug'  => 'calendar',
		'title'       => __( 'Calendar', 'mankai-crm' ),
		'today_ymd'   => $today,
		'day_groups'  => $day_groups,
		'month_data'  => $month_data,
		'sessions_on' => (bool) $is_ph,
	);
}

/**
 * Renders the mobile calendar agenda, or a desktop redirect for other views.
 *
 * @param string $route_slug Raw mkportal route.
 * @param array  $data       Output of {@see mankai_mobile_data_calendar}.
 */
function mankai_mobile_render_calendar( $route_slug, $data ) {
	unset( $route_slug );

	if ( isset( $data['view'] ) && 'agenda' === $data['view'] ) {
		mankai_mobile_partial( 'calendar/index', $data );
		return;
	}

	$back = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'calendar', array( 'cp_surface' => 'mobile' ) ) : '';
	mankai_mobile_partial(
		'shared/desktop-redirect',
		array(
			'back_url' => $back,
		)
	);
}

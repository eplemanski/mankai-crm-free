<?php
/**
 * The Overview's To do card, follow-ups: galleries to create or deliver (and ones about to close), quotes that
 * still wait after the automatic nudge, leads going cold, and the one-time offer to let payment reminders go out on
 * their own. Each is a source of the card (overview-todo.php), so the card, Today's Tasks and the badge count them as one.
 *
 * Like the session sources (overview-todo-sessions.php) they leave out what the system already does: a quote is a
 * task only after the automatic follow-up has gone (or is switched off), and a gallery the client still has to pick
 * from is theirs to finish, not the studio's. The read is kept ten minutes with the other kept parts of the card.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Days after a shoot with no gallery before the deck asks for one.
 *
 * @return int
 */
function mankai_dashboard_overview_todo_gallery_wait_days() {
	return max( 1, (int) apply_filters( 'mankai_dashboard_overview_todo_gallery_wait_days', 7 ) );
}

/**
 * Whether the studio uses galleries.
 *
 * @return bool
 */
function mankai_dashboard_overview_todo_galleries_on() {
	if ( ! defined( 'MANKAI_PORTAL_GALLERY_CPT' ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_shell_command_work_modules' ) ) {
		return true;
	}
	$modules = mankai_shell_command_work_modules();
	return ! empty( $modules['galleries'] );
}

/**
 * Sessions whose shoot is done and that have no gallery yet, the oldest first.
 *
 * @param int $now Unix time.
 * @return array<int,array<string,mixed>> id, who, name, date (Unix time of the shoot).
 */
function mankai_dashboard_overview_todo_gallery_create_data( $now ) {
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only; sessions whose shoot is done and that have no gallery.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the status and missing-gallery tests the list needs.
				'relation' => 'AND',
				array(
					'key'     => 'mankai_session_status',
					'value'   => mankai_portal_session_status_query_values( 'shoot_completed' ),
					'compare' => 'IN',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_gallery_id',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => 'mankai_gallery_id',
						'value' => '',
					),
					array(
						'key'   => 'mankai_gallery_id',
						'value' => '0',
					),
				),
			),
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$span = mankai_dashboard_overview_todo_session_span( (int) $id );
		if ( $span['start'] < 1 || $now - $span['start'] < mankai_dashboard_overview_todo_gallery_wait_days() * DAY_IN_SECONDS ) {
			continue;
		}
		$out[] = array(
			'id'   => (int) $id,
			'who'  => mankai_dashboard_overview_todo_client_first( (int) get_post_meta( $id, 'mankai_client_user_id', true ) ),
			'name' => (string) get_the_title( $id ),
			'date' => $span['start'],
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['date'] <=> $b['date'];
		}
	);
	return $out;
}

/**
 * Published galleries that are ready to deliver (nothing blocks it: the client's picks are in when they were
 * asked for, and there is something in it), the one waiting longest first.
 *
 * @param int $now Unix time.
 * @return array<int,array<string,mixed>> id, session, who, name, since.
 */
function mankai_dashboard_overview_todo_gallery_deliver_data( $now ) {
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- published galleries only.
				array(
					'key'   => 'mankai_gallery_status',
					'value' => 'published',
				),
			),
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		if ( (string) get_post_meta( $id, 'mankai_delivered_at', true ) !== '' || ! function_exists( 'mankai_portal_gallery_staff_deliver_block_reason' ) || true !== mankai_portal_gallery_staff_deliver_block_reason( (int) $id, 'keep' ) ) {
			continue;
		}
		$since = (int) strtotime( (string) get_post_meta( $id, 'mankai_published_at', true ) );
		$since = $since > 0 ? $since : (int) get_post_timestamp( (int) $id );
		if ( $now - $since < 3 * DAY_IN_SECONDS ) {
			continue;
		}
		$out[] = array(
			'id'      => (int) $id,
			'session' => absint( get_post_meta( $id, 'mankai_session_id', true ) ),
			'who'     => mankai_dashboard_overview_todo_client_first( (int) get_post_meta( $id, 'mankai_client_user_id', true ) ),
			'name'    => (string) get_the_title( $id ),
			'since'   => $since,
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['since'] <=> $b['since'];
		}
	);
	return $out;
}

/**
 * Delivered galleries whose closing date is within the next week, the soonest first.
 *
 * @param int $now Unix time.
 * @return array<int,array<string,mixed>> id, who, name, expiry (Y-m-d), days.
 */
function mankai_dashboard_overview_todo_gallery_expiry_data( $now ) {
	$today = wp_date( 'Y-m-d', (int) $now );
	$ids   = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_GALLERY_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- delivered galleries that close this week.
				'relation' => 'AND',
				array(
					'key'   => 'mankai_gallery_status',
					'value' => 'delivered',
				),
				array(
					'key'     => 'mankai_expiry_date',
					'value'   => array( $today, wp_date( 'Y-m-d', (int) $now + ( 7 * DAY_IN_SECONDS ) ) ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
			),
		)
	);
	$out   = array();
	foreach ( $ids as $id ) {
		$expiry = (string) get_post_meta( $id, 'mankai_expiry_date', true );
		$days   = (int) round( ( strtotime( $expiry . ' 00:00:00 UTC' ) - strtotime( $today . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
		$out[]  = array(
			'id'     => (int) $id,
			'who'    => mankai_dashboard_overview_todo_client_first( (int) get_post_meta( $id, 'mankai_client_user_id', true ) ),
			'name'   => (string) get_the_title( $id ),
			'expiry' => $expiry,
			'days'   => max( 0, $days ),
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['days'] <=> $b['days'];
		}
	);
	return $out;
}

/**
 * Sent quotes the client has not answered 7 days on, after the automatic follow-up went (or when it is switched
 * off), the one waiting longest first.
 *
 * @param int $now Unix time.
 * @return array<int,array<string,mixed>> id, who, name, total, cur, sent, auto (when the automatic one went, 0 if none).
 */
function mankai_dashboard_overview_todo_quotes_waiting_data( $now ) {
	if ( ! function_exists( 'mankai_quote_workspace_snapshot' ) ) {
		return array();
	}
	$auto_on = true;
	if ( function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		$config  = mankai_portal_email_events_get_event_config( 'quote_follow_up' );
		$auto_on = ! empty( $config['enabled'] );
	}
	$out = array();
	foreach ( (array) ( mankai_quote_workspace_snapshot()['records'] ?? array() ) as $rec ) {
		if ( 'sent' !== ( $rec['st'] ?? '' ) || (int) $rec['sent'] < 1 || $now - (int) $rec['sent'] < 7 * DAY_IN_SECONDS ) {
			continue;
		}
		// A quote that cannot go out again (its valid-until date has passed, or the client has no address) is not waiting for an
		// answer: it needs the studio to change it, not a nudge.
		$quote = function_exists( 'mankai_quote_get' ) ? mankai_quote_get( (int) $rec['id'] ) : null;
		if ( ! is_array( $quote ) || ( function_exists( 'mankai_quote_send_blocker' ) && mankai_quote_send_blocker( $quote ) ) ) {
			continue;
		}
		$auto = function_exists( 'mankai_portal_obligation_last_sent' ) ? (int) mankai_portal_obligation_last_sent( 'quote', (int) $rec['id'], 'quote:' . (int) $rec['id'] ) : 0;
		if ( $auto_on && $auto < 1 ) {
			continue; // The automatic nudge has not gone yet: it will.
		}
		$out[] = array(
			'id'    => (int) $rec['id'],
			'who'   => '' !== (string) $rec['cn'] ? (string) $rec['cn'] : (string) $rec['ce'],
			'name'  => (string) $rec['n'],
			'total' => (float) $rec['tot'],
			'cur'   => (string) $rec['cur'],
			'sent'  => (int) $rec['sent'],
			'auto'  => $auto,
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a['sent'] <=> $b['sent'];
		}
	);
	return $out;
}

/**
 * Leads past the first reply that have been quiet 7 days or more, the quietest first.
 *
 * @return array<int,array<string,mixed>> id, who, status, idle (days).
 */
function mankai_dashboard_overview_todo_leads_cold_data() {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return array();
	}
	$posts = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_LEAD_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the two stages a lead can go cold in.
				array(
					'key'     => 'mankai_lead_status',
					'value'   => array( 'contacted', 'qualified' ),
					'compare' => 'IN',
				),
			),
		)
	);
	$out   = array();
	foreach ( $posts as $lead ) {
		$idle = function_exists( 'mankai_crm_ux_lead_idle_days' ) ? (int) mankai_crm_ux_lead_idle_days( array( '_post_id' => $lead->ID ) ) : 0;
		if ( $idle < 7 ) {
			continue;
		}
		$name  = trim( (string) $lead->post_title );
		$name  = '' !== $name ? $name : trim( (string) get_post_meta( $lead->ID, 'mankai_client_email', true ) );
		$out[] = array(
			'id'     => (int) $lead->ID,
			'who'    => $name,
			'status' => (string) get_post_meta( $lead->ID, 'mankai_lead_status', true ),
			'idle'   => $idle,
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $b['idle'] <=> $a['idle'];
		}
	);
	return $out;
}

/**
 * The follow-up parts of the card, kept ten minutes.
 *
 * @param int $now Unix time.
 * @return array<string,mixed> day, create, deliver, expiry, quotes, leads.
 */
function mankai_dashboard_overview_todo_followups_kept( $now = 0 ) {
	$now    = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$day    = wp_date( 'Y-m-d', $now );
	$cached = get_transient( 'mankai_dash_todo_follow_v1' );
	if ( is_array( $cached ) && ( $cached['day'] ?? '' ) === $day && isset( $cached['create'], $cached['deliver'], $cached['expiry'], $cached['quotes'], $cached['leads'] ) && mankai_dashboard_overview_todo_cache_lang_ok( $cached ) ) {
		return $cached;
	}
	$galleries = mankai_dashboard_overview_todo_galleries_on();
	$data      = array(
		'lang'    => mankai_dashboard_overview_todo_cache_lang(),
		'day'     => $day,
		'create'  => $galleries && mankai_dashboard_overview_todo_sessions_on() ? mankai_dashboard_overview_todo_gallery_create_data( $now ) : array(),
		'deliver' => $galleries ? mankai_dashboard_overview_todo_gallery_deliver_data( $now ) : array(),
		'expiry'  => $galleries ? mankai_dashboard_overview_todo_gallery_expiry_data( $now ) : array(),
		'quotes'  => mankai_dashboard_overview_todo_quotes_waiting_data( $now ),
		'leads'   => mankai_dashboard_overview_todo_leads_cold_data(),
	);
	set_transient( 'mankai_dash_todo_follow_v1', $data, 10 * MINUTE_IN_SECONDS );
	return $data;
}

/**
 * Galleries: ones to deliver, shoots with no gallery yet, and galleries that close within the week.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix time for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_galleries( $limit = 5, $now = 0 ) {
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$data = mankai_dashboard_overview_todo_followups_kept( $now );
	$rows = array();
	foreach ( $data['deliver'] as $rec ) {
		$rows[] = array(
			'id'          => 'gal_deliver_' . $rec['id'],
			'entity_type' => 'gallery',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'image',
			'tone'        => 'rose',
			/* translators: %s: the client's first name */
			'title'       => sprintf( __( 'Deliver the gallery for %s', 'mankai-crm' ), $rec['who'] ),
			'sub'         => $rec['name'],
			'pill'        => mankai_dashboard_overview_todo_age_pill( $rec['since'], $now, 'waiting' ),
			'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $rec['id'] ) ) : '',
		);
	}
	foreach ( $data['create'] as $rec ) {
		$rows[] = array(
			'id'          => 'gal_create_' . $rec['id'],
			'entity_type' => 'session',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'image',
			'tone'        => 'rose',
			/* translators: %s: the client's first name */
			'title'       => sprintf( __( 'Create the gallery for %s', 'mankai-crm' ), $rec['who'] ),
			'sub'         => $rec['name'],
			'pill'        => mankai_dashboard_overview_todo_age_pill( $rec['date'], $now, 'ago' ),
			'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'galleries' ) : '',
		);
	}
	foreach ( $data['expiry'] as $rec ) {
		$rows[] = array(
			'id'          => 'gal_expiry_' . $rec['id'],
			'entity_type' => 'gallery',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'clock',
			'tone'        => 'amber',
			/* translators: %s: the client's first name */
			'title'       => sprintf( __( 'Gallery access ends soon for %s', 'mankai-crm' ), $rec['who'] ),
			'sub'         => $rec['name'],
			'pill'        => array( $rec['days'] <= 1 ? 'red' : 'amber', 0 === $rec['days'] ? __( 'Ends today', 'mankai-crm' ) : sprintf( /* translators: %d: days left */ _n( '%d day left', '%d days left', $rec['days'], 'mankai-crm' ), $rec['days'] ) ),
			'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $rec['id'] ) ) : '',
		);
	}
	if ( ! $rows ) {
		return array();
	}
	return array(
		'key'      => 'gallery',
		'label'    => __( 'Galleries', 'mankai-crm' ),
		'count'    => count( $rows ),
		'rows'     => array_slice( $rows, 0, max( 1, (int) $limit ) ),
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'galleries' ) : '',
	);
}

/**
 * Quotes that still wait after the automatic follow-up.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix time for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_quote_waiting( $limit = 5, $now = 0 ) {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return array();
	}
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$data = mankai_dashboard_overview_todo_followups_kept( $now )['quotes'];
	if ( ! $data ) {
		return array();
	}
	$rows = array();
	foreach ( array_slice( $data, 0, max( 1, (int) $limit ) ) as $rec ) {
		$first  = '' !== $rec['who'] ? (string) strtok( $rec['who'], ' ' ) : __( 'The client', 'mankai-crm' );
		$rows[] = array(
			'id'          => 'quote_wait_' . $rec['id'],
			'entity_type' => 'quote',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'file',
			'tone'        => 'teal',
			/* translators: %s: the client's first name */
			'title'       => sprintf( __( '%s has not answered the quote', 'mankai-crm' ), $first ),
			'sub'         => $rec['name'] . ' · ' . mankai_dashboard_overview_todo_money( $rec['total'], $rec['cur'] ),
			'pill'        => mankai_dashboard_overview_todo_age_pill( $rec['sent'], $now, 'ago' ),
			'url'         => function_exists( 'mankai_workspace_url' ) && function_exists( 'mankai_quote_workspace_provider_min' ) ? mankai_workspace_url( mankai_quote_workspace_provider_min(), array( 'cp_quote_id' => $rec['id'] ) ) : '',
		);
	}
	return array(
		'key'      => 'quote_waiting',
		'label'    => __( 'Quotes waiting', 'mankai-crm' ),
		'count'    => count( $data ),
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'quotes', array( 'cp_filter_status' => 'sent' ) ) : '',
	);
}

/**
 * Leads going cold.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix time for now (unused; leads go by days idle).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_lead_cold( $limit = 5, $now = 0 ) {
	unset( $now );
	$data = mankai_dashboard_overview_todo_followups_kept()['leads'];
	if ( ! $data ) {
		return array();
	}
	$rows = array();
	foreach ( array_slice( $data, 0, max( 1, (int) $limit ) ) as $rec ) {
		$first  = '' !== $rec['who'] ? (string) strtok( $rec['who'], ' ' ) : __( 'A lead', 'mankai-crm' );
		$rows[] = array(
			'id'          => 'lead_cold_' . $rec['id'],
			'entity_type' => 'lead',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'userplus',
			'tone'        => 'violet',
			/* translators: %s: the lead's first name */
			'title'       => sprintf( __( '%s has gone quiet', 'mankai-crm' ), $first ),
			/* translators: %d: days without activity */
			'sub'         => sprintf( _n( 'No activity for %d day', 'No activity for %d days', $rec['idle'], 'mankai-crm' ), $rec['idle'] ),
			'pill'        => array( $rec['idle'] >= 14 ? 'red' : 'amber', 'qualified' === $rec['status'] ? __( 'Qualified', 'mankai-crm' ) : __( 'Contacted', 'mankai-crm' ) ),
			'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'leads', array( 'cp_view_lead' => $rec['id'] ) ) : '',
		);
	}
	return array(
		'key'      => 'lead_cold',
		'label'    => __( 'Leads going cold', 'mankai-crm' ),
		'count'    => count( $data ),
		'rows'     => $rows,
		'more_url' => '',
	);
}

/**
 * The one-time offer to let payment reminders go out on their own, while they are off. Whoever manages the money
 * only; a studio that was set up with them off is never switched on without asking (owner decision, 2026-11-03).
 * Removing it from the list is how the studio says no.
 *
 * @param int $limit Rows to bring (unused: there is one).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_offers( $limit = 5 ) {
	unset( $limit );
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() || ! function_exists( 'mankai_portal_pay_reminders_offer_due' ) || ! mankai_portal_pay_reminders_offer_due() ) {
		return array();
	}
	return array(
		'key'      => 'offers',
		'label'    => __( 'Suggestions', 'mankai-crm' ),
		'count'    => 1,
		'rows'     => array(
			array(
				'id'          => 'pay_auto_offer',
				'entity_type' => 'setting',
				'entity_id'   => 0,
				'who'         => '',
				'icon'        => 'bell',
				'tone'        => 'green',
				'title'       => __( 'Let payment reminders go out on their own', 'mankai-crm' ),
				'sub'         => __( 'Right now you send every payment reminder yourself.', 'mankai-crm' ),
				'pill'        => array( 'blue', __( 'One time', 'mankai-crm' ) ),
				'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'settings' ) : '',
			),
		),
		'more_url' => '',
	);
}

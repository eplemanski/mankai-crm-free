<?php
/**
 * One-time cleanup of the "new inquiry" leads the New session wizard used to make (2026-11).
 *
 * Until 2026-11-03 every session staff made in the wizard for an address with no lead also made a lead in the
 * New stage, so Today's Tasks said "Reach out to <client>" for somebody who never wrote in, and the Money
 * review counted them as inquiries. The wizard no longer makes them (features/calendar/domain.php).
 *
 * This moves the ones it can prove it made to the trash, where WordPress keeps them for 30 days and they can be
 * restored. A lead counts only when all of this is true: it is still in the New stage, it holds nothing but the
 * name and address the wizard wrote (no form answers, source, notes, appointment, contract, quote link or any
 * other lead field), its name is its title, it is tied to an account whose address is its address, and a session
 * of that account was made within two minutes after the lead (the wizard makes the lead, then the session, in
 * one request). A lead that came from a form, a booking, the chat, the studio's own Add lead or an email always
 * has a source or answers, so none of those qualifies. Nothing else is touched and nothing is sent.
 *
 * It runs in batches from staff page loads and the automation cron until it has seen every lead, then latches.
 * What it moved is listed under System health.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the cleanup's progress and what it moved. */
if ( ! defined( 'MANKAI_PORTAL_SESSION_LEAD_REPAIR_OPTION' ) ) {
	define( 'MANKAI_PORTAL_SESSION_LEAD_REPAIR_OPTION', 'mankai_portal_staff_session_lead_repair_v1' );
}

/**
 * The cleanup's progress and what it moved.
 *
 * @return array{state:string,cursor:int,scanned:int,trashed:int[],finished:string}
 */
function mankai_portal_session_lead_repair_report() {
	$raw = get_option( MANKAI_PORTAL_SESSION_LEAD_REPAIR_OPTION, array() );
	return array_merge(
		array(
			'state'    => '',
			'cursor'   => 0,
			'scanned'  => 0,
			'trashed'  => array(),
			'finished' => '',
		),
		is_array( $raw ) ? $raw : array()
	);
}

/**
 * Whether a session of the account was made within two minutes after the lead.
 *
 * @param WP_Post $lead    The lead post.
 * @param int     $user_id The account the lead names.
 * @return bool
 */
function mankai_portal_session_lead_repair_has_session( $lead, $user_id ) {
	global $wpdb;
	$from = (int) strtotime( $lead->post_date_gmt . ' UTC' );
	$to   = gmdate( 'Y-m-d H:i:s', $from + 2 * MINUTE_IN_SECONDS );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time batched check by account and time.
	$found = $wpdb->get_var( $wpdb->prepare( "SELECT s.ID FROM {$wpdb->posts} s INNER JOIN {$wpdb->postmeta} m ON m.post_id = s.ID AND m.meta_key = 'mankai_client_user_id' AND m.meta_value = %s WHERE s.post_type = %s AND s.post_status <> 'auto-draft' AND s.post_date_gmt >= %s AND s.post_date_gmt <= %s LIMIT 1", (string) absint( $user_id ), MANKAI_PORTAL_SESSION_CPT, $lead->post_date_gmt, $to ) );
	return null !== $found;
}

/**
 * Whether this lead is one the wizard made and nothing since has given reason to keep (see the file's description).
 *
 * @param int $lead_id Lead post ID.
 * @return bool
 */
function mankai_portal_session_lead_repair_is_wizard_lead( $lead_id ) {
	$lead_id = absint( $lead_id );
	$post    = get_post( $lead_id );
	$lead    = mankai_fb_get_lead( $lead_id );
	if ( ! $post || 'publish' !== $post->post_status || ! $lead || 'new' !== (string) $lead['lead_status'] ) {
		return false;
	}
	$own = array( 'client_user_id', 'client_email', 'client_name', 'lead_status', 'created_at' );
	foreach ( MANKAI_LEAD_META_KEYS as $key => $type ) {
		if ( ! in_array( $key, $own, true ) && ! empty( $lead[ $key ] ) ) {
			return false;
		}
	}
	$user = $lead['client_user_id'] ? get_userdata( (int) $lead['client_user_id'] ) : false;
	if ( ! $user || '' === (string) $lead['client_email'] || strtolower( (string) $user->user_email ) !== strtolower( (string) $lead['client_email'] ) ) {
		return false;
	}
	return (string) $post->post_title === (string) $lead['client_name'] && mankai_portal_session_lead_repair_has_session( $post, (int) $user->ID );
}

/**
 * Clean up one batch of leads, oldest first, then latch when there are no more.
 *
 * @param int $limit Leads per batch.
 * @return array<string,mixed> The report after the batch.
 */
function mankai_portal_session_lead_repair_step( $limit = 50 ) {
	global $wpdb;
	$report = mankai_portal_session_lead_repair_report();
	if ( 'done' === $report['state'] ) {
		return $report;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time batched scan by ID.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", MANKAI_PORTAL_LEAD_CPT, absint( $report['cursor'] ), absint( $limit ) ) );
	foreach ( array_map( 'absint', (array) $ids ) as $id ) {
		++$report['scanned'];
		$report['cursor'] = $id;
		if ( mankai_portal_session_lead_repair_is_wizard_lead( $id ) && wp_trash_post( $id ) ) {
			$report['trashed'][] = $id;
		}
	}
	$report['state'] = count( (array) $ids ) < $limit ? 'done' : 'running';
	if ( 'done' === $report['state'] ) {
		$report['finished'] = current_time( 'mysql' );
	}
	update_option( MANKAI_PORTAL_SESSION_LEAD_REPAIR_OPTION, $report, false );
	return $report;
}

/**
 * Run a few batches, one runner at a time, until the cleanup is done: from a staff page load (one batch, so no
 * page waits long) or the automation cron (more).
 *
 * @return void
 */
function mankai_portal_session_lead_repair_maybe_run() {
	if ( 'done' === mankai_portal_session_lead_repair_report()['state'] || get_transient( 'mankai_portal_staff_session_lead_repair_lock' ) || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || ! function_exists( 'mankai_fb_get_lead' ) ) {
		return;
	}
	$cron = function_exists( 'wp_doing_cron' ) && wp_doing_cron();
	if ( ! $cron && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	set_transient( 'mankai_portal_staff_session_lead_repair_lock', 1, MINUTE_IN_SECONDS );
	for ( $i = $cron ? 20 : 1; $i > 0; $i-- ) {
		if ( 'done' === mankai_portal_session_lead_repair_step( 50 )['state'] ) {
			break;
		}
	}
	delete_transient( 'mankai_portal_staff_session_lead_repair_lock' );
	if ( function_exists( 'mankai_dashboard_overview_todo_cache_clear' ) ) {
		mankai_dashboard_overview_todo_cache_clear();
	}
}
add_action( 'admin_init', 'mankai_portal_session_lead_repair_maybe_run', 41 );
add_action( 'mankai_portal_automation_cron', 'mankai_portal_session_lead_repair_maybe_run', 47 );

/**
 * The cleanup's counts as System health shows them, each with its own singular or plural ("1 lead moved to the
 * trash, 3 leads checked").
 *
 * @param int $trashed Leads moved to the trash.
 * @param int $scanned Leads checked.
 * @return string
 */
function mankai_portal_session_lead_repair_counts( $trashed, $scanned ) {
	$trashed = absint( $trashed );
	$scanned = absint( $scanned );
	return sprintf(
		/* translators: 1: how many leads were moved to the trash, 2: how many leads were checked */
		__( '%1$s, %2$s', 'mankai-crm' ),
		/* translators: %d: number of leads moved to the trash */
		sprintf( _n( '%d lead moved to the trash', '%d leads moved to the trash', $trashed, 'mankai-crm' ), $trashed ),
		/* translators: %d: number of leads checked */
		sprintf( _n( '%d lead checked', '%d leads checked', $scanned, 'mankai-crm' ), $scanned )
	);
}

/**
 * The cleanup's row under System health: what it moved to the trash, by lead.
 *
 * @param array<int,array<string,string>> $checks Health check rows.
 * @return array<int,array<string,string>>
 */
function mankai_portal_session_lead_repair_health_row( $checks ) {
	$report   = mankai_portal_session_lead_repair_report();
	$checks[] = array(
		'id'     => 'staff_session_lead_repair',
		'label'  => __( 'Session lead cleanup', 'mankai-crm' ),
		'status' => 'running' === $report['state'] ? 'warn' : 'ok',
		'value'  => '' === $report['state'] ? __( 'not run yet', 'mankai-crm' ) : mankai_portal_session_lead_repair_counts( count( $report['trashed'] ), absint( $report['scanned'] ) ),
		'detail' => sprintf(
			/* translators: %s: lead IDs moved to the trash */
			__( 'Leads the New session wizard made for sessions staff booked, moved to the trash: %s.', 'mankai-crm' ),
			$report['trashed'] ? '#' . implode( ', #', array_map( 'absint', $report['trashed'] ) ) : __( 'none', 'mankai-crm' )
		),
		'group'  => 'database',
	);
	return $checks;
}
add_filter( 'mankai_portal_health_checks', 'mankai_portal_session_lead_repair_health_row' );

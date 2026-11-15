<?php
/**
 * Scheduled workflow triggers (days before a session, days after delivery or booking), run by
 * mankai_portal_automation_evaluate_scheduled_triggers() from the hourly cron. Moved out of engine.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs each enabled scheduled workflow for its days-before or days-after trigger, one run at a
 * time: two cron requests can overlap (WP-Cron spawns on page loads), and each would otherwise
 * run a workflow on a session before the other marked it done. A run that dies holds the lock
 * for 15 minutes at most.
 *
 * @return void
 */
function mankai_portal_automation_evaluate_scheduled_triggers() {
	if ( ! mankai_portal_lock_acquire( 'mankai_portal_automation_scheduled_run', 15 * MINUTE_IN_SECONDS ) ) {
		return;
	}
	try {
		mankai_portal_automation_evaluate_scheduled_workflows( mankai_portal_wf_get_all() );
	} finally {
		mankai_portal_lock_release( 'mankai_portal_automation_scheduled_run' );
	}
}

/**
 * Runs the given workflows' scheduled triggers.
 *
 * @param array $all Workflow arrays.
 * @return void
 */
function mankai_portal_automation_evaluate_scheduled_workflows( $all ) {

	foreach ( $all as $wf ) {
		if ( ! mankai_portal_automation_should_evaluate_scheduled_workflow( $wf ) ) {
			continue;
		}

		$trigger_type = mankai_portal_automation_get_workflow_trigger_type( $wf );
		$config       = mankai_portal_automation_get_workflow_trigger_config( $wf );

		switch ( $trigger_type ) {
			case 'days_before_session':
				mankai_portal_automation_scheduled_days_before( $wf, $config );
				break;

			case 'days_after_delivery':
				mankai_portal_automation_scheduled_days_after_delivery( $wf, $config );
				break;

			case 'days_after_booking':
				mankai_portal_automation_scheduled_days_after_booking( $wf, $config );
				break;
		}
	}
}

/**
 * SCALE-002: bounded batch size for scheduled-trigger scans. The per-entity
 * `_mankai_auto_trigger_*` dedup meta makes each cron pass resume where the last
 * one stopped, so a cap never permanently skips entities — it just spreads
 * very large days across multiple hourly runs (with a log so operators see it).
 *
 * @return int
 */
function mankai_portal_automation_scheduled_scan_cap() {
	return max( 10, (int) apply_filters( 'mankai_portal_automation_scheduled_scan_cap', 500 ) );
}

/**
 * Log when a scheduled scan hit its cap (truncation visibility, SCALE-002).
 *
 * @param string $which Trigger family.
 * @param int    $found Rows returned.
 */
function mankai_portal_automation_scheduled_log_cap( $which, $found ) {
	if ( $found >= mankai_portal_automation_scheduled_scan_cap() ) {
		mankai_log( sprintf( 'Mankai CRM: scheduled automation scan "%s" hit its %d-row cap; remaining entities will be picked up on the next cron run.', $which, $found ) );
	}
}

/**
 * Runs the workflow on sessions whose configured date is the given number of days ahead.
 *
 * @param array $workflow Workflow array.
 * @param array $config   Trigger config with days and date_field.
 * @return void
 */
function mankai_portal_automation_scheduled_days_before( $workflow, $config ) {
	$days       = absint( $config['days'] ?? 0 );
	$date_field = sanitize_key( $config['date_field'] ?? 'session_date' );
	if ( ! $days ) {
		return;
	}

	$target_date = function_exists( 'mankai_portal_local_ymd_plus_days' )
		? mankai_portal_local_ymd_plus_days( $days )
		: wp_date( 'Y-m-d', strtotime( '+' . $days . ' days' ) );

	$posts = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => mankai_portal_automation_scheduled_scan_cap(),
			'meta_query'     => array(
				array(
					'key'     => mankai_portal_meta_key( $date_field ),
					'value'   => $target_date,
					'type'    => 'DATE', // A date stored with its time ("2026-10-05 10:00") is that day too.
					'compare' => '=',
				),
			),
			'fields'         => 'ids',
		)
	);
	mankai_portal_automation_scheduled_log_cap( 'days_before', count( $posts ) );
	mankai_portal_automation_scheduled_run_on( $workflow, $posts );
}

/**
 * Runs the workflow on sessions delivered the configured number of days ago.
 *
 * @param array $workflow Workflow array.
 * @param array $config   Trigger config with days.
 * @return void
 */
function mankai_portal_automation_scheduled_days_after_delivery( $workflow, $config ) {
	$days = absint( $config['days'] ?? 0 );
	if ( ! $days ) {
		return;
	}

	$target_date = function_exists( 'mankai_portal_local_ymd_plus_days' )
		? mankai_portal_local_ymd_plus_days( -$days )
		: wp_date( 'Y-m-d', strtotime( '-' . $days . ' days' ) );

	$session_posts = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => mankai_portal_automation_scheduled_scan_cap(),
			'meta_query'     => array(
				array(
					'key'     => 'mankai_delivered_at',
					'value'   => $target_date . '%',
					'compare' => 'LIKE',
				),
			),
			'fields'         => 'ids',
		)
	);
	mankai_portal_automation_scheduled_log_cap( 'days_after_delivery.sessions', count( $session_posts ) );
	mankai_portal_automation_scheduled_run_on( $workflow, $session_posts );
}

/**
 * Runs the workflow on sessions booked the configured number of days ago.
 *
 * @param array $workflow Workflow array.
 * @param array $config   Trigger config with days.
 * @return void
 */
function mankai_portal_automation_scheduled_days_after_booking( $workflow, $config ) {
	$days = absint( $config['days'] ?? 0 );
	if ( ! $days ) {
		return;
	}

	$target_date = function_exists( 'mankai_portal_local_ymd_plus_days' )
		? mankai_portal_local_ymd_plus_days( -$days )
		: wp_date( 'Y-m-d', strtotime( '-' . $days . ' days' ) );

	// Prefer _mankai_booked_at meta (set at actual booking time) over post_date.
	$posts = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => mankai_portal_automation_scheduled_scan_cap(),
			'meta_key'       => '_mankai_booked_at',
			'meta_value'     => $target_date,
			'fields'         => 'ids',
		)
	);
	mankai_portal_automation_scheduled_log_cap( 'days_after_booking', count( $posts ) );

	// Fallback: sessions without _mankai_booked_at (legacy) use post_date.
	$legacy = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => mankai_portal_automation_scheduled_scan_cap(),
			'date_query'     => array(
				array(
					'year'  => (int) substr( $target_date, 0, 4 ),
					'month' => (int) substr( $target_date, 5, 2 ),
					'day'   => (int) substr( $target_date, 8, 2 ),
				),
			),
			'meta_query'     => array(
				array(
					'key'     => '_mankai_booked_at',
					'compare' => 'NOT EXISTS',
				),
			),
			'fields'         => 'ids',
		)
	);

	mankai_portal_automation_scheduled_run_on( $workflow, array_unique( array_merge( $posts, $legacy ) ) );
}

/**
 * Runs a workflow once on each session that is still on, hasn't had it yet and meets its
 * conditions, then marks it done. A cancelled or no-show session gets no scheduled mail.
 *
 * @param array $workflow Workflow array.
 * @param int[] $post_ids Session IDs the trigger found.
 * @return void
 */
function mankai_portal_automation_scheduled_run_on( $workflow, $post_ids ) {
	$dedup_key = '_mankai_auto_trigger_' . $workflow['id'];
	foreach ( $post_ids as $post_id ) {
		if ( get_post_meta( $post_id, $dedup_key, true ) ) {
			continue;
		}
		$status = sanitize_key( (string) get_post_meta( $post_id, 'mankai_session_status', true ) );
		if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
			continue;
		}
		if ( ! mankai_portal_automation_evaluate_conditions( $workflow['conditions'] ?? array(), $post_id, 'session' ) ) {
			continue;
		}
		mankai_portal_automation_execute( $workflow, $post_id, 'session', null );
		update_post_meta( $post_id, $dedup_key, current_time( 'mysql' ) );
	}
}

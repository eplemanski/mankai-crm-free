<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Webhook cron schedules and runner.

add_filter( 'cron_schedules', 'mankai_portal_add_cron_schedules' );
/**
 * Adds the three-hour and hourly cron schedules.
 *
 * @param array $schedules Registered cron schedules.
 * @return array Schedules with the portal intervals added.
 */
function mankai_portal_add_cron_schedules( $schedules ) {
	$schedules['mankai_every_3_hours'] = array(
		'interval' => 3 * HOUR_IN_SECONDS,
		'display'  => __( 'Every 3 Hours (Mankai)', 'mankai-crm' ),
	);
	$schedules['mankai_every_hour']    = array(
		'interval' => HOUR_IN_SECONDS,
		'display'  => __( 'Every Hour (Mankai Automation)', 'mankai-crm' ),
	);
	return $schedules;
}

// Audit A7-27: 'wp' fires only on a front-end main-query request - never on
// admin, AJAX, REST or WP-CLI - and nothing scheduled this on activation. A
// site whose public pages get no traffic (staging, admin-only usage, or a long
// gap after re-activation) ran zero reminders and zero Stripe reconcile. The
// extra hooks are cheap: the function returns immediately once scheduled.
add_action( 'wp', 'mankai_portal_schedule_cron' );
add_action( 'admin_init', 'mankai_portal_schedule_cron' );
add_action( 'rest_api_init', 'mankai_portal_schedule_cron' );
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	add_action( 'init', 'mankai_portal_schedule_cron' );
}
/**
 * Schedules the webhook cron event when it is not already scheduled.
 *
 * @return void
 */
function mankai_portal_schedule_cron() {
	if ( wp_next_scheduled( 'mankai_portal_webhook_cron' ) ) {
		return;
	}

	wp_schedule_event( time() + 60, 'mankai_every_3_hours', 'mankai_portal_webhook_cron' );
}

add_action( 'mankai_portal_webhook_cron', 'mankai_portal_run_webhook_cron' );
/**
 * Platform maintenance tick, fired by the 3-hourly mankai_portal_webhook_cron event.
 *
 * History: the legacy outbound "balance webhook" batch runner was removed (use
 * the workflow "Send Webhook" action instead) and the hook was left scheduled
 * with an empty handler, justified as keeping the event alive "so other
 * listeners (e.g. email payment reminders) can run on the same event". Audit
 * A6-45: that justification had gone stale - the only other listener on this
 * hook tree-wide is Stripe pending-payment reconciliation, registered in
 * src/features/payment-integrity/stripe-pending.php.
 *
 * The handler is no longer empty. Audit A6-42 found mankai_portal_jobs_prune() was
 * only ever invoked from the conversations cron and the workflow engine, so a
 * site running neither module never applied job-queue retention at all. This
 * event is the one platform-level tick that runs regardless of which feature
 * modules are on, and prune is self-guarding: it no-ops when the jobs table is
 * unavailable, deletes only terminal rows, and never deletes pending work.
 */
function mankai_portal_run_webhook_cron() {
	if ( function_exists( 'mankai_portal_jobs_prune' ) ) {
		mankai_portal_jobs_prune();
	}
}

<?php
/**
 * Conversation cron: schedules, the one-minute tick, and opportunistic draining.
 *
 * Two jobs here.
 *
 * **Schedules.** `mankai_every_5min` and `mankai_every_15min` have no in-plugin consumer
 * after the inbox sync-interval UI was removed. They stay registered so a
 * leftover or third-party `wp_schedule_event()` that names those intervals
 * does not fall back to WordPress's hourly default. `mankai_every_minute` drives
 * the conversation tick. (`mankai_every_hour` and `mankai_every_3_hours` live in
 * `src/integrations/webhooks-cron.php` and are untouched.)
 *
 * **Draining.** Before this file the only queue drain was the hourly automation
 * cron, so a failed email could sit for an hour before its first retry. The tick
 * drains every minute, and `mankai_conv_maybe_tick()` piggybacks on staff admin
 * requests so a site with real traffic drains sooner still.
 *
 * Timing is **best-effort**. WP-Cron only fires when someone visits the site, so
 * nothing here promises a delivery deadline. A real system cron is the reliable
 * configuration; System Health says so and shows the crontab line.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Who counts as Messages staff; every conversations file asks it. This is the first of them bootstrap.php loads.
require_once __DIR__ . '/staff-access.php';

if ( ! defined( 'MANKAI_CONV_TICK_HOOK' ) ) {
	define( 'MANKAI_CONV_TICK_HOOK', 'mankai_conv_tick' );
}

/**
 * Register the plugin's sub-hourly cron intervals.
 *
 * @param array<string, array{interval:int, display:string}> $schedules Existing schedules.
 * @return array<string, array{interval:int, display:string}>
 */
function mankai_conv_add_cron_schedules( $schedules ) {
	if ( ! is_array( $schedules ) ) {
		$schedules = array();
	}
	// Another plugin may ask for the schedules before init (scheduling an event while it activates): the labels are
	// translated only once init has run, since loading translations earlier makes WordPress 6.7+ warn.
	$translate = did_action( 'init' ) > 0;
	if ( ! isset( $schedules['mankai_every_minute'] ) ) {
		$schedules['mankai_every_minute'] = array(
			'interval' => 60,
			'display'  => $translate ? __( 'Every Minute (Mankai Conversations)', 'mankai-crm' ) : 'Every Minute (Mankai Conversations)',
		);
	}
	if ( ! isset( $schedules['mankai_every_5min'] ) ) {
		$schedules['mankai_every_5min'] = array(
			'interval' => 300,
			'display'  => $translate ? __( 'Every 5 Minutes (Mankai)', 'mankai-crm' ) : 'Every 5 Minutes (Mankai)',
		);
	}
	if ( ! isset( $schedules['mankai_every_15min'] ) ) {
		$schedules['mankai_every_15min'] = array(
			'interval' => 900,
			'display'  => $translate ? __( 'Every 15 Minutes (Mankai)', 'mankai-crm' ) : 'Every 15 Minutes (Mankai)',
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'mankai_conv_add_cron_schedules' ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected

/**
 * Ensure the one-minute tick is scheduled.
 *
 * Hooked to `init` rather than `wp` so cron, WP-CLI, REST and admin-ajax requests
 * can create the event too — a site whose only traffic is cron would otherwise
 * never schedule it.
 *
 * @return void
 */
function mankai_conv_schedule_tick() {
	if ( ! function_exists( 'wp_next_scheduled' ) || wp_next_scheduled( MANKAI_CONV_TICK_HOOK ) ) {
		return;
	}
	wp_schedule_event( time() + 60, 'mankai_every_minute', MANKAI_CONV_TICK_HOOK );
}
add_action( 'init', 'mankai_conv_schedule_tick', 20 );

/**
 * The one-minute tick.
 *
 * Bounded work only: each drain claims a capped batch, so a backlog is worked
 * down over successive ticks instead of blocking one request. Conversation
 * notification queues arrive in a later phase; the mail retry queue is real
 * today and is what makes the Phase 02 retry ladder actually run.
 *
 * @return void
 */
function mankai_conv_tick_handler() {
	if ( function_exists( 'mankai_mail_process_retry_queue' ) ) {
		mankai_mail_process_retry_queue();
	}
	// NOTIFICATION_RULES.md §7.2 — bounded batches so a backlog is worked down
	// over successive ticks instead of blocking one request.
	if ( function_exists( 'mankai_conv_notify_worker' ) ) {
		mankai_conv_notify_worker( 25 );
	}
	if ( function_exists( 'mankai_conv_card_notify_worker' ) ) {
		mankai_conv_card_notify_worker( 25 );
	}
	if ( function_exists( 'mankai_conv_csat_notify_worker' ) ) {
		mankai_conv_csat_notify_worker( 25 );
	}
	if ( function_exists( 'mankai_conv_maint_worker' ) ) {
		mankai_conv_maint_worker( 50 );
	}
	if ( function_exists( 'mankai_portal_jobs_prune' ) ) {
		mankai_portal_jobs_prune();
	}
	update_option( 'mankai_conv_last_tick', gmdate( 'Y-m-d H:i:s' ), false );

	/**
	 * Fires on every conversation tick, after the built-in queues have drained.
	 *
	 * Later phases attach their own bounded drains here.
	 */
	do_action( 'mankai_conv_tick_ran' );
}
add_action( MANKAI_CONV_TICK_HOOK, 'mankai_conv_tick_handler' );

/**
 * Opportunistically drain a few jobs on a staff request.
 *
 * Throttled to once every 20 seconds process-wide so a burst of admin requests
 * cannot turn into a burst of queue work, and capped so the visitor never waits
 * on a long drain. Where the SAPI supports it the response is flushed first, so
 * the work happens after the user already has their page.
 *
 * @return bool True when this call performed a drain.
 */
function mankai_conv_maybe_tick() {
	if ( defined( 'MANKAI_PORTAL_UNINSTALLING' ) ) {
		return false; // The plugin is being deleted in this request (mankai_portal_run_uninstall()).
	}
	$key = 'mankai_conv_tick_guard';
	$ttl = (int) apply_filters( 'mankai_conv_opportunistic_guard_ttl', 20 );
	if ( $ttl < 1 ) {
		$ttl = 20;
	}

	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' ) ) {
		if ( ! wp_cache_add( $key, 1, 'mankai_conv', $ttl ) ) {
			return false;
		}
	} else {
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, $ttl );
	}

	// Only close the HTTP connection after WordPress has started the response.
	// Calling this on admin_init (before admin-header.php) sent an empty document
	// — a white wp-admin screen on Pages / Media / Plugins / CRM. Reload then
	// worked because the 20s guard skipped the second hit.
	if ( function_exists( 'fastcgi_finish_request' ) && function_exists( 'headers_sent' ) && headers_sent() ) {
		fastcgi_finish_request();
	}

	// Same workers as the tick, smaller bite: this runs on someone's page request,
	// not on cron. Capped at 5 jobs total per NOTIFICATION_RULES.md §7.3.
	$cap = (int) apply_filters( 'mankai_conv_opportunistic_batch_size', 5 );

	if ( function_exists( 'mankai_mail_process_retry_queue' ) ) {
		$filter = static function () use ( $cap ) {
			return $cap;
		};
		add_filter( 'mankai_mail_retry_batch_size', $filter, 99 );
		mankai_mail_process_retry_queue();
		remove_filter( 'mankai_mail_retry_batch_size', $filter, 99 );
	}
	if ( function_exists( 'mankai_conv_notify_worker' ) ) {
		mankai_conv_notify_worker( $cap );
	}
	if ( function_exists( 'mankai_conv_card_notify_worker' ) ) {
		mankai_conv_card_notify_worker( $cap );
	}
	if ( function_exists( 'mankai_conv_csat_notify_worker' ) ) {
		mankai_conv_csat_notify_worker( $cap );
	}

	return true;
}

/**
 * Drain opportunistically after an admin page has been sent.
 *
 * Must not run on admin_init: that is before any HTML, and maybe_tick() may
 * close the FastCGI connection (white screen on ordinary wp-admin pages).
 *
 * @return void
 */
function mankai_conv_admin_maybe_tick() {
	if ( ! is_admin() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
		return;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}
	if ( ! mankai_conv_user_is_staff() ) {
		return;
	}
	mankai_conv_maybe_tick();
}
add_action( 'shutdown', 'mankai_conv_admin_maybe_tick', 20 );

<?php
/**
 * Automatic payment reminders: the ladder (roadmap money.md section 1).
 *
 * For a payment due on a date: one reminder `days_before` it (3), one on the
 * day, then one on each of the `late_days` after it (3, 7 and 14), from
 * Settings > Billing & Tax > Payment plans (`invoicing.reminders`). A payment
 * due now with no date (a deposit or plan fee on a session) gets one once
 * it's three days old, then one every 7 days. Nothing is ever reminded more
 * than 30 days after it fell due, and every send still goes through the Remind
 * facade's own guards (mankai_portal_obligation_cron_should_skip(): 24 hours
 * apart, 3 per due date) and mankai_portal_obligation_remind_from_cron().
 *
 * Also here: when a client's payment counts as done and the cap on automatic
 * reminders per due date, moved out of shared/client-obligation.php (which
 * loads this file). The runner is payment-reminder-runner.php; how a site
 * starts (on for new sites, off with an Overview notice for sites that already
 * had records) is payment-reminder-setup.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/payment-reminder-runner.php';
require_once __DIR__ . '/payment-reminder-setup.php';

add_filter( 'mankai_portal_obligation_pay_is_done', 'mankai_portal_pay_reminders_filter_pay_is_done', 10, 3 );

/**
 * Days after a due date past which nothing is ever reminded automatically.
 *
 * @return int
 */
function mankai_portal_pay_reminders_max_age_days() {
	return 30;
}

/**
 * The ladder's settings: enabled (0|1), days_before (0-30), late_days (up to three of 1-30).
 *
 * `enabled` is what actually happens: the stored switch, but off when the
 * studio's own last answer was off, and off on a site that already had
 * records until the studio turns them on (payment-reminder-setup.php). So a
 * settings rebuild that writes the defaults back can never switch them on.
 *
 * @return array{enabled:int,days_before:int,late_days:array<int,int>}
 */
function mankai_portal_pay_reminders_settings() {
	$pf       = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$defaults = function_exists( 'mankai_portal_get_default_invoicing_settings' ) ? mankai_portal_get_default_invoicing_settings() : array();
	if ( ! function_exists( 'mankai_portal_sanitize_invoicing_reminders' ) ) {
		return array(
			'enabled'     => 0,
			'days_before' => 3,
			'late_days'   => array( 3, 7, 14 ),
		);
	}
	$cfg    = mankai_portal_sanitize_invoicing_reminders( $pf['invoicing']['reminders'] ?? null, (array) ( $defaults['reminders'] ?? array() ) );
	$choice = mankai_portal_pay_reminders_choice();
	if ( 'off' === $choice || ( '' === $choice && 'existing' === mankai_portal_pay_reminders_install_state() ) ) {
		$cfg['enabled'] = 0;
	}
	return $cfg;
}

/**
 * Whole days from one Y-m-d to another (positive when $to is later).
 *
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @return int|null Null when either is not a date.
 */
function mankai_portal_pay_reminders_days_between( $from, $to ) {
	$utc = new DateTimeZone( 'UTC' );
	$a   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $from, $utc );
	$b   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $to, $utc );
	if ( ! $a || ! $b || $a->format( 'Y-m-d' ) !== (string) $from || $b->format( 'Y-m-d' ) !== (string) $to ) {
		return null;
	}
	return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / 86400 );
}

/**
 * Which reminder a payment due on $due_ymd is at today: 'before', 'due',
 * 'late_N' (the latest late day that has passed) or 'none' (too early, or
 * more than 30 days late). A day missed (cron down) catches up with the
 * reminder for today only, never the ones it skipped.
 *
 * @param string              $due_ymd   Due date, Y-m-d.
 * @param string              $today_ymd Today, Y-m-d (site timezone).
 * @param array<string,mixed> $cfg       mankai_portal_pay_reminders_settings().
 * @return string
 */
function mankai_portal_pay_reminder_stage( $due_ymd, $today_ymd, array $cfg ) {
	$late = mankai_portal_pay_reminders_days_between( $due_ymd, $today_ymd );
	if ( null === $late || $late > mankai_portal_pay_reminders_max_age_days() ) {
		return 'none';
	}
	$passed = 0;
	foreach ( (array) ( $cfg['late_days'] ?? array() ) as $day ) {
		$day = (int) $day;
		if ( $day >= 1 && $late >= $day && $day > $passed ) {
			$passed = $day;
		}
	}
	if ( $passed > 0 ) {
		return 'late_' . $passed;
	}
	if ( $late >= 0 ) {
		return 'due';
	}
	$before = (int) ( $cfg['days_before'] ?? 0 );
	return ( $before > 0 && -$late <= $before ) ? 'before' : 'none';
}

/**
 * Whether a payment due now with no date (a deposit or plan fee) gets a
 * reminder today: 'now' or 'none'. The first waits until the record is as
 * old as the first late day (3), so a new booking is never chased the day it
 * is made; then one every 7 days, up to the cap; none once the record is more
 * than 30 days old.
 *
 * @param string $since_ymd When the record was made, Y-m-d.
 * @param string $today_ymd Today, Y-m-d.
 * @param int    $sent      Reminders the ladder already sent for it.
 * @param string $last_ymd  Day of the last of them ('' for none).
 * @param int    $first     Days before the first one (the first late day; 0 = none at all).
 * @param int    $cap       Reminders at most.
 * @return string
 */
function mankai_portal_pay_reminder_due_now_stage( $since_ymd, $today_ymd, $sent, $last_ymd, $first, $cap ) {
	$age = mankai_portal_pay_reminders_days_between( $since_ymd, $today_ymd );
	if ( null === $age || (int) $first < 1 || $age < (int) $first || $age > mankai_portal_pay_reminders_max_age_days() ) {
		return 'none';
	}
	if ( (int) $sent >= max( 1, (int) $cap ) ) {
		return 'none';
	}
	$gap = '' !== (string) $last_ymd ? mankai_portal_pay_reminders_days_between( $last_ymd, $today_ymd ) : null;
	return ( (int) $sent < 1 || null === $gap || $gap >= 7 ) ? 'now' : 'none';
}

/**
 * Order of the ladder's reminders for one due date (a later one outranks an earlier one).
 *
 * @param string $stage before|due|late_N.
 * @return int 0 for anything else.
 */
function mankai_portal_pay_reminder_stage_rank( $stage ) {
	if ( 'before' === $stage ) {
		return 1;
	}
	if ( 'due' === $stage ) {
		return 2;
	}
	return preg_match( '/^late_(\d+)$/', (string) $stage, $m ) ? 100 + (int) $m[1] : 0;
}

/**
 * Let the ladder remind before an installment the ledger calls "scheduled".
 *
 * The facade's mankai_portal_obligation_is_done( 'pay' ) treats a payment that isn't being
 * asked for yet as done, which would stop the "3 days before" and "on the day"
 * reminders for a payment plan. Only the ladder's own cron call (args source
 * 'cron' with a pay_reminder_stage) gets the other answer, and only while a
 * balance is left and the ledger says "scheduled"; every other caller (staff
 * Remind, Messages lists, the other cron runners) sees the ledger's answer.
 *
 * @param bool                 $done      The ledger's answer.
 * @param int                  $entity_id Session or invoice post ID.
 * @param array<string, mixed> $args      The remind args.
 * @return bool
 */
function mankai_portal_pay_reminders_filter_pay_is_done( $done, $entity_id, $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( ! $done || empty( $args['pay_reminder_stage'] ) || 'cron' !== ( $args['source'] ?? '' ) ) {
		return (bool) $done;
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( ! function_exists( 'mankai_portal_calc_remaining' ) || (float) mankai_portal_calc_remaining( $entity_id ) <= $tol ) {
		return true;
	}
	if ( ! function_exists( 'mankai_portal_session_balance_urgency' ) || 'scheduled' !== mankai_portal_session_balance_urgency( $entity_id ) ) {
		return true;
	}
	return false;
}

/**
 * True when the client has nothing to pay on this record right now.
 *
 * @param int                  $entity_id Session or invoice post ID.
 * @param array<string, mixed> $args      The remind args (mankai_portal_obligation_remind()).
 * @return bool
 */
function mankai_portal_obligation_pay_is_done( $entity_id, $args = array() ) {
	$entity_id = absint( $entity_id );
	$args      = is_array( $args ) ? $args : array();

	/**
	 * Filters whether a record's payment counts as done for Messages and reminders.
	 *
	 * @param bool                 $done      The ledger's answer (mankai_portal_obligation_pay_is_done_by_ledger()).
	 * @param int                  $entity_id Session or invoice post ID.
	 * @param array<string, mixed> $args      The remind args; empty for list reads.
	 */
	return (bool) apply_filters( 'mankai_portal_obligation_pay_is_done', mankai_portal_obligation_pay_is_done_by_ledger( $entity_id ), $entity_id, $args );
}

/**
 * The ledger's answer: done when nothing is left, or when what is left is
 * not being asked for yet (urgency none or scheduled: an installment that
 * isn't late, a balance before its ask window).
 *
 * @param int $entity_id Session or invoice post ID.
 * @return bool
 */
function mankai_portal_obligation_pay_is_done_by_ledger( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_calc_remaining' ) ) {
		return true;
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( (float) mankai_portal_calc_remaining( $entity_id ) <= $tol ) {
		return true;
	}
	if ( function_exists( 'mankai_portal_session_balance_urgency' ) ) {
		$urgency = mankai_portal_session_balance_urgency( $entity_id );
		if ( ! in_array( $urgency, array( 'due_now', 'due_soon', 'overdue' ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the dunning run for the current due date has already been spent.
 *
 * Counts reminders against the due-date key the send path already records, so
 * a new due date starts a fresh run while a static overdue balance stops after
 * the cap instead of mailing daily in perpetuity.
 *
 * @param int $entity_id Entity post ID.
 * @return bool True when cron should not send again for this due date.
 */
function mankai_portal_obligation_pay_run_is_exhausted( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return true;
	}

	$overdue    = function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $entity_id );
	$key_meta   = $overdue ? 'mankai_email_events_overdue_due_key' : 'mankai_email_events_upcoming_due_key';
	$count_meta = $overdue ? 'mankai_email_events_overdue_run_count' : 'mankai_email_events_upcoming_run_count';

	$recorded_key = (string) get_post_meta( $entity_id, $key_meta, true );
	if ( '' === $recorded_key ) {
		// Nothing recorded yet - the send path will start the run.
		return false;
	}

	$current_key = '';
	if ( function_exists( 'mankai_portal_calc_next_due_date' ) ) {
		$next = mankai_portal_calc_next_due_date( $entity_id );
		if ( is_array( $next ) && ! empty( $next['date'] ) && $next['date'] instanceof DateTimeImmutable ) {
			$current_key = $next['date']->format( 'Y-m-d' );
		}
	}

	// A new due date is a new conversation with the client: start over.
	if ( '' !== $current_key && $current_key !== $recorded_key ) {
		delete_post_meta( $entity_id, $count_meta );
		return false;
	}

	/**
	 * Reminders sent per due date before cron goes quiet.
	 *
	 * Staff can always send manually - this caps the automatic ladder only.
	 *
	 * @param int $max Maximum automatic reminders per due date.
	 */
	$max   = (int) apply_filters( 'mankai_portal_obligation_pay_max_reminders', 3, $entity_id );
	$count = (int) get_post_meta( $entity_id, $count_meta, true );

	return ( $count >= max( 1, $max ) );
}

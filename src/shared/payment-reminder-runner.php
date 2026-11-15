<?php
/**
 * Automatic payment reminders: the cron runner (roadmap money.md section 1).
 *
 * Every three hours (mankai_portal_webhook_cron, priority 30, the slot the old
 * project-only runner used) it looks at published standalone invoices and
 * sessions that still owe money and sends each the reminder the ladder says
 * is due today (payment-reminder-ladder.php), through the same Remind facade
 * as staff and the other cron runners: mankai_portal_obligation_cron_should_skip()
 * then mankai_portal_obligation_remind_from_cron( 'pay' ).
 *
 * Left out: print-order invoices, records with no client, sessions billed in
 * milestones (their phase invoices are reminded instead), cancelled, no-show,
 * completed and delivered sessions, paid and cancelled invoices, anything else
 * the ledger isn't asking for, records marked `_mankai_import_quiet` (imported
 * history) or `_mankai_pay_reminders_off`, and records flagged `payment_pending`
 * (the gateway took the money but the payment wasn't written).
 * The last reminder sent per due date is kept in `_mankai_pay_reminder_stage`, so
 * each goes once. At most 10 go out per run, so a first run over a lot of old
 * data can't flood anyone. The `mankai_portal_payment_reminder_hold` filter holds
 * one back (autopay, before it charges).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'mankai_portal_webhook_cron', 'mankai_portal_pay_reminders_run_from_cron', 30 );

/**
 * Cron entry.
 *
 * @return void
 */
function mankai_portal_pay_reminders_run_from_cron() {
	mankai_portal_pay_reminders_run();
}

/**
 * Send today's payment reminders, one run at a time.
 *
 * Two cron requests can overlap (WP-Cron spawns on page loads); the run
 * lock (shared/locks.php, atomic) makes the second one leave at once. A run
 * that dies holds it for 15 minutes at most.
 *
 * @param string $today_ymd Today, Y-m-d; default today in the site timezone.
 * @return array{sent:int,seen:int,outcomes:array<int,string>,locked?:bool} What happened to each record looked at.
 */
function mankai_portal_pay_reminders_run( $today_ymd = '' ) {
	$summary = array(
		'sent'     => 0,
		'seen'     => 0,
		'outcomes' => array(),
	);
	if ( ! mankai_portal_pay_reminders_ready() ) {
		return $summary;
	}
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( 'mankai_portal_pay_reminders_run', 15 * MINUTE_IN_SECONDS ) ) {
		$summary['locked'] = true;
		return $summary;
	}
	try {
		$today = '' !== (string) $today_ymd ? (string) $today_ymd : ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		return mankai_portal_pay_reminders_run_pages( $summary, mankai_portal_pay_reminders_settings(), $today );
	} finally {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( 'mankai_portal_pay_reminders_run' );
		}
	}
}

/**
 * Walk the candidates, newest first, until the per-run cap.
 *
 * @param array<string,mixed> $summary   The run summary to fill.
 * @param array<string,mixed> $cfg       mankai_portal_pay_reminders_settings().
 * @param string              $today_ymd Today, Y-m-d.
 * @return array<string,mixed>
 */
function mankai_portal_pay_reminders_run_pages( array $summary, array $cfg, $today_ymd ) {
	/**
	 * Most payment reminders one run sends (every three hours).
	 *
	 * @param int $cap Default 10.
	 */
	$cap = max( 0, (int) apply_filters( 'mankai_portal_payment_reminder_run_cap', 10 ) );

	foreach ( mankai_portal_pay_reminders_post_types() as $post_type ) {
		for ( $page = 0; $page < 50; $page++ ) {
			$ids = mankai_portal_pay_reminders_candidates( $post_type, $page );
			foreach ( $ids as $id ) {
				if ( $summary['sent'] >= $cap ) {
					return $summary;
				}
				$outcome = mankai_portal_pay_reminders_consider( (int) $id, $cfg, $today_ymd );
				++$summary['seen'];
				$summary['outcomes'][ (int) $id ] = $outcome;
				if ( 'sent' === $outcome ) {
					++$summary['sent'];
				}
			}
			if ( count( $ids ) < 100 ) {
				break;
			}
		}
	}
	return $summary;
}

/**
 * Whether reminders may go out: the site has decided how it starts
 * (payment-reminder-setup.php) and the studio has them on.
 *
 * @return bool
 */
function mankai_portal_pay_reminders_ready() {
	mankai_portal_pay_reminders_maybe_setup();
	if ( ! in_array( mankai_portal_pay_reminders_install_state(), array( 'new', 'existing' ), true ) ) {
		return false;
	}
	$cfg = mankai_portal_pay_reminders_settings();
	return ! empty( $cfg['enabled'] );
}

/**
 * The records the ladder looks at, invoices first.
 *
 * @return array<int,string>
 */
function mankai_portal_pay_reminders_post_types() {
	return array_values(
		array_filter(
			array(
				defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? (string) MANKAI_PORTAL_INVOICE_CPT : '',
				defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? (string) MANKAI_PORTAL_SESSION_CPT : '',
			)
		)
	);
}

/**
 * One page (100) of published, open records of a type, their meta read in one
 * query so the checks in mankai_portal_pay_reminders_skip_reason() cost nothing.
 *
 * @param string $post_type Invoice or session post type.
 * @param int    $page      0-based page.
 * @return array<int,int>
 */
function mankai_portal_pay_reminders_candidates( $post_type, $page ) {
	$ids = array_map( 'intval', (array) get_posts( mankai_portal_pay_reminders_candidate_query( $post_type, $page ) ) );
	if ( $ids && function_exists( 'update_meta_cache' ) ) {
		update_meta_cache( 'post', $ids );
	}
	return $ids;
}

/**
 * The query for one page of candidates: newest first, since a record's due
 * dates follow its creation and nothing more than 30 days late is reminded,
 * with closed stored statuses left out in the query (they are checked again
 * in mankai_portal_pay_reminders_skip_reason()), so the 50-page limit per run is
 * spent on records that can still owe money.
 *
 * @param string $post_type Invoice or session post type.
 * @param int    $page      0-based page.
 * @return array<string,mixed> get_posts() arguments.
 */
function mankai_portal_pay_reminders_candidate_query( $post_type, $page ) {
	$key = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ? 'mankai_session_status' : 'mankai_invoice_status';

	return array(
		'post_type'      => (string) $post_type,
		'post_status'    => 'publish',
		'posts_per_page' => 100,
		'offset'         => max( 0, (int) $page ) * 100,
		'orderby'        => 'ID',
		'order'          => 'DESC',
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron, 100 a page; leaves out closed records before each one's ledger is read.
			array(
				'relation' => 'OR',
				array(
					'key'     => mankai_portal_meta_key( $key ),
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => mankai_portal_meta_key( $key ),
					'value'   => mankai_portal_pay_reminders_closed_statuses( $post_type ),
					'compare' => 'NOT IN',
				),
			),
		),
	);
}

/**
 * Stored statuses that close a record for reminders: a cancelled, no-show,
 * finished or paid session; a paid, cancelled or draft invoice.
 *
 * @param string $post_type Invoice or session post type.
 * @return array<int,string>
 */
function mankai_portal_pay_reminders_closed_statuses( $post_type ) {
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ) {
		return array( 'cancelled', 'canceled', 'no_show', 'completed', 'delivered', 'paid' );
	}
	return array( 'paid', 'canceled', 'cancelled', 'draft' );
}

/**
 * Look at one record and send its reminder when one is due today.
 *
 * @param int                 $entity_id Session or invoice post ID.
 * @param array<string,mixed> $cfg       mankai_portal_pay_reminders_settings().
 * @param string              $today_ymd Today, Y-m-d.
 * @return string sent, or why not (import_quiet, turned_off, payment_pending, closed, print_order,
 *                no_client, milestone, not_published, not_due, sent_before, held, cooldown,
 *                or the facade's reason: already_done, skipped, send_failed (tried again next run), gave_up, ...).
 */
function mankai_portal_pay_reminders_consider( $entity_id, array $cfg, $today_ymd ) {
	$entity_id = absint( $entity_id );
	$skip      = mankai_portal_pay_reminders_skip_reason( $entity_id );
	if ( '' !== $skip ) {
		return $skip;
	}
	$plan = mankai_portal_pay_reminders_plan( $entity_id, $cfg, $today_ymd );
	if ( 'none' === $plan['stage'] ) {
		return 'not_due';
	}
	if ( mankai_portal_pay_reminders_already_sent( $entity_id, $plan ) ) {
		return 'sent_before';
	}
	/**
	 * Hold back a payment reminder that is due today. A held reminder is not
	 * counted as sent: the filter is asked again on every run while it is due,
	 * and it goes out once released. Autopay holds the reminders for a payment
	 * it is about to charge, and hands back to them when a charge fails.
	 *
	 * @param bool   $hold      Default false.
	 * @param int    $entity_id Session or invoice post ID.
	 * @param string $stage     before|due|late_N (days late)|now (due now, no date).
	 */
	if ( apply_filters( 'mankai_portal_payment_reminder_hold', false, $entity_id, $plan['stage'] ) ) {
		return 'held';
	}
	if ( mankai_portal_obligation_cron_should_skip( 'pay', $entity_id ) ) {
		return 'cooldown';
	}

	$result = mankai_portal_obligation_remind_from_cron(
		'pay',
		$entity_id,
		array(
			'pay_reminder_stage' => $plan['stage'],
			'email_only'         => ! mankai_portal_pay_reminders_card_fits( $entity_id, $plan['stage'] ),
		)
	);
	$reason = (string) ( $result['reason'] ?? '' );
	// Sent, or handled without an email (switched off, opted out, no address, or a mail error the
	// cron kept trying for a day). A fresh mail error is left for the next run, which emails only:
	// the Messages nudge isn't repeated (mankai_portal_obligation_remind_with_mail_retry()).
	if ( ! empty( $result['emailed'] ) || in_array( $reason, array( 'skipped', 'gave_up' ), true ) ) {
		mankai_portal_pay_reminders_record( $entity_id, $plan, $today_ymd );
	}
	if ( ! empty( $result['emailed'] ) ) {
		/**
		 * An overdue payment reminder was emailed. The upcoming reminder
		 * (stage before) does not fire this, and a run that sends nothing
		 * does not either.
		 *
		 * @param int    $entity_id Session or invoice post ID.
		 * @param string $stage     late_N or now.
		 */
		$stage = (string) $plan['stage'];
		if ( 'now' === $stage || 0 === strpos( $stage, 'late_' ) ) {
			do_action( 'mankai_portal_invoice_overdue', $entity_id, $stage );
		}
		return 'sent';
	}
	return '' !== $reason ? $reason : 'not_sent';
}

/**
 * Whether the reminder also opens (or nudges) a Messages card ("Pay invoice",
 * "Pay retainer"), as staff Remind does, or goes by email only.
 *
 * A pay card stays open until what it asks for is paid: a retainer card until
 * the retainer is, any other until the whole balance is
 * (mankai_conv_card_on_payment_recorded()), and it sits at the top of the client's
 * to-dos. So the ladder opens one only when the payment it reminds about is
 * due now and is exactly what closes the card: an unpaid retainer, or the whole
 * balance. A reminder before the due date, or about one installment or the
 * deposit of a plan, is email only: the client's to-dos already list a payment
 * while the ledger asks for it and drop it once it's paid, instead of a card
 * saying "Pay" for the rest of the plan.
 *
 * @param int    $entity_id Session or invoice post ID.
 * @param string $stage     before|due|late_N|now.
 * @return bool
 */
function mankai_portal_pay_reminders_card_fits( $entity_id, $stage ) {
	if ( 'before' === $stage ) {
		return false;
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( function_exists( 'mankai_portal_unpaid_retainer_amount' ) && (float) mankai_portal_unpaid_retainer_amount( $entity_id ) > $tol ) {
		return true;
	}
	if ( ! function_exists( 'mankai_portal_calc_min_due' ) || ! function_exists( 'mankai_portal_calc_remaining' ) ) {
		return false;
	}
	return (float) mankai_portal_calc_min_due( $entity_id ) >= (float) mankai_portal_calc_remaining( $entity_id ) - $tol;
}

/**
 * Why the ladder leaves a record alone, or '' when it may remind it.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return string
 */
function mankai_portal_pay_reminders_skip_reason( $entity_id ) {
	$entity_id  = absint( $entity_id );
	$post_type  = (string) get_post_type( $entity_id );
	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type;
	if ( get_post_meta( $entity_id, '_mankai_import_quiet', true ) ) {
		return 'import_quiet';
	}
	if ( get_post_meta( $entity_id, '_mankai_pay_reminders_off', true ) ) {
		return 'turned_off';
	}
	// The gateway took the money but the payment wasn't written (booking-form.php flags this
	// meta and the studio is emailed): the client has paid. The session status of the same
	// name is set by staff by hand and is still reminded.
	if ( get_post_meta( $entity_id, 'mankai_payment_pending', true ) && ! mankai_portal_pay_reminders_pending_flag_answered( $entity_id ) ) {
		return 'payment_pending';
	}
	$status = sanitize_key( (string) get_post_meta( $entity_id, $is_session ? 'mankai_session_status' : 'mankai_invoice_status', true ) );
	if ( in_array( $status, mankai_portal_pay_reminders_closed_statuses( $post_type ), true ) ) {
		return 'closed';
	}
	$print = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) ? (string) MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER : 'print_order';
	if ( ! $is_session && (string) get_post_meta( $entity_id, 'mankai_invoice_type', true ) === $print ) {
		return 'print_order';
	}
	$client = absint( get_post_meta( $entity_id, 'mankai_client_user_id', true ) );
	if ( $client < 1 || ! get_userdata( $client ) ) {
		return 'no_client';
	}
	if ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $entity_id ) ) {
		return 'milestone';
	}
	return 'publish' === get_post_status( $entity_id ) ? '' : 'not_published';
}

/**
 * Whether a `payment_pending` flag has been answered: a payment that counts
 * toward the balance was recorded on the account at or after the moment the
 * flag was raised (`payment_pending_at`).
 *
 * Only the booking page's own recorder clears the flag. Staff recording the
 * payment by hand, as the failure email asks, or a later webhook record leaves
 * it set, and the ladder would skip the account for good. This only reads: it
 * judges by when the payment record was made (post_date), not its paid date,
 * because a payment recorded by hand is usually dated the day the client paid,
 * before the flag. A payment that doesn't count toward the balance (a gallery
 * extra, a print order), isn't completed, or was made before the flag leaves
 * it standing. A flag with no time is answered by any counting payment.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return bool
 */
function mankai_portal_pay_reminders_pending_flag_answered( $entity_id ) {
	$entity_id = absint( $entity_id );
	$raised    = sanitize_text_field( (string) get_post_meta( $entity_id, 'mankai_payment_pending_at', true ) );
	$payments  = get_posts(
		array(
			'post_type'      => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'mankai_project_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only for a flagged account, a handful of payments.
			'meta_value'     => $entity_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
		)
	);
	foreach ( (array) $payments as $payment_id ) {
		$payment_id = absint( $payment_id );
		// The ledger's own rule for a payment that counts (ledger.php, mankai_portal_get_ledger_summary()).
		if ( 'publish' !== get_post_status( $payment_id ) || 'completed' !== (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_ledger_balance_flag_counts' ) && ! mankai_portal_ledger_balance_flag_counts( get_post_meta( $payment_id, 'mankai_applies_to_project_balance', true ) ) ) {
			continue;
		}
		// Both site-local 'Y-m-d H:i:s' (current_time( 'mysql' ) and post_date), so they compare as text.
		if ( '' === $raised || strcmp( (string) get_post_field( 'post_date', $payment_id, 'raw' ), $raised ) >= 0 ) {
			return true;
		}
	}
	return false;
}

/**
 * Which reminder a record is at today.
 *
 * With a due date (mankai_portal_calc_next_due_date()): the ladder by that date,
 * keyed by it. With none, while the ledger asks for the money now (a deposit or
 * plan fee): the "due now" series, keyed 'now', counted from the record's date.
 * Nothing while the ledger asks for nothing (paid, delivered, not due and no date).
 *
 * @param int                 $entity_id Session or invoice post ID.
 * @param array<string,mixed> $cfg       mankai_portal_pay_reminders_settings().
 * @param string              $today_ymd Today, Y-m-d.
 * @return array{key:string,stage:string}
 */
function mankai_portal_pay_reminders_plan( $entity_id, array $cfg, $today_ymd ) {
	$none    = array(
		'key'   => '',
		'stage' => 'none',
	);
	$urgency = function_exists( 'mankai_portal_session_balance_urgency' ) ? mankai_portal_session_balance_urgency( $entity_id ) : 'none';
	if ( 'none' === $urgency ) {
		return $none;
	}
	$next = mankai_portal_calc_next_due_date( $entity_id );
	$date = is_array( $next ) ? ( $next['date'] ?? null ) : null;
	if ( $date instanceof DateTimeInterface ) {
		$due = $date->format( 'Y-m-d' );
		return array(
			'key'   => $due,
			'stage' => mankai_portal_pay_reminder_stage( $due, $today_ymd, $cfg ),
		);
	}
	if ( 'scheduled' === $urgency ) {
		return $none;
	}

	$state = mankai_portal_pay_reminders_state( $entity_id );
	$mine  = 'now' === $state['key'];
	$late  = (array) ( $cfg['late_days'] ?? array() );
	/** This filter is documented in src/shared/payment-reminder-ladder.php (mankai_portal_obligation_pay_run_is_exhausted()). */
	$cap = (int) apply_filters( 'mankai_portal_obligation_pay_max_reminders', 3, $entity_id );
	return array(
		'key'   => 'now',
		'stage' => mankai_portal_pay_reminder_due_now_stage(
			substr( (string) get_post_field( 'post_date', $entity_id, 'raw' ), 0, 10 ),
			$today_ymd,
			$mine ? $state['count'] : 0,
			$mine ? $state['day'] : '',
			(int) ( $late ? min( $late ) : 0 ),
			$cap
		),
	);
}

/**
 * The last reminder the ladder sent a record: the due date it was for
 * ('now' for the due-now series), which one, how many for that key, and the day.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return array{key:string,stage:string,count:int,day:string}
 */
function mankai_portal_pay_reminders_state( $entity_id ) {
	$raw = get_post_meta( absint( $entity_id ), '_mankai_pay_reminder_stage', true );
	$raw = is_array( $raw ) ? $raw : array();
	return array(
		'key'   => (string) ( $raw['key'] ?? '' ),
		'stage' => (string) ( $raw['stage'] ?? '' ),
		'count' => absint( $raw['count'] ?? 0 ),
		'day'   => (string) ( $raw['day'] ?? '' ),
	);
}

/**
 * Whether today's reminder (or a later one) already went for this due date.
 * The due-now series counts its own (mankai_portal_pay_reminder_due_now_stage()).
 *
 * @param int                  $entity_id Session or invoice post ID.
 * @param array<string,string> $plan      mankai_portal_pay_reminders_plan().
 * @return bool
 */
function mankai_portal_pay_reminders_already_sent( $entity_id, array $plan ) {
	$state = mankai_portal_pay_reminders_state( $entity_id );
	if ( 'now' === $plan['key'] || $state['key'] !== $plan['key'] ) {
		return false;
	}
	return mankai_portal_pay_reminder_stage_rank( $state['stage'] ) >= mankai_portal_pay_reminder_stage_rank( $plan['stage'] );
}

/**
 * Note the reminder just sent.
 *
 * @param int                  $entity_id Session or invoice post ID.
 * @param array<string,string> $plan      mankai_portal_pay_reminders_plan().
 * @param string               $today_ymd Today, Y-m-d.
 * @return void
 */
function mankai_portal_pay_reminders_record( $entity_id, array $plan, $today_ymd ) {
	$state = mankai_portal_pay_reminders_state( $entity_id );
	update_post_meta(
		absint( $entity_id ),
		'_mankai_pay_reminder_stage',
		array(
			'key'   => (string) $plan['key'],
			'stage' => (string) $plan['stage'],
			'count' => $state['key'] === $plan['key'] ? $state['count'] + 1 : 1,
			'day'   => (string) $today_ymd,
			'at'    => time(),
		)
	);
}

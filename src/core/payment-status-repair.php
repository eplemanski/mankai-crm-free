<?php
/**
 * One-time repair of saved payment states that lag one payment behind (2026-11).
 *
 * Until 2026-11-03 the staff Record payment form, the phone sheet, the quick-create modal and a
 * client's gift card on a session announced a payment with the balance read before it was saved,
 * so what ran on the announcement saved the state from one payment earlier: an invoice paid in one
 * go kept "open", one paid off kept "partial", and a paid-off session was not flagged as paid.
 *
 * This recomputes those saved states once, from the ledger, with the function the payment path
 * uses (mankai_portal_compute_invoice_billing_status(), and the paid-off rule of
 * mankai_portal_maybe_mark_entity_paid()). It only ever moves a state forward, the way the bug
 * held it back: open or overdue to partial or paid, partial to paid, and a missing paid-off flag
 * on a session to set. It never un-pays anything (a paid invoice whose payments the ledger does not
 * count, such as one in another currency, would otherwise start getting reminders), never touches
 * drafts, canceled or refunded invoices, print order receipts, the system account, $0 invoices or
 * anything in the trash, never writes amounts or payments, and sends nothing.
 *
 * It runs in batches from staff page loads and the automation cron until it has seen every invoice
 * and session, then latches. What it changed is listed under System health.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the repair's progress and what it changed. */
if ( ! defined( 'MANKAI_PORTAL_STATUS_REPAIR_OPTION' ) ) {
	define( 'MANKAI_PORTAL_STATUS_REPAIR_OPTION', 'mankai_portal_payment_status_repair_v1' );
}

/**
 * The repair's progress and what it changed.
 *
 * @return array{state:string,phase:string,cursor:int,scanned:int,invoices:array<int,string>,sessions:array<int,int>,finished:string}
 */
function mankai_portal_status_repair_report() {
	$raw = get_option( MANKAI_PORTAL_STATUS_REPAIR_OPTION, array() );
	return array_merge(
		array(
			'state'    => '',
			'phase'    => 'invoices',
			'cursor'   => 0,
			'scanned'  => 0,
			'invoices' => array(),
			'sessions' => array(),
			'finished' => '',
		),
		is_array( $raw ) ? $raw : array()
	);
}

/**
 * How far a saved invoice state says the client has paid: nothing, some, all; -1 for any other state.
 *
 * @param string $status Invoice status slug.
 * @return int
 */
function mankai_portal_status_repair_rank( $status ) {
	$ranks = array(
		'open'    => 0,
		'overdue' => 0,
		'partial' => 1,
		'paid'    => 2,
	);
	return $ranks[ (string) $status ] ?? -1;
}

/**
 * The next published posts of a type after an ID, oldest first.
 *
 * @param string $post_type Post type.
 * @param int    $after     Last ID already seen.
 * @param int    $limit     Batch size.
 * @return int[]
 */
function mankai_portal_status_repair_next_ids( $post_type, $after, $limit ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time batched scan by ID.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", (string) $post_type, absint( $after ), absint( $limit ) ) );
	return array_map( 'absint', (array) $ids );
}

/**
 * Move one invoice's saved status forward to what its ledger says, when the bug held it back.
 *
 * @param int $invoice_id Invoice post ID.
 * @return string '' when left alone, else "old>new".
 */
function mankai_portal_status_repair_invoice( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	$stored     = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true ) );
	$print      = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) ? (string) MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER : 'print_order';
	$system     = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY' ) ? (string) MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY : '';
	if ( 'publish' !== get_post_status( $invoice_id ) || ! in_array( $stored, array( 'open', 'overdue', 'partial' ), true )
		|| (string) get_post_meta( $invoice_id, 'mankai_invoice_type', true ) === $print || ( '' !== $system && '' !== (string) get_post_meta( $invoice_id, $system, true ) )
		|| ! function_exists( 'mankai_portal_compute_invoice_billing_status' ) ) {
		return '';
	}
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $invoice_id );
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( (float) mankai_portal_get_billable_total_amount( $invoice_id ) <= $tol ) {
		return '';
	}
	$computed = sanitize_key( (string) mankai_portal_compute_invoice_billing_status( $invoice_id ) );
	if ( mankai_portal_status_repair_rank( $computed ) <= mankai_portal_status_repair_rank( $stored ) ) {
		return '';
	}
	update_post_meta( $invoice_id, 'mankai_invoice_status', $computed );
	return $stored . '>' . $computed;
}

/**
 * Flag a paid-off session as paid when the bug left the flag unset (mankai_portal_maybe_mark_entity_paid()'s rule).
 *
 * @param int $session_id Session post ID.
 * @return bool Whether the flag was set.
 */
function mankai_portal_status_repair_session( $session_id ) {
	$session_id = absint( $session_id );
	$closed     = array( 'canceled', 'cancelled', 'paused', 'archived' );
	if ( 'publish' !== get_post_status( $session_id ) || get_post_meta( $session_id, 'mankai_payment_fully_received', true )
		|| in_array( (string) get_post_meta( $session_id, 'mankai_session_status', true ), $closed, true ) ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $session_id );
	}
	$tol    = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$ledger = mankai_portal_get_ledger_summary( $session_id );
	if ( (float) mankai_portal_get_billable_total_amount( $session_id ) <= $tol || (int) ( $ledger['count_completed'] ?? 0 ) < 1 || mankai_portal_calc_remaining( $session_id ) > 0 ) {
		return false;
	}
	update_post_meta( $session_id, 'mankai_payment_fully_received', 1 );
	update_post_meta( $session_id, 'mankai_payment_fully_received_at', current_time( 'mysql' ) );
	return true;
}

/**
 * Repair one batch: invoices first, then sessions, then latch.
 *
 * @param int $limit Posts per batch.
 * @return array<string,mixed> The report after the batch.
 */
function mankai_portal_status_repair_step( $limit = 50 ) {
	$report = mankai_portal_status_repair_report();
	if ( 'done' === $report['state'] ) {
		return $report;
	}
	$invoices        = 'invoices' === $report['phase'];
	$report['state'] = 'running';
	$ids             = mankai_portal_status_repair_next_ids( $invoices ? MANKAI_PORTAL_INVOICE_CPT : MANKAI_PORTAL_SESSION_CPT, $report['cursor'], $limit );
	foreach ( $ids as $id ) {
		++$report['scanned'];
		$report['cursor'] = $id;
		$change           = $invoices ? mankai_portal_status_repair_invoice( $id ) : mankai_portal_status_repair_session( $id );
		if ( $invoices && '' !== $change ) {
			$report['invoices'][ $id ] = $change;
		} elseif ( ! $invoices && $change ) {
			$report['sessions'][] = $id;
		}
	}
	if ( count( $ids ) < $limit ) {
		$report['phase']  = 'sessions';
		$report['cursor'] = 0;
		if ( ! $invoices ) {
			$report['state']    = 'done';
			$report['finished'] = current_time( 'mysql' );
		}
	}
	update_option( MANKAI_PORTAL_STATUS_REPAIR_OPTION, $report, false );
	return $report;
}

/**
 * Run a few batches, one runner at a time, until the repair is done: from a staff page load (one
 * batch, so no page waits long) or the automation cron (more).
 *
 * @return void
 */
function mankai_portal_status_repair_maybe_run() {
	if ( 'done' === mankai_portal_status_repair_report()['state'] || get_transient( 'mankai_portal_payment_status_repair_lock' ) ) {
		return;
	}
	$cron = function_exists( 'wp_doing_cron' ) && wp_doing_cron();
	if ( ! $cron && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	set_transient( 'mankai_portal_payment_status_repair_lock', 1, MINUTE_IN_SECONDS );
	for ( $i = $cron ? 20 : 1; $i > 0; $i-- ) {
		if ( 'done' === mankai_portal_status_repair_step( 50 )['state'] ) {
			break;
		}
	}
	delete_transient( 'mankai_portal_payment_status_repair_lock' );
}
add_action( 'admin_init', 'mankai_portal_status_repair_maybe_run', 40 );
add_action( 'mankai_portal_automation_cron', 'mankai_portal_status_repair_maybe_run', 46 );

/**
 * The repair's row under System health: what it changed, by record.
 *
 * @param array<int,array<string,string>> $checks Health check rows.
 * @return array<int,array<string,string>>
 */
function mankai_portal_status_repair_health_row( $checks ) {
	$report = mankai_portal_status_repair_report();
	$parts  = array();
	foreach ( $report['invoices'] as $id => $change ) {
		$parts[] = '#' . absint( $id ) . ' ' . str_replace( '>', ' to ', (string) $change );
	}
	$value    = '' === $report['state'] ? __( 'not run yet', 'mankai-crm' ) : sprintf(
		/* translators: 1: invoices whose status was corrected, 2: sessions flagged paid, 3: records checked */
		__( '%1$d invoice statuses and %2$d session paid flags corrected, %3$d records checked', 'mankai-crm' ),
		count( $report['invoices'] ),
		count( $report['sessions'] ),
		absint( $report['scanned'] )
	);
	$detail   = sprintf(
		/* translators: 1: invoices changed (#id old to new), 2: session IDs flagged paid */
		__( 'Invoices: %1$s. Sessions flagged paid: %2$s.', 'mankai-crm' ),
		$parts ? implode( ', ', $parts ) : __( 'none', 'mankai-crm' ),
		$report['sessions'] ? '#' . implode( ', #', array_map( 'absint', $report['sessions'] ) ) : __( 'none', 'mankai-crm' )
	);
	$checks[] = array(
		'id'     => 'payment_status_repair',
		'label'  => __( 'Payment status repair', 'mankai-crm' ),
		'status' => 'running' === $report['state'] ? 'warn' : 'ok',
		'value'  => $value,
		'detail' => $detail,
		'group'  => 'database',
	);
	return $checks;
}
add_filter( 'mankai_portal_health_checks', 'mankai_portal_status_repair_health_row' );

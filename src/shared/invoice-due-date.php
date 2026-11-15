<?php
/**
 * Standalone invoice due dates.
 *
 * Every standalone invoice (mankai_crm_invoice) has a due date: the one the invoice
 * editor stored (`next_due_date_override`), or, when none is stored, the day
 * the invoice was issued (post_date, site timezone) plus the Settings default
 * "Invoices are due N days after they're issued" (`invoicing.invoice_due_days`).
 *
 * The first payment an invoice asks for is due on that date and is overdue only
 * after it: the whole balance for pay in full; the payment plan fee and then the
 * deposit for deposit + plan. Once the deposit is in, installments follow the
 * plan schedule (billing_start_date / billing_due_day).
 *
 * The ledger (shared/ledger.php) calls these helpers for every account. They
 * return null for sessions and anything else that is not a mankai_crm_invoice post, so
 * those keep the ledger's own rules. Loaded right after shared/ledger.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a post is a standalone invoice (mankai_crm_invoice), the accounts these rules cover.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_invoice_is_standalone( $post_id ) {
	$post_id = absint( $post_id );
	return $post_id > 0 && defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $post_id );
}

/**
 * Settings default: days after issue an invoice without its own due date is due.
 *
 * @return int 0-365.
 */
function mankai_portal_invoice_default_due_days() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$days     = $settings['invoicing']['invoice_due_days'] ?? 14;

	return min( 365, max( 0, absint( $days ) ) );
}

/**
 * The invoice's due date: its own (`next_due_date_override`) when set, else issue date + the Settings default.
 *
 * @param int $invoice_id Invoice post ID (mankai_crm_invoice).
 * @return string Y-m-d, or '' when the post is not a standalone invoice.
 */
function mankai_portal_invoice_due_date( int $invoice_id ): string {
	if ( ! mankai_portal_invoice_is_standalone( $invoice_id ) ) {
		return '';
	}

	$own = sanitize_text_field( (string) get_post_meta( $invoice_id, 'mankai_next_due_date_override', true ) );
	$due = '' !== $own ? mankai_portal_parse_date_ymd( $own ) : null;
	if ( $due instanceof DateTimeImmutable ) {
		return $due->format( 'Y-m-d' );
	}

	// post_date is already site-local; a never-dated draft stores zeros.
	$issued_raw = (string) get_post_field( 'post_date', $invoice_id, 'raw' );
	$issued     = ( '' !== $issued_raw && 0 !== strpos( $issued_raw, '0000' ) ) ? mankai_portal_parse_date_ymd( $issued_raw ) : null;
	if ( ! $issued instanceof DateTimeImmutable ) {
		return '';
	}

	return $issued->modify( '+' . mankai_portal_invoice_default_due_days() . ' days' )->format( 'Y-m-d' );
}

/**
 * Store (or clear) an invoice's own due date.
 *
 * The caller checks the nonce and the staff permission; this only validates
 * the value. An empty string clears it, so the Settings default applies again.
 *
 * @param int    $invoice_id Invoice post ID (mankai_crm_invoice).
 * @param string $ymd        Y-m-d, or '' to clear.
 * @return bool False when the post is not a standalone invoice or the date is not a real Y-m-d.
 */
function mankai_portal_invoice_set_due_date( int $invoice_id, string $ymd ): bool {
	if ( ! mankai_portal_invoice_is_standalone( $invoice_id ) ) {
		return false;
	}

	$ymd = trim( $ymd );
	if ( '' === $ymd ) {
		delete_post_meta( $invoice_id, 'mankai_next_due_date_override' );
	} else {
		$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $ymd ) {
			return false;
		}
		update_post_meta( $invoice_id, 'mankai_next_due_date_override', $ymd );
	}

	// The stored status may have been "overdue" under the old date.
	mankai_portal_sync_cp_invoice_status_from_ledger( $invoice_id );

	return true;
}

/**
 * Which first payment an unpaid invoice still owes; it is due on the invoice's due date.
 *
 * Classifies the payment mode the way the ledger does: anything but exactly
 * `pay_in_full` goes down the deposit path.
 *
 * @param int $invoice_id Invoice post ID (mankai_crm_invoice) with a balance left.
 * @return string balance|plan_fee|deposit, or '' once the deposit is in (plan installments take over).
 */
function mankai_portal_invoice_first_payment_owed( $invoice_id ) {
	if ( 'pay_in_full' === mankai_portal_get_payment_mode( $invoice_id ) ) {
		return 'balance';
	}
	if ( mankai_portal_calc_finance_charge_remaining( $invoice_id ) > MANKAI_PORTAL_TOLERANCE ) {
		return 'plan_fee';
	}

	return mankai_portal_is_deposit_satisfied( $invoice_id ) ? '' : 'deposit';
}

/**
 * Next due date for a standalone invoice, in the ledger's shape.
 *
 * Called by mankai_portal_calc_next_due_date() before it reads the entity status,
 * because an invoice's status is itself computed from its due date.
 *
 * @param int   $project_id Any ledger account ID.
 * @param float $remaining  Balance left on it.
 * @return array{label:string,date:DateTimeImmutable|null}|null Null when it is not a standalone invoice.
 */
function mankai_portal_invoice_calc_next_due_date( $project_id, $remaining ) {
	if ( ! mankai_portal_invoice_is_standalone( $project_id ) ) {
		return null;
	}
	if ( (float) $remaining <= MANKAI_PORTAL_TOLERANCE ) {
		return array(
			'label' => __( 'Paid', 'mankai-crm' ),
			'date'  => null,
		);
	}

	$owed = mankai_portal_invoice_first_payment_owed( $project_id );
	if ( '' === $owed ) {
		return mankai_portal_calc_plan_installment_due_date( $project_id, false );
	}

	$ymd = mankai_portal_invoice_due_date( (int) $project_id );
	$due = '' !== $ymd ? mankai_portal_parse_date_ymd( $ymd ) : null;
	if ( ! $due instanceof DateTimeImmutable ) {
		return array(
			'label' => __( 'Due now', 'mankai-crm' ),
			'date'  => null,
		);
	}

	$labels = array(
		/* translators: %s: the invoice's due date. */
		'balance'  => __( 'Due %s', 'mankai-crm' ),
		/* translators: %s: the invoice's due date. */
		'plan_fee' => __( 'Payment plan fee due %s', 'mankai-crm' ),
		/* translators: %s: the invoice's due date. */
		'deposit'  => __( 'Deposit due %s', 'mankai-crm' ),
	);

	return array(
		'label' => sprintf( $labels[ $owed ], mankai_portal_date_i18n( $due ) ),
		'date'  => $due,
	);
}

/**
 * Whether a standalone invoice's first payment (balance, plan fee or deposit) is past its due date.
 *
 * Called by mankai_portal_is_overdue() once status, balance and milestone checks
 * have passed, and by the balance-urgency read.
 *
 * @param int $project_id Any ledger account ID.
 * @return bool|null Null when it is not a standalone invoice or its deposit is in (the plan schedule decides).
 */
function mankai_portal_invoice_first_payment_overdue( $project_id ) {
	if ( ! mankai_portal_invoice_is_standalone( $project_id ) || '' === mankai_portal_invoice_first_payment_owed( $project_id ) ) {
		return null;
	}

	$due = mankai_portal_invoice_due_date( (int) $project_id );
	if ( '' === $due ) {
		return false;
	}
	$today = new DateTimeImmutable( 'now', wp_timezone() );

	return $today->format( 'Y-m-d' ) > $due;
}

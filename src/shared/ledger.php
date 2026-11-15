<?php
/**
 * Shared polymorphic ledger calculators.
 *
 * Session and invoice post IDs go through the same public names
 * (MANKAI_PORTAL_SESSION_CPT, MANKAI_PORTAL_INVOICE_CPT); the `project` in many of
 * them is historical (frozen names), not a type restriction.
 * Loaded from bootstrap before invoices, sessions, portal, and payments.
 *
 * Every function here is declared once, bare: a second definition of one of these names (another
 * plugin, a stray copy) is a fatal "Cannot redeclare", never a silent swap of the balance math.
 * What they call is loaded by the bootstrap manifest before any of them runs: entity status and the
 * ledger query (required below), coupon credit, phase billing (shared/billing-mode.php,
 * shared/milestones.php), invoice line-item tax (features/invoices/sales-tax.php) and the due-date
 * rules (shared/invoice-due-date.php). They are called directly, so a missing one fails loudly
 * instead of reading as $0.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/entity-status.php';
require_once __DIR__ . '/ledger-query.php';

/**
 * Returns the cached totals of completed payments for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return array Paid amount, completed and installment counts, deposit flag, and currency mismatch count.
 */
function mankai_portal_get_ledger_summary( $project_id ) {
	if ( ! isset( $GLOBALS['mankai_portal_ledger_summary_cache'] ) || ! is_array( $GLOBALS['mankai_portal_ledger_summary_cache'] ) ) {
		$GLOBALS['mankai_portal_ledger_summary_cache'] = array();
	}

	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return array(
			'paid_to_date'            => 0.0,
			'count_completed'         => 0,
			'count_installments'      => 0,
			'has_deposit_payment'     => false,
			'currency_mismatch_count' => 0,
		);
	}

	if ( isset( $GLOBALS['mankai_portal_ledger_summary_cache'][ $project_id ] ) ) {
		return $GLOBALS['mankai_portal_ledger_summary_cache'][ $project_id ];
	}

	// Phase-billed sessions: paid/counts roll up from linked mankai_crm_invoice, not payments keyed to the parent post.
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		$rollup = mankai_portal_project_milestone_financial_rollup( $project_id );
		$agg    = array(
			'paid_to_date'            => (float) ( $rollup['paid_to_date'] ?? 0.0 ),
			'count_completed'         => (int) ( $rollup['ledger_count_completed'] ?? 0 ),
			'count_installments'      => (int) ( $rollup['ledger_count_installments'] ?? 0 ),
			'has_deposit_payment'     => ! empty( $rollup['ledger_has_deposit_payment'] ),
			'currency_mismatch_count' => (int) ( $rollup['ledger_currency_mismatch_count'] ?? 0 ),
		);
		$GLOBALS['mankai_portal_ledger_summary_cache'][ $project_id ] = $agg;
		return $agg;
	}

	global $wpdb;

	$entity_currency = mankai_portal_get_currency( $project_id );
	$row             = $wpdb->get_row( mankai_portal_ledger_summary_sql( array( $project_id ), $entity_currency ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared in mankai_portal_ledger_summary_sql().

	$GLOBALS['mankai_portal_ledger_summary_cache'][ $project_id ] = mankai_portal_ledger_summary_from_row( (array) $row );

	return $GLOBALS['mankai_portal_ledger_summary_cache'][ $project_id ];
}

/**
 * Whether a payment's applies_to_project_balance value counts toward paid-to-date.
 *
 * The one PHP statement of the rule the ledger SQL above encodes as
 * `mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1'`: an absent
 * flag, an empty flag and '1' count; anything else (normally '0', record-only) does
 * not. Payment history, allocation and print-order listings use this rather than
 * restating it, so no screen shows a different set of payments than the balance
 * was computed from. get_post_meta() returns '' for an absent key.
 *
 * @param mixed $flag Raw meta value, or null when the key is absent.
 * @return bool
 */
function mankai_portal_ledger_balance_flag_counts( $flag ) {
	if ( null === $flag || false === $flag ) {
		return true;
	}
	if ( ! is_scalar( $flag ) ) {
		return false;
	}
	$flag = (string) $flag;
	return '' === $flag || '1' === $flag;
}

/**
 * Whether a payment's own currency lets it count toward an entity's balance.
 *
 * The one PHP statement of the rule {@see mankai_portal_get_ledger_summary()}'s SQL
 * encodes as
 *     ( mcur.meta_value IS NULL OR TRIM(mcur.meta_value) = '' OR UPPER(TRIM(mcur.meta_value)) = <entity> )
 * for a USD entity, and
 *     ( mcur.meta_value IS NOT NULL AND UPPER(TRIM(mcur.meta_value)) = <entity> )
 * for any other. Codified the same way mankai_portal_ledger_balance_flag_counts()
 * codifies the balance-flag rule, so a surface that lists or allocates "the
 * payments in this balance" can use it rather than restating the SQL.
 *
 * A payment with no currency of its own is legacy data, and legacy money is
 * USD ({@see mankai_portal_get_currency()}'s pinned fallback) - so it counts on a
 * USD entity and is a mismatch on any other. get_post_meta() returns '' for an
 * absent key, which is why blank and absent must behave identically.
 *
 * @param mixed  $payment_currency Raw `currency` meta on the payment, or null when absent.
 * @param string $entity_currency  The entity's own currency (uppercase ISO code).
 * @return bool
 */
function mankai_portal_ledger_payment_currency_counts( $payment_currency, $entity_currency ) {
	$entity = strtoupper( trim( (string) $entity_currency ) );
	if ( '' === $entity ) {
		$entity = 'USD';
	}

	$payment = is_scalar( $payment_currency ) ? strtoupper( trim( (string) $payment_currency ) ) : '';
	if ( '' === $payment ) {
		return 'USD' === $entity;
	}

	return $payment === $entity;
}

/**
 * Clears the in-request ledger summary cache for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return void Nothing is returned.
 */
function mankai_portal_invalidate_ledger_cache( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id || ! isset( $GLOBALS['mankai_portal_ledger_summary_cache'] ) || ! is_array( $GLOBALS['mankai_portal_ledger_summary_cache'] ) ) {
		return;
	}
	unset( $GLOBALS['mankai_portal_ledger_summary_cache'][ $project_id ] );

	// Payments target milestone invoice posts; clear the parent session rollup when an invoice ledger changes.
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $project_id ) ) {
		$inv_type = sanitize_key( (string) get_post_meta( $project_id, 'mankai_invoice_type', true ) );
		$ms_slug  = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) ? sanitize_key( (string) MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE ) : 'project_milestone';
		if ( $inv_type === $ms_slug ) {
			$src = absint( get_post_meta( $project_id, 'mankai_invoice_source_project_id', true ) );
			if ( $src && isset( $GLOBALS['mankai_portal_ledger_summary_cache'][ $src ] ) ) {
				unset( $GLOBALS['mankai_portal_ledger_summary_cache'][ $src ] );
			}
		}
	}
}

/**
 * Checks whether an entity has a completed payment that applies to its balance.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return bool True when any such payment exists.
 */
function mankai_portal_entity_has_completed_payments( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return false;
	}
	$summary = mankai_portal_get_ledger_summary( $entity_id );

	/*
	 * Currency-mismatched payments are excluded from count_completed so they
	 * cannot blend into paid_to_date - but money WAS taken, and this function
	 * gates total/snapshot locking ("can staff still edit the price?"). Adding
	 * the mismatch count back keeps that answer exactly what it was before the
	 * 2026-09 currency filter: any completed payment that applies to the
	 * balance, in any currency, locks the entity.
	 */
	$counted = (int) ( $summary['count_completed'] ?? 0 ) + (int) ( $summary['currency_mismatch_count'] ?? 0 );
	return $counted > 0;
}

/**
 * Returns the stored billable total snapshot for an entity.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return float|null Snapshot amount, or null when none is stored.
 */
function mankai_portal_get_billable_total_snapshot( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return null;
	}
	$val = get_post_meta( $entity_id, 'mankai_billable_total_snapshot', true );
	if ( '' === $val || false === $val ) {
		return null;
	}
	return (float) $val;
}

/**
 * Returns the stored tax total snapshot for an entity.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return float|null Snapshot amount, or null when none is stored.
 */
function mankai_portal_get_tax_total_snapshot( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return null;
	}
	$val = get_post_meta( $entity_id, 'mankai_tax_total_snapshot', true );
	if ( '' === $val || false === $val ) {
		return null;
	}
	return (float) $val;
}

/**
 * Returns the tax total for an entity, using the snapshot when one is stored.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return float Tax total.
 */
function mankai_portal_get_entity_tax_total( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return 0.0;
	}
	$snapshot = mankai_portal_get_tax_total_snapshot( $entity_id );
	if ( null !== $snapshot ) {
		return $snapshot;
	}
	$tax = (float) mankai_portal_sum_invoice_line_items_tax( $entity_id );
	$tax += (float) mankai_portal_calc_entity_base_package_sales_tax( $entity_id );
	return mankai_portal_round_money( $tax );
}

/**
 * Returns the contract total for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Contract total.
 */
function mankai_portal_get_total_amount( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 0.0;
	}
	// Milestone billing: contract value is the sum of milestone amounts, not parent `total_amount` meta.
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		$rollup = mankai_portal_project_milestone_financial_rollup( $project_id );
		return (float) ( $rollup['contract_total'] ?? 0.0 );
	}
	return mankai_portal_to_float( get_post_meta( $project_id, 'mankai_total_amount', true ) );
}

/**
 * Returns the finance charge percent stored on a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Percent, or zero when the stored value is negative.
 */
function mankai_portal_get_finance_charge_percent( $project_id ) {
	$pct = mankai_portal_to_float( get_post_meta( $project_id, 'mankai_finance_charge_percent', true ) );
	if ( $pct < 0 ) {
		$pct = 0;
	}
	return (float) $pct;
}

/**
 * Returns the payment mode for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return string Mode slug, or pay_in_full when none is stored.
 */
function mankai_portal_get_payment_mode( $project_id ) {
	$mode = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_payment_mode', true ) );
	return $mode ? $mode : 'pay_in_full';
}

/**
 * One-time finance/service charge amount (added upfront) for deposit+plan mode.
 * Charge = base_total * (percent/100).
 * Returns snapshot value when entity is locked (has payments).
 */
/**
 * Returns the one-time finance charge for deposit and plan mode.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Charge amount, or the stored snapshot when one exists.
 */
function mankai_portal_calc_finance_charge_amount( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 0.0;
	}

	// Milestone parents bill via per-phase invoices (pay in full on each); no parent-level finance charge.
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return 0.0;
	}

	$snap = get_post_meta( $project_id, 'mankai_finance_charge_snapshot', true );
	if ( '' !== $snap && false !== $snap ) {
		return (float) $snap;
	}

	if ( 'deposit_and_plan' !== mankai_portal_get_payment_mode( $project_id ) ) {
		return 0.0;
	}

	$pct = mankai_portal_get_finance_charge_percent( $project_id );
	if ( $pct <= 0 ) {
		return 0.0;
	}

	$base_total = mankai_portal_get_total_amount( $project_id );
	if ( $base_total <= 0 ) {
		return 0.0;
	}

	$charge = $base_total * ( $pct / 100 );
	return mankai_portal_round_money( $charge );
}

/**
 * Computes the billable total before a snapshot or coupon is applied.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Billable total.
 */
function mankai_portal_compute_billable_total_unlocked( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 0.0;
	}

	// Milestone billing: contract value is the sum of milestone row amounts (not package lines on the parent), plus the phases' sales tax on a plan that carries it (shared/phase-tax.php).
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		$rollup = mankai_portal_project_milestone_financial_rollup( $project_id );
		return (float) ( $rollup['contract_total'] ?? 0.0 ) + mankai_portal_phase_plan_tax_total( $project_id );
	}

	// Standalone invoices: total_amount meta = sum of pre-tax line amounts; tax is added here (see sales-tax.php).
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $project_id ) ) {
		$base_total = mankai_portal_get_total_amount( $project_id );
		$charge     = mankai_portal_calc_finance_charge_amount( $project_id );
		$tax        = (float) mankai_portal_sum_invoice_line_items_tax( $project_id );
		return mankai_portal_round_money( $base_total + $charge + $tax );
	}

	$base_total = mankai_portal_get_total_amount( $project_id );
	$charge     = mankai_portal_calc_finance_charge_amount( $project_id );
	$extras     = (float) mankai_portal_sum_invoice_line_items( $project_id );
	$tax_extras = (float) mankai_portal_sum_invoice_line_items_tax( $project_id );

	$base_pkg_tax = (float) mankai_portal_calc_entity_base_package_sales_tax( $project_id );

	return mankai_portal_round_money( $base_total + $charge + $extras + $tax_extras + $base_pkg_tax );
}

/**
 * Returns the billable total for a session or invoice after coupon credit.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Billable total.
 */
function mankai_portal_get_billable_total_amount( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 0.0;
	}
	// Milestone parents never use a parent-level billable snapshot; totals follow milestone rows + invoice rollups.
	$milestones = mankai_portal_project_entity_uses_milestone_billing( $project_id );
	$snapshot   = $milestones ? null : mankai_portal_get_billable_total_snapshot( $project_id );
	$total      = ( null !== $snapshot ) ? (float) $snapshot : mankai_portal_compute_billable_total_unlocked( $project_id );
	return mankai_portal_billable_total_after_coupon( $project_id, $total );
}

/**
 * Returns how much of the finance charge has been covered by payments.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Amount paid toward the charge.
 */
function mankai_portal_calc_finance_charge_paid( $project_id ) {
	$paid   = mankai_portal_calc_paid_to_date( $project_id );
	$charge = mankai_portal_calc_finance_charge_amount( $project_id );

	if ( $charge <= 0 ) {
		return 0.0;
	}

	return mankai_portal_round_money( min( $paid, $charge ) );
}

/**
 * Returns the unpaid portion of the finance charge.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Remaining charge.
 */
function mankai_portal_calc_finance_charge_remaining( $project_id ) {
	$charge = mankai_portal_calc_finance_charge_amount( $project_id );
	if ( $charge <= 0 ) {
		return 0.0;
	}

	$paid = mankai_portal_calc_finance_charge_paid( $project_id );
	$rem  = max( 0, $charge - $paid );

	if ( $rem <= MANKAI_PORTAL_TOLERANCE ) {
		return 0.0;
	}

	return mankai_portal_round_money( $rem );
}

/**
 * Returns the amount paid after the finance charge is covered.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Paid amount remaining after the charge.
 */
function mankai_portal_calc_paid_after_finance_charge( $project_id ) {
	$paid   = mankai_portal_calc_paid_to_date( $project_id );
	$charge = mankai_portal_calc_finance_charge_amount( $project_id );

	if ( $charge <= 0 ) {
		return mankai_portal_round_money( $paid );
	}

	$after = max( 0, $paid - $charge );
	return mankai_portal_round_money( $after );
}

/**
 * Returns the deposit percent for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return int|float Stored percent, or 25 when none is stored or the value is negative.
 */
function mankai_portal_get_deposit_percent( $project_id ) {
	$raw = get_post_meta( $project_id, 'mankai_deposit_percent', true );
	if ( '' === $raw || false === $raw ) {
		return 25;
	}
	$dp = (float) $raw;
	return $dp >= 0 ? $dp : 25;
}

/**
 * Returns the number of plan months stored on a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return int Month count, or zero when none is stored.
 */
function mankai_portal_get_plan_months( $project_id ) {
	$pm = absint( get_post_meta( $project_id, 'mankai_plan_months', true ) );
	return $pm > 0 ? $pm : 0;
}

/**
 * Returns the amount paid toward the entity balance.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Paid amount.
 */
function mankai_portal_calc_paid_to_date( $project_id ) {
	$summary = mankai_portal_get_ledger_summary( $project_id );
	return (float) $summary['paid_to_date'];
}

/**
 * Returns the unpaid balance for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Remaining balance.
 */
function mankai_portal_calc_remaining( $project_id ) {
	$project_id = absint( $project_id );
	// Milestone billing: remaining is invoice balances plus uninvoiced milestone amounts (no session-level invoice wallet); a phase with no invoice yet also owes the tax its invoice will carry (0 on a plan without tax).
	if ( $project_id && mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		$rollup = mankai_portal_project_milestone_financial_rollup( $project_id );
		return (float) ( $rollup['remaining'] ?? 0.0 ) + mankai_portal_phase_plan_tax_total( $project_id, true );
	}

	$total = mankai_portal_get_billable_total_amount( $project_id );
	$paid  = mankai_portal_calc_paid_to_date( $project_id );

	$remaining = max( 0, $total - $paid );
	if ( $remaining <= MANKAI_PORTAL_TOLERANCE ) {
		return 0.0;
	}
	return mankai_portal_round_money( $remaining );
}

/**
 * Returns the deposit amount required for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Required deposit.
 */
function mankai_portal_calc_deposit_required( $project_id ) {
	$project_id = absint( $project_id );
	if ( $project_id && mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return 0.0;
	}
	$total           = mankai_portal_get_billable_total_amount( $project_id );
	$deposit_percent = mankai_portal_get_deposit_percent( $project_id );
	$deposit         = $total * ( $deposit_percent / 100 );

	return mankai_portal_round_money( $deposit );
}

/**
 * Installments completed:
 * Count "installment-ish" payments. If you want more exact classification,
 * ensure your payment_type meta is set correctly.
 */
/**
 * Returns the count of completed installment payments.
 *
 * @param int $project_id Session or invoice post ID.
 * @return int Installment count.
 */
function mankai_portal_calc_installments_completed( $project_id ) {
	$summary = mankai_portal_get_ledger_summary( $project_id );

	$count_installments = (int) $summary['count_installments'];

	// If you record deposit payments with payment_type=deposit, you can treat those separately.
	// Only installment/payoff/pay_in_full rows count, never a deposit: a booked retainer (payment_category retainer, typed pay_in_full before 2026-09-24) is paid before the plan starts.
	return max( 0, $count_installments );
}

/**
 * Retainer still owed on a session. Any ledger payment counts toward it.
 *
 * @param int $entity_id Session or invoice ID.
 * @return float
 */
/**
 * Returns the retainer still owed on a session or invoice.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return float Unpaid retainer.
 */
function mankai_portal_unpaid_retainer_amount( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return 0.0;
	}

	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$retainer = mankai_portal_to_float( get_post_meta( $entity_id, 'mankai_retainer_amount', true ) );
	$retainer = mankai_portal_apply_retainer_coupon_relief( $entity_id, $retainer, false ); // Before tax.
	if ( $retainer <= $tol ) {
		return 0.0;
	}
	if ( get_post_meta( $entity_id, 'mankai_retainer_paid', true ) ) {
		return 0.0;
	}

	$paid = (float) mankai_portal_calc_paid_to_date( $entity_id );
	$left = $retainer - $paid;
	if ( $left <= $tol ) {
		return 0.0;
	}

	$remaining = (float) mankai_portal_calc_remaining( $entity_id );
	if ( $remaining <= $tol ) {
		return 0.0;
	}

	$out = min( $left, $remaining );
	return mankai_portal_round_money( $out );
}

/**
 * Returns the minimum amount due now for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return float Minimum due.
 */
function mankai_portal_calc_min_due( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 0.0;
	}

	// Phase billing: no installment ladder on the session post; pay toward each invoice account.
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return 0.0;
	}

	// No stored-status short-circuit here. For Sessions
	// mankai_portal_get_project_status() returns *stored* meta (session_status);
	// only the Invoice branch is computed. A stale stored
	// 'paid' therefore used to force min-due to 0 even when the derived
	// ledger said money was still owed — e.g. a line item added after the
	// final payment (audit A6-25). The derived remaining below is the single
	// source of truth, and it already returns 0 when nothing is left, so the
	// short-circuit could only ever under-state the balance.

	$remaining = mankai_portal_calc_remaining( $project_id );
	$mode      = mankai_portal_get_payment_mode( $project_id );

	if ( $remaining <= MANKAI_PORTAL_TOLERANCE ) {
		return 0.0;
	}

	$retainer_due = mankai_portal_unpaid_retainer_amount( $project_id );
	if ( $retainer_due > MANKAI_PORTAL_TOLERANCE ) {
		return mankai_portal_round_money( min( $retainer_due, $remaining ) );
	}

	// Pay in full: min due is remaining.
	if ( 'pay_in_full' === $mode ) {
		return mankai_portal_round_money( $remaining );
	}

	// Deposit + plan with optional one-time finance charge (paid first).
	$finance_due = mankai_portal_calc_finance_charge_remaining( $project_id );

	// Finance charge not satisfied => min due is finance charge remainder.
	if ( $finance_due > MANKAI_PORTAL_TOLERANCE ) {
		$finance_due = min( $finance_due, $remaining );
		return mankai_portal_round_money( $finance_due );
	}

	$deposit_required = mankai_portal_calc_deposit_required( $project_id );
	$paid_after_fin   = mankai_portal_calc_paid_after_finance_charge( $project_id );

	// Deposit not satisfied => min due is deposit remainder.
	if ( $paid_after_fin < ( $deposit_required - MANKAI_PORTAL_TOLERANCE ) ) {
		$deposit_due = max( 0, $deposit_required - $paid_after_fin );
		$deposit_due = min( $deposit_due, $remaining );
		return mankai_portal_round_money( $deposit_due );
	}

	// Deposit satisfied => monthly schedule.
	$plan_months       = mankai_portal_get_plan_months( $project_id );
	$installments_done = mankai_portal_calc_installments_completed( $project_id );
	$remaining_months  = max( 1, $plan_months - $installments_done );

	$base_due = 0.0;

	// Optional fixed monthly mode (stored once in meta).
	if ( MANKAI_PORTAL_USE_FIXED_MONTHLY_AMOUNT ) {
		$fixed = mankai_portal_to_float( get_post_meta( $project_id, 'mankai_original_monthly_amount', true ) );
		if ( $fixed > 0 ) {
			$base_due = (float) $fixed;
		}
	}

	if ( $base_due <= 0 ) {
		$base_due = (float) ( $remaining / $remaining_months );
	}

	$base_due = mankai_portal_round_money( $base_due );

	$min_due = min( $base_due, $remaining );

	return mankai_portal_round_money( $min_due );
}


/*
-------------------------------------------------------------------------
 * Currency, pay URLs and due-date calculators.
 *
 * Moved verbatim from src/features/projects/domain.php (PRM-04) so the money
 * engine no longer lives inside the folder being deleted. Names are frozen
 * (ARCHITECTURE_DECISIONS.md D3) -- mankai_portal_get_currency() alone has ~81
 * call sites -- and the `project_` prefix is historical, not a type
 * restriction: every one of these takes a Session or invoice id.
 *
 * Declared bare like every function in this file: a wrapper would mask a
 * redeclare instead of failing loudly.
 *
 * Phase billing checks (mankai_portal_project_entity_uses_milestone_billing(),
 * mankai_portal_project_milestone_has_any_overdue_invoice()) come from
 * shared/billing-mode.php and shared/milestones.php.
 * ----------------------------------------------------------------------
 */

/**
 * The currency one Session, invoice or payment post is denominated in.
 *
 * 2026-09 multi-currency audit. The no-meta fallback used to be
 * mankai_portal_get_default_currency(), which is read live from site settings - so a
 * record with no `currency` meta was priced in whatever the site default happened
 * to be AT EVERY READ. Changing the site default therefore silently re-priced
 * every legacy record, retroactively, with no write anywhere: a $1,000 invoice
 * became a £1,000 invoice.
 *
 * The fallback is now the literal 'USD'. Every normal creation path in this
 * codebase writes the literal 'USD' today ({@see mankai_portal_launch_usd_only()} is
 * on by default and {@see mankai_portal_sanitize_currency_meta()} forces it), so a
 * record with no meta either predates the meta key or came from an unusual path.
 * In both cases 'USD' is the only safe assumption - never "whatever is
 * configured right now". {@see mankai_portal_currency_backfill_step()} writes the
 * same literal onto existing rows so stored data and this fallback agree.
 *
 * @param int $project_id Session, Project, invoice or payment post ID.
 * @return string Uppercase ISO code.
 */
function mankai_portal_get_currency( $project_id ) {
	$cur = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_currency', true ) );
	if ( $cur ) {
		return strtoupper( $cur );
	}
	return 'USD';
}

/**
 * Days before the session the remaining balance becomes due (ask window).
 * Stored as booking.pay_in_full_balance_due_days_before_session; applies to
 * both pay-in-full and deposit remainder (not milestone invoices).
 *
 * @return int 0–365
 */
function mankai_portal_get_session_balance_due_days_before_session() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$booking  = is_array( $settings['booking'] ?? null ) ? $settings['booking'] : array();
	$defaults = function_exists( 'mankai_portal_get_portal_foundation_defaults' ) ? mankai_portal_get_portal_foundation_defaults() : array();
	$def_days = isset( $defaults['booking']['pay_in_full_balance_due_days_before_session'] )
		? absint( $defaults['booking']['pay_in_full_balance_due_days_before_session'] )
		: 14;
	$days     = isset( $booking['pay_in_full_balance_due_days_before_session'] )
		? absint( $booking['pay_in_full_balance_due_days_before_session'] )
		: $def_days;

	return min( 365, max( 0, $days ) );
}

/**
 * Calendar-day remainder timing. Overdue only after the session date;
 * "due soon" starts N days before the session.
 *
 * @param DateTimeImmutable $session_day Start of the session's local day.
 * @param int               $days_before Ask-window size (0 = due on session day).
 * @param DateTimeImmutable $today       Start of today (or any instant; Y-m-d is used).
 * @return string scheduled|due_soon|overdue
 */
function mankai_portal_session_remainder_timing_state( DateTimeImmutable $session_day, $days_before, DateTimeImmutable $today ) {
	$days_before = min( 365, max( 0, (int) $days_before ) );
	$session_ymd = $session_day->format( 'Y-m-d' );
	$today_ymd   = $today->format( 'Y-m-d' );
	if ( $today_ymd > $session_ymd ) {
		return 'overdue';
	}
	$ask = $session_day->modify( '-' . $days_before . ' days' );
	if ( $today_ymd >= $ask->format( 'Y-m-d' ) ) {
		return 'due_soon';
	}

	return 'scheduled';
}

/**
 * Whether this session's leftover balance uses the days-before-session rule.
 * Pay-in-full and deposit/retainer remainder share this path. Milestone
 * parents and deposit+plan installments do not.
 *
 * @param int $project_id Session post ID.
 * @return bool
 */
function mankai_portal_session_uses_remainder_due_schedule( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return false;
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $project_id ) ) {
		return false;
	}
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return false;
	}
	if ( 'pay_in_full' !== mankai_portal_get_payment_mode( $project_id ) ) {
		return false;
	}

	return true;
}

/**
 * Session calendar day (start of local day) or null.
 *
 * @param int $project_id Session post ID.
 * @return DateTimeImmutable|null
 */
function mankai_portal_session_remainder_pay_by_date( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return null;
	}
	$session_day = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_session_date', true ) );
	if ( '' === $session_day ) {
		return null;
	}
	$dt = mankai_portal_parse_date_ymd( $session_day );

	return $dt instanceof DateTimeImmutable ? $dt : null;
}

/**
 * Remaining-balance urgency for a session (deposit or pay-in-full remainder).
 *
 * @param int $project_id Session or other ledger entity.
 * @return string none|due_now|scheduled|due_soon|overdue
 */
function mankai_portal_session_balance_urgency( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return 'none';
	}
	if ( mankai_portal_calc_remaining( $project_id ) <= MANKAI_PORTAL_TOLERANCE ) {
		return 'none';
	}
	$status = mankai_portal_get_project_status( $project_id );
	if ( ! mankai_portal_entity_status_allows_installment_overdue( $project_id, $status ) ) {
		return 'none';
	}
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return mankai_portal_is_overdue( $project_id ) ? 'overdue' : 'scheduled';
	}
	if ( 'pay_in_full' !== mankai_portal_get_payment_mode( $project_id ) ) {
		if ( mankai_portal_is_overdue( $project_id ) ) {
			return 'overdue';
		}
		// An invoice's deposit that is not late yet is still being asked for.
		return false === mankai_portal_invoice_first_payment_overdue( $project_id ) ? 'due_now' : 'scheduled';
	}

	$today = function_exists( 'wp_timezone' )
		? new DateTimeImmutable( 'now', wp_timezone() )
		: new DateTimeImmutable( 'now' );

	$retainer_left = (float) mankai_portal_unpaid_retainer_amount( $project_id );
	$pay_by        = mankai_portal_session_remainder_pay_by_date( $project_id );
	if ( $retainer_left > MANKAI_PORTAL_TOLERANCE ) {
		if ( $pay_by instanceof DateTimeImmutable && $today->format( 'Y-m-d' ) > $pay_by->format( 'Y-m-d' ) ) {
			return 'overdue';
		}
		return 'due_now';
	}

	$due_override = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_next_due_date_override', true ) );
	$dt_due       = $due_override ? mankai_portal_parse_date_ymd( $due_override ) : null;
	if ( $dt_due instanceof DateTimeImmutable ) {
		if ( $today->format( 'Y-m-d' ) > $dt_due->format( 'Y-m-d' ) ) {
			return 'overdue';
		}
		$days = mankai_portal_get_session_balance_due_days_before_session();
		$ask  = $dt_due->modify( '-' . $days . ' days' );
		if ( $today->format( 'Y-m-d' ) >= $ask->format( 'Y-m-d' ) ) {
			return 'due_soon';
		}
		return 'scheduled';
	}

	if ( ! mankai_portal_session_uses_remainder_due_schedule( $project_id ) ) {
		return 'due_now';
	}
	if ( ! $pay_by instanceof DateTimeImmutable ) {
		return 'scheduled';
	}

	return mankai_portal_session_remainder_timing_state(
		$pay_by,
		mankai_portal_get_session_balance_due_days_before_session(),
		$today
	);
}

/**
 * Remaining balance is inside the days-before-session ask window (not overdue).
 *
 * @param int $project_id Session or ledger entity.
 * @return bool
 */
function mankai_portal_is_payment_due_soon( $project_id ) {
	return 'due_soon' === mankai_portal_session_balance_urgency( $project_id );
}

/**
 * Financial rollups for phase-billed (milestone-mode) sessions.
 *
 * Single source of truth for session-level money in milestone mode (no package `total_amount`, no session invoice):
 * - contract_total: sum of positive milestone row `amount`
 * - paid_to_date: sum of {@see mankai_portal_get_ledger_summary()} `paid_to_date` on each distinct linked milestone invoice
 * - remaining: sum of {@see mankai_portal_calc_remaining()} on each linked invoice, plus full row `amount` for milestones not yet invoiced
 *
 * Currency (2026-09 multi-currency audit): milestone row `amount` values carry no
 * currency of their own - they are denominated in the PARENT's currency. A linked
 * invoice raised in a different currency therefore cannot be added to the parent's
 * money without a conversion this plugin does not do, so it is treated as though
 * the phase had not been invoiced yet (its own row `amount` counts toward
 * `remaining`, its ledger is left out of `paid_to_date` and the counts, and it is
 * left out of `invoice_ids`) and reported in `ledger_currency_mismatch_count`.
 * Every figure this returns is then wholly in the parent's currency - so the running
 * sums round to THAT currency's minor unit ({@see mankai_portal_round_money_for_currency()})
 * rather than to a presumed two decimals. This function is the one rollup that already
 * resolves and enforces a single currency for its own arithmetic, which is why it uses
 * the currency-aware rounder while the ~165 other mankai_portal_round_money() call sites -
 * entity math that never resolves a currency at all - deliberately do not.
 *
 * @param int $project_id Session post ID.
 * @return array{
 *   contract_total: float,
 *   paid_to_date: float,
 *   remaining: float,
 *   invoice_ids: int[],
 *   ledger_count_completed: int,
 *   ledger_count_installments: int,
 *   ledger_has_deposit_payment: bool,
 *   ledger_currency_mismatch_count: int
 * }
 */
function mankai_portal_project_milestone_financial_rollup( $project_id ) {
	$project_id = absint( $project_id );
	$empty      = array(
		'contract_total'                 => 0.0,
		'paid_to_date'                   => 0.0,
		'remaining'                      => 0.0,
		'invoice_ids'                    => array(),
		'ledger_count_completed'         => 0,
		'ledger_count_installments'      => 0,
		'ledger_has_deposit_payment'     => false,
		'ledger_currency_mismatch_count' => 0,
	);
	if ( $project_id < 1 || ! mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return $empty;
	}

	$parent_currency = strtoupper( trim( (string) mankai_portal_get_currency( $project_id ) ) );
	if ( '' === $parent_currency ) {
		$parent_currency = 'USD';
	}

	$contract_total    = 0.0;
	$remaining         = 0.0;
	$seen_invoices     = array();
	$mismatch_invoices = array();

	foreach ( (array) mankai_portal_get_project_milestones( $project_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$row_amt = 0.0;
		if ( isset( $row['amount'] ) ) {
			$row_amt = mankai_portal_to_float( (string) $row['amount'] );
		} elseif ( isset( $row['amount'] ) ) {
			$row_amt = (float) $row['amount'];
		}
		if ( $row_amt > 0 ) {
			$contract_total = mankai_portal_round_money_for_currency( $contract_total + $row_amt, $parent_currency );
		}

		$iid    = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		$inv_ok = $iid > 0 && (
			mankai_portal_milestone_invoice_post_is_linkable( $iid )
		);
		if ( $inv_ok ) {
			// An invoice in another currency is money this rollup cannot add up.
			// Fall back to the milestone row's own amount (parent currency) so the
			// phase reads as still owed rather than silently crediting a
			// foreign-currency payment against this contract.
			$inv_currency = strtoupper( trim( (string) mankai_portal_get_currency( $iid ) ) );
			if ( '' === $inv_currency ) {
				$inv_currency = 'USD';
			}
			if ( $inv_currency !== $parent_currency ) {
				if ( isset( $mismatch_invoices[ $iid ] ) ) {
					continue;
				}
				$mismatch_invoices[ $iid ] = true;
				if ( $row_amt > 0 ) {
					$remaining = mankai_portal_round_money_for_currency( $remaining + $row_amt, $parent_currency );
				}
				continue;
			}
			if ( isset( $seen_invoices[ $iid ] ) ) {
				continue;
			}
			$seen_invoices[ $iid ] = true;
			$remaining = mankai_portal_round_money_for_currency( $remaining + (float) mankai_portal_calc_remaining( $iid ), $parent_currency );
		} elseif ( $row_amt > 0 ) {
			$remaining = mankai_portal_round_money_for_currency( $remaining + $row_amt, $parent_currency );
		}
	}

	$paid_total                = 0.0;
	$ledger_count_completed    = 0;
	$ledger_count_installments = 0;
	$ledger_has_deposit        = false;
	// Invoices skipped above because they are denominated in another currency,
	// plus whatever each counted invoice's own ledger excluded for the same reason.
	$ledger_currency_mismatch = count( $mismatch_invoices );

	foreach ( array_keys( $seen_invoices ) as $iid ) {
		$iid = absint( $iid );
		if ( $iid < 1 ) {
			continue;
		}
		$summary                    = mankai_portal_get_ledger_summary( $iid );
		$paid_total                 = mankai_portal_round_money_for_currency( $paid_total + (float) ( $summary['paid_to_date'] ?? 0.0 ), $parent_currency );
		$ledger_count_completed    += (int) ( $summary['count_completed'] ?? 0 );
		$ledger_count_installments += (int) ( $summary['count_installments'] ?? 0 );
		$ledger_currency_mismatch  += (int) ( $summary['currency_mismatch_count'] ?? 0 );
		if ( ! empty( $summary['has_deposit_payment'] ) ) {
			$ledger_has_deposit = true;
		}
	}

	return array(
		'contract_total'                 => mankai_portal_round_money_for_currency( $contract_total, $parent_currency ),
		'paid_to_date'                   => mankai_portal_round_money_for_currency( max( 0.0, $paid_total ), $parent_currency ),
		'remaining'                      => mankai_portal_round_money_for_currency( max( 0.0, $remaining ), $parent_currency ),
		'invoice_ids'                    => array_map( 'absint', array_keys( $seen_invoices ) ),
		'ledger_count_completed'         => max( 0, $ledger_count_completed ),
		'ledger_count_installments'      => max( 0, $ledger_count_installments ),
		'ledger_has_deposit_payment'     => $ledger_has_deposit,
		'ledger_currency_mismatch_count' => max( 0, $ledger_currency_mismatch ),
	);
}

/**
 * Checks whether payments cover the required deposit.
 *
 * @param int $project_id Session or invoice post ID.
 * @return bool True when the deposit is satisfied.
 */
function mankai_portal_is_deposit_satisfied( $project_id ) {
	$required = mankai_portal_calc_deposit_required( $project_id );
	$paid     = mankai_portal_calc_paid_after_finance_charge( $project_id );

	return $paid >= ( $required - MANKAI_PORTAL_TOLERANCE );
}

/**
 * Portal billing checkout URL for a session or invoice.
 *
 * @param int    $entity_id Entity post ID.
 * @param string $kind      Optional focus: retainer|balance|''.
 * @return string
 */
function mankai_portal_entity_pay_url( $entity_id, $kind = '' ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return '';
	}

	$base = '';
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$base = (string) mankai_portal_get_portal_route_url( 'billing' );
	}
	if ( '' === $base && function_exists( 'mankai_portal_get_bill_pay_page_url' ) ) {
		$base = (string) mankai_portal_get_bill_pay_page_url();
	}
	if ( '' === $base || ! function_exists( 'add_query_arg' ) ) {
		return '';
	}

	$args = array( 'cp_bill_project' => $entity_id );
	$kind = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $kind ) : strtolower( (string) $kind );
	if ( 'retainer' === $kind ) {
		$args['cp_pay'] = 'retainer';
	} elseif ( 'balance' === $kind ) {
		$args['cp_pay'] = 'balance';
	}

	return add_query_arg( $args, $base );
}

/**
 * Classifies a payment as pay in full, deposit, payoff, or installment.
 *
 * @param int        $project_id    Session or invoice post ID.
 * @param float|null $amount_to_pay Amount being paid, or null to use the minimum due.
 * @return string Payment type slug.
 */
function mankai_portal_calc_payment_type( $project_id, $amount_to_pay = null ) {
	$mode      = mankai_portal_get_payment_mode( $project_id );
	$remaining = mankai_portal_calc_remaining( $project_id );
	$paid      = mankai_portal_calc_paid_to_date( $project_id );

	if ( null === $amount_to_pay ) {
		$amount_to_pay = mankai_portal_calc_min_due( $project_id );
	}

	$amount_to_pay = (float) $amount_to_pay;

	if ( 'pay_in_full' === $mode ) { // What this payment does to the balance, not the invoice's mode (shared/payment-kind.php).
		return mankai_portal_pay_in_full_payment_type( $paid, $remaining, $amount_to_pay );
	}

	$deposit_required = mankai_portal_calc_deposit_required( $project_id );
	$paid_after_fin   = mankai_portal_calc_paid_after_finance_charge( $project_id );
	$deposit_ok       = $paid_after_fin >= ( $deposit_required - MANKAI_PORTAL_TOLERANCE );

	if ( ! $deposit_ok ) {
		return 'deposit';
	}

	// Deposit satisfied:
	if ( ( $remaining - $amount_to_pay ) <= MANKAI_PORTAL_TOLERANCE ) {
		return 'payoff';
	}

	return 'installment';
}

/**
 * Returns the next payment due label and date for a session or invoice.
 *
 * @param int $project_id Session or invoice post ID.
 * @return array Label string and due date, or null in the date key when none applies.
 */
function mankai_portal_calc_next_due_date( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return array(
			'label' => __( 'Schedule not set', 'mankai-crm' ),
			'date'  => null,
		);
	}

	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		if ( mankai_portal_calc_remaining( $project_id ) <= MANKAI_PORTAL_TOLERANCE ) {
			return array(
				'label' => __( 'Paid', 'mankai-crm' ),
				'date'  => null,
			);
		}
		$rollup = mankai_portal_project_milestone_financial_rollup( $project_id );
		$best   = null;
		$label  = __( 'See invoices', 'mankai-crm' );
		foreach ( (array) ( $rollup['invoice_ids'] ?? array() ) as $iid ) {
			$iid = absint( $iid );
			if ( $iid < 1 || mankai_portal_calc_remaining( $iid ) <= MANKAI_PORTAL_TOLERANCE ) {
				continue;
			}
			$nd = mankai_portal_calc_next_due_date( $iid );
			$dt = $nd['date'] ?? null;
			if ( $dt instanceof DateTimeImmutable ) {
				if ( null === $best || $dt < $best ) {
					$best  = $dt;
					$label = (string) ( $nd['label'] ?? $label );
				}
			}
		}
		return array(
			'label' => $label,
			'date'  => $best,
		);
	}

	$remaining = mankai_portal_calc_remaining( $project_id );
	$mode      = mankai_portal_get_payment_mode( $project_id );

	// Standalone invoices follow their own due date (shared/invoice-due-date.php).
	// Returned before the status read: an invoice's status is computed from this.
	$invoice_due = mankai_portal_invoice_calc_next_due_date( $project_id, $remaining );
	if ( null !== $invoice_due ) {
		return $invoice_due;
	}

	if ( 'paid' === mankai_portal_get_project_status( $project_id ) || $remaining <= MANKAI_PORTAL_TOLERANCE ) {
		return array(
			'label' => __( 'Paid', 'mankai-crm' ),
			'date'  => null,
		);
	}

	// Pay in full: an explicit due date wins for sessions too.
	if ( 'pay_in_full' === $mode ) {
		$due_override = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_next_due_date_override', true ) );
		$dt_due       = $due_override ? mankai_portal_parse_date_ymd( $due_override ) : null;
		if ( $dt_due ) {
			return array(
				'label' => mankai_portal_date_i18n( $dt_due ),
				'date'  => $dt_due,
			);
		}
	}

	if ( 'pay_in_full' === $mode ) {
		// Pay-by date is the session day for both pay-in-full and deposit remainder.
		// The days-before setting only opens the "due soon" window; it does not
		// move this displayed deadline.
		if ( mankai_portal_session_uses_remainder_due_schedule( $project_id ) ) {
			$dt_pay_by = mankai_portal_session_remainder_pay_by_date( $project_id );
			if ( $dt_pay_by instanceof DateTimeImmutable ) {
				return array(
					'label' => mankai_portal_date_i18n( $dt_pay_by ),
					'date'  => $dt_pay_by,
				);
			}
		}
		return array(
			'label' => __( 'Due now', 'mankai-crm' ),
			'date'  => null,
		);
	}

	// Deposit mode with optional payment plan fee due first.
	$finance_due = mankai_portal_calc_finance_charge_remaining( $project_id );
	if ( $finance_due > MANKAI_PORTAL_TOLERANCE ) {
		return array(
			'label' => __( 'Payment plan fee due now', 'mankai-crm' ),
			'date'  => null,
		);
	}

	$deposit_required = mankai_portal_calc_deposit_required( $project_id );
	$paid_after_fin   = mankai_portal_calc_paid_after_finance_charge( $project_id );
	$deposit_ok       = $paid_after_fin >= ( $deposit_required - MANKAI_PORTAL_TOLERANCE );

	if ( ! $deposit_ok ) {
		return array(
			'label' => __( 'Deposit due now', 'mankai-crm' ),
			'date'  => null,
		);
	}

	return mankai_portal_calc_plan_installment_due_date( $project_id );
}

/**
 * Next monthly plan installment once the deposit is in.
 *
 * @param int  $project_id   Session, project or invoice post ID.
 * @param bool $use_override False for standalone invoices: their override is the deposit's due date.
 * @return array{label:string,date:DateTimeImmutable|null}
 */
function mankai_portal_calc_plan_installment_due_date( $project_id, $use_override = true ) {
	$override    = $use_override ? sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_next_due_date_override', true ) ) : '';
	$dt_override = $override ? mankai_portal_parse_date_ymd( $override ) : null;
	if ( $dt_override ) {
		return array(
			'label' => mankai_portal_date_i18n( $dt_override ),
			'date'  => $dt_override,
		);
	}

	$start_raw = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_billing_start_date', true ) );
	$due_day   = absint( get_post_meta( $project_id, 'mankai_billing_due_day', true ) );

	$dt_start = $start_raw ? mankai_portal_parse_date_ymd( $start_raw ) : null;
	if ( ! $dt_start || ! $due_day ) {
		return array(
			'label' => __( 'Schedule not set', 'mankai-crm' ),
			'date'  => null,
		);
	}

	$installments_done = mankai_portal_calc_installments_completed( $project_id );

	// Determine target month for next due: start date + installments_done months.
	$dt_target = mankai_portal_add_months( $dt_start, $installments_done );

	$year  = (int) $dt_target->format( 'Y' );
	$month = (int) $dt_target->format( 'n' );

	$last_day = mankai_portal_last_day_of_month( $year, $month );
	$day      = min( max( 1, $due_day ), $last_day );

	$dt_due = new DateTimeImmutable( sprintf( '%04d-%02d-%02d 00:00:00', $year, $month, $day ), wp_timezone() );

	return array(
		'label' => mankai_portal_date_i18n( $dt_due ),
		'date'  => $dt_due,
	);
}

/**
 * Whether installment overdue logic should run for this entity (open job, not terminal).
 *
 * @param int    $entity_id Entity post ID (session or invoice).
 * @param string $status    Status string from mankai_portal_get_project_status().
 * @return bool
 */
function mankai_portal_entity_status_allows_installment_overdue( $entity_id, $status ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return false;
	}

	$status    = strtolower( sanitize_text_field( (string) $status ) );
	$post_type = get_post_type( $entity_id );

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type ) {
		return ! in_array( $status, array( 'cancelled', 'canceled', 'completed', 'delivered', 'paid' ), true );
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $post_type ) {
		return ! in_array( $status, array( 'paid', 'canceled', 'cancelled', 'draft' ), true );
	}

	return false;
}

/**
 * Checks whether a session or invoice is past due.
 *
 * @param int         $project_id      Session or invoice post ID.
 * @param string|null $status_override Status to use, or null to read the entity status.
 * @return bool True when the balance is overdue.
 */
function mankai_portal_is_overdue( $project_id, $status_override = null ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return false;
	}

	$status    = null !== $status_override
		? strtolower( sanitize_text_field( (string) $status_override ) )
		: mankai_portal_get_project_status( $project_id );
	$remaining = mankai_portal_calc_remaining( $project_id );
	$mode      = mankai_portal_get_payment_mode( $project_id );

	if ( ! mankai_portal_entity_status_allows_installment_overdue( $project_id, $status ) ) {
		return false;
	}
	if ( $remaining <= MANKAI_PORTAL_TOLERANCE ) {
		return false;
	}

	// Milestone parents are not a single due-now balance. Overdue follows child invoices.
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return mankai_portal_project_milestone_has_any_overdue_invoice( $project_id );
	}

	// Standalone invoices: late only after their due date.
	$invoice_late = mankai_portal_invoice_first_payment_overdue( $project_id );
	if ( null !== $invoice_late ) {
		return $invoice_late;
	}

	// Pay in full / deposit remainder: explicit due wins; sessions follow the
	// days-before-session ask window and become overdue only after the session
	// date (or after an override). Missing dates are not immediately overdue.
	if ( 'pay_in_full' === $mode ) {
		if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $project_id ) ) {
			return 'overdue' === mankai_portal_session_balance_urgency( $project_id );
		}
		$due_override = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_next_due_date_override', true ) );
		$dt_due       = $due_override ? mankai_portal_parse_date_ymd( $due_override ) : null;
		if ( $dt_due ) {
			$today = new DateTimeImmutable( 'now', wp_timezone() );
			return $today->format( 'Y-m-d' ) > $dt_due->format( 'Y-m-d' );
		}
		// Pay-in-full with no session date and no override stays open, not overdue.
		return false;
	}

	// Deposit + plan (sessions): a plan fee or deposit still owed is overdue at once.
	if ( mankai_portal_calc_finance_charge_remaining( $project_id ) > MANKAI_PORTAL_TOLERANCE ) {
		return true;
	}
	if ( ! mankai_portal_is_deposit_satisfied( $project_id ) ) {
		return true;
	}

	$next = mankai_portal_calc_next_due_date( $project_id );
	if ( empty( $next['date'] ) || ! ( $next['date'] instanceof DateTimeImmutable ) ) {
		return false;
	}

	$today = new DateTimeImmutable( 'now', wp_timezone() );
	return $today->format( 'Y-m-d' ) > $next['date']->format( 'Y-m-d' );
}

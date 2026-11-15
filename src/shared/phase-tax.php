<?php
/**
 * Sales tax on phase billing.
 *
 * Phase invoices used to start with tax off, so a session billed by phase paid
 * no sales tax where the same session paid in full did. A plan set up from now
 * on carries the session's tax: when its phases are first written the session
 * keeps the rate (mankai_phase_tax_percent, 0 when the studio charged none), each
 * phase is taxed on its own amount at that rate, and the session owes the sum
 * of its phases. A phase without an invoice yet owes the same tax its invoice
 * will carry, so the total does not move when it is invoiced.
 *
 * A plan that already existed has no such rate and keeps its amounts: its
 * phases, invoices and totals read exactly as before.
 *
 * Loaded by shared/milestones.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sales tax rate a session's phase plan carries.
 *
 * @param int $session_id Session post ID.
 * @return float Percent; 0 for a plan set up before phases carried tax, or while the studio charged none.
 */
function mankai_portal_phase_tax_rate( $session_id ) {
	$raw = get_post_meta( absint( $session_id ), 'mankai_phase_tax_percent', true );
	return ( '' === $raw || false === $raw ) ? 0.0 : max( 0.0, (float) $raw );
}

/**
 * Before a session's phases are written: a plan being set up for the first
 * time keeps the session's sales tax rate. A session that already has phases,
 * a kept rate, or phase invoices from an earlier plan is left alone.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_phase_plan_keep_tax_rate( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return;
	}
	if ( metadata_exists( 'post', $session_id, 'mankai_phase_tax_percent' ) || metadata_exists( 'post', $session_id, 'mankai_project_milestones' ) ) {
		return;
	}
	$earlier = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? get_posts(
		array(
			'post_type'   => MANKAI_PORTAL_INVOICE_CPT,
			'post_status' => 'any',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_query'  => array(
				array(
					'key'   => 'mankai_invoice_source_project_id',
					'value' => $session_id,
				),
			),
		)
	) : array();
	if ( $earlier ) {
		return;
	}
	$taxed = mankai_portal_entity_sales_tax_enabled( $session_id );
	update_post_meta( $session_id, 'mankai_phase_tax_percent', (string) ( $taxed ? max( 0.0, (float) mankai_portal_get_effective_tax_rate( $session_id ) ) : 0.0 ) );
}

/**
 * Sales tax on one phase amount, rounded the way an invoice line is.
 *
 * @param float $amount Phase amount before tax.
 * @param float $rate   Percent.
 * @return float
 */
function mankai_portal_phase_line_tax( $amount, $rate ) {
	$amount = (float) $amount;
	$rate   = (float) $rate;
	if ( $amount <= 0 || $rate <= 0 ) {
		return 0.0;
	}
	$line = mankai_portal_invoice_tax_math_compute_line_tax( $amount, $rate, true, true );
	return (float) ( $line['tax_amount'] ?? 0.0 );
}

/**
 * A new phase invoice's tax: its rate lock as before, then, for a plan that
 * carries tax, tax on at the session's rate.
 *
 * @param int $session_id Session post ID.
 * @param int $invoice_id The phase's invoice.
 * @return void
 */
function mankai_portal_phase_invoice_set_tax( $session_id, $invoice_id ) {
	mankai_portal_snapshot_tax_rate_on_save( $invoice_id, true );
	$rate = mankai_portal_phase_tax_rate( $session_id );
	if ( $rate <= 0 ) {
		return;
	}
	update_post_meta( $invoice_id, defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ? MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY : 'mankai_invoice_taxes_enabled', 1 );
	update_post_meta( $invoice_id, defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY : 'mankai_tax_rate_locked_percent', (string) $rate );
	update_post_meta( $invoice_id, defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY : 'mankai_tax_rate_locked_at', current_time( 'mysql' ) );
	mankai_portal_invalidate_ledger_cache( $invoice_id );
}

/**
 * Whether a phase row's invoice exists and counts (not trashed, an invoice).
 *
 * @param array<string, mixed> $row Phase row.
 * @return int The invoice ID, or 0.
 */
function mankai_portal_phase_row_invoice_id( array $row ) {
	$invoice_id = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
	if ( $invoice_id < 1 ) {
		return 0;
	}
	$ok = mankai_portal_milestone_invoice_post_is_linkable( $invoice_id );
	return $ok ? $invoice_id : 0;
}

/**
 * Sales tax one phase owes: its invoice's own tax once it has one, otherwise
 * the tax that invoice will carry.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $row        Phase row.
 * @return float
 */
function mankai_portal_phase_row_tax( $session_id, array $row ) {
	$invoice_id = mankai_portal_phase_row_invoice_id( $row );
	if ( $invoice_id > 0 ) {
		return (float) mankai_portal_get_entity_tax_total( $invoice_id );
	}
	$amount = isset( $row['amount'] ) ? (float) mankai_portal_to_float( (string) $row['amount'] ) : 0.0;
	return mankai_portal_phase_line_tax( $amount, mankai_portal_phase_tax_rate( $session_id ) );
}

/**
 * Sales tax across a session's phases.
 *
 * @param int  $session_id      Session post ID.
 * @param bool $uninvoiced_only Only the phases that have no invoice yet (the ledger adds the others' from their invoices).
 * @return float
 */
function mankai_portal_phase_plan_tax_total( $session_id, $uninvoiced_only = false ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return 0.0;
	}
	$tax  = 0.0;
	$seen = array();
	foreach ( (array) mankai_portal_get_project_milestones( $session_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$invoice_id = mankai_portal_phase_row_invoice_id( $row );
		if ( $invoice_id > 0 && ( $uninvoiced_only || isset( $seen[ $invoice_id ] ) ) ) {
			continue;
		}
		$seen[ $invoice_id ] = true;
		$tax                += mankai_portal_phase_row_tax( $session_id, $row );
	}
	return mankai_portal_round_money( $tax );
}

/**
 * Whether a session billed by phase pays no sales tax although the studio
 * charges it for this kind of session now: a plan from before phases carried
 * tax, or one set up while the studio charged none.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_phase_plan_is_untaxed( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		return false;
	}
	$taxable = mankai_portal_entity_sales_tax_enabled( $session_id );
	return $taxable && mankai_portal_phase_plan_tax_total( $session_id ) <= 0;
}

<?php
/**
 * Session phase billing mode (read-only resolution).
 *
 * Sessions store their mode in `mankai_project_billing_mode` (the key name is frozen):
 * - pay_in_full: one session balance (the default when the meta is empty or unknown).
 * - milestones: each phase is billed on its own linked mankai_crm_invoice post.
 *
 * mankai_portal_project_get_billing_mode() returns null for anything that is not a session.
 * The session installment engine (`payment_mode`) is separate and never read here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical billing mode slugs for a session's `mankai_project_billing_mode`.
 *
 * @return string[]
 */
function mankai_portal_project_get_valid_billing_modes() {
	return array( 'pay_in_full', 'milestones' );
}

/**
 * Whether this post may host phase billing (sessions only).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_entity_is_milestone_billing_host( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	$type = get_post_type( $post_id );
	if ( ! is_string( $type ) || '' === $type ) {
		return false;
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $type ) {
		return true;
	}
	return false;
}

/**
 * Resolve the effective billing mode for a session post.
 *
 * Sessions accept stored `milestones` or default to `pay_in_full`. They never infer
 * a plan from `payment_mode=deposit_and_plan` (that remains the session installment engine).
 *
 * @param int $project_id Session post ID.
 * @return string|null pay_in_full|milestones, or null if not a session.
 */
function mankai_portal_project_get_billing_mode( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return null;
	}

	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $project_id ) ) {
		return null;
	}

	$stored = sanitize_key( (string) get_post_meta( $project_id, 'mankai_project_billing_mode', true ) );
	if ( '' !== $stored && in_array( $stored, mankai_portal_project_get_valid_billing_modes(), true ) ) {
		return $stored;
	}

	return 'pay_in_full';
}

/**
 * Whether a Session may leave milestone / phase billing.
 *
 * Locked once any linked child invoice has paid_to_date above tolerance.
 * Photographers may still switch a Session that has no child payments.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_session_milestone_billing_is_locked( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return false;
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	foreach ( (array) mankai_portal_get_project_milestones( $session_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		if ( $iid < 1 ) {
			continue;
		}
		$paid = (float) mankai_portal_calc_paid_to_date( $iid );
		if ( $paid > $tol ) {
			return true;
		}
	}
	return false;
}

/**
 * Phase billing money: first phase is the first payment (retainer); total is the phase sum.
 *
 * @param array<int, mixed> $milestones Sanitized milestone rows.
 * @return array{retainer: float, total: float}
 */
function mankai_portal_session_phase_derived_amounts( array $milestones ) {
	$total    = 0.0;
	$retainer = 0.0;
	$have     = false;
	foreach ( $milestones as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$raw = isset( $row['amount'] ) ? (string) $row['amount'] : '0';
		$amt = mankai_portal_to_float( $raw );
		if ( $amt < 0 ) {
			$amt = 0.0;
		}
		if ( ! $have ) {
			$retainer = $amt;
			$have     = true;
		}
		$total += $amt;
	}
	$round = static function ( $n ) {
		return mankai_portal_round_money( $n );
	};

	return array(
		'retainer' => $round( $retainer ),
		'total'    => $round( $total ),
	);
}

/**
 * Persist Session billing mode and phases from Edit/Add Session POST.
 * Stamps retainer_amount from the first phase and total_amount from the phase sum
 * (does not wipe them to zero).
 *
 * Creating a phase with amount > 0 creates or links one child mankai_crm_invoice post
 * (`mankai_invoice_source_project_id` = Session ID; child payment_mode = pay_in_full).
 *
 * @param int                  $post_id Session post ID.
 * @param array<string, mixed> $raw     Unslashed `cp_portal_session_meta`.
 * @return void
 */
function mankai_portal_persist_session_milestone_billing_from_raw( $post_id, array $raw ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
		return;
	}

	$billing_mode = isset( $raw['mankai_project_billing_mode'] )
		? sanitize_key( (string) $raw['mankai_project_billing_mode'] )
		: sanitize_key( (string) get_post_meta( $post_id, 'mankai_project_billing_mode', true ) );
	if ( ! in_array( $billing_mode, array( 'pay_in_full', 'milestones' ), true ) ) {
		$billing_mode = 'pay_in_full';
	}
	if ( mankai_portal_session_milestone_billing_is_locked( $post_id ) ) {
		$billing_mode = 'milestones';
	}
	update_post_meta( $post_id, 'mankai_project_billing_mode', $billing_mode );

	if ( 'milestones' !== $billing_mode ) {
		return;
	}

	if ( ! array_key_exists( 'mankai_project_milestones', $raw ) ) {
		return;
	}

	$posted_ms = $raw['mankai_project_milestones'];
	$san       = mankai_portal_sanitize_project_milestones( $posted_ms, false );
	$san = mankai_portal_project_milestones_merge_work_complete_from_previous( $post_id, $san );
	mankai_portal_project_persist_milestones_meta( $post_id, $san );

	$derived = mankai_portal_session_phase_derived_amounts( $san );
	$ret_s   = function_exists( 'mankai_portal_sanitize_decimal' )
		? mankai_portal_sanitize_decimal( (string) $derived['retainer'] )
		: number_format( (float) $derived['retainer'], 2, '.', '' );
	$tot_s   = function_exists( 'mankai_portal_sanitize_decimal' )
		? mankai_portal_sanitize_decimal( (string) $derived['total'] )
		: number_format( (float) $derived['total'], 2, '.', '' );
	update_post_meta( $post_id, 'mankai_retainer_amount', $ret_s );
	update_post_meta( $post_id, 'mankai_total_amount', $tot_s );


	foreach ( $san as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$mid = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		$amt = 0.0;
		if ( isset( $row['amount'] ) ) {
			$amt = mankai_portal_to_float( (string) $row['amount'] );
		} elseif ( isset( $row['amount'] ) ) {
			$amt = (float) $row['amount'];
		}
		if ( '' === $mid || $amt <= 0 || $iid > 0 ) {
			continue;
		}
		mankai_portal_create_milestone_invoice_for_project(
			$post_id,
			$mid,
			array(
				'require_milestone_billing' => true,
				'publish'                   => true,
			)
		);
	}

	mankai_portal_phase_retainer_after_phases_saved( $post_id );
	mankai_portal_invalidate_ledger_cache( $post_id );
}

/*
 * ---------------------------------------------------------------------------
 * Moved verbatim out of src/features/projects/ in Phase 08 so that nothing
 * outside that folder depends on it. Names are unchanged; every caller
 * resolves here without an edit.
 * ---------------------------------------------------------------------------
 */

/**
 * Phase billing: balances are collected on the linked mankai_crm_invoice, not on the parent session.
 * True for a session whose billing mode is `milestones`.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_project_entity_uses_milestone_billing( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! mankai_portal_entity_is_milestone_billing_host( $post_id ) ) {
		return false;
	}
	return 'milestones' === mankai_portal_project_get_billing_mode( $post_id );
}

/**
 * Short billing-mode label for the slide-in header chip.
 *
 * @param string $billing_mode pay_in_full|milestones.
 * @return string
 */
function mankai_portal_admin_project_billing_mode_chip_label( $billing_mode ) {
	$billing_mode = sanitize_key( (string) $billing_mode );
	$map          = array(
		'pay_in_full' => __( 'Pay in full', 'mankai-crm' ),
		'milestones'  => __( 'Milestones', 'mankai-crm' ),
	);
	return isset( $map[ $billing_mode ] ) ? $map[ $billing_mode ] : '';
}

/**
 * Saves billable, tax, subtotal, and finance-charge snapshots for an entity.
 *
 * @param int  $entity_id Entity post ID.
 * @param bool $force     Whether to overwrite an existing snapshot.
 * @return void
 */
function mankai_portal_lock_entity_billable_total( $entity_id, $force = false ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	$existing = get_post_meta( $entity_id, 'mankai_billable_total_snapshot', true );
	if ( ! $force && '' !== $existing && false !== $existing ) {
		return;
	}
	$billable  = mankai_portal_compute_billable_total_unlocked( $entity_id );
	$tax_line  = (float) mankai_portal_sum_invoice_line_items_tax( $entity_id );
	$tax_pkg   = (float) mankai_portal_calc_entity_base_package_sales_tax( $entity_id );
	$tax_total = mankai_portal_round_money( $tax_line + $tax_pkg );
	$fin       = mankai_portal_round_money( (float) mankai_portal_calc_finance_charge_amount( $entity_id ) );

	update_post_meta( $entity_id, 'mankai_billable_total_snapshot', (string) $billable );
	update_post_meta( $entity_id, 'mankai_billable_total_snapshot_at', current_time( 'mysql' ) );
	update_post_meta( $entity_id, 'mankai_tax_total_snapshot', (string) $tax_total );
	update_post_meta( $entity_id, 'mankai_subtotal_snapshot', (string) mankai_portal_get_total_amount( $entity_id ) );
	update_post_meta( $entity_id, 'mankai_finance_charge_snapshot', (string) $fin );
}

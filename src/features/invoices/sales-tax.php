<?php
/**
 * Sales tax: global rate (CRM Settings) + per-entity toggles; per-line pre-tax amounts with computed tax.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/appointment-fee-target.php';

require_once dirname( __DIR__, 2 ) . '/shared/invoice-tax-math.php';

// mankai_portal_payment_is_tip(): a tip carries no sales tax.
require_once dirname( __DIR__ ) . '/payment-records/tips.php';

/**
 * Global sales tax rate as a percentage (0–100).
 *
 * @return float
 */
function mankai_portal_get_sales_tax_rate_percent() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$inv      = is_array( $settings['invoicing'] ?? null ) ? $settings['invoicing'] : array();
	$raw      = isset( $inv['sales_tax_rate_percent'] ) ? (string) $inv['sales_tax_rate_percent'] : '0';
	$r        = mankai_portal_to_float( $raw );
	if ( $r < 0 ) {
		$r = 0.0;
	}
	if ( $r > 100 ) {
		$r = 100.0;
	}
	return (float) $r;
}

/**
 * Label shown next to tax lines (e.g. "Sales tax").
 *
 * @return string
 */
function mankai_portal_get_sales_tax_label() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$inv      = is_array( $settings['invoicing'] ?? null ) ? $settings['invoicing'] : array();
	$lbl      = isset( $inv['sales_tax_label'] ) ? sanitize_text_field( (string) $inv['sales_tax_label'] ) : '';
	if ( '' === $lbl ) {
		return __( 'Sales tax', 'mankai-crm' );
	}
	// The stock label a studio saved without changing it reads in the client's language.
	return (string) mankai_i18n_stock_text(
		$lbl,
		static function () {
			return __( 'Sales tax', 'mankai-crm' );
		}
	);
}

/**
 * Whether a session type (CRM Settings) has invoice line tax enabled.
 *
 * @param string $type_key Session type key.
 * @return bool
 */
function mankai_portal_session_type_taxes_enabled( $type_key ) {
	$type_key = sanitize_key( (string) $type_key );
	if ( '' === $type_key ) {
		return false;
	}
	$global_rate = (float) mankai_portal_get_sales_tax_rate_percent();
	return $global_rate > 0;
}

/**
 * Whether an appointment type has tax enabled.
 *
 * Prefers the folded session type (`migrated_from_appointment_type_id`).
 * Leftover: appointment type row `taxes_enabled`. Does not change
 * `mankai_portal_session_type_taxes_enabled()` (photographer session billing).
 *
 * @param string $type_id Type id slug.
 * @return bool
 */
function mankai_portal_appointment_type_taxes_enabled( $type_id ) {
	$type_id = sanitize_key( (string) $type_id );
	if ( '' === $type_id ) {
		return false;
	}

	$session_types = array();
	$session_types = mankai_portal_get_session_types_list();

	$appointment_row = null;
	if ( function_exists( 'mankai_portal_get_appointment_type_by_id' ) ) {
		$appointment_row = mankai_portal_get_appointment_type_by_id( $type_id );
	}

	if ( function_exists( 'mankai_portal_appointment_fee_taxes_enabled_for_type' ) ) {
		return mankai_portal_appointment_fee_taxes_enabled_for_type( $type_id, $session_types, is_array( $appointment_row ) ? $appointment_row : null );
	}

	return is_array( $appointment_row ) && ! empty( $appointment_row['taxes_enabled'] );
}

/**
 * Snapshot the current global tax rate onto an entity when invoice lines are saved.
 * Only writes a lock if one doesn't already exist (first save locks the rate).
 *
 * @param int  $post_id  Post ID.
 * @param bool $force    Force overwrite even if already locked.
 */
function mankai_portal_snapshot_tax_rate_on_save( $post_id, $force = false ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return;
	}
	$rate_key = defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY : 'mankai_tax_rate_locked_percent';
	$at_key   = defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY : 'mankai_tax_rate_locked_at';

	$existing = get_post_meta( $post_id, $rate_key, true );

	if ( $force && '' !== $existing && false !== $existing ) {
		if ( mankai_portal_entity_has_completed_payments( $post_id ) ) {
			return;
		}
	}

	if ( ! $force && '' !== $existing && false !== $existing ) {
		return;
	}

	$current_rate = mankai_portal_get_sales_tax_rate_percent();
	update_post_meta( $post_id, $rate_key, (string) $current_rate );
	update_post_meta( $post_id, $at_key, current_time( 'mysql' ) );
}

/**
 * Get the locked (snapshot) tax rate for an entity, or null if not locked.
 *
 * @param int $post_id Post ID.
 * @return float|null  Locked rate percent, or null if not locked.
 */
function mankai_portal_get_locked_tax_rate( $post_id ) {
	$post_id  = absint( $post_id );
	$rate_key = defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY : 'mankai_tax_rate_locked_percent';
	$val      = get_post_meta( $post_id, $rate_key, true );
	if ( '' === $val || false === $val ) {
		return null;
	}
	return (float) $val;
}

/**
 * Get the timestamp when the tax rate was locked.
 *
 * @param int $post_id Post ID.
 * @return string|null MySQL datetime or null.
 */
function mankai_portal_get_locked_tax_rate_at( $post_id ) {
	$at_key = defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY : 'mankai_tax_rate_locked_at';
	$val    = get_post_meta( absint( $post_id ), $at_key, true );
	return ( '' !== $val && false !== $val ) ? $val : null;
}

/**
 * Whether the user has opted in to recalculate taxes at the current rate.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_entity_tax_recalculation_allowed( $post_id ) {
	$key = defined( 'MANKAI_PORTAL_TAX_RECALC_META_KEY' ) ? MANKAI_PORTAL_TAX_RECALC_META_KEY : 'mankai_tax_allow_recalculation';
	return (bool) absint( get_post_meta( absint( $post_id ), $key, true ) );
}

/**
 * Set or clear the recalculation flag. When set, clears the locked rate so next
 * save re-snapshots at the current rate.
 *
 * @param int  $post_id Post ID.
 * @param bool $allow   True to allow recalculation.
 */
function mankai_portal_set_tax_recalculation( $post_id, $allow ) {
	$post_id = absint( $post_id );
	$key     = defined( 'MANKAI_PORTAL_TAX_RECALC_META_KEY' ) ? MANKAI_PORTAL_TAX_RECALC_META_KEY : 'mankai_tax_allow_recalculation';

	if ( $allow && mankai_portal_entity_has_completed_payments( $post_id ) ) {
		return;
	}

	update_post_meta( $post_id, $key, $allow ? 1 : 0 );

	if ( $allow ) {
		$rate_key = defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_META_KEY : 'mankai_tax_rate_locked_percent';
		$at_key   = defined( 'MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY' ) ? MANKAI_PORTAL_TAX_RATE_LOCKED_AT_META_KEY : 'mankai_tax_rate_locked_at';
		delete_post_meta( $post_id, $rate_key );
		delete_post_meta( $post_id, $at_key );
	}
}

/**
 * Get the effective tax rate for an entity: locked rate if available and recalculation
 * not opted-in, otherwise the current global rate.
 *
 * @param int $post_id Post ID.
 * @return float Tax rate percent.
 */
function mankai_portal_get_effective_tax_rate( $post_id ) {
	$post_id = absint( $post_id );
	if ( mankai_portal_entity_tax_recalculation_allowed( $post_id ) ) {
		return mankai_portal_get_sales_tax_rate_percent();
	}
	$locked = mankai_portal_get_locked_tax_rate( $post_id );
	if ( null !== $locked ) {
		return $locked;
	}
	return mankai_portal_get_sales_tax_rate_percent();
}

/**
 * Whether sales tax applies to this entity (session / standalone invoice).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_entity_sales_tax_enabled( $post_id ) {
	$post_id  = absint( $post_id );
	$eff_rate = mankai_portal_get_effective_tax_rate( $post_id );
	if ( $post_id < 1 || $eff_rate <= 0 ) {
		return false;
	}
	$pt = get_post_type( $post_id );
	$k  = defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ? MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY : 'mankai_invoice_taxes_enabled';
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		// A session made from a quote is taxed as the quote was (quotes/conversion.php); any other follows its type.
		if ( metadata_exists( 'post', $post_id, $k ) ) {
			return (bool) absint( get_post_meta( $post_id, $k, true ) );
		}
		$stype = sanitize_key( (string) get_post_meta( $post_id, 'mankai_session_type', true ) );
		return $stype && mankai_portal_session_type_taxes_enabled( $stype );
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		// Never saved: follow global rate (legacy rows + new drafts). Once saved, 0/1 is explicit.
		if ( ! metadata_exists( 'post', $post_id, $k ) ) {
			return mankai_portal_get_sales_tax_rate_percent() > 0;
		}
		return (bool) absint( get_post_meta( $post_id, $k, true ) );
	}
	return false;
}

/**
 * A retainer with the entity's sales tax added, when tax applies to it.
 *
 * @param int   $post_id         Session post ID.
 * @param float $retainer_amount Retainer before tax (retainer_amount meta).
 * @return float
 */
function mankai_portal_retainer_with_sales_tax( $post_id, $retainer_amount ) {
	$retainer_amount = (float) $retainer_amount;
	if ( $retainer_amount <= 0 || ! mankai_portal_entity_sales_tax_enabled( $post_id ) ) {
		return $retainer_amount;
	}
	$rate = (float) mankai_portal_get_effective_tax_rate( $post_id );
	if ( $rate <= 0 ) {
		return $retainer_amount;
	}
	return $retainer_amount + mankai_portal_round_money( $retainer_amount * ( $rate / 100 ) );
}

/**
 * Sales tax on the package subtotal (total_amount meta) for sessions.
 * Extra invoice lines have their own tax via mankai_portal_sum_invoice_line_items_tax.
 *
 * @param int $post_id Session post ID.
 * @return float Rounded tax amount.
 */
function mankai_portal_calc_entity_base_package_sales_tax( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return 0.0;
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
		return 0.0;
	}
	if ( ! mankai_portal_entity_sales_tax_enabled( $post_id ) ) {
		return 0.0;
	}
	$base = (float) mankai_portal_get_total_amount( $post_id );
	if ( $base <= 0 ) {
		return 0.0;
	}
	$pct  = mankai_portal_get_effective_tax_rate( $post_id );
	$comp = mankai_portal_invoice_tax_math_compute_line_tax( $base, $pct, true, true );
	$tax  = isset( $comp['tax_amount'] ) ? (float) $comp['tax_amount'] : 0.0;
	return mankai_portal_round_money( $tax );
}

/**
 * Sales tax on a booking checkout amount before the session post exists (uses session type tax flag + global rate).
 *
 * @param float  $pre_tax_amount   Pre-tax amount being collected.
 * @param string $session_type_key Session type key.
 * @return float Rounded tax amount.
 */
function mankai_portal_calc_booking_checkout_sales_tax( $pre_tax_amount, $session_type_key ) {
	$pre_tax_amount = (float) $pre_tax_amount;
	if ( $pre_tax_amount <= 0 ) {
		return 0.0;
	}
	$session_type_key = sanitize_key( (string) $session_type_key );
	if ( '' !== $session_type_key && ! mankai_portal_session_type_taxes_enabled( $session_type_key ) ) {
		return 0.0;
	}
	$pct = mankai_portal_get_sales_tax_rate_percent();
	if ( $pct <= 0 ) {
		return 0.0;
	}
	$comp = mankai_portal_invoice_tax_math_compute_line_tax( $pre_tax_amount, $pct, true, true );
	$tax  = isset( $comp['tax_amount'] ) ? (float) $comp['tax_amount'] : 0.0;
	return mankai_portal_round_money( $tax );
}

/**
 * Apply tax fields to normalized line rows (amount = pre-tax).
 *
 * @param int   $post_id Post ID.
 * @param array $items   Normalized rows.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_invoice_line_items_compute_tax_rows( $post_id, $items ) {
	$post_id = absint( $post_id );
	$items   = is_array( $items ) ? $items : array();
	$pct     = mankai_portal_get_effective_tax_rate( $post_id );
	$on      = mankai_portal_entity_sales_tax_enabled( $post_id );
	$rate_ok = mankai_portal_invoice_tax_math_rate_decimal_from_percent( $pct ) > 0.0;
	$entity  = $on && $rate_ok;

	$out = array();
	foreach ( $items as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$pre = isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
		if ( $pre <= 0 ) {
			continue;
		}
		$comp                    = mankai_portal_invoice_tax_math_compute_line_tax( $pre, $pct, true, $entity );
		$row['tax_amount']       = $comp['tax_amount'];
		$row['tax_rate_applied'] = $comp['tax_rate_applied'];
		$row['taxable']          = 1;
		$out[]                   = $row;
	}
	return $out;
}

/**
 * Applies computed sales tax to invoice line items.
 *
 * @param array $items Line items.
 * @param int   $post_id Post ID.
 * @return array
 */
function mankai_portal_filter_invoice_line_items_apply_sales_tax( $items, $post_id ) {
	return mankai_portal_invoice_line_items_compute_tax_rows( $post_id, is_array( $items ) ? $items : array() );
}

add_filter( 'mankai_portal_invoice_line_items', 'mankai_portal_filter_invoice_line_items_apply_sales_tax', 20, 2 );

/**
 * Sum of per-line tax amounts (after filter).
 *
 * @param int $post_id Post ID.
 * @return float
 */
function mankai_portal_sum_invoice_line_items_tax( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return 0.0;
	}
	$sum = 0.0;
	foreach ( mankai_portal_get_invoice_line_items( $post_id ) as $row ) {
		$sum += isset( $row['tax_amount'] ) ? (float) $row['tax_amount'] : 0.0;
	}
	return mankai_portal_round_money( $sum );
}

/**
 * Portion of a payment that corresponds to sales tax, using current billable composition (tax / billable × net applied).
 * A tip carries none: it is a gift on top of the invoice, not part of what was taxed.
 *
 * @param int $payment_id Payment post ID.
 * @return float
 */
function mankai_portal_payment_get_allocated_sales_tax_amount( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return 0.0;
	}
	if ( mankai_portal_payment_is_tip( $payment_id ) ) {
		return 0.0;
	}
	$net = (float) mankai_portal_payment_get_net_applied_amount( $payment_id );
	if ( $net <= 0 ) {
		return 0.0;
	}
	$entity_id = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	if ( ! $entity_id ) {
		return 0.0;
	}
	$billable = (float) mankai_portal_get_billable_total_amount( $entity_id );
	if ( $billable <= 0.0001 ) {
		return 0.0;
	}
	$tax_total = (float) mankai_portal_get_entity_tax_total( $entity_id );
	if ( $tax_total <= 0 ) {
		return 0.0;
	}
	$allocated = $net * ( $tax_total / $billable );
	return mankai_portal_round_money( $allocated );
}

/**
 * Normalized line rows from post meta only (no mankai_portal_invoice_line_items filter).
 *
 * @param int $post_id Post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_invoice_tax_normalized_lines_from_meta( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return array();
	}
	$key = defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ? MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY : 'mankai_invoice_line_items';
	$raw = get_post_meta( $post_id, $key, true );
	return mankai_portal_normalize_invoice_line_items_list( $raw );
}

/**
 * Prompt 7 - Standalone invoice: total_amount meta should match sum of normalized line pre-tax.
 *
 * @param int $post_id Invoice post ID.
 * @return array{ok:bool,message:string}
 */
function mankai_portal_invoice_tax_runtime_invoice_total_amount_alignment_check( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $post_id ) ) {
		return array(
			'ok'      => true,
			'message' => 'skip',
		);
	}
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$meta_total = (float) mankai_portal_get_total_amount( $post_id );
	$lines      = mankai_portal_invoice_tax_normalized_lines_from_meta( $post_id );
	$sum_lines  = 0.0;
	foreach ( $lines as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$sum_lines += isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
	}
	$sum_lines = mankai_portal_round_money( $sum_lines );
	$diff      = abs( $meta_total - $sum_lines );
	$ok        = $diff <= $tol;
	return array(
		'ok'      => $ok,
		'message' => $ok
			? ''
			: sprintf(
				/* translators: 1: meta total, 2: sum of lines */
				__( 'total_amount meta %1$s vs line sum %2$s.', 'mankai-crm' ),
				(string) $meta_total,
				(string) $sum_lines
			),
	);
}

/**
 * Prompt 7 - Per-line tax_amount must match recomputed tax (no per-line exclusions).
 *
 * @param int $post_id Post ID.
 * @return array{ok:bool,message:string,issues:array<int,string>}
 */
function mankai_portal_invoice_tax_runtime_line_rules_check( $post_id ) {
	$post_id = absint( $post_id );
	$issues  = array();
	if ( $post_id < 1 ) {
		return array(
			'ok'      => true,
			'message' => 'skip',
			'issues'  => array(),
		);
	}
	$tol     = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$pct     = mankai_portal_get_effective_tax_rate( $post_id );
	$rate_ok = mankai_portal_invoice_tax_math_rate_decimal_from_percent( $pct ) > 0.0;
	$entity  = mankai_portal_entity_sales_tax_enabled( $post_id );
	$apply   = $entity && $rate_ok;
	$items   = mankai_portal_get_invoice_line_items( $post_id );
	foreach ( $items as $idx => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$pre = isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
		if ( $pre <= 0 ) {
			continue;
		}
		$tax      = isset( $row['tax_amount'] ) ? (float) $row['tax_amount'] : 0.0;
		$expected = mankai_portal_invoice_tax_math_compute_line_tax( $pre, $pct, true, $apply )['tax_amount'];
		if ( abs( $tax - $expected ) > $tol ) {
			$issues[] = sprintf(
				'line %d: tax_amount=%s expected=%s',
				(int) $idx,
				(string) $tax,
				(string) $expected
			);
		}
		if ( $apply && $tax < -$tol ) {
			$issues[] = sprintf( 'line %d: negative tax_amount=%s', (int) $idx, (string) $tax );
		}
	}
	$ok = array() === $issues;
	return array(
		'ok'      => $ok,
		'message' => $ok ? '' : implode( '; ', $issues ),
		'issues'  => $issues,
	);
}

/**
 * Prompt 7 - Idempotency: filtered tax sum must match mankai_portal_invoice_tax_math_totals on meta lines.
 *
 * @param int $post_id Post ID.
 * @return array{ok:bool,message:string}
 */
function mankai_portal_invoice_tax_runtime_recomputed_tax_check( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return array(
			'ok'      => true,
			'message' => 'skip',
		);
	}
	$tol     = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$pct     = mankai_portal_get_effective_tax_rate( $post_id );
	$on      = mankai_portal_entity_sales_tax_enabled( $post_id );
	$rate_ok = mankai_portal_invoice_tax_math_rate_decimal_from_percent( $pct ) > 0.0;
	$entity  = $on && $rate_ok;
	$norm    = mankai_portal_invoice_tax_normalized_lines_from_meta( $post_id );
	$tot     = mankai_portal_invoice_tax_math_totals( $norm, $pct, $entity );
	$stored  = (float) mankai_portal_sum_invoice_line_items_tax( $post_id );
	$diff    = abs( (float) $tot['tax_total'] - $stored );
	$ok      = $diff <= $tol;
	return array(
		'ok'      => $ok,
		'message' => $ok
			? ''
			: sprintf(
				/* translators: 1: recomputed tax, 2: stored sum */
				__( 'Recomputed tax %1$s vs stored line tax sum %2$s.', 'mankai-crm' ),
				(string) $tot['tax_total'],
				(string) $stored
			),
	);
}

/**
 * Prompt 7 - Optional: remaining vs billable − paid (guardrail).
 *
 * @param int $post_id Post ID.
 * @return array{ok:bool,message:string}
 */
function mankai_portal_invoice_tax_runtime_remaining_sanity_check( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return array(
			'ok'      => true,
			'message' => 'skip',
		);
	}
	$tol  = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$b    = (float) mankai_portal_get_billable_total_amount( $post_id );
	$p    = (float) mankai_portal_calc_paid_to_date( $post_id );
	$raw  = mankai_portal_round_money( max( 0.0, $b - $p ) );
	$crm  = (float) mankai_portal_calc_remaining( $post_id );
	$diff = abs( $raw - $crm );
	$ok   = $diff <= $tol;
	return array(
		'ok'      => $ok,
		'message' => $ok
			? ''
			: sprintf(
				/* translators: 1: raw remaining, 2: mankai_portal_calc_remaining */
				__( 'Remaining snapshot %1$s vs mankai_portal_calc_remaining %2$s.', 'mankai-crm' ),
				(string) $raw,
				(string) $crm
			),
	);
}

/**
 * Compare recomputed billable components to mankai_portal_get_billable_total_amount() (QA / WP_DEBUG).
 *
 * @param int $post_id Session or invoice post ID.
 * @return array{ok:bool,expected:float|null,actual:float|null,diff:float|null,message:string}
 */
function mankai_portal_invoice_tax_totals_consistency_check( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return array(
			'ok'       => true,
			'expected' => null,
			'actual'   => null,
			'diff'     => null,
			'message'  => 'skip',
		);
	}

	$tol    = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$actual = (float) mankai_portal_get_billable_total_amount( $post_id );
	$pt     = get_post_type( $post_id );

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		$pre = (float) mankai_portal_get_total_amount( $post_id );
		$fin = (float) mankai_portal_calc_finance_charge_amount( $post_id );
		$tax = (float) mankai_portal_sum_invoice_line_items_tax( $post_id );
		$sum = $pre + $fin + $tax;
	} else {
		$base   = (float) mankai_portal_get_total_amount( $post_id );
		$fin    = (float) mankai_portal_calc_finance_charge_amount( $post_id );
		$extras = (float) mankai_portal_sum_invoice_line_items( $post_id );
		$tax    = (float) mankai_portal_sum_invoice_line_items_tax( $post_id );
		$pkg    = (float) mankai_portal_calc_entity_base_package_sales_tax( $post_id );
		$sum    = $base + $fin + $extras + $tax + $pkg;
	}

	$expected = mankai_portal_round_money( $sum );
	$diff     = abs( $actual - $expected );
	$ok       = $diff <= $tol;

	return array(
		'ok'       => $ok,
		'expected' => $expected,
		'actual'   => $actual,
		'diff'     => $diff,
		'message'  => $ok
			? ''
			: sprintf(
				/* translators: 1: expected amount, 2: actual amount, 3: diff */
				__( 'Expected %1$s, actual %2$s (diff %3$s).', 'mankai-crm' ),
				(string) $expected,
				(string) $actual,
				(string) $diff
			),
	);
}

/**
 * Prompt 7 - When WP_DEBUG is on, run soft runtime checks after line items / invoice saves.
 *
 * Filters: `mankai_portal_invoice_tax_runtime_checks_enabled` (master), `mankai_portal_invoice_tax_consistency_check_enabled` (billable check only).
 *
 * @param int $post_id Post ID.
 * @return void
 */
function mankai_portal_maybe_log_invoice_tax_inconsistency_after_save( $post_id ) {
	mankai_portal_maybe_invoice_tax_runtime_checks_after_save( $post_id );
}

/**
 * Prompt 7 - Runtime checks (defensive logs under WP_DEBUG).
 *
 * @param int $post_id Post ID.
 * @return void
 */
function mankai_portal_maybe_invoice_tax_runtime_checks_after_save( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return;
	}
	if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
		return;
	}
	if ( ! apply_filters( 'mankai_portal_invoice_tax_runtime_checks_enabled', true, $post_id ) ) {
		return;
	}

	$prefix = '[Mankai CRM] Invoice tax runtime';
	$checks = array(
		'billable'   => 'mankai_portal_invoice_tax_totals_consistency_check',
		'total_meta' => 'mankai_portal_invoice_tax_runtime_invoice_total_amount_alignment_check',
		'line_rules' => 'mankai_portal_invoice_tax_runtime_line_rules_check',
		'recompute'  => 'mankai_portal_invoice_tax_runtime_recomputed_tax_check',
		'remaining'  => 'mankai_portal_invoice_tax_runtime_remaining_sanity_check',
	);

	foreach ( $checks as $name => $fn ) {
		if ( ! function_exists( $fn ) ) {
			continue;
		}
		if ( 'billable' === $name && ! apply_filters( 'mankai_portal_invoice_tax_consistency_check_enabled', true, $post_id ) ) {
			continue;
		}
		$r = call_user_func( $fn, $post_id );
		if ( ! empty( $r['ok'] ) || 'skip' === ( $r['message'] ?? '' ) ) {
			continue;
		}
		$msg = isset( $r['message'] ) ? (string) $r['message'] : '';
		if ( 'billable' === $name ) {
			$msg .= ' ' . mankai_portal_invoice_tax_runtime_components_for_log( $post_id );
		}
		mankai_log( $prefix . ' (' . $name . ') post ' . $post_id . ': ' . $msg );
	}
}

/**
 * JSON snippet of billable components for debug log (Prompt 7).
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_invoice_tax_runtime_components_for_log( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return '';
	}
	$pt = get_post_type( $post_id );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		$pre  = (float) mankai_portal_get_total_amount( $post_id );
		$fin  = (float) mankai_portal_calc_finance_charge_amount( $post_id );
		$tax  = (float) mankai_portal_sum_invoice_line_items_tax( $post_id );
		$sum  = $pre + $fin + $tax;
		$comp = array(
			'subtotal_pre_tax' => $pre,
			'finance'          => $fin,
			'tax_total'        => $tax,
			'recomputed_sum'   => mankai_portal_round_money( $sum ),
		);
	} else {
		$base   = (float) mankai_portal_get_total_amount( $post_id );
		$fin    = (float) mankai_portal_calc_finance_charge_amount( $post_id );
		$extras = (float) mankai_portal_sum_invoice_line_items( $post_id );
		$tax    = (float) mankai_portal_sum_invoice_line_items_tax( $post_id );
		$sum    = $base + $fin + $extras + $tax;
		$comp   = array(
			'base_total'     => $base,
			'finance'        => $fin,
			'extras_pre_tax' => $extras,
			'tax_total'      => $tax,
			'recomputed_sum' => mankai_portal_round_money( $sum ),
		);
	}
	return wp_json_encode( $comp );
}

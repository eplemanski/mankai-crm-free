<?php
/**
 * The invoice sheet model built from the invoice editor's unsaved fields, for
 * its live preview (see sheet.php for the model and sheet-html.php for the page).
 *
 * The fields are the POST names mankai_portal_save_general_invoice_core() reads, and
 * every figure comes from the helpers that save and the ledger run, so the
 * preview shows what saving would store.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheet model for the invoice editor's unsaved fields.
 *
 * Same shape as mankai_portal_invoice_sheet_model(). Pass the raw request array
 * ($_POST, still slashed): the fields are unslashed and sanitized exactly as
 * mankai_portal_save_general_invoice_core() does, so one form posts to both. An
 * invoice being edited has no payments (the payments lock), so paid is 0 and
 * the balance is the total.
 *
 * @param array<string,mixed> $input      Request fields (cp_general_invoice_*).
 * @param int                 $invoice_id Invoice being edited; 0 for a new one.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_sheet_model_from_input( array $input, int $invoice_id = 0 ): array {
	$is_invoice = $invoice_id > 0 && defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $invoice_id );
	$invoice_id = $is_invoice ? $invoice_id : 0;
	$fields     = mankai_portal_invoice_sheet_input_fields( $input );
	$rows       = mankai_portal_invoice_sheet_input_rows( $input['cp_general_invoice_rows'] ?? array(), $invoice_id );
	$plan       = 'deposit_and_plan' === $fields['mode'];

	$model = array_merge(
		mankai_portal_invoice_sheet_input_totals( $rows, $fields, $invoice_id ),
		mankai_portal_invoice_sheet_input_dates( $input, $invoice_id ),
		array(
			'entity_id'        => $invoice_id,
			'post_type'        => defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : 'mankai_crm_invoice',
			'is_preview'       => true,
			'currency'         => mankai_portal_invoice_sheet_input_currency( $invoice_id ),
			'issuer'           => mankai_portal_invoice_document_get_issuer(),
			'to'               => mankai_portal_invoice_sheet_recipient_for_user( $fields['client_id'] ),
			'inv_no'           => $invoice_id ? (string) $invoice_id : '',
			'inv_title'        => $fields['title'],
			'type_label'       => __( 'General invoice', 'mankai-crm' ),
			'status'           => $fields['save_as_draft'] ? 'draft' : 'open',
			'mode'             => $fields['mode'],
			'mode_label'       => $plan ? __( 'Deposit + plan', 'mankai-crm' ) : __( 'Pay in full', 'mankai-crm' ),
			'deposit_percent'  => (float) $fields['deposit_percent'],
			'plan_months'      => (int) $fields['plan_months'],
			'plan_fee_percent' => (float) $fields['finance_charge_percent'],
			'payments'         => array(),
		)
	);

	$model['terms'] = mankai_portal_invoice_sheet_terms_summary( $model );
	return mankai_portal_invoice_sheet_finish( $model );
}

/**
 * One request field, unslashed; null when absent or not a scalar.
 *
 * @param array<string,mixed> $input Request fields.
 * @param string              $key   Field name.
 * @return string|null
 */
function mankai_portal_invoice_sheet_input_scalar( array $input, $key ) {
	if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
		return null;
	}
	return (string) wp_unslash( (string) $input[ $key ] );
}

/**
 * The editor's scalar fields, read and sanitized like mankai_portal_save_general_invoice_core().
 *
 * Keep in step with that function (src/shell/actions.php): same names, same
 * defaults, same clamps.
 *
 * @param array<string,mixed> $input Request fields.
 * @return array{title:string,client_id:int,mode:string,deposit_percent:int,plan_months:int,finance_charge_percent:float,taxes_enabled:bool,save_as_draft:bool}
 */
function mankai_portal_invoice_sheet_input_fields( array $input ) {
	$title = sanitize_text_field( (string) mankai_portal_invoice_sheet_input_scalar( $input, 'cp_general_invoice_title' ) );
	$mode  = sanitize_key( (string) mankai_portal_invoice_sheet_input_scalar( $input, 'cp_general_invoice_payment_mode' ) );
	$mode  = in_array( $mode, array( 'pay_in_full', 'deposit_and_plan' ), true ) ? $mode : 'pay_in_full';

	$fields = array(
		'title'                  => '' !== $title ? $title : __( 'General invoice', 'mankai-crm' ),
		'client_id'              => absint( mankai_portal_invoice_sheet_input_scalar( $input, 'cp_general_invoice_client' ) ),
		'mode'                   => $mode,
		'deposit_percent'        => 0,
		'plan_months'            => 0,
		'finance_charge_percent' => 0.0,
		'taxes_enabled'          => ! empty( $input['cp_general_invoice_taxes_enabled'] ),
		'save_as_draft'          => ! empty( $input['cp_general_invoice_save_as_draft'] ),
	);

	if ( 'deposit_and_plan' === $mode ) {
		$deposit = mankai_portal_invoice_sheet_input_scalar( $input, 'cp_general_invoice_deposit_percent' );
		$fee     = mankai_portal_invoice_sheet_input_scalar( $input, 'cp_general_invoice_finance_charge_percent' );

		$fields['deposit_percent']        = max( 0, min( 100, null === $deposit ? 25 : absint( $deposit ) ) );
		$fields['plan_months']            = absint( mankai_portal_invoice_sheet_input_scalar( $input, 'cp_general_invoice_plan_months' ) );
		$fields['finance_charge_percent'] = max( 0.0, null === $fee ? 0.0 : (float) mankai_portal_to_float( $fee ) );
	}
	return $fields;
}

/**
 * The editor's line rows, exactly as the save stores them: both go through
 * mankai_portal_invoice_line_items_from_request() (line-items-input.php).
 *
 * @param mixed $rows_raw   cp_general_invoice_rows from the request (slashed).
 * @param int   $invoice_id Standalone invoice being edited, or 0 for a new one.
 * @return array<int,array<string,mixed>> Normalized rows (mankai_portal_normalize_invoice_line_items_list()).
 */
function mankai_portal_invoice_sheet_input_rows( $rows_raw, $invoice_id = 0 ) {
	return mankai_portal_invoice_line_items_from_request( $rows_raw, mankai_portal_invoice_line_items_stored( $invoice_id ) );
}

/**
 * Lines and totals for unsaved rows, with the helpers the save and the ledger run.
 *
 * Tax: the global rate, because every save re-snapshots it onto the invoice
 * (mankai_portal_snapshot_tax_rate_on_save( $id, true ), allowed while unpaid),
 * per line through invoice-tax-math.php as the mankai_portal_invoice_line_items
 * filter does. Total: mankai_portal_invoice_tax_math_billable_standalone_invoice(),
 * the standalone branch of mankai_portal_compute_billable_total_unlocked(), then
 * mankai_portal_billable_total_after_coupon() as mankai_portal_get_billable_total_amount() does.
 *
 * @param array<int,array<string,mixed>> $rows       Normalized rows.
 * @param array<string,mixed>            $fields     mankai_portal_invoice_sheet_input_fields() result.
 * @param int                            $invoice_id Invoice being edited, or 0.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_sheet_input_totals( array $rows, array $fields, $invoice_id ) {
	$rate   = (float) mankai_portal_get_sales_tax_rate_percent();
	$tax_on = ! empty( $fields['taxes_enabled'] ) && mankai_portal_invoice_tax_math_rate_decimal_from_percent( $rate ) > 0.0;

	$lines = array();
	foreach ( $rows as $row ) {
		$comp    = mankai_portal_invoice_tax_math_compute_line_tax( (float) $row['amount'], $rate, true, $tax_on );
		$lines[] = mankai_portal_invoice_sheet_line( $row['label'], $row['note'] ?? '', $row['qty'], $row['unit_price'], $row['amount'], $comp['tax_amount'] );
	}

	$sums     = mankai_portal_invoice_tax_math_totals( $rows, $rate, $tax_on );
	$subtotal = (float) $sums['subtotal_pre_tax'];
	$tax      = (float) $sums['tax_total'];
	$fee      = mankai_portal_invoice_sheet_plan_fee( $fields['mode'], $fields['finance_charge_percent'], $subtotal );
	$gross    = mankai_portal_invoice_tax_math_billable_standalone_invoice( $subtotal, $fee, $tax );
	$total    = (float) mankai_portal_billable_total_after_coupon( $invoice_id, $gross );
	$coupon   = mankai_portal_round_money( max( 0.0, $gross - $total ) );

	return array(
		'lines'          => $lines,
		'subtotal'       => $subtotal,
		'tax_label'      => mankai_portal_invoice_sheet_tax_label(),
		'tax_rate'       => $tax_on ? mankai_portal_invoice_tax_math_clamp_rate_percent( $rate ) : 0.0,
		'tax_amount'     => $tax,
		'plan_fee'       => $fee,
		'coupon_label'   => $coupon > 0 ? (string) mankai_portal_session_coupon_credit_label( $invoice_id ) : '',
		'coupon_credit'  => $coupon,
		'adjustment'     => 0.0,
		'total'          => $total,
		'paid'           => 0.0,
		'balance'        => $total,
		'deposit_amount' => mankai_portal_invoice_sheet_deposit( $fields['mode'], $fields['deposit_percent'], $total ),
	);
}

/**
 * Payment plan fee for an unsaved invoice.
 *
 * MIRRORS src/shared/ledger.php, mankai_portal_calc_finance_charge_amount() before
 * any snapshot: deposit + plan only, a percent of the pre-tax total_amount,
 * rounded. The ledger reads it from post meta and has no pure form to call;
 * change both together.
 *
 * @param string $mode    pay_in_full|deposit_and_plan.
 * @param float  $percent Fee percent.
 * @param float  $base    Pre-tax subtotal (total_amount).
 * @return float
 */
function mankai_portal_invoice_sheet_plan_fee( $mode, $percent, $base ) {
	if ( 'deposit_and_plan' !== $mode || (float) $percent <= 0 || (float) $base <= 0 ) {
		return 0.0;
	}
	return mankai_portal_round_money( (float) $base * ( (float) $percent / 100 ) );
}

/**
 * Deposit for an unsaved invoice.
 *
 * MIRRORS src/shared/ledger.php, mankai_portal_calc_deposit_required(): a percent
 * of the billable total (fee and tax included), rounded. Pay-in-full saves a 0%
 * deposit. Change both together.
 *
 * @param string $mode    pay_in_full|deposit_and_plan.
 * @param float  $percent Deposit percent.
 * @param float  $total   Billable total.
 * @return float
 */
function mankai_portal_invoice_sheet_deposit( $mode, $percent, $total ) {
	if ( 'deposit_and_plan' !== $mode ) {
		return 0.0;
	}
	return mankai_portal_round_money( (float) $total * ( (float) $percent / 100 ) );
}

/**
 * Issue and due dates for unsaved input.
 *
 * Issue: the invoice's own date, or today for a new one. Due: the posted
 * cp_general_invoice_due_date (or due_date) when it is a Y-m-d date; an empty
 * posted field means "no date of its own", so issue + CRM Settings > Invoicing >
 * invoice_due_days (default 14). With no due field posted at all, an existing
 * invoice keeps the due date it has (mankai_portal_invoice_due_date()).
 *
 * @param array<string,mixed> $input      Request fields.
 * @param int                 $invoice_id Invoice being edited, or 0.
 * @return array<string,string>
 */
function mankai_portal_invoice_sheet_input_dates( array $input, $invoice_id ) {
	$issue = $invoice_id && function_exists( 'get_the_date' ) ? (string) get_the_date( 'Y-m-d', $invoice_id ) : '';
	if ( ! mankai_portal_invoice_sheet_is_ymd( $issue ) ) {
		$issue = function_exists( 'current_time' ) ? substr( (string) current_time( 'Y-m-d' ), 0, 10 ) : gmdate( 'Y-m-d' );
	}

	$due    = '';
	$posted = false;
	foreach ( array( 'cp_general_invoice_due_date', 'due_date' ) as $key ) {
		$raw    = mankai_portal_invoice_sheet_input_scalar( $input, $key );
		$posted = $posted || null !== $raw;
		$raw    = sanitize_text_field( (string) $raw );
		$due    = mankai_portal_invoice_sheet_is_ymd( $raw ) ? $raw : '';
		if ( '' !== $due ) {
			break;
		}
	}
	if ( '' === $due && ! $posted && $invoice_id ) {
		$due = (string) mankai_portal_invoice_due_date( (int) $invoice_id );
	}
	if ( ! mankai_portal_invoice_sheet_is_ymd( $due ) ) {
		$due = mankai_portal_invoice_sheet_add_days( $issue, mankai_portal_invoice_sheet_due_days() );
	}

	return array(
		'issue_date' => $issue,
		'issued'     => mankai_portal_invoice_sheet_date_label( $issue ),
		'issue_year' => substr( $issue, 0, 4 ),
		'due_date'   => $due,
		'due'        => mankai_portal_invoice_sheet_date_label( $due ),
	);
}

/**
 * Currency for unsaved input, chosen as the save chooses it.
 *
 * Mirrors mankai_portal_save_general_invoice_core(): an existing invoice keeps its
 * currency; a new one gets the site default (USD under the launch lock).
 *
 * @param int $invoice_id Invoice being edited, or 0.
 * @return string Uppercase ISO code.
 */
function mankai_portal_invoice_sheet_input_currency( $invoice_id ) {
	$existing = $invoice_id ? strtoupper( sanitize_text_field( (string) get_post_meta( $invoice_id, 'mankai_currency', true ) ) ) : '';
	if ( preg_match( '/^[A-Z]{3}$/', $existing ) ) {
		return $existing;
	}
	$currency = (string) mankai_portal_get_default_currency();
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$currency = 'USD';
	}
	return (string) mankai_portal_sanitize_currency_meta( $currency );
}

/**
 * "Bill to" for a chosen client user (mankai_portal_invoice_document_get_recipient() reads it from a saved post).
 *
 * @param int $user_id Client user ID; 0 when none is chosen yet.
 * @return array{name:string,email:string}
 */
function mankai_portal_invoice_sheet_recipient_for_user( $user_id ) {
	$user_id = absint( $user_id );
	$user    = $user_id && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
	if ( ! $user ) {
		return array(
			'name'  => __( 'Client', 'mankai-crm' ),
			'email' => '',
		);
	}
	return array(
		'name'  => (string) $user->display_name,
		'email' => sanitize_email( (string) $user->user_email ),
	);
}

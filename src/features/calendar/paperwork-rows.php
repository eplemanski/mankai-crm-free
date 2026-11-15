<?php
/**
 * Calendar (route calendar): the event pane's Paperwork & money rows (questionnaire, contract,
 * retainer, balance), and what its sub-panes share with them: the money format, and the retainer
 * due and paid.
 *
 * Each row carries a short title, value and status for the pane (assets/js/cp-cal-detail-pane.js),
 * and a one-line label the phone's session detail lists (src/mobile/partials/sessions/detail.php).
 * The amounts are the ones the sub-panes show, so a row and the sub-pane it opens agree.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money as the rest of the CRM writes it ("$80.25"), as plain text.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_cal_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return mankai_portal_format_money_plain( (float) $amount, (string) $currency );
	}
	return $currency . ' ' . number_format( (float) $amount, 2 );
}

/**
 * The retainer a session asks for: with sales tax, less the coupon that reduced it at booking.
 *
 * @param int   $session_id      Session post ID.
 * @param float $retainer_amount The session's retainer_amount.
 * @return float
 */
function mankai_cal_session_retainer_due( $session_id, $retainer_amount ) {
	$due = function_exists( 'mankai_portal_retainer_with_sales_tax' ) ? (float) mankai_portal_retainer_with_sales_tax( $session_id, (float) $retainer_amount ) : (float) $retainer_amount;
	return function_exists( 'mankai_portal_apply_retainer_coupon_relief' ) ? (float) mankai_portal_apply_retainer_coupon_relief( $session_id, $due ) : $due;
}

/**
 * How much of the retainer is paid: cleared payments in the order listed, up to the retainer (as the
 * Retainer sub-pane counts them).
 *
 * @param array<int, array<string, mixed>> $rows From mankai_cal_slideout_payment_rows().
 * @param float                            $due  From mankai_cal_session_retainer_due().
 * @return float
 */
function mankai_cal_retainer_paid_from_rows( array $rows, $due ) {
	$paid = 0.0;
	foreach ( $rows as $r ) {
		if ( ! empty( $r['cleared'] ) ) {
			$paid += (float) ( $r['amount'] ?? 0 );
		}
		if ( $paid >= $due ) {
			return (float) $due;
		}
	}
	return $paid;
}

/**
 * Whether any payment on the session counts toward the retainer.
 *
 * @param array<int, array<string, mixed>> $rows From mankai_cal_slideout_payment_rows().
 * @return bool
 */
function mankai_cal_rows_have_retainer_payment( array $rows ) {
	$types = array( 'retainer', 'deposit', 'pay_in_full', 'manual', 'session_payment' );
	foreach ( $rows as $r ) {
		if ( ! empty( $r['is_retainer'] ) || in_array( $r['type'] ?? '', $types, true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the session type asks for a signed contract.
 *
 * @param string $session_type Session type key.
 * @return bool
 */
function mankai_cal_session_type_requires_contract( $session_type ) {
	$key = sanitize_key( (string) $session_type );
	if ( '' === $key || ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return false;
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	foreach ( (array) ( $settings['session_types'] ?? array() ) as $st ) {
		if ( is_array( $st ) && sanitize_key( (string) ( $st['key'] ?? '' ) ) === $key ) {
			return ! empty( $st['contract_required'] );
		}
	}
	return false;
}

/**
 * The Paperwork & money rows for a photographer session.
 *
 * @param int       $session_id         Session post ID.
 * @param bool|null $questionnaire_done Whether the questionnaire is done (null: look it up).
 * @return array{q:array,c:array,r:array,b:array} Each row: open, label, title, value, status, tone.
 */
function mankai_cal_forms_billing_hints_for_session( $session_id, $questionnaire_done = null ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return array();
	}
	$session_type = (string) get_post_meta( $session_id, 'mankai_session_type', true );
	$currency     = (string) get_post_meta( $session_id, 'mankai_currency', true );
	$currency     = '' !== $currency ? $currency : mankai_portal_get_default_currency();
	$total        = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $session_id )
		: (float) get_post_meta( $session_id, 'mankai_total_amount', true );
	$paid         = function_exists( 'mankai_portal_calc_paid_to_date' )
		? (float) mankai_portal_calc_paid_to_date( $session_id )
		: mankai_cal_session_paid_for_display( $session_id );
	$pay_rows     = mankai_cal_slideout_payment_rows( $session_id, $currency );
	$retainer     = (float) get_post_meta( $session_id, 'mankai_retainer_amount', true );
	$due          = mankai_cal_session_retainer_due( $session_id, $retainer );
	if ( null === $questionnaire_done ) {
		$questionnaire_done = function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' ) && mankai_portal_is_session_questionnaire_done_for_ui( $session_id );
	}

	return mankai_cal_paperwork_rows(
		array(
			'currency'          => $currency,
			'q_answers'         => count( mankai_cal_slideout_questionnaire_rows( $session_id, $session_type ) ),
			'q_done'            => (bool) $questionnaire_done,
			'signed'            => mankai_cal_post_has_signed_contract_evidence( $session_id, $session_type ),
			'contract_required' => mankai_cal_session_type_requires_contract( $session_type ),
			'retainer_set'      => $retainer > 0.009,
			'retainer_due'      => $due,
			'retainer_paid'     => mankai_cal_retainer_paid_from_rows( $pay_rows, $due ),
			'retainer_cleared'  => mankai_cal_retainer_cleared_sum_from_rows( $pay_rows ),
			'retainer_payments' => mankai_cal_rows_have_retainer_payment( $pay_rows ),
			'total'             => $total,
			'remaining'         => function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $session_id ) : max( 0, $total - $paid ),
			'payments'          => ! empty( $pay_rows ),
		)
	);
}

/**
 * The four rows from what a session has on file.
 *
 * @param array $f currency; q_answers (answered fields), q_done; signed, contract_required;
 *                 retainer_set (an amount is asked for), retainer_due, retainer_paid,
 *                 retainer_cleared, retainer_payments; total, remaining, payments.
 * @return array{q:array,c:array,r:array,b:array}
 */
function mankai_cal_paperwork_rows( array $f ) {
	return array(
		'q' => mankai_cal_paperwork_row_questionnaire( (int) $f['q_answers'], ! empty( $f['q_done'] ) ),
		'c' => mankai_cal_paperwork_row_contract( ! empty( $f['signed'] ), ! empty( $f['contract_required'] ) ),
		'r' => mankai_cal_paperwork_row_retainer( $f ),
		'b' => mankai_cal_paperwork_row_balance( (float) $f['total'], (float) $f['remaining'], ! empty( $f['payments'] ), (string) $f['currency'] ),
	);
}

/**
 * One row.
 *
 * @param bool   $open   Opens its sub-pane.
 * @param string $label  The phone's one-line label.
 * @param string $title  The pane's title.
 * @param string $value  Amount on the right ('' for none).
 * @param string $status Status pill text.
 * @param string $tone   Pill colour: success, warning or neutral.
 * @return array<string, mixed>
 */
function mankai_cal_paperwork_row( $open, $label, $title, $value, $status, $tone ) {
	return array(
		'open'   => (bool) $open,
		'label'  => $label,
		'title'  => $title,
		'value'  => $value,
		'status' => $status,
		'tone'   => $tone,
	);
}

/**
 * Questionnaire: Completed when done (as the session page decides), else how many answers came in.
 *
 * @param int  $answers Answered fields on file.
 * @param bool $done    Questionnaire done.
 * @return array<string, mixed>
 */
function mankai_cal_paperwork_row_questionnaire( $answers, $done ) {
	$label = $answers > 0
		/* translators: %d: number of questionnaire fields with answers */
		? sprintf( __( 'See questionnaire responses (%d)', 'mankai-crm' ), $answers )
		: __( 'No questionnaire responses on file', 'mankai-crm' );
	if ( $done ) {
		return mankai_cal_paperwork_row( $answers > 0, $label, __( 'Questionnaire', 'mankai-crm' ), '', __( 'Completed', 'mankai-crm' ), 'success' );
	}
	if ( $answers > 0 ) {
		return mankai_cal_paperwork_row( true, $label, __( 'Questionnaire', 'mankai-crm' ), '', __( 'In progress', 'mankai-crm' ), 'warning' );
	}
	return mankai_cal_paperwork_row( false, $label, __( 'Questionnaire', 'mankai-crm' ), '', __( 'No answers yet', 'mankai-crm' ), 'neutral' );
}

/**
 * Contract: Signed, or Not signed (amber when the session type asks for one).
 *
 * @param bool $signed   Signing evidence on file.
 * @param bool $required The session type asks for a contract.
 * @return array<string, mixed>
 */
function mankai_cal_paperwork_row_contract( $signed, $required ) {
	if ( $signed ) {
		return mankai_cal_paperwork_row( true, __( 'See signed contract & signing details', 'mankai-crm' ), __( 'Contract', 'mankai-crm' ), '', __( 'Signed', 'mankai-crm' ), 'success' );
	}
	return mankai_cal_paperwork_row( false, __( 'No contract signed yet', 'mankai-crm' ), __( 'Contract', 'mankai-crm' ), '', __( 'Not signed', 'mankai-crm' ), $required ? 'warning' : 'neutral' );
}

/**
 * Retainer: what it asks for after tax and coupons, and whether that is paid.
 *
 * @param array $f See mankai_cal_paperwork_rows().
 * @return array<string, mixed>
 */
function mankai_cal_paperwork_row_retainer( array $f ) {
	$cur   = (string) $f['currency'];
	$due   = (float) $f['retainer_due'];
	$title = __( 'Retainer', 'mankai-crm' );
	if ( $due > 0.009 || ! empty( $f['retainer_set'] ) ) {
		/* translators: %s: retainer amount after tax and coupons, e.g. $80.25 */
		$label = sprintf( __( 'See retainer of %s', 'mankai-crm' ), mankai_cal_money( $due, $cur ) );
		if ( $due <= 0.009 ) {
			return mankai_cal_paperwork_row( true, $label, $title, mankai_cal_money( 0, $cur ), __( 'Nothing due', 'mankai-crm' ), 'neutral' );
		}
		$owed = $due - (float) $f['retainer_paid'] > 0.009;
		return mankai_cal_paperwork_row( true, $label, $title, mankai_cal_money( $due, $cur ), $owed ? __( 'Due', 'mankai-crm' ) : __( 'Paid', 'mankai-crm' ), $owed ? 'warning' : 'success' );
	}
	if ( ! empty( $f['retainer_payments'] ) ) {
		$cleared = mankai_cal_money( (float) $f['retainer_cleared'], $cur );
		/* translators: %s: cleared retainer payments, e.g. $80.25 */
		return mankai_cal_paperwork_row( true, sprintf( __( 'See retainer payments (%s cleared)', 'mankai-crm' ), $cleared ), $title, $cleared, __( 'Paid', 'mankai-crm' ), 'success' );
	}
	return mankai_cal_paperwork_row( false, __( 'No retainer set for this session', 'mankai-crm' ), $title, '', __( 'None', 'mankai-crm' ), 'neutral' );
}

/**
 * Balance: what is left to pay, or Paid.
 *
 * @param float  $total     Billable total.
 * @param float  $remaining Left to pay.
 * @param bool   $payments  Any payment on file.
 * @param string $cur       Currency code.
 * @return array<string, mixed>
 */
function mankai_cal_paperwork_row_balance( $total, $remaining, $payments, $cur ) {
	$title = __( 'Balance', 'mankai-crm' );
	if ( $total <= 0.009 && ! $payments ) {
		return mankai_cal_paperwork_row( false, __( 'No payments on file', 'mankai-crm' ), $title, '', __( 'No payments', 'mankai-crm' ), 'neutral' );
	}
	/* translators: %s: balance left to pay, e.g. $208.65 */
	$label = sprintf( __( 'See balance & payments (%s remaining)', 'mankai-crm' ), mankai_cal_money( $remaining, $cur ) );
	if ( $remaining > 0.009 ) {
		return mankai_cal_paperwork_row( true, $label, $title, mankai_cal_money( $remaining, $cur ), __( 'Due', 'mankai-crm' ), 'warning' );
	}
	return mankai_cal_paperwork_row( true, $label, $title, '', __( 'Paid', 'mankai-crm' ), 'success' );
}

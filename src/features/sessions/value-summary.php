<?php
/**
 * How a session's money adds up on screen: the value card rows, the Edit value
 * panel summary, the retainer figures behind the Booking details balance rows,
 * each showing what a checkout coupon took off, and what Record payment offers
 * (the parts to pay toward, where the panel opens, its money fields).
 *
 * The coupon math lives in src/shared/coupon-credit.php; this file only lays it
 * out. Loaded eagerly by the bootstrap so the lazily loaded edit panels and
 * sessions page can call it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// What a locked total owes for add-on changes, and the card's "Add to balance".
require_once __DIR__ . '/addon-billing.php';
// The value card's data and markup, from the rows below.
require_once __DIR__ . '/value-card.php';

/**
 * A retainer with its share of the sales tax that is actually inside the
 * session's total, read off the ledger rather than worked out at today's rate:
 * a session whose total carries no tax (booked before the studio charged any)
 * shows the retainer that was charged.
 *
 * @param int   $session_id Session post ID.
 * @param float $retainer   Retainer before tax (retainer_amount meta).
 * @return float
 */
function mankai_portal_session_retainer_with_ledger_tax( $session_id, $retainer ) {
	$retainer = max( 0.0, (float) $retainer );
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$tax      = function_exists( 'mankai_portal_get_entity_tax_total' ) ? (float) mankai_portal_get_entity_tax_total( $session_id ) : 0.0;
	if ( $retainer <= $tol || $tax <= $tol || ! function_exists( 'mankai_portal_get_billable_total_amount' ) ) {
		return $retainer;
	}
	$credit = function_exists( 'mankai_portal_session_coupon_credit' ) ? (float) mankai_portal_session_coupon_credit( $session_id ) : 0.0;
	$fee    = function_exists( 'mankai_portal_calc_finance_charge_amount' ) ? (float) mankai_portal_calc_finance_charge_amount( $session_id ) : 0.0;
	$base   = (float) mankai_portal_get_billable_total_amount( $session_id ) + $credit - $tax - $fee;
	return $base > $tol ? $retainer + mankai_portal_round_money( $retainer * $tax / $base ) : $retainer;
}

/**
 * Retainer figures behind the Booking details balance rows and Record payment,
 * all from the ledger, so the rows add up to the value card: the retainer and
 * the remainder to the amount owed, what is left of each to the balance.
 *
 * The amount is what had to be paid to book: the retainer with its share of the
 * tax the ledger holds (mankai_portal_session_retainer_with_ledger_tax()) minus the
 * checkout coupon that reduced it. A retainer the coupon covered completely has
 * nothing left to collect. While it is unsettled, payments count toward it
 * first. Once the ledger has it settled, the row shows what was actually paid
 * toward it, never more than was collected (a retainer paid before tax, or
 * partly refunded since), and the rest of the balance is the remainder's.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $facts      mankai_portal_session_workspace_payment_facts().
 * @param array<string, mixed> $ctx        Unused: the figures no longer take a retainer worked out by the caller.
 * @param float                $tol        Money tolerance.
 * @return array{has:bool, amount:float, left:float, relief:float} `has` is whether
 *         the session has a retainer at all, `left` what is still unpaid of it.
 */
function mankai_portal_session_booking_retainer_figures( $session_id, array $facts, array $ctx, $tol ) {
	unset( $ctx );
	$out = array(
		'has'    => (float) $facts['retainer'] > $tol,
		'amount' => 0.0,
		'left'   => 0.0,
		'relief' => function_exists( 'mankai_portal_session_coupon_relief' ) ? mankai_portal_session_coupon_relief( $session_id ) : 0.0,
	);
	if ( ! $out['has'] ) {
		return $out;
	}

	$amount = mankai_portal_session_retainer_with_ledger_tax( $session_id, (float) $facts['retainer'] );
	if ( $out['relief'] > 0 ) {
		$amount = max( 0.0, round( $amount - $out['relief'], 2 ) );
	}
	$paid      = function_exists( 'mankai_portal_calc_paid_to_date' ) ? (float) mankai_portal_calc_paid_to_date( $session_id ) : 0.0;
	$remaining = max( 0.0, (float) ( $facts['remaining'] ?? 0 ) );
	$settled   = ! function_exists( 'mankai_portal_unpaid_retainer_amount' ) || (float) mankai_portal_unpaid_retainer_amount( $session_id ) <= $tol;
	if ( $settled ) {
		$out['amount'] = min( $amount, max( 0.0, $paid ) );
		return $out;
	}
	$out['amount'] = $amount;
	$out['left']   = min( max( 0.0, round( $amount - $paid, 2 ) ), $remaining );
	return $out;
}

/**
 * Whether the session still owes its retainer, after the checkout coupon that
 * reduced it: something is left to pay, it is not marked paid, and payments so
 * far have not covered it.
 *
 * @param int   $session_id       Session post ID.
 * @param float $retainer_display List retainer, tax included.
 * @param float $paid             Paid to date.
 * @param float $tol              Money tolerance.
 * @return bool
 */
function mankai_portal_session_retainer_still_owed( $session_id, $retainer_display, $paid, $tol ) {
	$net = function_exists( 'mankai_portal_apply_retainer_coupon_relief' )
		? mankai_portal_apply_retainer_coupon_relief( $session_id, $retainer_display )
		: $retainer_display;
	return $net > $tol && ! get_post_meta( $session_id, 'mankai_retainer_paid', true ) && ( $paid + $tol ) < $net;
}

/**
 * The value card's Sales tax row: the session's tax amount and the rate
 * worded the way the invoice sheet words it (mankai_portal_invoice_sheet_totals_html()),
 * from the same ledger source, so the card never recomputes tax on its own.
 *
 * A session billed by phase has no row: its total is the sum of its phases, and
 * phase invoices carry no sales tax, so there is none inside it to split out.
 *
 * @param int   $session_id Session post ID.
 * @param float $tol        Money tolerance.
 * @return array{label:string, amount:float, sign:string}|null Null when the session has no tax.
 */
function mankai_portal_session_value_tax_line( $session_id, $tol ) {
	if ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		return null;
	}
	$tax = function_exists( 'mankai_portal_get_entity_tax_total' ) ? (float) mankai_portal_get_entity_tax_total( $session_id ) : 0.0;
	if ( $tax <= $tol ) {
		return null;
	}
	$label = function_exists( 'mankai_portal_get_sales_tax_label' ) ? (string) mankai_portal_get_sales_tax_label() : __( 'Sales tax', 'mankai-crm' );
	$rate  = function_exists( 'mankai_portal_get_effective_tax_rate' ) ? (float) mankai_portal_get_effective_tax_rate( $session_id ) : 0.0;
	if ( $rate > 0 && function_exists( 'mankai_portal_invoice_sheet_format_percent' ) ) {
		/* translators: 1: tax name, e.g. Sales tax, 2: rate, e.g. 7% */
		$label = sprintf( __( '%1$s (%2$s)', 'mankai-crm' ), $label, mankai_portal_invoice_sheet_format_percent( $rate ) );
	}
	return array(
		'label'  => $label,
		'amount' => $tax,
		'sign'   => '',
	);
}

/**
 * What makes up the amount a session owes, as lines that add up to it: the
 * price before tax and coupon, the coupon, the sales tax, the payment plan fee,
 * then the amount owed. A session with none of those has one line, its total.
 * The staff value card and the client's session page print these same lines.
 *
 * The coupon is whichever kind the booking used: a retainer coupon's balance
 * credit, or what a session or "both" coupon took off the price (that one is
 * already out of the stored price, so it is added back above its own line). A
 * price coupon whose dollars are unknown is named without an amount. A session
 * billed by phase only has its total: the phases are in Booking details.
 *
 * @param int   $session_id Session post ID.
 * @param float $total      Billable total (after the coupon, tax and fee included).
 * @param float $tol        Money tolerance.
 * @return array<int, array{label:string, amount:float|null, sign:string}> A null amount prints no figure.
 */
function mankai_portal_session_value_price_lines( $session_id, $total, $tol ) {
	$total_line = array(
		'label'  => __( 'Total', 'mankai-crm' ),
		'amount' => (float) $total,
		'sign'   => '',
	);
	if ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		return mankai_portal_session_value_phase_lines( $session_id, $total_line, $tol );
	}

	$off      = function_exists( 'mankai_portal_session_coupon_line_amount' ) ? (float) mankai_portal_session_coupon_line_amount( $session_id ) : 0.0;
	$named    = $off <= $tol && function_exists( 'mankai_portal_session_coupon_is_on_price' ) && mankai_portal_session_coupon_is_on_price( $session_id );
	$tax_line = mankai_portal_session_value_tax_line( $session_id, $tol );
	$tax      = null !== $tax_line ? (float) $tax_line['amount'] : 0.0;
	$fee      = function_exists( 'mankai_portal_calc_finance_charge_amount' ) ? (float) mankai_portal_calc_finance_charge_amount( $session_id ) : 0.0;
	$fee      = $fee > $tol ? $fee : 0.0;
	$adjust   = mankai_portal_session_value_adjustment( $session_id, $total, $tax + $fee, $tol );
	if ( $off <= $tol && ! $named && null === $tax_line && $fee <= 0 && 0.0 === $adjust ) {
		return array( $total_line );
	}

	$lines = mankai_portal_session_coupon_summary_lines( $session_id, $total, max( 0.0, $off ), $tax + $fee + $adjust );
	if ( $named ) {
		$lines[1]['amount'] = null;
	} elseif ( $off <= $tol ) {
		array_pop( $lines );
	}
	if ( null !== $tax_line ) {
		$lines[] = $tax_line;
	}
	if ( $fee > 0 ) {
		$lines[] = array(
			'label'  => __( 'Payment plan fee', 'mankai-crm' ),
			'amount' => $fee,
			'sign'   => '',
		);
	}
	if ( 0.0 !== $adjust ) {
		$line     = array(
			'label'  => __( 'Adjustment', 'mankai-crm' ),
			'amount' => abs( $adjust ),
			'sign'   => $adjust < 0 ? '−' : '',
		);
		$unbilled = $adjust < 0 && function_exists( 'mankai_portal_session_unbilled_addons' ) ? mankai_portal_session_unbilled_addons( $session_id ) : null;
		if ( $unbilled && abs( $unbilled['amount'] + $adjust ) <= $tol ) {
			/* translators: %s: add-on names. Staff see this on the value card for add-ons the session never billed. */
			$line['staff_label'] = sprintf( __( '%s, not billed', 'mankai-crm' ), implode( ', ', $unbilled['labels'] ) );
		}
		$lines[] = $line;
	}
	$total_line['label'] = __( 'Amount owed', 'mankai-crm' );
	$lines[]             = $total_line;
	return $lines;
}

/**
 * The top of the "Balance & payments" sheet (the phone's, and the calendar
 * pane's): the same lines the value card adds up, as label and value rows. A
 * session with nothing but a total keeps its one "Session total" row.
 *
 * @param int    $session_id Session post ID.
 * @param float  $total      Billable total.
 * @param string $currency   Display currency.
 * @return array<int, array{label:string, value:string}>
 */
function mankai_portal_session_balance_sheet_rows( $session_id, $total, $currency ) {
	$money = static function ( $amount ) use ( $currency ) {
		return function_exists( 'mankai_cal_money' ) ? (string) mankai_cal_money( $amount, $currency ) : (string) mankai_portal_session_format_workspace_money( $amount, $currency );
	};
	$tol   = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$lines = ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $session_id ) )
		? mankai_portal_session_value_price_lines( $session_id, $total, $tol )
		: array();
	if ( count( $lines ) < 2 ) {
		return array(
			array(
				'label' => __( 'Session total', 'mankai-crm' ),
				'value' => $money( $total ),
			),
		);
	}
	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = array(
			// A sheet row is one line wide: the coupon goes by its code, without what it took off.
			'label' => (string) ( $line['short'] ?? $line['label'] ),
			'value' => null === $line['amount'] ? '' : $line['sign'] . $money( $line['amount'] ),
		);
	}
	$rows[ count( $rows ) - 1 ]['label'] = __( 'Session total', 'mankai-crm' );
	return $rows;
}

/**
 * The price lines of a session billed by phase. A plan that carries sales tax
 * (shared/phase-tax.php) splits it out: the phases before tax, their tax, what
 * is owed. A plan without tax has its total only, and says so when the studio
 * charges tax for this kind of session now: nothing was charged on this plan,
 * and nothing is added to it.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $total_line The total, labelled Total (label, amount, sign).
 * @param float                $tol        Money tolerance.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_session_value_phase_lines( $session_id, array $total_line, $tol ) {
	$tax = function_exists( 'mankai_portal_phase_plan_tax_total' ) ? (float) mankai_portal_phase_plan_tax_total( $session_id ) : 0.0;
	if ( $tax <= $tol ) {
		if ( function_exists( 'mankai_portal_phase_plan_is_untaxed' ) && mankai_portal_phase_plan_is_untaxed( $session_id ) ) {
			$total_line['note'] = __( 'Sales tax was not charged on this plan.', 'mankai-crm' );
		}
		return array( $total_line );
	}
	$label = function_exists( 'mankai_portal_get_sales_tax_label' ) ? (string) mankai_portal_get_sales_tax_label() : __( 'Sales tax', 'mankai-crm' );
	$rate  = (float) mankai_portal_phase_tax_rate( $session_id );
	if ( $rate > 0 && function_exists( 'mankai_portal_invoice_sheet_format_percent' ) ) {
		/* translators: 1: tax name, e.g. Sales tax, 2: rate, e.g. 7% */
		$label = sprintf( __( '%1$s (%2$s)', 'mankai-crm' ), $label, mankai_portal_invoice_sheet_format_percent( $rate ) );
	}
	$owed          = $total_line;
	$owed['label'] = __( 'Amount owed', 'mankai-crm' );
	return array(
		array(
			'label'  => __( 'Session price', 'mankai-crm' ),
			'amount' => (float) $total_line['amount'] - $tax,
			'sign'   => '',
		),
		array(
			'label'  => $label,
			'amount' => $tax,
			'sign'   => '',
		),
		$owed,
	);
}

/**
 * What the session's price, add-on lines, tax and fee leave unexplained in the
 * total the ledger bills, the invoice's "Adjustment" (mankai_portal_invoice_sheet_adjustment()).
 * Normally nothing. Not nothing when the ledger bills a total locked at the
 * first payment that the lines no longer add up to, such as an add-on put on
 * the session afterwards.
 *
 * @param int   $session_id Session post ID.
 * @param float $total      Billable total (after a retainer coupon's credit).
 * @param float $added      Sales tax and payment plan fee inside the total.
 * @param float $tol        Money tolerance.
 * @return float 0.0 when the lines explain the total.
 */
function mankai_portal_session_value_adjustment( $session_id, $total, $added, $tol ) {
	if ( ! function_exists( 'mankai_portal_get_total_amount' ) || ! function_exists( 'mankai_portal_sum_invoice_line_items' ) ) {
		return 0.0;
	}
	$credit = function_exists( 'mankai_portal_session_coupon_credit' ) ? (float) mankai_portal_session_coupon_credit( $session_id ) : 0.0;
	$lines  = (float) mankai_portal_get_total_amount( $session_id ) + (float) mankai_portal_sum_invoice_line_items( $session_id );
	$diff   = mankai_portal_round_money( (float) $total - ( $lines + (float) $added - $credit ) );
	return abs( $diff ) > $tol ? $diff : 0.0;
}

/**
 * What the Collected figure does not say by itself: how much of it a gift card
 * paid, how much was refunded (Collected is already net of refunds), and tips,
 * which sit outside the bill. Read off the session's own payment records, the
 * ones the ledger adds up; print orders and other payments that do not count
 * toward the session's balance are left out, as the ledger leaves them out.
 *
 * @param int $session_id Session post ID.
 * @return array{gift_card:float, refunded:float, tips:float}
 */
function mankai_portal_session_value_payment_facts( $session_id ) {
	$out = array(
		'gift_card' => 0.0,
		'refunded'  => 0.0,
		'tips'      => 0.0,
	);
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! function_exists( 'mankai_portal_payment_get_net_applied_amount' ) || ! function_exists( 'mankai_portal_ledger_balance_flag_counts' ) ) {
		return $out;
	}
	$ids = get_posts(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_query'  => array(
				array(
					'key'   => 'mankai_project_id',
					'value' => absint( $session_id ),
				),
			),
		)
	);
	foreach ( $ids as $payment_id ) {
		$status = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) );
		if ( ! in_array( $status, array( 'completed', 'refunded' ), true ) ) {
			continue;
		}
		$net = (float) mankai_portal_payment_get_net_applied_amount( $payment_id );
		if ( function_exists( 'mankai_portal_payment_is_tip' ) && mankai_portal_payment_is_tip( $payment_id ) ) {
			$out['tips'] += $net;
			continue;
		}
		if ( ! mankai_portal_ledger_balance_flag_counts( get_post_meta( $payment_id, 'mankai_applies_to_project_balance', true ) ) ) {
			continue;
		}
		$out['refunded'] += function_exists( 'mankai_portal_payment_get_gateway_refund_total' ) ? (float) mankai_portal_payment_get_gateway_refund_total( $payment_id ) : 0.0;
		if ( 'completed' === $status && 'gift_card' === sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_method', true ) ) ) {
			$out['gift_card'] += $net;
		}
	}
	return array_map( 'mankai_portal_round_money', $out );
}

/**
 * Money rows of the session value card as data: the lines that add up to what is owed
 * (mankai_portal_session_value_price_lines()), what has been collected with a note
 * naming a gift card or a refund inside it, and any tip. Every figure is finished text.
 *
 * @param int    $session_id Session post ID.
 * @param float  $total      Billable total (after the coupon, tax included).
 * @param float  $paid       Paid to date.
 * @param string $currency   Display currency.
 * @param float  $tol        Money tolerance.
 * @return array<int, array{label:string, figure:string, note:string}> A line with no figure has ''.
 */
function mankai_portal_session_value_rows_data( $session_id, $total, $paid, $currency, $tol ) {
	$facts = mankai_portal_session_value_payment_facts( $session_id );
	$notes = array();
	if ( $facts['gift_card'] > $tol ) {
		/* translators: %s: amount a gift card paid */
		$notes[] = sprintf( __( '%s paid by gift card', 'mankai-crm' ), mankai_portal_session_format_workspace_money( $facts['gift_card'], $currency ) );
	}
	if ( $facts['refunded'] > $tol ) {
		/* translators: %s: amount refunded to the client */
		$notes[] = sprintf( __( '%s refunded', 'mankai-crm' ), mankai_portal_session_format_workspace_money( $facts['refunded'], $currency ) );
	}
	if ( (float) $paid - (float) $total > $tol ) {
		// More was collected than is owed now, such as an add-on taken off after it was paid for. Nothing is refunded by itself.
		/* translators: %s: amount collected beyond what is owed */
		$notes[] = sprintf( __( '%s overpaid', 'mankai-crm' ), mankai_portal_session_format_workspace_money( (float) $paid - (float) $total, $currency ) );
	}

	$lines   = mankai_portal_session_value_price_lines( $session_id, $total, $tol );
	$lines[] = array(
		'label'  => __( 'Collected', 'mankai-crm' ),
		'amount' => $paid,
		'sign'   => '',
		'note'   => implode( ' · ', $notes ),
	);
	if ( $facts['tips'] > $tol ) {
		$lines[] = array(
			'label'  => __( 'Tip', 'mankai-crm' ),
			'amount' => $facts['tips'],
			'sign'   => '',
		);
	}

	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = array(
			'label'  => (string) ( $line['staff_label'] ?? $line['label'] ),
			'figure' => null === $line['amount'] ? '' : $line['sign'] . mankai_portal_session_format_workspace_money( $line['amount'], $currency ),
			'note'   => (string) ( $line['note'] ?? '' ),
		);
	}
	return $rows;
}

/**
 * The value card's money rows as markup.
 *
 * @param array<int, array{label:string, figure:string, note:string}> $rows mankai_portal_session_value_rows_data().
 * @return string Escaped markup.
 */
function mankai_portal_session_value_rows_markup( array $rows ) {
	$html = '<div class="cp-sv-summary__rows">';
	foreach ( $rows as $row ) {
		$html .= '<div class="cp-sv-summary__row"><span>' . esc_html( $row['label'] ) . '</span><span>' . esc_html( $row['figure'] ) . '</span></div>';
		if ( '' !== $row['note'] ) {
			$html .= '<p class="cp-sv-summary__note">' . esc_html( $row['note'] ) . '</p>';
		}
	}
	return $html . '</div>';
}

/**
 * The line under the card's amount: how the session is billed. A payment plan
 * says so in the words Booking details uses for it; the rest is the billing
 * mode's own short label.
 *
 * @param int $session_id Session post ID.
 * @return string '' when there is nothing to say.
 */
function mankai_portal_session_value_mode_label( $session_id ) {
	$billing = function_exists( 'mankai_portal_project_get_billing_mode' ) ? sanitize_key( (string) mankai_portal_project_get_billing_mode( $session_id ) ) : '';
	if ( 'milestones' !== $billing && function_exists( 'mankai_portal_get_payment_mode' ) && 'deposit_and_plan' === mankai_portal_get_payment_mode( $session_id ) && function_exists( 'mankai_portal_session_payment_mode_label' ) ) {
		return (string) mankai_portal_session_payment_mode_label( 'deposit_and_plan' );
	}
	return function_exists( 'mankai_portal_admin_project_billing_mode_chip_label' ) ? (string) mankai_portal_admin_project_billing_mode_chip_label( $billing ) : '';
}

/**
 * The card's headline for a tone (mankai_portal_session_value_card_tone()): the
 * pill's words, the amount beside it and the pill's colour class.
 *
 * The success/warning/danger classes are the family that is solid everywhere,
 * same as the booking rows; cp-admin-status--paid/--awaiting/--overdue read
 * blank on this route (no colour token behind them here). A session that never
 * owed anything (a coupon covered its whole price) is not called paid.
 *
 * @param string $tone      paid|due|due_soon|overdue.
 * @param float  $total     Billable total.
 * @param float  $remaining Ledger remaining.
 * @param float  $paid      Paid to date.
 * @param float  $tol       Money tolerance.
 * @return array{0:string,1:float,2:string} Label, amount, status class.
 */
function mankai_portal_session_value_headline( $tone, $total, $remaining, $paid, $tol ) {
	if ( 'paid' === $tone ) {
		$free = $total <= $tol && $paid <= $tol;
		return array( $free ? __( 'Nothing owed', 'mankai-crm' ) : __( 'Paid in full', 'mankai-crm' ), (float) $total, 'cp-admin-status--success' );
	}
	if ( 'overdue' === $tone ) {
		return array( __( 'Overdue', 'mankai-crm' ), (float) $remaining, 'cp-admin-status--danger' );
	}
	if ( 'due_soon' === $tone ) {
		return array( __( 'Due soon', 'mankai-crm' ), (float) $remaining, 'cp-admin-status--warning' );
	}
	return array( $paid > $tol ? __( 'Partially paid', 'mankai-crm' ) : __( 'Balance due', 'mankai-crm' ), (float) $remaining, 'cp-admin-status--warning' );
}

/**
 * The value card's invoice link target: the session's own invoice account,
 * the same one workspace-provider.php offers as invoice_url and gated the
 * same way (only when the invoice account actually exists).
 *
 * @param int $session_id Session post ID.
 * @return string Empty when the session has no invoice.
 */
function mankai_portal_session_value_invoice_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return '';
	}
	$ok = function_exists( 'mankai_workspace_invoices_validate_record' )
		? (bool) mankai_workspace_invoices_validate_record( $session_id )
		: ( 'publish' === get_post_status( $session_id ) );
	if ( ! $ok || ! function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ) {
		return '';
	}
	return (string) mankai_portal_get_admin_invoice_account_detail_url( $session_id );
}

/**
 * The value card's top-right buttons as markup: Edit value, plus Go to invoice when the session has one, opening it in
 * a new tab so staff keep this page.
 *
 * @param string $invoice_url mankai_portal_session_value_invoice_url(), '' for none.
 * @return string Escaped markup.
 */
function mankai_portal_session_value_action_buttons_markup( $invoice_url ) {
	$html  = '<div class="cp-sv-summary__value-actions">';
	$html .= '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-panel-trigger cp-sv-summary__edit-btn" data-cp-panel="value" data-cp-panel-title="' . esc_attr__( 'Edit value', 'mankai-crm' ) . '">' . esc_html__( 'Edit value', 'mankai-crm' ) . '</button>';
	if ( '' !== $invoice_url ) {
		$html .= '<a class="crm-btn crm-btn--secondary crm-btn--sm cp-sv-summary__invoice-btn" href="' . esc_url( $invoice_url ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr__( 'Open invoice in a new tab', 'mankai-crm' ) . '" title="' . esc_attr__( 'Open invoice in a new tab', 'mankai-crm' ) . '">' . esc_html__( 'Invoice', 'mankai-crm' ) . '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg></a>';
	}
	return $html . '</div>';
}

/**
 * The Summary group closing the Edit value panel: total, retainer, coupon and
 * collected, then what is still owed.
 *
 * Total, retainer and still owed print as zero in the session's currency;
 * assets/js/session-value-panel.js fills them from the fields, reads the
 * coupon credit and what was paid off the data attributes, and formats with
 * the currency the summary carries.
 *
 * @param int    $session_id       Session post ID.
 * @param float  $ledger_remaining mankai_portal_calc_remaining(), used under phase billing.
 * @param float  $tol              Money tolerance.
 * @param string $currency         The session's currency code.
 * @return void
 */
function mankai_portal_admin_session_render_value_summary( $session_id, $ledger_remaining, $tol, $currency = '' ) {
	$credit    = function_exists( 'mankai_portal_session_coupon_credit' ) ? mankai_portal_session_coupon_credit( $session_id ) : 0.0;
	$paid      = function_exists( 'mankai_portal_calc_paid_to_date' ) ? (float) mankai_portal_calc_paid_to_date( $session_id ) : 0.0;
	$ret_label = $credit > $tol ? __( 'Retainer before coupon', 'mankai-crm' ) : __( 'Retainer', 'mankai-crm' );
	$zero      = mankai_portal_session_format_workspace_money( 0, $currency );
	$format    = mankai_portal_admin_session_value_money_format( $currency );

	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Summary', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-se-value-summary" data-cp-money-symbol="' . esc_attr( $format['symbol'] ) . '" data-cp-money-space="' . esc_attr( $format['space'] ) . '" data-cp-money-decimals="' . esc_attr( $format['decimals'] ) . '">';
	echo '<div class="cp-se-value-summary__row"><span>' . esc_html__( 'Total', 'mankai-crm' ) . '</span><span id="cp-se-sum-total" class="cp-se-value-summary__amount">' . esc_html( $zero ) . '</span></div>';
	echo '<div class="cp-se-value-summary__row"><span>' . esc_html( $ret_label ) . '</span><span id="cp-se-sum-retainer" class="cp-se-value-summary__amount">' . esc_html( $zero ) . '</span></div>';
	if ( $credit > $tol ) {
		echo '<div class="cp-se-value-summary__row"><span>' . esc_html( mankai_portal_session_coupon_credit_label( $session_id ) ) . '</span><span id="cp-se-sum-coupon" class="cp-se-value-summary__amount">−' . esc_html( mankai_portal_session_format_workspace_money( $credit, $currency ) ) . '</span></div>';
	}
	if ( $paid > $tol ) {
		echo '<div class="cp-se-value-summary__row"><span>' . esc_html__( 'Collected', 'mankai-crm' ) . '</span><span id="cp-se-sum-paid" class="cp-se-value-summary__amount">' . esc_html( mankai_portal_session_format_workspace_money( $paid, $currency ) ) . '</span></div>';
	}
	echo '<div class="cp-se-value-summary__row cp-se-value-summary__row--total"><span>' . esc_html__( 'Still owed', 'mankai-crm' ) . '</span><span id="cp-se-sum-remaining" class="cp-se-value-summary__amount" data-cp-calc-remaining="' . esc_attr( (string) $ledger_remaining ) . '" data-cp-coupon-credit="' . esc_attr( (string) $credit ) . '" data-cp-paid="' . esc_attr( (string) $paid ) . '">' . esc_html( $zero ) . '</span></div>';
	echo '</div></section>';
}

/**
 * How the Edit value panel script prints the session's currency: its symbol,
 * whether a space follows it ('1' or '0') and its decimals - the same as
 * mankai_portal_format_money_plain().
 *
 * @param string $currency Currency code ('' = the site's).
 * @return array{symbol:string, space:string, decimals:string}
 */
function mankai_portal_admin_session_value_money_format( $currency ) {
	if ( ! function_exists( 'mankai_portal_get_currency_symbol' ) ) {
		return array(
			'symbol'   => '$',
			'space'    => '0',
			'decimals' => '2',
		);
	}
	$code   = '' !== (string) $currency ? strtoupper( (string) $currency ) : mankai_portal_get_default_currency();
	$symbol = (string) mankai_portal_get_currency_symbol( $code );
	return array(
		'symbol'   => $symbol,
		'space'    => mankai_portal_currency_symbol_needs_space( $symbol ) ? '1' : '0',
		'decimals' => (string) (int) mankai_portal_get_currency_decimals( $code ),
	);
}



/**
 * What a session still owes toward each part, split the way the Booking
 * details balance rows split it (mankai_portal_session_booking_balance_rows()):
 * the retainer when the session has one (tax included, after a checkout
 * coupon), then the remainder. Record payment offers these parts to pay toward.
 *
 * A session on phase billing, or without a retainer, has only the remainder.
 *
 * @param int $session_id Session post ID.
 * @return array<string, array{amount:float, left:float}> 'retainer' (when the session has one), then 'remainder'.
 */
function mankai_portal_session_payment_parts( $session_id ) {
	$session_id = absint( $session_id );
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$facts      = mankai_portal_session_workspace_payment_facts( $session_id );
	$total      = function_exists( 'mankai_portal_get_billable_total_amount' ) ? (float) mankai_portal_get_billable_total_amount( $session_id ) : 0.0;
	$ret        = mankai_portal_session_booking_retainer_figures( $session_id, $facts, array(), $tol );

	$parts = array();
	if ( $ret['has'] && $ret['amount'] > $tol ) {
		$parts['retainer'] = array(
			'amount' => $ret['amount'],
			'left'   => $ret['left'],
		);
	}
	$ret_amount         = isset( $parts['retainer'] ) ? $ret['amount'] : 0.0;
	$ret_left           = isset( $parts['retainer'] ) ? $ret['left'] : 0.0;
	$parts['remainder'] = array(
		'amount' => max( 0.0, $total - $ret_amount ),
		'left'   => max( 0.0, (float) $facts['remaining'] - $ret_left ),
	);
	return $parts;
}

/**
 * The category a recorded payment is stored under: 'retainer' only while some
 * of the session's retainer is still unpaid, otherwise the remainder, stored as
 * 'session' like every session payment before it.
 *
 * @param int    $session_id Session post ID.
 * @param string $requested  The part staff picked ('retainer' or 'remainder').
 * @return string 'retainer' or 'session'.
 */
function mankai_portal_session_payment_category( $session_id, $requested ) {
	if ( 'retainer' !== sanitize_key( (string) $requested ) ) {
		return 'session';
	}
	$tol   = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$parts = mankai_portal_session_payment_parts( $session_id );
	return ( isset( $parts['retainer'] ) && $parts['retainer']['left'] > $tol ) ? 'retainer' : 'session';
}

/**
 * A money input in a session side panel: the currency symbol sits inside the
 * field, before the number (.cp-ep-money, popups/entity-panel-embed.css).
 *
 * @param string                $id       Input id.
 * @param string                $name     Input name.
 * @param string                $value    Current value ('' for none).
 * @param string                $currency Currency code.
 * @param array<string, string> $attrs    Other attributes; step 0.01, min 0 and placeholder 0.00 unless given.
 * @return void
 */
function mankai_portal_admin_session_render_money_input( $id, $name, $value, $currency, array $attrs = array() ) {
	$attrs  = array(
		'id'    => $id,
		'name'  => $name,
		'value' => $value,
	) + $attrs + array(
		'step'        => '0.01',
		'min'         => '0',
		'placeholder' => '0.00',
	);
	$symbol = mankai_portal_admin_session_value_money_format( $currency )['symbol'];
	$wide   = ( function_exists( 'mb_strlen' ) ? mb_strlen( $symbol ) : strlen( $symbol ) ) > 1;
	echo '<span class="cp-ep-money' . ( $wide ? ' cp-ep-money--wide' : '' ) . '"><span class="cp-ep-money__symbol" aria-hidden="true">' . esc_html( $symbol ) . '</span>';
	echo '<input class="cp-ep-input" type="number" inputmode="decimal"';
	foreach ( $attrs as $name => $value ) {
		echo ' ' . esc_attr( sanitize_key( $name ) ) . '="' . esc_attr( (string) $value ) . '"';
	}
	echo ' /></span>';
}

/**
 * Where Record payment opens: the session, with its Record payment side panel
 * (?cp_open_panel=payment, opened by assets/js/cp-workspace.js). There is no
 * Record payment page; old ?cp_session_payment= links redirect here
 * (mankai_portal_admin_session_payment_page_redirect(), payment-panel.php).
 *
 * @param int                   $session_id Session post ID.
 * @param array<string, string> $args       Extra query args (list context, a notice).
 * @return string
 */
function mankai_portal_session_payment_panel_url( $session_id, array $args = array() ) {
	$args = array_merge(
		$args,
		array(
			'cp_session_id' => absint( $session_id ),
			'cp_open_panel' => 'payment',
		)
	);
	return (string) mankai_admin_portal_url( 'sessions', $args );
}

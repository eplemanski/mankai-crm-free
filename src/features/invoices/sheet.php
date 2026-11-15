<?php
/**
 * The invoice sheet: one HTML rendering of an invoice, shared by the PDF
 * download, the staff invoice view and the invoice editor's live preview, so
 * all three look the same.
 *
 * Two builders produce the same model shape:
 *   - mankai_portal_invoice_sheet_model() (this file) reads a saved invoice, session
 *     or project; every figure comes from the functions the invoice document and
 *     the ledger already use.
 *   - mankai_portal_invoice_sheet_model_from_input() (sheet-input.php) reads the
 *     invoice editor's unsaved fields (the POST names
 *     mankai_portal_save_general_invoice_core() reads) and computes them with the
 *     helpers that save and the ledger run.
 * mankai_portal_invoice_sheet_html() (sheet-html.php) renders either as a complete
 * HTML document that dompdf and a browser lay out the same way, built from the
 * shared document sheet (src/shared/document-sheet.php, assets/css/document-sheet.css).
 *
 * Contract for callers: docs/implementation/invoice-redesign/SHEET.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money tolerance, the ledger's.
 *
 * @return float
 */
function mankai_portal_invoice_sheet_tolerance() {
	return defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
}

/**
 * Every key of a sheet model with its empty value, so a partial model still renders.
 *
 * @return array<string,mixed>
 */
function mankai_portal_invoice_sheet_model_defaults() {
	return array(
		'entity_id'        => 0,
		'post_type'        => '',
		'is_preview'       => false,
		'currency'         => 'USD',
		'accent'           => '',
		'issuer'           => array(
			'name'     => '',
			'email'    => '',
			'logo_url' => '',
		),
		'to'               => array(
			'name'  => '',
			'email' => '',
		),
		'inv_no'           => '',
		'inv_title'        => '',
		'type_label'       => '',
		'issue_date'       => '',
		'issued'           => '',
		'issue_year'       => '',
		'due_date'         => '',
		'due'              => '',
		'status'           => 'open',
		'status_label'     => '',
		'mode'             => 'pay_in_full',
		'mode_label'       => '',
		'terms'            => '',
		'deposit_percent'  => 0.0,
		'deposit_amount'   => 0.0,
		'plan_months'      => 0,
		'plan_fee_percent' => 0.0,
		'lines'            => array(),
		'subtotal'         => 0.0,
		'tax_label'        => '',
		'tax_rate'         => 0.0,
		'tax_amount'       => 0.0,
		'plan_fee'         => 0.0,
		'coupon_label'     => '',
		'coupon_credit'    => 0.0,
		'adjustment'       => 0.0,
		'total'            => 0.0,
		'paid'             => 0.0,
		'balance'          => 0.0,
		'payments'         => array(),
		'tips'             => array(),
		'rows'             => array(),
	);
}

/**
 * Fill a model's missing keys and derive the display-only ones.
 *
 * The document-model names (billable, remain, payment_history) are kept as
 * aliases so code written against mankai_portal_invoice_document_get_model() reads
 * a sheet model unchanged.
 *
 * @param array<string,mixed> $model Partial model.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_sheet_finish( array $model ) {
	$m = array_merge( mankai_portal_invoice_sheet_model_defaults(), $model );

	$status = sanitize_key( (string) $m['status'] );
	if ( 'cancelled' === $status ) {
		$status = 'canceled';
	}
	if ( ! in_array( $status, array( 'draft', 'open', 'partial', 'paid', 'overdue', 'canceled' ), true ) ) {
		$status = 'open';
	}
	$m['status']       = $status;
	$m['status_label'] = mankai_portal_invoice_sheet_status_label( $status );

	if ( ! preg_match( '/^#(?:[0-9a-fA-F]{3}){1,2}$/', (string) $m['accent'] ) ) {
		$m['accent'] = (string) mankai_portal_invoice_pdf_accent();
	}
	if ( '' === (string) $m['issue_year'] && mankai_portal_invoice_sheet_is_ymd( $m['issue_date'] ) ) {
		$m['issue_year'] = substr( (string) $m['issue_date'], 0, 4 );
	}
	$m['issuer']          = is_array( $m['issuer'] ) ? $m['issuer'] : array();
	$m['to']              = is_array( $m['to'] ) ? $m['to'] : array();
	$m['lines']           = is_array( $m['lines'] ) ? array_values( $m['lines'] ) : array();
	$m['payments']        = is_array( $m['payments'] ) ? array_values( $m['payments'] ) : array();
	$m['tips']            = is_array( $m['tips'] ) ? array_values( $m['tips'] ) : array();
	$m['billable']        = (float) $m['total'];
	$m['remain']          = (float) $m['balance'];
	$m['payment_history'] = $m['payments'];

	return $m;
}

/**
 * The status chip's words.
 *
 * @param string $status draft|open|partial|paid|overdue|canceled.
 * @return string
 */
function mankai_portal_invoice_sheet_status_label( $status ) {
	$labels = array(
		'draft'    => __( 'Draft', 'mankai-crm' ),
		'paid'     => __( 'Paid', 'mankai-crm' ),
		'overdue'  => __( 'Overdue', 'mankai-crm' ),
		'canceled' => __( 'Canceled', 'mankai-crm' ),
	);
	return isset( $labels[ $status ] ) ? $labels[ $status ] : __( 'Balance due', 'mankai-crm' );
}

/**
 * Whether a value is a real calendar date written Y-m-d.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function mankai_portal_invoice_sheet_is_ymd( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	$dt    = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
	return $dt && $dt->format( 'Y-m-d' ) === $value;
}

/**
 * A Y-m-d date moved forward by whole days (calendar arithmetic, no time zone).
 *
 * @param string $ymd  Start date.
 * @param int    $days Days to add.
 * @return string Y-m-d, or '' when $ymd is not a date.
 */
function mankai_portal_invoice_sheet_add_days( $ymd, $days ) {
	if ( ! mankai_portal_invoice_sheet_is_ymd( $ymd ) ) {
		return '';
	}
	$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $ymd, new DateTimeZone( 'UTC' ) );
	return $dt->modify( '+' . absint( $days ) . ' days' )->format( 'Y-m-d' );
}

/**
 * A Y-m-d date in the site's date format.
 *
 * @param string $ymd Date.
 * @return string '' when $ymd is not a date.
 */
function mankai_portal_invoice_sheet_date_label( $ymd ) {
	if ( ! mankai_portal_invoice_sheet_is_ymd( $ymd ) ) {
		return '';
	}
	$format = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'F j, Y' ) : '';
	$format = '' !== $format ? $format : 'F j, Y';
	if ( function_exists( 'wp_date' ) && function_exists( 'wp_timezone' ) ) {
		// Noon in the site's zone is that calendar day whatever the offset.
		$dt = new DateTimeImmutable( $ymd . ' 12:00:00', wp_timezone() );
		return (string) wp_date( $format, $dt->getTimestamp() );
	}
	return gmdate( $format, (int) strtotime( $ymd . ' 12:00:00 UTC' ) );
}

/**
 * Days from issue to due for an invoice without its own due date (CRM Settings > Invoicing).
 *
 * @return int
 */
function mankai_portal_invoice_sheet_due_days() {
	return (int) mankai_portal_invoice_default_due_days();
}

/**
 * A percent without trailing zeros (25%, 8.25%).
 *
 * @param float $pct Percent.
 * @return string
 */
function mankai_portal_invoice_sheet_format_percent( $pct ) {
	return mankai_portal_doc_sheet_format_percent( $pct );
}

/**
 * Money as plain text; a negative amount gets a leading minus sign.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_portal_invoice_sheet_money( $amount, $currency ) {
	return mankai_portal_doc_sheet_money( $amount, $currency );
}

/**
 * One row of the items table.
 *
 * @param string $label      Description.
 * @param string $note       Smaller text under the description.
 * @param float  $qty        Quantity.
 * @param float  $unit_price Rate.
 * @param float  $amount     Pre-tax amount.
 * @param float  $tax_amount Tax on this line.
 * @return array{label:string,note:string,qty:float,unit_price:float,amount:float,tax_amount:float}
 */
function mankai_portal_invoice_sheet_line( $label, $note, $qty, $unit_price, $amount, $tax_amount ) {
	return array(
		'label'      => '' !== (string) $label ? (string) $label : __( 'Line item', 'mankai-crm' ),
		'note'       => (string) $note,
		'qty'        => (float) $qty,
		'unit_price' => mankai_portal_round_money( $unit_price ),
		'amount'     => mankai_portal_round_money( $amount ),
		'tax_amount' => mankai_portal_round_money( $tax_amount ),
	);
}

/**
 * Sum of the lines' pre-tax amounts.
 *
 * @param array<int,array<string,mixed>> $lines Sheet lines.
 * @return float
 */
function mankai_portal_invoice_sheet_lines_subtotal( array $lines ) {
	return mankai_portal_round_money( array_sum( array_map( 'floatval', array_column( $lines, 'amount' ) ) ) );
}

/**
 * What the lines, tax, fee and coupon leave unexplained in the ledger's total.
 *
 * Normally 0. Not 0 when the ledger bills a locked snapshot the current lines
 * no longer add up to; the sheet shows it so its rows still sum to the total.
 *
 * @param float $total    Ledger total.
 * @param float $subtotal Lines' pre-tax sum.
 * @param float $tax      Tax.
 * @param float $fee      Payment plan fee.
 * @param float $coupon   Coupon credit.
 * @return float
 */
function mankai_portal_invoice_sheet_adjustment( $total, $subtotal, $tax, $fee, $coupon ) {
	$diff = mankai_portal_round_money( (float) $total - ( (float) $subtotal + (float) $tax + (float) $fee - (float) $coupon ) );
	return abs( $diff ) > mankai_portal_invoice_sheet_tolerance() ? $diff : 0.0;
}

/**
 * The sales tax name from CRM Settings.
 *
 * @return string
 */
function mankai_portal_invoice_sheet_tax_label() {
	return (string) mankai_portal_get_sales_tax_label();
}

/**
 * The one-sentence payment terms.
 *
 * @param array<string,mixed> $m Model with mode, mode_label, deposit_*, plan_*, due, due_date, currency.
 * @return string
 */
function mankai_portal_invoice_sheet_terms_summary( array $m ) {
	if ( 'deposit_and_plan' === ( $m['mode'] ?? '' ) ) {
		$pct    = mankai_portal_invoice_sheet_format_percent( $m['deposit_percent'] ?? 0 );
		$amount = mankai_portal_invoice_sheet_money( (float) ( $m['deposit_amount'] ?? 0 ), (string) ( $m['currency'] ?? '' ) );
		$months = (int) ( $m['plan_months'] ?? 0 );
		$text   = $months > 0
			/* translators: 1: deposit percent, e.g. 25%, 2: deposit amount, 3: number of monthly payments */
			? sprintf( _n( '%1$s deposit (%2$s), then the balance in %3$d monthly payment.', '%1$s deposit (%2$s), then the balance in %3$d monthly payments.', $months, 'mankai-crm' ), $pct, $amount, $months )
			/* translators: 1: deposit percent, e.g. 25%, 2: deposit amount */
			: sprintf( __( '%1$s deposit (%2$s), then the balance.', 'mankai-crm' ), $pct, $amount );
		if ( (float) ( $m['plan_fee'] ?? 0 ) > mankai_portal_invoice_sheet_tolerance() && (float) ( $m['plan_fee_percent'] ?? 0 ) > 0 ) {
			/* translators: %s: payment plan fee percent, e.g. 3% */
			$text .= ' ' . sprintf( __( 'Includes a %s payment plan fee.', 'mankai-crm' ), mankai_portal_invoice_sheet_format_percent( $m['plan_fee_percent'] ) );
		}
		return $text;
	}

	$label = (string) ( $m['mode_label'] ?? '' );
	$label = '' !== $label && '-' !== $label ? $label : __( 'Pay in full', 'mankai-crm' );
	if ( mankai_portal_invoice_sheet_is_ymd( $m['due_date'] ?? '' ) && '' !== (string) ( $m['due'] ?? '' ) ) {
		/* translators: 1: payment terms, e.g. Pay in full, 2: due date */
		return sprintf( __( '%1$s by %2$s.', 'mankai-crm' ), $label, (string) $m['due'] );
	}
	return $label;
}

/*
 * ---------------------------------------------------------------------------
 * Saved invoices, sessions and projects.
 * ---------------------------------------------------------------------------
 */

/**
 * The sheet model for a saved invoice, session or project.
 *
 * The invoice document model (mankai_portal_invoice_document_get_model()) plus the
 * sheet's keys. No figure is computed here: lines and tax come from
 * mankai_portal_get_invoice_breakdown_parts(), total/paid/balance from the ledger.
 *
 * @param int $invoice_id Invoice, session or project post ID.
 * @param int $viewer_id  0 = staff (every payment); else that client's payments only.
 * @return array<string,mixed> Empty when the post does not exist.
 */
function mankai_portal_invoice_sheet_model( int $invoice_id, int $viewer_id = 0 ): array {
	$doc = mankai_portal_invoice_document_get_model( $invoice_id, $viewer_id );
	if ( ! is_array( $doc ) ) {
		return array();
	}

	$id    = (int) $doc['entity_id'];
	$parts = mankai_portal_get_invoice_breakdown_parts( $id );
	$parts = is_array( $parts ) ? $parts : array();
	$lines = mankai_portal_invoice_sheet_lines_from_parts( $id, $parts, (float) $doc['billable'] );
	$money = mankai_portal_invoice_sheet_saved_totals( $id, $parts, $lines, $doc );

	$model = array_merge(
		$doc,
		$money,
		mankai_portal_invoice_sheet_saved_dates( $id, (string) $doc['due'] ),
		mankai_portal_invoice_sheet_saved_terms( $id ),
		array(
			'is_preview' => false,
			'status'     => mankai_portal_invoice_sheet_entity_status( $id, $money['paid'], $money['balance'] ),
			'lines'      => $lines,
			'payments'   => is_array( $doc['payment_history'] ?? null ) ? $doc['payment_history'] : array(),
			'tips'       => mankai_portal_invoice_sheet_tips( $id, $viewer_id ),
		)
	);

	$model['terms'] = mankai_portal_invoice_sheet_terms_summary( $model );
	return mankai_portal_invoice_sheet_finish( $model );
}

/**
 * The tips the client added on this invoice, for the sheet's "Tip, thank you"
 * table (features/payment-records/tips.php). They sit outside the totals: a
 * tip never changes the balance. Net of refunds; a fully refunded tip is gone.
 *
 * @param int $entity_id Invoice, session or project post ID.
 * @param int $viewer_id 0 = staff (every tip); else that client's tips only.
 * @return array<int,array{date_display:string,amount:float,currency:string}>
 */
function mankai_portal_invoice_sheet_tips( $entity_id, $viewer_id = 0 ) {
	if ( ! function_exists( 'mankai_portal_entity_tip_payment_ids' ) ) {
		return array();
	}
	$rows = array();
	foreach ( mankai_portal_entity_tip_payment_ids( $entity_id ) as $tip_id ) {
		$amount = (float) mankai_portal_payment_get_net_applied_amount( $tip_id );
		$payer  = (int) get_post_meta( $tip_id, 'mankai_client_user_id', true );
		if ( $amount <= mankai_portal_invoice_sheet_tolerance() || ( $viewer_id > 0 && $payer && $payer !== (int) $viewer_id ) ) {
			continue;
		}
		$paid_at = sanitize_text_field( (string) get_post_meta( $tip_id, 'mankai_paid_at', true ) );
		$rows[]  = array(
			'date_display' => '' !== $paid_at ? (string) mysql2date( get_option( 'date_format' ), $paid_at ) : '',
			'amount'       => $amount,
			'currency'     => strtoupper( sanitize_text_field( (string) get_post_meta( $tip_id, 'mankai_currency', true ) ) ),
		);
	}
	return $rows;
}

/**
 * The note under a session's package line when a coupon came off its price (a
 * session or "both" coupon): the coupon, what it took off, and the price before
 * it. The line itself bills the price after the coupon, as it always did.
 *
 * @param int $entity_id Post ID.
 * @return string '' when no coupon came off the price.
 */
function mankai_portal_invoice_sheet_price_coupon_note( $entity_id ) {
	$off = (float) mankai_portal_session_coupon_price_discount( $entity_id );
	if ( $off <= mankai_portal_invoice_sheet_tolerance() ) {
		return '';
	}
	$currency = (string) mankai_portal_get_currency( $entity_id );
	/* translators: 1: coupon name and what it applies to, e.g. "Coupon FALL · 10% off the session", 2: amount taken off */
	return sprintf( __( '%1$s (%2$s off)', 'mankai-crm' ), mankai_portal_session_coupon_credit_label( $entity_id ), mankai_portal_invoice_sheet_money( $off, $currency ) );
}

/**
 * Items-table lines from the breakdown parts: the package base (sessions and
 * projects), then each line item with its quantity, rate and note.
 *
 * @param int                 $entity_id Post ID.
 * @param array<string,mixed> $parts     mankai_portal_get_invoice_breakdown_parts() result.
 * @param float               $total     Ledger total, for a post with no lines at all.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_invoice_sheet_lines_from_parts( $entity_id, array $parts, $total ) {
	$tol   = mankai_portal_invoice_sheet_tolerance();
	$lines = array();

	$base = (float) ( $parts['base_amount'] ?? 0 );
	$note = mankai_portal_invoice_sheet_price_coupon_note( $entity_id );
	if ( $base > $tol || '' !== $note ) {
		$lines[] = mankai_portal_invoice_sheet_line( mankai_portal_invoice_document_base_row_label( $entity_id ), $note, 1, $base, $base, 0.0 );
	}

	foreach ( (array) ( $parts['line_items'] ?? array() ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$amount = (float) ( $row['amount'] ?? 0 );
		$label  = (string) ( $row['label'] ?? '' );
		if ( '' === $label && abs( $amount ) <= $tol ) {
			continue;
		}
		$lines[] = mankai_portal_invoice_sheet_line(
			$label,
			(string) ( $row['note'] ?? '' ),
			(float) ( $row['qty'] ?? 1 ),
			(float) ( $row['unit_price'] ?? $amount ),
			$amount,
			(float) ( $row['tax_amount'] ?? 0 )
		);
	}

	if ( empty( $lines ) && (float) $total > $tol ) {
		$lines[] = mankai_portal_invoice_sheet_line( __( 'Invoice total', 'mankai-crm' ), '', 1, $total, $total, 0.0 );
	}
	return $lines;
}

/**
 * Totals for a saved post, all from the breakdown parts and the ledger.
 *
 * @param int                            $entity_id Post ID.
 * @param array<string,mixed>            $parts     Breakdown parts.
 * @param array<int,array<string,mixed>> $lines     Sheet lines.
 * @param array<string,mixed>            $doc       Document model (billable, paid, remain).
 * @return array<string,mixed>
 */
function mankai_portal_invoice_sheet_saved_totals( $entity_id, array $parts, array $lines, array $doc ) {
	$tol      = mankai_portal_invoice_sheet_tolerance();
	$subtotal = mankai_portal_invoice_sheet_lines_subtotal( $lines );
	$tax      = mankai_portal_round_money( (float) ( $parts['extras_tax_total'] ?? 0 ) );
	$fee      = mankai_portal_round_money( (float) ( $parts['finance_charge'] ?? 0 ) );
	$coupon   = mankai_portal_round_money( (float) ( $parts['coupon_credit'] ?? 0 ) );
	$total    = mankai_portal_round_money( (float) ( $doc['billable'] ?? 0 ) );
	$rate     = $tax > $tol ? (float) mankai_portal_get_effective_tax_rate( $entity_id ) : 0.0;

	return array(
		'subtotal'      => $subtotal,
		'tax_label'     => isset( $parts['sales_tax_label'] ) ? (string) $parts['sales_tax_label'] : mankai_portal_invoice_sheet_tax_label(),
		'tax_rate'      => $rate,
		'tax_amount'    => $tax,
		'plan_fee'      => $fee,
		'coupon_label'  => $coupon > $tol ? (string) ( $parts['coupon_label'] ?? '' ) : '',
		'coupon_credit' => $coupon,
		'adjustment'    => mankai_portal_invoice_sheet_adjustment( $total, $subtotal, $tax, $fee, $coupon ),
		'total'         => $total,
		'paid'          => mankai_portal_round_money( (float) ( $doc['paid'] ?? 0 ) ),
		'balance'       => mankai_portal_round_money( (float) ( $doc['remain'] ?? 0 ) ),
	);
}

/**
 * Issue and due dates for a saved post.
 *
 * A standalone invoice shows its own due date (mankai_portal_invoice_due_date()),
 * which stays on the document once it is paid; sessions and projects show the
 * ledger's next due date.
 *
 * @param int    $entity_id Post ID.
 * @param string $due_label The document's due label, used when there is no date (e.g. "Due now").
 * @return array<string,string>
 */
function mankai_portal_invoice_sheet_saved_dates( $entity_id, $due_label ) {
	$issue = function_exists( 'get_the_date' ) ? (string) get_the_date( 'Y-m-d', $entity_id ) : '';
	$issue = mankai_portal_invoice_sheet_is_ymd( $issue ) ? $issue : '';

	$due_ymd = mankai_portal_invoice_due_date( (int) $entity_id );
	$next    = ! mankai_portal_invoice_sheet_is_ymd( $due_ymd ) ? mankai_portal_calc_next_due_date( $entity_id ) : array();
	if ( isset( $next['date'] ) && $next['date'] instanceof DateTimeInterface ) {
		$due_ymd = $next['date']->format( 'Y-m-d' );
	}
	$due_ymd = mankai_portal_invoice_sheet_is_ymd( $due_ymd ) ? $due_ymd : '';

	return array(
		'issue_date' => $issue,
		'issued'     => mankai_portal_invoice_sheet_date_label( $issue ),
		'issue_year' => '' !== $issue ? substr( $issue, 0, 4 ) : '',
		'due_date'   => $due_ymd,
		'due'        => '' !== $due_ymd ? mankai_portal_invoice_sheet_date_label( $due_ymd ) : (string) $due_label,
	);
}

/**
 * Payment terms for a saved post, from the ledger's readers.
 *
 * @param int $entity_id Post ID.
 * @return array<string,mixed>
 */
function mankai_portal_invoice_sheet_saved_terms( $entity_id ) {
	$mode = (string) mankai_portal_get_payment_mode( $entity_id );
	$plan = 'deposit_and_plan' === $mode;

	return array(
		'mode'             => $plan ? 'deposit_and_plan' : 'pay_in_full',
		'deposit_percent'  => $plan ? (float) mankai_portal_get_deposit_percent( $entity_id ) : 0.0,
		'deposit_amount'   => $plan ? (float) mankai_portal_calc_deposit_required( $entity_id ) : 0.0,
		'plan_months'      => $plan ? (int) mankai_portal_get_plan_months( $entity_id ) : 0,
		'plan_fee_percent' => $plan ? (float) mankai_portal_get_finance_charge_percent( $entity_id ) : 0.0,
	);
}

/**
 * Status of a saved post: a standalone invoice's own billing status, else
 * derived from its balance the same way.
 *
 * @param int   $entity_id Post ID.
 * @param float $paid      Paid to date.
 * @param float $balance   Remaining.
 * @return string draft|open|partial|paid|overdue|canceled
 */
function mankai_portal_invoice_sheet_entity_status( $entity_id, $paid, $balance ) {
	$tol    = mankai_portal_invoice_sheet_tolerance();
	$stored = sanitize_key( (string) mankai_portal_get_project_status( $entity_id ) );
	if ( in_array( $stored, array( 'canceled', 'cancelled' ), true ) ) {
		return 'canceled';
	}
	// A standalone invoice's status already is mankai_portal_compute_invoice_billing_status().
	$is_invoice = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $entity_id );
	if ( $is_invoice && in_array( $stored, array( 'draft', 'open', 'partial', 'paid', 'overdue' ), true ) ) {
		return $stored;
	}
	if ( (float) $balance <= $tol ) {
		return 'paid';
	}
	if ( mankai_portal_is_overdue( $entity_id ) ) {
		return 'overdue';
	}
	return (float) $paid > $tol ? 'partial' : 'open';
}

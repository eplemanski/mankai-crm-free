<?php
/**
 * The invoice sheet rendered as one complete HTML document, for the PDF
 * (dompdf), the staff invoice view and the editor preview (an 816px iframe).
 *
 * Built from the shared document sheet (src/shared/document-sheet.php,
 * assets/css/document-sheet.css), which the quote sheet uses too. What only an
 * invoice has lives here: what it asks for, the totals down to the balance
 * due, and the payments received.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheet as a complete HTML document.
 *
 * The markup is the same in every context. On 'screen' the card is a rounded,
 * bordered sheet with the page margin as its padding; in the PDF the page is
 * the card (dompdf takes the margin from @page). Show it in an iframe 816px wide.
 *
 * @param array<string,mixed> $model   mankai_portal_invoice_sheet_model() or mankai_portal_invoice_sheet_model_from_input().
 * @param string              $context 'pdf' (default), 'screen', or 'embed' (screen, without the card's own outline).
 * @return string
 */
function mankai_portal_invoice_sheet_html( array $model, string $context = 'pdf' ): string {
	$m       = mankai_portal_invoice_sheet_finish( $model );
	$title   = '' !== (string) $m['inv_no'] ? sprintf( /* translators: %s: invoice number, e.g. 512 */ __( 'Invoice #%s', 'mankai-crm' ), (string) $m['inv_no'] ) : __( 'Invoice', 'mankai-crm' );
	$parties = array(
		array( __( 'Bill from:', 'mankai-crm' ), $m['issuer'] ),
		array( __( 'Bill to:', 'mankai-crm' ), $m['to'] ),
	);

	$card = mankai_portal_doc_sheet_head_html( $m['issuer'], mankai_portal_invoice_sheet_chip_html( $m ) )
		. mankai_portal_invoice_sheet_intro_html( $m )
		. mankai_portal_doc_sheet_parties_html( $parties )
		. mankai_portal_invoice_sheet_items_html( $m )
		. mankai_portal_doc_sheet_summary_html( __( 'Payment terms:', 'mankai-crm' ), (string) $m['terms'], mankai_portal_invoice_sheet_totals_html( $m ) )
		. mankai_portal_invoice_sheet_payments_html( $m )
		. mankai_portal_invoice_sheet_tips_html( $m );

	return mankai_portal_doc_sheet_document( $title, $context, mankai_portal_doc_sheet_footer_html( mankai_portal_doc_sheet_legal_name( $m['issuer'] ), (string) $m['issue_year'] ), $card );
}

/**
 * The status pill: an open or part-paid invoice wears the accent, the rest a
 * solid fill of their own.
 *
 * @param array<string,mixed> $m Finished model.
 * @return string
 */
function mankai_portal_invoice_sheet_chip_html( array $m ) {
	$accent = in_array( $m['status'], array( 'open', 'partial' ), true );
	return mankai_portal_doc_sheet_chip_html( (string) $m['status_label'], $accent ? '' : (string) $m['status'], (string) $m['accent'] );
}

/**
 * "Invoice from {studio}" with the number and title under it; on the right
 * the issue and due dates and what the invoice asks for.
 *
 * @param array<string,mixed> $m Finished model.
 * @return string
 */
function mankai_portal_invoice_sheet_intro_html( array $m ) {
	$name = (string) ( $m['issuer']['name'] ?? '' );
	/* translators: %s: the studio's name */
	$from = '' !== $name ? sprintf( __( 'Invoice from %s', 'mankai-crm' ), $name ) : __( 'Invoice', 'mankai-crm' );
	/* translators: %s: invoice number, e.g. 512 */
	$ref = implode( ' · ', array_filter( array( '' !== (string) $m['inv_no'] ? sprintf( __( 'Invoice #%s', 'mankai-crm' ), (string) $m['inv_no'] ) : '', (string) $m['inv_title'] ), 'strlen' ) );

	$facts = array(
		array( __( 'Issued:', 'mankai-crm' ), (string) $m['issued'] ),
		array( __( 'Due:', 'mankai-crm' ), (string) $m['due'] ),
	);
	$ask   = mankai_portal_invoice_sheet_amount_fact( $m );
	if ( ! empty( $ask ) ) {
		$facts[] = array( $ask[0], $ask[1], true );
	}
	return mankai_portal_doc_sheet_intro_html( $from, $ref, $facts );
}

/**
 * What the invoice asks for, as a label and a formatted amount: what was paid
 * once it is paid; on a deposit + plan invoice the unpaid part of the deposit,
 * which is due on the invoice's due date; otherwise the balance. A canceled
 * invoice asks for nothing.
 *
 * @param array<string,mixed> $m Finished model.
 * @return array{0:string,1:string}|array{} Empty for a canceled invoice.
 */
function mankai_portal_invoice_sheet_amount_fact( array $m ) {
	$cur = (string) $m['currency'];
	if ( 'canceled' === $m['status'] ) {
		return array();
	}
	if ( 'paid' === $m['status'] ) {
		return array( __( 'Paid:', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['paid'], $cur ) );
	}
	$deposit = 'deposit_and_plan' === $m['mode'] ? mankai_portal_round_money( min( (float) $m['deposit_amount'] - (float) $m['paid'], (float) $m['balance'] ) ) : 0.0;
	if ( $deposit > mankai_portal_invoice_sheet_tolerance() ) {
		return array( __( 'Deposit due:', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $deposit, $cur ) );
	}
	return array( __( 'Amount due:', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['balance'], $cur ) );
}

/**
 * The items table: description (note under it), qty, rate, amount.
 *
 * @param array<string,mixed> $m Finished model.
 * @return string
 */
function mankai_portal_invoice_sheet_items_html( array $m ) {
	$rows = '';
	foreach ( $m['lines'] as $line ) {
		$rows .= mankai_portal_doc_sheet_item_row( $line, (string) $m['currency'] );
	}
	return mankai_portal_doc_sheet_items_html( $rows, __( 'No line items yet.', 'mankai-crm' ) );
}

/**
 * Subtotal, coupon, tax, plan fee; Total below a hairline; then paid and the
 * balance due, which carries the accent.
 *
 * @param array<string,mixed> $m Finished model.
 * @return string
 */
function mankai_portal_invoice_sheet_totals_html( array $m ) {
	$tol = mankai_portal_invoice_sheet_tolerance();
	$cur = (string) $m['currency'];

	$tax_label = '' !== (string) $m['tax_label'] ? (string) $m['tax_label'] : __( 'Sales tax', 'mankai-crm' );
	if ( (float) $m['tax_rate'] > 0 ) {
		/* translators: 1: tax name, e.g. Sales tax, 2: rate, e.g. 8.25% */
		$tax_label = sprintf( __( '%1$s (%2$s)', 'mankai-crm' ), $tax_label, mankai_portal_invoice_sheet_format_percent( $m['tax_rate'] ) );
	}

	$rows = mankai_portal_doc_sheet_total_row( __( 'Subtotal', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['subtotal'], $cur ) );
	if ( (float) $m['coupon_credit'] > $tol ) {
		$coupon = '' !== (string) $m['coupon_label'] ? (string) $m['coupon_label'] : __( 'Coupon credit', 'mankai-crm' );
		$rows  .= mankai_portal_doc_sheet_total_row( $coupon, mankai_portal_invoice_sheet_money( -1 * (float) $m['coupon_credit'], $cur ) );
	}
	$rows .= mankai_portal_doc_sheet_total_row( $tax_label, mankai_portal_invoice_sheet_money( $m['tax_amount'], $cur ) );
	if ( (float) $m['plan_fee'] > $tol ) {
		$rows .= mankai_portal_doc_sheet_total_row( __( 'Payment plan fee', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['plan_fee'], $cur ) );
	}
	if ( abs( (float) $m['adjustment'] ) > $tol ) {
		$rows .= mankai_portal_doc_sheet_total_row( __( 'Adjustment', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['adjustment'], $cur ) );
	}
	$rows .= mankai_portal_doc_sheet_total_row( __( 'Total', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['total'], $cur ), 'cp-doc-sheet__t-total' );
	if ( abs( (float) $m['paid'] ) > $tol ) {
		$rows .= mankai_portal_doc_sheet_total_row( __( 'Paid', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['paid'], $cur ) );
	}
	$rows .= mankai_portal_doc_sheet_due_row( __( 'Balance due', 'mankai-crm' ), mankai_portal_invoice_sheet_money( $m['balance'], $cur ), (string) $m['accent'] );

	return mankai_portal_doc_sheet_totals_html( $rows );
}

/**
 * "Payments received", when there are any, laid out like the items table.
 * Each amount is in that payment's own currency.
 *
 * @param array<string,mixed> $m Finished model.
 * @return string
 */
function mankai_portal_invoice_sheet_payments_html( array $m ) {
	if ( empty( $m['payments'] ) ) {
		return '';
	}
	$inv_cur = strtoupper( (string) $m['currency'] );
	$rows    = '';
	foreach ( $m['payments'] as $p ) {
		$cur  = '' !== (string) ( $p['currency'] ?? '' ) ? strtoupper( (string) $p['currency'] ) : $inv_cur;
		$meta = (string) ( $p['meta_line'] ?? '' );
		$sub  = '' !== $meta ? '<div class="cp-doc-sheet__note">' . esc_html( $meta ) . '</div>' : '';
		if ( '' !== $inv_cur && $cur !== $inv_cur ) {
			/* translators: 1: currency code the payment was taken in, 2: this invoice's currency code */
			$sub .= '<div class="cp-doc-sheet__note">' . esc_html( sprintf( __( 'Paid in %1$s. This invoice is in %2$s.', 'mankai-crm' ), $cur, $inv_cur ) ) . '</div>';
		}
		$rows .= '<tr class="cp-doc-sheet__row"><td class="cp-doc-sheet__cell cp-doc-sheet__cell--desc">' . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__item', (string) ( $p['date_display'] ?? '' ) ) . $sub . '</td>'
			. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__cell cp-doc-sheet__cell--amount', mankai_portal_invoice_sheet_money( (float) ( $p['amount'] ?? 0 ), $cur ) ) . '</tr>';
	}

	return '<table class="cp-doc-sheet__grid cp-doc-sheet__table cp-doc-sheet__payments"><thead><tr>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--desc">' . esc_html__( 'Payments received', 'mankai-crm' ) . '</th>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--amount">' . esc_html__( 'Amount', 'mankai-crm' ) . '</th>'
		. '</tr></thead><tbody>' . $rows . '</tbody></table>';
}

/**
 * "Tip, thank you": each tip the client added, below the payments and outside
 * the totals (a tip never changes the balance), laid out like the payments.
 *
 * @param array<string,mixed> $m Finished model.
 * @return string
 */
function mankai_portal_invoice_sheet_tips_html( array $m ) {
	if ( empty( $m['tips'] ) ) {
		return '';
	}
	$inv_cur = strtoupper( (string) $m['currency'] );
	$rows    = '';
	foreach ( $m['tips'] as $t ) {
		$cur   = '' !== (string) ( $t['currency'] ?? '' ) ? strtoupper( (string) $t['currency'] ) : $inv_cur;
		$rows .= '<tr class="cp-doc-sheet__row"><td class="cp-doc-sheet__cell cp-doc-sheet__cell--desc">' . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__item', (string) ( $t['date_display'] ?? '' ) ) . '</td>'
			. mankai_portal_doc_sheet_text( 'td', 'cp-doc-sheet__cell cp-doc-sheet__cell--amount', mankai_portal_invoice_sheet_money( (float) ( $t['amount'] ?? 0 ), $cur ) ) . '</tr>';
	}

	return '<table class="cp-doc-sheet__grid cp-doc-sheet__table cp-doc-sheet__payments cp-doc-sheet__tips"><thead><tr>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--desc">' . esc_html__( 'Tip, thank you', 'mankai-crm' ) . '</th>'
		. '<th class="cp-doc-sheet__th cp-doc-sheet__th--amount">' . esc_html__( 'Amount', 'mankai-crm' ) . '</th>'
		. '</tr></thead><tbody>' . $rows . '</tbody></table>';
}

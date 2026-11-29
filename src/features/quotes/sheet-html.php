<?php
/**
 * The quote sheet rendered as one complete HTML document, for the PDF
 * (dompdf), the staff quote view, the client page and the editor preview (an
 * 816px iframe).
 *
 * Built from the shared document sheet (src/shared/document-sheet.php,
 * assets/css/document-sheet.css), as the invoice is. What only a quote has
 * lives here and in assets/css/quote-sheet.css: the session it books, the
 * add-ons the client can choose, the discount, and the deposit that books it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheet as a complete HTML document.
 *
 * @param array<string,mixed> $m       mankai_quote_sheet_model() or mankai_quote_sheet_model_from_input().
 * @param string              $context 'pdf' (default), 'screen', or 'embed' (screen, without the card's own outline).
 * @return string
 */
function mankai_quote_sheet_html( array $m, $context = 'pdf' ) {
	$m       = mankai_quote_sheet_defaults( $m );
	$title   = trim( _x( 'Quote', 'price quote document', 'mankai-crm' ) . ' ' . (string) $m['number'] );
	$parties = array(
		array( __( 'From:', 'mankai-crm' ), $m['issuer'] ),
		array( __( 'Prepared for:', 'mankai-crm' ), $m['to'] ),
	);

	$card = mankai_portal_doc_sheet_head_html( $m['issuer'], mankai_quote_sheet_chip_html( $m ) )
		. mankai_quote_sheet_intro_html( $m )
		. mankai_portal_doc_sheet_parties_html( $parties )
		. mankai_quote_sheet_session_html( $m )
		. mankai_quote_sheet_items_html( $m )
		. mankai_quote_sheet_options_html( $m )
		. mankai_portal_doc_sheet_summary_html( __( 'Notes:', 'mankai-crm' ), (string) $m['notes'], mankai_quote_sheet_totals_html( $m ) );

	$footer = mankai_portal_doc_sheet_footer_html( mankai_portal_doc_sheet_legal_name( (array) $m['issuer'] ), (string) $m['issue_year'], __( 'Thank you for considering us', 'mankai-crm' ) );
	return mankai_portal_doc_sheet_document( $title, $context, $footer, $card, 'assets/css/quote-sheet.css' );
}

/**
 * Every key the sheet reads, so a partial model still renders.
 *
 * @param array<string,mixed> $m Model.
 * @return array<string,mixed>
 */
function mankai_quote_sheet_defaults( array $m ) {
	$m = array_merge(
		array(
			'currency'       => 'USD',
			'accent'         => '#0f172a',
			'issuer'         => array(),
			'to'             => array(),
			'number'         => '',
			'title'          => '',
			'status'         => 'draft',
			'status_label'   => '',
			'session'        => '',
			'notes'          => '',
			'balance_note'   => '',
			'issued'         => '',
			'issue_year'     => '',
			'valid'          => '',
			'valid_label'    => __( 'Valid until:', 'mankai-crm' ),
			'lines'          => array(),
			'options'        => array(),
			// The client's quote page says it its own way: the add-ons are ticked right beside the sheet.
			'options_note'   => __( 'Not in the total. Choose add-ons on your quote page before you accept it.', 'mankai-crm' ),
			'subtotal'       => 0.0,
			'discount'       => 0.0,
			'discount_label' => '',
			'tax_rate'       => 0.0,
			'tax_label'      => '',
			'tax'            => 0.0,
			'total'          => 0.0,
			'deposit'        => 0.0,
			'deposit_total'  => 0.0,
			'balance'        => 0.0,
		),
		$m
	);
	if ( ! preg_match( '/^#(?:[0-9a-fA-F]{3}){1,2}$/', (string) $m['accent'] ) ) {
		$m['accent'] = '#0f172a';
	}
	return $m;
}

/**
 * The status pill: a quote out with the client wears the accent.
 *
 * @param array<string,mixed> $m Model.
 * @return string
 */
function mankai_quote_sheet_chip_html( array $m ) {
	$accent = in_array( $m['status'], array( 'sent', 'viewed' ), true );
	$label  = $accent ? __( 'Awaiting your answer', 'mankai-crm' ) : (string) $m['status_label'];
	return mankai_portal_doc_sheet_chip_html( $label, $accent ? '' : str_replace( '_', '-', (string) $m['status'] ), (string) $m['accent'] );
}

/**
 * "Quote from {studio}" with the number and title under it; on the right the
 * date, how long it is open, and the total.
 *
 * @param array<string,mixed> $m Model.
 * @return string
 */
function mankai_quote_sheet_intro_html( array $m ) {
	$name = (string) ( $m['issuer']['name'] ?? '' );
	/* translators: %s: the studio's name */
	$from = '' !== $name ? sprintf( __( 'Quote from %s', 'mankai-crm' ), $name ) : _x( 'Quote', 'price quote document', 'mankai-crm' );
	/* translators: %s: quote number, e.g. #512 */
	$ref = implode( ' · ', array_filter( array( '' !== (string) $m['number'] ? sprintf( __( 'Quote %s', 'mankai-crm' ), (string) $m['number'] ) : '', (string) $m['title'] ), 'strlen' ) );

	return mankai_portal_doc_sheet_intro_html(
		$from,
		$ref,
		array(
			array( __( 'Date:', 'mankai-crm' ), (string) $m['issued'] ),
			array( (string) $m['valid_label'], (string) $m['valid'] ),
			array( __( 'Total:', 'mankai-crm' ), mankai_portal_doc_sheet_money( $m['total'], (string) $m['currency'] ), true ),
		)
	);
}

/**
 * The session the quote books, when it names one.
 *
 * @param array<string,mixed> $m Model.
 * @return string
 */
function mankai_quote_sheet_session_html( array $m ) {
	if ( '' === (string) $m['session'] ) {
		return '';
	}
	return '<div class="cp-doc-sheet__session">' . mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__label', __( 'Session:', 'mankai-crm' ) )
		. mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__session-text', (string) $m['session'] ) . '</div>';
}

/**
 * What the quote includes: every required line and each add-on the client chose.
 *
 * @param array<string,mixed> $m Model.
 * @return string
 */
function mankai_quote_sheet_items_html( array $m ) {
	$rows = '';
	foreach ( $m['lines'] as $line ) {
		$rows .= mankai_portal_doc_sheet_item_row( $line, (string) $m['currency'], ! empty( $line['optional'] ) ? __( 'Add-on', 'mankai-crm' ) : '' );
	}
	return mankai_portal_doc_sheet_items_html( $rows, __( 'No line items yet.', 'mankai-crm' ) );
}

/**
 * The add-ons the client hasn't chosen, which the total leaves out.
 *
 * @param array<string,mixed> $m Model.
 * @return string
 */
function mankai_quote_sheet_options_html( array $m ) {
	if ( empty( $m['options'] ) ) {
		return '';
	}
	$rows = '';
	foreach ( $m['options'] as $line ) {
		$rows .= mankai_portal_doc_sheet_item_row( $line, (string) $m['currency'] );
	}
	return '<div class="cp-doc-sheet__options">'
		. mankai_portal_doc_sheet_items_html( $rows, '', __( 'Optional add-ons', 'mankai-crm' ) )
		. mankai_portal_doc_sheet_text( 'div', 'cp-doc-sheet__options-note', (string) $m['options_note'] )
		. '</div>';
}

/**
 * Subtotal, discount, tax; Total below a hairline; then the deposit that
 * books the session, in the accent, and the balance after it.
 *
 * @param array<string,mixed> $m Model.
 * @return string
 */
function mankai_quote_sheet_totals_html( array $m ) {
	$cur  = (string) $m['currency'];
	$rows = mankai_portal_doc_sheet_total_row( __( 'Subtotal', 'mankai-crm' ), mankai_portal_doc_sheet_money( $m['subtotal'], $cur ) );
	if ( (float) $m['discount'] > 0 ) {
		$rows .= mankai_portal_doc_sheet_total_row( (string) $m['discount_label'], mankai_portal_doc_sheet_money( -1 * (float) $m['discount'], $cur ) );
	}
	if ( (float) $m['tax_rate'] > 0 ) {
		$label = '' !== (string) $m['tax_label'] ? (string) $m['tax_label'] : __( 'Sales tax', 'mankai-crm' );
		/* translators: 1: tax name, e.g. Sales tax, 2: rate, e.g. 8.25% */
		$rows .= mankai_portal_doc_sheet_total_row( sprintf( __( '%1$s (%2$s)', 'mankai-crm' ), $label, mankai_portal_doc_sheet_format_percent( $m['tax_rate'] ) ), mankai_portal_doc_sheet_money( $m['tax'], $cur ) );
	}
	$rows .= mankai_portal_doc_sheet_total_row( __( 'Total', 'mankai-crm' ), mankai_portal_doc_sheet_money( $m['total'], $cur ), 'cp-doc-sheet__t-total' );
	if ( (float) $m['deposit_total'] > 0 ) {
		$rows .= mankai_portal_doc_sheet_due_row( __( 'Deposit to book', 'mankai-crm' ), mankai_portal_doc_sheet_money( $m['deposit_total'], $cur ), (string) $m['accent'] );
		$rows .= mankai_portal_doc_sheet_total_row( (string) $m['balance_note'], mankai_portal_doc_sheet_money( $m['balance'], $cur ), 'cp-doc-sheet__t-after' );
	}
	return mankai_portal_doc_sheet_totals_html( $rows );
}

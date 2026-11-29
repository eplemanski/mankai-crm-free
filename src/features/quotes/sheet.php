<?php
/**
 * The quote sheet's model: one shape for a saved quote (the PDF, the staff
 * view, the client page) and for the quote editor's unsaved fields (its live
 * preview, sheet-input.php). Every figure comes from mankai_quote_totals()
 * (totals.php), the rule the session it becomes bills by; sheet-html.php draws it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheet model of a saved quote. Empty when the post isn't a quote.
 *
 * @param int $quote_id Quote post ID.
 * @return array<string,mixed>
 */
function mankai_quote_sheet_model( $quote_id ) {
	$quote = mankai_quote_get( $quote_id );
	return $quote ? mankai_quote_sheet_model_from_quote( $quote, false ) : array();
}

/**
 * The sheet model of a quote row (saved, or the editor's unsaved fields
 * shaped like one).
 *
 * @param array<string,mixed> $quote   mankai_quote_get() row, or unsaved fields with the same keys.
 * @param bool                $preview True for the editor's unsaved fields.
 * @return array<string,mixed>
 */
function mankai_quote_sheet_model_from_quote( array $quote, $preview ) {
	$totals = mankai_quote_totals( $quote );
	$id     = absint( $quote['id'] ?? 0 );
	$status = mankai_quote_display_status( $quote );

	return array_merge(
		array(
			'entity_id'    => $id,
			'is_preview'   => (bool) $preview,
			'currency'     => mankai_quote_currency( $quote ),
			'accent'       => (string) mankai_portal_invoice_pdf_accent(),
			'issuer'       => mankai_portal_invoice_document_get_issuer(),
			'to'           => mankai_quote_sheet_recipient( $quote ),
			'number'       => $id ? '#' . $id : '',
			'title'        => (string) ( $quote['title'] ?? '' ),
			'status'       => $status,
			'status_label' => mankai_quote_status_label( $status ),
			'session'      => mankai_quote_sheet_session_line( $quote ),
			'notes'        => trim( (string) ( $quote['notes'] ?? '' ) ),
			'balance_note' => mankai_quote_sheet_balance_note( $quote ),
		),
		mankai_quote_sheet_dates( $quote ),
		mankai_quote_sheet_money( $totals )
	);
}

/**
 * The figures the sheet shows, from mankai_quote_totals(), with the lines in the
 * sheet's shape.
 *
 * @param array<string,mixed> $totals mankai_quote_totals().
 * @return array<string,mixed>
 */
function mankai_quote_sheet_money( array $totals ) {
	$shape = static function ( array $line ) {
		return array(
			'id'         => (string) $line['id'],
			'label'      => (string) $line['description'],
			'note'       => (string) $line['note'],
			'qty'        => (float) $line['qty'],
			'unit_price' => (float) $line['unit_price'],
			'amount'     => mankai_quote_line_amount( $line ),
			'optional'   => ! empty( $line['optional'] ),
			'chosen'     => ! array_key_exists( 'chosen', $line ) || ! empty( $line['chosen'] ),
		);
	};

	$money = array_intersect_key( $totals, array_flip( array( 'subtotal', 'discount', 'discount_label', 'tax_rate', 'tax_label', 'tax', 'total', 'deposit', 'deposit_total', 'balance' ) ) );

	$money['lines']   = array_map( $shape, $totals['lines'] );
	$money['options'] = array_values(
		array_filter(
			array_map( $shape, $totals['options'] ),
			static function ( $line ) {
				return empty( $line['chosen'] );
			}
		)
	);
	return $money;
}

/**
 * Who the quote is for: its stored name and email, else the client's account.
 *
 * @param array<string,mixed> $quote Quote row.
 * @return array{name:string,email:string}
 */
function mankai_quote_sheet_recipient( array $quote ) {
	$name  = trim( (string) ( $quote['client_name'] ?? '' ) );
	$email = sanitize_email( (string) ( $quote['client_email'] ?? '' ) );
	$uid   = absint( $quote['client_user_id'] ?? 0 );
	if ( ( '' === $name || '' === $email ) && $uid ) {
		$user  = get_userdata( $uid );
		$name  = '' !== $name ? $name : ( $user ? (string) $user->display_name : '' );
		$email = '' !== $email ? $email : ( $user ? (string) $user->user_email : '' );
	}
	return array(
		'name'  => $name,
		'email' => $email,
	);
}

/**
 * A Y-m-d day in the site's date format ('' for anything else).
 *
 * @param string $ymd Y-m-d.
 * @return string
 */
function mankai_quote_sheet_date_label( $ymd ) {
	$ts = mankai_quote_is_ymd( (string) $ymd ) ? mankai_quote_valid_until_end_timestamp( (string) $ymd ) : null;
	return null === $ts ? '' : (string) mankai_portal_client_date( 'long', (int) $ts - 43200 );
}

/**
 * The quote's dates: the day it was sent (the day it was written, until then)
 * and the last day it can be accepted, or how long it will be open once sent.
 *
 * @param array<string,mixed> $quote Quote row.
 * @return array{issued:string,issue_year:string,valid:string,valid_label:string}
 */
function mankai_quote_sheet_dates( array $quote ) {
	$issued = mankai_quote_sent_ymd( $quote );
	if ( '' === $issued ) {
		$written = substr( (string) ( $quote['date'] ?? '' ), 0, 10 );
		$issued  = mankai_quote_is_ymd( $written ) ? $written : mankai_quote_today();
	}

	$until = mankai_quote_valid_until( $quote );
	$days  = mankai_quote_default_valid_days();
	if ( '' !== $until ) {
		$valid = mankai_quote_sheet_date_label( $until );
	} elseif ( $days > 0 && '' === mankai_quote_sent_ymd( $quote ) ) {
		/* translators: %d: number of days */
		$valid = sprintf( _n( '%d day after it is sent', '%d days after it is sent', $days, 'mankai-crm' ), $days );
	} else {
		$valid = '';
	}

	return array(
		'issued'      => mankai_quote_sheet_date_label( $issued ),
		'issue_year'  => substr( $issued, 0, 4 ),
		'valid'       => $valid,
		'valid_label' => 'expired' === mankai_quote_display_status( $quote ) ? __( 'Expired:', 'mankai-crm' ) : __( 'Valid until:', 'mankai-crm' ),
	);
}

/**
 * The session the quote books, as one line: type, date, time, length, place.
 *
 * @param array<string,mixed> $quote Quote row.
 * @return string '' when the quote names none of them.
 */
function mankai_quote_sheet_session_line( array $quote ) {
	$type  = mankai_portal_get_session_type_by_key( (string) ( $quote['session_type'] ?? '' ) );
	$parts = array(
		is_array( $type ) ? (string) ( $type['label'] ?? '' ) : '',
		mankai_quote_sheet_date_label( (string) ( $quote['session_date'] ?? '' ) ),
		mankai_quote_sheet_time_label( (string) ( $quote['session_time'] ?? '' ) ),
		mankai_portal_duration_words( absint( $quote['session_duration'] ?? 0 ) ),
		trim( (string) ( $quote['session_location'] ?? '' ) ),
	);
	return implode( ' · ', array_filter( $parts, 'strlen' ) );
}

/**
 * A stored HH:MM time in the site's time format.
 *
 * @param string $hhmm Time.
 * @return string
 */
function mankai_quote_sheet_time_label( $hhmm ) {
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', trim( $hhmm ), $m ) ) {
		return '';
	}
	$time = DateTimeImmutable::createFromFormat( '!H:i', sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] ), mankai_quote_timezone() );
	return $time ? mankai_portal_client_date( 'time', $time->getTimestamp(), $time->getTimezone() ) : '';
}

/**
 * When the balance is due, in words: the session's balance rule
 * (mankai_portal_get_session_balance_due_days_before_session()).
 *
 * @param array<string,mixed> $quote Quote row.
 * @return string
 */
function mankai_quote_sheet_balance_note( array $quote ) {
	$days = (int) mankai_portal_get_session_balance_due_days_before_session();
	$date = (string) ( $quote['session_date'] ?? '' );
	if ( mankai_quote_is_ymd( $date ) ) {
		$due = mankai_quote_add_days( $date, 0 - $days );
		if ( $due < mankai_quote_today() ) {
			return __( 'Balance due before the session', 'mankai-crm' );
		}
		/* translators: %s: date the balance is due */
		return sprintf( _x( 'Balance due %s', 'balance due by a date', 'mankai-crm' ), mankai_quote_sheet_date_label( $due ) );
	}
	if ( $days > 0 ) {
		/* translators: %d: days before the session */
		return sprintf( _n( 'Balance due %d day before the session', 'Balance due %d days before the session', $days, 'mankai-crm' ), $days );
	}
	return __( 'Balance due on the day of the session', 'mankai-crm' );
}

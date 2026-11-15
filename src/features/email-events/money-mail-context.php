<?php
/**
 * What the money emails about one payment carry: the payment receipt, the
 * refund notice and the paid-in-full notice.
 *
 * Amounts go in raw and the day goes in as a date, so the merge step
 * (mankai_portal_email_events_get_live_merge_data()) formats each of them once, in
 * the site's own number and date style. They used to go in already formatted
 * and were read back: 250,00 on a comma-decimal site became 25000, and a
 * d/m/Y date had its day and month swapped.
 *
 * The invoice facts (number, balance left, link to the bill) go in only when
 * the payment is on that invoice's balance. Print orders, gallery extras and
 * inquiry fees are filed under a session, or under nothing, outside its
 * balance, so a receipt for $80 of prints used to quote the session's invoice
 * and its $1,200 balance.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The day a money email reports, as the renderer needs it: that calendar day,
 * at noon UTC.
 *
 * The renderer (mankai_portal_email_events_normalize_date_label()) prints a date
 * through date_i18n(), which reads a timestamp's UTC wall clock, and it reads
 * text month first. So a date passed as text in the site's date format swapped day
 * and month on a d/m/Y site (04/10/2026, 4 October, printed as April 10), and
 * raw site-local time printed the next day for a payment late in the evening.
 * A calendar day at noon UTC prints as that day in every time zone and date
 * format (and still would where it is formatted in the site's own zone, from
 * UTC-11 to UTC+11).
 *
 * @param mixed $local Site-local 'Y-m-d' or 'Y-m-d H:i:s' (paid_at, current_time( 'mysql' )); anything else means today.
 * @return DateTimeImmutable
 */
function mankai_portal_email_events_mail_day( $local ) {
	$utc = new DateTimeZone( 'UTC' );
	foreach ( array( $local, current_time( 'Y-m-d' ) ) as $value ) {
		$ymd = substr( trim( (string) $value ), 0, 10 );
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, $utc );
		if ( $day && $day->format( 'Y-m-d' ) === $ymd ) {
			return $day->setTime( 12, 0 );
		}
	}
	return new DateTimeImmutable( 'today noon', $utc );
}

/**
 * Whether a payment is on the balance of the record it was recorded against.
 *
 * The ledger's own test (mankai_portal_get_ledger_summary()): the payment is filed
 * under that record, its applies_to_project_balance flag counts, and it is in
 * the record's currency.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Session or invoice the payment was recorded against (0 = none).
 * @return bool
 */
function mankai_portal_email_events_payment_is_on_invoice( $payment_id, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || absint( get_post_meta( $payment_id, 'mankai_project_id', true ) ) !== $entity_id ) {
		return false;
	}
	$flag   = get_post_meta( $payment_id, 'mankai_applies_to_project_balance', true );
	$counts = function_exists( 'mankai_portal_ledger_balance_flag_counts' )
		? mankai_portal_ledger_balance_flag_counts( $flag )
		: in_array( (string) $flag, array( '', '1' ), true );
	if ( ! $counts ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_ledger_payment_currency_counts' ) && function_exists( 'mankai_portal_get_currency' ) ) {
		return mankai_portal_ledger_payment_currency_counts( get_post_meta( $payment_id, 'mankai_currency', true ), strtoupper( (string) mankai_portal_get_currency( $entity_id ) ) );
	}
	return true;
}

/**
 * Make the next ledger read for a record come from the database, so it counts
 * the payment or refund an email is about.
 *
 * The ledger keeps its totals for the rest of the request once read
 * (mankai_portal_get_ledger_summary()), and the staff Record payment forms read
 * the balance to cap the amount before they write the payment. A receipt
 * built from those totals gave the balance before the payment: $40 paid on a
 * $107 invoice said "Balance remaining 107.00", and the payment that paid it
 * off said what it had just paid.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return int The same ID, so a call reads mankai_portal_calc_remaining( mankai_portal_email_events_reread_ledger( $id ) ).
 */
function mankai_portal_email_events_reread_ledger( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( $entity_id && function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $entity_id );
	}
	return $entity_id;
}

/**
 * What is left to pay on a session or invoice, never below zero, with every
 * payment recorded so far counted.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return float
 */
function mankai_portal_email_events_entity_remaining( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! function_exists( 'mankai_portal_get_ledger_summary' ) || ! function_exists( 'mankai_portal_get_billable_total_amount' ) ) {
		return 0.0;
	}
	$ledger = mankai_portal_get_ledger_summary( mankai_portal_email_events_reread_ledger( $entity_id ) );
	return mankai_portal_round_money( max( 0.0, (float) mankai_portal_get_billable_total_amount( $entity_id ) - (float) ( $ledger['paid_to_date'] ?? 0 ) ) );
}

/**
 * The send context for a money email about one payment.
 *
 * @param int                   $payment_id Payment post ID.
 * @param int                   $entity_id  Session or invoice it was recorded against (0 = none).
 * @param float                 $amount     The amount the email reports (the payment, or the refund).
 * @param DateTimeInterface     $day        mankai_portal_email_events_mail_day().
 * @param WP_User|stdClass|null $user       The client, when known.
 * @return array<string,mixed>
 */
function mankai_portal_email_events_payment_mail_context( $payment_id, $entity_id, $amount, $day, $user = null ) {
	$currency = strtoupper( trim( (string) get_post_meta( $payment_id, 'mankai_currency', true ) ) );
	$context  = array(
		'_override_recipient' => $user ? (string) $user->user_email : '',
		'client_user_id'      => $user ? (int) $user->ID : 0,
		'client_name'         => $user ? (string) ( $user->first_name ? $user->first_name : $user->display_name ) : '',
		// Legacy money rows without a currency are USD (mankai_portal_ledger_payment_currency_counts()).
		'currency'            => '' !== $currency ? $currency : 'USD',
		'paid_amount'         => mankai_portal_round_money( $amount ),
		'payment_date'        => $day,
	);
	if ( mankai_portal_email_events_payment_is_on_invoice( $payment_id, $entity_id ) ) {
		$context['project_id']        = absint( $entity_id );
		$context['remaining_balance'] = mankai_portal_email_events_entity_remaining( $entity_id );
		return $context;
	}
	// Paid outside any invoice: no invoice row, balance row, or invoice button.
	// {{session_name}} still names the session it is filed under, if any.
	$context['payment_receipt_no_invoice'] = true;
	$context['invoice_url']                = '';
	$context['what']                       = mankai_portal_email_events_payment_receipt_what( $payment_id );
	$context['project_name']               = $entity_id ? (string) get_the_title( absint( $entity_id ) ) : '';
	return $context;
}

/**
 * Client-visible label for a payment that is not on an invoice balance.
 *
 * @param int $payment_id Payment post ID.
 * @return string
 */
function mankai_portal_email_events_payment_receipt_what( $payment_id ) {
	$payment_id = absint( $payment_id );
	$note       = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_note', true ) );
	if ( '' !== $note && function_exists( 'mankai_gc_redact_codes_in_text' ) ) {
		$note = mankai_gc_redact_codes_in_text( $note );
	}
	if ( '' !== $note ) {
		return $note;
	}
	$cat = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) );
	if ( 'planning_fee' === $cat ) {
		return __( 'Planning fee', 'mankai-crm' );
	}
	if ( 'selection_extras' === $cat ) {
		return __( 'Additional image selections', 'mankai-crm' );
	}
	if ( 'manual_adjustment' === $cat ) {
		return __( 'Manual adjustment', 'mankai-crm' );
	}
	if ( '' !== $cat && function_exists( 'mankai_portal_transaction_payment_type_label' ) ) {
		return (string) mankai_portal_transaction_payment_type_label( $cat );
	}
	return '';
}

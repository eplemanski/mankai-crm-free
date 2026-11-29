<?php
/**
 * The payment receipt: sent to the client when a payment is recorded, with a
 * durable retry when the send fails (EMAIL-001).
 *
 * The sender is hooked to mankai_portal_payment_recorded by
 * mankai_portal_email_events_register_runtime_hooks() (mankai-crm-email-events.php);
 * the retry worker runs from the automation cron. Both moved here from
 * mankai-crm-email-events.php so the receipt has a file of its own to grow in
 * (money.md section 3). A tip paid with the payment is {{tip_amount}}; a tip
 * never fires mankai_portal_payment_recorded, so it gets no receipt of its own.
 *
 * Which receipt (2026-10): a payment on an invoice's balance gets the invoice
 * receipt, with the invoice number, the balance left and a link to the bill.
 * A print order gets none, because its print_order_confirmation email is its
 * receipt. Anything else paid at checkout outside an invoice (gallery extras,
 * an inquiry fee) gets the receipt without the invoice facts: the session it
 * is filed under is not what it paid (money-mail-context.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/money-mail-context.php';

/**
 * Whether the staff Record payment form asked for no receipt: its "Email <client> a receipt" box was unticked
 * (send_receipt=0). What reaches a client is a choice made on the form, not a side effect of recording the
 * money. A form without the box (no receipt would go, or an older screen) leaves the email's own setting in charge.
 *
 * @return bool
 */
function mankai_portal_payment_receipt_declined_in_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read by the record-payment handlers after their own nonce check.
	return isset( $_POST['send_receipt'] ) && '0' === sanitize_text_field( wp_unslash( $_POST['send_receipt'] ) );
}

/**
 * Note on a payment (_mankai_receipt_declined), before it is announced, that the form asked for no receipt.
 *
 * @param int $payment_post_id Payment post ID.
 * @return void
 */
function mankai_portal_payment_receipt_record_choice( $payment_post_id ) {
	if ( mankai_portal_payment_receipt_declined_in_request() ) {
		update_post_meta( absint( $payment_post_id ), '_mankai_receipt_declined', 1 );
	}
}

/**
 * Who a receipt for a payment on this session or invoice would be emailed to, for the form's "Email <client> a
 * receipt" box: the client's name when the receipt email is on and they have a real address, '' when none would go.
 *
 * @param int $entity_id Session or invoice post ID.
 * @return string
 */
function mankai_portal_payment_receipt_recipient_name( $entity_id ) {
	$config = function_exists( 'mankai_portal_email_events_get_event_config' ) ? (array) mankai_portal_email_events_get_event_config( 'payment_receipt' ) : array();
	$user   = get_userdata( absint( get_post_meta( absint( $entity_id ), 'mankai_client_user_id', true ) ) );
	if ( empty( $config['enabled'] ) || ! $user || ! is_email( (string) $user->user_email ) || mankai_portal_user_is_unconfirmed_placeholder( (int) $user->ID ) ) {
		return '';
	}
	return '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) $user->user_email;
}

/**
 * Send the client a receipt for a payment, once.
 *
 * @param int $payment_post_id Payment post ID.
 * @param int $entity_id       Session or invoice the payment is for.
 * @param int $user_id         The client who paid (0 when unknown).
 * @return void
 */
function mankai_portal_email_events_maybe_send_payment_receipt( $payment_post_id, $entity_id, $user_id ) {
	// EMAIL-001: durable dedup lives on the payment post (set only after a
	// confirmed send below); the short transient just guards re-entrancy
	// while a send is in flight.
	if ( get_post_meta( $payment_post_id, '_mankai_receipt_sent', true ) || mankai_portal_email_events_payment_has_own_confirmation( $payment_post_id ) ) {
		return;
	}
	if ( get_post_meta( $payment_post_id, '_mankai_receipt_declined', true ) ) {
		return; // Staff unticked "Email <client> a receipt" when they recorded it.
	}
	// A booking held under a placeholder account (booking-claim.php) has no mailbox to send to: the receipt waits for the client.
	$holder = absint( $user_id ) ? absint( $user_id ) : absint( get_post_meta( $payment_post_id, 'mankai_client_user_id', true ) );
	if ( mankai_portal_user_is_unconfirmed_placeholder( $holder ) ) {
		/** This action is documented in src/features/gift-cards/held-balance-email.php. */
		do_action(
			'mankai_portal_mail_held_for_placeholder',
			$holder,
			'payment_receipt',
			array(
				'payment' => absint( $payment_post_id ),
				'entity'  => absint( $entity_id ),
			)
		);
		return;
	}
	$dedup_key = '_mankai_receipt_sent_' . $payment_post_id;
	if ( get_transient( $dedup_key ) ) {
		return;
	}
	set_transient( $dedup_key, 1, 5 * MINUTE_IN_SECONDS );

	$user    = $user_id ? get_userdata( $user_id ) : null;
	$amount  = mankai_portal_to_float( get_post_meta( $payment_post_id, 'mankai_amount', true ) );
	$context = mankai_portal_email_events_payment_mail_context( $payment_post_id, $entity_id, $amount, mankai_portal_email_events_mail_day( get_post_meta( $payment_post_id, 'mankai_paid_at', true ) ), $user );
	$context = mankai_portal_email_events_payment_receipt_merge_context( $context, $payment_post_id, $entity_id );

	$context['tip_amount'] = mankai_portal_email_events_receipt_tip_amount( $payment_post_id, $context['currency'] );
	// One receipt per payment, not per session: a booking paid with a gift card
	// and a card records two payments on one session in the same request.
	$context['_dedup_key'] = 'payment-' . absint( $payment_post_id );

	$result = mankai_portal_email_events_trigger( 'payment_receipt', $context );

	if ( ! empty( $result['ok'] ) || ( ! empty( $result['skipped'] ) && empty( $result['deduped'] ) ) ) {
		// EMAIL-001: record a sent receipt (or an intentional skip: the event is
		// switched off) durably so it is never re-sent. A send suppressed as a
		// repeat in this request was not sent, so it is not recorded.
		update_post_meta( $payment_post_id, '_mankai_receipt_sent', time() );
		delete_transient( $dedup_key );
		return;
	}

	// Failed send: release the in-flight guard and schedule a durable retry.
	// (Skipped when already running FROM the retry worker, which manages its
	// own job lifecycle — otherwise every retry would spawn a fresh job and
	// reset the attempt budget.)
	delete_transient( $dedup_key );
	if ( ! empty( $GLOBALS['mankai_portal_receipt_retry_in_worker'] ) ) {
		return;
	}
	if ( ! empty( $result['retryable'] ) && function_exists( 'mankai_portal_jobs_enqueue' ) && mankai_portal_jobs_ready() ) {
		mankai_portal_jobs_enqueue(
			'email_receipt_retry',
			array(
				'payment_post_id' => absint( $payment_post_id ),
				'entity_id'       => absint( $entity_id ),
				'user_id'         => absint( $user_id ),
			),
			array(
				'delay_seconds'   => 5 * MINUTE_IN_SECONDS,
				'entity_id'       => absint( $entity_id ),
				'max_attempts'    => 4,
				'idempotency_key' => 'receipt_' . absint( $payment_post_id ),
			)
		);
	}
}

/**
 * {{payment_receipt_for}} for the receipt's subject: "for invoice #42", "for Planning fee", or ''
 * for a payment with neither (the stock subject then reads "Payment received").
 *
 * @param array<string,mixed> $context         money-mail-context output.
 * @param int                 $payment_post_id Payment post ID.
 * @param int                 $entity_id       Session or invoice the payment is for.
 * @return array<string,mixed>
 */
function mankai_portal_email_events_payment_receipt_merge_context( array $context, $payment_post_id, $entity_id ) {
	if ( ! empty( $context['payment_receipt_no_invoice'] ) ) {
		$what                           = sanitize_text_field( (string) ( $context['what'] ?? '' ) );
		$context['payment_receipt_for'] = '' !== $what
			/* translators: %s: what the client paid for (gallery extras, planning fee, etc.). */
			? sprintf( __( 'for %s', 'mankai-crm' ), $what )
			: '';
		return $context;
	}
	$billable                       = absint( $context['project_id'] ?? $entity_id );
	$number                         = function_exists( 'mankai_portal_email_events_invoice_number' )
		? mankai_portal_email_events_invoice_number( $billable )
		: ( $billable ? '#' . $billable : '' );
	$context['payment_receipt_for'] = '' !== $number
		/* translators: %s: invoice number as printed on the bill (e.g. 42). */
		? sprintf( __( 'for invoice #%s', 'mankai-crm' ), ltrim( $number, '#' ) )
		: '';
	return $context;
}

/**
 * Fill {{what}} and {{payment_receipt_for}} from the send's context.
 *
 * @param array<string,mixed> $data    Live merge data.
 * @param array<string,mixed> $context Send context.
 * @return array<string,mixed>
 */
function mankai_portal_email_events_receipt_merge_data( $data, $context = array() ) {
	$data    = (array) $data;
	$context = (array) $context;
	foreach ( array( 'what', 'payment_receipt_for' ) as $key ) {
		$data[ $key ] = sanitize_text_field( (string) ( $context[ $key ] ?? '' ) );
	}
	return $data;
}

/**
 * Whether a payment has a confirmation email of its own that is its receipt.
 *
 * A print order's print_order_confirmation names the order, what was paid and
 * the transaction. It is filed under the gallery's session outside its
 * balance, so an invoice receipt would have quoted that session's invoice.
 *
 * @param int $payment_post_id Payment post ID.
 * @return bool
 */
function mankai_portal_email_events_payment_has_own_confirmation( $payment_post_id ) {
	return 'print_order' === (string) get_post_meta( $payment_post_id, 'mankai_payment_category', true );
}

/**
 * Durable payment-receipt retry worker (EMAIL-001): consumes the
 * email_receipt_retry jobs queue from the automation cron.
 */
function mankai_portal_email_events_process_receipt_retries() {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}
	foreach ( mankai_portal_jobs_claim( 'email_receipt_retry', 20 ) as $job ) {
		$payment_id = absint( $job['payload']['payment_post_id'] ?? 0 );
		if ( ! $payment_id || ! get_post( $payment_id ) || get_post_meta( $payment_id, '_mankai_receipt_sent', true ) || mankai_portal_email_events_payment_has_own_confirmation( $payment_id ) ) {
			mankai_portal_jobs_complete( $job['id'] );
			continue;
		}
		// Clear the in-flight guard so the send path runs again.
		delete_transient( '_mankai_receipt_sent_' . $payment_id );
		$GLOBALS['mankai_portal_receipt_retry_in_worker'] = true;
		try {
			mankai_portal_email_events_maybe_send_payment_receipt(
				$payment_id,
				absint( $job['payload']['entity_id'] ?? 0 ),
				absint( $job['payload']['user_id'] ?? 0 )
			);
		} finally {
			unset( $GLOBALS['mankai_portal_receipt_retry_in_worker'] );
		}
		if ( get_post_meta( $payment_id, '_mankai_receipt_sent', true ) ) {
			mankai_portal_jobs_complete( $job['id'] );
		} else {
			mankai_portal_jobs_fail( $job['id'], 'receipt send still failing', 15 * MINUTE_IN_SECONDS, true );
		}
	}
}
add_action( 'mankai_portal_automation_cron', 'mankai_portal_email_events_process_receipt_retries', 30 );

/**
 * {{tip_amount}} on a receipt: the tip paid together with this payment,
 * formatted like the receipt's other amounts and net of refunds; '' for a
 * payment without one. The default receipt keeps its four rows, so the tip
 * shows where a studio adds a {{tip_amount}} row; an add-on's tip_thank_you email
 * thanks the client for every tip either way.
 *
 * @param int    $payment_post_id The balance payment.
 * @param string $currency        Its currency.
 * @return string
 */
function mankai_portal_email_events_receipt_tip_amount( $payment_post_id, $currency ) {
	if ( ! function_exists( 'mankai_portal_payment_linked_tip_ids' ) || ! function_exists( 'mankai_portal_payment_get_net_applied_amount' ) ) {
		return '';
	}
	$tip = 0.0;
	foreach ( mankai_portal_payment_linked_tip_ids( $payment_post_id ) as $tip_id ) {
		$tip += (float) mankai_portal_payment_get_net_applied_amount( $tip_id );
	}
	if ( $tip < 0.01 ) {
		return '';
	}
	return function_exists( 'mankai_portal_email_events_format_money_plain' )
		? (string) mankai_portal_email_events_format_money_plain( $tip, $currency )
		: '$' . number_format( $tip, 2 );
}

/**
 * Make {{tip_amount}} a merge tag every template can use. Free code, so a
 * template that uses it keeps rendering when the add-on that sends tip emails is not active.
 *
 * @param string[] $tags Merge tags.
 * @return string[]
 */
function mankai_portal_email_events_receipt_merge_tags( $tags ) {
	$tags   = (array) $tags;
	$tags[] = 'tip_amount';
	$tags[] = 'what';
	$tags[] = 'payment_receipt_for';
	return array_values( array_unique( $tags ) );
}

/**
 * A sample tip for previews and test sends, so an email that shows
 * {{tip_amount}} (the tip thank-you, or a receipt the studio edited) is never
 * previewed blank.
 *
 * @param array<string,mixed> $data Test merge data.
 * @return array<string,mixed>
 */
function mankai_portal_email_events_receipt_test_data( $data ) {
	$data = (array) $data;
	if ( ! isset( $data['tip_amount'] ) ) {
		$data['tip_amount'] = '$25.00';
	}
	if ( ! isset( $data['payment_receipt_for'] ) ) {
		/* translators: %s: invoice number as printed on the bill (e.g. 42). */
		$data['payment_receipt_for'] = sprintf( __( 'for invoice #%s', 'mankai-crm' ), '123' );
	}
	return $data;
}
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'mankai_portal_email_events_all_merge_tags', 'mankai_portal_email_events_receipt_merge_tags' );
	add_filter( 'mankai_portal_email_events_live_merge_data', 'mankai_portal_email_events_receipt_merge_data', 10, 2 );
	add_filter( 'mankai_portal_email_events_test_data', 'mankai_portal_email_events_receipt_test_data' );
}

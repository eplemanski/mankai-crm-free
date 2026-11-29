<?php
/**
 * Send a payment reminder for an invoice account now (the view's Send payment
 * reminder, the session page's reminder button): its rules and its words. The
 * admin-ajax handler (mankai_portal_ajax_send_invoice_reminder(),
 * src/shell/actions.php) and the browser-drawn invoices list
 * (src/app/resources/invoices.php) both call it, after checking the request
 * and the permission.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send a payment reminder for an invoice account. Refused for an account that keeps no reminders, one with nothing
 * left to pay, and when the reminder engine says no (cooling down, already done, turned off, no conversation).
 *
 * @param int    $entity_id Invoice or session account ID.
 * @param string $pay_type  Which payment it is about ('' for the balance), as the engine reads it.
 * @return array{ok:bool,message:string,data:array<string,mixed>,status:int} status 0 for a refusal the handler
 *                                                                           sends without one.
 */
function mankai_portal_invoice_reminder_send( $entity_id, $pay_type = '' ) {
	$entity_id = absint( $entity_id );
	$refuse    = static function ( $message, array $data = array(), $status = 0 ) {
		return array(
			'ok'      => false,
			'message' => (string) $message,
			'data'    => $data,
			'status'  => (int) $status,
		);
	};
	if ( ! $entity_id || ! function_exists( 'mankai_portal_invoice_account_supports_reminder_meta' ) || ! mankai_portal_invoice_account_supports_reminder_meta( $entity_id ) ) {
		return $refuse( __( 'Invalid invoice account.', 'mankai-crm' ) );
	}

	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $entity_id ) : 0.0;
	if ( $remaining <= $tol ) {
		return $refuse( __( 'Nothing left to pay.', 'mankai-crm' ) );
	}

	$result = function_exists( 'mankai_portal_obligation_remind' )
		? mankai_portal_obligation_remind(
			'pay',
			$entity_id,
			array(
				'pay_type' => sanitize_key( (string) $pay_type ),
				'force'    => true,
			)
		)
		: array(
			'ok'      => false,
			'emailed' => false,
		);

	if ( empty( $result['ok'] ) && in_array( (string) ( $result['reason'] ?? '' ), array( 'cooldown', 'already_done', 'disabled', 'no_conversation' ), true ) ) {
		$message = (string) ( $result['message'] ?? __( 'Could not send reminder.', 'mankai-crm' ) );
		return $refuse( $message, array( 'cooldown' => ! empty( $result['cooldown'] ) ), 400 );
	}

	$sent     = ! empty( $result['emailed'] );
	$ts       = function_exists( 'mankai_portal_invoice_account_get_last_reminder_sent' )
		? mankai_portal_invoice_account_get_last_reminder_sent( $entity_id )
		: 0;
	$date_str = $ts ? mankai_portal_client_date( 'long', $ts ) . ' ' . mankai_portal_client_date( 'time', $ts ) : '';

	$msg = $sent
		? __( 'Payment reminder sent.', 'mankai-crm' )
		: ( ! empty( $result['message'] )
			? (string) $result['message']
			: __( 'Reminder logged. Check email settings if the client did not receive it.', 'mankai-crm' ) );

	return array(
		'ok'      => true,
		'message' => $msg,
		'data'    => array(
			'message'   => $msg,
			'subtext'   => $ts
				? sprintf(
					/* translators: %s: localized date/time of last reminder. */
					__( 'Reminder sent - %s', 'mankai-crm' ),
					$date_str
				)
				: __( 'No reminder sent', 'mankai-crm' ),
			'timestamp' => $ts,
			'event'     => (string) ( $result['event'] ?? '' ),
			'emailed'   => $sent,
		),
		'status'  => 200,
	);
}

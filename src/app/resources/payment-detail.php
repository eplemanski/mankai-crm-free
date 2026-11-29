<?php
/**
 * The payment details dialog as data (`payment-records.get`) and its refunds (`payment-records.refund`): what
 * mankai_portal_admin_render_payment_detail_html() prints (src/features/payment-records/ajax.php and
 * payment-detail-sections.php), read from the same facts, and a refund through the same functions the two refund
 * handlers call (mankai_portal_stripe_refunds_process(), mankai_portal_paypal_refunds_process()).
 *
 * A dialog row is { label, cls, parts }: each part one piece of what its `<dd>` prints (text, money, a link, the
 * `#id` beside it, code, a line break, a pill), so the browser draws the same markup without HTML in the data.
 *
 * Loaded by resources/payment-records.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A row of a details dialog's list.
 *
 * @param string                         $label The `<dt>`.
 * @param array<int,array<string,mixed>> $parts What the `<dd>` holds, in order.
 * @param string                         $cls   The `<dd>`'s class, or ''.
 * @return array{label:string,cls:string,parts:array<int,array<string,mixed>>}
 */
function mankai_app_detail_row( $label, array $parts, $cls = '' ) {
	return array(
		'label' => (string) $label,
		'cls'   => (string) $cls,
		'parts' => $parts,
	);
}

/**
 * A text part.
 *
 * @param string $text Text.
 * @return array{t:string,v:string}
 */
function mankai_app_detail_text( $text ) {
	return array(
		't' => 'text',
		'v' => mankai_app_finance_text( $text ),
	);
}

/**
 * The payment's version: changes when what a refund depends on changes (the amount, the status, what is left to
 * refund through each gateway and the refunds on file).
 *
 * @param int $payment_id Payment post ID.
 * @return string
 */
function mankai_app_payment_version( $payment_id ) {
	return mankai_app_version_of(
		array(
			(string) get_post_meta( $payment_id, 'mankai_amount', true ),
			(string) get_post_meta( $payment_id, 'mankai_payment_status', true ),
			function_exists( 'mankai_portal_stripe_refunds_get_refundable_cents' ) ? (int) mankai_portal_stripe_refunds_get_refundable_cents( $payment_id ) : 0,
			function_exists( 'mankai_portal_paypal_refunds_get_refundable_cents' ) ? (int) mankai_portal_paypal_refunds_get_refundable_cents( $payment_id ) : 0,
			function_exists( 'mankai_portal_stripe_refunds_get_log' ) ? count( (array) mankai_portal_stripe_refunds_get_log( $payment_id ) ) : 0,
			function_exists( 'mankai_portal_paypal_refunds_get_log' ) ? count( (array) mankai_portal_paypal_refunds_get_log( $payment_id ) ) : 0,
		)
	);
}

/**
 * `get`: one payment's details dialog.
 *
 * @param array<string,mixed> $args `id`.
 * @return array<string,mixed>
 */
function mankai_app_payments_op_get( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_portal_admin_get_payment_post_for_detail( $id ) ) {
		return mankai_app_fail( 'not_found', __( 'Unable to load this payment.', 'mankai-crm' ) );
	}
	return mankai_app_ok( mankai_app_shape_payment_detail( $id ), array( 'version' => mankai_app_payment_version( $id ) ) );
}

/**
 * The dialog for one payment: its title, the hero, the summary list, the refund logs and the refund forms.
 *
 * @param int $id Payment post ID.
 * @return array<string,mixed>
 */
function mankai_app_shape_payment_detail( $id ) {
	$facts    = mankai_portal_admin_payment_detail_facts( $id );
	$currency = (string) $facts['currency'];
	return array(
		'id'      => $id,
		'version' => mankai_app_payment_version( $id ),
		/* translators: %d: payment post ID. */
		'title'   => sprintf( __( 'Payment #%d', 'mankai-crm' ), $id ),
		'hero'    => array(
			'amount' => mankai_app_finance_money( $facts['amount'], $currency ),
			'status' => (string) $facts['pst_disp'],
			'method' => $facts['method_disp'] && '-' !== $facts['method_disp'] ? (string) $facts['method_disp'] : '',
		),
		'rows'    => mankai_app_payment_detail_rows( $id, $facts ),
		'logs'    => array_values( array_filter( array( mankai_app_payment_refund_log( $id, 'stripe', $currency ), mankai_app_payment_refund_log( $id, 'paypal', $currency ) ) ) ),
		'refunds' => array_values( array_filter( array( mankai_app_payment_refund_form( $id, 'stripe', $currency ), mankai_app_payment_refund_form( $id, 'paypal', $currency ) ) ) ),
	);
}

/**
 * The summary list (mankai_portal_admin_payment_detail_echo_summary()), row by row.
 *
 * @param int                 $id    Payment post ID.
 * @param array<string,mixed> $facts From mankai_portal_admin_payment_detail_facts().
 * @return array<int,array<string,mixed>>
 */
function mankai_app_payment_detail_rows( $id, array $facts ) {
	$rows = array();
	if ( get_post_meta( $id, 'mankai_tip_mismatch_flag', true ) ) {
		$rows[] = mankai_app_detail_row(
			__( 'Tip', 'mankai-crm' ),
			array(
				array(
					't'   => 'pill',
					'v'   => __( 'Not split out', 'mankai-crm' ),
					'cls' => 'cp-admin-status cp-admin-status--solid cp-admin-status--warning',
				),
				mankai_app_detail_text( ' ' . __( 'This checkout came with a tip that did not add up to what Stripe charged, so all of it was recorded on this payment and counts toward the balance.', 'mankai-crm' ) ),
			),
			'cp-pay-detail-tip-flag'
		);
	}
	$source = mankai_portal_admin_payment_detail_source_parts( $id, absint( get_post_meta( $id, 'mankai_project_id', true ) ) );
	$rows[] = mankai_app_detail_row(
		__( 'Sales tax', 'mankai-crm' ),
		array(
			array(
				't' => 'money',
				'm' => mankai_app_finance_money( $facts['sales_tax_alloc'], (string) $facts['currency'] ),
			),
		)
	);
	$rows[] = mankai_app_detail_row( __( 'Type', 'mankai-crm' ), array( mankai_app_detail_text( $facts['ptype_disp'] ) ) );
	$rows[] = mankai_app_detail_row( __( 'Paid at', 'mankai-crm' ), array( mankai_app_detail_text( $facts['paid_display'] ) ) );
	$rows[] = mankai_app_detail_row( __( 'Created', 'mankai-crm' ), array( mankai_app_detail_text( $facts['post_local'] ? $facts['post_local'] : '-' ) ) );
	$rows[] = mankai_app_detail_row( __( 'Client', 'mankai-crm' ), array( mankai_app_detail_text( $facts['client_name'] ) ) );
	$rows[] = mankai_app_detail_row(
		__( 'Source', 'mankai-crm' ),
		array( '' !== $source['url'] ? array_merge( array( 't' => 'link' ), mankai_app_finance_link( $source['text'], $source['url'] ) ) : mankai_app_detail_text( $source['text'] ) )
	);
	if ( $facts['orphaned_from'] ) {
		/* translators: %d: post ID of the deleted session, project or invoice the payment was linked to. */
		$rows[] = mankai_app_detail_row( __( 'Detached from', 'mankai-crm' ), array( mankai_app_detail_text( sprintf( __( 'Deleted record #%d', 'mankai-crm' ), $facts['orphaned_from'] ) ) ) );
	}
	if ( $facts['gateway_txn'] ) {
		$rows[] = mankai_app_payment_transaction_row( $id, (string) $facts['gateway_txn'], (string) $facts['method'] );
	}
	if ( $facts['paypal_oid'] ) {
		$rows[] = mankai_app_detail_row(
			__( 'PayPal order ID', 'mankai-crm' ),
			array(
				array(
					't' => 'code',
					'v' => (string) $facts['paypal_oid'],
				),
			)
		);
	}
	return $rows;
}

/**
 * The Transaction ID row (mankai_portal_admin_payment_detail_echo_transaction_id()): the ID, and a link to it in the
 * gateway's dashboard when there is one.
 *
 * @param int    $id          Payment post ID.
 * @param string $gateway_txn The gateway's transaction ID.
 * @param string $method      The payment method.
 * @return array<string,mixed>
 */
function mankai_app_payment_transaction_row( $id, $gateway_txn, $method ) {
	$parts   = array(
		array(
			't' => 'code',
			'v' => $gateway_txn,
		),
	);
	$gateway = sanitize_key( (string) get_post_meta( $id, 'mankai_gateway_provider', true ) );
	$gateway = '' !== $gateway ? $gateway : sanitize_key( $method );
	$url     = mankai_portal_gateway_payment_dashboard_url( $gateway, $gateway_txn );
	if ( $url ) {
		$parts[] = mankai_app_detail_text( ' ' );
		$parts[] = array_merge(
			array(
				't'        => 'link',
				'external' => true,
			),
			mankai_app_finance_link( 'paypal' === $gateway ? __( 'Open in PayPal', 'mankai-crm' ) : __( 'Open in Stripe', 'mankai-crm' ), $url )
		);
	}
	return mankai_app_detail_row( __( 'Transaction ID', 'mankai-crm' ), $parts );
}

/**
 * One gateway's refund log (Stripe refunds, PayPal refunds), or null when it has none.
 *
 * @param int    $id       Payment post ID.
 * @param string $gateway  `stripe` or `paypal`.
 * @param string $currency The dialog's currency.
 * @return array{title:string,items:array<int,array<string,mixed>>}|null
 */
function mankai_app_payment_refund_log( $id, $gateway, $currency ) {
	$read = 'stripe' === $gateway ? 'mankai_portal_stripe_refunds_get_log' : 'mankai_portal_paypal_refunds_get_log';
	$log  = function_exists( $read ) ? call_user_func( $read, $id ) : array();
	if ( empty( $log ) || ! is_array( $log ) ) {
		return null;
	}
	$items = array();
	foreach ( $log as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$when  = isset( $row['date'] ) ? sanitize_text_field( (string) $row['date'] ) : '';
		$rid   = sanitize_text_field( (string) ( $row[ $gateway . '_refund_id' ] ?? '' ) );
		$actor = ! empty( $row['user_id'] ) ? get_userdata( absint( $row['user_id'] ) ) : null;
		/* translators: %s: display name of admin who issued refund */
		$by      = sprintf( __( 'By %s', 'mankai-crm' ), $actor ? (string) $actor->display_name : __( 'Staff', 'mankai-crm' ) );
		$items[] = array(
			'amount' => mankai_app_finance_money( isset( $row['amount'] ) ? mankai_portal_to_float( $row['amount'] ) : 0.0, $currency ),
			'tail'   => ( $when ? ' - ' . $when : '' ) . ( $rid ? ' - ' . $rid : '' ) . ' - ' . $by,
		);
	}
	return array(
		'title' => 'stripe' === $gateway ? __( 'Stripe refunds', 'mankai-crm' ) : __( 'PayPal refunds', 'mankai-crm' ),
		'items' => $items,
	);
}

/**
 * What one gateway can still refund on a payment, in its own currency's minor units, and that currency's scale; a
 * cap of 0 when the payment cannot be refunded through it.
 *
 * @param int    $id      Payment post ID.
 * @param string $gateway `stripe` or `paypal`.
 * @return array{cap:int,currency:string,scale:array{decimals:int,divisor:float,step:string}}
 */
function mankai_app_payment_refund_cap( $id, $gateway ) {
	$fn       = 'mankai_portal_' . $gateway . '_refunds_';
	$cap      = function_exists( $fn . 'get_refundable_cents' ) ? (int) call_user_func( $fn . 'get_refundable_cents', $id ) : 0;
	$eligible = function_exists( $fn . 'payment_eligible' ) && call_user_func( $fn . 'payment_eligible', $id );
	$currency = function_exists( $fn . 'get_payment_currency' ) ? (string) call_user_func( $fn . 'get_payment_currency', $id ) : '';
	return array(
		'cap'      => $eligible && $cap > 0 ? $cap : 0,
		'currency' => $currency,
		'scale'    => mankai_portal_admin_refund_minor_unit_scale( $currency ),
	);
}

/**
 * One gateway's refund form (Issue Stripe refund, Issue PayPal refund), or null when it cannot refund.
 *
 * @param int    $id       Payment post ID.
 * @param string $gateway  `stripe` or `paypal`.
 * @param string $currency The dialog's currency (the words show the cap in it).
 * @return array<string,mixed>|null
 */
function mankai_app_payment_refund_form( $id, $gateway, $currency ) {
	$cap = mankai_app_payment_refund_cap( $id, $gateway );
	if ( $cap['cap'] < 1 ) {
		return null;
	}
	$max = round( $cap['cap'] / $cap['scale']['divisor'], $cap['scale']['decimals'] );
	return array(
		'gateway'  => $gateway,
		'payment'  => $id,
		'title'    => 'stripe' === $gateway ? __( 'Issue Stripe refund', 'mankai-crm' ) : __( 'Issue PayPal refund', 'mankai-crm' ),
		'hint'     => sprintf(
			/* translators: %s: formatted max refundable amount */
			__( 'Refundable balance: %s (admin only; not shown to clients).', 'mankai-crm' ),
			wp_strip_all_tags( mankai_portal_format_money( $max, $currency ) )
		),
		'note'     => 'paypal' === $gateway ? __( 'The full refundable balance will be sent to PayPal.', 'mankai-crm' ) : '',
		'cap'      => $cap['cap'],
		'decimals' => (int) $cap['scale']['decimals'],
		'step'     => (string) $cap['scale']['step'],
		'max'      => (string) $max,
	);
}

/**
 * `refund` (a write): refund a payment through Stripe (the amount typed) or PayPal (the whole refundable balance),
 * through the function the gateway's refund handler calls, after the checks its form made in the browser (now made
 * here: an amount above zero and within what is left). The gateway's own idempotency key is made from the request id,
 * so a retry of the same press is the same refund at the gateway too. Answers the dialog as it now is.
 *
 * @param array<string,mixed> $args id, gateway, amount (text as typed; Stripe), version, request_id.
 * @return array<string,mixed>
 */
function mankai_app_payments_op_refund( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_portal_admin_get_payment_post_for_detail( $id ) ) {
		return mankai_app_fail( 'not_found', __( 'Unable to load this payment.', 'mankai-crm' ) );
	}
	// One refund of a payment at a time: the version check and the gateway call run under the payment's own lock,
	// so two tabs (two request ids) cannot both pass the check and both refund.
	$lock = 'mankai_app_refund_' . $id;
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( $lock, 180 ) ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_payment_detail( $id ) ) );
	}
	try {
		return mankai_app_payments_refund_locked( $id, $args );
	} finally {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * A refund, under the payment's lock (mankai_app_payments_op_refund()). Once the gateway has been called, its
 * answer is final for this request id: a failure then answers `server` with the gateway's words, which the dispatcher
 * keeps for the request id and the browser does not drop it, so a retry gets that answer and never a second call
 * with a new idempotency key (writes.php). Before the call, a refusal is `invalid` or `conflict` as usual.
 *
 * @param int                 $id   Payment ID.
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<string,mixed>
 */
function mankai_app_payments_refund_locked( $id, array $args ) {
	$gateway = (string) ( $args['gateway'] ?? '' );
	$refused = mankai_app_payments_refund_refusal( $id, $gateway, $args );
	if ( null !== $refused ) {
		return $refused;
	}
	$cap    = mankai_app_payment_refund_cap( $id, $gateway );
	$cents  = 'paypal' === $gateway ? $cap['cap'] : (int) round( mankai_portal_to_float( (string) ( $args['amount'] ?? '' ) ) * $cap['scale']['divisor'] );
	$failed = __( 'Refund failed.', 'mankai-crm' );
	if ( $cents < 1 || $cents > $cap['cap'] ) {
		return mankai_app_fail( 'invalid', $failed, array( 'amount' => $failed ) );
	}
	$key = (string) $args['request_id'];
	$out = 'stripe' === $gateway
		? mankai_portal_stripe_refunds_process( $id, $cents, 'cp_refund_' . $key, get_current_user_id() )
		: mankai_portal_paypal_refunds_process( $id, $cents, 'cp_pp_ref_' . $key, get_current_user_id() );
	if ( $out instanceof WP_Error ) {
		$message = 'stripe' === $gateway ? mankai_portal_stripe_refunds_safe_admin_message( $out ) : mankai_portal_paypal_refunds_safe_admin_message( $out );
		/* translators: 1: why the refund failed, a sentence; 2: what to do next, a sentence */
		return mankai_app_fail( 'server', sprintf( _x( '%1$s %2$s', 'a refund failure, then what to do next', 'mankai-crm' ), $message, __( 'Reload the page to see where the refund stands before trying again.', 'mankai-crm' ) ) );
	}
	return mankai_app_ok(
		mankai_app_shape_payment_detail( $id ),
		array(
			'version' => mankai_app_payment_version( $id ),
			'notice'  => __( 'Refund applied.', 'mankai-crm' ),
		)
	);
}

/**
 * Why a refund request cannot go on, before any amount is read: a gateway that is not offered for this payment, a
 * missing version, or a payment that changed since its dialog was drawn.
 *
 * @param int                 $id      Payment post ID.
 * @param string              $gateway The gateway asked for.
 * @param array<string,mixed> $args    The operation's arguments (`version`).
 * @return array<string,mixed>|null The refusal, or null.
 */
function mankai_app_payments_refund_refusal( $id, $gateway, array $args ) {
	if ( ! in_array( $gateway, array( 'stripe', 'paypal' ), true ) || mankai_app_payment_refund_cap( $id, $gateway )['cap'] < 1 ) {
		$failed = __( 'Refund failed.', 'mankai-crm' );
		return mankai_app_fail( 'invalid', $failed, array( 'gateway' => $failed ) );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_payment_version( $id ) !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_payment_detail( $id ) ) );
	}
	return null;
}

/**
 * The details dialog's and the refund forms' words.
 *
 * @return array<string,string>
 */
function mankai_app_payment_detail_words() {
	return array(
		'detail_error'        => __( 'Unable to load this payment.', 'mankai-crm' ),
		'refund_amount'       => __( 'Amount to refund', 'mankai-crm' ),
		'refund_stripe'       => __( 'Refund via Stripe', 'mankai-crm' ),
		'refund_paypal'       => __( 'Refund via PayPal', 'mankai-crm' ),
		'refund_working'      => __( 'Processing…', 'mankai-crm' ),
		'refund_failed'       => __( 'Refund failed.', 'mankai-crm' ),
		'refund_done_title'   => __( 'Refund processed', 'mankai-crm' ),
		'refund_failed_title' => __( 'Refund failed', 'mankai-crm' ),
		'refund_try_again'    => __( 'Try again or contact support.', 'mankai-crm' ),
		'refund_stripe_title' => __( 'Refund via Stripe', 'mankai-crm' ),
		'refund_stripe_ask'   => __( 'Process this refund through Stripe? This cannot be undone.', 'mankai-crm' ),
		'refund_paypal_title' => __( 'Refund via PayPal', 'mankai-crm' ),
		'refund_paypal_ask'   => __( 'Refund the full amount through PayPal? This cannot be undone.', 'mankai-crm' ),
		'refund_confirm'      => __( 'Process refund', 'mankai-crm' ),
		'refund_cancel'       => __( 'Cancel', 'mankai-crm' ),
	);
}

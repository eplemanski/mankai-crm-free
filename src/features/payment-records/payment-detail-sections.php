<?php
/**
 * The payment detail modal's sections (mankai_portal_admin_render_payment_detail_html(), ajax.php), in the order it
 * prints them: the summary (the amount with its status and method, then the facts list), the Stripe refunds and
 * the Stripe refund form, then the PayPal refunds and the PayPal refund form. Moved unchanged out of
 * mankai_portal_admin_render_payment_detail_html() (sweep 5), which now calls these in order.
 *
 * Loaded from ajax.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the summary: the amount with its status and method, then the facts list (sales tax, type, paid, created,
 * client, source, the record it was detached from, the transaction ID and the PayPal order ID).
 *
 * @param int                  $payment_id Payment post ID.
 * @param array<string, mixed> $facts      The payment's facts (mankai_portal_admin_payment_detail_facts()).
 * @return void
 */
function mankai_portal_admin_payment_detail_echo_summary( $payment_id, array $facts ) {
	$amount          = $facts['amount'];
	$currency        = $facts['currency'];
	$pst_disp        = $facts['pst_disp'];
	$method          = $facts['method'];
	$method_disp     = $facts['method_disp'];
	$ptype_disp      = $facts['ptype_disp'];
	$paid_display    = $facts['paid_display'];
	$post_local      = $facts['post_local'];
	$client_name     = $facts['client_name'];
	$source_html     = $facts['source_html'];
	$orphaned_from   = $facts['orphaned_from'];
	$gateway_txn     = $facts['gateway_txn'];
	$paypal_oid      = $facts['paypal_oid'];
	$sales_tax_alloc = $facts['sales_tax_alloc'];

	echo '<div class="cp-pay-detail-hero">';
	echo '<div class="cp-pay-detail-hero__amount">' . wp_kses_post( mankai_portal_format_money( $amount, $currency ) ) . '</div>';
	echo '<div class="cp-pay-detail-hero__meta">';
	echo '<span class="cp-pay-detail-hero__status">' . esc_html( $pst_disp ) . '</span>';
	if ( $method_disp && '-' !== $method_disp ) {
		echo '<span class="cp-pay-detail-hero__sep" aria-hidden="true">·</span>';
		echo '<span class="cp-pay-detail-hero__method">' . esc_html( $method_disp ) . '</span>';
	}
	echo '</div>';
	echo '</div>';

	echo '<dl class="cp-pay-detail-dl">' . wp_kses_post( mankai_portal_payment_tip_mismatch_row_html( $payment_id ) );
	echo '<dt>' . esc_html__( 'Sales tax', 'mankai-crm' ) . '</dt><dd>' . wp_kses_post( mankai_portal_format_money( $sales_tax_alloc, $currency ) ) . '</dd>';
	echo '<dt>' . esc_html__( 'Type', 'mankai-crm' ) . '</dt><dd>' . esc_html( $ptype_disp ) . '</dd>';
	echo '<dt>' . esc_html__( 'Paid at', 'mankai-crm' ) . '</dt><dd>' . esc_html( $paid_display ) . '</dd>';
	echo '<dt>' . esc_html__( 'Created', 'mankai-crm' ) . '</dt><dd>' . esc_html( $post_local ? $post_local : '-' ) . '</dd>';
	echo '<dt>' . esc_html__( 'Client', 'mankai-crm' ) . '</dt><dd>' . esc_html( $client_name ) . '</dd>';
	echo '<dt>' . esc_html__( 'Source', 'mankai-crm' ) . '</dt><dd>' . $source_html . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in mankai_portal_admin_payment_detail_source_html().
	if ( $orphaned_from ) {
		echo '<dt>' . esc_html__( 'Detached from', 'mankai-crm' ) . '</dt><dd>' . esc_html(
			sprintf(
				/* translators: %d: post ID of the deleted session, project or invoice the payment was linked to. */
				__( 'Deleted record #%d', 'mankai-crm' ),
				$orphaned_from
			)
		) . '</dd>';
	}
	if ( $gateway_txn ) {
		mankai_portal_admin_payment_detail_echo_transaction_id( $payment_id, $gateway_txn, $method );
	}
	if ( $paypal_oid ) {
		echo '<dt>' . esc_html__( 'PayPal order ID', 'mankai-crm' ) . '</dt><dd><code class="cp-pay-detail-code">' . esc_html( $paypal_oid ) . '</code></dd>';
	}
	echo '</dl>';
}

/**
 * Prints the Transaction ID row: the gateway's ID, with a link to the payment in the Stripe or PayPal dashboard
 * when there is one.
 *
 * @param int    $payment_id  Payment post ID.
 * @param string $gateway_txn Gateway transaction ID.
 * @param string $method      Payment method, the gateway when the payment has no gateway_provider.
 * @return void
 */
function mankai_portal_admin_payment_detail_echo_transaction_id( $payment_id, $gateway_txn, $method ) {
	echo '<dt>' . esc_html__( 'Transaction ID', 'mankai-crm' ) . '</dt><dd><code class="cp-pay-detail-code">' . esc_html( $gateway_txn ) . '</code>';
	$dash_gw = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_gateway_provider', true ) );
	if ( '' === $dash_gw ) {
		$dash_gw = sanitize_key( $method );
	}
	$dash_url = mankai_portal_gateway_payment_dashboard_url( $dash_gw, $gateway_txn );
	if ( $dash_url ) {
		$dash_lbl = ( 'paypal' === $dash_gw )
			? __( 'Open in PayPal', 'mankai-crm' )
			: __( 'Open in Stripe', 'mankai-crm' );
		echo ' <a href="' . esc_url( $dash_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $dash_lbl ) . '</a>';
	}
	echo '</dd>';
}

/**
 * Prints the Stripe refunds made on the payment: each one's amount, date, refund ID and who issued it.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $currency   Display currency.
 * @return void
 */
function mankai_portal_admin_payment_detail_echo_stripe_refund_log( $payment_id, $currency ) {
	if ( function_exists( 'mankai_portal_stripe_refunds_get_log' ) ) {
		$refund_log = mankai_portal_stripe_refunds_get_log( $payment_id );
		if ( ! empty( $refund_log ) && is_array( $refund_log ) ) {
			echo '<div class="cp-pay-detail-refunds">';
			echo '<p class="cp-pay-detail-refunds__title">' . esc_html__( 'Stripe refunds', 'mankai-crm' ) . '</p>';
			echo '<ul class="cp-pay-detail-refunds__list">';
			foreach ( $refund_log as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$ramt  = isset( $row['amount'] ) ? mankai_portal_to_float( $row['amount'] ) : 0.0;
				$rwhen = isset( $row['date'] ) ? sanitize_text_field( (string) $row['date'] ) : '';
				$rid   = isset( $row['stripe_refund_id'] ) ? sanitize_text_field( (string) $row['stripe_refund_id'] ) : '';
				$ruid  = isset( $row['user_id'] ) ? absint( $row['user_id'] ) : 0;
				$actor = $ruid ? get_userdata( $ruid ) : null;
				$an    = $actor ? (string) $actor->display_name : __( 'Staff', 'mankai-crm' );
				echo '<li>';
				echo wp_kses_post( mankai_portal_format_money( $ramt, $currency ) );
				if ( $rwhen ) {
					echo ' - ' . esc_html( $rwhen );
				}
				if ( $rid ) {
					echo ' - ' . esc_html( $rid );
				}
				echo ' - ' . esc_html(
					sprintf(
						/* translators: %s: display name of admin who issued refund */
						__( 'By %s', 'mankai-crm' ),
						$an
					)
				);
				echo '</li>';
			}
			echo '</ul></div>';
		}
	}
}

/**
 * Prints the Stripe refund form (admins only) when the payment can be refunded through Stripe: the refundable
 * balance, and an amount field in minor units of the payment's own currency.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $currency   Display currency (it formats the balance; the scale is the refund module's).
 * @return void
 */
function mankai_portal_admin_payment_detail_echo_stripe_refund_form( $payment_id, $currency ) {
	$refundable_cents = function_exists( 'mankai_portal_stripe_refunds_get_refundable_cents' )
		? mankai_portal_stripe_refunds_get_refundable_cents( $payment_id )
		: 0;
	$show_refund_form = function_exists( 'mankai_portal_stripe_refunds_payment_eligible' )
		&& mankai_portal_stripe_refunds_payment_eligible( $payment_id )
		&& $refundable_cents > 0;

	if ( $show_refund_form ) {
		$idemp = function_exists( 'mankai_portal_stripe_refunds_generate_idempotency_key' )
			? mankai_portal_stripe_refunds_generate_idempotency_key()
			: '';
		// Scale the cap by the currency it was computed in, not by a hardcoded 100.
		// {@see mankai_portal_admin_refund_minor_unit_scale()} for why this re-reads the
		// refund module's own currency instead of the display $currency above.
		$refund_currency = function_exists( 'mankai_portal_stripe_refunds_get_payment_currency' )
			? (string) mankai_portal_stripe_refunds_get_payment_currency( $payment_id )
			: '';
		$refund_scale    = mankai_portal_admin_refund_minor_unit_scale( $refund_currency );
		$max_dollars     = round( $refundable_cents / $refund_scale['divisor'], $refund_scale['decimals'] );

		echo '<div class="cp-pay-detail-refund-box">';
		echo '<p class="cp-pay-detail-refunds__title">' . esc_html__( 'Issue Stripe refund', 'mankai-crm' ) . '</p>';
		echo '<p class="description cp-pay-detail-refund-hint">';
		echo esc_html(
			sprintf(
				/* translators: %s: formatted max refundable amount */
				__( 'Refundable balance: %s (admin only; not shown to clients).', 'mankai-crm' ),
				wp_strip_all_tags( mankai_portal_format_money( $max_dollars, $currency ) )
			)
		);
		echo '</p>';
		// data-cp-minor-decimals is how admin-payment-detail.js learns the scale of
		// data-cp-max-cents; without it the script multiplied the typed amount by a
		// hardcoded 100 to get back to minor units.
		echo '<form id="cp-stripe-refund-form" class="cp-stripe-refund-form" data-cp-payment-id="' . esc_attr( (string) $payment_id ) . '" data-cp-max-cents="' . esc_attr( (string) $refundable_cents ) . '" data-cp-minor-decimals="' . esc_attr( (string) $refund_scale['decimals'] ) . '">';
		echo '<input type="hidden" name="cp_stripe_refund_idempotency" value="' . esc_attr( $idemp ) . '" autocomplete="off" />';
		echo '<label for="cp-stripe-refund-amount">' . esc_html__( 'Amount to refund', 'mankai-crm' ) . '</label>';
		// min/step are one minor unit of the payment's own currency: "0.01" as before
		// for a 2-decimal currency, "1" for JPY - a yen field must not offer ¥0.01.
		echo '<input type="number" id="cp-stripe-refund-amount" name="amount" min="' . esc_attr( $refund_scale['step'] ) . '" step="' . esc_attr( $refund_scale['step'] ) . '" max="' . esc_attr( (string) $max_dollars ) . '" value="' . esc_attr( (string) $max_dollars ) . '" required />';
		echo '<div class="cp-pay-detail-refund-actions">';
		echo '<button type="submit" class="crm-btn crm-btn--primary crm-btn--sm">' . esc_html__( 'Refund via Stripe', 'mankai-crm' ) . '</button>';
		echo '</div>';
		echo '<p class="cp-pay-detail-refund-msg" id="cp-stripe-refund-msg" hidden></p>';
		echo '</form>';
		echo '</div>';
	}
}

/**
 * Prints the PayPal refunds made on the payment: each one's amount, date, refund ID and who issued it.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $currency   Display currency.
 * @return void
 */
function mankai_portal_admin_payment_detail_echo_paypal_refund_log( $payment_id, $currency ) {
	if ( function_exists( 'mankai_portal_paypal_refunds_get_log' ) ) {
		$paypal_refund_log = mankai_portal_paypal_refunds_get_log( $payment_id );
		if ( ! empty( $paypal_refund_log ) && is_array( $paypal_refund_log ) ) {
			echo '<div class="cp-pay-detail-refunds">';
			echo '<p class="cp-pay-detail-refunds__title">' . esc_html__( 'PayPal refunds', 'mankai-crm' ) . '</p>';
			echo '<ul class="cp-pay-detail-refunds__list">';
			foreach ( $paypal_refund_log as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$ramt  = isset( $row['amount'] ) ? mankai_portal_to_float( $row['amount'] ) : 0.0;
				$rwhen = isset( $row['date'] ) ? sanitize_text_field( (string) $row['date'] ) : '';
				$rid   = isset( $row['paypal_refund_id'] ) ? sanitize_text_field( (string) $row['paypal_refund_id'] ) : '';
				$ruid  = isset( $row['user_id'] ) ? absint( $row['user_id'] ) : 0;
				$actor = $ruid ? get_userdata( $ruid ) : null;
				$an    = $actor ? (string) $actor->display_name : __( 'Staff', 'mankai-crm' );
				echo '<li>';
				echo wp_kses_post( mankai_portal_format_money( $ramt, $currency ) );
				if ( $rwhen ) {
					echo ' - ' . esc_html( $rwhen );
				}
				if ( $rid ) {
					echo ' - ' . esc_html( $rid );
				}
				echo ' - ' . esc_html(
					sprintf(
						/* translators: %s: display name of admin who issued refund */
						__( 'By %s', 'mankai-crm' ),
						$an
					)
				);
				echo '</li>';
			}
			echo '</ul></div>';
		}
	}
}

/**
 * Prints the PayPal refund form (admins only) when the payment can be refunded through PayPal: the refundable
 * balance, sent to PayPal in full.
 *
 * @param int    $payment_id Payment post ID.
 * @param string $currency   Display currency (it formats the balance; the scale is the refund module's).
 * @return void
 */
function mankai_portal_admin_payment_detail_echo_paypal_refund_form( $payment_id, $currency ) {
	$pp_refundable_cents     = function_exists( 'mankai_portal_paypal_refunds_get_refundable_cents' )
		? mankai_portal_paypal_refunds_get_refundable_cents( $payment_id )
		: 0;
	$show_paypal_refund_form = function_exists( 'mankai_portal_paypal_refunds_payment_eligible' )
		&& mankai_portal_paypal_refunds_payment_eligible( $payment_id )
		&& $pp_refundable_cents > 0;

	if ( $show_paypal_refund_form ) {
		$pp_req_id = function_exists( 'mankai_portal_paypal_refunds_generate_request_id' )
			? mankai_portal_paypal_refunds_generate_request_id()
			: '';
		// Same currency-aware scale as the Stripe box above, read from PayPal's own
		// no-fallback resolver so the cap is shown at the scale it was computed in.
		$pp_refund_currency = function_exists( 'mankai_portal_paypal_refunds_get_payment_currency' )
			? (string) mankai_portal_paypal_refunds_get_payment_currency( $payment_id )
			: '';
		$pp_refund_scale    = mankai_portal_admin_refund_minor_unit_scale( $pp_refund_currency );
		$pp_max_dollars     = round( $pp_refundable_cents / $pp_refund_scale['divisor'], $pp_refund_scale['decimals'] );

		echo '<div class="cp-pay-detail-refund-box">';
		echo '<p class="cp-pay-detail-refunds__title">' . esc_html__( 'Issue PayPal refund', 'mankai-crm' ) . '</p>';
		echo '<p class="description cp-pay-detail-refund-hint">';
		echo esc_html(
			sprintf(
				/* translators: %s: formatted max refundable amount */
				__( 'Refundable balance: %s (admin only; not shown to clients).', 'mankai-crm' ),
				wp_strip_all_tags( mankai_portal_format_money( $pp_max_dollars, $currency ) )
			)
		);
		echo '</p>';
		echo '<p class="description cp-pay-detail-refund-hint cp-pay-detail-refund-hint--tight-bottom">' . esc_html__( 'The full refundable balance will be sent to PayPal.', 'mankai-crm' ) . '</p>';
		// PayPal is full-refund only, so the script posts data-cp-max-cents back
		// unscaled - but it reads the same attribute name on both forms.
		echo '<form id="cp-paypal-refund-form" class="cp-paypal-refund-form" data-cp-payment-id="' . esc_attr( (string) $payment_id ) . '" data-cp-max-cents="' . esc_attr( (string) $pp_refundable_cents ) . '" data-cp-minor-decimals="' . esc_attr( (string) $pp_refund_scale['decimals'] ) . '">';
		echo '<input type="hidden" name="cp_paypal_refund_request_id" value="' . esc_attr( $pp_req_id ) . '" autocomplete="off" />';
		echo '<div class="cp-pay-detail-refund-actions">';
		echo '<button type="submit" class="crm-btn crm-btn--danger crm-btn--sm">' . esc_html__( 'Refund via PayPal', 'mankai-crm' ) . '</button>';
		echo '</div>';
		echo '<p class="cp-pay-detail-refund-msg" id="cp-paypal-refund-msg" hidden></p>';
		echo '</form>';
		echo '</div>';
	}
}

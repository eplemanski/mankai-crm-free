<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Recording a manual payment: the admin-post handler (the phone Record payment
// sheet posts here) and its JSON twin for the quick-create modal.

/**
 * The address the Record payment form asked to come back to, when it is one on this site: the phone's
 * sheet posts the session page it was opened on (cp_mkportal_return_url).
 *
 * @return string The address, or '' when the form named none or one off this site.
 */
function mankai_portal_manual_payment_return_url() {
	$posted = isset( $_POST['cp_mkportal_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['cp_mkportal_return_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only called by the handler below, after its permission and nonce checks.
	return '' === $posted ? '' : (string) wp_validate_redirect( $posted, '' );
}

/**
 * Sends the browser on after the Record payment form, and stops. Back to the address the form came
 * from when it posted one (the phone's session page), otherwise to the Bookkeeping page when the
 * form said so, otherwise to the settings page it has always gone to. Where the browser goes is
 * all this decides: the payment itself is saved by the handler.
 *
 * @param string $notice     The cp_native_notice key that says what happened.
 * @param int    $project_id The session or invoice the payment was for; 0 for a notice that is not about one.
 * @return void
 */
function mankai_portal_manual_payment_redirect( $notice, $project_id = 0 ) {
	$notice = sanitize_key( (string) $notice );
	$return = mankai_portal_manual_payment_return_url();
	if ( '' !== $return ) {
		$location = add_query_arg( 'cp_native_notice', $notice, $return );
		if ( function_exists( 'mankai_portal_safe_redirect_nocache' ) ) {
			mankai_portal_safe_redirect_nocache( $location );
		}
		wp_safe_redirect( $location );
		exit;
	}
	if ( 'bookkeeping' === sanitize_key( (string) wp_unslash( $_POST['cp_from'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only called by the handler below, after its checks.
		wp_safe_redirect(
			function_exists( 'mankai_portal_get_admin_bookkeeping_page_url' )
				? mankai_portal_get_admin_bookkeeping_page_url( array( 'cp_native_notice' => $notice ) )
				: add_query_arg(
					array(
						'page'             => 'mankai-crm-menu-bookkeeping',
						'cp_native_notice' => $notice,
					),
					admin_url( 'admin.php' )
				)
		);
		exit;
	}
	$args = array( 'page' => 'mankai-crm-menu-settings' );
	if ( $project_id ) {
		$args['cp_project_id'] = absint( $project_id );
	}
	$args['cp_native_notice'] = $notice;
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}

/**
 * Why a manual payment cannot be recorded on this record, as a cp_native_notice key, or '' when it can.
 *
 * Sessions and invoices take payments, except a phase-billed session: its balance is the sum of its
 * phase invoices, so money recorded on the session itself counted toward nothing, the phases stayed
 * due, and the same cash could be recorded again and again. That money goes on a phase invoice.
 *
 * @param int $project_id Session or invoice post ID from the form.
 * @return string '' when the payment may be recorded here.
 */
function mankai_portal_manual_payment_target_error( $project_id ) {
	$project_id = absint( $project_id );
	$allowed    = array( MANKAI_PORTAL_SESSION_CPT );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT ) {
		$allowed[] = MANKAI_PORTAL_INVOICE_CPT;
	}
	if ( ! $project_id || ! in_array( get_post_type( $project_id ), $allowed, true ) ) {
		return 'payment_error_invalid_project';
	}
	if ( mankai_portal_project_entity_uses_milestone_billing( $project_id ) ) {
		return 'payment_error_phase_billed';
	}
	return '';
}

/**
 * Announce a saved manual payment (mankai_portal_payment_recorded), with the balance read again first.
 *
 * The form read the balance to cap the amount before the payment existed, and the ledger keeps what it
 * read for the rest of the request. Without reading it again, everything that runs on the announcement
 * saw the balance from before the payment: the invoice kept the status of one payment earlier (paid in
 * full still "open"), a paid-off session was not marked paid, and the receipt quoted the old balance.
 * Stripe and PayPal already read it again before they announce. The three staff forms (this one, the quick
 * Record payment dialog and the session's Record payment panel) announce through here, which also notes the
 * form's "Email <client> a receipt" choice before the receipt goes.
 *
 * @param int       $payment_post_id Payment post ID.
 * @param int       $project_id      Session or invoice the payment is for.
 * @param int       $owner_id        The client who paid.
 * @param bool|null $declined        Whether the form's receipt box was off; null reads it from the posted form.
 * @return void
 */
function mankai_portal_manual_payment_announce( $payment_post_id, $project_id, $owner_id, $declined = null ) {
	mankai_portal_invalidate_ledger_cache( $project_id );
	// The form's "Email <client> a receipt" box, honoured by the receipt the announcement sends (payment-receipt.php).
	if ( null !== $declined ) {
		if ( $declined ) {
			update_post_meta( absint( $payment_post_id ), '_mankai_receipt_declined', 1 );
		}
	} elseif ( function_exists( 'mankai_portal_payment_receipt_record_choice' ) ) {
		mankai_portal_payment_receipt_record_choice( $payment_post_id );
	}
	do_action( 'mankai_portal_payment_recorded', $payment_post_id, $project_id, $owner_id );
}

/**
 * Records a manual payment from the admin-post form and redirects with a notice.
 *
 * @return void Redirects with a notice and stops.
 */
function mankai_portal_handle_admin_manual_payment_native() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_die( esc_html__( 'You are not allowed to perform this action.', 'mankai-crm' ) );
	}

	check_admin_referer( 'mankai_portal_admin_manual_payment_native', 'cp_portal_admin_manual_payment_native_nonce' );

	$idem_token = sanitize_text_field( (string) wp_unslash( $_POST['cp_idempotency_token'] ?? '' ) );
	if ( '' !== $idem_token ) {
		$idem_key = 'mankai_mp_idem_' . md5( $idem_token );
		if ( get_transient( $idem_key ) ) {
			mankai_portal_manual_payment_redirect( 'payment_already_recorded' );
		}
		set_transient( $idem_key, 1, 5 * MINUTE_IN_SECONDS );
	}

	$project_id = absint( (string) wp_unslash( $_POST['project_id'] ?? '0' ) );
	$amount     = mankai_portal_to_float( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '0' ) ) );

	$entity_pt    = $project_id ? get_post_type( $project_id ) : '';
	$target_error = mankai_portal_manual_payment_target_error( $project_id );
	if ( '' !== $target_error ) {
		mankai_portal_manual_payment_redirect( $target_error, 'payment_error_invalid_project' === $target_error ? 0 : $project_id );
	}

	if ( $amount <= 0 ) {
		mankai_portal_manual_payment_redirect( 'payment_error_invalid_amount', $project_id );
	}

	$amount_was_clamped = false;
	$remaining          = mankai_portal_calc_remaining( $project_id );
	if ( $remaining > 0 && $amount > $remaining + 0.01 ) {
		$amount             = mankai_portal_round_money( $remaining );
		$amount_was_clamped = true;
	}

	$paid_at       = current_time( 'mysql' );
	$paid_at_input = sanitize_text_field( (string) wp_unslash( $_POST['paid_at'] ?? '' ) );
	if ( '' !== $paid_at_input ) {
		$dt = mankai_portal_parse_datetime_flexible( $paid_at_input, false );
		if ( $dt instanceof DateTimeInterface ) {
			$paid_at = $dt->format( 'Y-m-d H:i:s' );
		}
	}

	$method_whitelist = array( 'manual', 'paypal', 'bank_transfer', 'cash', 'check', 'other' );
	$payment_method   = sanitize_key( (string) wp_unslash( $_POST['payment_method'] ?? 'manual' ) );
	if ( ! in_array( $payment_method, $method_whitelist, true ) ) {
		$payment_method = 'manual';
	}

	$payment_note = sanitize_text_field( (string) wp_unslash( $_POST['payment_note'] ?? '' ) );
	$currency     = mankai_portal_get_currency( $project_id );
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$currency = 'USD';
	}
	$owner_id = mankai_portal_get_project_owner( $project_id );
	$type     = mankai_portal_calc_payment_type( $project_id, $amount );

	$payment_post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => mankai_i18n_payment_title( 'manual', get_the_title( $project_id ) ),
		),
		true
	);

	if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
		mankai_portal_manual_payment_redirect( 'payment_error_create_failed', $project_id );
	}

	update_post_meta( $payment_post_id, 'mankai_project_id', $project_id );
	update_post_meta( $payment_post_id, 'mankai_client_user_id', absint( $owner_id ) );
	update_post_meta( $payment_post_id, 'mankai_amount', mankai_portal_round_money( $amount ) );
	update_post_meta( $payment_post_id, 'mankai_payment_amount', mankai_portal_round_money( $amount ) );
	update_post_meta( $payment_post_id, 'mankai_currency', $currency );
	update_post_meta( $payment_post_id, 'mankai_paid_at', $paid_at );
	update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $payment_post_id, 'mankai_payment_method', $payment_method );
	update_post_meta( $payment_post_id, 'mankai_payment_type', $type );
	update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'manual' );
	update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 1 );
	if ( MANKAI_PORTAL_SESSION_CPT === $entity_pt ) {
		update_post_meta( $payment_post_id, 'mankai_payment_category', 'session' );
	}
	if ( '' !== $payment_note ) {
		update_post_meta( $payment_post_id, 'mankai_payment_note', $payment_note );
	}

	mankai_portal_manual_payment_announce( $payment_post_id, $project_id, absint( $owner_id ) );

	mankai_portal_manual_payment_redirect( $amount_was_clamped ? 'payment_added_amount_clamped' : 'payment_added', $project_id );
}

/**
 * AJAX: record a manual payment from the global quick-create modal (JSON, stay + toast).
 *
 * Mirrors {@see mankai_portal_handle_admin_manual_payment_native()} but returns JSON
 * instead of redirecting, so the shell-global modal can stay on the page. The payment itself is recorded by
 * mankai_portal_manual_payment_record(), which the browser-drawn Payment Records screen saves through too.
 */
function mankai_portal_ajax_quick_save_payment() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to record payments.', 'mankai-crm' ) ), 403 );
	}
	if ( ! check_ajax_referer( 'mankai_portal_quick_payment', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload and try again.', 'mankai-crm' ) ), 400 );
	}

	$in = array( 'receipt_declined' => mankai_portal_payment_receipt_declined_in_request() );
	foreach ( array( 'project_id', 'amount', 'paid_at', 'payment_method', 'payment_note' ) as $key ) {
		$in[ $key ] = sanitize_text_field( (string) wp_unslash( $_POST[ $key ] ?? '' ) );
	}
	$out = mankai_portal_manual_payment_record( $in );
	if ( empty( $out['ok'] ) ) {
		wp_send_json_error( array( 'message' => $out['message'] ), 'server' === $out['code'] ? 500 : 400 );
	}

	wp_send_json_success(
		array(
			'id'      => (int) $out['id'],
			'clamped' => (bool) $out['clamped'],
			'message' => $out['message'],
		)
	);
}

/**
 * A refusal of mankai_portal_manual_payment_record().
 *
 * @param string $code    `invalid` or `server`.
 * @param string $field   The input to blame, or ''.
 * @param string $message Display-ready message.
 * @return array<string,mixed>
 */
function mankai_portal_manual_payment_refusal( $code, $field, $message ) {
	return array(
		'ok'         => false,
		'code'       => (string) $code,
		'field'      => (string) $field,
		'message'    => (string) $message,
		'id'         => 0,
		'clamped'    => false,
		'project_id' => 0,
	);
}

/**
 * Record a manual payment on a session or invoice: the checks and the writes of the quick Record payment form,
 * for its AJAX handler and the browser screen's `record` operation. Callers check the nonce and
 * mankai_portal_user_can_manage_finance() first.
 *
 * @param array<string,mixed> $in project_id, amount, paid_at, payment_method, payment_note (text as typed, already
 *                                unslashed), receipt_declined (bool: the form's "Email <client> a receipt" was off).
 * @return array{ok:bool,code:string,field:string,message:string,id:int,clamped:bool,project_id:int} code '' on
 *         success, `invalid` (field names the input) or `server`.
 */
function mankai_portal_manual_payment_record( array $in ) {
	$project_id = absint( (string) ( $in['project_id'] ?? '0' ) );
	$amount     = mankai_portal_to_float( sanitize_text_field( (string) ( $in['amount'] ?? '0' ) ) );

	$entity_pt    = $project_id ? get_post_type( $project_id ) : '';
	$target_error = mankai_portal_manual_payment_target_error( $project_id );
	if ( 'payment_error_phase_billed' === $target_error ) {
		return mankai_portal_manual_payment_refusal( 'invalid', 'project_id', __( 'This session is billed in phases. Record the payment on its phase invoice instead.', 'mankai-crm' ) );
	} elseif ( '' !== $target_error ) {
		return mankai_portal_manual_payment_refusal( 'invalid', 'project_id', __( 'Please choose a valid session or invoice.', 'mankai-crm' ) );
	}
	if ( $amount <= 0 ) {
		return mankai_portal_manual_payment_refusal( 'invalid', 'amount', __( 'Please enter an amount greater than zero.', 'mankai-crm' ) );
	}

	$amount_was_clamped = false;
	$remaining          = mankai_portal_calc_remaining( $project_id );
	if ( $remaining > 0 && $amount > $remaining + 0.01 ) {
		$amount             = mankai_portal_round_money( $remaining );
		$amount_was_clamped = true;
	}

	$paid_at       = current_time( 'mysql' );
	$paid_at_input = sanitize_text_field( (string) ( $in['paid_at'] ?? '' ) );
	if ( '' !== $paid_at_input ) {
		$dt = mankai_portal_parse_datetime_flexible( $paid_at_input, false );
		if ( $dt instanceof DateTimeInterface ) {
			$paid_at = $dt->format( 'Y-m-d H:i:s' );
		}
	}

	$method_whitelist = array( 'manual', 'paypal', 'bank_transfer', 'cash', 'check', 'other' );
	$payment_method   = sanitize_key( (string) ( $in['payment_method'] ?? 'manual' ) );
	if ( ! in_array( $payment_method, $method_whitelist, true ) ) {
		$payment_method = 'manual';
	}

	$payment_note = sanitize_text_field( (string) ( $in['payment_note'] ?? '' ) );
	$currency     = mankai_portal_get_currency( $project_id );
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$currency = 'USD';
	}
	$owner_id = mankai_portal_get_project_owner( $project_id );
	$type     = mankai_portal_calc_payment_type( $project_id, $amount );
	$round    = mankai_portal_round_money( $amount );

	$payment_post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status' => 'publish',
			'post_title'  => mankai_i18n_payment_title( 'manual', get_the_title( $project_id ) ),
		),
		true
	);
	if ( is_wp_error( $payment_post_id ) || ! $payment_post_id ) {
		return mankai_portal_manual_payment_refusal( 'server', '', __( 'Could not record the payment.', 'mankai-crm' ) );
	}

	update_post_meta( $payment_post_id, 'mankai_project_id', $project_id );
	update_post_meta( $payment_post_id, 'mankai_client_user_id', absint( $owner_id ) );
	update_post_meta( $payment_post_id, 'mankai_amount', $round );
	update_post_meta( $payment_post_id, 'mankai_payment_amount', $round );
	update_post_meta( $payment_post_id, 'mankai_currency', $currency );
	update_post_meta( $payment_post_id, 'mankai_paid_at', $paid_at );
	update_post_meta( $payment_post_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $payment_post_id, 'mankai_payment_method', $payment_method );
	update_post_meta( $payment_post_id, 'mankai_payment_type', $type );
	update_post_meta( $payment_post_id, 'mankai_gateway_provider', 'manual' );
	update_post_meta( $payment_post_id, 'mankai_applies_to_project_balance', 1 );
	if ( MANKAI_PORTAL_SESSION_CPT === $entity_pt ) {
		update_post_meta( $payment_post_id, 'mankai_payment_category', 'session' );
	}
	if ( '' !== $payment_note ) {
		update_post_meta( $payment_post_id, 'mankai_payment_note', $payment_note );
	}
	mankai_portal_manual_payment_announce( $payment_post_id, $project_id, absint( $owner_id ), ! empty( $in['receipt_declined'] ) );

	return array(
		'ok'         => true,
		'code'       => '',
		'field'      => '',
		'message'    => $amount_was_clamped
			? __( 'Payment recorded (amount adjusted to the remaining balance).', 'mankai-crm' )
			: __( 'Payment recorded.', 'mankai-crm' ),
		'id'         => (int) $payment_post_id,
		'clamped'    => $amount_was_clamped,
		'project_id' => $project_id,
	);
}

/*
 * Removed (audit B4-05): cp_portal_handle_admin_save_invoice_line_items(), registered as
 * admin_post_cp_portal_admin_save_invoice_line_items in src/shell/actions.php (registration
 * removed with it). Its nonce action 'cp_portal_admin_invoice_line_items' was minted
 * nowhere, and the panel that would have carried the form rendered nothing (that stub is
 * gone too), so every request could only wp_die(). No stored invoice line items are
 * touched; the line-item helpers it called (merge, validate, editor policy, save) all keep
 * other live callers.
 */

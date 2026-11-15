<?php
/**
 * Record payment side panel (session view > Actions > Record payment, or
 * Balance due > Record a payment): which part the payment goes toward - the retainer while
 * some of it is unpaid, or the remainder - then the amount, method, date and
 * an optional note.
 *
 * The parts and what is left of each come from mankai_portal_session_payment_parts()
 * (value-summary.php), the same split the Booking details balance rows show.
 * The form posts to mankai_portal_handle_admin_record_session_payment()
 * (src/shell/actions.php), which checks the nonce and finance permission.
 * Script: assets/js/session-payment-panel.js (panel-scripts.php); CSS:
 * assets/css/surfaces/sessions-payment.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * There is no Record payment page: an old ?cp_session_payment= link on the
 * desktop CRM goes to the session with this panel open. The phone app keeps its
 * own payment screen at that address, so phones are left alone.
 *
 * @return void
 */
function mankai_portal_admin_session_payment_page_redirect() {
	if ( wp_doing_ajax() || ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link; it only redirects.
	$id   = isset( $_GET['cp_session_payment'] ) ? absint( wp_unslash( $_GET['cp_session_payment'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link; it only redirects.
	if ( $id < 1 || ! in_array( $page, array( 'mankai', 'cp-ledger-portal', 'cp-ledger-portal-sessions' ), true ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $id ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return;
	}
	wp_safe_redirect( mankai_portal_session_payment_panel_url( $id, empty( $_GET['cp_payment_error'] ) ? array() : array( 'cp_payment_error' => '1' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only passes the notice on.
	exit;
}

/**
 * A session's payment history when nothing is on file: what will show here, and the button that
 * opens the Record payment panel (for staff who may manage money).
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_payments_echo_empty( $session_id ) {
	echo '<div class="crm-empty crm-empty--ap-list" role="status">';
	echo '<span class="dashicons dashicons-money-alt crm-empty__icon-dash" aria-hidden="true"></span>';
	echo '<p class="crm-empty__title">' . esc_html__( 'No payments on file', 'mankai-crm' ) . '</p>';
	echo '<p class="crm-empty__text">' . esc_html__( 'Recorded payments for this session will appear here.', 'mankai-crm' ) . '</p>';
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() ) {
		echo '<a href="' . esc_url( mankai_portal_session_payment_panel_url( absint( $session_id ) ) ) . '" class="crm-btn crm-btn--primary crm-empty__cta">' . esc_html__( 'Record payment', 'mankai-crm' ) . '</a>';
	}
	echo '</div>';
}

/**
 * The Record payment panel.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_payment_panel( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		echo '<p class="cp-ep-panel-lede">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}
	$stored   = strtoupper( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) );
	$currency = mankai_portal_sessions_admin_effective_currency( '' !== $stored ? $stored : mankai_portal_get_default_currency() );
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$parts    = mankai_portal_session_payment_parts( $session_id );
	$statuses = mankai_portal_session_payment_part_statuses( $session_id, $currency );
	// The retainer first while some of it is unpaid; otherwise the remainder.
	$pick = ( isset( $parts['retainer'] ) && $parts['retainer']['left'] > $tol ) ? 'retainer' : 'remainder';

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--billing cp-entity-panel-embed--session-pay">';
	echo '<div class="cp-ep-billing-panel">';
	echo '<form class="cp-pu-update-shell cp-pu-update-shell--embed cp-sv-pay" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-cp-session-pay>';
	wp_nonce_field( 'mankai_portal_admin_record_session_payment', 'cp_portal_session_payment_nonce' );
	echo '<input type="hidden" name="action" value="mankai_portal_admin_record_session_payment" />';
	echo '<input type="hidden" name="session_id" value="' . esc_attr( (string) $session_id ) . '" />';
	echo '<input type="hidden" name="cp_idempotency_token" value="' . esc_attr( wp_generate_password( 32, false ) ) . '" />';

	echo '<div class="cp-sv-details cp-sv-details-edit">';
	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label" id="cp-sv-pay-toward">' . esc_html__( 'Pay toward', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-sv-pay__parts" role="radiogroup" aria-labelledby="cp-sv-pay-toward">';
	foreach ( $parts as $key => $part ) {
		mankai_portal_admin_session_render_payment_part( $key, $part, $statuses[ $key ] ?? array(), $pick === $key, $currency );
	}
	echo '</div></section>';

	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Payment', 'mankai-crm' ) . '</h3>';
	mankai_portal_admin_session_render_payment_fields( $parts[ $pick ]['left'] > $tol ? $parts[ $pick ]['left'] : 0.0, $currency );
	echo '</section>';
	mankai_portal_admin_session_render_receipt_choice( $session_id );
	echo '</div>';

	echo '<div class="cp-pu-form-actions cp-ep-panel-footer">';
	echo '<button type="submit" class="crm-btn crm-btn--primary" data-cp-busy-label="' . esc_attr__( 'Recording…', 'mankai-crm' ) . '">' . esc_html__( 'Record payment', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</form></div></div>';
}

/**
 * One part to pay toward, as a radio row: its name and state on the left, what
 * is left of it on the right. A paid retainer can't be picked; the remainder
 * always can, so a payment past the balance still has somewhere to go.
 *
 * @param string                           $key      'retainer' or 'remainder'.
 * @param array{amount:float, left:float}  $part     From mankai_portal_session_payment_parts().
 * @param array{label?:string, late?:bool} $status   From mankai_portal_session_payment_part_statuses().
 * @param bool                             $checked  Whether this part starts picked.
 * @param string                           $currency Currency code.
 * @return void
 */
function mankai_portal_admin_session_render_payment_part( $key, array $part, array $status, $checked, $currency ) {
	$tol    = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$open   = $part['left'] > $tol;
	$locked = 'retainer' === $key && ! $open;
	$money  = static function ( $amount ) use ( $currency ) {
		return mankai_portal_session_format_workspace_money( $amount, $currency );
	};

	echo '<label class="cp-sv-pay__part' . ( $open ? '' : ' cp-sv-pay__part--paid' ) . '">';
	echo '<input class="cp-sv-pay__radio" type="radio" name="payment_category" value="' . esc_attr( $key ) . '" data-cp-left="' . esc_attr( $open ? number_format( $part['left'], 2, '.', '' ) : '' ) . '"' . checked( $checked, true, false ) . disabled( $locked, true, false ) . ' />';
	echo '<span class="cp-sv-pay__part-text">';
	echo '<span class="cp-sv-pay__part-title">' . esc_html( 'retainer' === $key ? __( 'Retainer', 'mankai-crm' ) : __( 'Remainder', 'mankai-crm' ) ) . '</span>';
	if ( ! empty( $status['label'] ) ) {
		echo '<span class="cp-sv-pay__part-status' . ( ! empty( $status['late'] ) ? ' cp-sv-pay__part-status--late' : '' ) . '">' . esc_html( $status['label'] ) . '</span>';
	}
	echo '</span>';
	/* translators: %s: money still to pay, e.g. "$40.00" */
	echo '<span class="cp-sv-pay__part-amount">' . esc_html( $open ? sprintf( __( '%s left', 'mankai-crm' ), $money( $part['left'] ) ) : $money( $part['amount'] ) ) . '</span>';
	echo '</label>';
}

/**
 * Amount (in the session's currency) and method side by side, then the date
 * and an optional note.
 *
 * @param float  $amount   Amount to start with (what is left of the picked part); 0 for none.
 * @param string $currency Currency code.
 * @return void
 */
function mankai_portal_admin_session_render_payment_fields( $amount, $currency ) {
	$methods = array(
		'cash'          => __( 'Cash', 'mankai-crm' ),
		'check'         => __( 'Check', 'mankai-crm' ),
		'card'          => __( 'Card', 'mankai-crm' ),
		'bank_transfer' => __( 'Bank transfer', 'mankai-crm' ),
		'paypal'        => __( 'PayPal', 'mankai-crm' ),
		'other'         => __( 'Other', 'mankai-crm' ),
	);

	echo '<div class="cp-sv-details-edit__row">';
	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="cp-ep-field__label" for="cp-sv-pay-amount">' . esc_html__( 'Amount', 'mankai-crm' ) . '</label>';
	mankai_portal_admin_session_render_money_input(
		'cp-sv-pay-amount',
		'amount',
		$amount > 0 ? number_format( $amount, 2, '.', '' ) : '',
		$currency,
		array(
			'min'      => '0.01',
			'required' => 'required',
		)
	);
	echo '</div>';
	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="cp-ep-field__label" for="cp-sv-pay-method">' . esc_html__( 'Method', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-sv-pay-method" class="cp-ep-input" name="payment_method">';
	foreach ( $methods as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
	}
	echo '</select></div>';
	echo '</div>';

	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="cp-ep-field__label" for="cp-sv-pay-date">' . esc_html__( 'Date', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-sv-pay-date" class="cp-ep-input" type="datetime-local" name="paid_at" value="' . esc_attr( wp_date( 'Y-m-d\TH:i' ) ) . '" />';
	echo '</div>';

	echo '<div class="cp-sv-details-edit__field">';
	echo '<label class="cp-ep-field__label" for="cp-sv-pay-note">' . esc_html__( 'Note', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-sv-pay-note" class="cp-ep-input cp-ep-textarea" name="payment_note" rows="2" placeholder="' . esc_attr__( 'Optional', 'mankai-crm' ) . '"></textarea>';
	echo '</div>';
}

/**
 * "Email <client> a receipt", on until it is turned off: the receipt is a choice made here, not a side effect of
 * recording the payment (src/features/email-events/payment-receipt.php reads send_receipt). Nothing shows when
 * no receipt would go (the email is off, or the client has no address).
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_receipt_choice( $session_id ) {
	$to = function_exists( 'mankai_portal_payment_receipt_recipient_name' ) ? mankai_portal_payment_receipt_recipient_name( $session_id ) : '';
	if ( '' === $to ) {
		return;
	}
	echo '<section class="cp-sv-details__group">';
	// The hidden 0 comes first, so an unticked switch posts 0 and a ticked one posts 1.
	echo '<input type="hidden" name="send_receipt" value="0" />';
	/* translators: %s: the client's name */
	echo '<label class="crm-switch"><span class="crm-switch__text">' . esc_html( sprintf( __( 'Email %s a receipt', 'mankai-crm' ), $to ) ) . '</span>';
	echo '<input class="crm-switch__input" type="checkbox" role="switch" name="send_receipt" value="1" checked />';
	echo '<span class="crm-switch__track" aria-hidden="true"></span></label>';
	echo '</section>';
}

/**
 * Each part's state in the Booking details balance rows' own words ("Due now",
 * "Due Sep 30", "Paid Sep 15"), so the panel says what the page says.
 *
 * @param int    $session_id Session post ID.
 * @param string $currency   Currency code.
 * @return array<string, array{label:string, late:bool}> Keyed 'retainer' / 'remainder'.
 */
function mankai_portal_session_payment_part_statuses( $session_id, $currency ) {
	if ( ! function_exists( 'mankai_portal_session_booking_balance_rows' ) ) {
		return array();
	}
	$facts = mankai_portal_session_workspace_payment_facts( $session_id );
	$rows  = mankai_portal_session_booking_balance_rows(
		$session_id,
		array(
			'currency'         => $currency,
			'retainer_display' => function_exists( 'mankai_portal_retainer_with_sales_tax' ) ? (float) mankai_portal_retainer_with_sales_tax( $session_id, (float) $facts['retainer'] ) : (float) $facts['retainer'],
		)
	);
	$out   = array();
	foreach ( $rows as $row ) {
		$key = (string) ( $row['key'] ?? '' );
		if ( 'retainer' === $key || 'remainder' === $key ) {
			$out[ $key ] = array(
				'label' => (string) ( $row['status_label'] ?? '' ),
				'late'  => false !== strpos( (string) ( $row['status_class'] ?? '' ), 'danger' ),
			);
		}
	}
	return $out;
}

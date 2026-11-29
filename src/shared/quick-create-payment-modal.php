<?php
/**
 * Shell-global "Record payment" form (centered, AJAX stay + toast).
 *
 * It is the form for ONE session or invoice, chosen before it opens: Record a payment (who paid, what it
 * is for: src/features/payment-records/payment-chooser-dialog.php) fills it in, and so does the invoice
 * page's Record payment, which names its invoice in `data-cp-ws-payment-prefill` on its
 * `[data-cp-open-quick-payment]` trigger. There is no list of every session and invoice to pick from.
 * It records a manual payment through `wp_ajax_mankai_portal_quick_save_payment` and stays on the current
 * page with a toast.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echo the global Record payment form once per request.
 */
function mankai_render_quick_create_payment_modal() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return;
	}
	if ( ! mankai_portal_print_once( 'quick-create-payment' ) ) {
		return;
	}

	$methods = array(
		'manual'        => __( 'Manual', 'mankai-crm' ),
		'cash'          => __( 'Cash', 'mankai-crm' ),
		'check'         => __( 'Check', 'mankai-crm' ),
		'bank_transfer' => __( 'Bank transfer', 'mankai-crm' ),
		'paypal'        => __( 'PayPal', 'mankai-crm' ),
		'other'         => __( 'Other', 'mankai-crm' ),
	);

	$today = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$nonce = wp_create_nonce( 'mankai_portal_quick_payment' );
	?>
	<div class="cp-qc-overlay cp-shell-overlay" id="cp-qc-payment-overlay" data-cp-quick-create aria-hidden="true"<?php mankai_portal_print_attrs( mankai_portal_unsaved_guard_panel_attrs( '[data-cp-qc-close]', '#cp-qc-payment-overlay' ) ); ?>>
		<div class="cp-qc-modal cp-shell-popup cp-shell-popup--dialog" role="dialog" aria-modal="true" aria-labelledby="cp-qc-payment-title">
			<div class="cp-qc-modal__hdr cp-shell-popup__header">
				<h2 class="cp-qc-modal__title cp-shell-popup__title" id="cp-qc-payment-title"><?php esc_html_e( 'Record payment', 'mankai-crm' ); ?></h2>
				<button type="button" class="cp-qc-modal__close cp-shell-popup__close" data-cp-qc-close aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-qc-modal__body cp-shell-popup__body">
				<div class="cp-qc-error" id="cp-qc-payment-error" role="alert" hidden></div>
				<form id="cp-qc-payment-form" class="cp-qc-pay-form">
					<input type="hidden" name="project_id" id="cp-qc-payment-entity" value="" />
					<div class="crm-field">
						<span class="crm-field__label"><?php esc_html_e( 'Payment for', 'mankai-crm' ); ?></span>
						<div class="cp-qc-for">
							<span class="cp-qc-for__text">
								<span class="cp-qc-for__title" id="cp-qc-payment-for-title"></span>
								<span class="cp-qc-for__sub" id="cp-qc-payment-for-sub"></span>
							</span>
							<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-qc-for__change" id="cp-qc-payment-change" hidden><?php esc_html_e( 'Change', 'mankai-crm' ); ?></button>
						</div>
					</div>
					<div class="cp-qc-pay-form__row">
						<div class="crm-field">
							<label class="crm-field__label" for="cp-qc-payment-amount"><?php esc_html_e( 'Amount', 'mankai-crm' ); ?> <span class="cp-qc-field__req" aria-hidden="true">*</span></label>
							<div class="cp-qc-amount">
								<input class="crm-field__input" type="number" step="0.01" min="0" id="cp-qc-payment-amount" name="amount" required placeholder="0.00" />
								<button type="button" class="cp-qc-amount__fill" id="cp-qc-payment-fill" hidden><?php esc_html_e( 'Full amount', 'mankai-crm' ); ?></button>
							</div>
						</div>
						<div class="crm-field">
							<label class="crm-field__label" for="cp-qc-payment-date"><?php esc_html_e( 'Date', 'mankai-crm' ); ?></label>
							<input class="crm-field__input" type="date" id="cp-qc-payment-date" name="paid_at" value="<?php echo esc_attr( $today ); ?>" />
						</div>
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-qc-payment-method"><?php esc_html_e( 'Method', 'mankai-crm' ); ?></label>
						<select class="crm-field__select" id="cp-qc-payment-method" name="payment_method">
							<?php foreach ( $methods as $m_slug => $m_label ) : ?>
								<option value="<?php echo esc_attr( $m_slug ); ?>"><?php echo esc_html( $m_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="crm-field">
						<label class="crm-field__label" for="cp-qc-payment-note"><?php esc_html_e( 'Note', 'mankai-crm' ); ?></label>
						<input class="crm-field__input" type="text" id="cp-qc-payment-note" name="payment_note" maxlength="200" placeholder="<?php echo esc_attr__( 'Optional: a reference, memo or check number', 'mankai-crm' ); ?>" />
					</div>
					<?php // "Email <client> a receipt", on until turned off; shown (and posted) only when a receipt would go (payment-receipt.php). Not a .crm-field: that kit draws its label as a block, which hides the switch. ?>
					<div id="cp-qc-payment-receipt" hidden>
						<input type="hidden" name="send_receipt" value="0" disabled />
						<label class="crm-switch">
							<span class="crm-switch__text" id="cp-qc-payment-receipt-text"></span>
							<input class="crm-switch__input" type="checkbox" role="switch" name="send_receipt" value="1" checked disabled />
							<span class="crm-switch__track" aria-hidden="true"></span>
						</label>
					</div>
				</form>
			</div>
			<div class="cp-qc-modal__ft cp-shell-popup__footer">
				<button type="button" class="crm-btn crm-btn--secondary" data-cp-qc-close><?php esc_html_e( 'Cancel', 'mankai-crm' ); ?></button>
				<button type="button" class="crm-btn crm-btn--success" id="cp-qc-payment-submit"><?php esc_html_e( 'Record payment', 'mankai-crm' ); ?></button>
			</div>
		</div>
	</div>
	<?php
	mankai_render_quick_create_payment_script( $nonce, $today );
}

/**
 * The Record payment form's script and its data (window.mankaiQcPayment).
 *
 * @param string $nonce The form's save nonce.
 * @param string $today Today on the site's clock (Y-m-d).
 * @return void
 */
function mankai_render_quick_create_payment_script( $nonce, $today ) {
	mankai_portal_print_script_file(
		'mankai-quick-create-payment',
		'assets/js/quick-create-payment.js',
		array(
			'mankaiQcPayment' => array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => $nonce,
				'lookupNonce' => wp_create_nonce( 'mankai_portal_payment_chooser' ),
				'today'       => $today,
				'i18n'        => array(
					'titleDone'     => __( 'Done', 'mankai-crm' ),
					'titleError'    => __( 'Error', 'mankai-crm' ),
					'recorded'      => __( 'Payment recorded.', 'mankai-crm' ),
					'needEntity'    => __( 'Choose the session or invoice this payment is for.', 'mankai-crm' ),
					'needAmount'    => __( 'Please enter an amount greater than zero.', 'mankai-crm' ),
					'loadingItem'   => __( 'Loading…', 'mankai-crm' ),
					'loadFailed'    => __( 'That session or invoice could not be loaded. Close this and try again.', 'mankai-crm' ),
					'requestFailed' => __( 'Request failed.', 'mankai-crm' ),
					/* translators: %s: the client's name */
					'receiptTo'     => __( 'Email %s a receipt', 'mankai-crm' ),
				),
			),
		)
	);
}

<?php
/**
 * The booking wizard's payment step, split out of mankai_fb_render_form() (booking-form.php): the order
 * summary, the coupon and gift-card codes, and the pay panel the gateway draws into.
 *
 * Each function prints its part byte for byte as the one template in mankai_fb_render_form() did, whitespace
 * included: a <?php tag that sits flush left does so because an indent before it would be printed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/booking-pay-summary.php';

/**
 * The payment step, when checkout takes a payment: its HTML comment, then the step.
 *
 * @param bool                $bf_payment_step Whether checkout takes a payment.
 * @param array<string,mixed> $settings        Form settings.
 * @param array<string,mixed> $context         Render context (context_label).
 * @param string              $active_gw       Active gateway: stripe or paypal.
 * @return void
 */
function mankai_fb_render_form_payment_step( $bf_payment_step, array $settings, array $context, $active_gw ) {
	?>

		<!-- Payment step (if enabled) -->
		<?php if ( ! empty( $bf_payment_step ) ) : ?>
		<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- the two tabs before this tag are printed.

			/*
			 * Checkout, laid out like the client portal's invoice pay page: the order
			 * runs flat down the left of the form column (no box, no white plate -
			 * hairline rows straight on the stage, the way the invoice prints its
			 * Description/Amount block), and everything you act on - the amount, the
			 * pay control, the coupon and gift-card fields - lives in the gradient
			 * panel on the right, adapted from .cp-iv-panel in
			 * assets/css/portal-invoice-view.css. On desktop that panel is stretched
			 * to the full height of the step by the flex chain below.
			 *
			 * Every id and toggle the inline script drives is unchanged: it still
			 * writes amounts into #cp-bf-original-amount / #cp-bf-final-amount, flips
			 * whole rows with style.display, inserts the gift-card row directly before
			 * #cp-bf-row-total (so every row stays a direct child of
			 * #cp-bf-payment-summary) and mounts the gateway into
			 * #cp-bf-paypal-container. The panel's big figure is a MIRROR
			 * (#cp-bf-panel-amount), fed from #cp-bf-final-amount by
			 * updatePaymentSummary() - the id is never duplicated.
			 *
			 * Styling lives in assets/css/portal-booking-app-payment.css, scoped to
			 * .mk-ba, so the inline [booking_form] shortcode keeps the look it has.
			 */
			$pay = mankai_fb_render_form_payment_values( $settings, $active_gw, (string) ( $context['session_type_key'] ?? '' ) );
			mankai_fb_render_form_payment_summary( $settings, $context, $pay );
			mankai_fb_render_form_payment_codes();
			mankai_fb_render_form_payment_panel( $pay );
		?>

			</div>
			</div>

			<div class="cp-bf-nav">
				<button type="button" class="cp-bf-btn cp-bf-btn--ghost cp-bf-prev">&larr; <?php esc_html_e( 'Back', 'mankai-crm' ); ?></button>
				<div></div>
			</div>
		</div>
		<?php endif; ?>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * What the payment step prints besides the settings: the currency and its symbol, the sales tax label, today's
 * charge before its tax, that tax and the amount due today, the balance due before the session (with its tax,
 * mankai_portal_booking_pay_summary()), and the gateway's mark and name. An inquiry form's fee has no session
 * behind it: its one row is the fee.
 *
 * @param array<string,mixed> $settings  Form settings.
 * @param string              $active_gw Active gateway: stripe or paypal.
 * @param string              $type_key  Session type key; empty for an inquiry form.
 * @return array<string,mixed>
 */
function mankai_fb_render_form_payment_values( array $settings, $active_gw, $type_key = '' ) {
	$_bf_disp_curr = $settings['payment_currency'] ?? mankai_portal_get_default_currency();
	$_bf_disp_sym  = mankai_portal_get_currency_symbol( $_bf_disp_curr );
	$_bf_tax_label = mankai_portal_get_sales_tax_label();
	$_bf_pay_amt_0 = (float) ( $settings['payment_amount'] ?? 0 );

	$_bf_sum = '' !== (string) $type_key ? mankai_portal_booking_pay_summary_for_settings( $settings, $type_key ) : array(
		'today_pre' => $_bf_pay_amt_0,
		'today_tax' => 0.0,
		'balance'   => 0.0,
	);

	// Locally vendored brand marks (assets/img/integrations/) - nothing is
	// fetched from a processor's CDN, the same rule the Settings cards follow.
	$_bf_gw_stripe = ( 'stripe' === $active_gw );
	$_bf_gw_brand  = $_bf_gw_stripe ? 'Stripe' : 'PayPal';
	$_bf_gw_mark   = ( defined( 'MANKAI_PORTAL_URL' ) ? trailingslashit( MANKAI_PORTAL_URL ) : '' )
		. 'assets/img/integrations/' . ( $_bf_gw_stripe ? 'stripe.svg' : 'paypal.svg' );
	$_bf_gw_name   = $_bf_gw_stripe ? __( 'Card payment', 'mankai-crm' ) : __( 'PayPal', 'mankai-crm' );

	return array(
		'disp_curr'  => $_bf_disp_curr,
		'disp_sym'   => $_bf_disp_sym,
		'tax_label'  => $_bf_tax_label,
		'pay_amt_0'  => $_bf_pay_amt_0,
		'pre_0'      => (float) $_bf_sum['today_pre'],
		'tax_0'      => (float) $_bf_sum['today_tax'],
		'remain_due' => (float) $_bf_sum['balance'],
		'gw_stripe'  => $_bf_gw_stripe,
		'gw_brand'   => $_bf_gw_brand,
		'gw_mark'    => $_bf_gw_mark,
		'gw_name'    => $_bf_gw_name,
	);
}

/**
 * The payment step's opening and its order summary, rows that add up: today's charge before tax, its sales tax,
 * the coupon and gift card the script adds, the amount due today, then the balance due before the session (the
 * rest of the price with add-ons and its tax, not charged today).
 *
 * @param array<string,mixed> $settings Form settings (payment label).
 * @param array<string,mixed> $context  Render context (context_label).
 * @param array<string,mixed> $pay      mankai_fb_render_form_payment_values().
 * @return void
 */
function mankai_fb_render_form_payment_summary( array $settings, array $context, array $pay ) {
	$_bf_disp_curr  = $pay['disp_curr'];
	$_bf_disp_sym   = $pay['disp_sym'];
	$_bf_tax_label  = $pay['tax_label'];
	$_bf_pay_amt_0  = $pay['pay_amt_0'];
	$_bf_remain_due = $pay['remain_due'];
	$_bf_tax_0      = $pay['tax_0'];
	?>
		<div class="cp-bf-step" id="cp-bf-step-payment" data-step="payment" style="display:none;">
			<h3 class="cp-bf-step__title"><?php esc_html_e( 'Payment', 'mankai-crm' ); ?></h3>

			<div class="cp-bf-pay">
			<div class="cp-bf-pay__grid">

				<div class="cp-bf-pay__col">

				<section class="cp-bf-pay-order">
					<p class="cp-bf-pay-card__eyebrow"><?php esc_html_e( 'Order summary', 'mankai-crm' ); ?></p>
					<?php if ( ! empty( $context['context_label'] ) ) : ?>
						<h4 class="cp-bf-pay-card__title"><?php echo esc_html( $context['context_label'] ); ?></h4>
					<?php endif; ?>
					<div class="cp-bf-payment-summary" id="cp-bf-payment-summary">
						<div class="cp-bf-payment-row" id="cp-bf-row-original">
							<span id="cp-bf-payment-label"><?php echo esc_html( $settings['payment_label'] ?: __( 'Fee', 'mankai-crm' ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- an empty label falls back to Fee. ?></span>
							<strong id="cp-bf-original-amount"><?php echo esc_html( mankai_portal_money_text( $pay['pre_0'], $_bf_disp_sym, 2 ) ); ?></strong>
						</div>
						<div class="cp-bf-payment-row cp-bf-payment-row--tax" id="cp-bf-row-tax"<?php echo $_bf_tax_0 > 0.009 ? '' : ' style="display:none;"'; ?>>
							<span id="cp-bf-tax-label"><?php echo esc_html( $_bf_tax_label ); ?></span>
							<span id="cp-bf-tax-amount"><?php echo esc_html( mankai_portal_money_text( $_bf_tax_0, $_bf_disp_sym, 2 ) ); ?></span>
						</div>
						<div class="cp-bf-payment-row cp-bf-coupon-row" id="cp-bf-row-discount" style="display:none;">
							<span id="cp-bf-discount-label"><?php esc_html_e( 'Coupon discount', 'mankai-crm' ); ?></span>
							<strong id="cp-bf-discount-amount">-<?php echo esc_html( mankai_portal_money_text( 0, $_bf_disp_sym, 2 ) ); ?></strong>
						</div>
						<div class="cp-bf-payment-row cp-bf-coupon-row cp-bf-total-row" id="cp-bf-row-total">
							<span class="cp-bf-total-label"><?php esc_html_e( 'Due today', 'mankai-crm' ); ?></span>
							<strong id="cp-bf-final-amount"><?php echo esc_html( mankai_portal_money_text( $_bf_pay_amt_0, $_bf_disp_sym, 2 ) . mankai_portal_money_code_suffix( $_bf_disp_curr ) ); ?></strong>
						</div>
						<div class="cp-bf-payment-row cp-bf-payment-row--remaining" id="cp-bf-row-remaining"<?php echo $_bf_remain_due > 0.009 ? '' : ' style="display:none;"'; ?>>
							<span><?php esc_html_e( 'Due before session', 'mankai-crm' ); ?></span>
							<strong id="cp-bf-remaining-amount"><?php echo esc_html( mankai_portal_money_text( $_bf_remain_due, $_bf_disp_sym, 2 ) ); ?></strong>
						</div>
						<p class="cp-bf-remaining-hint" id="cp-bf-remaining-hint"<?php echo $_bf_remain_due > 0.009 ? '' : ' style="display:none;"'; ?>><?php esc_html_e( 'This remaining balance is not charged today.', 'mankai-crm' ); ?></p>
					</div>
				</section>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * The payment step's "Have a code?" section: the coupon and gift-card fields and the hidden inputs the
 * script keeps their state in. It closes the step's left column.
 *
 * @return void
 */
function mankai_fb_render_form_payment_codes() {
	?>

				<section class="cp-bf-pay-codes-wrap">
					<p class="cp-bf-pay-card__eyebrow"><?php esc_html_e( 'Have a code?', 'mankai-crm' ); ?></p>
						<div class="cp-bf-pay-codes">
							<div class="cp-bf-coupon-box" id="cp-bf-coupon-box">
								<div class="cp-bf-coupon-input-wrap" id="cp-bf-coupon-input-wrap">
									<label class="cp-bf-label" for="cp-bf-coupon-code"><?php esc_html_e( 'Coupon code', 'mankai-crm' ); ?></label>
									<input type="text" id="cp-bf-coupon-code" class="cp-bf-coupon-code-input" autocomplete="off" placeholder="<?php echo esc_attr__( 'Enter coupon code', 'mankai-crm' ); ?>" />
									<button type="button" id="cp-bf-coupon-apply-btn" class="cp-bf-btn cp-bf-btn--coupon"><?php esc_html_e( 'Apply', 'mankai-crm' ); ?></button>
								</div>
								<div id="cp-bf-coupon-msg" style="display:none"></div>
								<div id="cp-bf-coupon-applied" style="display:none">
									<span id="cp-bf-coupon-applied-text"></span>
									<button type="button" id="cp-bf-coupon-remove" class="cp-bf-coupon-remove"><?php esc_html_e( 'Remove', 'mankai-crm' ); ?></button>
								</div>
							</div>
							<div class="cp-bf-gc-box" id="cp-bf-gc-box">
								<div class="cp-bf-coupon-input-wrap" id="cp-bf-gc-input-wrap">
									<label class="cp-bf-label" for="cp-bf-gc-code"><?php esc_html_e( 'Gift card code', 'mankai-crm' ); ?></label>
									<input type="text" id="cp-bf-gc-code" class="cp-bf-coupon-code-input" autocomplete="off" placeholder="<?php echo esc_attr__( 'Enter gift card code', 'mankai-crm' ); ?>" />
									<button type="button" id="cp-bf-gc-apply-btn" class="cp-bf-btn cp-bf-btn--gc"><?php esc_html_e( 'Apply', 'mankai-crm' ); ?></button>
								</div>
								<div id="cp-bf-gc-msg" style="display:none"></div>
								<div id="cp-bf-gc-applied" style="display:none">
									<span id="cp-bf-gc-applied-text"></span>
									<button type="button" id="cp-bf-gc-remove" class="cp-bf-gc-remove"><?php esc_html_e( 'Remove', 'mankai-crm' ); ?></button>
								</div>
							</div>
						</div>
						<input type="hidden" id="cp-bf-coupon-id" value="" />
						<input type="hidden" id="cp-bf-coupon-pct" value="0" />
						<input type="hidden" id="cp-bf-coupon-applies" value="" />
						<input type="hidden" id="cp-bf-gc-id" value="" />
						<input type="hidden" id="cp-bf-gc-balance" value="0" />
						<input type="hidden" id="cp-bf-gc-deduct" value="0" />
				</section>

				</div>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}

/**
 * The payment step's pay panel: the gateway's mark and name, the amount due today, the mount the gateway
 * draws into, the hidden payment fields and the secure-checkout note.
 *
 * @param array<string,mixed> $pay mankai_fb_render_form_payment_values().
 * @return void
 */
function mankai_fb_render_form_payment_panel( array $pay ) {
	$_bf_disp_curr  = $pay['disp_curr'];
	$_bf_disp_sym   = $pay['disp_sym'];
	$_bf_pay_amt_0  = $pay['pay_amt_0'];
	$_bf_remain_due = $pay['remain_due'];
	$_bf_gw_stripe  = $pay['gw_stripe'];
	$_bf_gw_brand   = $pay['gw_brand'];
	$_bf_gw_mark    = $pay['gw_mark'];
	$_bf_gw_name    = $pay['gw_name'];
	?>

				<aside class="cp-bf-paypanel cp-bf-paypanel--<?php echo esc_attr( $_bf_gw_stripe ? 'stripe' : 'paypal' ); ?>" aria-labelledby="cp-bf-panel-kicker">
					<div class="cp-bf-paypanel__top">
						<div class="cp-bf-paypanel__head" id="cp-bf-panel-gw">
							<span class="cp-bf-paypanel__mark">
								<img src="<?php echo esc_url( $_bf_gw_mark ); ?>" alt="<?php echo esc_attr( $_bf_gw_brand ); ?>" width="32" height="32" loading="lazy" decoding="async" />
							</span>
							<span class="cp-bf-paypanel__gw"><?php echo esc_html( $_bf_gw_name ); ?></span>
						</div>
						<p class="cp-bf-paypanel__kicker" id="cp-bf-panel-kicker"><?php esc_html_e( 'Due today', 'mankai-crm' ); ?></p>
						<p class="cp-bf-paypanel__amount" id="cp-bf-panel-amount"><?php echo esc_html( mankai_portal_money_text( $_bf_pay_amt_0, $_bf_disp_sym, 2 ) . mankai_portal_money_code_suffix( $_bf_disp_curr ) ); ?></p>
						<p class="cp-bf-paypanel__note" id="cp-bf-panel-note"<?php echo $_bf_remain_due > 0.009 ? '' : ' style="display:none;"'; ?>><?php esc_html_e( 'The rest of your balance is due before the session, not today.', 'mankai-crm' ); ?></p>
					</div>
					<div class="cp-bf-paypanel__action">
						<?php
						/*
						 * The PayPal SDK draws its buttons in cross-origin iframes, so the
						 * only thing this side can style is what sits behind them. The
						 * white plate + heading is that: renderPayPalButton() adds .is-sdk,
						 * and the Stripe / free-submit / not-configured branches drop it so
						 * their own solid-white controls are not stacked on white.
						 */
						?>
						<div class="cp-bf-paymount" id="cp-bf-pay-mount">
							<p class="cp-bf-paymount__title" id="cp-bf-pay-mount-title"><?php echo wp_kses_post( sprintf( /* translators: %s: amount due today. */ __( 'Pay %s with', 'mankai-crm' ), '<span id="cp-bf-pay-mount-amount">' . esc_html( mankai_portal_money_text( $_bf_pay_amt_0, $_bf_disp_sym, 2 ) ) . '</span>' ) ); ?></p>
							<div id="cp-bf-paypal-container" class="cp-bf-paypal-container"></div>
						</div>
						<input type="hidden" id="cp-bf-payment-txn" name="_cp_bf_payment_txn" />
						<input type="hidden" id="cp-bf-payment-status" name="_cp_bf_payment_status" />
						<div class="cp-bf-payment-error" id="cp-bf-payment-error" style="display:none;"></div>
						<p class="cp-bf-pay-secure" id="cp-bf-panel-secure">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
							<span><?php echo esc_html( sprintf( /* translators: %s: payment provider name (Stripe or PayPal). */ __( 'Secure checkout handled by %s.', 'mankai-crm' ), $_bf_gw_brand ) ); ?></span>
						</p>
					</div>
				</aside>
<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- flush left on purpose: an indent before this tag would be printed.
}
